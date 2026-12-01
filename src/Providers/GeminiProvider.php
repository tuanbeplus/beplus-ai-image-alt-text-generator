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
	 * Endpoint root for `generateContent`.
	 *
	 * Kept in one place so a subclass can reuse the transport without repeating the
	 * host. The key travels in a header (see `auth_headers()`), never in the URL, so
	 * it cannot leak into an access log.
	 *
	 * @return string
	 */
	protected function api_root(): string {
		return 'https://generativelanguage.googleapis.com/v1beta'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
	}

	/**
	 * Request headers carrying the credential.
	 *
	 * Google accepts `x-goog-api-key` for every `generateContent` call, which keeps
	 * the secret out of the query string.
	 *
	 * @return array<string, string>
	 */
	protected function auth_headers(): array {
		return array( 'x-goog-api-key' => $this->get_api_key() );
	}

	/**
	 * Build the `generateContent` URL for a model.
	 *
	 * @param string $clean_model Model id without the `models/` prefix.
	 * @param string $version     API version segment (`v1beta` or `v1`).
	 * @return string
	 */
	protected function generate_url( string $clean_model, string $version = 'v1beta' ): string {
		return sprintf(
			'https://generativelanguage.googleapis.com/%s/models/%s:generateContent', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
			$version,
			rawurlencode( $clean_model )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return __( 'Google Gemini', 'beplus-ai-image-alt-text-generator' );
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
		$url         = $this->generate_url( $clean_model );

		$body = array(
			'contents' => array(
				array(
					'parts' => array(
						array( 'text' => 'Ping. Return only the word "OK".' ),
					),
				),
			),
		);

		$response = $this->post_json( $url, $this->auth_headers(), $body, 15 );

		// Fallback to v1 endpoint if v1beta returns 404.
		if ( ! $response['success'] && 404 === $response['status'] ) {
			$response = $this->post_json( $this->generate_url( $clean_model, 'v1' ), $this->auth_headers(), $body, 15 );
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
	 * Output budget for one generation request.
	 *
	 * A Gemini reply needs about 60 tokens. The cap is 2000 rather than the generic
	 * 4000 because a Gemini model past that point spends the budget on reasoning
	 * that never reaches the answer, so a larger ceiling only costs money.
	 *
	 * @return int
	 */
	protected function max_output_tokens(): int {
		return min( 2000, parent::max_output_tokens() );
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

		$url = $this->generate_url( $clean_model );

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
				'maxOutputTokens' => $this->max_output_tokens(),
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

		$response = $this->post_json( $url, $this->auth_headers(), $body, 40 );

		// Fallback to v1 endpoint if v1beta returns 404.
		if ( ! $response['success'] && 404 === $response['status'] ) {
			$response = $this->post_json( $this->generate_url( $clean_model, 'v1' ), $this->auth_headers(), $body, 40 );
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
