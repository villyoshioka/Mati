<?php
/**
 * 管理画面クラス
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( false ) {
	define( 'CP_VERSION', '' );
}

class Mati_Admin {

	private static ?self $instance = null;

	public static function get_instance(): static {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		add_action( 'wp_ajax_mati_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_mati_reset_settings', array( $this, 'ajax_reset_settings' ) );
		add_action( 'wp_ajax_mati_export_settings', array( $this, 'ajax_export_settings' ) );
		add_action( 'wp_ajax_mati_import_settings', array( $this, 'ajax_import_settings' ) );
	}

	public function add_admin_menu(): void {
		add_menu_page(
			'Mati',
			'Mati',
			'manage_options',
			'mati',
			array( $this, 'render_settings_page' ),
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCIgZmlsbD0iY3VycmVudENvbG9yIj48cGF0aCBkPSJNMTEuNDksMi44NGwtLjQzLTEuNTZoLS41N2MtLjA4LS4xNy0uMjctLjI5LS40OC0uMjlzLS40LjEyLS40OC4yOWgtLjU3bC0uNDMsMS41NkM0LjI1LDMuNDksMSw2LjgzLDEsMTAuODZjMCw0LjQ5LDQuMDMsOC4xNCw5LDguMTRzOS0zLjY0LDktOC4xNGMwLTQuMDMtMy4yNS03LjM3LTcuNTEtOC4wMlpNMTAsMTcuNTZjLTQuMDksMC03LjQxLTMtNy40MS02LjdzMy4zMi02LjcsNy40MS02LjcsNy40MSwzLDcuNDEsNi43LTMuMzIsNi43LTcuNDEsNi43WiIvPjxwYXRoIGQ9Ik0xMCw1Ljg4Yy0zLjA0LDAtNS41MSwyLjIzLTUuNTEsNC45OHMyLjQ3LDQuOTgsNS41MSw0Ljk4LDUuNTEtMi4yMyw1LjUxLTQuOTgtMi40Ny00Ljk4LTUuNTEtNC45OFpNMTAsMTMuNTRjLTEuNjQsMC0yLjk2LTEuMi0yLjk2LTIuNjhzMS4zMy0yLjY4LDIuOTYtMi42OCwyLjk2LDEuMiwyLjk2LDIuNjgtMS4zMywyLjY4LTIuOTYsMi42OFoiLz48ZWxsaXBzZSBjeD0iMTAiIGN5PSIxMC44NiIgcng9IjEuNTkiIHJ5PSIxLjQ0Ii8+PC9zdmc+Cg==',
			79
		);
	}

	public function enqueue_scripts( string $hook ): void {
		if ( $hook !== 'toplevel_page_mati' ) {
			return;
		}

		wp_enqueue_style(
			'nau-admin-fw',
			MATI_PLUGIN_URL . 'assets/css/admin-fw.css',
			array(),
			MATI_VERSION
		);

		wp_enqueue_style(
			'mati-admin-css',
			MATI_PLUGIN_URL . 'assets/css/admin.css',
			array( 'nau-admin-fw' ),
			MATI_VERSION
		);

		wp_enqueue_script(
			'mati-admin-js',
			MATI_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			MATI_VERSION,
			true
		);

		wp_localize_script( 'mati-admin-js', 'matiData', array(
			'ajaxurl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'mati_nonce' ),
			'cpIsRunning' => (bool) ( get_transient( 'cp_manual_running' ) || get_transient( 'cp_auto_running' ) ),
		) );
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '設定変更の権限がありません。' );
		}

		$settings_manager = Mati_Settings::get_instance();
		$settings         = $settings_manager->get_settings();

		$cp_is_running = (bool) ( get_transient( 'cp_manual_running' ) || get_transient( 'cp_auto_running' ) );

		// URL で切り替えるスイッチは、確認リンク（nonce 付き）を押したときだけ反映する
		$toggle_confirmed = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'mati_toggle' );

		$beta_message = '';
		if ( isset( $_GET['mati_beta'] ) ) {
			$beta_param = sanitize_text_field( wp_unslash( $_GET['mati_beta'] ) );
			if ( $beta_param === 'on' ) {
				if ( $settings_manager->is_beta_mode_enabled() ) {
				} elseif ( isset( $_POST['mati_beta_password'] ) && isset( $_POST['mati_beta_nonce'] ) ) {
					if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mati_beta_nonce'] ) ), 'mati_beta_auth' ) ) {
						$password = sanitize_text_field( wp_unslash( $_POST['mati_beta_password'] ) );
						$result   = $settings_manager->enable_beta_mode( $password );
						if ( is_wp_error( $result ) ) {
							$beta_message = 'rate_limit';
						} elseif ( $result === true ) {
							$beta_message = 'activated';
						} else {
							$beta_message = 'wrong_password';
						}
					}
				} else {
					$beta_message = 'need_password';
				}
			} elseif ( $beta_param === 'off' ) {
				if ( $toggle_confirmed ) {
					$settings_manager->disable_beta_mode();
					$beta_message = 'deactivated';
				} else {
					$beta_message = 'confirm_off';
				}
			}
		}
		$is_beta_mode = $settings_manager->is_beta_mode_enabled();

		$force_message = '';
		if ( isset( $_GET['mati_force'] ) ) {
			$force_param = sanitize_text_field( wp_unslash( $_GET['mati_force'] ) );
			if ( ! $toggle_confirmed && in_array( $force_param, array( 'on', 'off' ), true ) ) {
				$force_message = 'confirm_' . $force_param;
			} elseif ( $force_param === 'on' ) {
				set_transient( 'mati_force_protection', true, DAY_IN_SECONDS );
				$force_message = 'activated';
			} elseif ( $force_param === 'off' ) {
				delete_transient( 'mati_force_protection' );
				$force_message = 'deactivated';
			}
		}
		$is_force_mode = (bool) get_transient( 'mati_force_protection' );

		?>
		<div class="wrap nau-admin-wrap">
			<h1>Mati 設定</h1>

			<?php if ( $force_message === 'confirm_on' || $force_message === 'confirm_off' ) : ?>
			<div class="notice notice-warning">
				<p><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=mati&mati_force=' . ( $force_message === 'confirm_on' ? 'on' : 'off' ) ), 'mati_toggle' ) ); ?>"><?php echo $force_message === 'confirm_on' ? '強制保護モードを有効にする' : '強制保護モードを無効にする'; ?></a></p>
			</div>
			<?php endif; ?>

			<?php if ( $beta_message === 'confirm_off' ) : ?>
			<div class="notice notice-warning">
				<p><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=mati&mati_beta=off' ), 'mati_toggle' ) ); ?>">ベータモードを無効にする</a></p>
			</div>
			<?php endif; ?>

			<?php if ( $is_force_mode ) : ?>
			<div class="notice notice-warning">
				<p><strong>強制保護モード</strong> - ローカル環境でもコンテンツ保護が有効です。無効にするには <code>&mati_force=off</code> を追加してください。</p>
			</div>
			<?php elseif ( $force_message === 'deactivated' ) : ?>
			<div class="notice notice-info mati-auto-dismiss">
				<p>強制保護モードを無効化しました。</p>
			</div>
			<script>setTimeout(function(){var n=document.querySelector('.mati-auto-dismiss');if(n)n.style.transition='opacity .5s',n.style.opacity='0',setTimeout(function(){n.remove()},500)},3000);</script>
			<?php endif; ?>

			<?php if ( $is_beta_mode ) : ?>
			<div class="notice notice-info">
				<p><strong>ベータモード</strong> - プレリリース版のアップデートが有効です。無効にするには <code>&mati_beta=off</code> を追加してください。</p>
			</div>
			<?php endif; ?>

			<?php if ( $beta_message === 'need_password' ) : ?>
			<div class="notice notice-warning">
				<p><strong>ベータモード認証</strong></p>
				<form method="post" style="margin: 10px 0;">
					<?php wp_nonce_field( 'mati_beta_auth', 'mati_beta_nonce' ); ?>
					<input type="password" name="mati_beta_password" placeholder="パスワードを入力" style="width: 200px;" />
					<input type="submit" class="button" value="認証" />
				</form>
			</div>
			<?php elseif ( $beta_message === 'rate_limit' ) : ?>
			<div class="notice notice-error">
				<p>ログイン試行回数が超過しました。10分後に再試行してください。</p>
			</div>
			<?php elseif ( $beta_message === 'wrong_password' ) : ?>
			<div class="notice notice-error">
				<p>パスワードが正しくありません。</p>
			</div>
			<div class="notice notice-warning">
				<p><strong>ベータモード認証</strong></p>
				<form method="post" style="margin: 10px 0;">
					<?php wp_nonce_field( 'mati_beta_auth', 'mati_beta_nonce' ); ?>
					<input type="password" name="mati_beta_password" placeholder="パスワードを入力" style="width: 200px;" />
					<input type="submit" class="button" value="認証" />
				</form>
			</div>
			<?php elseif ( $beta_message === 'activated' ) : ?>
			<div class="notice notice-success">
				<p>ベータモードを有効化しました。</p>
			</div>
			<?php elseif ( $beta_message === 'deactivated' ) : ?>
			<div class="notice notice-info">
				<p>ベータモードを無効化しました。</p>
			</div>
			<?php endif; ?>

			<?php $this->check_carry_pod_compatibility(); ?>

			<div id="mati-message" class="notice" style="display:none;"></div>

			<form id="mati-settings-form" class="nau-settings-form">
				<?php wp_nonce_field( 'mati_save_settings', 'mati_settings_nonce' ); ?>

				<!-- コンテンツ保護アコーディオン -->
				<div class="nau-accordion-section" data-section="content-protection">
					<button type="button" class="nau-accordion-header"
					        id="header-content-protection"
					        aria-expanded="true"
					        aria-controls="accordion-content-protection">
						<span class="nau-accordion-title">コンテンツ保護設定</span>
						<span class="nau-accordion-icon" aria-hidden="true"></span>
					</button>
					<div id="accordion-content-protection"
					     class="nau-accordion-content"
					     role="region"
					     aria-labelledby="header-content-protection"
					     aria-hidden="false">

						<div class="nau-form-group">
							<label>
								<input type="checkbox" id="mati-content-protection-enabled" name="content_protection_enabled" value="1" <?php checked( ! empty( $settings['content_protection_enabled'] ) ); ?>>
								<strong>コンテンツ保護をすべて有効にする</strong>
							</label>
							<p class="description mati-mobile-hidden">※ これらの機能は完全な保護ではなく、あくまで抑止力として機能します。</p>
						</div>

						<div class="nau-subsection">
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-content-protection-enabled" name="disable_right_click" value="1" <?php checked( ! empty( $settings['disable_right_click'] ) ); ?>>
									右クリック禁止
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">右クリックメニューを無効化します</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-content-protection-enabled" name="disable_devtools_keys" value="1" <?php checked( ! empty( $settings['disable_devtools_keys'] ) ); ?>>
									デベロッパーツール系キー無効化
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">DevToolsを開くショートカットキーを無効化します</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-content-protection-enabled" name="disable_save_keys" value="1" <?php checked( ! empty( $settings['disable_save_keys'] ) ); ?>>
									サイト保存キー無効化
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">Ctrl+S等のページ保存キーを無効化します</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-content-protection-enabled" name="disable_image_drag" value="1" <?php checked( ! empty( $settings['disable_image_drag'] ) ); ?>>
									画像ドラッグ禁止
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">画像のドラッグ保存を無効化します</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-content-protection-enabled" name="disable_print" value="1" <?php checked( ! empty( $settings['disable_print'] ) ); ?>>
									印刷禁止
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">印刷時にコンテンツを非表示にします</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-content-protection-enabled" name="add_noarchive_meta" value="1" <?php checked( ! empty( $settings['add_noarchive_meta'] ) ); ?>>
									検索エンジンのキャッシュ保存を拒否
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">検索エンジンのキャッシュ保存を拒否します</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-content-protection-enabled" name="add_noimageindex_meta" value="1" <?php checked( ! empty( $settings['add_noimageindex_meta'] ) ); ?>>
									画像の検索インデックスを拒否
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">画像検索の結果に表示されなくなります</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-content-protection-enabled" name="add_noai_meta" value="1" <?php checked( ! empty( $settings['add_noai_meta'] ) ); ?>>
									AI学習防止メタタグを追加
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">AIクローラーに対して学習拒否の意思表示を行います。<br>TDM Reservation Protocol（TDMRep）による拒否表明もあわせて行います。<br>JPEG・PNG・WebP の画像ファイル（サイズ違いを含む）にも、AI学習を拒否する情報（IPTC）を書き込みます</span>
									</span>
								</label>
							</div>
							<?php $image_sync = get_option( Mati_Image_Metadata::STATE_OPTION ); ?>
						<?php if ( is_array( $image_sync ) ) : ?>
						<p class="description" id="mati-image-sync-status" role="status"><?php echo esc_html( Mati_Image_Metadata::get_instance()->get_status_message( $image_sync ) ); ?></p>
						<?php endif; ?>
						<div class="nau-form-group" id="mati-tdm-policy-group" <?php echo empty( $settings['add_noai_meta'] ) ? 'style="display:none;"' : ''; ?>>
								<label>
									TDMRep ポリシーURL（任意）
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">詳細なライセンス条件や連絡先を記載したページがある場合、そのURLを入力します（https://のみ）</span>
									</span>
								</label>
								<input type="url" name="tdm_policy_url" class="regular-text" placeholder="例: https://example.com/tdm-policy" value="<?php echo esc_attr( $settings['tdm_policy_url'] ?? '' ); ?>">
							</div>
							<?php
							$header_scope = 'all';
							if ( ! empty( $settings['robots_header_media_only'] ) ) {
								$header_scope = empty( $settings['tdm_follow_media_only'] ) ? 'robots_media' : 'media';
							}
							?>
							<div class="nau-form-group">
								<label for="mati-header-scope">
									ヘッダーの適用範囲
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">X-Robots-Tag と TDMRep を、ページとメディアファイル（アップロードフォルダ内のファイル）のどちらに付けるかを選びます。<br>ページ内のメタタグは常に出力されます</span>
									</span>
								</label>
								<select id="mati-header-scope" name="header_scope">
									<option value="all" <?php selected( $header_scope, 'all' ); ?>>ページとメディアファイルの両方</option>
									<option value="robots_media" <?php selected( $header_scope, 'robots_media' ); ?>>X-Robots-Tag のみメディアファイルに限定</option>
									<option value="media" <?php selected( $header_scope, 'media' ); ?>>両方ともメディアファイルに限定</option>
								</select>
							</div>
						</div>

					</div>
				</div>

				<div class="nau-accordion-section" data-section="meta-removal">
					<button type="button" class="nau-accordion-header"
					        id="header-meta-removal"
					        aria-expanded="false"
					        aria-controls="accordion-meta-removal">
						<span class="nau-accordion-title">サイトメタ情報の表示設定</span>
						<span class="nau-accordion-icon" aria-hidden="true"></span>
					</button>
					<div id="accordion-meta-removal"
					     class="nau-accordion-content"
					     role="region"
					     aria-labelledby="header-meta-removal"
					     aria-hidden="true"
					     style="display: none;">

						<div class="nau-form-group">
							<label>
								<input type="checkbox" id="mati-meta-removal-enabled" name="meta_removal_enabled" value="1" <?php checked( ! empty( $settings['meta_removal_enabled'] ) ); ?>>
								<strong>不要な情報の非表示をすべて有効にする</strong>
							</label>
						</div>

						<div class="nau-subsection">
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-meta-removal-enabled" name="remove_generator" value="1" <?php checked( ! empty( $settings['remove_generator'] ) ); ?>>
									WordPressバージョン情報の非表示
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">WPバージョンの露出を防ぎます</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-meta-removal-enabled" name="remove_rest_api_link" value="1" <?php checked( ! empty( $settings['remove_rest_api_link'] ) ); ?>>
									REST API リンクの非表示
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">REST APIのエンドポイント情報を非表示にします</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-meta-removal-enabled" name="remove_oembed" value="1" <?php checked( ! empty( $settings['remove_oembed'] ) ); ?>>
									oEmbedリンクの非表示
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">外部埋め込み用のoEmbedリンクを非表示にします</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-meta-removal-enabled" name="remove_rsd" value="1" <?php checked( ! empty( $settings['remove_rsd'] ) ); ?>>
									RSDリンクの非表示
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">外部ブログエディタ用のリンクを非表示にします</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-meta-removal-enabled" name="remove_wlwmanifest" value="1" <?php checked( ! empty( $settings['remove_wlwmanifest'] ) ); ?>>
									wlwmanifestリンクの非表示
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">サポート終了済みのWindows Live Writer用リンクを非表示にします</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-meta-removal-enabled" name="remove_shortlink" value="1" <?php checked( ! empty( $settings['remove_shortlink'] ) ); ?>>
									shortlinkの非表示
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">短縮URLのリンクを非表示にします</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-meta-removal-enabled" name="remove_speculation_rules" value="1" <?php checked( ! empty( $settings['remove_speculation_rules'] ) ); ?>>
									先読み設定（Speculation Rules）の非表示
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">WordPressが出力するページ先読み用の設定を非表示にします。リンク先の先読みも行われなくなります</span>
									</span>
								</label>
							</div>
							<div class="nau-form-group">
								<label>
									<input type="checkbox" class="mati-child-checkbox" data-parent="mati-meta-removal-enabled" name="remove_pingback" value="1" <?php checked( ! empty( $settings['remove_pingback'] ) ); ?>>
									pingbackの無効化
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">ピンバック機能を無効化します</span>
									</span>
								</label>
							</div>
						</div>

					</div>
				</div>

				<div class="nau-accordion-section" data-section="seo">
					<button type="button" class="nau-accordion-header"
					        id="header-seo"
					        aria-expanded="false"
					        aria-controls="accordion-seo">
						<span class="nau-accordion-title">SEO設定</span>
						<span class="nau-accordion-icon" aria-hidden="true"></span>
					</button>
					<div id="accordion-seo"
					     class="nau-accordion-content"
					     role="region"
					     aria-labelledby="header-seo"
					     aria-hidden="true"
					     style="display: none;">

						<div class="nau-form-group">
							<label for="mati-google-analytics-id">
								Google Analytics 測定ID
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">G-XXXXXXXXXXの形式で入力してください</span>
								</span>
							</label>
							<input type="text" id="mati-google-analytics-id" name="google_analytics_id" class="regular-text" value="<?php echo esc_attr( $settings['google_analytics_id'] ?? '' ); ?>" placeholder="例: G-XXXXXXXXXX">
						</div>

						<div class="nau-form-group">
							<label for="mati-google-verification">
								Google Search Console 認証コード
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">認証メタタグのcontent値を入力してください</span>
								</span>
							</label>
							<input type="text" id="mati-google-verification" name="google_verification" class="regular-text" value="<?php echo esc_attr( $settings['google_verification'] ?? '' ); ?>" placeholder="例: 1234567890abcdef">
						</div>

						<div class="nau-form-group">
							<label for="mati-bing-verification">
								Bing Webmaster Tools 認証コード
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">認証メタタグのcontent値を入力してください</span>
								</span>
							</label>
							<input type="text" id="mati-bing-verification" name="bing_verification" class="regular-text" value="<?php echo esc_attr( $settings['bing_verification'] ?? '' ); ?>" placeholder="例: 1234567890ABCDEF1234567890ABCDEF">
						</div>

						<div class="nau-form-group">
							<label>
								<input type="checkbox" name="enable_jsonld" value="1" <?php checked( ! empty( $settings['enable_jsonld'] ) ); ?>>
								JSON-LD構造化データを出力
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">サイト・運営者・記事（タイトル・公開日・更新日）・パンくずリストの構造化データを自動生成します。<br>画像は出力しません</span>
								</span>
							</label>
						</div>

						<div id="mati-jsonld-publisher-group" <?php echo empty( $settings['enable_jsonld'] ) ? 'style="display:none;"' : ''; ?>>
							<div class="nau-form-group">
								<label for="mati-jsonld-publisher-type">
									運営者の種別
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">検索エンジンにサイトの運営者を個人・団体のどちらとして伝えるかを選びます</span>
									</span>
								</label>
								<select id="mati-jsonld-publisher-type" name="jsonld_publisher_type">
									<option value="organization" <?php selected( $settings['jsonld_publisher_type'] ?? 'organization', 'organization' ); ?>>団体</option>
									<option value="person" <?php selected( $settings['jsonld_publisher_type'] ?? 'organization', 'person' ); ?>>個人</option>
								</select>
							</div>

							<div class="nau-form-group">
								<label for="mati-jsonld-publisher-name">
									運営者名（任意）
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">空欄の場合はサイト名を使います</span>
									</span>
								</label>
								<input type="text" id="mati-jsonld-publisher-name" name="jsonld_publisher_name" class="regular-text" value="<?php echo esc_attr( $settings['jsonld_publisher_name'] ?? '' ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
							</div>

							<div class="nau-form-group">
								<label>
									運営者の関連URL（任意）
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">X・YouTube などのアカウントを運営者の情報として検索エンジンに伝えます（最大5個）。<br>SNS本人認証で設定したアカウントは自動で含まれます</span>
									</span>
								</label>
								<?php $publisher_url_placeholder = 'URL（例: https://x.com/username）'; ?>
								<div id="mati-publisher-urls-container" class="mati-url-list" data-name="jsonld_publisher_urls[]" data-placeholder="<?php echo esc_attr( $publisher_url_placeholder ); ?>">
									<?php foreach ( ( $settings['jsonld_publisher_urls'] ?? array() ) ?: array( '' ) as $url ) : ?>
										<div class="nau-input-row mati-url-row">
											<input type="url" name="jsonld_publisher_urls[]" class="regular-text" value="<?php echo esc_attr( $url ); ?>" placeholder="<?php echo esc_attr( $publisher_url_placeholder ); ?>">
											<button type="button" class="button button-caution nau-input-row-remove mati-remove-url">削除</button>
										</div>
									<?php endforeach; ?>
								</div>
								<button type="button" class="button button-primary nau-input-row-add mati-add-url" data-container="mati-publisher-urls-container">URL を追加</button>
							</div>
						</div>

						<div class="nau-form-group">
							<label>
								<input type="checkbox" name="enable_meta_description" value="1" <?php checked( ! empty( $settings['enable_meta_description'] ) ); ?>>
								メタディスクリプションを出力
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">記事の抜粋・本文やサイトのキャッチフレーズから説明文を自動生成します。<br>テーマや他のプラグインが出力する説明文より優先されます</span>
								</span>
							</label>
						</div>

						<div class="nau-form-group" id="mati-front-page-description-group" <?php echo empty( $settings['enable_meta_description'] ) ? 'style="display:none;"' : ''; ?>>
							<label for="mati-front-page-description">
								トップページの説明文（任意）
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">トップページの説明文として使います。JSON-LDのサイト説明にも使われます。<br>空欄の場合はキャッチフレーズを使います</span>
								</span>
							</label>
							<textarea id="mati-front-page-description" name="front_page_description" class="large-text" rows="3" placeholder="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>"><?php echo esc_textarea( $settings['front_page_description'] ?? '' ); ?></textarea>
						</div>

						<div class="nau-form-group">
							<label>
								<input type="checkbox" name="add_noindex_meta" value="1" <?php checked( ! empty( $settings['add_noindex_meta'] ) ); ?>>
								検索エンジンのインデックスを拒否
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">サイト全体が検索結果に表示されなくなります。<br><strong>注意: 有効にすると検索流入がなくなります</strong></span>
								</span>
							</label>
						</div>

					</div>
				</div>

				<div class="nau-accordion-section" data-section="fediverse">
					<button type="button" class="nau-accordion-header"
					        id="header-fediverse"
					        aria-expanded="false"
					        aria-controls="accordion-fediverse">
						<span class="nau-accordion-title">SNS本人認証設定</span>
						<span class="nau-accordion-icon" aria-hidden="true"></span>
					</button>
					<div id="accordion-fediverse"
					     class="nau-accordion-content"
					     role="region"
					     aria-labelledby="header-fediverse"
					     aria-hidden="true"
					     style="display: none;">

						<div class="nau-form-group">
							<label>
								Mastodon/Misskey プロフィール URL
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">サイトとアカウントを紐付けて本人認証できます（最大5個）</span>
								</span>
							</label>
							<?php $fediverse_url_placeholder = 'プロフィールURL（例: https://misskey.io/@username）'; ?>
							<div id="mati-fediverse-urls-container" class="mati-url-list" data-name="fediverse_profile_urls[]" data-placeholder="<?php echo esc_attr( $fediverse_url_placeholder ); ?>">
								<?php foreach ( ( $settings['fediverse_profile_urls'] ?? array() ) ?: array( '' ) as $url ) : ?>
									<div class="nau-input-row mati-url-row">
										<input type="url" name="fediverse_profile_urls[]" class="regular-text" value="<?php echo esc_attr( $url ); ?>" placeholder="<?php echo esc_attr( $fediverse_url_placeholder ); ?>">
										<button type="button" class="button button-caution nau-input-row-remove mati-remove-url">削除</button>
									</div>
								<?php endforeach; ?>
							</div>
							<button type="button" class="button button-primary nau-input-row-add mati-add-url" data-container="mati-fediverse-urls-container">URL を追加</button>
						</div>

						<div class="nau-form-group">
							<label>
								Bluesky DID
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">サイトのドメインをハンドル名にして本人認証できます</span>
								</span>
							</label>
							<?php
							$has_bluesky = ! empty( $settings['bluesky_did'] );
							$bluesky_placeholder = $has_bluesky ? '設定済み（変更する場合は新しいURLを入力）' : 'プロフィールURL（例: https://bsky.app/profile/username.bsky.social）';
							?>
							<div class="nau-input-row mati-fediverse-url-row">
								<input type="url" name="bluesky_profile_url" class="regular-text" value="" placeholder="<?php echo esc_attr( $bluesky_placeholder ); ?>">
								<button type="button" class="button button-caution nau-input-row-remove mati-remove-url mati-clear-bluesky"<?php echo $has_bluesky ? '' : ' style="display: none;"'; ?>>削除</button>
							</div>
						</div>

					</div>
				</div>

				<div class="nau-accordion-section" data-section="other-settings">
					<button type="button" class="nau-accordion-header"
					        id="header-other-settings"
					        aria-expanded="false"
					        aria-controls="accordion-other-settings">
						<span class="nau-accordion-title">その他の設定</span>
						<span class="nau-accordion-icon" aria-hidden="true"></span>
					</button>
					<div id="accordion-other-settings"
					     class="nau-accordion-content"
					     role="region"
					     aria-labelledby="header-other-settings"
					     aria-hidden="true"
					     style="display: none;">

						<div class="nau-form-group">
							<label>
								<input type="checkbox" id="mati-disable-text-selection" name="disable_text_selection" value="1" <?php checked( ! empty( $settings['disable_text_selection'] ) ); ?>>
								テキスト選択禁止
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">テキストの選択・コピーを無効化します。ONのときチェックしたカテゴリー・固定ページは制限の対象外、OFFのときチェックしたものだけ制限されます</span>
								</span>
							</label>
						</div>
						<?php
						$text_selection_on = ! empty( $settings['disable_text_selection'] );

						$category_items = array();
						foreach ( get_categories( array( 'hide_empty' => false ) ) as $category ) {
							$category_items[ (int) $category->term_id ] = $category->name;
						}

						// 投稿ページに割り当てた固定ページは一覧として表示されるため、指定しても効かない
						$page_items = array();
						foreach ( get_pages( array( 'exclude' => array( (int) get_option( 'page_for_posts' ) ) ) ) as $page ) {
							$page_items[ (int) $page->ID ] = '' !== $page->post_title ? $page->post_title : '（タイトルなし）';
						}

						$this->render_text_selection_checklist( 'categories', 'カテゴリー', $category_items, $settings['text_selection_categories'] ?? array(), $text_selection_on );
						$this->render_text_selection_checklist( 'pages', '固定ページ', $page_items, $settings['text_selection_pages'] ?? array(), $text_selection_on );
						?>
						<div class="nau-form-group">
							<label>
								iframe埋め込み許可ドメイン
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">iframe埋め込みを許可するドメイン（1行に1つ、https://のみ）</span>
								</span>
							</label>
							<textarea name="frame_ancestors_domains" class="large-text" rows="4" placeholder="例: https://example.com"><?php echo esc_textarea( $settings['frame_ancestors_domains'] ?? '' ); ?></textarea>
						</div>

						<?php if ( $settings_manager->is_static_headers_available() ) : ?>
						<div class="nau-form-group">
							<label>
								<input type="checkbox" name="hsts_enabled" value="1" <?php checked( ! empty( $settings['hsts_enabled'] ) ); ?>>
								HTTPSを強制する（HSTS）
								<span class="nau-tooltip-wrapper">
									<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
									<span class="nau-tooltip-content" role="tooltip">CarryPodが生成する_headersに、ブラウザへHTTPSでの接続を記憶させるヘッダーを追加します。WordPress自体には出力しません。<br>一度記憶されると期間内はhttpに戻せないため、HTTPSで公開できていることを確認してから有効にしてください</span>
								</span>
							</label>
						</div>
						<div id="mati-hsts-group" <?php echo empty( $settings['hsts_enabled'] ) ? 'style="display:none;"' : ''; ?>>
							<div class="nau-form-group">
								<label>
									期間（日）
									<span class="nau-tooltip-wrapper">
										<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
										<span class="nau-tooltip-content" role="tooltip">ブラウザがHTTPSでの接続を記憶する期間です。0にすると記憶を解除します</span>
									</span>
								</label>
								<input type="number" name="hsts_days" class="regular-text" min="0" step="1" value="<?php echo esc_attr( (string) ( $settings['hsts_days'] ?? 183 ) ); ?>">
							</div>
						</div>
						<?php else : ?>
						<?php // 項目を出さないときも、保存済みの値を引き継ぐ ?>
						<input type="hidden" name="hsts_enabled" value="<?php echo empty( $settings['hsts_enabled'] ) ? '' : '1'; ?>">
						<input type="hidden" name="hsts_days" value="<?php echo esc_attr( (string) ( $settings['hsts_days'] ?? 183 ) ); ?>">
						<?php endif; ?>

					</div>
				</div>

				<?php $this->render_media_header_guide( $settings_manager->get_header_sets( $settings )['media'] ); ?>

				<div class="nau-form-actions">
					<button type="submit" class="button button-primary" id="mati-save-button" <?php echo $cp_is_running ? 'disabled' : ''; ?>>
						設定を保存
					</button>
					<button type="button" class="button button-danger" id="mati-reset-button" <?php echo $cp_is_running ? 'disabled' : ''; ?>>
						設定をリセット
					</button>
					<button type="button" class="button" id="mati-export-settings">
						設定をエクスポート
					</button>
					<button type="button" class="button" id="mati-import-settings" <?php echo $cp_is_running ? 'disabled' : ''; ?>>
						設定をインポート
					</button>
					<input type="file" id="mati-import-file" accept=".json" style="display:none;">
					<span class="spinner"></span>
				</div>

			</form>

			<div class="nau-version-info">
				Mati <a href="https://github.com/villyoshioka/mati/releases/tag/v<?php echo esc_attr( MATI_VERSION ); ?>" target="_blank" rel="noopener noreferrer">v<?php echo esc_html( MATI_VERSION ); ?></a>
			</div>

		</div>
		<?php
	}

	/**
	 * テキスト選択禁止の対象を選ぶチェックリスト（カテゴリー・固定ページ共通）
	 *
	 * 11件目以降は折りたたむ。ただし折りたたみ対象に選択済みがある場合は最初から展開する。
	 *
	 * @param string             $key      設定キーの末尾（text_selection_{$key}）
	 * @param array<int, string> $items    ID => 表示名
	 * @param mixed              $selected 保存済みのIDの配列
	 */
	private function render_text_selection_checklist( string $key, string $noun, array $items, mixed $selected, bool $text_selection_on ): void {
		$selected_ids  = array_map( 'intval', (array) $selected );
		$visible_limit = 10;
		$extra_count   = max( 0, count( $items ) - $visible_limit );
		$is_collapsed  = $extra_count > 0 && empty( array_intersect( array_slice( array_keys( $items ), $visible_limit ), $selected_ids ) );
		?>
		<div class="nau-form-group">
			<label>
				<span class="mati-text-selection-label" data-noun="<?php echo esc_attr( $noun ); ?>"><?php echo esc_html( ( $text_selection_on ? '制限から除外する' : '制限する' ) . $noun ); ?></span>
				<span class="nau-tooltip-wrapper">
					<span class="nau-tooltip-trigger" tabindex="0" role="button" aria-label="詳細を表示" aria-expanded="false">?</span>
					<span class="nau-tooltip-content" role="tooltip">テキスト選択禁止がONのときはチェックした<?php echo esc_html( $noun ); ?>を制限から除外し、OFFのときはチェックした<?php echo esc_html( $noun ); ?>のみ制限します。ON/OFFを切り替えるとチェックはクリアされます</span>
				</span>
			</label>
			<?php if ( empty( $items ) ) : ?>
				<p class="description"><?php echo esc_html( $noun ); ?>がありません。</p>
			<?php else : ?>
				<div class="mati-checklist<?php echo $is_collapsed ? ' is-collapsed' : ''; ?>">
					<?php foreach ( array_keys( $items ) as $index => $id ) : ?>
						<label class="mati-checklist-item<?php echo $index >= $visible_limit ? ' mati-checklist-extra' : ''; ?>">
							<input type="checkbox" class="mati-text-selection-item" name="<?php echo esc_attr( 'text_selection_' . $key ); ?>[]" value="<?php echo esc_attr( (string) $id ); ?>" <?php checked( in_array( $id, $selected_ids, true ) ); ?>>
							<?php echo esc_html( $items[ $id ] ); ?>
						</label>
					<?php endforeach; ?>
					<?php if ( $extra_count > 0 ) : ?>
						<button type="button" class="mati-checklist-more" data-more-label="残り<?php echo esc_attr( (string) $extra_count ); ?>件を表示" data-less-label="折りたたむ">
							<?php echo $is_collapsed ? '残り' . esc_html( (string) $extra_count ) . '件を表示' : '折りたたむ'; ?>
						</button>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public function ajax_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => '設定変更の権限がありません。' ) );
		}

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mati_nonce' ) ) {
			wp_send_json_error( array( 'message' => 'セキュリティチェックに失敗しました。' ) );
		}

		if ( get_transient( 'cp_manual_running' ) || get_transient( 'cp_auto_running' ) ) {
			wp_send_json_error( array( 'message' => 'Carry Podの静的化実行中は設定を変更できません。' ) );
		}

		$settings_manager = Mati_Settings::get_instance();
		$new_settings     = wp_unslash( $_POST['settings'] ?? array() );

		// 保存前の設定で表示されていた案内を非表示にする（内容が変わると再表示される）
		$hidden_guide = empty( $new_settings['hide_media_header_guide'] ) ? null : $this->build_media_header_guide( $settings_manager->get_header_sets()['media'] );
		unset( $new_settings['hide_media_header_guide'] );

		$bluesky_clear = ! empty( $new_settings['bluesky_clear'] );
		$bluesky_url   = isset( $new_settings['bluesky_profile_url'] ) ? sanitize_text_field( $new_settings['bluesky_profile_url'] ) : '';
		unset( $new_settings['bluesky_clear'] );

		if ( $bluesky_clear ) {
			$new_settings['bluesky_profile_url'] = '';
			$new_settings['bluesky_did']         = '';
		} elseif ( ! empty( $bluesky_url ) ) {
			$bluesky_did = $this->resolve_bluesky_did( $bluesky_url );
			if ( is_wp_error( $bluesky_did ) ) {
				wp_send_json_error( array( 'message' => 'Blueskyアカウントの設定に失敗しました。URLを確認してください。' ) );
				return;
			}
			$new_settings['bluesky_did'] = $bluesky_did;
		} else {
			// 空の場合: 既存の設定を維持（UIではURLを非表示にしているため）
			$current_settings = $settings_manager->get_settings();
			$new_settings['bluesky_profile_url'] = $current_settings['bluesky_profile_url'] ?? '';
			$new_settings['bluesky_did']         = $current_settings['bluesky_did'] ?? '';
		}

		$result = $settings_manager->save_settings( $new_settings );

		if ( $result && null !== $hidden_guide ) {
			update_option( 'mati_media_guide_hidden', $hidden_guide['hash'], false );
		}

		if ( $result ) {
			wp_send_json_success( array( 'message' => '設定を保存しました。' ) );
		} else {
			wp_send_json_error( array( 'message' => '設定の保存に失敗しました。' ) );
		}
	}

	/**
	 * Bluesky プロフィールURLからDIDを解決
	 *
	 * @param string $profile_url BlueskyプロフィールURL
	 * @return string|\WP_Error DID文字列、または失敗時WP_Error
	 */
	private function resolve_bluesky_did( string $profile_url ): string|\WP_Error {
		$profile_url = str_replace(
			array( "\xe2\x80\x98", "\xe2\x80\x99", "\xe2\x80\x9c", "\xe2\x80\x9d" ),
			'',
			$profile_url
		);
		$profile_url = trim( $profile_url );

		$parsed = wp_parse_url( $profile_url );
		if ( ! $parsed || empty( $parsed['path'] ) ) {
			return new WP_Error( 'invalid_url', 'URLの形式が正しくありません。' );
		}

		$path = trim( $parsed['path'], '/' );
		if ( preg_match( '#^profile/(.+)$#', $path, $matches ) ) {
			$handle = $matches[1];
		} else {
			return new WP_Error( 'invalid_url', 'BlueskyプロフィールURLの形式が正しくありません。' );
		}

		$handle = sanitize_text_field( $handle );
		if ( empty( $handle ) ) {
			return new WP_Error( 'invalid_handle', 'ハンドルが取得できません。' );
		}

		$api_url  = 'https://bsky.social/xrpc/com.atproto.identity.resolveHandle?handle=' . urlencode( $handle );
		$response = wp_remote_get( $api_url, array(
			'timeout' => 10,
			'headers' => array(
				'Accept' => 'application/json',
			),
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'api_error', 'Bluesky APIへの接続に失敗しました。' );
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( $status_code !== 200 ) {
			return new WP_Error( 'api_error', 'Bluesky APIからエラーが返されました。' );
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! $data || empty( $data['did'] ) ) {
			return new WP_Error( 'no_did', 'DIDが取得できませんでした。' );
		}

		return sanitize_text_field( $data['did'] );
	}

	public function ajax_reset_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => '設定変更の権限がありません。' ) );
		}

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mati_nonce' ) ) {
			wp_send_json_error( array( 'message' => 'セキュリティチェックに失敗しました。' ) );
		}

		if ( get_transient( 'cp_manual_running' ) || get_transient( 'cp_auto_running' ) ) {
			wp_send_json_error( array( 'message' => 'Carry Podの静的化実行中は設定をリセットできません。' ) );
		}

		$settings_manager = Mati_Settings::get_instance();
		$result           = $settings_manager->reset_settings();

		if ( $result ) {
			wp_send_json_success( array( 'message' => '設定をリセットしました。' ) );
		} else {
			wp_send_json_error( array( 'message' => '設定のリセットに失敗しました。' ) );
		}
	}

	public function ajax_export_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => '設定変更の権限がありません。' ) );
		}

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mati_nonce' ) ) {
			wp_send_json_error( array( 'message' => 'セキュリティチェックに失敗しました。' ) );
		}

		$settings_manager = Mati_Settings::get_instance();
		$json             = $settings_manager->export_settings();

		wp_send_json_success( array( 'data' => $json ) );
	}

	public function ajax_import_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => '設定変更の権限がありません。' ) );
		}

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mati_nonce' ) ) {
			wp_send_json_error( array( 'message' => 'セキュリティチェックに失敗しました。' ) );
		}

		if ( get_transient( 'cp_manual_running' ) || get_transient( 'cp_auto_running' ) ) {
			wp_send_json_error( array( 'message' => 'Carry Podの静的化実行中は設定をインポートできません。' ) );
		}

		if ( ! isset( $_POST['data'] ) ) {
			wp_send_json_error( array( 'message' => 'データが送信されていません。' ) );
		}

		$import_data = wp_unslash( $_POST['data'] );

		$settings_manager = Mati_Settings::get_instance();
		$result           = $settings_manager->import_settings( $import_data );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => '設定をインポートしました。' ) );
	}

	/**
	 * メディアファイル用ヘッダーのサーバー設定案内
	 *
	 * @param array<string, string> $media_headers
	 */
	private function render_media_header_guide( array $media_headers ): void {
		$guide = $this->build_media_header_guide( $media_headers );
		if ( null === $guide ) {
			return;
		}

		$hidden_hash = get_option( 'mati_media_guide_hidden' );
		if ( $hidden_hash === $guide['hash'] ) {
			return;
		}
		// 内容が変わって再表示したら非表示の記録を消す（内容が元に戻っても、再度非表示にするまで表示し続ける）
		if ( false !== $hidden_hash ) {
			delete_option( 'mati_media_guide_hidden' );
		}

		[ 'apache_lines' => $apache_lines, 'nginx' => $nginx ] = $guide;
		?>
		<div class="nau-accordion-section nau-accordion-section--warning" data-section="media-header-guide">
			<button type="button" class="nau-accordion-header"
			        id="header-media-header-guide"
			        aria-expanded="false"
			        aria-controls="accordion-media-header-guide">
				<span class="nau-accordion-title">メディアファイル用ヘッダーの設定</span>
				<span class="nau-accordion-icon" aria-hidden="true"></span>
			</button>
			<div id="accordion-media-header-guide"
			     class="nau-accordion-content"
			     role="region"
			     aria-labelledby="header-media-header-guide"
			     aria-hidden="true">
				<div class="mati-guide-content">
					<p>メディアファイルにヘッダーを付けるには、サーバーの設定に以下を追加してください。<br>設定を変更した場合は、貼り直しが必要です。Carry Pod で静的化して公開する場合は不要です。</p>
					<h4>Apache / LiteSpeed（アップロードフォルダの .htaccess）</h4>
					<textarea class="large-text code" rows="<?php echo esc_attr( (string) count( $apache_lines ) ); ?>" readonly><?php echo esc_textarea( implode( "\n", $apache_lines ) ); ?></textarea>
					<h4>Nginx（server ブロック内）</h4>
					<textarea class="large-text code" rows="<?php echo esc_attr( (string) ( count( $media_headers ) + 2 ) ); ?>" readonly><?php echo esc_textarea( $nginx ); ?></textarea>
					<p>
						<label>
							<input type="checkbox" name="hide_media_header_guide" value="1">
							非表示にする
						</label>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * メディアファイル用ヘッダーのサーバー設定案内の内容
	 *
	 * hash は案内の内容が変わったかどうかの判定に使う（非表示にした時点の内容と比較）。
	 *
	 * @param array<string, string> $media_headers
	 * @return array{apache_lines: string[], nginx: string, hash: string}|null 案内が不要なら null
	 */
	private function build_media_header_guide( array $media_headers ): ?array {
		if ( empty( $media_headers ) ) {
			return null;
		}

		$apache_lines = Mati_Htaccess::build_lines( $media_headers );
		$nginx        = Mati_Htaccess::build_nginx_snippet( $media_headers );

		if ( null === $apache_lines || '' === $nginx ) {
			return null;
		}

		return array(
			'apache_lines' => $apache_lines,
			'nginx'        => $nginx,
			'hash'         => md5( implode( "\n", $apache_lines ) . "\n" . $nginx ),
		);
	}

	public function check_carry_pod_compatibility(): void {
		if ( ! defined( 'CP_VERSION' ) ) {
			return;
		}

		$cp_version = CP_VERSION;

		if ( ! preg_match( '/^\d+\.\d+\.\d+(?:-[a-zA-Z0-9\-]+)?$/', $cp_version ) ) {
			return;
		}

		if ( version_compare( $cp_version, '3.7.0', '>=' ) ) {
			return;
		}

		?>
		<div class="notice notice-warning">
			<p>
				<strong>⚠️ CarryPod連携</strong><br>
				CarryPod 3.7.0以降にアップデートすると、すべての連携機能が有効になります。<br>
				<small>現在: CarryPod <?php echo esc_html( $cp_version ); ?> → 推奨: CarryPod 3.7.0+</small>
			</p>
		</div>
		<?php
	}
}
