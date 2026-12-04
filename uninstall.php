<?php
/**
 * プラグインアンインストール時の処理
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'mati_settings' );
delete_option( 'mati_media_guide_hidden' );
delete_option( 'mati_image_sync' );
wp_clear_scheduled_hook( 'mati_image_sync' );
delete_transient( 'mati_force_protection' );
wp_cache_flush();
