<?php
/**
 * DeepSeekProvider — DeepSeek API (OpenAI-compatible chat completions).
 *
 * Vision requests use `deepseek-flash`. The host is `api.deepseek.com`
 * (no `/v1` prefix).
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DeepSeekProvider extends OpenAICompatibleProvider {

	public const ID = 'deepseek';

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
		return __( 'DeepSeek', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_default_base_url(): string {
		return 'https://api.deepseek.com'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_model(): string {
		return 'deepseek-flash';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return parent::is_configured() && '' !== $this->get_api_key();
	}
}
