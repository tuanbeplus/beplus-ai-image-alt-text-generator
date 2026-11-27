<?php
/**
 * DocsTab — Inline documentation, SEO guidance, and formula references.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Settings\Tabs
 */

namespace BeplusAiImageAltTextGenerator\Settings\Tabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DocsTab {

	/**
	 * Render documentation tab.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	public static function render( array $settings ): void {
		?>
		<div class="beplus-docs-content">
			<div class="beplus-alt-settings__card">
				<div class="beplus-alt-settings__card-header">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Which models work', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'The plugin reads one field: the model’s direct answer. It does not read hidden reasoning.', 'beplus-ai-image-alt-text-generator' ); ?></p>
				</div>
				<ul class="beplus-checklist">
					<li><strong><?php esc_html_e( 'Use:', 'beplus-ai-image-alt-text-generator' ); ?></strong> <?php esc_html_e( 'a vision model that answers immediately — gemini-3.5-flash-lite, gpt-4o-mini, claude-3-5-haiku.', 'beplus-ai-image-alt-text-generator' ); ?></li>
					<li><strong><?php esc_html_e( 'Skip:', 'beplus-ai-image-alt-text-generator' ); ?></strong> <?php esc_html_e( 'names with thinking, reasoner, medium, pro, o1, or o3. They spend tokens thinking, then return an empty answer.', 'beplus-ai-image-alt-text-generator' ); ?></li>
					<li><strong><?php esc_html_e( 'Thinking cannot be switched off here.', 'beplus-ai-image-alt-text-generator' ); ?></strong> <?php esc_html_e( 'Flash-Lite and Haiku do not think. Gemini “medium” and Grok reasoning cannot be fully disabled. DeepSeek only works if the gateway itself has thinking off.', 'beplus-ai-image-alt-text-generator' ); ?></li>
				</ul>
			</div>

			<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'What Good Alt Text Looks Like', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'The model describes what is visible in the image; the validator then enforces length and vocabulary.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>

			<div class="beplus-formula-grid">
				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '1. Product Photo', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>[Product name] in [colour or material] on [background]</code>
					<p class="description"><em><?php esc_html_e( 'Example: Sage green insulated water bottle with a bamboo lid on a white background', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>

				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '2. Detail / Close-up', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>Close-up of [feature] on [product]</code>
					<p class="description"><em><?php esc_html_e( 'Example: Close-up of the stitched collar on a charcoal polo shirt', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>

				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '3. Category or Banner Image', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>[Category name] banner showing [contents]</code>
					<p class="description"><em><?php esc_html_e( 'Example: Summer collection banner showing folded linen shirts in pastel colours', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>

				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '4. Editorial / Content Image', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>[Subject] [action] in [setting]</code>
					<p class="description"><em><?php esc_html_e( 'Example: Model wearing a navy raincoat walking through a wet city street', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>
			</div>
			</div>

			<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Trademark & Legal Safety', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Words the validator strips, and the vocabulary it keeps.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<ul class="beplus-checklist">
				<li><strong><?php esc_html_e( 'Per preset:', 'beplus-ai-image-alt-text-generator' ); ?></strong> <?php esc_html_e( 'each prompt preset brings its own banned list. General bans no words; E-commerce blocks the claims a shop cannot back up (authentic, official, licensed, genuine, counterfeit, replica, fake); Current Site Brand decides from what the site sells.', 'beplus-ai-image-alt-text-generator' ); ?></li>
				<li><strong><?php esc_html_e( 'Add your own:', 'beplus-ai-image-alt-text-generator' ); ?></strong> <?php esc_html_e( 'extra banned words can be set on the Brand Rules & Presets tab; they are stripped for every preset.', 'beplus-ai-image-alt-text-generator' ); ?></li>
				<li><strong><?php esc_html_e( 'Length constraint:', 'beplus-ai-image-alt-text-generator' ); ?></strong> <?php esc_html_e( '80–125 characters is the accessible sweet spot; the limit is a setting.', 'beplus-ai-image-alt-text-generator' ); ?></li>
				<li><strong><?php esc_html_e( 'Screen Reader Compliance:', 'beplus-ai-image-alt-text-generator' ); ?></strong> <?php esc_html_e( 'Never prepend "Image of" or "Photo of" — screen readers announce images automatically.', 'beplus-ai-image-alt-text-generator' ); ?></li>
			</ul>
			</div>
		</div>
		<?php
	}
}
