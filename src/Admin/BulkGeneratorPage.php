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

		$preset_id    = (string) ( $settings['prompt_preset'] ?? 'general' );
		$preset       = \BeplusAiImageAltTextGenerator\Engine\Presets::get( $preset_id );
		$preset_label = $preset ? (string) $preset['label'] : $preset_id;
		$max_length   = (int) ( $settings['max_length'] ?? 125 );

		// Setup state drives both the summary card and the first-run overlay.
		$setup = array(
			'provider' => (bool) $is_configured,
			'preset'   => null !== $preset,
			'run'      => $this->has_generated_alt_text(),
		);
		$setup_done = ! in_array( false, $setup, true );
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
			// Setup summary. A new install lands here without visiting Settings, so the
			// three values that decide the output are shown in place, each linked to the
			// tab that owns it (D-043).
			?>
			<div class="beplus-setup-summary" id="beplus-setup-summary">
				<div class="beplus-setup-summary__head">
					<h2 class="beplus-setup-summary__title"><?php esc_html_e( 'Setup', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<a class="beplus-setup-summary__link" href="<?php echo esc_url( $settings_url ); ?>">
						<?php esc_html_e( 'Open settings', 'beplus-ai-image-alt-text-generator' ); ?>
					</a>
				</div>
				<ul class="beplus-setup-summary__list">
					<li>
						<span class="beplus-setup-summary__label"><?php esc_html_e( 'Active provider', 'beplus-ai-image-alt-text-generator' ); ?></span>
						<span class="beplus-setup-summary__value">
							<?php echo esc_html( $provider ? $provider->get_name() : __( 'None', 'beplus-ai-image-alt-text-generator' ) ); ?>
							<span class="beplus-provider-pill <?php echo $is_configured ? 'is-ready' : 'is-missing'; ?>">
								<?php echo $is_configured ? esc_html__( 'Ready', 'beplus-ai-image-alt-text-generator' ) : esc_html__( 'Missing key', 'beplus-ai-image-alt-text-generator' ); ?>
							</span>
						</span>
						<a class="beplus-setup-summary__edit" href="<?php echo esc_url( $settings_url . '&tab=providers' ); ?>">
							<?php esc_html_e( 'Change', 'beplus-ai-image-alt-text-generator' ); ?>
						</a>
					</li>
					<li>
						<span class="beplus-setup-summary__label"><?php esc_html_e( 'Prompt formula', 'beplus-ai-image-alt-text-generator' ); ?></span>
						<span class="beplus-setup-summary__value"><?php echo esc_html( $preset_label ); ?></span>
						<a class="beplus-setup-summary__edit" href="<?php echo esc_url( $settings_url . '&tab=rules' ); ?>">
							<?php esc_html_e( 'Change', 'beplus-ai-image-alt-text-generator' ); ?>
						</a>
					</li>
					<li>
						<span class="beplus-setup-summary__label"><?php esc_html_e( 'Maximum alt text length', 'beplus-ai-image-alt-text-generator' ); ?></span>
						<span class="beplus-setup-summary__value">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: maximum number of characters */
									__( '%d characters', 'beplus-ai-image-alt-text-generator' ),
									$max_length
								)
							);
							?>
						</span>
						<a class="beplus-setup-summary__edit" href="<?php echo esc_url( $settings_url . '&tab=rules' ); ?>">
							<?php esc_html_e( 'Change', 'beplus-ai-image-alt-text-generator' ); ?>
						</a>
					</li>
				</ul>
			</div>

			<?php
			// First-run walkthrough: three steps, each linked to the screen that fixes
			// it. Dismissed per user, and never shown once all three pass.
			$setup_dismissed = (bool) get_user_meta( get_current_user_id(), 'beplus_quick_setup_dismissed', true );
			?>
			<?php if ( ! $setup_done && ! $setup_dismissed ) : ?>
				<div class="beplus-quick-setup" id="beplus-quick-setup" role="dialog" aria-modal="false"
					aria-labelledby="beplus-quick-setup-title">
					<div class="beplus-quick-setup__panel">
						<div class="beplus-quick-setup__head">
							<h2 class="beplus-quick-setup__title" id="beplus-quick-setup-title">
								<?php esc_html_e( 'Quick setup', 'beplus-ai-image-alt-text-generator' ); ?>
							</h2>
							<button type="button" class="beplus-quick-setup__close" id="beplus-quick-setup-close"
								aria-label="<?php esc_attr_e( 'Close setup', 'beplus-ai-image-alt-text-generator' ); ?>">&times;</button>
						</div>

						<p class="beplus-quick-setup__progress-text" id="beplus-quick-setup-progress-text">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: completed steps, 2: total steps */
									__( 'Step %1$s of %2$s', 'beplus-ai-image-alt-text-generator' ),
									(string) count( array_filter( $setup ) ),
									(string) count( $setup )
								)
							);
							?>
						</p>
						<div class="beplus-progress-bar beplus-quick-setup__bar" role="progressbar"
							aria-valuemin="0" aria-valuemax="100"
							aria-valuenow="<?php echo esc_attr( (string) ( (int) round( count( array_filter( $setup ) ) / count( $setup ) * 100 ) ) ); ?>"
							id="beplus-quick-setup-bar">
							<div class="beplus-progress-fill" id="beplus-quick-setup-fill"
								style="width: <?php echo esc_attr( (string) ( (int) round( count( array_filter( $setup ) ) / count( $setup ) * 100 ) ) ); ?>%;"></div>
						</div>

						<ol class="beplus-quick-setup__steps">
							<li class="beplus-quick-setup__step<?php echo $setup['provider'] ? ' is-done' : ''; ?>" data-step="provider">
								<span class="beplus-quick-setup__marker" aria-hidden="true"></span>
								<div>
									<strong><?php esc_html_e( 'Choose a vision provider', 'beplus-ai-image-alt-text-generator' ); ?></strong>
									<p><?php esc_html_e( 'Beplus Vision (Free) works out of the box. Pick another if you have your own API key.', 'beplus-ai-image-alt-text-generator' ); ?></p>
									<a href="<?php echo esc_url( $settings_url . '&tab=providers' ); ?>">
										<?php esc_html_e( 'Open API Providers', 'beplus-ai-image-alt-text-generator' ); ?>
									</a>
								</div>
							</li>
							<li class="beplus-quick-setup__step<?php echo $setup['preset'] ? ' is-done' : ''; ?>" data-step="preset">
								<span class="beplus-quick-setup__marker" aria-hidden="true"></span>
								<div>
									<strong><?php esc_html_e( 'Pick a prompt formula', 'beplus-ai-image-alt-text-generator' ); ?></strong>
									<p><?php esc_html_e( 'General SEO & Accessibility suits any site. E-commerce and Current Site Brand write for a shop.', 'beplus-ai-image-alt-text-generator' ); ?></p>
									<a href="<?php echo esc_url( $settings_url . '&tab=rules' ); ?>">
										<?php esc_html_e( 'Open Brand Rules & Presets', 'beplus-ai-image-alt-text-generator' ); ?>
									</a>
								</div>
							</li>
							<li class="beplus-quick-setup__step<?php echo $setup['run'] ? ' is-done' : ''; ?>" data-step="run">
								<span class="beplus-quick-setup__marker" aria-hidden="true"></span>
								<div>
									<strong><?php esc_html_e( 'Generate your first alt text', 'beplus-ai-image-alt-text-generator' ); ?></strong>
									<p><?php esc_html_e( 'Press Generate on any row below. A backup snapshot is taken before the first write.', 'beplus-ai-image-alt-text-generator' ); ?></p>
								</div>
							</li>
						</ol>

						<div class="beplus-quick-setup__actions">
							<button type="button" class="button button-primary" id="beplus-quick-setup-done">
								<?php esc_html_e( 'Got it', 'beplus-ai-image-alt-text-generator' ); ?>
							</button>
							<button type="button" class="button button-link" id="beplus-quick-setup-later">
								<?php esc_html_e( 'Remind me later', 'beplus-ai-image-alt-text-generator' ); ?>
							</button>
						</div>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! $is_configured ) : ?>
				<div class="notice notice-warning inline beplus-notice">
					<p>
						<strong><?php esc_html_e( 'AI Vision Provider is not configured yet.', 'beplus-ai-image-alt-text-generator' ); ?></strong>
						<?php
						printf(
							/* translators: 1: provider name, 2: Settings link */
							wp_kses_post( __( 'The selected provider <strong>%1$s</strong> is missing its API key. Add it in <a href="%2$s">Settings &amp; Rules &rarr; API Providers</a>.', 'beplus-ai-image-alt-text-generator' ) ),
							esc_html( $provider ? $provider->get_name() : (string) $settings['active_provider'] ),
							esc_url( admin_url( 'admin.php?page=beplus-ai-image-alt-text-generator-settings&tab=providers' ) )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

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
