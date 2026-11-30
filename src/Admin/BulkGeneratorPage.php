<?php
/**
 * BulkGeneratorPage — Paginated media browser + alt text generation.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Admin
 */

namespace BeplusAiImageAltTextGenerator\Admin;

use BeplusAiImageAltTextGenerator\Core\AbstractModule;
use BeplusAiImageAltTextGenerator\Providers\ProviderRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paginated Media Library browser and alt text generation screen.
 */
class BulkGeneratorPage extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		// Handled via AdminMenu.
	}

	/**
	 * Whether any attachment already has alt text.
	 *
	 * The third setup step: proves the pipeline produced something, rather than just
	 * being configured. Uses a bounded meta query, not a table scan.
	 *
	 * @return bool
	 */
	private function has_generated_alt_text(): bool {
		$found = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => 'image',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'             => array(
					array(
						'key'     => '_wp_attachment_image_alt',
						'value'   => '',
						'compare' => '!=',
					),
				),
			)
		);

		return ! empty( $found );
	}

	/**
	 * Render the page markup.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'beplus-ai-image-alt-text-generator' ) );
		}

		$settings = beplus_ai_image_alt_text_generator_get_settings();

		// The registry resolves the saved provider; it never substitutes one.
		$registry      = $this->container->get( ProviderRegistry::class );
		$provider      = $registry->get_active_provider();
		$is_configured = $provider && $provider->is_configured();
		$can_clear     = function_exists( 'wp_get_environment_type' ) && 'production' !== wp_get_environment_type();

		$per_page         = min( 500, max( 1, (int) ( $settings['images_per_page'] ?? 50 ) ) );
		$per_page_options = array( 25, 50, 100, 200, 500 );

		if ( ! in_array( $per_page, $per_page_options, true ) ) {
			$per_page_options[] = $per_page;
			sort( $per_page_options );
		}

		$settings_url = admin_url( 'admin.php?page=beplus-ai-image-alt-text-generator-settings' );

		$preset_id  = (string) ( $settings['prompt_preset'] ?? 'general' );
		$preset     = \BeplusAiImageAltTextGenerator\Engine\Presets::get( $preset_id );
		$max_length = (int) ( $settings['max_length'] ?? 125 );

		// All providers for the setup select dropdown.
		$all_providers = $registry->get_providers();

		// All presets for the preset select dropdown.
		$all_presets = \BeplusAiImageAltTextGenerator\Engine\Presets::all();

		// Preset readiness: site_brand needs an analysed profile, custom needs
		// at least a system prompt. Used to drive inline warnings in JS.
		$site_profile_ok   = ! empty( $settings['site_system_prompt'] );
		$custom_prompt_ok  = ! empty( $settings['custom_system_prompt'] ) || ! empty( $settings['custom_user_prompt'] );
		$rules_settings_url = esc_url( $settings_url . '&tab=rules' );
		?>
		<div class="wrap beplus-alt-text-wrap">
			<div class="beplus-alt-header" style="<?php echo esc_attr( '--beplus-header-banner: url(' . $this->plugin_url . 'admin/imgs/beplus-ai-alt-text-generator-banner.webp)' ); ?>">
				<div class="beplus-alt-header__content">
					<h1 class="beplus-alt-header__title"><?php esc_html_e( 'Bulk Image Alt Text Generator', 'beplus-ai-image-alt-text-generator' ); ?></h1>
					<p class="beplus-alt-header__subtitle">
						<?php esc_html_e( 'Browse your image library, pick the ones you need, and generate SEO-friendly alt text with Vision AI.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
					<span class="beplus-alt-header__badge"><?php echo esc_html( 'v' . BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_VERSION ); ?></span>
				</div>
			</div>

			<?php
			// Setup card: three inline-editable fields (provider, preset, max length).
			// Each select saves via POST /site/save-setup without navigating away.
			// If the selected provider is unconfigured, an inline warning with a
			// "Go to Settings" link (opens new tab) appears below the field (D-043).
			?>
			<div class="beplus-setup-card" id="beplus-setup-card">
				<div class="beplus-setup-card__head">
					<h2 class="beplus-setup-card__title">
						<?php esc_html_e( 'Generation Setup', 'beplus-ai-image-alt-text-generator' ); ?>
					</h2>
					<span class="beplus-setup-card__hint"><?php esc_html_e( 'Changes save instantly.', 'beplus-ai-image-alt-text-generator' ); ?></span>
				</div>

				<div class="beplus-setup-card__fields">

					<!-- Field: Active Provider -->
					<div class="beplus-setup-field" id="beplus-setup-field-provider">
						<label class="beplus-setup-field__label" for="setup_active_provider">
							<?php esc_html_e( 'AI Provider', 'beplus-ai-image-alt-text-generator' ); ?>
						</label>
						<div class="beplus-setup-field__control">
							<select id="setup_active_provider" class="beplus-select beplus-setup-select"
								data-setup-field="active_provider"
								data-providers-url="<?php echo esc_url( $settings_url . '&tab=providers' ); ?>">
								<?php foreach ( $all_providers as $pid => $pobj ) : ?>
									<option value="<?php echo esc_attr( $pid ); ?>"
										<?php selected( (string) ( $settings['active_provider'] ?? 'beplus_free' ), $pid ); ?>
										data-configured="<?php echo $pobj->is_configured() ? '1' : '0'; ?>"
										data-name="<?php echo esc_attr( $pobj->get_name() ); ?>"
										data-is-free="<?php echo ( 'beplus_free' === $pid ) ? '1' : '0'; ?>">
										<?php echo esc_html( $pobj->get_name() ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<span class="beplus-provider-pill <?php echo $is_configured ? 'is-ready' : 'is-missing'; ?>" id="setup-provider-pill">
								<?php echo $is_configured ? esc_html__( 'Ready', 'beplus-ai-image-alt-text-generator' ) : esc_html__( 'Missing key', 'beplus-ai-image-alt-text-generator' ); ?>
							</span>
						</div>
						<p class="beplus-setup-field__notice<?php echo ( $provider && 'beplus_free' === $provider->get_id() ) ? '' : ' is-hidden'; ?>" id="setup-provider-free-notice">
							<?php esc_html_e( 'Free tier — shared quota across all users. It can slow down or hit rate limits at peak times. For consistent results, connect your own API key.', 'beplus-ai-image-alt-text-generator' ); ?>
							<a href="<?php echo esc_url( $settings_url . '&tab=providers' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Add your own key →', 'beplus-ai-image-alt-text-generator' ); ?></a>
						</p>
						<p class="beplus-setup-field__warning<?php echo ( ! $is_configured && ( ! $provider || 'beplus_free' !== $provider->get_id() ) ) ? '' : ' is-hidden'; ?>" id="setup-provider-warning">
							<?php
							printf(
								/* translators: 1: provider name, 2: Settings URL */
								wp_kses(
									__( '<strong>%1$s</strong> needs an API key. <a href="%2$s" target="_blank" rel="noopener">Go to Settings →</a>', 'beplus-ai-image-alt-text-generator' ),
									array(
										'strong' => array(),
										'a'      => array( 'href' => array(), 'target' => array(), 'rel' => array() ),
									)
								),
								esc_html( $provider ? $provider->get_name() : (string) ( $settings['active_provider'] ?? '' ) ),
								esc_url( $settings_url . '&tab=providers' )
							);
							?>
						</p>
					</div>

					<!-- Field: Prompt Preset -->
					<div class="beplus-setup-field" id="beplus-setup-field-preset">
						<label class="beplus-setup-field__label" for="setup_prompt_preset">
							<?php esc_html_e( 'Prompt Formula', 'beplus-ai-image-alt-text-generator' ); ?>
						</label>
						<div class="beplus-setup-field__control">
							<select id="setup_prompt_preset" class="beplus-select beplus-setup-select"
								data-setup-field="prompt_preset">
								<?php foreach ( $all_presets as $pid => $pdef ) :
									$preset_needs_action = '';
									$preset_action_url   = '';
									if ( 'site_brand' === $pid && ! $site_profile_ok ) :
										$preset_needs_action = 'site_brand';
										$preset_action_url   = $rules_settings_url;
									elseif ( 'custom' === $pid && ! $custom_prompt_ok ) :
										$preset_needs_action = 'custom';
										$preset_action_url   = $rules_settings_url;
									endif;
								?>
									<option value="<?php echo esc_attr( $pid ); ?>"
										<?php selected( $preset_id, $pid ); ?>
										data-desc="<?php echo esc_attr( (string) ( $pdef['description'] ?? '' ) ); ?>"
										data-needs-action="<?php echo esc_attr( $preset_needs_action ); ?>"
										data-action-url="<?php echo esc_url( $preset_action_url ); ?>">
										<?php echo esc_html( $pdef['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
						<p class="beplus-setup-field__desc" id="setup-preset-desc">
							<?php echo esc_html( $preset ? (string) ( $preset['description'] ?? '' ) : '' ); ?>
						</p>
						<p class="beplus-setup-field__warning<?php echo ( 'site_brand' === $preset_id && ! $site_profile_ok ) ? '' : ' is-hidden'; ?>" id="setup-preset-warning-site-brand">
							<?php esc_html_e( 'This preset needs a site analysis first.', 'beplus-ai-image-alt-text-generator' ); ?>
							<a href="<?php echo esc_url( $rules_settings_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Analyse in Settings →', 'beplus-ai-image-alt-text-generator' ); ?></a>
						</p>
						<p class="beplus-setup-field__warning<?php echo ( 'custom' === $preset_id && ! $custom_prompt_ok ) ? '' : ' is-hidden'; ?>" id="setup-preset-warning-custom">
							<?php esc_html_e( 'Custom prompt is empty. Add your system or user prompt in Settings.', 'beplus-ai-image-alt-text-generator' ); ?>
							<a href="<?php echo esc_url( $rules_settings_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Settings →', 'beplus-ai-image-alt-text-generator' ); ?></a>
						</p>
					</div>

					<!-- Field: Max Alt Text Length -->
					<div class="beplus-setup-field" id="beplus-setup-field-maxlength">
						<label class="beplus-setup-field__label" for="setup_max_length">
							<?php esc_html_e( 'Max Alt Text Length', 'beplus-ai-image-alt-text-generator' ); ?>
						</label>
						<div class="beplus-setup-field__control">
							<select id="setup_max_length" class="beplus-select beplus-setup-select"
								data-setup-field="max_length">
								<?php
								$length_options = array( 70, 100, 125, 150, 200, 250, 300 );
								if ( ! in_array( $max_length, $length_options, true ) ) {
									$length_options[] = $max_length;
									sort( $length_options );
								}
								foreach ( $length_options as $len ) :
								?>
									<option value="<?php echo esc_attr( (string) $len ); ?>" <?php selected( $max_length, $len ); ?>>
										<?php
										echo esc_html(
											sprintf(
												/* translators: %d: number of characters */
												__( '%d characters', 'beplus-ai-image-alt-text-generator' ),
												$len
											)
										);
										?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
						<p class="beplus-setup-field__desc">
							<?php esc_html_e( 'Recommended: 70–125 chars for best accessibility and SEO.', 'beplus-ai-image-alt-text-generator' ); ?>
						</p>
					</div>

				</div><!-- /.beplus-setup-card__fields -->

				<div class="beplus-setup-card__status" id="beplus-setup-status" aria-live="polite"></div>

			</div><!-- /#beplus-setup-card -->

			<div class="beplus-alt-card" id="review-panel">
				<div class="beplus-card-header">
					<h2><?php esc_html_e( 'Media Library', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				</div>

				<!-- Toolbar: search, filter, sort, page size -->
				<div class="beplus-filter-bar beplus-media-toolbar">
					<div class="beplus-filter-field beplus-filter-field--search">
						<label for="media_search"><?php esc_html_e( 'Search', 'beplus-ai-image-alt-text-generator' ); ?></label>
						<input type="search" id="media_search" class="beplus-input" autocomplete="off"
							placeholder="<?php esc_attr_e( 'File name, title or product name', 'beplus-ai-image-alt-text-generator' ); ?>">
					</div>

					<div class="beplus-filter-field">
						<label for="media_missing_only"><?php esc_html_e( 'Show', 'beplus-ai-image-alt-text-generator' ); ?></label>
						<select id="media_missing_only" class="beplus-select">
							<option value="all" <?php selected( empty( $settings['missing_only'] ) ); ?>>
								<?php esc_html_e( 'All images', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="missing" <?php selected( ! empty( $settings['missing_only'] ) ); ?>>
								<?php esc_html_e( 'Missing alt text only', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
						</select>
					</div>

					<div class="beplus-filter-field">
						<label for="media_orderby"><?php esc_html_e( 'Sort by', 'beplus-ai-image-alt-text-generator' ); ?></label>
						<select id="media_orderby" class="beplus-select">
							<option value="date|desc" <?php selected( $settings['orderby'] . '|' . $settings['order'], 'date|desc' ); ?>>
								<?php esc_html_e( 'Date added (newest first)', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="date|asc" <?php selected( $settings['orderby'] . '|' . $settings['order'], 'date|asc' ); ?>>
								<?php esc_html_e( 'Date added (oldest first)', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="title|asc" <?php selected( $settings['orderby'] . '|' . $settings['order'], 'title|asc' ); ?>>
								<?php esc_html_e( 'Name (A → Z)', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="title|desc" <?php selected( $settings['orderby'] . '|' . $settings['order'], 'title|desc' ); ?>>
								<?php esc_html_e( 'Name (Z → A)', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
						</select>
					</div>

					<div class="beplus-filter-field">
						<label for="media_per_page"><?php esc_html_e( 'Images per page', 'beplus-ai-image-alt-text-generator' ); ?></label>
						<select id="media_per_page" class="beplus-select">
							<?php foreach ( $per_page_options as $option ) : ?>
								<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $per_page, $option ); ?>>
									<?php echo esc_html( number_format_i18n( $option ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="beplus-filter-field beplus-filter-field--action">
						<button type="button" class="button beplus-btn-reload" id="btn-reload-media">
							<?php echo beplus_ai_image_alt_text_generator_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="beplus-btn-label"><?php esc_html_e( 'Reload', 'beplus-ai-image-alt-text-generator' ); ?></span>
						</button>
					</div>
				</div>

				<!-- Live run monitor -->
				<div class="beplus-progress-wrapper" id="progress-container" style="display:none;">
					<div class="beplus-progress-head">
						<div class="beplus-progress-headline">
							<span class="beplus-progress-percent" id="progress-percent">0%</span>
							<span class="beplus-progress-counts" id="progress-counts">0 / 0</span>
						</div>
						<div class="beplus-progress-stats">
							<span class="beplus-progress-stat is-succeeded">
								<span class="beplus-progress-stat__label"><?php esc_html_e( 'Succeeded', 'beplus-ai-image-alt-text-generator' ); ?></span>
								<span class="beplus-progress-stat__value" id="progress-success-count">0</span>
							</span>
							<span class="beplus-progress-stat is-errors">
								<span class="beplus-progress-stat__label"><?php esc_html_e( 'Errors', 'beplus-ai-image-alt-text-generator' ); ?></span>
								<span class="beplus-progress-stat__value" id="progress-error-count">0</span>
							</span>
							<span class="beplus-progress-stat">
								<span class="beplus-progress-stat__label"><?php esc_html_e( 'Remaining', 'beplus-ai-image-alt-text-generator' ); ?></span>
								<span class="beplus-progress-stat__value" id="progress-remaining-count">0</span>
							</span>
							<span class="beplus-progress-stat">
								<span class="beplus-progress-stat__label"><?php esc_html_e( 'Speed', 'beplus-ai-image-alt-text-generator' ); ?></span>
								<span class="beplus-progress-stat__value" id="progress-speed">—</span>
							</span>
							<span class="beplus-progress-stat">
								<span class="beplus-progress-stat__label"><?php esc_html_e( 'Time left', 'beplus-ai-image-alt-text-generator' ); ?></span>
								<span class="beplus-progress-stat__value" id="progress-eta">—</span>
							</span>
							<span class="beplus-progress-stat">
								<span class="beplus-progress-stat__label"><?php esc_html_e( 'Processed', 'beplus-ai-image-alt-text-generator' ); ?></span>
								<span class="beplus-progress-stat__value" id="progress-done-count">0</span>
							</span>
						</div>
					</div>

					<div class="beplus-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="progress-bar">
						<div class="beplus-progress-fill" id="progress-fill" style="width: 0%;"></div>
					</div>

					<div class="beplus-progress-row">
						<span class="beplus-progress-current" id="progress-current-info" aria-live="polite"></span>
						<button type="button" class="button button-small" id="btn-cancel-generating" style="display:none;">
							<?php esc_html_e( 'Stop', 'beplus-ai-image-alt-text-generator' ); ?>
						</button>
					</div>
				</div>

				<div class="beplus-table-actions" id="table-actions">
					<div class="beplus-table-actions__buttons">
						<button type="button" class="button" id="btn-generate-selected" disabled>
							<?php echo beplus_ai_image_alt_text_generator_icon( 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php esc_html_e( 'Generate Selected', 'beplus-ai-image-alt-text-generator' ); ?>
							<span class="beplus-count-badge" id="selected-count">0</span>
						</button>
						<button type="button" class="button button-primary" id="btn-generate-all">
							<?php echo beplus_ai_image_alt_text_generator_icon( 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php esc_html_e( 'Generate All', 'beplus-ai-image-alt-text-generator' ); ?>
							<span class="beplus-count-badge" id="total-count">0</span>
						</button>
					</div>

					<?php if ( $can_clear ) : ?>
						<div class="beplus-table-actions__tool">
							<button type="button" class="button-link" id="btn-clear-alt">
								<?php esc_html_e( 'Clear alt text matching this filter', 'beplus-ai-image-alt-text-generator' ); ?>
							</button>
							<span class="beplus-table-actions__hint"><?php esc_html_e( 'Local and staging only. Snapshots first; page content is not edited.', 'beplus-ai-image-alt-text-generator' ); ?></span>
						</div>
					<?php endif; ?>
				</div>

				<div class="beplus-table-responsive">
					<table class="wp-list-table widefat fixed striped" id="review-table">
						<thead>
							<tr>
								<th class="check-column">
									<input type="checkbox" id="check-all-images" aria-label="<?php esc_attr_e( 'Select all images on this page', 'beplus-ai-image-alt-text-generator' ); ?>">
								</th>
								<th class="beplus-col-no"><?php esc_html_e( '#', 'beplus-ai-image-alt-text-generator' ); ?></th>
								<th class="beplus-col-thumb"><?php esc_html_e( 'Image', 'beplus-ai-image-alt-text-generator' ); ?></th>
								<th><?php esc_html_e( 'Context', 'beplus-ai-image-alt-text-generator' ); ?></th>
								<th class="beplus-col-current"><?php esc_html_e( 'Current Alt Text', 'beplus-ai-image-alt-text-generator' ); ?></th>
								<th class="beplus-col-gen"><?php esc_html_e( 'Generated Alt Text', 'beplus-ai-image-alt-text-generator' ); ?></th>
								<th class="beplus-col-status"><?php esc_html_e( 'Status', 'beplus-ai-image-alt-text-generator' ); ?></th>
								<th class="beplus-col-action"><?php esc_html_e( 'Action', 'beplus-ai-image-alt-text-generator' ); ?></th>
							</tr>
						</thead>
						<tbody id="review-table-body">
							<!-- Filled by JS after the page loads. -->
						</tbody>
					</table>
				</div>

				<div class="beplus-pagination" id="media-pagination">
					<span class="beplus-pagination__summary" id="pagination-summary" aria-live="polite"></span>
					<nav class="beplus-pagination__nav" id="pagination-nav" aria-label="<?php esc_attr_e( 'Media pages', 'beplus-ai-image-alt-text-generator' ); ?>"></nav>
				</div>
			</div>

			<button type="button" class="beplus-scroll-top" id="beplus-scroll-top" hidden
				aria-label="<?php esc_attr_e( 'Back to top of the image table', 'beplus-ai-image-alt-text-generator' ); ?>"
				title="<?php esc_attr_e( 'Back to top', 'beplus-ai-image-alt-text-generator' ); ?>">
				<?php echo beplus_ai_image_alt_text_generator_icon( 'up' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
		</div>
		<?php
	}
}
