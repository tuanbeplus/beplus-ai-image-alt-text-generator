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
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Alt Text Formulas', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'The vintage preset inspects the image and applies one of these SEO formulas.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>

			<div class="beplus-formula-grid">
				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '1. Front View (Full Shirt)', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>[Year/Season] [Club or Team] [Kit Type] retro football shirt - front view</code>
					<p class="description"><em><?php esc_html_e( 'Example: 1993-95 Liverpool away retro football shirt - front view', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>

				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '2. Back View (With Player Nameset)', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>[Year/Season] [Club or Team] [Kit Type] retro shirt - back view with [Player Name] [Number]</code>
					<p class="description"><em><?php esc_html_e( 'Example: 1998 France home retro kit - back view with Zidane 10', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>

				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '3. Back View (Plain / No Nameset)', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>[Year/Season] [Club or Team] [Kit Type] retro football jersey - plain back view</code>
					<p class="description"><em><?php esc_html_e( 'Example: 1978 Argentina home retro kit - plain back view', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>

				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '4. Close-up / Crest or Badge', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>Close-up of [Club or Team] crest on [Year/Season] [Kit Type] retro football shirt</code>
					<p class="description"><em><?php esc_html_e( 'Example: Close-up of embroidered Arsenal crest on 1991-93 bruised banana away shirt', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>

				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '5. Close-up / Sponsor, Collar, Material', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>Detail of [Sponsor/Collar/Texture] on [Year/Season] [Club/Team] [Kit Type] classic jersey</code>
					<p class="description"><em><?php esc_html_e( 'Example: Detail of Opel sponsor and collar on 1995-97 AC Milan home retro shirt', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>

				<div class="beplus-formula-card">
					<h4><?php esc_html_e( '6. Category Hub Cards & Banners', 'beplus-ai-image-alt-text-generator' ); ?></h4>
					<code>[Club/Nation/Legend Name] retro football shirts category banner</code>
					<p class="description"><em><?php esc_html_e( 'Example: AC Milan retro football shirts category banner', 'beplus-ai-image-alt-text-generator' ); ?></em></p>
				</div>
			</div>
			</div>

			<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Trademark & Legal Safety', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Words the validator strips, and the vocabulary it keeps.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<ul class="beplus-checklist">
				<li><strong><?php esc_html_e( 'Never use:', 'beplus-ai-image-alt-text-generator' ); ?></strong> authentic, official, original vintage, licensed, genuine, counterfeit, replica, fake.</li>
				<li><strong><?php esc_html_e( 'Approved brand vocabulary:', 'beplus-ai-image-alt-text-generator' ); ?></strong> retro football shirt, classic football kit, vintage soccer jersey, retro kit.</li>
				<li><strong><?php esc_html_e( 'Length constraint:', 'beplus-ai-image-alt-text-generator' ); ?></strong> Keep between 70 and 130 characters.</li>
				<li><strong><?php esc_html_e( 'Screen Reader Compliance:', 'beplus-ai-image-alt-text-generator' ); ?></strong> Do not prepend "Image of" or "Photo of" — screen readers announce images automatically.</li>
			</ul>
			</div>
		</div>
		<?php
	}
}
