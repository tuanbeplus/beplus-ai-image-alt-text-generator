<?php
/**
 * MediaLibraryIntegration — Media Library (upload.php) column, quick single generate, and auto-generate on upload.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Admin
 */

namespace BeplusAiImageAltTextGenerator\Admin;

use BeplusAiImageAltTextGenerator\Core\AbstractModule;
use BeplusAiImageAltTextGenerator\Batch\BatchProcessor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MediaLibraryIntegration extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'manage_media_columns', array( $this, 'add_alt_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'render_alt_column' ), 10, 2 );
		add_action( 'add_attachment', array( $this, 'handle_auto_generate_on_upload' ) );
	}

	/**
	 * Add custom column to Media Library table.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function add_alt_column( array $columns ): array {
		$columns['beplus_alt_text'] = __( 'Alt Text (AI)', 'beplus-ai-image-alt-text-generator' );
		return $columns;
	}

	/**
	 * Render Alt Text column content.
	 *
	 * @param string $column_name Column name.
	 * @param int    $post_id     Attachment ID.
	 * @return void
	 */
	public function render_alt_column( string $column_name, int $post_id ): void {
		if ( 'beplus_alt_text' !== $column_name || ! wp_attachment_is_image( $post_id ) ) {
			return;
		}

		$alt_text = get_post_meta( $post_id, '_wp_attachment_image_alt', true );

		echo '<div class="beplus-media-col" id="beplus-col-' . esc_attr( $post_id ) . '">';

		// Existing alt text needs no action here: the button is only offered for
		// images that are actually missing one, so the column cannot be used to
		// overwrite text that is already in place.
		if ( ! empty( $alt_text ) ) {
			echo '<span class="beplus-alt-preview">' . esc_html( $alt_text ) . '</span>';
		} else {
			echo '<span class="beplus-badge beplus-badge-danger">' . esc_html__( 'Missing Alt Text', 'beplus-ai-image-alt-text-generator' ) . '</span>';

			echo '<br><button type="button" class="button button-medium beplus-quick-gen-btn" data-attachment-id="' . esc_attr( $post_id ) . '" style="margin-top:4px;">';
			echo beplus_ai_image_alt_text_generator_icon( 'sparkles' ) . '<span class="beplus-btn-label">' . esc_html__( 'Generate AI Alt', 'beplus-ai-image-alt-text-generator' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</button>';
		}

		echo '</div>';
	}

	/**
	 * Automatically generate alt text when a new image attachment is uploaded (if enabled in settings).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public function handle_auto_generate_on_upload( int $attachment_id ): void {
		$settings = beplus_ai_image_alt_text_generator_get_settings();
		if ( empty( $settings['auto_generate_on_upload'] ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return;
		}

		// Run in background if possible or synchronous.
		BatchProcessor::process_single( $attachment_id, $settings, true );
	}
}
