<?php
/**
 * AbstractProvider — Base class for AI Vision providers.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class AbstractProvider implements ProviderInterface {

	/**
	 * Provider settings array.
	 *
	 * @var array<string, mixed>
	 */
	protected array $settings;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Get configured API key.
	 *
	 * @return string
	 */
	protected function get_api_key(): string {
		$key = $this->settings[ $this->get_id() . '_api_key' ] ?? '';
		return is_string( $key ) ? trim( $key ) : '';
	}

	/**
	 * Get configured model.
	 *
	 * @return string
	 */
	protected function get_model(): string {
		$model = $this->settings[ $this->get_id() . '_model' ] ?? '';
		if ( ! empty( $model ) && is_string( $model ) && '' !== trim( $model ) ) {
			return trim( $model );
		}
		return $this->get_default_model();
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return ! empty( $this->get_api_key() );
	}

	/**
	 * Helper to send HTTP requests via WordPress HTTP API.
	 *
	 * The returned array always carries the HTTP status and, for a 429, the
	 * `Retry-After` delay. Callers must keep `status` because the error message
	 * alone is not a reliable signal: every provider replaces it with the API's
	 * own wording ("quota exceeded", "rate limit reached"), which does not
	 * contain the status code.
	 *
	 * @param string               $url     Endpoint URL.
	 * @param array<string, mixed> $headers Request headers.
	 * @param array<string, mixed> $body    Request JSON body.
	 * @param int                  $timeout Timeout in seconds.
	 * @return array{success: bool, status: int, data: mixed, error: ?string, retry_after: int}
	 */
	protected function post_json( string $url, array $headers, array $body, int $timeout = 40 ): array {
		$response = wp_remote_post(
			$url,
			array(
				'headers' => array_merge(
					array( 'Content-Type' => 'application/json' ),
					$headers
				),
				'body'    => wp_json_encode( $body ),
				'timeout' => $timeout,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success'     => false,
				'status'      => 0,
				'data'        => null,
				'error'       => $response->get_error_message(),
				'retry_after' => 0,
			);
		}

		$status    = (int) wp_remote_retrieve_response_code( $response );
		$body_raw  = wp_remote_retrieve_body( $response );
		$data      = json_decode( $body_raw, true );
		$retry_raw = (string) wp_remote_retrieve_header( $response, 'retry-after' );

		if ( $status < 200 || $status >= 300 ) {
			$error_message = sprintf( 'API error (%d): %s', $status, $body_raw );
			if ( is_array( $data ) ) {
				if ( isset( $data['error']['message'] ) ) {
					$error_message = (string) $data['error']['message'];
				} elseif ( isset( $data['message'] ) ) {
					$error_message = (string) $data['message'];
				}
			}

			return array(
				'success'     => false,
				'status'      => $status,
				'data'        => $data,
				'error'       => $error_message,
				'retry_after' => self::parse_retry_after( $retry_raw, $status ),
			);
		}

		return array(
			'success'     => true,
			'status'      => $status,
			'data'        => $data,
			'error'       => null,
			'retry_after' => 0,
		);
	}

	/**
	 * Read the `Retry-After` header.
	 *
	 * The header is either a number of seconds or an HTTP date. Both are used in
	 * the wild (OpenAI sends seconds, some gateways send a date). A 429 without a
	 * usable header falls back to 5 s, which is long enough for the usual RPM
	 * window to refill without stalling a run for long.
	 *
	 * @param string $raw    Raw header value.
	 * @param int    $status HTTP status of the response.
	 * @return int Seconds to wait (0 when the response was not a rate limit).
	 */
	public static function parse_retry_after( string $raw, int $status ): int {
		$raw = trim( $raw );

		if ( '' !== $raw ) {
			if ( ctype_digit( $raw ) ) {
				return min( 120, max( 0, (int) $raw ) );
			}

			$timestamp = strtotime( $raw );
			if ( false !== $timestamp ) {
				return min( 120, max( 0, $timestamp - time() ) );
			}
		}

		// No header: only a 429 gets a default delay, so a plain 500 does not
		// look like a rate limit.
		return 429 === $status ? 5 : 0;
	}

	/**
	 * Whether a failed generation result was a rate limit.
	 *
	 * Prefers the HTTP status kept by `post_json()`. The message check is a
	 * fallback for providers that only surface a string, and matches the wording
	 * the three main APIs use for quota/rate errors.
	 *
	 * @param array<string, mixed> $result Provider result.
	 * @return bool
	 */
	public static function is_rate_limited( array $result ): bool {
		if ( isset( $result['status'] ) && 429 === (int) $result['status'] ) {
			return true;
		}

		$error = strtolower( (string) ( $result['error'] ?? '' ) );

		// Some gateway wraps the status into the message only.
		if ( false !== strpos( $error, '429' ) ) {
			return true;
		}

		foreach ( array( 'rate limit', 'rate_limit', 'quota', 'resource_exhausted', 'too many requests' ) as $needle ) {
			if ( false !== strpos( $error, $needle ) ) {
				return true;
			}
		}

		return false;
	}


	/**
	 * Output budget for one generation request.
	 *
	 * Reads the `max_output_tokens` setting. A description needs about 60 tokens;
	 * the extra room exists for models that reason before answering, which otherwise
	 * spend the whole budget on hidden tokens and return nothing. Subclasses that
	 * must not be spendable by the user (a bundled credential) override this to pin
	 * a value.
	 *
	 * @return int
	 */
	protected function max_output_tokens(): int {
		$configured = (int) ( $this->settings['max_output_tokens'] ?? 5000 );

		return min( 4000, max( 100, $configured ) );
	}

	/**
	 * Clean raw AI generated alt text.
	 *
	 * Removes quotes, markdown markup, backticks, and extra spaces.
	 *
	 * @param string $raw Raw AI output.
	 * @return string
	 */
	protected function clean_alt_text( string $raw ): string {
		$text = trim( $raw );

		// Remove markdown bold/italics/backticks.
		$text = preg_replace( '/^[`"\'\*\s]+|[`"\'\*\s]+$/u', '', $text );
		$text = preg_replace( '/^alt\s*text\s*:\s*/i', '', $text );
		$text = preg_replace( '/^image\s*alt\s*:\s*/i', '', $text );
		$text = preg_replace( '/\s+/', ' ', $text );

		return trim( (string) $text );
	}
}
