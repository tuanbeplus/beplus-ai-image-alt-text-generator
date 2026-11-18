<?php
/**
 * TestConnectionController — REST endpoint to test AI Vision provider API connectivity.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage REST
 */

namespace BeplusAiImageAltTextGenerator\REST;

use BeplusAiImageAltTextGenerator\Providers\GeminiProvider;
use BeplusAiImageAltTextGenerator\Providers\OpenAIProvider;
use BeplusAiImageAltTextGenerator\Providers\AnthropicProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TestConnectionController extends \WP_REST_Controller {

	protected $namespace = 'beplus-ai-image-alt-text-generator/v1';
	protected $rest_base = 'test-connection';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'test_connection' ),
					'permission_callback' => array( $this, 'permissions_check' ),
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
	 * Test provider connection.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function test_connection( \WP_REST_Request $request ): \WP_REST_Response {
		$provider_id = sanitize_key( $request->get_param( 'provider' ) );
		$api_key     = sanitize_text_field( $request->get_param( 'api_key' ) ?: '' );
		$model       = sanitize_text_field( $request->get_param( 'model' ) ?: '' );
		$base_url    = esc_url_raw( trim( (string) ( $request->get_param( 'base_url' ) ?: '' ) ) );

		$settings = beplus_ai_image_alt_text_generator_get_settings();
		if ( ! empty( $api_key ) ) {
			$settings[ $provider_id . '_api_key' ] = $api_key;
		}
		if ( ! empty( $model ) ) {
			$settings[ $provider_id . '_model' ] = $model;
		}
		if ( ! empty( $base_url ) ) {
			$settings[ $provider_id . '_base_url' ] = $base_url;
		}

		$provider = null;
		if ( 'gemini' === $provider_id ) {
			$provider = new GeminiProvider( $settings );
		} elseif ( 'openai' === $provider_id ) {
			$provider = new OpenAIProvider( $settings );
		} elseif ( 'anthropic' === $provider_id ) {
			$provider = new AnthropicProvider( $settings );
		} elseif ( 'commandcode' === $provider_id ) {
			$provider = new \BeplusAiImageAltTextGenerator\Providers\CommandCodeProvider( $settings );
		} elseif ( 'deepseek' === $provider_id ) {
			$provider = new \BeplusAiImageAltTextGenerator\Providers\DeepSeekProvider( $settings );
		} elseif ( 'grok' === $provider_id ) {
			$provider = new \BeplusAiImageAltTextGenerator\Providers\GrokProvider( $settings );
		} elseif ( 'openrouter' === $provider_id ) {
			$provider = new \BeplusAiImageAltTextGenerator\Providers\OpenRouterProvider( $settings );
		} elseif ( 'custom' === $provider_id ) {
			$provider = new \BeplusAiImageAltTextGenerator\Providers\CustomProvider( $settings );
		}

		if ( ! $provider ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => 'Unknown provider ID: ' . $provider_id,
				)
			);
		}

		$result = $provider->test_connection();
		return rest_ensure_response( $result );
	}
}
