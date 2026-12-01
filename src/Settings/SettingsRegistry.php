<?php
/**
 * SettingsRegistry — Plugin options, defaults, sanitization, and settings tabs.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Settings
 */

namespace BeplusAiImageAltTextGenerator\Settings;

use BeplusAiImageAltTextGenerator\Core\AbstractModule;
use BeplusAiImageAltTextGenerator\Settings\Tabs\GeneralTab;
use BeplusAiImageAltTextGenerator\Settings\Tabs\ApiProvidersTab;
use BeplusAiImageAltTextGenerator\Settings\Tabs\PromptRulesTab;
use BeplusAiImageAltTextGenerator\Settings\Tabs\BackupsTab;
use BeplusAiImageAltTextGenerator\Settings\Tabs\DocsTab;
use BeplusAiImageAltTextGenerator\Settings\Tabs\LogsTab;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsRegistry extends AbstractModule {

	public const OPTION_KEY = 'beplus_ai_image_alt_text_generator_settings';

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'wp_redirect', array( $this, 'preserve_settings_tab' ) );
	}

	/**
	 * Register setting with sanitization callback.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			'beplus_ai_image_alt_text_generator_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Get canonical default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			// General Tab.
			'images_per_page'          => 50,
			'orderby'                  => 'date',
			'order'                    => 'desc',
			'missing_only'             => true,
			'batch_size'               => 10,
			// Seconds the server may spend per request. A vision call takes 1.5–3 s,
			// so 15 s covers ~5–10 images and stays under a typical host's 30 s limit.
			'time_budget'              => 15,
			'concurrency'              => 5,
			'throttle_ms'              => 300,
			'max_output_tokens'        => 5000,
			'send_as_base64'           => true,
			// Off by default: uploading an image must not spend a vision call
			// without the site owner asking for it. A saved value still wins,
			// because settings are merged over these defaults.
			'auto_generate_on_upload'  => false,
			'delete_data_on_uninstall' => false,

			// Providers Tab.
			// The bundled free provider is the default: it needs no account, and its
			// restricted gateway key only reaches free-tier models (D-039).
			'active_provider'           => 'beplus_free',
			'beplus_free_api_key'       => 'sk-e5dce41b78e846bb-5nd0j4-d701aeb8',
			'gemini_api_key'            => '',
			'gemini_model'              => 'gemini-3.5-flash-lite',
			'openai_api_key'            => '',
			'openai_model'              => 'gpt-4o-mini',
			'anthropic_api_key'         => '',
			'anthropic_model'           => 'claude-3-5-sonnet-20241022',
			'commandcode_api_key'       => '',
			'commandcode_model'         => 'deepseek/deepseek-v4-flash',
			'commandcode_base_url'      => 'https://api.commandcode.ai/provider/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
			'deepseek_api_key'          => '',
			'deepseek_model'            => 'deepseek-flash',
			'deepseek_base_url'         => 'https://api.deepseek.com', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
			'grok_api_key'              => '',
			'grok_model'                => 'grok-4.7',
			'grok_base_url'             => 'https://api.x.ai/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
			'openrouter_api_key'        => '',
			'openrouter_model'          => 'google/gemini-2.5-flash',
			'openrouter_base_url'       => 'https://openrouter.ai/api/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
			'custom_name'               => '',
			'custom_api_key'            => '',
			'custom_model'              => '',
			'custom_base_url'           => '',

			// Rules & Presets Tab.
			'prompt_preset'            => 'general',
			'max_length'               => 125,
			'custom_prohibited_words'  => '',
			'custom_system_prompt'     => '',
			'custom_user_prompt'       => '',
			// Populated by the "Analyze this site" button; empty until then.
			'site_profile'             => array(),
			'site_system_prompt'       => '',
			'site_instruction'         => '',
		);
	}

	/**
	 * Sanitize settings array on save.
	 *
	 * @param mixed $input Submitted raw values.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ): array {
		if ( ! is_array( $input ) ) {
			return self::get_defaults();
		}

		// Harden against malformed payloads: scalar fields must be scalar. The
		// analysed site profile arrives as a JSON string for this reason — a nested
		// array would be blanked here.
		foreach ( $input as $key => $value ) {
			if ( null !== $value && ! is_scalar( $value ) ) {
				$input[ $key ] = '';
			}
		}

		$defaults = self::get_defaults();
		$saved    = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		// Always start from existing saved settings merged with defaults.
		// This guarantees that saving one tab will NEVER erase settings from other tabs!
		$sanitized = array_merge( $defaults, $saved );

		// General Tab.
		if ( isset( $input['images_per_page'] ) || isset( $input['missing_only'] ) || isset( $input['orderby'] ) ) {
			$per_page = isset( $input['images_per_page'] ) ? absint( $input['images_per_page'] ) : (int) $defaults['images_per_page'];
			$sanitized['images_per_page'] = min( 500, max( 1, $per_page ) );

			$orderby = isset( $input['orderby'] ) ? sanitize_key( (string) $input['orderby'] ) : $defaults['orderby'];
			$sanitized['orderby'] = in_array( $orderby, array( 'title', 'date' ), true ) ? $orderby : $defaults['orderby'];

			$order = isset( $input['order'] ) ? strtolower( sanitize_key( (string) $input['order'] ) ) : $defaults['order'];
			$sanitized['order'] = in_array( $order, array( 'asc', 'desc' ), true ) ? $order : $defaults['order'];

			// Checkboxes submitted on the general tab:
			$sanitized['missing_only']             = ! empty( $input['missing_only'] );
			$sanitized['send_as_base64']           = ! empty( $input['send_as_base64'] );
			$sanitized['auto_generate_on_upload']  = ! empty( $input['auto_generate_on_upload'] );
			$sanitized['delete_data_on_uninstall'] = ! empty( $input['delete_data_on_uninstall'] );
		}

		if ( isset( $input['batch_size'] ) ) {
			$batch_size = absint( $input['batch_size'] );
			// Capped at 20, not 50: a request can only finish as many images as its
			// time budget allows (5–10 at 1.5–3 s each), so a larger chunk never runs
			// in one go — the surplus just circles back through the queue.
			$sanitized['batch_size'] = min( 20, max( 1, $batch_size ) );
		}

		if ( isset( $input['time_budget'] ) ) {
			$time_budget              = absint( $input['time_budget'] );
			$sanitized['time_budget'] = min( 45, max( 5, $time_budget ) );
		}

		if ( isset( $input['throttle_ms'] ) ) {
			$throttle_ms              = absint( $input['throttle_ms'] );
			$sanitized['throttle_ms'] = min( 5000, max( 0, $throttle_ms ) );
		}

		if ( isset( $input['concurrency'] ) ) {
			$concurrency              = absint( $input['concurrency'] );
			$sanitized['concurrency'] = min( 6, max( 1, $concurrency ) );
		}

		if ( isset( $input['max_output_tokens'] ) ) {
			$max_tokens                     = absint( $input['max_output_tokens'] );
			$sanitized['max_output_tokens'] = min( 16384, max( 50, $max_tokens ) );
		}

		// Providers Tab.
		// Clear flags: a `{key}_clear = 1` submission wipes the stored key.
		// The flag is set by the "Remove key" button in the UI.
		$clearable_keys = array( 'gemini_api_key', 'openai_api_key', 'anthropic_api_key', 'commandcode_api_key', 'deepseek_api_key', 'grok_api_key', 'openrouter_api_key', 'custom_api_key' );
		foreach ( $clearable_keys as $key ) {
			$clear_flag = $key . '_clear';
			if ( ! empty( $input[ $clear_flag ] ) && '1' === (string) $input[ $clear_flag ] ) {
				$sanitized[ $key ] = '';
			}
		}

		if ( isset( $input['active_provider'] ) ) {
			$valid_providers = array( 'beplus_free', 'gemini', 'openai', 'anthropic', 'commandcode', 'deepseek', 'grok', 'openrouter', 'custom' );
			$sanitized['active_provider'] = in_array( $input['active_provider'], $valid_providers, true )
				? (string) $input['active_provider']
				: $defaults['active_provider'];
		}

		// The bundled free provider is not user-configurable: its key, base URL and
		// model list are fixed in code. Ignore any attempt to set them so a crafted
		// options.php POST cannot point it somewhere else (D-039).
		unset( $sanitized['beplus_free_model'], $sanitized['beplus_free_base_url'] );

		if ( isset( $input['beplus_free_api_key'] ) && '' !== trim( (string) $input['beplus_free_api_key'] ) ) {
			$sanitized['beplus_free_api_key'] = sanitize_text_field( $input['beplus_free_api_key'] );
		}

		// An empty submission means "keep the saved key": the field is rendered
		// blank on purpose so the secret never appears in the HTML (D-039).
		if ( isset( $input['gemini_api_key'] ) && '' !== trim( (string) $input['gemini_api_key'] ) ) {
			$sanitized['gemini_api_key'] = sanitize_text_field( $input['gemini_api_key'] );
		}

		if ( isset( $input['gemini_model'] ) && '' !== trim( $input['gemini_model'] ) ) {
			$sanitized['gemini_model'] = sanitize_text_field( $input['gemini_model'] );
		}

		// An empty submission means "keep the saved key": the field is rendered
		// blank on purpose so the secret never appears in the HTML (D-039).
		if ( isset( $input['openai_api_key'] ) && '' !== trim( (string) $input['openai_api_key'] ) ) {
			$sanitized['openai_api_key'] = sanitize_text_field( $input['openai_api_key'] );
		}

		if ( isset( $input['openai_model'] ) && '' !== trim( $input['openai_model'] ) ) {
			$sanitized['openai_model'] = sanitize_text_field( $input['openai_model'] );
		}

		// An empty submission means "keep the saved key": the field is rendered
		// blank on purpose so the secret never appears in the HTML (D-039).
		if ( isset( $input['anthropic_api_key'] ) && '' !== trim( (string) $input['anthropic_api_key'] ) ) {
			$sanitized['anthropic_api_key'] = sanitize_text_field( $input['anthropic_api_key'] );
		}

		if ( isset( $input['anthropic_model'] ) && '' !== trim( $input['anthropic_model'] ) ) {
			$sanitized['anthropic_model'] = sanitize_text_field( $input['anthropic_model'] );
		}

		// An empty submission means "keep the saved key": the field is rendered
		// blank on purpose so the secret never appears in the HTML (D-039).
		if ( isset( $input['commandcode_api_key'] ) && '' !== trim( (string) $input['commandcode_api_key'] ) ) {
			$sanitized['commandcode_api_key'] = sanitize_text_field( $input['commandcode_api_key'] );
		}

		if ( isset( $input['commandcode_model'] ) && '' !== trim( $input['commandcode_model'] ) ) {
			$sanitized['commandcode_model'] = sanitize_text_field( $input['commandcode_model'] );
		}

		if ( isset( $input['commandcode_base_url'] ) && '' !== trim( $input['commandcode_base_url'] ) ) {
			$sanitized['commandcode_base_url'] = esc_url_raw( trim( $input['commandcode_base_url'] ) );
		}

		foreach ( array( 'deepseek', 'grok', 'openrouter' ) as $provider_id ) {
			if ( isset( $input[ $provider_id . '_api_key' ] ) ) {
				$sanitized[ $provider_id . '_api_key' ] = sanitize_text_field( $input[ $provider_id . '_api_key' ] );
			}

			if ( isset( $input[ $provider_id . '_model' ] ) && '' !== trim( $input[ $provider_id . '_model' ] ) ) {
				$sanitized[ $provider_id . '_model' ] = sanitize_text_field( $input[ $provider_id . '_model' ] );
			}

			if ( isset( $input[ $provider_id . '_base_url' ] ) && '' !== trim( $input[ $provider_id . '_base_url' ] ) ) {
				$sanitized[ $provider_id . '_base_url' ] = esc_url_raw( trim( $input[ $provider_id . '_base_url' ] ) );
			}
		}

		if ( isset( $input['custom_name'] ) ) {
			$sanitized['custom_name'] = sanitize_text_field( $input['custom_name'] );
		}

		// An empty submission means "keep the saved key": the field is rendered
		// blank on purpose so the secret never appears in the HTML (D-039).
		if ( isset( $input['custom_api_key'] ) && '' !== trim( (string) $input['custom_api_key'] ) ) {
			$sanitized['custom_api_key'] = sanitize_text_field( $input['custom_api_key'] );
		}

		if ( isset( $input['custom_model'] ) ) {
			$sanitized['custom_model'] = sanitize_text_field( $input['custom_model'] );
		}

		if ( isset( $input['custom_base_url'] ) ) {
			$sanitized['custom_base_url'] = '' !== trim( $input['custom_base_url'] )
				? esc_url_raw( trim( $input['custom_base_url'] ) )
				: '';
		}

		// Rules Tab.
		if ( isset( $input['prompt_preset'] ) ) {
			$valid_presets = \BeplusAiImageAltTextGenerator\Engine\Presets::ids();
			$sanitized['prompt_preset'] = in_array( $input['prompt_preset'], $valid_presets, true )
				? (string) $input['prompt_preset']
				: $defaults['prompt_preset'];
		}

		// The analysed profile is written by the REST endpoint, not by this form, so
		// it never arrives here. Guard anyway: a nested array would break the option.
		if ( isset( $input['site_system_prompt'] ) ) {
			$sanitized['site_system_prompt'] = sanitize_textarea_field( $input['site_system_prompt'] );
		}

		if ( isset( $input['site_instruction'] ) ) {
			$sanitized['site_instruction'] = sanitize_textarea_field( $input['site_instruction'] );
		}

		// The analysed profile travels as JSON because a nested array is normalised
		// away by the scalar guard above. Only a well-formed object with the expected
		// keys is stored; a broken payload keeps the previous profile instead of
		// wiping it, which is what made the settings screen report "Not analysed"
		// after a successful analysis (D-043).
		if ( isset( $input['site_profile'] ) && is_string( $input['site_profile'] ) ) {
			$decoded = json_decode( wp_unslash( $input['site_profile'] ), true );

			if ( is_array( $decoded ) && ! empty( $decoded['version'] ) && isset( $decoded['type'] ) ) {
				$sanitized['site_profile'] = array(
					'version'       => (int) $decoded['version'],
					'name'          => sanitize_text_field( (string) ( $decoded['name'] ?? '' ) ),
					'tagline'       => sanitize_text_field( (string) ( $decoded['tagline'] ?? '' ) ),
					'language'      => sanitize_key( (string) ( $decoded['language'] ?? 'en' ) ),
					'language_name' => sanitize_text_field( (string) ( $decoded['language_name'] ?? '' ) ),
					'has_wc'        => ! empty( $decoded['has_wc'] ),
					'type'          => sanitize_key( (string) $decoded['type'] ),
					'categories'    => array_map( 'sanitize_text_field', array_slice( (array) ( $decoded['categories'] ?? array() ), 0, 20 ) ),
					'products'      => array_map( 'sanitize_text_field', array_slice( (array) ( $decoded['products'] ?? array() ), 0, 20 ) ),
					'content'       => array_map( 'sanitize_text_field', array_slice( (array) ( $decoded['content'] ?? array() ), 0, 30 ) ),
					'counts'        => array(
						'products' => (int) ( $decoded['counts']['products'] ?? 0 ),
						'posts'    => (int) ( $decoded['counts']['posts'] ?? 0 ),
						'pages'    => (int) ( $decoded['counts']['pages'] ?? 0 ),
					),
					'analyzed_at'   => (int) ( $decoded['analyzed_at'] ?? time() ),
				);
			}
		}

		if ( isset( $input['max_length'] ) ) {
			$max_len = absint( $input['max_length'] );
			$sanitized['max_length'] = min( 250, max( 50, $max_len ) );
		}

		if ( isset( $input['custom_prohibited_words'] ) ) {
			$sanitized['custom_prohibited_words'] = sanitize_textarea_field( $input['custom_prohibited_words'] );
		}

		if ( isset( $input['custom_system_prompt'] ) ) {
			$sanitized['custom_system_prompt'] = sanitize_textarea_field( $input['custom_system_prompt'] );
		}

		if ( isset( $input['custom_user_prompt'] ) ) {
			$sanitized['custom_user_prompt'] = sanitize_textarea_field( $input['custom_user_prompt'] );
		}

		beplus_ai_image_alt_text_generator_reset_settings_cache();

		return $sanitized;
	}

	/**
	 * Preserve active tab on settings save redirect.
	 *
	 * @param string $location Redirect URL.
	 * @return string
	 */
	public function preserve_settings_tab( string $location ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$option_page = isset( $_POST['option_page'] ) ? sanitize_text_field( wp_unslash( $_POST['option_page'] ) ) : '';
		if ( 'beplus_ai_image_alt_text_generator_settings_group' !== $option_page ) {
			return $location;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$tab = isset( $_POST['current_tab'] ) ? sanitize_key( wp_unslash( $_POST['current_tab'] ) ) : '';
		if ( ! empty( $tab ) ) {
			$location = add_query_arg( 'tab', $tab, $location );
		}

		return $location;
	}

	/**
	 * Render the full settings page with tabs.
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'beplus-ai-image-alt-text-generator' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$settings   = beplus_ai_image_alt_text_generator_get_settings();

		$tabs = array(
			'general'   => array(
				'label' => __( 'General', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'settings',
			),
			'providers' => array(
				'label' => __( 'API Providers', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'cloud',
			),
			'rules'     => array(
				'label' => __( 'Rules & Presets', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'shield',
			),
			'backups'   => array(
				'label' => __( 'Backups & Rollback', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'archive',
			),
			'logs'      => array(
				'label' => __( 'Error Log', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'alert',
			),
			'docs'      => array(
				'label' => __( 'Documentation & SEO', 'beplus-ai-image-alt-text-generator' ),
				'icon'  => 'book',
			),
		);

		if ( ! array_key_exists( $active_tab, $tabs ) ) {
			$active_tab = 'general';
		}

		$saves = in_array( $active_tab, array( 'general', 'providers', 'rules' ), true );
		?>
		<div class="wrap beplus-alt-text-wrap beplus-alt-settings">
			<div class="beplus-alt-settings__header" style="<?php echo esc_attr( '--beplus-header-banner: url(' . $this->plugin_url . 'admin/imgs/beplus-ai-alt-text-generator-banner.webp)' ); ?>">
				<div class="beplus-alt-settings__title-group">
					<h1 class="beplus-alt-settings__title"><?php esc_html_e( 'Alt Text Settings', 'beplus-ai-image-alt-text-generator' ); ?></h1>
					<p class="beplus-alt-settings__subtitle">
						<?php esc_html_e( 'Configure AI vision providers, brand safety rules, and alt text generation.', 'beplus-ai-image-alt-text-generator' ); ?>
					</p>
				</div>
				<div class="beplus-alt-settings__badge">v<?php echo esc_html( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_VERSION ); ?></div>
			</div>

			<nav class="beplus-alt-settings__tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'beplus-ai-image-alt-text-generator' ); ?>">
				<?php foreach ( $tabs as $tab_key => $tab ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'beplus-ai-image-alt-text-generator-settings', 'tab' => $tab_key ), admin_url( 'admin.php' ) ) ); ?>"
						class="beplus-alt-settings__tab<?php echo $active_tab === $tab_key ? ' is-active' : ''; ?>">
						<?php echo beplus_ai_image_alt_text_generator_icon( $tab['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php echo esc_html( $tab['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( $saves ) : ?>
				<form method="post" action="options.php" id="beplus-settings-form" class="beplus-alt-settings__form">
					<?php
					if ( function_exists( 'settings_fields' ) ) {
						settings_fields( 'beplus_ai_image_alt_text_generator_settings_group' );
					}
					echo '<input type="hidden" name="current_tab" value="' . esc_attr( $active_tab ) . '">';

					if ( 'general' === $active_tab ) {
						GeneralTab::render( $settings );
					} elseif ( 'providers' === $active_tab ) {
						ApiProvidersTab::render( $settings );
					} elseif ( 'rules' === $active_tab ) {
						PromptRulesTab::render( $settings );
					}
					?>
					<div class="beplus-alt-settings__actions">
						<?php
						if ( function_exists( 'submit_button' ) ) {
							submit_button( __( 'Save Changes', 'beplus-ai-image-alt-text-generator' ), 'primary', 'submit', false, array( 'id' => 'beplus-alt-save-btn' ) );
						} else {
							printf(
								'<button type="submit" class="button button-primary" id="beplus-alt-save-btn">%s</button>',
								esc_html__( 'Save Changes', 'beplus-ai-image-alt-text-generator' )
							);
						}
						?>
					</div>
				</form>
			<?php elseif ( 'backups' === $active_tab ) : ?>
				<?php BackupsTab::render( $settings ); ?>
			<?php elseif ( 'logs' === $active_tab ) : ?>
				<?php LogsTab::render( $settings ); ?>
			<?php else : ?>
				<?php DocsTab::render( $settings ); ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
