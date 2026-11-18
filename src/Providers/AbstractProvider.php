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
	 * @param string               $url     Endpoint URL.
	 * @param array<string, mixed> $headers Request headers.
	 * @param array<string, mixed> $body    Request JSON body.
	 * @param int                  $timeout Timeout in seconds.
	 * @return array{success: bool, status: int, data: mixed, error: ?string}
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
				'success' => false,
				'status'  => 0,
				'data'    => null,
				'error'   => $response->get_error_message(),
			);
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body_raw = wp_remote_retrieve_body( $response );
		$data     = json_decode( $body_raw, true );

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
				'success' => false,
				'status'  => $status,
				'data'    => $data,
				'error'   => $error_message,
			);
		}

		return array(
			'success' => true,
			'status'  => $status,
			'data'    => $data,
			'error'   => null,
		);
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
