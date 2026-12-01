<?php
/**
 * ApiProvidersTab — AI Vision provider configuration and live connection tests.
 *
 * Layout: a horizontal tab bar (one tab per provider) with the Active Provider
 * card always first. Switching tabs is handled client-side by JS so the form
 * stays intact and no settings are lost between tab switches.
 *
 * Model pickers read from the bundled `Providers\ModelCatalog` (D-038) — no
 * REST discovery happens on page load.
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
 * Settings → API Providers tab: horizontal provider tabs, one panel per provider.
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

		// Tab definitions: one tab per provider (Active Provider is a standalone card above).
		$tabs = array(
			'beplus_free' => __( 'Beplus Free', 'beplus-ai-image-alt-text-generator' ),
			'gemini'      => __( 'Google Gemini', 'beplus-ai-image-alt-text-generator' ),
			'openai'      => __( 'OpenAI', 'beplus-ai-image-alt-text-generator' ),
			'anthropic'   => __( 'Anthropic', 'beplus-ai-image-alt-text-generator' ),
			'commandcode' => __( 'Command Code', 'beplus-ai-image-alt-text-generator' ),
			'deepseek'    => __( 'DeepSeek', 'beplus-ai-image-alt-text-generator' ),
			'grok'        => __( 'Grok', 'beplus-ai-image-alt-text-generator' ),
			'openrouter'  => __( 'OpenRouter', 'beplus-ai-image-alt-text-generator' ),
			'custom'      => __( 'Custom', 'beplus-ai-image-alt-text-generator' ),
		);

		// Default open tab: show the active provider's own panel, or beplus_free.
		$default_tab = isset( $tabs[ $active_id ] ) ? $active_id : 'beplus_free';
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

		<?php self::render_active_provider_card( $settings ); ?>

		<div class="beplus-provider-tabs" data-default-tab="<?php echo esc_attr( $default_tab ); ?>">

			<!-- Tab bar -->
			<div class="beplus-provider-tabs__bar" role="tablist" aria-label="<?php esc_attr_e( 'AI Providers', 'beplus-ai-image-alt-text-generator' ); ?>">
				<?php foreach ( $tabs as $tab_id => $tab_label ) :
					$is_active_tab  = ( $tab_id === $default_tab );
					$is_active_prov = ( $tab_id === $active_id );
				?>
					<button type="button"
						class="beplus-provider-tabs__tab<?php echo $is_active_tab ? ' is-active' : ''; ?>"
						role="tab"
						aria-selected="<?php echo $is_active_tab ? 'true' : 'false'; ?>"
						aria-controls="beplus-provider-panel-<?php echo esc_attr( $tab_id ); ?>"
						id="beplus-provider-tab-<?php echo esc_attr( $tab_id ); ?>"
						data-tab="<?php echo esc_attr( $tab_id ); ?>">
						<?php echo esc_html( $tab_label ); ?>
						<?php if ( $is_active_prov ) : ?>
							<span class="beplus-active-badge"><?php esc_html_e( 'Active', 'beplus-ai-image-alt-text-generator' ); ?></span>
						<?php endif; ?>
					</button>
				<?php endforeach; ?>
			</div>

			<!-- Panels -->
			<div class="beplus-provider-tabs__panels">

				<!-- Panel: Beplus Vision (Free) -->
				<div class="beplus-provider-tabs__panel<?php echo ( 'beplus_free' === $default_tab ) ? ' is-active' : ''; ?>"
					id="beplus-provider-panel-beplus_free"
					role="tabpanel"
					aria-labelledby="beplus-provider-tab-beplus_free">
					<?php self::render_beplus_free_card( $settings, 'beplus_free' === $active_id ); ?>
				</div>

				<!-- Panel: Google Gemini -->
				<div class="beplus-provider-tabs__panel<?php echo ( 'gemini' === $default_tab ) ? ' is-active' : ''; ?>"
					id="beplus-provider-panel-gemini"
					role="tabpanel"
					aria-labelledby="beplus-provider-tab-gemini">
					<?php self::render_gemini_card( $settings, 'gemini' === $active_id ); ?>
				</div>

				<!-- Panel: OpenAI -->
				<div class="beplus-provider-tabs__panel<?php echo ( 'openai' === $default_tab ) ? ' is-active' : ''; ?>"
					id="beplus-provider-panel-openai"
					role="tabpanel"
					aria-labelledby="beplus-provider-tab-openai">
					<?php self::render_openai_card( $settings, 'openai' === $active_id ); ?>
				</div>

				<!-- Panel: Anthropic -->
				<div class="beplus-provider-tabs__panel<?php echo ( 'anthropic' === $default_tab ) ? ' is-active' : ''; ?>"
					id="beplus-provider-panel-anthropic"
					role="tabpanel"
					aria-labelledby="beplus-provider-tab-anthropic">
					<?php self::render_anthropic_card( $settings, 'anthropic' === $active_id ); ?>
				</div>

				<!-- Panel: Command Code -->
				<div class="beplus-provider-tabs__panel<?php echo ( 'commandcode' === $default_tab ) ? ' is-active' : ''; ?>"
					id="beplus-provider-panel-commandcode"
					role="tabpanel"
					aria-labelledby="beplus-provider-tab-commandcode">
					<?php self::render_commandcode_card( $settings, 'commandcode' === $active_id ); ?>
				</div>

				<!-- Panel: DeepSeek -->
				<div class="beplus-provider-tabs__panel<?php echo ( 'deepseek' === $default_tab ) ? ' is-active' : ''; ?>"
					id="beplus-provider-panel-deepseek"
					role="tabpanel"
					aria-labelledby="beplus-provider-tab-deepseek">
					<?php self::render_compatible_card(
						$settings,
						'deepseek',
						__( 'DeepSeek', 'beplus-ai-image-alt-text-generator' ),
						__( 'Vision works on deepseek-v4-flash. Thinking models return an empty answer; deepseek-v4-pro does not accept images.', 'beplus-ai-image-alt-text-generator' ),
						'https://api.deepseek.com', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
						'e.g. deepseek-v4-flash',
						'deepseek' === $active_id
					); ?>
				</div>

				<!-- Panel: Grok -->
				<div class="beplus-provider-tabs__panel<?php echo ( 'grok' === $default_tab ) ? ' is-active' : ''; ?>"
					id="beplus-provider-panel-grok"
					role="tabpanel"
					aria-labelledby="beplus-provider-tab-grok">
					<?php self::render_compatible_card(
						$settings,
						'grok',
						__( 'Grok (xAI)', 'beplus-ai-image-alt-text-generator' ),
						__( 'grok-4.7 accepts images, but reasoning often cannot be turned off, so expect empty answers. Prefer Gemini Flash-Lite or GPT-4o-mini.', 'beplus-ai-image-alt-text-generator' ),
						'https://api.x.ai/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
						'e.g. grok-4.7',
						'grok' === $active_id
					); ?>
				</div>

				<!-- Panel: OpenRouter -->
				<div class="beplus-provider-tabs__panel<?php echo ( 'openrouter' === $default_tab ) ? ' is-active' : ''; ?>"
					id="beplus-provider-panel-openrouter"
					role="tabpanel"
					aria-labelledby="beplus-provider-tab-openrouter">
					<?php self::render_compatible_card(
						$settings,
						'openrouter',
						__( 'OpenRouter', 'beplus-ai-image-alt-text-generator' ),
						__( 'Pick a vision model that answers directly, such as google/gemini-2.5-flash or openai/gpt-4o-mini. Skip slugs with thinking, reasoner, or medium.', 'beplus-ai-image-alt-text-generator' ),
						'https://openrouter.ai/api/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
						'e.g. google/gemini-2.5-flash',
						'openrouter' === $active_id
					); ?>
				</div>

				<!-- Panel: Custom -->
				<div class="beplus-provider-tabs__panel<?php echo ( 'custom' === $default_tab ) ? ' is-active' : ''; ?>"
					id="beplus-provider-panel-custom"
					role="tabpanel"
					aria-labelledby="beplus-provider-tab-custom">
					<?php self::render_custom_card( $settings, 'custom' === $active_id ); ?>
				</div>

			</div><!-- /.beplus-provider-tabs__panels -->
		</div><!-- /.beplus-provider-tabs -->

		<div class="beplus-model-advice">
			<div class="beplus-model-advice__head">
				<?php echo beplus_ai_image_alt_text_generator_icon( 'lightbulb' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<h3 class="beplus-model-advice__title"><?php esc_html_e( 'Choose AI Model - Advice', 'beplus-ai-image-alt-text-generator' ); ?></h3>
			</div>
			<p class="beplus-model-advice__desc"><?php esc_html_e( 'Alt text is one short sentence. The model only needs to describe what it sees - not reason, plan or explain. Pick fast, direct vision models and avoid anything labelled thinking, reasoner or pro.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			<div class="beplus-model-advice__tips">
				<div class="beplus-model-tip">
					<span class="beplus-model-tip__icon beplus-model-tip__icon--good" aria-hidden="true">✓</span>
					<div>
						<strong><?php esc_html_e( 'Good choices', 'beplus-ai-image-alt-text-generator' ); ?></strong>
						<p><?php esc_html_e( 'Gemini: gemini-flash-lite-latest, gemini-3.5-flash-lite, gemini-3.5-flash-preview...', 'beplus-ai-image-alt-text-generator' ); ?></p>
						<p><?php esc_html_e( 'OpenAI: gpt-4o-mini, gpt-4.1-mini...', 'beplus-ai-image-alt-text-generator' ); ?></p>
						<p><?php esc_html_e( 'Anthropic: claude-3.5-haiku, claude-haiku-4.5...', 'beplus-ai-image-alt-text-generator' ); ?></p>
						<p><?php esc_html_e( 'OpenRouter: google/gemini-3.6-flash, openai/gpt-4o-mini...', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</div>
				</div>
				<div class="beplus-model-tip">
					<span class="beplus-model-tip__icon beplus-model-tip__icon--bad" aria-hidden="true">✗</span>
					<div>
						<strong><?php esc_html_e( 'Avoid', 'beplus-ai-image-alt-text-generator' ); ?></strong>
						<p><?php esc_html_e( 'Models with thinking, reasoner, medium, pro, o1, o3 in the name — they spend the token budget on hidden reasoning and return an empty answer.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</div>
				</div>
				<div class="beplus-model-tip">
					<span class="beplus-model-tip__icon beplus-model-tip__icon--info" aria-hidden="true">i</span>
					<div>
						<strong><?php esc_html_e( 'Max Output Tokens', 'beplus-ai-image-alt-text-generator' ); ?></strong>
						<p><?php esc_html_e( 'A description needs ~60 tokens. Raising this setting does not fix a thinking model — it just gives it more room to reason silently.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a password input for an API key without putting the saved secret in
	 * the HTML.
	 *
	 * @param string $opt_key  Option name.
	 * @param string $field_id Field id, also the setting key.
	 * @param string $current  Currently stored key (used only to pick the hint).
	 * @return void
	 */
	private static function render_key_input( string $opt_key, string $field_id, string $current ): void {
		$has_key   = '' !== trim( $current );
		$clear_key = $field_id . '_clear';
		?>
		<div class="beplus-key-input-wrap">
			<input type="password"
				name="<?php echo esc_attr( $opt_key ); ?>[<?php echo esc_attr( $field_id ); ?>]"
				id="<?php echo esc_attr( $field_id ); ?>"
				value=""
				class="regular-text"
				autocomplete="new-password"
				placeholder="<?php echo $has_key ? esc_attr__( '•••••••• key saved', 'beplus-ai-image-alt-text-generator' ) : esc_attr__( 'Paste the key here', 'beplus-ai-image-alt-text-generator' ); ?>">
			<?php if ( $has_key ) : ?>
				<input type="hidden"
					name="<?php echo esc_attr( $opt_key ); ?>[<?php echo esc_attr( $clear_key ); ?>]"
					id="<?php echo esc_attr( $clear_key ); ?>"
					value="0">
				<button type="button"
					class="button beplus-remove-key-btn"
					data-field="<?php echo esc_attr( $field_id ); ?>"
					data-clear="<?php echo esc_attr( $clear_key ); ?>"
					data-confirm="<?php esc_attr_e( 'Remove this API key? This cannot be undone without re-entering the key.', 'beplus-ai-image-alt-text-generator' ); ?>">
					<?php esc_html_e( 'Remove key', 'beplus-ai-image-alt-text-generator' ); ?>
				</button>
			<?php endif; ?>
		</div>
		<?php if ( $has_key ) : ?>
			<p class="description beplus-key-saved-hint" id="<?php echo esc_attr( $field_id ); ?>-hint">
				<?php esc_html_e( 'A key is already saved. Leave this field empty to keep it.', 'beplus-ai-image-alt-text-generator' ); ?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Card content: the bundled free provider.
	 *
	 * @param array<string, mixed> $settings  Settings.
	 * @param bool                 $is_active Whether this provider is active.
	 * @return void
	 */
	private static function render_beplus_free_card( array $settings, bool $is_active ): void {
		?>
		<div class="beplus-alt-settings__card">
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
	 * Card content: which provider is active.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function render_active_provider_card( array $settings ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;

		$options = array(
			'beplus_free' => __( 'Beplus Vision (Free)', 'beplus-ai-image-alt-text-generator' ),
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
		<div class="beplus-alt-settings__card">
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
						</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Card content: the user-defined OpenAI-compatible endpoint.
	 *
	 * @param array<string, mixed> $settings  Settings.
	 * @param bool                 $is_active Whether this provider is active.
	 * @return void
	 */
	private static function render_custom_card( array $settings, bool $is_active ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card">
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
		<div class="beplus-alt-settings__card">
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
		<div class="beplus-alt-settings__card">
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
		<div class="beplus-alt-settings__card">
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
		<div class="beplus-alt-settings__card">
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
						<?php // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- placeholder text only; the settings screen makes no request to this host. ?>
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
	 * Connected / Not connected pill plus the Active badge.
	 *
	 * @param bool $connected Whether a key (or base URL) is saved.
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
	 * @param array<string, mixed> $settings          Settings.
	 * @param string               $id                Provider id.
	 * @param string               $title             Card title.
	 * @param string               $description       Card description.
	 * @param string               $base_placeholder  Base URL placeholder.
	 * @param string               $model_placeholder Model placeholder.
	 * @param bool                 $is_active         Whether this provider is active.
	 * @return void
	 */
	private static function render_compatible_card( array $settings, string $id, string $title, string $description, string $base_placeholder, string $model_placeholder, bool $is_active ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card">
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
