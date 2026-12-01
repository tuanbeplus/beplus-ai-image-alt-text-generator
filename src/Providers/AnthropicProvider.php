<?php
/**
 * AnthropicProvider — Anthropic Claude Vision.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

use BeplusAiImageAltTextGenerator\Engine\ImageEncoder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AnthropicProvider extends AbstractProvider {

	public const ID = 'anthropic';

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
		return __( 'Anthropic Claude', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_models(): array {
		return array(
			'claude-3-5-sonnet-20241022' => 'Claude 3.5 Sonnet (High Accuracy Vision)',
			'claude-3-haiku-20240307'    => 'Claude 3 Haiku (Fast & Cost Efficient)',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_model(): string {
		return 'claude-3-5-sonnet-20241022';
	}

	/**
	 * {@inheritDoc}
	 */
	public function test_connection(): array {
		if ( ! $this->is_configured() ) {
			return array(
				'success' => false,
				'message' => __( 'Anthropic API Key is missing. Please enter a valid API key in settings.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$key  = $this->get_api_key();
		$url  = 'https://api.anthropic.com/v1/messages'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
		$body = array(
			'model'      => 'claude-3-haiku-20240307',
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => 'Ping. Return only the word "OK".',
				),
			),
			'max_tokens' => 5,
		);

		$headers = array(
			'x-api-key'         => $key,
			'anthropic-version' => '2023-06-01',
		);

		$response = $this->post_json( $url, $headers, $body, 15 );

		if ( ! $response['success'] ) {
			return array(
				'success' => false,
				/* translators: %s: error message returned by the Anthropic API. */
				'message' => sprintf( __( 'Anthropic connection failed: %s', 'beplus-ai-image-alt-text-generator' ), $response['error'] ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'Anthropic connected successfully!', 'beplus-ai-image-alt-text-generator' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate_alt_text( array $image_data, array $context, array $options = array() ): array {
		if ( ! $this->is_configured() ) {
			return array(
				'success'  => false,
				'alt_text' => '',
				'error'    => __( 'Anthropic API key is not configured.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$model         = $options['model'] ?? $this->get_model();
		$prompt        = $options['prompt'] ?? '';
		$system_prompt = $options['system_prompt'] ?? '';
		$key           = $this->get_api_key();

		// Claude expects base64 image data.
		$base64_data = $image_data['base64_clean'] ?? '';
		$mime_type   = $image_data['mime_type'] ?? 'image/jpeg';

		if ( empty( $base64_data ) && ! empty( $image_data['attachment_id'] ) ) {
			$encoded = ImageEncoder::encode_attachment( (int) $image_data['attachment_id'] );
			if ( $encoded['success'] ) {
				$base64_data = $encoded['base64_clean'];
				$mime_type   = $encoded['mime_type'];
			}
		}

		if ( empty( $base64_data ) ) {
			return array(
				'success'  => false,
				'alt_text' => '',
				'error'    => __( 'Unable to retrieve or encode image bytes for Anthropic Vision.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$content = array(
			array(
				'type'   => 'image',
				'source' => array(
					'type'       => 'base64',
					'media_type' => $mime_type,
					'data'       => $base64_data,
				),
			),
			array(
				'type' => 'text',
				'text' => $prompt,
			),
		);

		$body = array(
			'model'      => $model,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => $content,
				),
			),
			'max_tokens' => $this->max_output_tokens(),
		);

		if ( ! empty( $system_prompt ) ) {
			$body['system'] = $system_prompt;
		}

		$headers = array(
			'x-api-key'         => $key,
			'anthropic-version' => '2023-06-01',
		);

		$response = $this->post_json( 'https://api.anthropic.com/v1/messages', $headers, $body, 40 ); // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.

		if ( ! $response['success'] ) {
			return array(
				'success'     => false,
				'alt_text'    => '',
				'error'       => $response['error'],
				'status'      => (int) $response['status'],
				'retry_after' => (int) $response['retry_after'],
			);
		}

		$raw_text = $response['data']['content'][0]['text'] ?? '';
		$cleaned  = $this->clean_alt_text( $raw_text );

		if ( empty( $cleaned ) ) {
			return array(
				'success'  => false,
				'alt_text' => '',
				'error'    => __( 'Anthropic returned an empty response.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		return array(
			'success'      => true,
			'alt_text'     => $cleaned,
			'error'        => null,
			'raw_response' => $response['data'],
		);
	}
}
