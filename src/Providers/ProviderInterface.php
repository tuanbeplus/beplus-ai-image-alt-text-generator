<?php
/**
 * ProviderInterface — Contract for all AI Vision providers.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface ProviderInterface {

	/**
	 * Unique provider ID (e.g. 'gemini', 'openai', 'anthropic').
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human-readable provider label.
	 *
	 * @return string
	 */
	public function get_name(): string;

	/**
	 * Available models for this provider.
	 *
	 * @return array<string, string> Key => Label map.
	 */
	public function get_models(): array;

	/**
	 * Default model for this provider.
	 *
	 * @return string
	 */
	public function get_default_model(): string;

	/**
	 * Whether the provider has a valid API key configured.
	 *
	 * @return bool
	 */
	public function is_configured(): bool;

	/**
	 * Test the API connection.
	 *
	 * @return array{success: bool, message: string}
	 */
	public function test_connection(): array;

	/**
	 * Generate alt text from image and context.
	 *
	 * @param array<string, mixed> $image_data  Image payload (url, base64, mime_type, filename).
	 * @param array<string, mixed> $context     Context data (product title, categories, role, etc.).
	 * @param array<string, mixed> $options     Runtime options (model, prompt, temperature, etc.).
	 * @return array{success: bool, alt_text: string, error: ?string, status?: int, retry_after?: int, raw_response?: mixed}
	 */
	public function generate_alt_text( array $image_data, array $context, array $options = array() ): array;
}
