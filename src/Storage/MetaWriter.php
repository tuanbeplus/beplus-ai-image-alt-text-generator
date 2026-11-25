<?php
/**
 * MetaWriter — Persists generated alt text to WordPress attachment metadata.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Storage
 */

namespace BeplusAiImageAltTextGenerator\Storage;

use BeplusAiImageAltTextGenerator\Core\HookManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MetaWriter {

	/**
	 * Write alt text to attachment.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $alt_text      New alt text.
	 * @return bool
	 */
	public static function update_alt_text( int $attachment_id, string $alt_text ): bool {
		$old_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		$trimmed = trim( $alt_text );

		$updated = update_post_meta( $attachment_id, '_wp_attachment_image_alt', $trimmed );

		clean_post_cache( $attachment_id );

		// update_post_meta() returns false when the stored value is unchanged,
		// which is still a success from the caller's point of view.
		$success = ( false !== $updated ) || ( (string) $old_alt === $trimmed );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		do_action( HookManager::ALT_UPDATED, $attachment_id, $trimmed, $old_alt );

		return $success;
	}

	/**
	 * Get current alt text for attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public static function get_alt_text( int $attachment_id ): string {
		return (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
	}

	/**
	 * Delete alt text for many attachments. Does not touch post content.
	 *
	 * @param array<int, int> $attachment_ids Attachment IDs.
	 * @return int How many rows were deleted.
	 */
	public static function delete_alt_text_bulk( array $attachment_ids ): int {
		$deleted = 0;

		foreach ( array_chunk( array_map( 'intval', $attachment_ids ), 200 ) as $chunk ) {
			foreach ( $chunk as $attachment_id ) {
				if ( $attachment_id <= 0 ) {
					continue;
				}

				if ( delete_post_meta( $attachment_id, '_wp_attachment_image_alt' ) ) {
					++$deleted;
				}

				clean_post_cache( $attachment_id );
			}
		}

		return $deleted;
	}
}
