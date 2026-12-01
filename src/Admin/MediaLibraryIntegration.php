<?php
/**
 * MediaLibraryIntegration — Media Library (upload.php) column, quick single generate, and auto-generate on upload.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Admin
 */

namespace BeplusAiImageAltTextGenerator\Admin;

use BeplusAiImageAltTextGenerator\Core\AbstractModule;
use BeplusAiImageAltTextGenerator\Core\Logger;
use BeplusAiImageAltTextGenerator\Batch\BatchProcessor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media Library column, the quick generate button, and the upload hook.
 */
class MediaLibraryIntegration extends AbstractModule {

	/**
	 * How many images a single upload request may auto-generate before deferring.
	 *
	 * A vision call takes 1.5–3 s; past a handful the upload request reaches the
	 * host's `max_execution_time` and dies with no alt text and a broken upload.
	 */
	private const MAX_UPLOAD_PER_REQUEST = 5;

	/**
	 * Attachments already handled during this request.
	 *
	 * A bulk upload fires `add_attachment` once per file inside a single request, and
	 * every snapshot opened a file. One backup for the whole request keeps the write
	 * path reversible without leaving 50 files behind.
	 *
	 * @var array<int, int>
	 */
	private static array $handled_in_request = array();

	/**
	 * Whether the request-wide snapshot already failed.
	 *
	 * Once that happens no file in the same request may be auto-generated, because
	 * none of the writes would be reversible (D-004).
	 *
	 * @var bool
	 */
	private static bool $snapshot_failed = false;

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
	 * Automatically generate alt text when a new image attachment is uploaded.
	 *
	 * Enabled by default so a new install fills its alt text without visiting the
	 * settings screen. Writes to the same meta key as every other path, so it takes a
	 * snapshot first (D-004).
	 *
	 * A bulk upload fires this hook once per file inside one request; the snapshot is
	 * taken once per request, and past a small number of files the work is deferred to
	 * the Bulk Generator instead of risking a timeout in the upload request.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public function handle_auto_generate_on_upload( int $attachment_id ): void {
		$settings = beplus_ai_image_alt_text_generator_get_settings();

		if ( empty( $settings['auto_generate_on_upload'] ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return;
		}

		$first_in_request = empty( self::$handled_in_request );

		// A gallery import would otherwise make dozens of sequential vision calls in
		// the upload request, which times out before it finishes. Leave those to the
		// Bulk Generator, where each request has a time budget.
		if ( count( self::$handled_in_request ) >= self::MAX_UPLOAD_PER_REQUEST ) {
			if ( 0 === count( self::$handled_in_request ) % self::MAX_UPLOAD_PER_REQUEST ) {
				Logger::log(
					'upload',
					'Bulk upload: auto-generation skipped, use the Bulk Generator.',
					array( 'count' => count( self::$handled_in_request ) )
				);
			}

			return;
		}

		// One snapshot for the whole upload request, not one per file.
		if ( $first_in_request ) {
			$snapshot = \BeplusAiImageAltTextGenerator\Storage\BackupManager::create_snapshot(
				array( $attachment_id ),
				'Auto-generated on upload'
			);

			// D-004: no snapshot, no generation. Past the first file in the request
			// the snapshot already exists; if it failed, every later file in this
			// request must be skipped too instead of writing unbacked alt text.
			if ( empty( $snapshot['success'] ) ) {
				self::$snapshot_failed = true;
				Logger::log(
					'upload',
					'Auto-generation skipped: the pre-generation snapshot could not be written.',
					array(
						'attachment_id' => $attachment_id,
						'error'         => (string) ( $snapshot['error'] ?? '' ),
					)
				);

				return;
			}
		}

		// A snapshot that failed earlier in this request keeps failing; stop here
		// rather than retrying it once per uploaded file.
		if ( self::$snapshot_failed ) {
			return;
		}

		self::$handled_in_request[] = $attachment_id;

		BatchProcessor::process_single( $attachment_id, $settings, true );
	}
}
