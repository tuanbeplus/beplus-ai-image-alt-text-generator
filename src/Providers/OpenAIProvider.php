<?php
/**
 * OpenAIProvider — OpenAI Vision (GPT-4o / GPT-4o-mini).
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

use BeplusAiImageAltTextGenerator\Engine\ImageEncoder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenAIProvider extends AbstractProvider {

	public const ID = 'openai';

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
		return __( 'OpenAI', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_models(): array {
		return array(
			'gpt-4o-mini' => 'GPT-4o Mini (Fast & Cost Efficient)',
			'gpt-4o'      => 'GPT-4o (Flagship High Accuracy)',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_model(): string {
		return 'gpt-4o-mini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function test_connection(): array {
		if ( ! $this->is_configured() ) {
			return array(
				'success' => false,
				'message' => __( 'OpenAI API Key is missing. Please enter a valid API key in settings.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$key  = $this->get_api_key();
		$url  = 'https://api.openai.com/v1/chat/completions'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
		$body = array(
			'model'       => 'gpt-4o-mini',
			'messages'    => array(
				array(
					'role'    => 'user',
					'content' => 'Ping. Return only the word "OK".',
				),
			),
			'max_tokens'  => 5,
			'temperature' => 0.1,
		);

		$headers  = array( 'Authorization' => 'Bearer ' . $key );
		$response = $this->post_json( $url, $headers, $body, 15 );

		if ( ! $response['success'] ) {
			return array(
				'success' => false,
				/* translators: %s: error message returned by the OpenAI API. */
				'message' => sprintf( __( 'OpenAI connection failed: %s', 'beplus-ai-image-alt-text-generator' ), $response['error'] ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'OpenAI connected successfully!', 'beplus-ai-image-alt-text-generator' ),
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
				'error'    => __( 'OpenAI API key is not configured.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$model         = $options['model'] ?? $this->get_model();
		$prompt        = $options['prompt'] ?? '';
		$system_prompt = $options['system_prompt'] ?? '';
		$key           = $this->get_api_key();

		// Determine image URL or data URI.
		$image_source = $image_data['url'] ?? '';
		$use_base64   = ! empty( $this->settings['send_as_base64'] );

		if ( $use_base64 || empty( $image_source ) || ! filter_var( $image_source, FILTER_VALIDATE_URL ) || strpos( $image_source, 'localhost' ) !== false || strpos( $image_source, '.local' ) !== false ) {
			if ( ! empty( $image_data['data_uri'] ) ) {
				$image_source = $image_data['data_uri'];
			} elseif ( ! empty( $image_data['attachment_id'] ) ) {
				$encoded = ImageEncoder::encode_attachment( (int) $image_data['attachment_id'] );
				if ( $encoded['success'] ) {
					$image_source = $encoded['data_uri'];
				}
			}
		}

		if ( empty( $image_source ) ) {
			return array(
				'success'  => false,
				'alt_text' => '',
				'error'    => __( 'Unable to prepare image URL or Base64 payload for OpenAI.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$messages = array();
		if ( ! empty( $system_prompt ) ) {
			$messages[] = array(
				'role'    => 'system',
				'content' => $system_prompt,
			);
		}

		$messages[] = array(
			'role'    => 'user',
			'content' => array(
				array(
					'type' => 'text',
					'text' => $prompt,
				),
				array(
					'type'      => 'image_url',
					'image_url' => array(
						'url'    => $image_source,
						'detail' => 'auto',
					),
				),
			),
		);

		$body = array(
			'model'       => $model,
			'messages'    => $messages,
			'max_tokens'  => $this->max_output_tokens(),
			'temperature' => 0.2,
		);

		$headers  = array( 'Authorization' => 'Bearer ' . $key );
		$response = $this->post_json( 'https://api.openai.com/v1/chat/completions', $headers, $body, 40 ); // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.

		if ( ! $response['success'] ) {
			return array(
				'success'     => false,
				'alt_text'    => '',
				'error'       => $response['error'],
				'status'      => (int) $response['status'],
				'retry_after' => (int) $response['retry_after'],
			);
		}

		$raw_text = $response['data']['choices'][0]['message']['content'] ?? '';
		$cleaned  = $this->clean_alt_text( $raw_text );

		if ( empty( $cleaned ) ) {
			return array(
				'success'  => false,
				'alt_text' => '',
				'error'    => __( 'OpenAI returned an empty response.', 'beplus-ai-image-alt-text-generator' ),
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
