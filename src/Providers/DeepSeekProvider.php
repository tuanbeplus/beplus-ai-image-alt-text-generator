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
		return 'https://api.deepseek.com';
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
