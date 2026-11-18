<?php
/**
 * CustomProvider — User-defined OpenAI-compatible provider.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CustomProvider extends OpenAICompatibleProvider {

	public const ID = 'custom';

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
		$label = (string) ( $this->settings['custom_name'] ?? '' );

		return '' !== $label
			? $label
			: __( 'Custom Provider (OpenAI-compatible)', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_default_base_url(): string {
		return '';
	}
}
