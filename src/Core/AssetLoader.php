<?php
/**
 * AssetLoader — Enqueues admin stylesheets and scripts with localized REST config.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Core
 */

namespace BeplusAiImageAltTextGenerator\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AssetLoader extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueue admin styles and scripts on the pages that need them.
	 *
	 * @param string $hook_suffix Admin page hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		$is_plugin_page     = ( false !== strpos( $hook_suffix, 'beplus-ai-image-alt-text-generator' ) );
		$is_settings_page   = $is_plugin_page && ( false !== strpos( $hook_suffix, '-settings' ) );
		$is_generator_page  = $is_plugin_page && ! $is_settings_page;
		$is_media_page      = ( 'upload.php' === $hook_suffix );

		// Single attachment edit screen (post.php?post=X&action=edit), where the
		// "Generate alt" button sits under the Alternative Text textarea.
		$screen              = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_attachment_edit = $screen && 'post' === $screen->base && 'attachment' === $screen->post_type;

		// The Media Library modal opens from the post/term/widget editors too, and
		// the alt button is injected inside it, so the bundle must follow.
		$media_modal_screens = array( 'post.php', 'post-new.php', 'edit.php', 'term.php', 'edit-tags.php', 'widgets.php', 'customize.php' );
		$has_media_modal     = in_array( $hook_suffix, $media_modal_screens, true );

		$load_settings  = $is_settings_page;
		$load_generator = $is_generator_page || $is_media_page || $is_attachment_edit || $has_media_modal;

		if ( ! $load_settings && ! $load_generator ) {
			return;
		}

		/**
		 * Filter whether to load admin assets.
		 *
		 * @param bool   $should_load
		 * @param string $hook_suffix
		 */
		if ( ! apply_filters( HookManager::LOAD_ADMIN_ASSETS, true, $hook_suffix ) ) {
			return;
		}

		$style_path = $this->plugin_dir . 'admin/css/admin.css';
		wp_enqueue_style(
			'beplus-alt-admin',
			$this->plugin_url . 'admin/css/admin.css',
			array(),
			file_exists( $style_path ) ? (string) filemtime( $style_path ) : $this->version
		);

		$settings = beplus_ai_image_alt_text_generator_get_settings();

		// Never expose API keys to the browser; only non-sensitive values are localized.
		$localized = array(
			'restUrl'  => esc_url_raw( rest_url( 'beplus-ai-image-alt-text-generator/v1/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'settings' => array(
				'batch_size'  => (int) ( $settings['batch_size'] ?? 10 ),
				'throttle_ms' => (int) ( $settings['throttle_ms'] ?? 300 ),
				'default_scope' => (string) ( $settings['default_scope'] ?? 'all_linked' ),
				'missing_only'  => ! empty( $settings['missing_only'] ),
			),
			'icons'    => array(
				'sparkles' => beplus_ai_image_alt_text_generator_icon( 'sparkles' ),
			),
			'i18n'     => array(
				'scanning'      => __( 'Scanning images...', 'beplus-ai-image-alt-text-generator' ),
				'scanImages'    => __( 'Scan Images', 'beplus-ai-image-alt-text-generator' ),
				'generating'    => __( 'Generating...', 'beplus-ai-image-alt-text-generator' ),
				'completed'     => __( 'All images generated.', 'beplus-ai-image-alt-text-generator' ),
				'cancelled'     => __( 'Generation stopped.', 'beplus-ai-image-alt-text-generator' ),
				'testing'       => __( 'Testing connection...', 'beplus-ai-image-alt-text-generator' ),
				'connected'     => __( 'Connected', 'beplus-ai-image-alt-text-generator' ),
				'confirmRollback' => __( 'Are you sure you want to rollback this snapshot? This will overwrite the current alt texts with snapshot values.', 'beplus-ai-image-alt-text-generator' ),
				'confirmDelete' => __( 'Are you sure you want to delete this backup snapshot?', 'beplus-ai-image-alt-text-generator' ),
				'applySuccess'  => __( 'Applied successfully!', 'beplus-ai-image-alt-text-generator' ),
				'requestFailed' => __( 'Request failed. Please try again.', 'beplus-ai-image-alt-text-generator' ),
				'pickTarget'    => __( 'Select at least one post type or taxonomy first.', 'beplus-ai-image-alt-text-generator' ),
				'pickImages'    => __( 'Select at least one image first.', 'beplus-ai-image-alt-text-generator' ),
				'noImages'      => __( 'No images matched this scope.', 'beplus-ai-image-alt-text-generator' ),
				'pending'       => __( 'Pending', 'beplus-ai-image-alt-text-generator' ),
				'saved'         => __( 'Saved', 'beplus-ai-image-alt-text-generator' ),
				'error'         => __( 'Error', 'beplus-ai-image-alt-text-generator' ),
				'empty'         => __( '(empty)', 'beplus-ai-image-alt-text-generator' ),
				'generate'      => __( 'Generate', 'beplus-ai-image-alt-text-generator' ),
				'regenerate'    => __( 'Regenerate', 'beplus-ai-image-alt-text-generator' ),
				'save'          => __( 'Save', 'beplus-ai-image-alt-text-generator' ),
				'saving'        => __( 'Saving...', 'beplus-ai-image-alt-text-generator' ),
				'genPlaceholder' => __( 'Generated alt text will appear here.', 'beplus-ai-image-alt-text-generator' ),
				'generateAiAlt' => __( 'Generate AI Alt', 'beplus-ai-image-alt-text-generator' ),
				'updated'       => __( 'Updated!', 'beplus-ai-image-alt-text-generator' ),
				'logsRefreshed' => __( 'Log refreshed.', 'beplus-ai-image-alt-text-generator' ),
				'logsCleared'   => __( 'Log cleared.', 'beplus-ai-image-alt-text-generator' ),
				'confirmClearLogs' => __( 'Delete all log files? This cannot be undone.', 'beplus-ai-image-alt-text-generator' ),
				'confirmClearAlt' => __( 'Delete alt text for every image in this scan? A snapshot is created first. Page content is not changed.', 'beplus-ai-image-alt-text-generator' ),
				'confirmClearAltAgain' => __( 'This cannot be undone from the table. Confirm again to clear alt text.', 'beplus-ai-image-alt-text-generator' ),
				'clearedAlt' => __( 'Alt text cleared.', 'beplus-ai-image-alt-text-generator' ),
				'discovering' => __( 'Looking for images in content and builders…', 'beplus-ai-image-alt-text-generator' ),
				'discoveryDone' => __( 'Scan finished.', 'beplus-ai-image-alt-text-generator' ),
				'stopScan' => __( 'Stop scan', 'beplus-ai-image-alt-text-generator' ),
				'resumeGeneration' => __( 'Continue generation', 'beplus-ai-image-alt-text-generator' ),
				'generateAlt' => __( 'Generate alt text', 'beplus-ai-image-alt-text-generator' ),
				'generatingAlt' => __( 'Generating alt text…', 'beplus-ai-image-alt-text-generator' ),
				'altGenerated' => __( 'Alt text generated.', 'beplus-ai-image-alt-text-generator' ),
				'altFailed' => __( 'Alt text generation failed.', 'beplus-ai-image-alt-text-generator' ),
				'scanCapped' => __( 'Showing the first %d images of this scope (Max Images per Scan).', 'beplus-ai-image-alt-text-generator' ),
				'waitForScan' => __( 'Wait for the scan to finish first.', 'beplus-ai-image-alt-text-generator' ),
				'unresolvedUrls' => __( 'image URLs were not in the media library (theme files, hotlinks, or renamed CDN paths).', 'beplus-ai-image-alt-text-generator' ),
			),
		);

		if ( $load_settings ) {
			$settings_script_path = $this->plugin_dir . 'admin/js/admin-settings.js';
			wp_enqueue_script(
				'beplus-alt-settings',
				$this->plugin_url . 'admin/js/admin-settings.js',
				array( 'jquery' ),
				file_exists( $settings_script_path ) ? (string) filemtime( $settings_script_path ) : $this->version,
				true
			);
			wp_localize_script( 'beplus-alt-settings', 'beplusAltText', $localized );
		}

		if ( $load_generator ) {
			$generator_script_path = $this->plugin_dir . 'admin/js/bulk-generator.js';
			wp_enqueue_script(
				'beplus-alt-generator',
				$this->plugin_url . 'admin/js/bulk-generator.js',
				array( 'jquery' ),
				file_exists( $generator_script_path ) ? (string) filemtime( $generator_script_path ) : $this->version,
				true
			);
			wp_localize_script( 'beplus-alt-generator', 'beplusAltText', $localized );
		}
	}
}
