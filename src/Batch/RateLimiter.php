<?php
/**
 * RateLimiter — Handles backoff and delays between batch requests.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Batch
 */

namespace BeplusAiImageAltTextGenerator\Batch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RateLimiter {

	/**
	 * Sleep for a specified throttle delay in milliseconds.
	 *
	 * @param int $delay_ms Milliseconds.
	 * @return void
	 */
	public static function throttle( int $delay_ms = 0 ): void {
		if ( $delay_ms > 0 ) {
			usleep( $delay_ms * 1000 );
		}
	}

	/**
	 * Calculate exponential backoff delay in seconds.
	 *
	 * @param int $attempt Attempt number (1-based).
	 * @return int Seconds to wait.
	 */
	public static function get_backoff_delay( int $attempt ): int {
		return (int) min( 10, pow( 2, $attempt ) );
	}
}
