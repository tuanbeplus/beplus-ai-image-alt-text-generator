<?php
/**
 * GeneralTab — Renders general plugin settings.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Settings\Tabs
 */

namespace BeplusAiImageAltTextGenerator\Settings\Tabs;

use BeplusAiImageAltTextGenerator\Settings\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GeneralTab {

	/**
	 * Render general tab markup.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	public static function render( array $settings ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Generation', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Table defaults, request pacing, and how images are sent to the vision model. Images are sent as the medium_large size (768px) when WordPress has generated it.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="images_per_page"><?php esc_html_e( 'Images per Page', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<input type="number" min="1" max="500" step="1" name="<?php echo esc_attr( $opt_key ); ?>[images_per_page]" id="images_per_page" value="<?php echo esc_attr( $settings['images_per_page'] ); ?>" class="small-text">
					<p class="description">
						<?php esc_html_e( 'Default page size of the image table. The toolbar still lets you pick 25–500 per page; 500 is the hard limit. Larger pages load slower in the browser but need fewer requests on huge libraries.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="orderby"><?php esc_html_e( 'Default Sort', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<select name="<?php echo esc_attr( $opt_key ); ?>[orderby]" id="orderby" class="regular-text">
						<option value="date" <?php selected( $settings['orderby'], 'date' ); ?>>
							<?php esc_html_e( 'Date added', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="title" <?php selected( $settings['orderby'], 'title' ); ?>>
							<?php esc_html_e( 'Name', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
					</select>
					<select name="<?php echo esc_attr( $opt_key ); ?>[order]" id="order" class="regular-text">
						<option value="desc" <?php selected( $settings['order'], 'desc' ); ?>>
							<?php esc_html_e( 'Descending', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="asc" <?php selected( $settings['order'], 'asc' ); ?>>
							<?php esc_html_e( 'Ascending', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
					</select>
					<p class="description">
						<?php esc_html_e( 'Order used when the generator page loads. Newest first is usually the best default after a fresh import.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Target Filter', 'beplus-ai-image-alt-text-generator' ); ?></th>
				<td>
					<label class="beplus-alt-switch" for="missing_only">
						<input type="checkbox" name="<?php echo esc_attr( $opt_key ); ?>[missing_only]" id="missing_only" value="1" <?php checked( $settings['missing_only'] ); ?>>
						<span class="beplus-alt-switch__slider"></span>
					</label>
					<span class="beplus-alt-switch__label"><?php esc_html_e( 'Target only images missing alt text (alt="" or empty)', 'beplus-ai-image-alt-text-generator' ); ?></span>
					<p class="description">
						<?php esc_html_e( 'When checked, the image table hides images that already have alt text. Keep it on for bulk runs: generated images drop out of the list, so reloading the page shows what is left.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="batch_size"><?php esc_html_e( 'Batch Size (Images per AJAX chunk)', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<input type="number" min="1" max="50" step="1" name="<?php echo esc_attr( $opt_key ); ?>[batch_size]" id="batch_size" value="<?php echo esc_attr( $settings['batch_size'] ); ?>" class="small-text">
					<p class="description">
						<?php esc_html_e( 'Number of images processed in each request. Recommended: 5–15 for optimal speed and reliability.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="concurrency"><?php esc_html_e( 'Parallel Requests', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<select name="<?php echo esc_attr( $opt_key ); ?>[concurrency]" id="concurrency" class="regular-text">
						<?php foreach ( array( 1, 2, 3, 4, 5, 6 ) as $beplus_parallel ) : ?>
							<option value="<?php echo esc_attr( $beplus_parallel ); ?>" <?php selected( (int) $settings['concurrency'], $beplus_parallel ); ?>>
								<?php echo esc_html( $beplus_parallel ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">
						<?php esc_html_e( 'How many images are sent to the provider at the same time. Each request still handles one image and keeps its own 15 s budget, so a higher value only finishes the whole run sooner. 1 = one image at a time (safest). 5 is a good balance; 6 is the browser limit for a single host. A free-tier API key may return HTTP 429 above 2–3.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="throttle_ms"><?php esc_html_e( 'Request Throttle Delay (ms)', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<input type="number" min="0" max="5000" step="100" name="<?php echo esc_attr( $opt_key ); ?>[throttle_ms]" id="throttle_ms" value="<?php echo esc_attr( $settings['throttle_ms'] ); ?>" class="small-text">
					<p class="description">
						<?php esc_html_e( 'Delay between individual image calls in milliseconds. Helps prevent API rate limits (HTTP 429). Recommended: 300ms.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="max_output_tokens"><?php esc_html_e( 'Max Output Tokens', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<input type="number" min="50" max="16384" step="50" name="<?php echo esc_attr( $opt_key ); ?>[max_output_tokens]" id="max_output_tokens" value="<?php echo esc_attr( $settings['max_output_tokens'] ); ?>" class="small-text">
					<p class="description">
						<?php esc_html_e( 'Output budget per request, not the prompt size. Alt text needs about 60 tokens; 5000 leaves room for gateways that prepend reasoning or echo the image description. Do not raise this to make a thinking model work — pick a Flash, mini, or Haiku model on the API Providers tab instead.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Base64 Direct Image Stream', 'beplus-ai-image-alt-text-generator' ); ?></th>
				<td>
					<label class="beplus-alt-switch" for="send_as_base64">
						<input type="checkbox" name="<?php echo esc_attr( $opt_key ); ?>[send_as_base64]" id="send_as_base64" value="1" <?php checked( $settings['send_as_base64'] ); ?>>
						<span class="beplus-alt-switch__slider"></span>
					</label>
					<span class="beplus-alt-switch__label"><?php esc_html_e( 'Always encode images as Base64 data (Required for Localhost & Staging)', 'beplus-ai-image-alt-text-generator' ); ?></span>
					<p class="description">
						<?php esc_html_e( 'When enabled, the image bytes are sent directly to the AI Vision model. Essential if your site is behind a firewall, password protection, or running on localhost.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Auto-Generate on Upload', 'beplus-ai-image-alt-text-generator' ); ?></th>
				<td>
					<label class="beplus-alt-switch" for="auto_generate_on_upload">
						<input type="checkbox" name="<?php echo esc_attr( $opt_key ); ?>[auto_generate_on_upload]" id="auto_generate_on_upload" value="1" <?php checked( $settings['auto_generate_on_upload'] ); ?>>
						<span class="beplus-alt-switch__slider"></span>
					</label>
					<span class="beplus-alt-switch__label"><?php esc_html_e( 'Automatically generate alt text whenever a new image is uploaded to WordPress', 'beplus-ai-image-alt-text-generator' ); ?></span>
					<p class="description">
						<?php esc_html_e( 'Runs AI vision in the background immediately when new media is added to the library.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Cleanup on Deletion', 'beplus-ai-image-alt-text-generator' ); ?></th>
				<td>
					<label class="beplus-alt-switch" for="delete_data_on_uninstall">
						<input type="checkbox" name="<?php echo esc_attr( $opt_key ); ?>[delete_data_on_uninstall]" id="delete_data_on_uninstall" value="1" <?php checked( $settings['delete_data_on_uninstall'] ); ?>>
						<span class="beplus-alt-switch__slider"></span>
					</label>
					<span class="beplus-alt-switch__label"><?php esc_html_e( 'Delete all plugin settings and backup files when plugin is uninstalled', 'beplus-ai-image-alt-text-generator' ); ?></span>
				</td>
			</tr>
		</table>
		</div>
		<?php
	}
}
