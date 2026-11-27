<?php
/**
 * ApiProvidersTab — AI Vision provider configuration and live connection tests.
 *
 * Layout: a sticky left-hand table of contents lists one entry per provider card
 * in render order, and every card carries a badge when it is the active provider.
 * Model pickers read from the bundled `Providers\ModelCatalog` (D-038) — no REST
 * discovery happens on page load, so the dropdown is identical for every install
 * and works without an outbound call.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Settings\Tabs
 */

namespace BeplusAiImageAltTextGenerator\Settings\Tabs;

use BeplusAiImageAltTextGenerator\Settings\SettingsRegistry;
use BeplusAiImageAltTextGenerator\Providers\ModelCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → API Providers tab: sidebar TOC, one card per provider, bundled model
 * lists.
 */
class ApiProvidersTab {

	/**
	 * Render providers settings tab.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	public static function render( array $settings ): void {
		$registry  = beplus_ai_image_alt_text_generator_container()->get( \BeplusAiImageAltTextGenerator\Providers\ProviderRegistry::class );
		$active    = $registry->get_active_provider();
		$active_id = (string) $settings['active_provider'];

		// Card order. Custom sits directly after the Active Provider card so a
		// user running their own gateway finds it without scrolling past the six
		// first-party providers it is an alternative to. The bundled free provider
		// is rendered by hand above these, so it is not part of this list.
		$providers = array(
			'gemini'      => array(
				'title' => __( 'Google Gemini', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'gemini',
			),
			'openai'      => array(
				'title' => __( 'OpenAI', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'openai',
			),
			'anthropic'   => array(
				'title' => __( 'Anthropic Claude', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'anthropic',
			),
			'commandcode' => array(
				'title' => __( 'Command Code', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'commandcode',
			),
			'deepseek'    => array(
				'title' => __( 'DeepSeek', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'deepseek',
			),
			'grok'        => array(
				'title' => __( 'Grok (xAI)', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'grok',
			),
			'openrouter'  => array(
				'title' => __( 'OpenRouter', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'openrouter',
			),
			'custom'      => array(
				'title' => __( 'Custom Provider', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'custom',
			),
		);

		// Custom goes straight after the Active Provider card, not at the end.
		$custom_card = $providers['custom'];
		unset( $providers['custom'] );
		?>
		<?php if ( ! $active || ! $active->is_configured() ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<?php
					printf(
						/* translators: %s: provider name */
						esc_html__( 'The active provider (%s) has no API key yet. Alt text generation will fail until you add one below and save.', 'beplus-ai-image-alt-text-generator' ),
						esc_html( $active ? $active->get_name() : (string) $settings['active_provider'] )
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<div class="beplus-providers-layout">
			<nav class="beplus-providers-toc" aria-label="<?php esc_attr_e( 'Providers on this page', 'beplus-ai-image-alt-text-generator' ); ?>">
				<p class="beplus-providers-toc__title"><?php esc_html_e( 'Providers', 'beplus-ai-image-alt-text-generator' ); ?></p>
				<ul class="beplus-providers-toc__list">
					<li>
						<a href="#beplus-card-active-provider" class="beplus-providers-toc__link">
							<?php esc_html_e( 'Active Provider', 'beplus-ai-image-alt-text-generator' ); ?>
						</a>
					</li>
					<li>
						<a href="#beplus-card-beplus_free" class="beplus-providers-toc__link">
							<?php esc_html_e( 'Beplus Vision (Free)', 'beplus-ai-image-alt-text-generator' ); ?>
							<?php if ( 'beplus_free' === $active_id ) : ?>
								<span class="beplus-active-badge"><?php esc_html_e( 'Active', 'beplus-ai-image-alt-text-generator' ); ?></span>
							<?php endif; ?>
						</a>
					</li>
					<li>
						<a href="#beplus-card-custom" class="beplus-providers-toc__link">
							<?php echo esc_html( $custom_card['title'] ); ?>
							<?php if ( 'custom' === $active_id ) : ?>
								<span class="beplus-active-badge"><?php esc_html_e( 'Active', 'beplus-ai-image-alt-text-generator' ); ?></span>
							<?php endif; ?>
						</a>
					</li>
					<?php foreach ( $providers as $provider_id => $provider ) : ?>
						<li>
							<a href="#beplus-card-<?php echo esc_attr( $provider_id ); ?>" class="beplus-providers-toc__link">
								<?php echo esc_html( $provider['title'] ); ?>
								<?php if ( $provider_id === $active_id ) : ?>
									<span class="beplus-active-badge"><?php esc_html_e( 'Active', 'beplus-ai-image-alt-text-generator' ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>

			<div class="beplus-providers-cards">
				<?php
				self::render_active_provider_card( $settings );
				self::render_beplus_free_card( $settings, 'beplus_free' === $active_id );
				?>

				<?php
				self::render_custom_card( $settings, 'custom' === $active_id );
				self::render_gemini_card( $settings, 'gemini' === $active_id );
				self::render_openai_card( $settings, 'openai' === $active_id );
				self::render_anthropic_card( $settings, 'anthropic' === $active_id );
				self::render_commandcode_card( $settings, 'commandcode' === $active_id );
				self::render_compatible_card(
					$settings,
					'deepseek',
					__( 'DeepSeek', 'beplus-ai-image-alt-text-generator' ),
					__( 'Vision works on deepseek-v4-flash. Thinking models return an empty answer; deepseek-v4-pro does not accept images.', 'beplus-ai-image-alt-text-generator' ),
					'https://api.deepseek.com',
					'e.g. deepseek-v4-flash',
					'deepseek' === $active_id
				);
				self::render_compatible_card(
					$settings,
					'grok',
					__( 'Grok (xAI)', 'beplus-ai-image-alt-text-generator' ),
					__( 'grok-4.7 accepts images, but reasoning often cannot be turned off, so expect empty answers. Prefer Gemini Flash-Lite or GPT-4o-mini.', 'beplus-ai-image-alt-text-generator' ),
					'https://api.x.ai/v1',
					'e.g. grok-4.7',
					'grok' === $active_id
				);
				self::render_compatible_card(
					$settings,
					'openrouter',
					__( 'OpenRouter', 'beplus-ai-image-alt-text-generator' ),
					__( 'Pick a vision model that answers directly, such as google/gemini-2.5-flash or openai/gpt-4o-mini. Skip slugs with thinking, reasoner, or medium.', 'beplus-ai-image-alt-text-generator' ),
					'https://openrouter.ai/api/v1',
					'e.g. google/gemini-2.5-flash',
					'openrouter' === $active_id
				);
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a password input for an API key without putting the saved secret in
	 * the HTML.
	 *
	 * `type="password"` only hides the value on screen; the value attribute still
	 * ships the key to anyone who opens the page source. The field is left empty
	 * and a placeholder reports whether a key is stored, so saving the form without
	 * retyping it keeps the existing value.
	 *
	 * @param string $opt_key  Option name.
	 * @param string $field_id Field id, also the setting key.
	 * @param string $current  Currently stored key (used only to pick the hint).
	 * @return void
	 */
	private static function render_key_input( string $opt_key, string $field_id, string $current ): void {
		$has_key = '' !== trim( $current );
		?>
		<input type="password"
			name="<?php echo esc_attr( $opt_key ); ?>[<?php echo esc_attr( $field_id ); ?>]"
			id="<?php echo esc_attr( $field_id ); ?>"
			value=""
			class="regular-text"
			autocomplete="new-password"
			placeholder="<?php echo $has_key ? esc_attr__( '•••••••• key saved', 'beplus-ai-image-alt-text-generator' ) : esc_attr__( 'Paste the key here', 'beplus-ai-image-alt-text-generator' ); ?>">
		<?php if ( $has_key ) : ?>
			<p class="description"><?php esc_html_e( 'A key is already saved. Leave this field empty to keep it.', 'beplus-ai-image-alt-text-generator' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Card: the bundled free provider.
	 *
	 * Deliberately has no key field, no model picker and no "Test connection"
	 * button: there is nothing for the user to configure, and nothing that names the
	 * upstream vendor (D-039).
	 *
	 * @param array<string, mixed> $settings  Settings.
	 * @param bool                 $is_active Whether this provider is active.
	 * @return void
	 */
	private static function render_beplus_free_card( array $settings, bool $is_active ): void {
		?>
		<div class="beplus-alt-settings__card" id="beplus-card-beplus_free">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Beplus Vision (Free)', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<span class="beplus-provider-badges">
						<span class="beplus-provider-pill is-ready"><?php esc_html_e( 'Included', 'beplus-ai-image-alt-text-generator' ); ?></span>
						<?php if ( $is_active ) : ?>
							<span class="beplus-active-badge"><?php esc_html_e( 'Active', 'beplus-ai-image-alt-text-generator' ); ?></span>
						<?php endif; ?>
					</span>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Included with the plugin — no account or API key required. A daily allowance is shared by this site; when it runs out it resets automatically.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<p class="description"><?php esc_html_e( 'This provider is managed by the plugin. It has no settings to change: pick another provider below only if you want to use your own account.', 'beplus-ai-image-alt-text-generator' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Card 1: which provider is active.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function render_active_provider_card( array $settings ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;

		// Custom is listed first in the dropdown for the same reason its card is
		// second on the page: it is the alternative to every first-party entry.
		$options = array(
			'beplus_free' => __( 'Beplus Vision (Free — no key needed)', 'beplus-ai-image-alt-text-generator' ),
			'gemini'      => __( 'Google Gemini (Recommended - Ultra Fast)', 'beplus-ai-image-alt-text-generator' ),
			'openai'      => __( 'OpenAI (GPT-4o / GPT-4o-mini)', 'beplus-ai-image-alt-text-generator' ),
			'anthropic'   => __( 'Anthropic Claude (3.5 Sonnet / Haiku)', 'beplus-ai-image-alt-text-generator' ),
			'commandcode' => __( 'Command Code (commandcode.ai)', 'beplus-ai-image-alt-text-generator' ),
			'deepseek'    => __( 'DeepSeek', 'beplus-ai-image-alt-text-generator' ),
			'grok'        => __( 'Grok (xAI)', 'beplus-ai-image-alt-text-generator' ),
			'openrouter'  => __( 'OpenRouter', 'beplus-ai-image-alt-text-generator' ),
			'custom'      => __( 'Custom Provider (OpenAI-compatible endpoint)', 'beplus-ai-image-alt-text-generator' ),
		);
		?>
		<div class="beplus-alt-settings__card" id="beplus-card-active-provider">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Active Provider', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Choose which vision provider generates alt text. Model lists are bundled with the plugin and refreshed in each release.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="active_provider"><strong><?php esc_html_e( 'Active AI Vision Provider', 'beplus-ai-image-alt-text-generator' ); ?></strong></label>
					</th>
					<td>
						<select name="<?php echo esc_attr( $opt_key ); ?>[active_provider]" id="active_provider" class="regular-text">
							<?php foreach ( $options as $provider_id => $label ) : ?>
								<option value="<?php echo esc_attr( $provider_id ); ?>" <?php selected( $settings['active_provider'], $provider_id ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<?php self::render_model_note(); ?>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Card 2: the user-defined OpenAI-compatible endpoint.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param bool                 $is_active Whether this provider is active.
	 * @return void
	 */
	private static function render_custom_card( array $settings, bool $is_active ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card" id="beplus-card-custom">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Custom Provider', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<?php self::render_status_badges( '' !== trim( (string) $settings['custom_base_url'] ), $is_active ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Any OpenAI-compatible endpoint. Supply the base URL, an optional key, and a model id. The model is typed by hand because the endpoint belongs to you.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="custom_name"><?php esc_html_e( 'Provider Name', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="text" name="<?php echo esc_attr( $opt_key ); ?>[custom_name]" id="custom_name" value="<?php echo esc_attr( $settings['custom_name'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. My Gateway', 'beplus-ai-image-alt-text-generator' ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="custom_base_url"><?php esc_html_e( 'API Base URL', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="url" name="<?php echo esc_attr( $opt_key ); ?>[custom_base_url]" id="custom_base_url" value="<?php echo esc_attr( $settings['custom_base_url'] ); ?>" class="regular-text" placeholder="https://api.example.com/v1">
						<p class="description"><?php esc_html_e( 'OpenAI-compatible root (usually ends in /v1). Requests go to {base}/chat/completions.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="custom_api_key"><?php esc_html_e( 'API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<?php self::render_key_input( $opt_key, 'custom_api_key', (string) $settings['custom_api_key'] ); ?>
						<button type="button" class="button beplus-test-btn" data-provider="custom"><?php esc_html_e( 'Test Custom Provider', 'beplus-ai-image-alt-text-generator' ); ?></button>
						<span class="beplus-test-status" id="custom-status"></span>
						<p class="description"><?php esc_html_e( 'Sent as an Authorization: Bearer header. Leave empty only if the endpoint does not require a key.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="custom_model"><?php esc_html_e( 'Model', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="text" name="<?php echo esc_attr( $opt_key ); ?>[custom_model]" id="custom_model" value="<?php echo esc_attr( $settings['custom_model'] ); ?>" class="regular-text" placeholder="e.g. gpt-4o-mini">
						<p class="description"><?php esc_html_e( 'The exact model id your endpoint expects for vision requests.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Google Gemini card.
	 *
	 * @param array<string, mixed> $settings  Settings.
	 * @param bool                 $is_active Whether this provider is active.
	 * @return void
	 */
	private static function render_gemini_card( array $settings, bool $is_active ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card" id="beplus-card-gemini">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Google Gemini', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<?php self::render_status_badges( '' !== trim( (string) $settings['gemini_api_key'] ), $is_active ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Your own Google AI Studio key. Leave this provider alone if you are using Beplus Vision (Free) above.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="gemini_api_key"><?php esc_html_e( 'Gemini API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<?php self::render_key_input( $opt_key, 'gemini_api_key', (string) $settings['gemini_api_key'] ); ?>
						<button type="button" class="button beplus-test-btn" data-provider="gemini"><?php esc_html_e( 'Test Gemini Connection', 'beplus-ai-image-alt-text-generator' ); ?></button>
						<span class="beplus-test-status" id="gemini-status"></span>
						<p class="description">
							<?php
							printf(
								/* translators: %s: URL link to Google AI Studio */
								wp_kses_post( __( 'Get your free Gemini API Key from <a href="%s" target="_blank" rel="noopener">Google AI Studio</a>.', 'beplus-ai-image-alt-text-generator' ) ),
								'https://aistudio.google.com/app/apikey'
							);
							?>
						</p>
					</td>
				</tr>
				<?php self::render_model_row( $settings, 'gemini', __( 'Gemini Model', 'beplus-ai-image-alt-text-generator' ), 'e.g. gemini-3.5-flash-lite' ); ?>
			</table>
		</div>
		<?php
	}

	/**
	 * OpenAI card.
	 *
	 * @param array<string, mixed> $settings  Settings.
	 * @param bool                 $is_active Whether this provider is active.
	 * @return void
	 */
	private static function render_openai_card( array $settings, bool $is_active ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card" id="beplus-card-openai">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'OpenAI', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<?php self::render_status_badges( '' !== trim( (string) $settings['openai_api_key'] ), $is_active ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'GPT-4o and other OpenAI vision models. A public image URL is used unless Base64 is enabled.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="openai_api_key"><?php esc_html_e( 'OpenAI API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<?php self::render_key_input( $opt_key, 'openai_api_key', (string) $settings['openai_api_key'] ); ?>
						<button type="button" class="button beplus-test-btn" data-provider="openai"><?php esc_html_e( 'Test OpenAI Connection', 'beplus-ai-image-alt-text-generator' ); ?></button>
						<span class="beplus-test-status" id="openai-status"></span>
						<p class="description">
							<?php
							printf(
								/* translators: %s: URL link to OpenAI */
								wp_kses_post( __( 'Get your API key from your <a href="%s" target="_blank" rel="noopener">OpenAI Developer Dashboard</a>.', 'beplus-ai-image-alt-text-generator' ) ),
								'https://platform.openai.com/api-keys'
							);
							?>
						</p>
					</td>
				</tr>
				<?php self::render_model_row( $settings, 'openai', __( 'OpenAI Model', 'beplus-ai-image-alt-text-generator' ), 'e.g. gpt-4o-mini' ); ?>
			</table>
		</div>
		<?php
	}

	/**
	 * Anthropic card.
	 *
	 * @param array<string, mixed> $settings  Settings.
	 * @param bool                 $is_active Whether this provider is active.
	 * @return void
	 */
	private static function render_anthropic_card( array $settings, bool $is_active ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card" id="beplus-card-anthropic">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Anthropic Claude', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<?php self::render_status_badges( '' !== trim( (string) $settings['anthropic_api_key'] ), $is_active ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Claude vision models. Images are always sent as Base64.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="anthropic_api_key"><?php esc_html_e( 'Anthropic API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<?php self::render_key_input( $opt_key, 'anthropic_api_key', (string) $settings['anthropic_api_key'] ); ?>
						<button type="button" class="button beplus-test-btn" data-provider="anthropic"><?php esc_html_e( 'Test Anthropic Connection', 'beplus-ai-image-alt-text-generator' ); ?></button>
						<span class="beplus-test-status" id="anthropic-status"></span>
						<p class="description">
							<?php
							printf(
								/* translators: %s: URL link to Anthropic */
								wp_kses_post( __( 'Get your API key from the <a href="%s" target="_blank" rel="noopener">Anthropic Console</a>.', 'beplus-ai-image-alt-text-generator' ) ),
								'https://console.anthropic.com/'
							);
							?>
						</p>
					</td>
				</tr>
				<?php self::render_model_row( $settings, 'anthropic', __( 'Claude Model', 'beplus-ai-image-alt-text-generator' ), 'e.g. claude-3-5-sonnet-20241022' ); ?>
				<tr>
					<td colspan="2">
						<p class="description"><?php esc_html_e( 'Enter the Claude model ID from the Anthropic console if it is not in the list.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Command Code card.
	 *
	 * @param array<string, mixed> $settings  Settings.
	 * @param bool                 $is_active Whether this provider is active.
	 * @return void
	 */
	private static function render_commandcode_card( array $settings, bool $is_active ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card" id="beplus-card-commandcode">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Command Code', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<?php self::render_status_badges( '' !== trim( (string) $settings['commandcode_api_key'] ), $is_active ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'OpenAI-compatible gateway at commandcode.ai. One key covers Claude, GPT, Gemini and open models.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="commandcode_api_key"><?php esc_html_e( 'Command Code API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<?php self::render_key_input( $opt_key, 'commandcode_api_key', (string) $settings['commandcode_api_key'] ); ?>
						<button type="button" class="button beplus-test-btn" data-provider="commandcode"><?php esc_html_e( 'Test Command Code', 'beplus-ai-image-alt-text-generator' ); ?></button>
						<span class="beplus-test-status" id="commandcode-status"></span>
						<p class="description">
							<?php
							printf(
								/* translators: %s: URL to Command Code Studio */
								wp_kses_post( __( 'Create a key in <a href="%s" target="_blank" rel="noopener">Command Code Studio</a>. One key covers Claude, GPT, Gemini and open models.', 'beplus-ai-image-alt-text-generator' ) ),
								'https://commandcode.ai/'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="commandcode_base_url"><?php esc_html_e( 'API Base URL', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="url" name="<?php echo esc_attr( $opt_key ); ?>[commandcode_base_url]" id="commandcode_base_url" value="<?php echo esc_attr( $settings['commandcode_base_url'] ); ?>" class="regular-text" placeholder="https://api.commandcode.ai/provider/v1">
						<p class="description"><?php esc_html_e( 'OpenAI-compatible root. The plugin calls {base}/chat/completions.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
				<?php self::render_model_row( $settings, 'commandcode', __( 'Command Code Model', 'beplus-ai-image-alt-text-generator' ), 'e.g. deepseek/deepseek-v4-flash' ); ?>
			</table>
		</div>
		<?php
	}

	/**
	 * Row with the bundled model dropdown, manual fallback and toggle link.
	 *
	 * The select is populated server-side from `ModelCatalog`, so nothing is
	 * fetched at render time. Manual entry stays available on every card.
	 *
	 * @param array<string, mixed> $settings    Settings.
	 * @param string               $provider_id Provider id.
	 * @param string               $label       Row label.
	 * @param string               $placeholder Manual input placeholder.
	 * @return void
	 */
	private static function render_model_row( array $settings, string $provider_id, string $label, string $placeholder ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		$current = (string) ( $settings[ $provider_id . '_model' ] ?? '' );
		$models  = ModelCatalog::for_provider( $provider_id, $current );
		$known   = isset( $models[ $current ] ) && false === strpos( (string) $models[ $current ], '(current)' );

		// A stored id that is not in the bundled list opens in manual mode, so the
		// user sees the real value instead of a dropdown that silently reshuffles.
		$manual_hidden = $known ? ' style="display:none;"' : '';
		$select_hidden = $known ? '' : ' style="display:none;"';
		?>
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( $provider_id ); ?>_model"><?php echo esc_html( $label ); ?></label>
			</th>
			<td>
				<div class="beplus-model-picker-wrap">
					<div class="beplus-model-field-header">
						<span class="beplus-model-hint" id="<?php echo esc_attr( $provider_id ); ?>-model-hint">
							<?php
							printf(
								/* translators: %d: number of models in the bundled list */
								esc_html__( '%d vision models bundled with the plugin.', 'beplus-ai-image-alt-text-generator' ),
								count( $models )
							);
							?>
						</span>
					</div>

					<select id="<?php echo esc_attr( $provider_id ); ?>_model_select" class="regular-text beplus-model-select" data-provider="<?php echo esc_attr( $provider_id ); ?>" data-target="<?php echo esc_attr( $provider_id ); ?>_model"<?php echo $select_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<?php foreach ( $models as $model_id => $model_label ) : ?>
							<option value="<?php echo esc_attr( $model_id ); ?>" <?php selected( $current, $model_id ); ?>>
								<?php echo esc_html( $model_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<input type="text" name="<?php echo esc_attr( $opt_key ); ?>[<?php echo esc_attr( $provider_id ); ?>_model]" id="<?php echo esc_attr( $provider_id ); ?>_model" value="<?php echo esc_attr( $current ); ?>" class="regular-text beplus-model-manual-input"<?php echo $manual_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> placeholder="<?php echo esc_attr( $placeholder ); ?>">

					<div class="beplus-model-toggle-row">
						<a href="#" class="beplus-toggle-manual" data-provider="<?php echo esc_attr( $provider_id ); ?>">
							<?php echo $known ? esc_html__( 'Switch to manual model entry', 'beplus-ai-image-alt-text-generator' ) : esc_html__( 'Switch back to model dropdown', 'beplus-ai-image-alt-text-generator' ); ?>
						</a>
					</div>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Guidance for picking a model this plugin can read.
	 *
	 * @return void
	 */
	private static function render_model_note(): void {
		?>
		<div class="beplus-model-note">
			<p><?php esc_html_e( 'Use a vision model that writes the answer straight into the response. Alt text is one short sentence. Thinking models spend the budget on hidden reasoning and come back empty.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'The model list ships with the plugin and is refreshed in each update.', 'beplus-ai-image-alt-text-generator' ); ?></li>
				<li><?php esc_html_e( 'Skip names with thinking, reasoner, medium, pro, o1, or o3. Raising Max Output Tokens does not fix those.', 'beplus-ai-image-alt-text-generator' ); ?></li>
			</ul>
		</div>
		<?php
	}

	/**
	 * Connected / Not connected pill plus the Active badge.
	 *
	 * The Active badge is the last element, so it sits on the right edge of the
	 * card header next to the connection pill.
	 *
	 * @param bool $connected Whether a key (or, for Custom, a base URL) is saved.
	 * @param bool $is_active Whether this provider is the active one.
	 * @return void
	 */
	private static function render_status_badges( bool $connected, bool $is_active ): void {
		$class = $connected ? 'is-ready' : 'is-missing';
		$label = $connected
			? __( 'Connected', 'beplus-ai-image-alt-text-generator' )
			: __( 'Not connected', 'beplus-ai-image-alt-text-generator' );

		echo '<span class="beplus-provider-badges">';
		printf(
			'<span class="beplus-provider-pill %1$s">%2$s</span>',
			esc_attr( $class ),
			esc_html( $label )
		);

		if ( $is_active ) {
			printf(
				'<span class="beplus-active-badge">%s</span>',
				esc_html__( 'Active', 'beplus-ai-image-alt-text-generator' )
			);
		}

		echo '</span>';
	}

	/**
	 * Card for a fixed OpenAI-compatible provider.
	 *
	 * @param array<string, mixed> $settings         Settings.
	 * @param string               $id               Provider id.
	 * @param string               $title            Card title.
	 * @param string               $description      Card description.
	 * @param string               $base_placeholder Base URL placeholder.
	 * @param string               $model_placeholder Model placeholder.
	 * @param bool                 $is_active        Whether this provider is active.
	 * @return void
	 */
	private static function render_compatible_card( array $settings, string $id, string $title, string $description, string $base_placeholder, string $model_placeholder, bool $is_active ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card" id="beplus-card-<?php echo esc_attr( $id ); ?>">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php echo esc_html( $title ); ?></h2>
					<?php self::render_status_badges( '' !== trim( (string) ( $settings[ $id . '_api_key' ] ?? '' ) ), $is_active ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php echo esc_html( $description ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr( $id ); ?>_api_key"><?php esc_html_e( 'API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<?php self::render_key_input( $opt_key, $id . '_api_key', (string) ( $settings[ $id . '_api_key' ] ?? '' ) ); ?>
						<button type="button" class="button beplus-test-btn" data-provider="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Test connection', 'beplus-ai-image-alt-text-generator' ); ?></button>
						<span class="beplus-test-status" id="<?php echo esc_attr( $id ); ?>-status"></span>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr( $id ); ?>_base_url"><?php esc_html_e( 'API Base URL', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="url" name="<?php echo esc_attr( $opt_key ); ?>[<?php echo esc_attr( $id ); ?>_base_url]" id="<?php echo esc_attr( $id ); ?>_base_url" value="<?php echo esc_attr( (string) ( $settings[ $id . '_base_url' ] ?? '' ) ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $base_placeholder ); ?>">
					</td>
				</tr>
				<?php self::render_model_row( $settings, $id, __( 'Model', 'beplus-ai-image-alt-text-generator' ), $model_placeholder ); ?>
			</table>
		</div>
		<?php
	}
}
