<?php
/**
 * BackupManager — Manages snapshots, backups, and 1-click rollback of alt text.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Storage
 */

namespace BeplusAiImageAltTextGenerator\Storage;

use BeplusAiImageAltTextGenerator\Core\HookManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BackupManager {

	/**
	 * Backup folder name inside wp-content/uploads.
	 */
	public const BACKUP_DIR = 'beplus-alt-backups';

	/**
	 * Get absolute path to backup directory.
	 *
	 * @return string
	 */
	public static function get_backup_dir(): string {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . self::BACKUP_DIR;

		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		// Protect the directory on both Apache 2.2/2.4 and PHP-driven stacks.
		$index_file = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index_file ) ) {
			file_put_contents( $index_file, '<?php // Silence is golden.' );
		}

		$htaccess_file = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess_file ) ) {
			file_put_contents( $htaccess_file, "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n" );
		}

		return $dir;
	}

	/**
	 * Create a backup snapshot of existing alt text for an array of attachment IDs.
	 *
	 * @param array<int> $attachment_ids Attachment IDs being updated.
	 * @param string     $note           Optional label/note.
	 * @return array{success: bool, backup_id: string, file: string, count: int, error?: string}
	 */
	public static function create_snapshot( array $attachment_ids, string $note = '' ): array {
		if ( empty( $attachment_ids ) ) {
			return array(
				'success'   => false,
				'backup_id' => '',
				'file'      => '',
				'count'     => 0,
				'error'     => 'No attachment IDs provided.',
			);
		}

		$backup_dir = self::get_backup_dir();
		$backup_id  = 'backup-' . gmdate( 'Y-m-d-His' ) . '-' . wp_generate_password( 6, false, false );
		$file_path  = trailingslashit( $backup_dir ) . $backup_id . '.json';

		$items = array();
		foreach ( $attachment_ids as $id ) {
			$id = (int) $id;
			$items[ $id ] = get_post_meta( $id, '_wp_attachment_image_alt', true ) ?: '';
		}

		$payload = array(
			'backup_id' => $backup_id,
			'created'   => gmdate( 'c' ),
			'total'     => count( $items ),
			'note'      => $note,
			'items'     => $items,
		);

		$written = file_put_contents( $file_path, wp_json_encode( $payload, JSON_PRETTY_PRINT ) );

		if ( false === $written ) {
			return array(
				'success'   => false,
				'backup_id' => '',
				'file'      => '',
				'count'     => 0,
				'error'     => 'Failed to write backup file.',
			);
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		do_action( HookManager::BACKUP_CREATED, $backup_id, $file_path, count( $items ) );

		return array(
			'success'   => true,
			'backup_id' => $backup_id,
			'file'      => $file_path,
			'count'     => count( $items ),
		);
	}

	/**
	 * List all existing backups.
	 *
	 * @return array<array{id: string, date: string, count: int, note: string, size: string}>
	 */
	public static function get_backups(): array {
		$backup_dir = self::get_backup_dir();
		$files      = glob( trailingslashit( $backup_dir ) . 'backup-*.json' );
		$backups    = array();

		if ( ! is_array( $files ) ) {
			return array();
		}

		rsort( $files ); // Newest first.

		foreach ( $files as $file ) {
			$raw  = file_get_contents( $file );
			$data = json_decode( (string) $raw, true );

			if ( is_array( $data ) && ! empty( $data['backup_id'] ) ) {
				$backups[] = array(
					'id'    => (string) $data['backup_id'],
					'date'  => (string) ( $data['created'] ?? '' ),
					'count' => (int) ( $data['total'] ?? 0 ),
					'note'  => (string) ( $data['note'] ?? '' ),
					'size'  => size_format( filesize( $file ) ?: 0 ),
				);
			}
		}

		return $backups;
	}

	/**
	 * Read one snapshot for display.
	 *
	 * Returns the raw payload plus the resolved file name so the UI can show
	 * what is inside without exposing a filesystem path.
	 *
	 * @param string $backup_id Backup ID.
	 * @return array{success: bool, backup_id: string, file: string, payload?: array<string, mixed>, error?: string}
	 */
	public static function read_backup( string $backup_id ): array {
		$backup_id = sanitize_file_name( $backup_id );
		$path      = trailingslashit( self::get_backup_dir() ) . $backup_id . '.json';

		if ( '' === $backup_id || ! file_exists( $path ) ) {
			return array(
				'success'   => false,
				'backup_id' => $backup_id,
				'file'      => '',
				'error'     => __( 'Backup file not found.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$raw    = file_get_contents( $path );
		$parsed = json_decode( (string) $raw, true );

		if ( ! is_array( $parsed ) ) {
			return array(
				'success'   => false,
				'backup_id' => $backup_id,
				'file'      => basename( $path ),
				'error'     => __( 'Backup file is not valid JSON.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		return array(
			'success'   => true,
			'backup_id' => $backup_id,
			'file'      => basename( $path ),
			'payload'   => $parsed,
		);
	}

	/**
	 * Restore a backup snapshot (Rollback).
	 *
	 * @param string $backup_id Backup ID.
	 * @return array{success: bool, restored: int, pre_restore_id?: string, error?: string}
	 */
	public static function restore_backup( string $backup_id ): array {
		$backup_dir = self::get_backup_dir();
		$file_path  = trailingslashit( $backup_dir ) . sanitize_file_name( $backup_id ) . '.json';

		if ( ! file_exists( $file_path ) ) {
			return array(
				'success'  => false,
				'restored' => 0,
				'error'    => 'Backup file not found.',
			);
		}

		$raw  = file_get_contents( $file_path );
		$data = json_decode( (string) $raw, true );

		if ( ! is_array( $data ) || empty( $data['items'] ) ) {
			return array(
				'success'  => false,
				'restored' => 0,
				'error'    => 'Invalid backup structure.',
			);
		}

		// Snapshot the current values before overwriting them, so a rollback can be
		// undone. The same order as MediaController::snapshot() before a generate run.
		$pre_restore_ids = array_filter( array_map( 'intval', array_keys( $data['items'] ) ) );

		if ( empty( $pre_restore_ids ) ) {
			return array(
				'success'  => false,
				'restored' => 0,
				'error'    => 'The backup contains no attachment IDs.',
			);
		}

		$pre_restore = self::create_snapshot(
			array_values( $pre_restore_ids ),
			/* translators: %s: backup id being restored */
			sprintf( __( 'Before restoring %s', 'beplus-ai-image-alt-text-generator' ), $backup_id )
		);

		// A rollback that cannot be undone must not happen at all.
		if ( empty( $pre_restore['success'] ) ) {
			return array(
				'success'  => false,
				'restored' => 0,
				/* translators: %s: error returned while writing the snapshot */
				'error'    => sprintf( __( 'Could not snapshot the current alt text before restoring, so nothing was changed. %s', 'beplus-ai-image-alt-text-generator' ), (string) ( $pre_restore['error'] ?? '' ) ),
			);
		}

		$restored = 0;
		foreach ( $data['items'] as $attachment_id => $old_alt ) {
			$attachment_id = (int) $attachment_id;
			if ( $attachment_id > 0 ) {
				update_post_meta( $attachment_id, '_wp_attachment_image_alt', (string) $old_alt );
				clean_post_cache( $attachment_id );
				$restored++;
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		do_action( HookManager::BACKUP_RESTORED, $backup_id, $restored );

		return array(
			'success'        => true,
			'restored'       => $restored,
			'pre_restore_id' => (string) ( $pre_restore['backup_id'] ?? '' ),
		);
	}

	/**
	 * Delete a backup.
	 *
	 * @param string $backup_id Backup ID.
	 * @return bool
	 */
	public static function delete_backup( string $backup_id ): bool {
		$backup_dir = self::get_backup_dir();
		$file_path  = trailingslashit( $backup_dir ) . sanitize_file_name( $backup_id ) . '.json';

		if ( file_exists( $file_path ) ) {
			// wp_delete_file() returns void, so the result is read back from disk.
			wp_delete_file( $file_path );

			return ! file_exists( $file_path );
		}

		return false;
	}

	/**
	 * Delete every stored backup snapshot and the backup directory itself.
	 *
	 * @return void
	 */
	public static function delete_all_backups(): void {
		$backup_dir = self::get_backup_dir();
		$files      = glob( trailingslashit( $backup_dir ) . '*' );

		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					wp_delete_file( $file );
				}
			}
		}

		if ( is_dir( $backup_dir ) ) {
			@rmdir( $backup_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uploads/ subdirectory owned by this plugin; WP_Filesystem would need credentials on uninstall.
		}
	}
}
