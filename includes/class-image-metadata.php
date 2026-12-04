<?php
/**
 * 画像ファイルへの AI 学習拒否メタデータの付与・除去
 *
 * 「AI学習防止メタタグを追加」が ON のあいだ、JPEG / PNG / WebP の XMP に
 * IPTC の plus:DataMining（DMI-PROHIBITED-AIMLTRAINING）を書き込む。
 * 既存の画像は WP-Cron（設定画面を開いているあいだは画面からも）で少しずつ設定に揃える。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mati_Image_Metadata {

	private static ?self $instance = null;

	const string CRON_HOOK    = 'mati_image_sync';
	const string STATE_OPTION = 'mati_image_sync';

	// ponytail: 1回の処理件数は固定。時間切れが出るサイトがあれば経過時間で区切る
	private const int BATCH_SIZE = 10;

	// これより大きいファイルは読み込まずに飛ばす（64MB）
	private const int MAX_FILE_SIZE = 67108864;

	private const string MIME_SQL = "('image/jpeg', 'image/png', 'image/webp')";

	private const string RDF_NS = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

	/**
	 * Mati が追加する rdf:Description。除去時はこの文字列そのものを探すので、変更すると過去に付与した分を外せなくなる
	 */
	private const string DESCRIPTION = '<rdf:Description rdf:about="" xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns:plus="http://ns.useplus.org/ldf/xmp/1.0/"><plus:DataMining>http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-AIMLTRAINING</plus:DataMining></rdf:Description>';

	/**
	 * XMP が無い画像に新しく作るパケット。除去時にこれと一致すればパケットごと消す
	 */
	private const string PACKET = "<?xpacket begin=\"\u{FEFF}\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>"
		. '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
		. self::DESCRIPTION
		. '</rdf:RDF></x:xmpmeta><?xpacket end="w"?>';

	private const string JPEG_XMP_HEADER = "http://ns.adobe.com/xap/1.0/\0";

	private const string PNG_XMP_KEYWORD = "XML:com.adobe.xmp\0";

	/** @var array<string, true> このリクエストで処理済みのパス */
	private array $processed = array();

	private ?string $uploads_dir = null;

	public static function get_instance(): static {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'wp_update_attachment_metadata', array( $this, 'on_metadata_update' ), 10, 2 );
		add_action( self::CRON_HOOK, array( $this, 'run_cron' ) );
		add_action( 'wp_ajax_mati_image_sync', array( $this, 'ajax_sync' ) );

		// 保存・インポート・リセットはすべてこのオプションの更新を通る
		add_action( 'update_option_' . Mati_Settings::OPTION_NAME, array( $this, 'on_settings_updated' ), 10, 2 );
		add_action( 'add_option_' . Mati_Settings::OPTION_NAME, array( $this, 'on_settings_added' ), 10, 2 );
	}

	/**
	 * アップロード・画像編集・サイズ再生成のたびに、その画像の全ファイルへ付与する
	 */
	public function on_metadata_update( mixed $data, int $attachment_id ): mixed {
		if ( is_array( $data ) && $this->is_enabled() ) {
			foreach ( $this->get_files( $attachment_id, $data ) as $file ) {
				$this->apply_to_file( $file, true );
			}
		}

		return $data;
	}

	public function on_settings_updated( mixed $old_value, mixed $new_value ): void {
		$this->maybe_start_sync( (array) $old_value, (array) $new_value );
	}

	public function on_settings_added( string $option, mixed $value ): void {
		$this->maybe_start_sync( array(), (array) $value );
	}

	private function maybe_start_sync( array $old_value, array $new_value ): void {
		$defaults = Mati_Settings::get_instance()->get_default_settings();
		$was      = ! empty( wp_parse_args( $old_value, $defaults )['add_noai_meta'] );
		$now      = ! empty( wp_parse_args( $new_value, $defaults )['add_noai_meta'] );

		if ( $was !== $now ) {
			$this->start_sync( $now );
		}
	}

	/**
	 * 既存の画像を $target（true=付与 / false=除去）に揃える処理を最初からやり直す
	 */
	public function start_sync( bool $target ): void {
		global $wpdb;

		wp_clear_scheduled_hook( self::CRON_HOOK );

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN " . self::MIME_SQL ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 固定値のみ

		if ( 0 === $total ) {
			delete_option( self::STATE_OPTION );
			return;
		}

		update_option(
			self::STATE_OPTION,
			array(
				'target'  => $target,
				'last_id' => 0,
				'done'    => 0,
				'total'   => $total,
				// 途中で切り替わったとき、古い処理が新しい進み具合を上書きしないための目印
				'token'   => bin2hex( random_bytes( 8 ) ),
			),
			false
		);

		wp_schedule_single_event( time(), self::CRON_HOOK );
	}

	public function run_cron(): void {
		$this->process_batch();

		if ( is_array( get_option( self::STATE_OPTION ) ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + ( $this->is_cp_running() ? MINUTE_IN_SECONDS : 0 ), self::CRON_HOOK );
		}
	}

	/**
	 * 設定画面から呼ばれ、1回分を処理して進み具合を返す
	 */
	public function ajax_sync(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mati_nonce' ) ) {
			wp_send_json_error();
		}

		$state = $this->process_batch();

		wp_send_json_success(
			array(
				'finished' => null === $state,
				'waiting'  => $this->is_cp_running(),
				'message'  => $this->get_status_message( $state ),
			)
		);
	}

	public function get_status_message( ?array $state ): string {
		if ( null === $state ) {
			return '既存の画像への反映が完了しました。';
		}

		$message = sprintf(
			'%s（%d / %d 件）',
			empty( $state['target'] ) ? '既存の画像から、AI学習を拒否する情報を取り除いています' : '既存の画像に、AI学習を拒否する情報を書き込んでいます',
			(int) $state['done'],
			(int) $state['total']
		);

		if ( $this->is_cp_running() ) {
			$message .= ' Carry Podの静的化が終わると再開します。';
		}

		return $message;
	}

	/**
	 * @return array|null 処理中の状態。完了していれば null
	 */
	private function process_batch(): ?array {
		global $wpdb;

		$state = get_option( self::STATE_OPTION );
		if ( ! is_array( $state ) ) {
			return null;
		}

		// 静的化中に書き換えると、出力に付与済みと未付与の画像が混ざる
		if ( $this->is_cp_running() ) {
			return $state;
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN " . self::MIME_SQL . ' AND ID > %d ORDER BY ID ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 固定値のみ
				(int) $state['last_id'],
				self::BATCH_SIZE
			)
		);

		foreach ( $ids as $id ) {
			$meta = wp_get_attachment_metadata( (int) $id );
			foreach ( $this->get_files( (int) $id, is_array( $meta ) ? $meta : array() ) as $file ) {
				$this->apply_to_file( $file, ! empty( $state['target'] ) );
			}
		}

		$current = get_option( self::STATE_OPTION );
		if ( ! is_array( $current ) || ( $current['token'] ?? '' ) !== $state['token'] ) {
			return is_array( $current ) ? $current : null;
		}

		if ( count( $ids ) < self::BATCH_SIZE ) {
			delete_option( self::STATE_OPTION );
			return null;
		}

		$state['last_id'] = (int) end( $ids );
		$state['done']    = min( (int) $state['total'], (int) $state['done'] + count( $ids ) );
		update_option( self::STATE_OPTION, $state, false );

		return $state;
	}

	private function is_enabled(): bool {
		return ! empty( Mati_Settings::get_instance()->get_settings()['add_noai_meta'] );
	}

	private function is_cp_running(): bool {
		return (bool) ( get_transient( 'cp_manual_running' ) || get_transient( 'cp_auto_running' ) );
	}

	/**
	 * 添付ファイルの実ファイル（本体・-scaled 前の元画像・サイズ違い・画像編集前のバックアップ）
	 *
	 * @return string[]
	 */
	private function get_files( int $attachment_id, array $meta ): array {
		$file = get_attached_file( $attachment_id );
		if ( ! $file ) {
			return array();
		}

		$names = array( $file );

		if ( ! empty( $meta['original_image'] ) ) {
			$names[] = $meta['original_image'];
		}

		$sizes = array_merge(
			(array) ( $meta['sizes'] ?? array() ),
			(array) get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true )
		);
		foreach ( $sizes as $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
				$names[] = $size['file'];
			}
		}

		$dir = dirname( $file );

		// サイズ違いは本体と同じフォルダにある。ファイル名だけを使い、別の場所を指させない
		return array_unique( array_map( fn( $name ) => $dir . '/' . wp_basename( (string) $name ), $names ) );
	}

	private function apply_to_file( string $path, bool $mark ): void {
		$real = realpath( $path );
		if ( false === $real || isset( $this->processed[ $real ] ) ) {
			return;
		}
		$this->processed[ $real ] = true;

		if ( ! is_file( $real ) || ! str_starts_with( $real, $this->get_uploads_dir() ) ) {
			return;
		}

		$size = filesize( $real );
		if ( ! $size || $size > self::MAX_FILE_SIZE ) {
			return;
		}

		$bytes = file_get_contents( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $bytes ) {
			return;
		}

		$new = $this->rewrite( $bytes, $mark );
		if ( null !== $new && $new !== $bytes ) {
			$this->replace_file( $real, $new );
		}
	}

	private function get_uploads_dir(): string {
		if ( null === $this->uploads_dir ) {
			$base              = realpath( wp_upload_dir( null, false )['basedir'] ?? '' );
			$this->uploads_dir = false === $base ? "\0" : trailingslashit( $base );
		}

		return $this->uploads_dir;
	}

	/**
	 * 別ファイルに書いて画像として読めるか確かめてから置き換える。少しでもおかしければ元のまま
	 */
	private function replace_file( string $path, string $bytes ): void {
		$before = wp_getimagesize( $path );
		if ( ! $before ) {
			return;
		}

		$tmp = $path . '.' . bin2hex( random_bytes( 4 ) ) . '.tmp';

		if ( false !== file_put_contents( $tmp, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$after = wp_getimagesize( $tmp );

			if ( $after && array_slice( $before, 0, 3 ) === array_slice( $after, 0, 3 ) ) {
				chmod( $tmp, fileperms( $path ) & 0777 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
				if ( rename( $tmp, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
					return;
				}
			}
		}

		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}

	/**
	 * @return string|null 書き換え後のバイト列。変更しない・できない場合は null
	 */
	private function rewrite( string $bytes, bool $mark ): ?string {
		if ( str_starts_with( $bytes, "\xFF\xD8\xFF" ) ) {
			return $this->rewrite_jpeg( $bytes, $mark );
		}

		if ( str_starts_with( $bytes, "\x89PNG\r\n\x1A\n" ) ) {
			return $this->rewrite_png( $bytes, $mark );
		}

		if ( str_starts_with( $bytes, 'RIFF' ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
			return $this->rewrite_webp( $bytes, $mark );
		}

		return null;
	}

	/**
	 * XMP パケットの書き換え
	 *
	 * @param string|null $xmp 既存のパケット（無ければ null）
	 * @return string|false|null 新しいパケット。null はパケットごと削除、false は変更しない
	 */
	private function update_packet( ?string $xmp, bool $mark ): string|false|null {
		if ( null === $xmp ) {
			return $mark ? self::PACKET : false;
		}

		if ( $mark ) {
			// 付与済み、または撮影者などが既に指定している場合は触らない
			if ( str_contains( $xmp, 'DataMining' ) ) {
				return false;
			}

			$close = $this->find_rdf_close( $xmp );

			return false === $close ? false : substr_replace( $xmp, self::DESCRIPTION, $close, 0 );
		}

		// Mati が足したものだけを外す
		if ( ! str_contains( $xmp, self::DESCRIPTION ) ) {
			return false;
		}

		return self::PACKET === $xmp ? null : str_replace( self::DESCRIPTION, '', $xmp );
	}

	/**
	 * 既存パケットの rdf:RDF 閉じタグの位置。XML として正しく読めないものは false
	 */
	private function find_rdf_close( string $xmp ): int|false {
		// 外部参照・エンティティ展開の入口になる宣言を含むものは読まない
		if ( preg_match( '/<!(DOCTYPE|ENTITY)/i', $xmp ) ) {
			return false;
		}

		$previous = libxml_use_internal_errors( true );
		$doc      = new DOMDocument();
		$loaded   = $doc->loadXML( $xmp, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return false;
		}

		$rdf = $doc->getElementsByTagNameNS( self::RDF_NS, 'RDF' )->item( 0 );
		if ( ! $rdf instanceof DOMElement ) {
			return false;
		}

		return strrpos( $xmp, '</' . ( $rdf->prefix ? $rdf->prefix . ':' : '' ) . 'RDF>' );
	}

	/**
	 * JPEG: XMP は APP1 セグメント。新規の場合は先頭の APP0 / APP1（JFIF・Exif）の直後に入れる
	 */
	private function rewrite_jpeg( string $b, bool $mark ): ?string {
		$len       = strlen( $b );
		$pos       = 2;
		$insert_at = 2;
		$leading   = true;
		$xmp_seg   = null;
		$found_sos = false;

		while ( $pos + 4 <= $len ) {
			if ( "\xFF" !== $b[ $pos ] ) {
				return null;
			}

			$marker = ord( $b[ $pos + 1 ] );

			if ( 0xFF === $marker ) {
				++$pos;
				continue;
			}

			if ( 0xDA === $marker || 0xD9 === $marker ) {
				$found_sos = true;
				break;
			}

			if ( ( $marker >= 0xD0 && $marker <= 0xD7 ) || 0x01 === $marker ) {
				$pos += 2;
				continue;
			}

			$seg_len = unpack( 'n', $b, $pos + 2 )[1];
			$end     = $pos + 2 + $seg_len;
			if ( $seg_len < 2 || $end > $len ) {
				return null;
			}

			if ( 0xE1 === $marker && null === $xmp_seg && self::JPEG_XMP_HEADER === substr( $b, $pos + 4, strlen( self::JPEG_XMP_HEADER ) ) ) {
				$xmp_seg = array( $pos, $end );
			}

			if ( $leading && ( 0xE0 === $marker || 0xE1 === $marker ) ) {
				$insert_at = $end;
			} else {
				$leading = false;
			}

			$pos = $end;
		}

		if ( ! $found_sos ) {
			return null;
		}

		$header_len = strlen( self::JPEG_XMP_HEADER );
		$xmp        = null === $xmp_seg ? null : substr( $b, $xmp_seg[0] + 4 + $header_len, $xmp_seg[1] - $xmp_seg[0] - 4 - $header_len );

		$new = $this->update_packet( $xmp, $mark );
		if ( false === $new ) {
			return null;
		}

		$segment = '';
		if ( null !== $new ) {
			$payload = self::JPEG_XMP_HEADER . $new;
			if ( strlen( $payload ) + 2 > 0xFFFF ) {
				return null;
			}
			$segment = "\xFF\xE1" . pack( 'n', strlen( $payload ) + 2 ) . $payload;
		}

		if ( null !== $xmp_seg ) {
			return substr( $b, 0, $xmp_seg[0] ) . $segment . substr( $b, $xmp_seg[1] );
		}

		return substr( $b, 0, $insert_at ) . $segment . substr( $b, $insert_at );
	}

	/**
	 * PNG: XMP は iTXt チャンク（キーワード XML:com.adobe.xmp）。新規の場合は最初の IDAT の直前に入れる
	 */
	private function rewrite_png( string $b, bool $mark ): ?string {
		$len       = strlen( $b );
		$pos       = 8;
		$xmp_chunk = null;
		$idat      = null;

		while ( $pos + 12 <= $len ) {
			$chunk_len = unpack( 'N', $b, $pos )[1];
			$type      = substr( $b, $pos + 4, 4 );
			$end       = $pos + 12 + $chunk_len;
			if ( $chunk_len > 0x7FFFFFFF || $end > $len ) {
				return null;
			}

			if ( 'iTXt' === $type && null === $xmp_chunk && self::PNG_XMP_KEYWORD === substr( $b, $pos + 8, strlen( self::PNG_XMP_KEYWORD ) ) ) {
				$xmp_chunk = array( $pos, $end );
			}

			if ( 'IDAT' === $type && null === $idat ) {
				$idat = $pos;
			}

			if ( 'IEND' === $type ) {
				break;
			}

			$pos = $end;
		}

		if ( null === $idat ) {
			return null;
		}

		$xmp = null;
		if ( null !== $xmp_chunk ) {
			// キーワード\0 圧縮フラグ 圧縮方式 言語タグ\0 翻訳キーワード\0 本文
			$data    = substr( $b, $xmp_chunk[0] + 8, $xmp_chunk[1] - $xmp_chunk[0] - 12 );
			$kw_len  = strlen( self::PNG_XMP_KEYWORD );
			$rest    = explode( "\0", substr( $data, $kw_len + 2 ), 3 );
			$is_flat = "\0" === substr( $data, $kw_len, 1 );
			if ( ! $is_flat || 3 !== count( $rest ) ) {
				return null;
			}
			$xmp = $rest[2];
		}

		$new = $this->update_packet( $xmp, $mark );
		if ( false === $new ) {
			return null;
		}

		$chunk = '';
		if ( null !== $new ) {
			$data  = self::PNG_XMP_KEYWORD . "\0\0\0\0" . $new;
			$chunk = pack( 'N', strlen( $data ) ) . 'iTXt' . $data . pack( 'N', crc32( 'iTXt' . $data ) );
		}

		if ( null !== $xmp_chunk ) {
			return substr( $b, 0, $xmp_chunk[0] ) . $chunk . substr( $b, $xmp_chunk[1] );
		}

		return substr( $b, 0, $idat ) . $chunk . substr( $b, $idat );
	}

	/**
	 * WebP: XMP は拡張形式（VP8X）の XMP チャンク。単純形式（VP8 / VP8L）は VP8X に変換してから末尾に足す
	 */
	private function rewrite_webp( string $b, bool $mark ): ?string {
		if ( strlen( $b ) < 20 ) {
			return null;
		}

		$total = unpack( 'V', $b, 4 )[1] + 8;
		if ( $total > strlen( $b ) ) {
			return null;
		}

		$chunks = array();
		$pos    = 12;
		while ( $pos + 8 <= $total ) {
			$size = unpack( 'V', $b, $pos + 4 )[1];
			$end  = $pos + 8 + $size + ( $size & 1 );
			if ( $end > $total ) {
				return null;
			}
			$chunks[] = array( substr( $b, $pos, 4 ), $pos, $end, $size );
			$pos      = $end;
		}

		if ( empty( $chunks ) ) {
			return null;
		}

		$xmp = null;
		foreach ( $chunks as $chunk ) {
			if ( 'XMP ' === $chunk[0] ) {
				$xmp = substr( $b, $chunk[1] + 8, $chunk[3] );
				break;
			}
		}

		$new = $this->update_packet( $xmp, $mark );
		if ( false === $new ) {
			return null;
		}

		$first = $chunks[0];
		if ( 'VP8X' === $first[0] ) {
			if ( $first[3] < 10 ) {
				return null;
			}
			$header    = substr( $b, $first[1], $first[2] - $first[1] );
			$flags     = ord( $header[8] );
			$header[8] = chr( null === $new ? $flags & ~0x04 : $flags | 0x04 );
			$rest      = array_slice( $chunks, 1 );
		} else {
			$canvas = $this->get_webp_canvas( $b, $first );
			if ( null === $canvas || $canvas[0] < 1 || $canvas[1] < 1 ) {
				return null;
			}
			[ $width, $height, $alpha ] = $canvas;

			$header = 'VP8X' . pack( 'V', 10 ) . chr( 0x04 | ( $alpha ? 0x10 : 0 ) ) . "\0\0\0"
				. substr( pack( 'V', $width - 1 ), 0, 3 ) . substr( pack( 'V', $height - 1 ), 0, 3 );
			$rest   = $chunks;
		}

		$body = $header;
		foreach ( $rest as $chunk ) {
			if ( 'XMP ' !== $chunk[0] ) {
				$body .= substr( $b, $chunk[1], $chunk[2] - $chunk[1] );
			}
		}

		if ( null !== $new ) {
			$body .= 'XMP ' . pack( 'V', strlen( $new ) ) . $new . ( strlen( $new ) & 1 ? "\0" : '' );
		}

		return 'RIFF' . pack( 'V', 4 + strlen( $body ) ) . 'WEBP' . $body . substr( $b, $total );
	}

	/**
	 * 単純形式 WebP のキャンバスサイズとアルファ有無
	 *
	 * @param array{0: string, 1: int, 2: int, 3: int} $chunk
	 * @return array{0: int, 1: int, 2: bool}|null
	 */
	private function get_webp_canvas( string $b, array $chunk ): ?array {
		$data = substr( $b, $chunk[1] + 8, $chunk[3] );

		if ( 'VP8 ' === $chunk[0] && strlen( $data ) >= 10 && "\x9D\x01\x2A" === substr( $data, 3, 3 ) ) {
			return array( unpack( 'v', $data, 6 )[1] & 0x3FFF, unpack( 'v', $data, 8 )[1] & 0x3FFF, false );
		}

		if ( 'VP8L' === $chunk[0] && strlen( $data ) >= 5 && "\x2F" === $data[0] ) {
			$bits = unpack( 'V', $data, 1 )[1];
			return array( ( $bits & 0x3FFF ) + 1, ( ( $bits >> 14 ) & 0x3FFF ) + 1, (bool) ( ( $bits >> 28 ) & 1 ) );
		}

		return null;
	}
}
