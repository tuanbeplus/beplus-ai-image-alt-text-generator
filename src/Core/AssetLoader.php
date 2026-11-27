<?php
/**
 * AssetLoader — Enqueues admin stylesheets and scripts with localized REST config.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Core
 */

namespace BeplusAiImageAltTextGenerator\Core;

use BeplusAiImageAltTextGenerator\Providers\ProviderRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the admin stylesheet and the two admin bundles, with the non-sensitive
 * REST payload each of them needs.
 */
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
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		if ( ! apply_filters( HookManager::LOAD_ADMIN_ASSETS, true, $hook_suffix ) ) {
			return;
		}

		$style_path = $this->plugin_dir . 'admin/css/admin.css';
		wp_enqueue_style(
			'beplus-alt-admin',
			$this->plugin_url . 'admin/css/admin.css',
			array( 'dashicons' ),
			file_exists( $style_path ) ? (string) filemtime( $style_path ) : $this->version
		);

		$settings = beplus_ai_image_alt_text_generator_get_settings();

		// Only a boolean: the browser must be able to refuse a doomed run without
		// ever seeing the API key.
		$beplus_registry = $this->container->get( ProviderRegistry::class );
		$beplus_provider = $beplus_registry instanceof ProviderRegistry
			? $beplus_registry->get_active_provider()
			: null;
		$beplus_ready     = $beplus_provider && $beplus_provider->is_configured();

		// Never expose API keys to the browser; only non-sensitive values are localized.
		$localized = array(
			'restUrl'  => esc_url_raw( rest_url( 'beplus-ai-image-alt-text-generator/v1/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'settings' => array(
				'batch_size'      => (int) ( $settings['batch_size'] ?? 10 ),
				'concurrency'     => (int) ( $settings['concurrency'] ?? 5 ),
				'throttle_ms'     => (int) ( $settings['throttle_ms'] ?? 300 ),
				'time_budget'     => (int) ( $settings['time_budget'] ?? 15 ),
				'images_per_page' => (int) ( $settings['images_per_page'] ?? 50 ),
				'orderby'         => (string) ( $settings['orderby'] ?? 'date' ),
				'order'           => (string) ( $settings['order'] ?? 'desc' ),
				'missing_only'    => ! empty( $settings['missing_only'] ),
			),
			'provider' => array(
				'id'          => $beplus_provider ? $beplus_provider->get_id() : '',
				'name'        => $beplus_provider ? $beplus_provider->get_name() : '',
				'configured'  => (bool) $beplus_ready,
				'settingsUrl' => admin_url( 'admin.php?page=beplus-ai-image-alt-text-generator-settings&tab=providers' ),
			),
			'icons'    => array(
				'sparkles' => beplus_ai_image_alt_text_generator_icon( 'sparkles' ),
			),
			'i18n'     => array(
				'generating'    => __( 'Generating...', 'beplus-ai-image-alt-text-generator' ),
				'completed'     => __( 'All images generated.', 'beplus-ai-image-alt-text-generator' ),
				'cancelled'     => __( 'Generation stopped.', 'beplus-ai-image-alt-text-generator' ),
				'testing'       => __( 'Testing connection...', 'beplus-ai-image-alt-text-generator' ),
				'connected'     => __( 'Connected', 'beplus-ai-image-alt-text-generator' ),
				'confirmRollback' => __( 'Are you sure you want to rollback this snapshot? This will overwrite the current alt texts with snapshot values.', 'beplus-ai-image-alt-text-generator' ),
				'confirmDelete' => __( 'Are you sure you want to delete this backup snapshot?', 'beplus-ai-image-alt-text-generator' ),
				'applySuccess'  => __( 'Applied successfully!', 'beplus-ai-image-alt-text-generator' ),
				'requestFailed' => __( 'Request failed. Please try again.', 'beplus-ai-image-alt-text-generator' ),
				'pickImages'    => __( 'Select at least one image first.', 'beplus-ai-image-alt-text-generator' ),
				'noImages'      => __( 'No images matched this filter.', 'beplus-ai-image-alt-text-generator' ),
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
				'confirmClearAlt' => __( 'Delete alt text for every image matching this filter? A snapshot is created first. Page content is not changed.', 'beplus-ai-image-alt-text-generator' ),
				'confirmClearAltAgain' => __( 'This cannot be undone from the table. Confirm again to clear alt text.', 'beplus-ai-image-alt-text-generator' ),
				'clearedAlt' => __( 'Alt text cleared.', 'beplus-ai-image-alt-text-generator' ),
				'generateAlt' => __( 'Generate alt text', 'beplus-ai-image-alt-text-generator' ),
				'generatingAlt' => __( 'Generating alt text…', 'beplus-ai-image-alt-text-generator' ),
				'altGenerated' => __( 'Alt text generated.', 'beplus-ai-image-alt-text-generator' ),
				'altFailed' => __( 'Alt text generation failed.', 'beplus-ai-image-alt-text-generator' ),
				'waitForScan' => __( 'Wait for the current run to finish first.', 'beplus-ai-image-alt-text-generator' ),
				'saveFailed' => __( 'Could not save the alt text.', 'beplus-ai-image-alt-text-generator' ),
				'dismiss' => __( 'Dismiss', 'beplus-ai-image-alt-text-generator' ),
				'backupView' => __( 'View file', 'beplus-ai-image-alt-text-generator' ),
				'backupLoadFail' => __( 'Could not load this backup file.', 'beplus-ai-image-alt-text-generator' ),
				/* translators: %s: number of images that were generated. */
				'finishedOk' => __( 'All %s images generated.', 'beplus-ai-image-alt-text-generator' ),
				/* translators: 1: number of images generated, 2: number of images that failed. */
				'finishedMixed' => __( 'Finished: %1$s succeeded, %2$s failed.', 'beplus-ai-image-alt-text-generator' ),
				/* translators: %s: number of images that failed. */
				'finishedFailed' => __( 'Nothing was generated: %s images failed.', 'beplus-ai-image-alt-text-generator' ),
				/* translators: %s: number of images that were not processed. */
				'skipped' => __( '%s images were not processed.', 'beplus-ai-image-alt-text-generator' ),
				/* translators: %s: number of images that were not processed. */
				'notProcessed' => __( '%s images were not processed.', 'beplus-ai-image-alt-text-generator' ),
				'configError' => __( 'Generation stopped: the AI provider is not configured.', 'beplus-ai-image-alt-text-generator' ),
				/* translators: %s: name of the AI provider selected in the settings. */
				'providerNotConfigured' => __( '%s is not configured, so nothing was sent.', 'beplus-ai-image-alt-text-generator' ),
				'addApiKey' => __( 'Add its API key in Settings → API Providers, then try again.', 'beplus-ai-image-alt-text-generator' ),
				/* translators: %s: number of consecutive failed images that stopped the run. */
				'tooManyErrors' => __( 'Generation stopped after %s failed images in a row.', 'beplus-ai-image-alt-text-generator' ),
				'loading' => __( 'Loading images…', 'beplus-ai-image-alt-text-generator' ),
				'preparingSnapshot' => __( 'Creating backup snapshot…', 'beplus-ai-image-alt-text-generator' ),
				/* translators: 1: first row number, 2: last row number, 3: total number of images. */
				'showing' => __( 'Showing %1$s–%2$s of %3$s images', 'beplus-ai-image-alt-text-generator' ),
				'goToPage' => __( 'Go to', 'beplus-ai-image-alt-text-generator' ),
				'resumeHint' => __( 'With the "Show" filter set to "All images", a reload restarts the whole list instead of continuing where it stopped.', 'beplus-ai-image-alt-text-generator' ),
				'rateLimited' => __( 'Provider rate limit — slowing down', 'beplus-ai-image-alt-text-generator' ),
				/* translators: %s: local time the daily free allowance resets. */
				'quotaExhausted' => __( 'The daily free limit was reached. It resets at %s.', 'beplus-ai-image-alt-text-generator' ),
				'analysingSite' => __( 'Reading this site…', 'beplus-ai-image-alt-text-generator' ),
				'siteAnalysed' => __( 'Analysed', 'beplus-ai-image-alt-text-generator' ),
				'siteAnalysedHint' => __( 'Review the prompt below, then save.', 'beplus-ai-image-alt-text-generator' ),
				'modelNoVision' => __( 'The selected model cannot read images. Choose a vision model in Settings → API Providers.', 'beplus-ai-image-alt-text-generator' ),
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
