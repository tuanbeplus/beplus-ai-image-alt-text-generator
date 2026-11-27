<?php
/**
 * QuotaState — remembers which bundled free models are out of allowance today.
 *
 * The upstream free tier enforces its limit per model and resets at midnight
 * Pacific Time. A model that answers with a quota error is parked until the next
 * reset so a run does not waste a request on it for every remaining image; the
 * provider then moves to the next model in its list.
 *
 * State is stored in an option rather than a transient: an object cache flush would
 * silently un-park a spent model and burn a wasted request per image.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-site record of exhausted free models.
 */
final class QuotaState {

	/**
	 * Option holding the parked models.
	 */
	public const OPTION = 'beplus_free_quota';

	/**
	 * The free tier resets at midnight in this timezone.
	 */
	public const RESET_TIMEZONE = 'America/Los_Angeles';

	/**
	 * Cached state for the current request.
	 *
	 * @var array<string, int>|null
	 */
	private static ?array $cache = null;

	/**
	 * Read the parked models, dropping any whose reset time has passed.
	 *
	 * @return array<string, int> Slot => expiry timestamp.
	 */
	public static function parked(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$now    = time();
		$parked = array();

		foreach ( $stored as $slot => $until ) {
			// An expiry in the past means the window rolled over.
			if ( (int) $until > $now ) {
				$parked[ (string) $slot ] = (int) $until;
			}
		}

		// Rewrite once when stale entries were dropped, so the option cannot grow.
		if ( $parked !== $stored ) {
			self::save( $parked );
		}

		self::$cache = $parked;

		return $parked;
	}

	/**
	 * Whether a slot is parked for the day.
	 *
	 * @param string $slot Slot id.
	 * @return bool
	 */
	public static function is_parked( string $slot ): bool {
		return isset( self::parked()[ $slot ] );
	}

	/**
	 * Park a slot until the next reset.
	 *
	 * @param string $slot Slot id.
	 * @return void
	 */
	public static function mark_exhausted( string $slot ): void {
		if ( '' === $slot ) {
			return;
		}

		// A stored expiry before now would be dropped immediately, so always park
		// to the *next* reset rather than the current day's.
		$parked          = self::parked();
		$parked[ $slot ] = self::next_reset();
		self::save( $parked );

		self::$cache = $parked;
	}

	/**
	 * Forget every parked slot.
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
		self::$cache = array();
	}

	/**
	 * Clear the per-request cache so a long run sees fresh state.
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Timestamp of the next midnight in the reset timezone.
	 *
	 * Computed rather than hard-coded so the value follows daylight saving time.
	 *
	 * @return int Unix timestamp.
	 */
	public static function next_reset(): int {
		try {
			$zone  = new \DateTimeZone( self::RESET_TIMEZONE );
			$now   = new \DateTimeImmutable( 'now', $zone );
			$reset = $now->modify( 'tomorrow midnight' );

			return $reset->getTimestamp();
		} catch ( \Exception $e ) {
			// A broken timezone database must not break generation: fall back to
			// 24 hours from now, which still releases the slot.
			return time() + DAY_IN_SECONDS;
		}
	}

	/**
	 * Human-readable reset time, in the site's timezone.
	 *
	 * Includes the day as well as the clock time: the reset follows Pacific time,
	 * so "resets at 08:00" is ambiguous without a date in most of the world.
	 *
	 * @return string
	 */
	public static function reset_label(): string {
		return wp_date( 'M j, H:i T', self::next_reset() );
	}

	/**
	 * Persist the parked slots.
	 *
	 * @param array<string, int> $parked Slot => expiry.
	 * @return void
	 */
	private static function save( array $parked ): void {
		if ( empty( $parked ) ) {
			delete_option( self::OPTION );

			return;
		}

		update_option( self::OPTION, $parked, false );
	}
}
