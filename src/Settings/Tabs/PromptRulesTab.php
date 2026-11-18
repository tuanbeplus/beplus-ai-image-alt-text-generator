<?php
/**
 * PromptRulesTab — Brand safety rules, prohibited words, character limits, and prompt presets.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Settings\Tabs
 */

namespace BeplusAiImageAltTextGenerator\Settings\Tabs;

use BeplusAiImageAltTextGenerator\Settings\SettingsRegistry;
use BeplusAiImageAltTextGenerator\Engine\RuleValidator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PromptRulesTab {

	/**
	 * Render rules and presets tab.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	public static function render( array $settings ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Brand Rules & Presets', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Prompt formula, length limit, and prohibited vocabulary. The vintage preset enforces trademark protections and kit-view formulas.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="prompt_preset"><strong><?php esc_html_e( 'Prompt Formula Preset', 'beplus-ai-image-alt-text-generator' ); ?></strong></label>
				</th>
				<td>
					<select name="<?php echo esc_attr( $opt_key ); ?>[prompt_preset]" id="prompt_preset" class="regular-text">
						<option value="vintage" <?php selected( $settings['prompt_preset'], 'vintage' ); ?>>
							<?php esc_html_e( 'Vintage Football Shop (Strict Retro Kit Rules & View Formulas)', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="ecommerce" <?php selected( $settings['prompt_preset'], 'ecommerce' ); ?>>
							<?php esc_html_e( 'General E-Commerce (WooCommerce Products & Media)', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="custom" <?php selected( $settings['prompt_preset'], 'custom' ); ?>>
							<?php esc_html_e( 'Custom Prompt (Define your own System & User Prompts)', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
					</select>
					<p class="description">
						<?php esc_html_e( 'The Vintage Football Shop preset enforces strict trademark protections, kit view classification, and approved vocabulary.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="max_length"><?php esc_html_e( 'Maximum Alt Text Length', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<input type="number" min="50" max="250" step="5" name="<?php echo esc_attr( $opt_key ); ?>[max_length]" id="max_length" value="<?php echo esc_attr( $settings['max_length'] ); ?>" class="small-text">
					<span><?php esc_html_e( 'characters (Recommended: 80–130 characters for SEO & accessibility)', 'beplus-ai-image-alt-text-generator' ); ?></span>
					<p class="description">
						<?php esc_html_e( 'Alt texts longer than this will be intelligently truncated at the nearest whole word boundary.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Default Prohibited Terms', 'beplus-ai-image-alt-text-generator' ); ?></th>
				<td>
					<div class="beplus-badge-group">
						<?php foreach ( RuleValidator::DEFAULT_PROHIBITED_WORDS as $banned ) : ?>
							<span class="beplus-badge beplus-badge-danger"><?php echo esc_html( $banned ); ?></span>
						<?php endforeach; ?>
					</div>
					<p class="description">
						<?php esc_html_e( 'These terms are strictly prohibited by trademark safety policy. If the AI outputs any of these terms, they are automatically sanitized.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="custom_prohibited_words"><?php esc_html_e( 'Additional Prohibited Words', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<textarea name="<?php echo esc_attr( $opt_key ); ?>[custom_prohibited_words]" id="custom_prohibited_words" rows="3" class="large-text"><?php echo esc_textarea( $settings['custom_prohibited_words'] ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'Enter extra comma-separated words or phrases to forbid (e.g. "cheap, wholesale, knockoff").', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr class="beplus-custom-prompt-row" style="<?php echo 'custom' === $settings['prompt_preset'] ? '' : 'display:none;'; ?>">
				<th scope="row">
					<label for="custom_system_prompt"><?php esc_html_e( 'Custom System Prompt', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<textarea name="<?php echo esc_attr( $opt_key ); ?>[custom_system_prompt]" id="custom_system_prompt" rows="5" class="large-text"><?php echo esc_textarea( $settings['custom_system_prompt'] ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'Instructions defining the AI role, rules, and output format constraints.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>

			<tr class="beplus-custom-prompt-row" style="<?php echo 'custom' === $settings['prompt_preset'] ? '' : 'display:none;'; ?>">
				<th scope="row">
					<label for="custom_user_prompt"><?php esc_html_e( 'Custom User Prompt Template', 'beplus-ai-image-alt-text-generator' ); ?></label>
				</th>
				<td>
					<textarea name="<?php echo esc_attr( $opt_key ); ?>[custom_user_prompt]" id="custom_user_prompt" rows="5" class="large-text"><?php echo esc_textarea( $settings['custom_user_prompt'] ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'Available tags: {PRODUCT_TITLE}, {PRODUCT_CATEGORIES}, {IMAGE_FILENAME}, {FEATURED_OR_GALLERY}, {ATTRIBUTES}', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</td>
			</tr>
		</table>
		</div>
		<?php
	}
}
