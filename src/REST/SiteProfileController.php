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
