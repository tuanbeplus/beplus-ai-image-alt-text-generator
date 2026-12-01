<?php
/**
 * GrokProvider — xAI Grok API (OpenAI-compatible chat completions).
 *
 * `grok-4.7` accepts image input. Base URL is `https://api.x.ai/v1`.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GrokProvider extends OpenAICompatibleProvider {

	public const ID = 'grok';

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
		return __( 'Grok (xAI)', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_default_base_url(): string {
		return 'https://api.x.ai/v1'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_model(): string {
		return 'grok-4.7';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return parent::is_configured() && '' !== $this->get_api_key();
	}
}
