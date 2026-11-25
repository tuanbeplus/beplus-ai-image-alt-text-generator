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
	delete_option( 'beplus_alt_text_background_job' );
	delete_option( 'beplus_alt_text_legacy_queue_cleaned' );
	delete_transient( 'beplus_alt_text_batch_queue' );
	delete_transient( 'beplus_alt_text_scan_stats' );
	delete_transient( 'beplus_alt_text_queue_tick' );
	wp_clear_scheduled_hook( 'beplus_alt_text_background_tick' );

	global $wpdb;
	// The per-user scan state was removed with the scan step (D-031); the delete
	// stays so an install upgraded from an older release is cleaned up once.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => 'beplus_alt_text_scan_state' ) );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'beplus_alt_text_background_tick', array(), 'beplus-alt-text' );
	}

	// Remove stored backup snapshots from uploads.
	$beplus_alt_text_upload = wp_upload_dir();
	$beplus_alt_text_dir    = trailingslashit( $beplus_alt_text_upload['basedir'] ) . 'beplus-alt-backups';

	if ( is_dir( $beplus_alt_text_dir ) ) {
		$beplus_alt_text_files = glob( trailingslashit( $beplus_alt_text_dir ) . '*' );
		if ( is_array( $beplus_alt_text_files ) ) {
			foreach ( $beplus_alt_text_files as $beplus_alt_text_file ) {
				if ( is_file( $beplus_alt_text_file ) ) {
					wp_delete_file( $beplus_alt_text_file );
				}
			}
		}
		@rmdir( $beplus_alt_text_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uploads/ subdirectory created by this plugin; WP_Filesystem needs credentials during uninstall.
	}

	// Remove error logs.
	$beplus_alt_text_logs = trailingslashit( $beplus_alt_text_upload['basedir'] ) . 'beplus-alt-logs';

	if ( is_dir( $beplus_alt_text_logs ) ) {
		$beplus_alt_text_log_files = glob( trailingslashit( $beplus_alt_text_logs ) . '*' );
		if ( is_array( $beplus_alt_text_log_files ) ) {
			foreach ( $beplus_alt_text_log_files as $beplus_alt_text_log ) {
				if ( is_file( $beplus_alt_text_log ) ) {
					wp_delete_file( $beplus_alt_text_log );
				}
			}
		}
		@rmdir( $beplus_alt_text_logs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uploads/ subdirectory created by this plugin; WP_Filesystem needs credentials during uninstall.
	}
}
