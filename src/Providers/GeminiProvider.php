<?php
/**
 * GeminiProvider — Google Gemini Vision AI provider.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

use BeplusAiImageAltTextGenerator\Engine\ImageEncoder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GeminiProvider extends AbstractProvider {

	public const ID = 'gemini';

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
		return __( 'Google Gemini Vision', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_models(): array {
		return array(
			'gemini-flash-latest'      => 'Gemini Flash Latest (Recommended)',
			'gemini-3.8-flash'         => 'Gemini 3.8 Flash',
			'gemini-3.7-flash'         => 'Gemini 3.7 Flash',
			'gemini-3.6-flash'         => 'Gemini 3.6 Flash',
			'gemini-3.5-flash'         => 'Gemini 3.5 Flash',
			'gemini-3.5-flash-lite'    => 'Gemini 3.5 Flash Lite',
			'gemini-2.5-flash'         => 'Gemini 2.5 Flash',
			'gemini-2.5-flash-lite'    => 'Gemini 2.5 Flash Lite',
			'gemini-3.8-pro'           => 'Gemini 3.8 Pro (Highest Accuracy)',
			'gemini-pro-latest'        => 'Gemini Pro Latest',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_model(): string {
		return 'gemini-flash-latest';
	}

	/**
	 * {@inheritDoc}
	 */
	public function test_connection(): array {
		if ( ! $this->is_configured() ) {
			return array(
				'success' => false,
				'message' => __( 'Gemini API Key is missing. Please enter a valid API key in settings.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$model       = $this->get_model();
		$clean_model = preg_replace( '#^models/#', '', trim( $model ) );
		$key         = $this->get_api_key();
		$url         = sprintf(
			'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
			rawurlencode( $clean_model ),
			rawurlencode( $key )
		);

		$body = array(
			'contents' => array(
				array(
					'parts' => array(
						array( 'text' => 'Ping. Return only the word "OK".' ),
					),
				),
			),
		);

		$response = $this->post_json( $url, array(), $body, 15 );

		// Fallback to v1 endpoint if v1beta returns 404.
		if ( ! $response['success'] && 404 === $response['status'] ) {
			$url_v1   = sprintf(
				'https://generativelanguage.googleapis.com/v1/models/%s:generateContent?key=%s',
				rawurlencode( $clean_model ),
				rawurlencode( $key )
			);
			$response = $this->post_json( $url_v1, array(), $body, 15 );
		}

		if ( ! $response['success'] ) {
			return array(
				'success' => false,
				/* translators: %s: error message returned by the Gemini API. */
				'message' => sprintf( __( 'Gemini connection failed: %s', 'beplus-ai-image-alt-text-generator' ), $response['error'] ),
			);
		}

		return array(
			'success' => true,
			/* translators: %s: Gemini model identifier that answered the test request. */
			'message' => sprintf( __( 'Gemini connected successfully with model %s!', 'beplus-ai-image-alt-text-generator' ), $clean_model ),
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
				'error'    => __( 'Gemini API key is not configured.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$model       = $options['model'] ?? $this->get_model();
		$clean_model = preg_replace( '#^models/#', '', trim( $model ) );
		$prompt      = $options['prompt'] ?? '';
		$sys_prompt  = trim( (string) ( $options['system_prompt'] ?? '' ) );
		$key         = $this->get_api_key();

		$url = sprintf(
			'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
			rawurlencode( $clean_model ),
			rawurlencode( $key )
		);

		// Resolve image bytes as Base64 for Gemini.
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
				'error'    => __( 'Unable to retrieve or encode image bytes for Gemini Vision.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$parts = array(
			array(
				'inlineData' => array(
					'mimeType' => $mime_type,
					'data'     => $base64_data,
				),
			),
			array(
				'text' => $prompt,
			),
		);

		$body = array(
			'contents' => array(
				array( 'parts' => $parts ),
			),
			'generationConfig' => array(
				'temperature'     => 0.2,
				'maxOutputTokens' => 100,
			),
		);

		// Gemini requires system instructions in a dedicated field, not in contents.
		if ( '' !== $sys_prompt ) {
			$body['systemInstruction'] = array(
				'parts' => array(
					array( 'text' => $sys_prompt ),
				),
			);
		}

		$response = $this->post_json( $url, array(), $body, 40 );

		// Fallback to v1 endpoint if v1beta returns 404.
		if ( ! $response['success'] && 404 === $response['status'] ) {
			$url_v1   = sprintf(
				'https://generativelanguage.googleapis.com/v1/models/%s:generateContent?key=%s',
				rawurlencode( $clean_model ),
				rawurlencode( $key )
			);
			$response = $this->post_json( $url_v1, array(), $body, 40 );
		}

		if ( ! $response['success'] ) {
			return array(
				'success'     => false,
				'alt_text'    => '',
				'error'       => $response['error'],
				'status'      => (int) $response['status'],
				'retry_after' => (int) $response['retry_after'],
			);
		}

		$raw_text = $response['data']['candidates'][0]['content']['parts'][0]['text'] ?? '';
		$cleaned  = $this->clean_alt_text( $raw_text );

		if ( empty( $cleaned ) ) {
			return array(
				'success'  => false,
				'alt_text' => '',
				'error'    => __( 'Gemini returned an empty response.', 'beplus-ai-image-alt-text-generator' ),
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
