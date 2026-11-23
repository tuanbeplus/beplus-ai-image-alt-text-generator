<?php
/**
 * Load WordPress with the Local DB socket resolved automatically.
 *
 * Verification snippets used to hard-code a machine-specific socket path, which
 * broke on any other machine. This helper finds it, so a check script is one
 * `require` away:
 *
 *     php -r 'require "bin/wp-bootstrap.php"; echo wp_count_posts( "attachment" )->inherit;'
 *
 * Resolution order:
 *   1. BEPLUS_WP_SOCKET environment variable
 *   2. BEPLUS_WP_ROOT environment variable, then the known Local site root
 *   3. First mysqld.sock under ~/Library/Application Support/Local/run
 *
 * Not part of the distributed plugin (.distignore excludes bin/).
 *
 * @package BeplusAiImageAltTextGenerator
 */

$beplus_root = getenv( 'BEPLUS_WP_ROOT' );
if ( ! $beplus_root ) {
	$beplus_root = '/Users/macbookpro/Local_Sites/beplus-plugins/app/public';
}

if ( ! file_exists( $beplus_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "wp-load.php not found under {$beplus_root}. Set BEPLUS_WP_ROOT.\n" );
	exit( 1 );
}

$beplus_socket = getenv( 'BEPLUS_WP_SOCKET' );

if ( ! $beplus_socket ) {
	$beplus_base = getenv( 'HOME' ) . '/Library/Application Support/Local/run';
	$beplus_hits = glob( $beplus_base . '/*/mysql/mysqld.sock' );

	if ( is_array( $beplus_hits ) && ! empty( $beplus_hits ) ) {
		$beplus_socket = $beplus_hits[0];
	}
}

if ( $beplus_socket ) {
	ini_set( 'mysqli.default_socket', $beplus_socket ); // phpcs:ignore WordPress.PHP.IniSet.Risky
	ini_set( 'pdo_mysql.default_socket', $beplus_socket ); // phpcs:ignore WordPress.PHP.IniSet.Risky
}

require_once $beplus_root . '/wp-load.php';

if ( function_exists( 'wp_set_current_user' ) && ! get_current_user_id() ) {
	wp_set_current_user( 1 );
}
