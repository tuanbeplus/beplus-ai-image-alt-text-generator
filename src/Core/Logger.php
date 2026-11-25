<?php
/**
 * Logger — append-only error log stored under uploads.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Core
 */

namespace BeplusAiImageAltTextGenerator\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Logger {

	/**
	 * Directory name inside wp-content/uploads.
	 */
	public const DIR = 'beplus-alt-logs';

	/**
	 * Rotate the file once it grows past this size (bytes).
	 */
	private const MAX_BYTES = 5242880; // 5 MB.

	/**
	 * Absolute path to the log directory (created and protected on demand).
	 *
	 * @return string
	 */
	public static function get_dir(): string {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . self::DIR;

		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, '<?php // Silence is golden.' );
		}

		$htaccess = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n" );
		}

		return $dir;
	}

	/**
	 * Absolute path to today's log file.
	 *
	 * @return string
	 */
	public static function get_file(): string {
		return trailingslashit( self::get_dir() ) . 'alt-text-' . gmdate( 'Y-m-d' ) . '.log';
	}

	/**
	 * Append one line to the log.
	 *
	 * @param string               $channel Short channel name (e.g. `generate`).
	 * @param string               $message Human-readable message.
	 * @param array<string, mixed> $context Extra structured data.
	 * @return void
	 */
	public static function log( string $channel, string $message, array $context = array() ): void {
		$file = self::get_file();

		if ( file_exists( $file ) && filesize( $file ) > self::MAX_BYTES ) {
			// Rotation of a log file inside uploads/; WP_Filesystem would require
			// credentials in a request that must stay cheap.
			@rename( $file, $file . '.1' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		}

		$parts = array(
			'[' . gmdate( 'Y-m-d H:i:s' ) . ' UTC]',
			'[' . $channel . ']',
			trim( $message ),
		);

		if ( ! empty( $context ) ) {
			$json    = wp_json_encode( $context );
			$parts[] = is_string( $json ) ? $json : '';
		}

		$line = implode( ' ', $parts ) . "\n";

		if ( false === @file_put_contents( $file, $line, FILE_APPEND | LOCK_EX ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return;
		}
	}

	/**
	 * Read the tail of today's log.
	 *
	 * @param int $lines Number of lines to return.
	 * @return array<int, string>
	 */
	public static function read( int $lines = 300 ): array {
		$file = self::get_file();

		if ( ! file_exists( $file ) ) {
			return array();
		}

		$contents = file( $file, FILE_IGNORE_NEW_LINES );
		if ( ! is_array( $contents ) ) {
			return array();
		}

		return array_slice( $contents, -1 * max( 1, $lines ) );
	}

	/**
	 * Delete log files.
	 *
	 * @return void
	 */
	public static function clear(): void {
		$files = glob( trailingslashit( self::get_dir() ) . 'alt-text-*.log*' );

		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					wp_delete_file( $file );
				}
			}
		}
	}

	/**
	 * List existing log files (newest first).
	 *
	 * @return array<int, string>
	 */
	public static function get_files(): array {
		$files = glob( trailingslashit( self::get_dir() ) . 'alt-text-*.log*' );

		if ( ! is_array( $files ) ) {
			return array();
		}

		rsort( $files );

		return $files;
	}
}
