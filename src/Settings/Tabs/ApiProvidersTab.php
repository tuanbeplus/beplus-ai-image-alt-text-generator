<?php
/**
 * ApiProvidersTab — AI Vision provider configuration and live connection tests.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Settings\Tabs
 */

namespace BeplusAiImageAltTextGenerator\Settings\Tabs;

use BeplusAiImageAltTextGenerator\Settings\SettingsRegistry;
use BeplusAiImageAltTextGenerator\Providers\GeminiProvider;
use BeplusAiImageAltTextGenerator\Providers\OpenAIProvider;
use BeplusAiImageAltTextGenerator\Providers\AnthropicProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ApiProvidersTab {

	/**
	 * Render providers settings tab.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	public static function render( array $settings ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;

		$registry = beplus_ai_image_alt_text_generator_container()->get( \BeplusAiImageAltTextGenerator\Providers\ProviderRegistry::class );
		$active   = $registry->get_active_provider();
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
		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Active Provider', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Choose which vision provider generates alt text. Models are discovered from the saved API key.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="active_provider"><strong><?php esc_html_e( 'Active AI Vision Provider', 'beplus-ai-image-alt-text-generator' ); ?></strong></label>
				</th>
				<td>
					<select name="<?php echo esc_attr( $opt_key ); ?>[active_provider]" id="active_provider" class="regular-text">
						<option value="gemini" <?php selected( $settings['active_provider'], 'gemini' ); ?>>
							<?php esc_html_e( 'Google Gemini (Recommended - Ultra Fast)', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="openai" <?php selected( $settings['active_provider'], 'openai' ); ?>>
							<?php esc_html_e( 'OpenAI (GPT-4o / GPT-4o-mini)', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="anthropic" <?php selected( $settings['active_provider'], 'anthropic' ); ?>>
							<?php esc_html_e( 'Anthropic Claude (3.5 Sonnet / Haiku)', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="commandcode" <?php selected( $settings['active_provider'], 'commandcode' ); ?>>
							<?php esc_html_e( 'Command Code (commandcode.ai)', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="deepseek" <?php selected( $settings['active_provider'], 'deepseek' ); ?>>
							<?php esc_html_e( 'DeepSeek', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="grok" <?php selected( $settings['active_provider'], 'grok' ); ?>>
							<?php esc_html_e( 'Grok (xAI)', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="openrouter" <?php selected( $settings['active_provider'], 'openrouter' ); ?>>
							<?php esc_html_e( 'OpenRouter', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
						<option value="custom" <?php selected( $settings['active_provider'], 'custom' ); ?>>
							<?php esc_html_e( 'Custom Provider (OpenAI-compatible endpoint)', 'beplus-ai-image-alt-text-generator' ); ?>
						</option>
					</select>
					<?php self::render_model_note(); ?>
				</td>
			</tr>
		</table>
		</div>

		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Google Gemini', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<?php self::render_connection_badge( '' !== trim( (string) $settings['gemini_api_key'] ) ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'A shared free key and gemini-3.5-flash-lite are prefilled. Replace the key with your own if you need a private quota.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="gemini_api_key"><?php esc_html_e( 'Gemini API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="password" name="<?php echo esc_attr( $opt_key ); ?>[gemini_api_key]" id="gemini_api_key" value="<?php echo esc_attr( $settings['gemini_api_key'] ); ?>" class="regular-text" autocomplete="off">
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
				<tr>
					<th scope="row">
						<label for="gemini_model"><?php esc_html_e( 'Gemini Model', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<div class="beplus-model-picker-wrap">
							<div class="beplus-model-field-header">
								<span class="beplus-model-hint" id="gemini-model-hint">
									<?php esc_html_e( 'Select an AI model discovered from Google Gemini.', 'beplus-ai-image-alt-text-generator' ); ?>
								</span>
								<button type="button" class="button button-small beplus-reload-models-btn" data-provider="gemini">
									<?php echo beplus_ai_image_alt_text_generator_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Reload Models', 'beplus-ai-image-alt-text-generator' ); ?>
								</button>
							</div>

							<select id="gemini_model_select" class="regular-text beplus-model-select" data-provider="gemini" data-target="gemini_model">
								<option value="<?php echo esc_attr( $settings['gemini_model'] ); ?>"><?php echo esc_html( $settings['gemini_model'] ); ?></option>
							</select>

							<input type="text" name="<?php echo esc_attr( $opt_key ); ?>[gemini_model]" id="gemini_model" value="<?php echo esc_attr( $settings['gemini_model'] ); ?>" class="regular-text beplus-model-manual-input" style="display:none;margin-top:6px;" placeholder="e.g. gemini-3.5-flash-lite">

							<div class="beplus-model-toggle-row" style="margin-top:4px;">
								<a href="#" class="beplus-toggle-manual" data-provider="gemini"><?php esc_html_e( 'Switch to manual model entry', 'beplus-ai-image-alt-text-generator' ); ?></a>
							</div>
						</div>
						<p class="description">
							<?php esc_html_e( 'Prefer a Flash or Flash-Lite model. Skip names with thinking, medium, or pro — those often return an empty answer.', 'beplus-ai-image-alt-text-generator' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'OpenAI', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<?php self::render_connection_badge( '' !== trim( (string) $settings['openai_api_key'] ) ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'GPT-4o and other OpenAI vision models. A public image URL is used unless Base64 is enabled.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="openai_api_key"><?php esc_html_e( 'OpenAI API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="password" name="<?php echo esc_attr( $opt_key ); ?>[openai_api_key]" id="openai_api_key" value="<?php echo esc_attr( $settings['openai_api_key'] ); ?>" class="regular-text" autocomplete="off">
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
				<tr>
					<th scope="row">
						<label for="openai_model"><?php esc_html_e( 'OpenAI Model', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<div class="beplus-model-picker-wrap">
							<div class="beplus-model-field-header">
								<span class="beplus-model-hint" id="openai-model-hint">
									<?php esc_html_e( 'Select an AI model discovered from OpenAI.', 'beplus-ai-image-alt-text-generator' ); ?>
								</span>
								<button type="button" class="button button-small beplus-reload-models-btn" data-provider="openai">
									<?php echo beplus_ai_image_alt_text_generator_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Reload Models', 'beplus-ai-image-alt-text-generator' ); ?>
								</button>
							</div>

							<select id="openai_model_select" class="regular-text beplus-model-select" data-provider="openai" data-target="openai_model">
								<option value="<?php echo esc_attr( $settings['openai_model'] ); ?>"><?php echo esc_html( $settings['openai_model'] ); ?></option>
							</select>

							<input type="text" name="<?php echo esc_attr( $opt_key ); ?>[openai_model]" id="openai_model" value="<?php echo esc_attr( $settings['openai_model'] ); ?>" class="regular-text beplus-model-manual-input" style="display:none;margin-top:6px;" placeholder="e.g. gpt-4o-mini">

							<div class="beplus-model-toggle-row" style="margin-top:4px;">
								<a href="#" class="beplus-toggle-manual" data-provider="openai"><?php esc_html_e( 'Switch to manual model entry', 'beplus-ai-image-alt-text-generator' ); ?></a>
							</div>
						</div>
					</td>
				</tr>
			</table>
		</div>

		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Anthropic Claude', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<?php self::render_connection_badge( '' !== trim( (string) $settings['anthropic_api_key'] ) ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Claude vision models. Images are always sent as Base64.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="anthropic_api_key"><?php esc_html_e( 'Anthropic API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="password" name="<?php echo esc_attr( $opt_key ); ?>[anthropic_api_key]" id="anthropic_api_key" value="<?php echo esc_attr( $settings['anthropic_api_key'] ); ?>" class="regular-text" autocomplete="off">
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
				<tr>
					<th scope="row">
						<label for="anthropic_model"><?php esc_html_e( 'Claude Model', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<div class="beplus-model-picker-wrap">
							<div class="beplus-model-field-header">
								<span class="beplus-model-hint" id="anthropic-model-hint">
									<?php esc_html_e( 'Select a Claude model or enter one manually.', 'beplus-ai-image-alt-text-generator' ); ?>
								</span>
								<button type="button" class="button button-small beplus-reload-models-btn" data-provider="anthropic">
									<?php echo beplus_ai_image_alt_text_generator_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Reload Models', 'beplus-ai-image-alt-text-generator' ); ?>
								</button>
							</div>

							<select id="anthropic_model_select" class="regular-text beplus-model-select" data-provider="anthropic" data-target="anthropic_model">
								<option value="<?php echo esc_attr( $settings['anthropic_model'] ); ?>"><?php echo esc_html( $settings['anthropic_model'] ); ?></option>
							</select>

							<input type="text" name="<?php echo esc_attr( $opt_key ); ?>[anthropic_model]" id="anthropic_model" value="<?php echo esc_attr( $settings['anthropic_model'] ); ?>" class="regular-text beplus-model-manual-input" style="display:none;margin-top:6px;" placeholder="e.g. claude-3-5-sonnet-20241022">

							<div class="beplus-model-toggle-row" style="margin-top:4px;">
								<a href="#" class="beplus-toggle-manual" data-provider="anthropic"><?php esc_html_e( 'Switch to manual model entry', 'beplus-ai-image-alt-text-generator' ); ?></a>
							</div>
						</div>
						<p class="description">
							<?php esc_html_e( 'Enter the Claude model ID from the Anthropic console (e.g. claude-3-5-sonnet-20241022).', 'beplus-ai-image-alt-text-generator' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Command Code', 'beplus-ai-image-alt-text-generator' ); ?></h2>
					<?php self::render_connection_badge( '' !== trim( (string) $settings['commandcode_api_key'] ) ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'OpenAI-compatible gateway at commandcode.ai. One key covers Claude, GPT, Gemini and open models.', 'beplus-ai-image-alt-text-generator' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="commandcode_api_key"><?php esc_html_e( 'Command Code API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="password" name="<?php echo esc_attr( $opt_key ); ?>[commandcode_api_key]" id="commandcode_api_key" value="<?php echo esc_attr( $settings['commandcode_api_key'] ); ?>" class="regular-text" autocomplete="off">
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
						<p class="description"><?php esc_html_e( 'OpenAI-compatible root. The plugin calls {base}/chat/completions and {base}/models.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="commandcode_model"><?php esc_html_e( 'Command Code Model', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<div class="beplus-model-picker-wrap">
							<div class="beplus-model-field-header">
								<span class="beplus-model-hint" id="commandcode-model-hint">
									<?php esc_html_e( 'Reload to fetch the model catalogue from Command Code.', 'beplus-ai-image-alt-text-generator' ); ?>
								</span>
								<button type="button" class="button button-small beplus-reload-models-btn" data-provider="commandcode">
									<?php echo beplus_ai_image_alt_text_generator_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Reload Models', 'beplus-ai-image-alt-text-generator' ); ?>
								</button>
							</div>

							<select id="commandcode_model_select" class="regular-text beplus-model-select" data-provider="commandcode" data-target="commandcode_model">
								<option value="<?php echo esc_attr( $settings['commandcode_model'] ); ?>"><?php echo esc_html( $settings['commandcode_model'] ); ?></option>
							</select>

							<input type="text" name="<?php echo esc_attr( $opt_key ); ?>[commandcode_model]" id="commandcode_model" value="<?php echo esc_attr( $settings['commandcode_model'] ); ?>" class="regular-text beplus-model-manual-input" style="display:none;margin-top:6px;" placeholder="e.g. deepseek/deepseek-v4-flash">

							<div class="beplus-model-toggle-row" style="margin-top:4px;">
								<a href="#" class="beplus-toggle-manual" data-provider="commandcode"><?php esc_html_e( 'Switch to manual model entry', 'beplus-ai-image-alt-text-generator' ); ?></a>
							</div>
						</div>
					</td>
				</tr>
			</table>
		</div>

		<?php
		self::render_compatible_card(
			$settings,
			'deepseek',
			__( 'DeepSeek', 'beplus-ai-image-alt-text-generator' ),
			__( 'Vision works on deepseek-flash only if thinking is disabled. Thinking on returns an empty answer. deepseek-v4-pro does not accept images.', 'beplus-ai-image-alt-text-generator' ),
			'https://api.deepseek.com',
			'e.g. deepseek-flash'
		);
		self::render_compatible_card(
			$settings,
			'grok',
			__( 'Grok (xAI)', 'beplus-ai-image-alt-text-generator' ),
			__( 'grok-4.7 accepts images, but reasoning stays on and often cannot be turned off. Expect empty answers. Prefer Gemini Flash-Lite or GPT-4o-mini.', 'beplus-ai-image-alt-text-generator' ),
			'https://api.x.ai/v1',
			'e.g. grok-4.7'
		);
		self::render_compatible_card(
			$settings,
			'openrouter',
			__( 'OpenRouter', 'beplus-ai-image-alt-text-generator' ),
			__( 'Pick a vision model that answers directly, such as google/gemini-2.5-flash or openai/gpt-4o-mini. Skip slugs with thinking, reasoner, or medium.', 'beplus-ai-image-alt-text-generator' ),
			'https://openrouter.ai/api/v1',
			'e.g. google/gemini-2.5-flash'
		);
		?>

		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
				<h2 class="beplus-alt-settings__card-title"><?php esc_html_e( 'Custom Provider', 'beplus-ai-image-alt-text-generator' ); ?></h2>
				<?php self::render_connection_badge( '' !== trim( (string) $settings['custom_base_url'] ) ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php esc_html_e( 'Any OpenAI-compatible endpoint. Supply the base URL, an optional key, and a model id.', 'beplus-ai-image-alt-text-generator' ); ?></p>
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
						<p class="description"><?php esc_html_e( 'OpenAI-compatible root (usually ends in /v1). Requests go to {base}/chat/completions; model discovery calls {base}/models.', 'beplus-ai-image-alt-text-generator' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="custom_api_key"><?php esc_html_e( 'API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="password" name="<?php echo esc_attr( $opt_key ); ?>[custom_api_key]" id="custom_api_key" value="<?php echo esc_attr( $settings['custom_api_key'] ); ?>" class="regular-text" autocomplete="off">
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
						<div class="beplus-model-picker-wrap">
							<div class="beplus-model-field-header">
								<span class="beplus-model-hint" id="custom-model-hint">
									<?php esc_html_e( 'Reload to fetch models from your endpoint.', 'beplus-ai-image-alt-text-generator' ); ?>
								</span>
								<button type="button" class="button button-small beplus-reload-models-btn" data-provider="custom">
									<?php echo beplus_ai_image_alt_text_generator_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Reload Models', 'beplus-ai-image-alt-text-generator' ); ?>
								</button>
							</div>

							<select id="custom_model_select" class="regular-text beplus-model-select" data-provider="custom" data-target="custom_model">
								<option value="<?php echo esc_attr( $settings['custom_model'] ); ?>"><?php echo esc_html( $settings['custom_model'] ); ?></option>
							</select>

							<input type="text" name="<?php echo esc_attr( $opt_key ); ?>[custom_model]" id="custom_model" value="<?php echo esc_attr( $settings['custom_model'] ); ?>" class="regular-text beplus-model-manual-input" style="display:none;margin-top:6px;" placeholder="e.g. gpt-4o-mini">

							<div class="beplus-model-toggle-row" style="margin-top:4px;">
								<a href="#" class="beplus-toggle-manual" data-provider="custom"><?php esc_html_e( 'Switch to manual model entry', 'beplus-ai-image-alt-text-generator' ); ?></a>
							</div>
						</div>
					</td>
				</tr>
			</table>
		</div>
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
				<li><?php esc_html_e( 'Eg. gemini-3.5-flash-lite, gpt-4o-mini, claude-3-5-haiku...', 'beplus-ai-image-alt-text-generator' ); ?></li>
				<li><?php esc_html_e( 'Skip names with thinking, reasoner, medium, pro, o1, or o3. Raising Max Output Tokens does not fix those.', 'beplus-ai-image-alt-text-generator' ); ?></li>
			</ul>
		</div>
		<?php
	}

	/**
	 * Connected / Not connected pill.
	 *
	 * @param bool $connected Whether a key (or, for Custom, a base URL) is saved.
	 * @return void
	 */
	private static function render_connection_badge( bool $connected ): void {
		$class = $connected ? 'is-ready' : 'is-missing';
		$label = $connected
			? __( 'Connected', 'beplus-ai-image-alt-text-generator' )
			: __( 'Not connected', 'beplus-ai-image-alt-text-generator' );

		printf(
			'<span class="beplus-provider-pill %1$s">%2$s</span>',
			esc_attr( $class ),
			esc_html( $label )
		);
	}

	/**
	 * Card for a fixed OpenAI-compatible provider.
	 *
	 * @param array<string, mixed> $settings    Settings.
	 * @param string               $id          Provider id.
	 * @param string               $title       Card title.
	 * @param string               $description Card description.
	 * @param string               $base_placeholder Base URL placeholder.
	 * @param string               $model_placeholder Model placeholder.
	 * @return void
	 */
	private static function render_compatible_card( array $settings, string $id, string $title, string $description, string $base_placeholder, string $model_placeholder ): void {
		$opt_key = SettingsRegistry::OPTION_KEY;
		?>
		<div class="beplus-alt-settings__card">
			<div class="beplus-alt-settings__card-header">
				<div class="beplus-alt-settings__card-heading">
					<h2 class="beplus-alt-settings__card-title"><?php echo esc_html( $title ); ?></h2>
					<?php self::render_connection_badge( '' !== trim( (string) ( $settings[ $id . '_api_key' ] ?? '' ) ) ); ?>
				</div>
				<p class="beplus-alt-settings__card-desc"><?php echo esc_html( $description ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr( $id ); ?>_api_key"><?php esc_html_e( 'API Key', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<input type="password" name="<?php echo esc_attr( $opt_key ); ?>[<?php echo esc_attr( $id ); ?>_api_key]" id="<?php echo esc_attr( $id ); ?>_api_key" value="<?php echo esc_attr( (string) ( $settings[ $id . '_api_key' ] ?? '' ) ); ?>" class="regular-text" autocomplete="off">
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
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr( $id ); ?>_model"><?php esc_html_e( 'Model', 'beplus-ai-image-alt-text-generator' ); ?></label>
					</th>
					<td>
						<div class="beplus-model-picker-wrap">
							<div class="beplus-model-field-header">
								<span class="beplus-model-hint" id="<?php echo esc_attr( $id ); ?>-model-hint">
									<?php esc_html_e( 'Reload to fetch models, or type an id manually.', 'beplus-ai-image-alt-text-generator' ); ?>
								</span>
								<button type="button" class="button button-small beplus-reload-models-btn" data-provider="<?php echo esc_attr( $id ); ?>">
									<?php echo beplus_ai_image_alt_text_generator_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Reload Models', 'beplus-ai-image-alt-text-generator' ); ?>
								</button>
							</div>
							<select id="<?php echo esc_attr( $id ); ?>_model_select" class="regular-text beplus-model-select" data-provider="<?php echo esc_attr( $id ); ?>" data-target="<?php echo esc_attr( $id ); ?>_model">
								<option value="<?php echo esc_attr( (string) ( $settings[ $id . '_model' ] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $settings[ $id . '_model' ] ?? '' ) ); ?></option>
							</select>
							<input type="text" name="<?php echo esc_attr( $opt_key ); ?>[<?php echo esc_attr( $id ); ?>_model]" id="<?php echo esc_attr( $id ); ?>_model" value="<?php echo esc_attr( (string) ( $settings[ $id . '_model' ] ?? '' ) ); ?>" class="regular-text beplus-model-manual-input" style="display:none;margin-top:6px;" placeholder="<?php echo esc_attr( $model_placeholder ); ?>">
							<div class="beplus-model-toggle-row" style="margin-top:4px;">
								<a href="#" class="beplus-toggle-manual" data-provider="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Switch to manual model entry', 'beplus-ai-image-alt-text-generator' ); ?></a>
							</div>
						</div>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}
}
