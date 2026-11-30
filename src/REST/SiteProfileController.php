<?php
/**
 * SiteProfileController — analyses this install and previews the generated preset.
 *
 * Two routes, both admin-only and nonce-protected:
 *
 *   POST /site/analyze   read the site, return the profile plus the prompt it would
 *                        produce. Writes nothing.
 *   POST /site/apply     store that profile and prompt in the settings.
 *
 * Splitting them means the user sees exactly what will be used before it is saved,
 * and can edit the prompt in the form afterwards (D-040).
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage REST
 */

namespace BeplusAiImageAltTextGenerator\REST;

use BeplusAiImageAltTextGenerator\Engine\Presets;
use BeplusAiImageAltTextGenerator\Engine\SiteProfile;
use BeplusAiImageAltTextGenerator\Settings\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST endpoints that analyse this install and store the generated preset.
 */
class SiteProfileController extends \WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'beplus-ai-image-alt-text-generator/v1';

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'site';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/analyze',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'analyze' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/apply',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'apply' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/setup-dismissed',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'setup_dismissed' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/save-setup',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_setup' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'active_provider' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'prompt_preset'   => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'max_length'      => array(
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Remember that this user closed the first-run walkthrough.
	 *
	 * Per user, not per site: the next admin should still see the steps if the install
	 * is not set up.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function setup_dismissed( \WP_REST_Request $request ): \WP_REST_Response {
		update_user_meta( get_current_user_id(), 'beplus_quick_setup_dismissed', 1 );

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Save the three setup fields (active provider, prompt preset, max length)
	 * directly from the generator page without visiting the Settings screen.
	 *
	 * Uses the same merge-based approach as `sanitize_settings()` so only these
	 * three keys are touched; everything else is preserved.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_setup( \WP_REST_Request $request ): \WP_REST_Response {
		$stored = get_option( SettingsRegistry::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$valid_providers = array( 'beplus_free', 'gemini', 'openai', 'anthropic', 'commandcode', 'deepseek', 'grok', 'openrouter', 'custom' );
		$valid_presets   = Presets::ids();

		$changed = array();

		$new_provider = (string) $request->get_param( 'active_provider' );
		if ( $new_provider && in_array( $new_provider, $valid_providers, true ) ) {
			$stored['active_provider'] = $new_provider;
			$changed[]                 = 'active_provider';
		}

		$new_preset = (string) $request->get_param( 'prompt_preset' );
		if ( $new_preset && in_array( $new_preset, $valid_presets, true ) ) {
			$stored['prompt_preset'] = $new_preset;
			$changed[]               = 'prompt_preset';
		}

		$new_max = (int) $request->get_param( 'max_length' );
		if ( $new_max > 0 ) {
			$stored['max_length'] = min( 500, max( 50, $new_max ) );
			$changed[]            = 'max_length';
		}

		if ( empty( $changed ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'Nothing to save.' ) );
		}

		update_option( SettingsRegistry::OPTION_KEY, $stored );
		beplus_ai_image_alt_text_generator_reset_settings_cache();

		// Return the new provider's configured state so the UI can update the pill.
		$registry = \BeplusAiImageAltTextGenerator\Providers\ProviderRegistry::class;
		// Use a fresh settings read to reflect the just-saved values.
		$fresh_settings  = beplus_ai_image_alt_text_generator_get_settings();
		$active_id       = (string) ( $fresh_settings['active_provider'] ?? '' );
		$all_providers   = array(
			'beplus_free' => new \BeplusAiImageAltTextGenerator\Providers\BeplusFreeProvider( $fresh_settings ),
			'gemini'      => new \BeplusAiImageAltTextGenerator\Providers\GeminiProvider( $fresh_settings ),
			'openai'      => new \BeplusAiImageAltTextGenerator\Providers\OpenAIProvider( $fresh_settings ),
			'anthropic'   => new \BeplusAiImageAltTextGenerator\Providers\AnthropicProvider( $fresh_settings ),
			'commandcode' => new \BeplusAiImageAltTextGenerator\Providers\CommandCodeProvider( $fresh_settings ),
			'deepseek'    => new \BeplusAiImageAltTextGenerator\Providers\DeepSeekProvider( $fresh_settings ),
			'grok'        => new \BeplusAiImageAltTextGenerator\Providers\GrokProvider( $fresh_settings ),
			'openrouter'  => new \BeplusAiImageAltTextGenerator\Providers\OpenRouterProvider( $fresh_settings ),
			'custom'      => new \BeplusAiImageAltTextGenerator\Providers\CustomProvider( $fresh_settings ),
		);
		$active_provider = $all_providers[ $active_id ] ?? null;

		return rest_ensure_response(
			array(
				'success'    => true,
				'changed'    => $changed,
				'provider'   => array(
					'id'         => $active_id,
					'name'       => $active_provider ? $active_provider->get_name() : $active_id,
					'configured' => $active_provider ? (bool) $active_provider->is_configured() : false,
					'settingsUrl' => admin_url( 'admin.php?page=beplus-ai-image-alt-text-generator-settings&tab=providers' ),
				),
			)
		);
	}

	/**
	 * Permissions check.
	 *
	 * @return bool
	 */
	public function permissions_check(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Analyse the site and return the profile with the prompt it produces.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function analyze( \WP_REST_Request $request ): \WP_REST_Response {
		$refresh = rest_sanitize_boolean( $request->get_param( 'refresh' ) );
		$profile = SiteProfile::analyze( $refresh );

		$system      = SiteProfile::to_system_prompt( $profile );
		$instruction = SiteProfile::to_instruction( $profile );

		return rest_ensure_response(
			array(
				'success'     => true,
				'profile'     => $profile,
				'system'      => $system,
				'instruction' => $instruction,
				'prohibited'  => Presets::prohibited_for( Presets::SITE_BRAND, $profile ),
				'summary'     => $this->summary( $profile ),
			)
		);
	}

	/**
	 * Store the analysed profile and its prompt in the option.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function apply( \WP_REST_Request $request ): \WP_REST_Response {
		$refresh = rest_sanitize_boolean( $request->get_param( 'refresh' ) );
		$profile = SiteProfile::analyze( $refresh );

		$stored                       = get_option( SettingsRegistry::OPTION_KEY, array() );
		$stored                       = is_array( $stored ) ? $stored : array();
		$stored['site_profile']       = $profile;
		$stored['site_system_prompt'] = SiteProfile::to_system_prompt( $profile );
		$stored['site_instruction']   = SiteProfile::to_instruction( $profile );
		$stored['prompt_preset']      = Presets::SITE_BRAND;

		update_option( SettingsRegistry::OPTION_KEY, $stored );
		beplus_ai_image_alt_text_generator_reset_settings_cache();

		return rest_ensure_response(
			array(
				'success'     => true,
				'profile'     => $profile,
				'system'      => $stored['site_system_prompt'],
				'instruction' => $stored['site_instruction'],
				'prohibited'  => Presets::prohibited_for( Presets::SITE_BRAND, $profile ),
				'summary'     => $this->summary( $profile ),
			)
		);
	}

	/**
	 * One-line description of what was found, for the UI.
	 *
	 * @param array<string, mixed> $profile Analysed profile.
	 * @return string
	 */
	private function summary( array $profile ): string {
		$type = (string) ( $profile['type'] ?? 'site' );

		// Labels carry their own article so the sentence reads "looks like an online
		// store", not "looks like a online store".
		$type_labels = array(
			'shop'     => __( 'an online store', 'beplus-ai-image-alt-text-generator' ),
			'blog'     => __( 'a blog', 'beplus-ai-image-alt-text-generator' ),
			'brochure' => __( 'a business site', 'beplus-ai-image-alt-text-generator' ),
			'site'     => __( 'a website', 'beplus-ai-image-alt-text-generator' ),
		);

		$parts = array(
			sprintf(
				/* translators: 1: site name, 2: site type */
				__( '%1$s looks like %2$s.', 'beplus-ai-image-alt-text-generator' ),
				(string) ( $profile['name'] ?? '' ),
				$type_labels[ $type ] ?? $type_labels['site']
			),
		);

		$categories = (array) ( $profile['categories'] ?? array() );
		if ( ! empty( $categories ) ) {
			$parts[] = sprintf(
				/* translators: %s: comma-separated category names */
				__( 'Subject areas: %s.', 'beplus-ai-image-alt-text-generator' ),
				implode( ', ', array_slice( $categories, 0, 6 ) )
			);
		}

		$counts  = (array) ( $profile['counts'] ?? array() );
		$parts[] = sprintf(
			/* translators: 1: product count, 2: post count, 3: page count */
			__( '%1$d products, %2$d posts, %3$d pages.', 'beplus-ai-image-alt-text-generator' ),
			(int) ( $counts['products'] ?? 0 ),
			(int) ( $counts['posts'] ?? 0 ),
			(int) ( $counts['pages'] ?? 0 )
		);

		return implode( ' ', $parts );
	}
}
