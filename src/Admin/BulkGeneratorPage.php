<?php
/**
 * BulkGeneratorPage — Scan targets, list results, generate alt text.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Admin
 */

namespace BeplusAiImageAltTextGenerator\Admin;

use BeplusAiImageAltTextGenerator\Core\AbstractModule;
use BeplusAiImageAltTextGenerator\Providers\ProviderRegistry;
use BeplusAiImageAltTextGenerator\Engine\Scanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BulkGeneratorPage extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		// Handled via AdminMenu.
	}

	/**
	 * Render page markup.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'beplus-ai-image-alt-text-generator' ) );
		}

		$settings = beplus_ai_image_alt_text_generator_get_settings();
		/** @var ProviderRegistry $registry */
		$registry      = $this->container->get( ProviderRegistry::class );
		$provider      = $registry->get_active_provider();
		$is_configured = $provider && $provider->is_configured();

		$post_types = Scanner::get_scannable_post_types();
		$taxonomies = Scanner::get_scannable_taxonomies();
		$can_clear  = function_exists( 'wp_get_environment_type' ) && 'production' !== wp_get_environment_type();
		?>
		<div class="wrap beplus-alt-text-wrap">
			<div class="beplus-alt-header" style="<?php echo esc_attr( '--beplus-header-banner: url(' . $this->plugin_url . 'admin/imgs/beplus-ai-alt-text-generator-banner.webp)' ); ?>">
				<div class="beplus-alt-header__content">
					<h1 class="beplus-alt-header__title"><?php esc_html_e( 'Bulk Image Alt Text Generator', 'beplus-ai-image-alt-text-generator' ); ?></h1>
					<p class="beplus-alt-header__subtitle">
						<?php esc_html_e( 'Scan your images, pick the ones you need, and generate SEO-friendly alt text with Vision AI.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
					<span class="beplus-alt-header__badge"><?php echo esc_html( 'v' . BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_VERSION ); ?></span>
				</div>
			</div>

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

			<!-- Step 1: Scan targets -->
			<div class="beplus-alt-card">
				<div class="beplus-card-header">
					<h2><?php esc_html_e( '1. Scan Targets', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<span class="beplus-provider-pill <?php echo $is_configured ? 'is-ready' : 'is-missing'; ?>">
						<?php
						if ( $provider ) {
							printf(
								/* translators: 1: Provider name, 2: Status text */
								esc_html__( 'Provider: %1$s (%2$s)', 'beplus-ai-image-alt-text-generator' ),
								esc_html( $provider->get_name() ),
								$is_configured ? esc_html__( 'Ready', 'beplus-ai-image-alt-text-generator' ) : esc_html__( 'Missing API Key', 'beplus-ai-image-alt-text-generator' )
							);
						}
						?>
					</span>
				</div>

				<div class="beplus-filter-bar">
					<div class="beplus-filter-field">
						<label for="scan_scope"><?php esc_html_e( 'Target Scope', 'beplus-ai-image-alt-text-generator' ); ?></label>
						<select id="scan_scope" class="beplus-select">
							<option value="all_linked" <?php selected( $settings['default_scope'], 'all_linked' ); ?>>
								<?php esc_html_e( 'All Linked Media (Recommended)', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="wc_products" <?php selected( $settings['default_scope'], 'wc_products' ); ?>>
								<?php esc_html_e( 'WooCommerce Products', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="product_cats" <?php selected( $settings['default_scope'], 'product_cats' ); ?>>
								<?php esc_html_e( 'Product Categories', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="pages" <?php selected( $settings['default_scope'], 'pages' ); ?>>
								<?php esc_html_e( 'WordPress Pages', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="all_media" <?php selected( $settings['default_scope'], 'all_media' ); ?>>
								<?php esc_html_e( 'Entire Media Library', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="advanced" <?php selected( $settings['default_scope'], 'advanced' ); ?>>
								<?php esc_html_e( 'Advanced Settings (Choose post types & taxonomies)', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
							<option value="frontend" <?php selected( $settings['default_scope'], 'frontend' ); ?>>
								<?php esc_html_e( 'Front end (content, builders, rendered HTML)', 'beplus-ai-image-alt-text-generator' ); ?>
							</option>
						</select>
					</div>

					<div class="beplus-filter-field beplus-filter-field--checkbox">
						<label class="beplus-checkbox-label" for="scan_missing_only">
							<input type="checkbox" id="scan_missing_only" value="1" <?php checked( $settings['missing_only'] ); ?>>
							<span><?php esc_html_e( 'Only images missing alt text', 'beplus-ai-image-alt-text-generator' ); ?></span>
						</label>
					</div>

					<div class="beplus-filter-field beplus-filter-field--action">
						<button type="button" class="button button-primary beplus-btn-scan" id="btn-scan-media">
							<?php echo beplus_ai_image_alt_text_generator_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php esc_html_e( 'Scan Images', 'beplus-ai-image-alt-text-generator' ); ?>
						</button>
					</div>
				</div>

				<div class="beplus-scan-options">
					<div class="beplus-scan-option">
						<label class="beplus-checkbox-label" for="scan_rendered">
							<input type="checkbox" id="scan_rendered" value="1">
							<span><?php esc_html_e( 'Also read rendered page HTML', 'beplus-ai-image-alt-text-generator' ); ?></span>
						</label>
						<p class="description">
							<?php esc_html_e( 'The scan already reads post content, builder data and custom image fields, on any host. Rendered HTML is the extra pass for markup that exists only after the page is built. This server requests each public URL. If the host blocks that, the database results are kept and a warning is shown. Site icon, custom logo and the WooCommerce placeholder are skipped.', 'beplus-ai-image-alt-text-generator' ); ?>
						</p>
					</div>
					<?php if ( $can_clear ) : ?>
						<div class="beplus-scan-options__tools">
							<button type="button" class="button" id="btn-clear-alt">
								<?php esc_html_e( 'Clear alt text in this scope', 'beplus-ai-image-alt-text-generator' ); ?>
							</button>
							<span class="description"><?php esc_html_e( 'Local and staging only. Creates a snapshot, then deletes attachment alt text. Page content is not edited.', 'beplus-ai-image-alt-text-generator' ); ?></span>
						</div>
					<?php endif; ?>
				</div>
				<div class="beplus-discovery-status" id="scan-discovery-status" style="display:none;"></div>

				<!-- Advanced area: shown only for the "Advanced Settings" scope -->
				<div class="beplus-advanced-panel" id="advanced-panel" style="display:none;">
					<div class="beplus-advanced-col">
						<h3>
							<?php esc_html_e( 'Post Types', 'beplus-ai-image-alt-text-generator' ); ?>
							<button type="button" class="button-link beplus-toggle-all" data-target=".beplus-cpt-check"><?php esc_html_e( 'Select all', 'beplus-ai-image-alt-text-generator' ); ?></button>
						</h3>
						<p class="description"><?php esc_html_e( 'Featured images and attached media of these post types.', 'beplus-ai-image-alt-text-generator' ); ?></p>
						<div class="beplus-check-grid">
							<?php foreach ( $post_types as $slug => $label ) : ?>
								<label class="beplus-check-item">
									<input type="checkbox" class="beplus-cpt-check" value="<?php echo esc_attr( $slug ); ?>" <?php checked( 'product' === $slug || 'page' === $slug ); ?>>
									<span><?php echo esc_html( $label ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="beplus-advanced-col">
						<h3>
							<?php esc_html_e( 'Taxonomies', 'beplus-ai-image-alt-text-generator' ); ?>
							<button type="button" class="button-link beplus-toggle-all" data-target=".beplus-tax-check"><?php esc_html_e( 'Select all', 'beplus-ai-image-alt-text-generator' ); ?></button>
						</h3>
						<p class="description"><?php esc_html_e( 'Term thumbnails / category images stored on these taxonomies.', 'beplus-ai-image-alt-text-generator' ); ?></p>
						<div class="beplus-check-grid">
							<?php foreach ( $taxonomies as $slug => $label ) : ?>
								<label class="beplus-check-item">
									<input type="checkbox" class="beplus-tax-check" value="<?php echo esc_attr( $slug ); ?>" <?php checked( 'product_cat' === $slug ); ?>>
									<span><?php echo esc_html( $label ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
				</div>

				<div class="beplus-stats-grid" id="scan-stats-grid" style="display:none;">
					<div class="beplus-stat-card">
						<span class="beplus-stat-number" id="stat-total">0</span>
						<span class="beplus-stat-label"><?php esc_html_e( 'Images Found', 'beplus-ai-image-alt-text-generator' ); ?></span>
					</div>
					<div class="beplus-stat-card is-missing">
						<span class="beplus-stat-number" id="stat-missing">0</span>
						<span class="beplus-stat-label"><?php esc_html_e( 'Missing Alt Text', 'beplus-ai-image-alt-text-generator' ); ?></span>
					</div>
					<div class="beplus-stat-card is-completed">
						<span class="beplus-stat-number" id="stat-has-alt">0</span>
						<span class="beplus-stat-label"><?php esc_html_e( 'Already Have Alt Text', 'beplus-ai-image-alt-text-generator' ); ?></span>
					</div>
				</div>
			</div>

			<!-- Step 2: Results + generation -->
			<div class="beplus-alt-card" id="review-panel" style="display:none;">
				<div class="beplus-card-header">
					<h2><?php esc_html_e( '2. Images & Generation', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<div class="beplus-table-actions">
						<button type="button" class="button" id="btn-generate-selected" disabled>
							<?php echo beplus_ai_image_alt_text_generator_icon( 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php esc_html_e( 'Generate Selected', 'beplus-ai-image-alt-text-generator' ); ?>
							<span class="beplus-count-badge" id="selected-count">0</span>
						</button>
						<button type="button" class="button" id="btn-generate-resume" style="display:none;">
							<?php echo beplus_ai_image_alt_text_generator_icon( 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span id="resume-label"><?php esc_html_e( 'Continue generation', 'beplus-ai-image-alt-text-generator' ); ?></span>
						</button>
						<button type="button" class="button button-primary" id="btn-generate-all">
							<?php echo beplus_ai_image_alt_text_generator_icon( 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php esc_html_e( 'Generate All', 'beplus-ai-image-alt-text-generator' ); ?>
						</button>
					</div>
				</div>

				<!-- Progress -->
				<div class="beplus-progress-wrapper" id="progress-container" style="display:none;">
					<div class="beplus-progress-meta">
						<span class="beplus-progress-percent" id="progress-percent">0%</span>
						<span class="beplus-progress-counts" id="progress-counts">0 / 0</span>
						<span class="beplus-progress-eta" id="progress-eta"></span>
					</div>
					<div class="beplus-progress-bar">
						<div class="beplus-progress-fill" id="progress-fill" style="width: 0%;"></div>
					</div>
					<div class="beplus-progress-row">
						<span class="beplus-progress-current" id="progress-current-info"></span>
						<button type="button" class="button button-small" id="btn-cancel-generating" style="display:none;">
							<?php esc_html_e( 'Stop', 'beplus-ai-image-alt-text-generator' ); ?>
						</button>
					</div>
				</div>

				<div class="beplus-table-responsive">
					<table class="wp-list-table widefat fixed striped" id="review-table">
						<thead>
							<tr>
								<th class="check-column">
									<input type="checkbox" id="check-all-images" aria-label="<?php esc_attr_e( 'Select all images', 'beplus-ai-image-alt-text-generator' ); ?>">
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
							<!-- Filled dynamically via JS -->
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}
