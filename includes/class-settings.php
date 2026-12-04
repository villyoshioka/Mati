<?php
/**
 * 設定管理クラス
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( false ) {
	class CP_Cache {
		public static function get_instance(): self { return new self(); }
		public function clear_all(): void {}
	}
}

class Mati_Settings {

	private static ?self $instance = null;

	const string OPTION_NAME = 'mati_settings';

	/**
	 * ベータモードパスワードハッシュ（SHA-256）
	 * セキュリティ: ハッシュ値のみを保存し、平文パスワードはソースコードに含めない
	 */
	private string $beta_password_hash = '15b85ad5e5d01a928251f71e447b682aa06c026295e2c1f89287d0c4837ec6f3';

	public static function get_instance(): static {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
	}

	/**
	 * WordPress Playground（php-wasm）環境かどうかを判定
	 *
	 * WordPress Studio は内部で Playground を使用しており、
	 * SERVER_SOFTWARE には 'PHP.wasm' が設定される。
	 */
	public static function is_playground(): bool {
		$server_software = $_SERVER['SERVER_SOFTWARE'] ?? '';
		return false !== stripos( $server_software, 'php.wasm' );
	}

	public function get_settings(): array {
		$defaults = $this->get_default_settings();
		$settings = get_option( self::OPTION_NAME, array() );
		$merged   = wp_parse_args( $settings, $defaults );

		if ( empty( $merged['obfuscation_seed'] ) ) {
			$merged['obfuscation_seed'] = $this->generate_seed();
			if ( is_array( $settings ) && ! empty( $settings ) ) {
				$settings['obfuscation_seed'] = $merged['obfuscation_seed'];
				update_option( self::OPTION_NAME, $settings );
			}
		}

		return $merged;
	}

	public function get_default_settings(): array {
		return array(
			'meta_removal_enabled'       => true,
			'remove_generator'           => true,
			'remove_rest_api_link'       => true,
			'remove_oembed'              => true,
			'remove_rsd'                 => true,
			'remove_wlwmanifest'         => true,
			'remove_shortlink'           => true,
			'remove_speculation_rules'   => true,
			'remove_pingback'            => true,

			'content_protection_enabled' => true,
			'disable_right_click'        => true,
			'disable_devtools_keys'      => true,
			'disable_save_keys'          => true,
			'disable_image_drag'         => true,
			'disable_print'              => true,
			'add_noarchive_meta'         => true,
			'add_noimageindex_meta'      => true,
			'add_noai_meta'              => true,
			'tdm_policy_url'             => '',
			'robots_header_media_only'   => false,
			'tdm_follow_media_only'      => true,

			'google_analytics_id'        => '',
			'google_verification'        => '',
			'bing_verification'          => '',
			'fediverse_profile_urls'     => array(),
			'bluesky_profile_url'        => '',
			'bluesky_did'                => '',
			'enable_jsonld'              => true,
			'jsonld_publisher_type'      => 'organization',
			'jsonld_publisher_name'      => '',
			'jsonld_publisher_urls'      => array(),
			'enable_meta_description'    => true,
			'front_page_description'     => '',
			'add_noindex_meta'           => false,

			'disable_text_selection'     => false,
			'text_selection_categories'  => array(),
			'text_selection_pages'       => array(),
			'frame_ancestors_domains'    => '',
			'hsts_enabled'               => false,
			'hsts_days'                  => 183,

			'obfuscation_seed'           => '',
		);
	}

	/**
	 * 設定を保存
	 *
	 * @param array $new_settings 新しい設定値
	 * @param array $options オプション（skip_seed_regen, skip_cp_clear）
	 */
	public function save_settings( array $new_settings, array $options = array() ): bool {
		if ( empty( $options['skip_seed_regen'] ) ) {
			$new_settings['obfuscation_seed'] = $this->generate_seed();
		}

		$sanitized = $this->sanitize_settings( $new_settings );
		update_option( self::OPTION_NAME, $sanitized );

		if ( empty( $options['skip_cp_clear'] ) && class_exists( 'CP_Cache' ) ) {
			$cache = CP_Cache::get_instance();
			// 無限ループ回避: CPにMatiシード再生成をスキップさせる
			add_filter( 'cp_skip_mati_seed_regen', '__return_true', 9999 );

			try {
				$cache->clear_all();
			} finally {
				// 例外発生時も必ずフィルターを解除
				remove_filter( 'cp_skip_mati_seed_regen', '__return_true', 9999 );
			}
		}

		return true;
	}

	private function sanitize_settings( array $settings ): array {
		$sanitized = array();

		// 管理画面のセレクト（header_scope）を保存形式の2つのフラグに展開。想定外の値は初期値扱い
		if ( isset( $settings['header_scope'] ) ) {
			$scope = in_array( $settings['header_scope'], array( 'all', 'robots_media', 'media' ), true ) ? $settings['header_scope'] : 'all';

			$settings['robots_header_media_only'] = 'all' !== $scope;
			$settings['tdm_follow_media_only']    = 'media' === $scope;
		}

		$checkbox_keys = array(
			'meta_removal_enabled',
			'remove_generator',
			'remove_rest_api_link',
			'remove_oembed',
			'remove_rsd',
			'remove_wlwmanifest',
			'remove_shortlink',
			'remove_speculation_rules',
			'remove_pingback',
			'content_protection_enabled',
			'disable_right_click',
			'disable_devtools_keys',
			'disable_save_keys',
			'disable_text_selection',
			'disable_image_drag',
			'disable_print',
			'add_noarchive_meta',
			'add_noimageindex_meta',
			'add_noai_meta',
			'enable_jsonld',
			'enable_meta_description',
			'add_noindex_meta',
			'robots_header_media_only',
			'tdm_follow_media_only',
			'hsts_enabled',
		);

		foreach ( $checkbox_keys as $key ) {
			$sanitized[ $key ] = ! empty( $settings[ $key ] );
		}

		$sanitized['google_analytics_id'] = $this->sanitize_ga_id( $settings['google_analytics_id'] ?? '' );
		$sanitized['google_verification'] = $this->sanitize_verification_code( $settings['google_verification'] ?? '' );
		$sanitized['bing_verification']   = $this->sanitize_verification_code( $settings['bing_verification'] ?? '' );

		$sanitized['fediverse_profile_urls'] = $this->sanitize_profile_urls( $settings['fediverse_profile_urls'] ?? array() );
		$sanitized['text_selection_categories'] = $this->sanitize_id_list( $settings['text_selection_categories'] ?? array() );
		$sanitized['text_selection_pages']      = $this->sanitize_id_list( $settings['text_selection_pages'] ?? array() );
		$sanitized['bluesky_profile_url'] = $this->sanitize_profile_url( $settings['bluesky_profile_url'] ?? '' );
		$sanitized['bluesky_did'] = $this->sanitize_bluesky_did( $settings['bluesky_did'] ?? '' );
		$sanitized['frame_ancestors_domains'] = $this->sanitize_frame_ancestors_domains( $settings['frame_ancestors_domains'] ?? '' );
		$sanitized['hsts_days']               = isset( $settings['hsts_days'] ) && is_numeric( $settings['hsts_days'] ) ? absint( $settings['hsts_days'] ) : 183;
		$tdm_policy_url              = $settings['tdm_policy_url'] ?? '';
		$sanitized['tdm_policy_url'] = $this->sanitize_tdm_policy_url( is_string( $tdm_policy_url ) ? $tdm_policy_url : '' );

		$sanitized['jsonld_publisher_type']  = in_array( $settings['jsonld_publisher_type'] ?? '', array( 'organization', 'person' ), true ) ? $settings['jsonld_publisher_type'] : 'organization';
		$sanitized['jsonld_publisher_name']  = $this->sanitize_plain_text( $settings['jsonld_publisher_name'] ?? '', 100 );
		$sanitized['jsonld_publisher_urls']  = $this->sanitize_profile_urls( $settings['jsonld_publisher_urls'] ?? array() );
		$sanitized['front_page_description'] = $this->sanitize_plain_text( $settings['front_page_description'] ?? '', 300 );

		$seed                          = $settings['obfuscation_seed'] ?? '';
		$sanitized['obfuscation_seed'] = is_string( $seed ) && preg_match( '/^[A-Za-z0-9]{1,64}$/', $seed ) ? $seed : $this->generate_seed();

		return $sanitized;
	}

	/**
	 * 1行のテキストをサニタイズ（タグ・改行を除去し、文字数を制限）
	 */
	private function sanitize_plain_text( mixed $text, int $max_length ): string {
		if ( ! is_string( $text ) ) {
			return '';
		}

		return mb_substr( sanitize_text_field( $text ), 0, $max_length );
	}

	/**
	 * TDMRep ポリシーURLをサニタイズ（HTTPS必須、ヘッダー・サーバー設定に出力できる文字のみ）
	 */
	private function sanitize_tdm_policy_url( string $url ): string {
		$url = $this->sanitize_profile_url( trim( $url ) );

		if ( '' === $url || strlen( $url ) > 2000 || ! Mati_Htaccess::is_safe_header( 'tdm-policy', $url ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * robots 系の指示（meta robots / X-Robots-Tag 共通）
	 *
	 * @return string[]
	 */
	public function get_robots_directives( array $settings ): array {
		$directives = array();

		if ( ! empty( $settings['add_noindex_meta'] ) ) {
			$directives[] = 'noindex';
		}

		if ( ! empty( $settings['add_noarchive_meta'] ) ) {
			$directives[] = 'noarchive';
		}

		if ( ! empty( $settings['add_noimageindex_meta'] ) ) {
			$directives[] = 'noimageindex';
		}

		if ( ! empty( $settings['add_noai_meta'] ) ) {
			$directives[] = 'noai';
			$directives[] = 'noimageai';
		}

		return $directives;
	}

	/**
	 * 投稿・固定ページが文字選択禁止の対象か
	 *
	 * 固定ページは固定ページの指定、それ以外はカテゴリーの指定で判定する。
	 * 指定が無ければ disable_text_selection の値そのまま。
	 * 指定ありの場合、ONなら指定したものを制限から除外し、OFFなら指定したものだけ制限する。
	 */
	public function is_text_selection_protected( int $post_id, ?array $settings = null ): bool {
		$settings = $settings ?? $this->get_settings();
		$enabled  = ! empty( $settings['disable_text_selection'] );
		$is_page  = 'page' === get_post_type( $post_id );
		$ids      = array_filter( array_map( 'intval', (array) ( $settings[ $is_page ? 'text_selection_pages' : 'text_selection_categories' ] ?? array() ) ) );

		if ( empty( $ids ) ) {
			return $enabled;
		}

		$matches = $is_page ? in_array( $post_id, $ids, true ) : has_category( $ids, $post_id );

		return $enabled ? ! $matches : $matches;
	}

	/**
	 * Carry Pod が _headers を生成する設定か（静的サイト専用の項目を出す条件）
	 */
	public function is_static_headers_available(): bool {
		if ( ! class_exists( 'CP_Settings' ) || ! method_exists( 'CP_Settings', 'get_instance' ) ) {
			return false;
		}

		try {
			return ! empty( CP_Settings::get_instance()->get_settings()['generate_mati_headers'] );
		} catch ( Throwable ) {
			return false;
		}
	}

	/**
	 * ページ用・メディア用のヘッダー（X-Robots-Tag / TDMRep / HSTS）
	 *
	 * 「メディアのみ」ON ならページから X-Robots-Tag を外す。
	 * TDMRep は「追従」ならそれに合わせ、「分離」なら常にサイト全体に付ける。
	 * HSTS は静的サイトの _headers 専用。稼働中の WordPress（ローカルの開発ドメインなど）に出すと
	 * ブラウザに HTTPS 固定で記憶されてしまうため、$for_static_site が false のときは含めない。
	 *
	 * @param array|null $settings        設定（省略時は保存済みの設定）
	 * @param bool       $for_static_site Carry Pod が _headers に書き出す用途か
	 * @return array{page: array<string, string>, media: array<string, string>}
	 */
	public function get_header_sets( ?array $settings = null, bool $for_static_site = true ): array {
		$settings   = $settings ?? $this->get_settings();
		$media_only = ! empty( $settings['robots_header_media_only'] );

		$robots = array();
		$tdm    = array();

		$directives = $this->get_robots_directives( $settings );
		if ( ! empty( $directives ) ) {
			$robots['X-Robots-Tag'] = implode( ', ', $directives );
		}

		if ( ! empty( $settings['add_noai_meta'] ) ) {
			$tdm['tdm-reservation'] = '1';
			if ( ! empty( $settings['tdm_policy_url'] ) ) {
				$tdm['tdm-policy'] = $settings['tdm_policy_url'];
			}
		}

		$page = array();
		if ( ! $media_only ) {
			$page = $robots;
		}
		if ( ! $media_only || empty( $settings['tdm_follow_media_only'] ) ) {
			$page += $tdm;
		}

		// サイト全体に効くヘッダーのため、ページ用（_headers の /*）にだけ入れる
		if ( $for_static_site && ! empty( $settings['hsts_enabled'] ) && $this->is_static_headers_available() ) {
			$page['Strict-Transport-Security'] = 'max-age=' . absint( $settings['hsts_days'] ?? 183 ) * DAY_IN_SECONDS;
		}

		return array(
			'page'  => $page,
			'media' => $robots + $tdm,
		);
	}


	private function sanitize_verification_code( string $code ): string {
		if ( empty( $code ) ) {
			return '';
		}

		$code = preg_replace( '/[^a-zA-Z0-9_-]/', '', $code );

		return sanitize_text_field( $code );
	}

	/**
	 * Google Analytics測定IDをサニタイズ（G-XXXXXXXXXX形式）
	 */
	private function sanitize_ga_id( string $id ): string {
		if ( empty( $id ) ) {
			return '';
		}

		$id = sanitize_text_field( trim( $id ) );

		if ( ! preg_match( '/^G-[A-Z0-9]+$/', $id ) ) {
			return '';
		}

		return $id;
	}

	/**
	 * プロフィールURLをサニタイズ（HTTPS必須）
	 */
	private function sanitize_profile_url( string $url ): string {
		if ( empty( $url ) ) {
			return '';
		}

		$url = esc_url_raw( $url, array( 'https' ) );

		if ( ! str_starts_with( $url, 'https://' ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * プロフィールURLの配列をサニタイズ（最大5個まで）
	 */
	private function sanitize_profile_urls( array|string $urls ): array {
		if ( ! is_array( $urls ) ) {
			return array();
		}

		$sanitized = array();
		$count     = 0;

		foreach ( $urls as $url ) {
			if ( $count >= 5 ) {
				break;
			}

			$sanitized_url = $this->sanitize_profile_url( $url );

			if ( ! empty( $sanitized_url ) ) {
				$sanitized[] = $sanitized_url;
				$count++;
			}
		}

		return $sanitized;
	}

	/**
	 * ID（カテゴリーの term_id・固定ページの投稿ID）の配列をサニタイズ（最大100個まで）
	 */
	private function sanitize_id_list( array|string $ids ): array {
		if ( ! is_array( $ids ) ) {
			return array();
		}

		$sanitized = array();

		foreach ( $ids as $id ) {
			if ( count( $sanitized ) >= 100 ) {
				break;
			}

			$id = absint( $id );

			if ( $id > 0 && ! in_array( $id, $sanitized, true ) ) {
				$sanitized[] = $id;
			}
		}

		return $sanitized;
	}

	/**
	 * Bluesky DIDをサニタイズ
	 */
	private function sanitize_bluesky_did( string $did ): string {
		if ( empty( $did ) ) {
			return '';
		}

		$did = sanitize_text_field( $did );

		// did:plc: or did:web: で始まることを確認
		if ( ! preg_match( '/^did:(plc|web):[a-zA-Z0-9._:%-]+$/', $did ) ) {
			return '';
		}

		return $did;
	}

	/**
	 * frame-ancestors許可ドメインをサニタイズ
	 */
	private function sanitize_frame_ancestors_domains( string $domains ): string {
		if ( empty( $domains ) ) {
			return '';
		}

		$lines           = explode( "\n", $domains );
		$sanitized_lines = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( empty( $line ) ) {
				continue;
			}

			$line = str_replace(
				array( "\xe2\x80\x98", "\xe2\x80\x99", "\xe2\x80\x9c", "\xe2\x80\x9d" ),
				'',
				$line
			);
			$line = trim( $line );
			if ( empty( $line ) ) {
				continue;
			}

			if ( str_starts_with( $line, 'http://' ) ) {
				$line = 'https://' . substr( $line, 7 );
			}

			$line = esc_url_raw( $line, array( 'https' ) );
			if ( ! str_starts_with( $line, 'https://' ) ) {
				continue;
			}

			$parsed = wp_parse_url( $line );
			// CSP の区切り文字（; や '）や「*」単体が入ると別のディレクティブになるため、ホスト名として正しいものだけ通す
			if ( $parsed && isset( $parsed['host'] )
				&& preg_match( '/^(?:\*\.)?(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/i', $parsed['host'] ) ) {
				$origin = 'https://' . $parsed['host'];
				if ( ! empty( $parsed['port'] ) ) {
					$origin .= ':' . intval( $parsed['port'] );
				}
				$sanitized_lines[] = $origin;
			}
		}

		$sanitized_lines = array_unique( $sanitized_lines );

		return implode( "\n", $sanitized_lines );
	}

	public function reset_settings(): bool {
		$defaults = $this->get_default_settings();
		update_option( self::OPTION_NAME, $defaults );

		if ( class_exists( 'CP_Cache' ) ) {
			add_filter( 'cp_skip_mati_seed_regen', '__return_true', 9999 );
			try {
				CP_Cache::get_instance()->clear_all();
			} finally {
				remove_filter( 'cp_skip_mati_seed_regen', '__return_true', 9999 );
			}
		}

		return true;
	}

	public function get_setting( string $key, mixed $default = null ): mixed {
		$settings = $this->get_settings();
		return $settings[ $key ] ?? $default;
	}

	/**
	 * 設定をエクスポート
	 *
	 * @return string JSON形式の設定データ
	 */
	public function export_settings(): string {
		$settings = $this->get_settings();

		$export_data = array_merge(
			array( 'version' => MATI_VERSION ),
			$settings
		);

		return wp_json_encode( $export_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * 設定をインポート
	 *
	 * @param string $json JSON形式の設定データ
	 * @return true|\WP_Error 成功ならtrue、失敗ならWP_Error
	 */
	public function import_settings( string $json ): true|\WP_Error {
		// JSONサイズチェック（100KB制限）
		if ( strlen( $json ) > 100000 ) {
			return new WP_Error( 'json_too_large', 'JSONデータが大きすぎます（最大100KB）。' );
		}

		if ( ! json_validate( $json ) ) {
			return new WP_Error( 'invalid_json', 'JSONの形式が正しくありません。' );
		}

		// ネスト深さを10階層に制限
		$imported = json_decode( $json, true, 10 );

		if ( ! is_array( $imported ) ) {
			return new WP_Error( 'invalid_format', '設定データの形式が正しくありません。' );
		}

		// キー数の上限チェック（DoS対策）
		if ( count( $imported, COUNT_RECURSIVE ) > 100 ) {
			return new WP_Error( 'too_many_keys', '設定データのキー数が多すぎます。' );
		}

		$settings_data = $imported;
		if ( isset( $settings_data['version'] ) ) {
			unset( $settings_data['version'] );
		}

		// 後方互換性: ネスト構造（旧形式）にも対応
		if ( isset( $imported['settings'] ) && is_array( $imported['settings'] ) ) {
			$settings_data = $imported['settings'];
		}

		$current = $this->get_settings();
		$merged = array_merge( $current, $settings_data );

		$sanitized = $this->sanitize_settings( $merged );
		update_option( self::OPTION_NAME, $sanitized );

		if ( class_exists( 'CP_Cache' ) ) {
			add_filter( 'cp_skip_mati_seed_regen', '__return_true', 9999 );
			try {
				CP_Cache::get_instance()->clear_all();
			} finally {
				remove_filter( 'cp_skip_mati_seed_regen', '__return_true', 9999 );
			}
		}

		return true;
	}

	public function is_beta_mode_enabled(): bool {
		return (bool) get_transient( 'mati_beta_channel' );
	}

	/**
	 * ベータモードを有効化（パスワード検証付き）
	 *
	 * セキュリティ:
	 * - タイミングセーフな比較（hash_equals）でハッシュ値を検証
	 * - パスワードは平文保存せず、SHA-256ハッシュ値のみ保存
	 * - ブルートフォース攻撃対策: レート制限実装済み（5回失敗で10分間ロック）
	 */
	public function enable_beta_mode( string $password ): bool|\WP_Error {
		$user_id      = get_current_user_id();
		$attempts_key = 'mati_beta_attempts_' . $user_id;

		// レート制限チェック（5回失敗で10分間ロック）
		$attempts = get_transient( $attempts_key );
		if ( $attempts >= 5 ) {
			return new WP_Error( 'rate_limit', 'ログイン試行回数が超過しました。10分後に再試行してください。' );
		}

		// タイミングセーフなハッシュ比較
		if ( hash_equals( $this->beta_password_hash, hash( 'sha256', $password ) ) ) {
			delete_transient( $attempts_key );
			set_transient( 'mati_beta_channel', true, DAY_IN_SECONDS );
			return true;
		}

		$new_attempts = $attempts ? $attempts + 1 : 1;
		set_transient( $attempts_key, $new_attempts, 10 * MINUTE_IN_SECONDS );

		return false;
	}

	public function disable_beta_mode(): void {
		delete_transient( 'mati_beta_channel' );
		delete_transient( 'mati_github_release_cache_beta' );
	}

	private function generate_seed(): string {
		if ( function_exists( 'wp_generate_password' ) ) {
			return wp_generate_password( 32, false );
		}
		// Fallback: pluggable.php 読み込み前の場合
		return bin2hex( random_bytes( 16 ) );
	}
}
