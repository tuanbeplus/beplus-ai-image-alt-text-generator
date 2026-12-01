<?php
/**
 * CommandCodeProvider — Command Code (commandcode.ai) Provider API.
 *
 * OpenAI-compatible `/chat/completions` at `/provider/v1`.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CommandCodeProvider extends OpenAICompatibleProvider {

	public const ID = 'commandcode';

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
		return __( 'Command Code (commandcode.ai)', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_default_base_url(): string {
		return 'https://api.commandcode.ai/provider/v1'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_model(): string {
		return 'deepseek/deepseek-v4-flash';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return parent::is_configured() && '' !== $this->get_api_key();
	}
}
