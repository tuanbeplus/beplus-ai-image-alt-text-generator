<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package BeplusAiImageAltTextGenerator
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$beplus_alt_text_settings = get_option( 'beplus_ai_image_alt_text_generator_settings', array() );
$beplus_alt_text_cleanup  = is_array( $beplus_alt_text_settings ) && ! empty( $beplus_alt_text_settings['delete_data_on_uninstall'] );

if ( $beplus_alt_text_cleanup ) {
	delete_option( 'beplus_ai_image_alt_text_generator_settings' );
	delete_transient( 'beplus_alt_text_batch_queue' );
	delete_transient( 'beplus_alt_text_scan_stats' );

	// Remove stored backup snapshots from uploads.
	$beplus_alt_text_upload = wp_upload_dir();
	$beplus_alt_text_dir    = trailingslashit( $beplus_alt_text_upload['basedir'] ) . 'beplus-alt-backups';

	if ( is_dir( $beplus_alt_text_dir ) ) {
		$beplus_alt_text_files = glob( trailingslashit( $beplus_alt_text_dir ) . '*' );
		if ( is_array( $beplus_alt_text_files ) ) {
			foreach ( $beplus_alt_text_files as $beplus_alt_text_file ) {
				if ( is_file( $beplus_alt_text_file ) ) {
					unlink( $beplus_alt_text_file );
				}
			}
		}
		@rmdir( $beplus_alt_text_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	// Remove error logs.
	$beplus_alt_text_logs = trailingslashit( $beplus_alt_text_upload['basedir'] ) . 'beplus-alt-logs';

	if ( is_dir( $beplus_alt_text_logs ) ) {
		$beplus_alt_text_log_files = glob( trailingslashit( $beplus_alt_text_logs ) . '*' );
		if ( is_array( $beplus_alt_text_log_files ) ) {
			foreach ( $beplus_alt_text_log_files as $beplus_alt_text_log ) {
				if ( is_file( $beplus_alt_text_log ) ) {
					unlink( $beplus_alt_text_log );
				}
			}
		}
		@rmdir( $beplus_alt_text_logs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
