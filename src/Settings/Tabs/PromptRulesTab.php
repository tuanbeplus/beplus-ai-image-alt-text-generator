<?php
/**
 * PromptRulesTab — prompt formula preset, length limit, prohibited vocabulary.
 *
 * Four presets ship with the plugin (see `Engine\Presets`). The two that depend on
 * the install — Current Site Brand and Custom — show their prompt inline so the user
 * can read and edit it before it is used (D-040).
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Settings\Tabs
 */

namespace BeplusAiImageAltTextGenerator\Settings\Tabs;

use BeplusAiImageAltTextGenerator\Settings\SettingsRegistry;
use BeplusAiImageAltTextGenerator\Engine\Presets;
use BeplusAiImageAltTextGenerator\Engine\SiteProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brand Rules & Presets: the prompt formula, the length limit and the banned terms.
 */
class PromptRulesTab {

	/**
	 * Render rules and presets tab.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	public static function render( array $settings ): void {
		$opt_key  = SettingsRegistry::OPTION_KEY;
		$presets  = Presets::all();
		$current  = (string) $settings['prompt_preset'];
		$profile  = SiteProfile::stored_profile( $settings );

		// "Analysed" means the generated prompt exists, not merely that a profile array
		// survived. An install that analysed under an earlier build has the prompt but
		// no stored profile, and reported "Not analysed" with a full textarea (D-043).
		$has_site = is_array( $profile ) && '' !== trim( (string) ( $settings['site_system_prompt'] ?? '' ) );

		// The prohibited list shown to the user follows the preset being viewed, so
		// switching to General visibly empties it.
		$active_preset  = Presets::get( $current ) ? $current : Presets::default_id();
		$active_banned  = Presets::prohibited_for( $active_preset, $profile );
		$active_meta    = Presets::get( $active_preset );
		?>
		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Brand Rules & Presets', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'The preset decides the wording of the generated alt text. The prohibited list is enforced after generation for every preset.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="prompt_preset"><strong><?php esc_html_e( 'Prompt Formula Preset', 'beplus-ai-image-alt-text-generator' ); ?></strong></label>
					</th>
					<td>
						<select name="<?php echo esc_attr( $opt_key ); ?>[prompt_preset]" id="prompt_preset" class="regular-text">
							<?php foreach ( $presets as $preset_id => $preset ) : ?>
								<option value="<?php echo esc_attr( $preset_id ); ?>" <?php selected( $current, $preset_id ); ?>>
									<?php echo esc_html( (string) $preset['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description" id="beplus-preset-desc">
							<?php echo esc_html( (string) ( $active_meta['description'] ?? '' ) ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="max_length"><?php esc_html_e( 'Maximum Alt Text Length', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="number" min="50" max="250" step="5" name="<?php echo esc_attr( $opt_key ); ?>[max_length]" id="max_length" value="<?php echo esc_attr( $settings['max_length'] ); ?>" class="small-text">
						<span><?php esc_html_e( 'characters (80–125 is the accessible sweet spot)', 'beplus-ai-image-alt-text-generator' ); ?></span>
						<p class="description">
							<?php esc_html_e( 'Longer text is truncated at the nearest whole word.', 'beplus-ai-image-alt-text-generator' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Prohibited Terms for This Preset', 'beplus-ai-image-alt-text-generator' ); ?></th>
					<td>
						<div class="beplus-badge-group" id="beplus-prohibited-preview">
							<?php if ( empty( $active_banned ) ) : ?>
								<span class="beplus-badge"><?php esc_html_e( 'None — this preset bans no words', 'beplus-ai-image-alt-text-generator' ); ?></span>
							<?php else : ?>
								<?php foreach ( $active_banned as $banned ) : ?>
									<span class="beplus-badge beplus-badge-danger"><?php echo esc_html( $banned ); ?></span>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
						<p class="description">
							<?php esc_html_e( 'Removed from the generated text before it is saved. A general site needs none; a shop needs the claims it cannot back up. The list follows the selected preset.', 'beplus-ai-image-alt-text-generator' ); ?>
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
							<?php esc_html_e( 'Extra comma-separated words or phrases to remove, on top of the preset list (e.g. "cheap, wholesale, knockoff").', 'beplus-ai-image-alt-text-generator' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<div class="beplus-alt-settings__card beplus-site-profile<?php echo Presets::SITE_BRAND === $active_preset ? '' : ' is-hidden'; ?>" id="beplus-site-profile-card">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Current Site Brand', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<span class="beplus-provider-pill <?php echo $has_site ? 'is-ready' : 'is-missing'; ?>" id="beplus-site-profile-pill">
						<?php echo $has_site ? esc_html__( 'Analysed', 'beplus-ai-image-alt-text-generator' ) : esc_html__( 'Not analysed', 'beplus-ai-image-alt-text-generator' ); ?>
					</span>
				</div>
				<p class="beplus-alt-settings__card-desc">
					<?php esc_html_e( 'Reads this site — its name, language, catalogue and page titles — and writes a prompt formula that fits it. No content is uploaded anywhere; the analysis runs on this server.', 'beplus-ai-image-alt-text-generator' ); ?>
				</p>
			</div>

			<p class="beplus-site-profile__summary" id="beplus-site-summary">
				<?php
				if ( $has_site ) {
					printf(
						/* translators: 1: site type, 2: site language, 3: number of subject areas */
						esc_html__( 'Last analysis: %1$s, written in %2$s, %3$d subject areas found.', 'beplus-ai-image-alt-text-generator' ),
						esc_html( (string) ( $profile['type'] ?? 'site' ) ),
						esc_html( (string) ( $profile['language_name'] ?? 'English' ) ),
						count( (array) ( $profile['categories'] ?? array() ) )
					);
				} else {
					esc_html_e( 'Run the analysis once. You can read and edit the result before saving.', 'beplus-ai-image-alt-text-generator' );
				}
				?>
			</p>

			<p>
				<button type="button" class="button button-secondary" id="beplus-analyse-site">
					<?php echo beplus_ai_image_alt_text_generator_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="beplus-btn-label"><?php esc_html_e( 'Analyse this site', 'beplus-ai-image-alt-text-generator' ); ?></span>
				</button>
				<span class="beplus-analyser-status" id="beplus-analyse-status" aria-live="polite"></span>
			</p>

			<?php
			// The analysed profile travels with the form so a save keeps it. It is JSON
			// because `sanitize_settings()` blanks nested arrays (D-043).
			?>
			<input type="hidden" name="<?php echo esc_attr( $opt_key ); ?>[site_profile]" id="site_profile"
				value="<?php echo esc_attr( $has_site ? (string) wp_json_encode( $profile ) : '' ); ?>">

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="site_system_prompt"><?php esc_html_e( 'System Prompt', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<textarea name="<?php echo esc_attr( $opt_key ); ?>[site_system_prompt]" id="site_system_prompt" rows="10" class="large-text code"><?php echo esc_textarea( (string) ( $settings['site_system_prompt'] ?? '' ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Regenerated by the analysis. Edit it if the wording does not match the site.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="site_instruction"><?php esc_html_e( 'Closing Instruction', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<textarea name="<?php echo esc_attr( $opt_key ); ?>[site_instruction]" id="site_instruction" rows="3" class="large-text code"><?php echo esc_textarea( (string) ( $settings['site_instruction'] ?? '' ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Appended after the per-image context on every request.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="beplus-alt-settings__card<?php echo Presets::CUSTOM === $active_preset ? '' : ' is-hidden'; ?>" id="beplus-custom-prompt-card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Custom Prompt', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Your own system and user prompts. Leave a field empty to fall back to the general preset.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="custom_system_prompt"><?php esc_html_e( 'Custom System Prompt', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<textarea name="<?php echo esc_attr( $opt_key ); ?>[custom_system_prompt]" id="custom_system_prompt" rows="6" class="large-text code"><?php echo esc_textarea( $settings['custom_system_prompt'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Defines the role, the rules and the output format.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="custom_user_prompt"><?php esc_html_e( 'Custom User Prompt Template', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<textarea name="<?php echo esc_attr( $opt_key ); ?>[custom_user_prompt]" id="custom_user_prompt" rows="6" class="large-text code"><?php echo esc_textarea( $settings['custom_user_prompt'] ); ?></textarea>
						<p class="description">
							<?php esc_html_e( 'Tags: {PRODUCT_TITLE}, {PRODUCT_CATEGORIES}, {IMAGE_FILENAME}, {FEATURED_OR_GALLERY}, {ATTRIBUTES}, {SITE_NAME}, {SITE_LANGUAGE}', 'beplus-ai-image-alt-text-generator' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}
}
