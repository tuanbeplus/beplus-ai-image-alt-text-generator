<?php
/**
 * OpenAICompatibleProvider — Base class for OpenAI chat-completions compatible gateways.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

use BeplusAiImageAltTextGenerator\Engine\ImageEncoder;
use BeplusAiImageAltTextGenerator\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base class for every provider that speaks the OpenAI Chat Completions schema.
 *
 * Guards every image request: a model the gateway marks text-only, and a model that
 * answers with a refusal instead of a description, are both rejected rather than
 * stored as alt text (D-041).
 */
abstract class OpenAICompatibleProvider extends AbstractProvider {

	/**
	 * Provider label.
	 *
	 * @return string
	 */
	abstract public function get_name(): string;

	/**
	 * Default base URL (without trailing slash).
	 *
	 * @return string
	 */
	abstract protected function get_default_base_url(): string;

	/**
	 * Get the configured base URL.
	 *
	 * @return string
	 */
	protected function get_base_url(): string {
		$base = (string) ( $this->settings[ $this->get_id() . '_base_url' ] ?? '' );
		$base = trim( $base );

		if ( '' === $base ) {
			$base = $this->get_default_base_url();
		}

		return untrailingslashit( $base );
	}

	/**
	 * Available models. Gateways are discovered dynamically, so this is only a hint.
	 *
	 * @return array<string, string>
	 */
	public function get_models(): array {
		$model = (string) ( $this->settings[ $this->get_id() . '_model' ] ?? '' );

		return '' !== $model ? array( $model => $model ) : array();
	}

	/**
	 * Default model.
	 *
	 * @return string
	 */
	public function get_default_model(): string {
		return '';
	}

	/**
	 * Headers sent with every request. Subclasses may add attribution headers.
	 *
	 * @return array<string, string>
	 */
	protected function get_request_headers(): array {
		$headers = array();
		$key     = $this->get_api_key();

		if ( '' !== $key ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		}

		return $headers;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return '' !== $this->get_base_url();
	}

	/**
	 * {@inheritDoc}
	 */
	public function test_connection(): array {
		if ( ! $this->is_configured() ) {
			return array(
				'success' => false,
				'message' => __( 'API key or base URL is missing for this provider.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$response = wp_remote_get(
			$this->get_base_url() . '/models',
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $this->get_api_key() ),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: error message */
					__( 'Connection failed: %s', 'beplus-ai-image-alt-text-generator' ),
					$response->get_error_message()
				),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( $status >= 200 && $status < 300 ) {
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %s: base URL */
					__( 'Connected successfully to %s', 'beplus-ai-image-alt-text-generator' ),
					$this->get_base_url()
				),
			);
		}

		// Some gateways do not expose /models; fall back to a tiny chat request.
		$ping = $this->post_json(
			$this->get_base_url() . '/chat/completions',
			$this->get_request_headers(),
			array(
				'model'      => $this->get_model(),
				'messages'   => array(
					array(
						'role'    => 'user',
						'content' => 'Ping. Return only the word "OK".',
					),
				),
				'max_tokens' => 5,
			),
			15
		);

		if ( $ping['success'] ) {
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %s: base URL */
					__( 'Connected successfully to %s', 'beplus-ai-image-alt-text-generator' ),
					$this->get_base_url()
				),
			);
		}

		return array(
			'success' => false,
			'message' => sprintf(
				/* translators: %s: error message */
				__( 'Connection failed: %s', 'beplus-ai-image-alt-text-generator' ),
				(string) $ping['error']
			),
		);
	}

	/**
	 * Output budget for one request.
	 *
	 * A subclass may pin this so a bundled credential cannot be spent on a long
	 * completion. The default keeps the historical `max_output_tokens` setting.
	 *
	 * @return int
	 */
	protected function max_output_tokens(): int {
		return parent::max_output_tokens();
	}

	/**
	 * Whether a truncated reply may be retried with a larger budget.
	 *
	 * Reasoning models need it. A provider with a pinned budget does not, and must
	 * not grow past its ceiling, otherwise the pin means nothing.
	 *
	 * @return bool
	 */
	protected function allows_budget_growth(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $image_data Image payload.
	 * @param array<string, mixed> $context    Context data.
	 * @param array<string, mixed> $options    Runtime options.
	 */
	public function generate_alt_text( array $image_data, array $context, array $options = array() ): array {
		if ( ! $this->is_configured() ) {
			return array(
				'success'  => false,
				'alt_text' => '',
				'error'    => __( 'Provider API key or base URL is not configured.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$model  = $options['model'] ?? $this->get_model();
		$prompt = (string) ( $options['prompt'] ?? '' );
		$system = trim( (string) ( $options['system_prompt'] ?? '' ) );

		// Resolve image payload (public URL or Base64 data URI).
		$image_source = (string) ( $image_data['url'] ?? '' );
		$use_base64   = ! empty( $this->settings['send_as_base64'] );
		$is_local     = ( '' === $image_source )
			|| ! filter_var( $image_source, FILTER_VALIDATE_URL )
			|| false !== strpos( $image_source, 'localhost' )
			|| false !== strpos( $image_source, '.local' );

		if ( $use_base64 || $is_local ) {
			if ( ! empty( $image_data['data_uri'] ) ) {
				$image_source = $image_data['data_uri'];
			} elseif ( ! empty( $image_data['attachment_id'] ) ) {
				$encoded = ImageEncoder::encode_attachment( (int) $image_data['attachment_id'] );
				if ( $encoded['success'] ) {
					$image_source = $encoded['data_uri'];
				}
			}
		}

		if ( '' === $image_source ) {
			return array(
				'success'  => false,
				'alt_text' => '',
				'error'    => __( 'Unable to prepare an image URL or Base64 payload.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		// Refuse before spending a request when the gateway states the model cannot
		// read images. A model that cannot see the picture still answers, so the
		// alternative is storing a confident guess as alt text (D-041).
		$vision = ProviderCapabilities::supports_vision( $this->get_base_url(), $this->get_api_key(), (string) $model );

		if ( false === $vision ) {
			Logger::log(
				'provider',
				'Model cannot read images.',
				array(
					'provider' => $this->get_id(),
					'model'    => $model,
				)
			);

			return array(
				'success'    => false,
				'alt_text'   => '',
				/* translators: %s: model identifier */
				'error'      => sprintf( __( 'The selected model (%s) cannot read images. Choose a vision model in Settings → API Providers.', 'beplus-ai-image-alt-text-generator' ), (string) $model ),
				'error_kind' => 'no_vision',
			);
		}

		$messages = array();
		if ( '' !== $system ) {
			$messages[] = array(
				'role'    => 'system',
				'content' => $system,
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
			'max_tokens'  => 100,
			'temperature' => 0.2,
			// Some gateways stream by default even when `stream` is absent, which
			// turns the reply into SSE and breaks JSON decoding. Ask explicitly.
			'stream'      => false,
		);

		// Reasoning models (DeepSeek-R1 style, many gateway models) spend part of
		// the budget on `reasoning_content`. Start at the configured budget and
		// retry with a larger one when the response was truncated before content.
		$max_tokens = max( 100, $this->max_output_tokens() );
		$ceiling    = $this->allows_budget_growth() ? max( $max_tokens, 16384 ) : $max_tokens;
		$response   = null;
		$raw        = '';

		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$body['max_tokens'] = min( $max_tokens, $ceiling );

			$response = $this->post_json(
				$this->get_base_url() . '/chat/completions',
				$this->get_request_headers(),
				$body,
				60
			);

			if ( ! $response['success'] ) {
				break;
			}

			$raw    = $response['data']['choices'][0]['message']['content'] ?? '';
			$reason = (string) ( $response['data']['choices'][0]['finish_reason'] ?? '' );

			if ( is_string( $raw ) && '' !== trim( $raw ) ) {
				break;
			}

			// Truncated while still reasoning: give the model more room.
			if ( 'length' === $reason && $body['max_tokens'] < $ceiling ) {
				$max_tokens *= 4;
				continue;
			}

			break;
		}

		if ( null === $response || ! $response['success'] ) {
			Logger::log(
				'provider',
				'HTTP request failed.',
				array(
					'provider' => $this->get_id(),
					'model'    => $model,
					'status'   => $response['status'] ?? 0,
					'error'    => $response['error'] ?? 'No response.',
					'body'     => is_string( wp_json_encode( $response['data'] ?? null ) ) ? substr( (string) wp_json_encode( $response['data'] ?? null ), 0, 1200 ) : '',
				)
			);

			return array(
				'success'     => false,
				'alt_text'    => '',
				'error'       => (string) ( $response['error'] ?? __( 'The provider did not return a response.', 'beplus-ai-image-alt-text-generator' ) ),
				'status'      => (int) ( $response['status'] ?? 0 ),
				'retry_after' => (int) ( $response['retry_after'] ?? 0 ),
			);
		}

		$raw     = $response['data']['choices'][0]['message']['content'] ?? '';
		$cleaned = $this->clean_alt_text( is_array( $raw ) ? '' : (string) $raw );

		if ( '' === $cleaned ) {
			Logger::log(
				'provider',
				'Empty response content.',
				array(
					'provider'      => $this->get_id(),
					'model'         => $model,
					'max_tokens'    => $max_tokens,
					'finish_reason' => (string) ( $response['data']['choices'][0]['finish_reason'] ?? '' ),
					'body'          => substr( (string) wp_json_encode( $response['data'] ), 0, 1200 ),
				)
			);

			return array(
				'success'  => false,
				'alt_text' => '',
				'error'    => __( 'The provider returned an empty response. The model may be using its whole token budget on reasoning — increase “Max Output Tokens” in Settings → General.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		// Second defence: the gateway may claim vision support and the model may still
		// answer that it cannot see the picture. That sentence is not a description,
		// so it must never be stored as alt text.
		if ( ProviderCapabilities::looks_like_refusal( $cleaned ) ) {
			Logger::log(
				'provider',
				'Model refused to look at the image.',
				array(
					'provider' => $this->get_id(),
					'model'    => $model,
					'reply'    => substr( $cleaned, 0, 300 ),
				)
			);

			return array(
				'success'    => false,
				'alt_text'   => '',
				/* translators: %s: model identifier */
				'error'      => sprintf( __( 'The selected model (%s) did not read the image, so no alt text was saved. Choose a vision model in Settings → API Providers.', 'beplus-ai-image-alt-text-generator' ), (string) $model ),
				'error_kind' => 'no_vision',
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
