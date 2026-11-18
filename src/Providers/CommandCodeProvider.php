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
		return 'https://api.commandcode.ai/provider/v1';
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
