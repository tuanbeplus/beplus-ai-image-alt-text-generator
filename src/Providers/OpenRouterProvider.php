<?php
/**
 * OpenRouterProvider — OpenRouter gateway (OpenAI-compatible).
 *
 * Sends the attribution headers OpenRouter asks for. Default model is a
 * vision-capable Gemini Flash route; the catalogue is discovered from `/models`.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenRouterProvider extends OpenAICompatibleProvider {

	public const ID = 'openrouter';

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return __( 'OpenRouter', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_default_base_url(): string {
		return 'https://openrouter.ai/api/v1'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_model(): string {
		return 'google/gemini-2.5-flash';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return parent::is_configured() && '' !== $this->get_api_key();
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_request_headers(): array {
		$headers                 = parent::get_request_headers();
		$headers['HTTP-Referer'] = home_url( '/' );
		$headers['X-Title']      = 'Beplus AI Image Alt Text Generator';

		return $headers;
	}
}
