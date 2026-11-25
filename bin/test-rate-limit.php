<?php
/**
 * Rate-limit behaviour test.
 *
 * Replaces the active provider with a stub that fails with a 429 once and then
 * succeeds, so the retry path is exercised without spending API credits.
 *
 * Run: php bin/test-rate-limit.php
 *
 * @package BeplusAiImageAltTextGenerator
 */

require_once __DIR__ . '/wp-bootstrap.php';

use BeplusAiImageAltTextGenerator\Batch\BatchProcessor;
use BeplusAiImageAltTextGenerator\Providers\AbstractProvider;
use BeplusAiImageAltTextGenerator\Providers\ProviderRegistry;

$beplus_fail = 0;

/**
 * Assert one condition.
 *
 * @param string $label Assertion label.
 * @param bool   $ok    Result.
 * @param string $detail Extra detail on failure.
 * @return void
 */
function beplus_rl_check( string $label, bool $ok, string $detail = '' ): void {
	global $beplus_fail;

	if ( $ok ) {
		echo "  ok    {$label}\n";
		return;
	}

	++$beplus_fail;
	echo "  FAIL  {$label}" . ( '' !== $detail ? " — {$detail}" : '' ) . "\n";
}

/**
 * Provider stub: returns the queued results in order, then success.
 */
class BeplusRateLimitStub extends AbstractProvider {
	/**
	 * Queued results.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public static array $queue = array();

	/**
	 * Calls made.
	 *
	 * @var int
	 */
	public static int $calls = 0;

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'stub';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'Stub';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_models(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_model(): string {
		return 'stub-1';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function test_connection(): array {
		return array( 'success' => true, 'message' => 'ok' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate_alt_text( array $image_data, array $context, array $options = array() ): array {
		++self::$calls;
		$next = array_shift( self::$queue );

		return $next ?? array(
			'success'  => true,
			'alt_text' => 'A stub generated alt text',
			'error'    => null,
		);
	}
}

$beplus_settings = beplus_ai_image_alt_text_generator_get_settings();
$beplus_settings['throttle_ms'] = 0;
$beplus_settings['max_length']  = 130;

// The test changes the stored provider so `ProviderRegistry::get_active_provider()`
// resolves the stub. Save the real value and restore it on every exit path.
$beplus_original_option = get_option( \BeplusAiImageAltTextGenerator\Settings\SettingsRegistry::OPTION_KEY, array() );

/**
 * Restore the settings the test overwrote.
 *
 * @return void
 */
function beplus_rl_restore(): void {
	global $beplus_original_option;

	if ( is_array( $beplus_original_option ) && ! empty( $beplus_original_option ) ) {
		update_option( \BeplusAiImageAltTextGenerator\Settings\SettingsRegistry::OPTION_KEY, $beplus_original_option );
		beplus_ai_image_alt_text_generator_reset_settings_cache();
	}
}

register_shutdown_function( 'beplus_rl_restore' );

// An attachment that exists, so ImageEncoder has real bytes to send.
$beplus_ids = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_mime_type' => 'image',
		'fields'         => 'ids',
		'posts_per_page' => 1,
	)
);

if ( empty( $beplus_ids ) ) {
	echo "No image attachment in the library; cannot run the test.\n";
	exit( 1 );
}

$beplus_id = (int) $beplus_ids[0];

// Swap the registry's provider list for the stub.
add_filter(
	'beplus_alt_text.providers',
	static function ( $providers ) {
		$providers['stub'] = new BeplusRateLimitStub( beplus_ai_image_alt_text_generator_get_settings() );
		return $providers;
	}
);

$beplus_settings['active_provider'] = 'stub';
update_option( \BeplusAiImageAltTextGenerator\Settings\SettingsRegistry::OPTION_KEY, $beplus_settings );
beplus_ai_image_alt_text_generator_reset_settings_cache();

// The registry caches on first call; build a fresh one against the new option.
$beplus_registry = new ProviderRegistry( beplus_ai_image_alt_text_generator_container() );
$beplus_registry->get_providers();

echo "Rate-limit retry\n";

// 1. 429 with Retry-After twice, then success: the retry must fire and the
//    second/third call must happen.
BeplusRateLimitStub::$queue = array(
	array( 'success' => false, 'alt_text' => '', 'error' => 'You exceeded your current quota', 'status' => 429, 'retry_after' => 1 ),
	array( 'success' => false, 'alt_text' => '', 'error' => 'You exceeded your current quota', 'status' => 429, 'retry_after' => 1 ),
	array( 'success' => true, 'alt_text' => 'Recovered alt text', 'error' => null ),
);
BeplusRateLimitStub::$calls = 0;

$beplus_started = microtime( true );
$beplus_result  = BatchProcessor::process_single( $beplus_id, $beplus_settings, false );
$beplus_elapsed = microtime( true ) - $beplus_started;

beplus_rl_check( 'retry fired after a 429', 3 === BeplusRateLimitStub::$calls, 'calls: ' . BeplusRateLimitStub::$calls );
beplus_rl_check( 'run recovered and succeeded', 'success' === ( $beplus_result['status'] ?? '' ), (string) ( $beplus_result['status'] ?? '' ) );
beplus_rl_check( 'waited for Retry-After', $beplus_elapsed >= 2, round( $beplus_elapsed, 2 ) . 's' );

// 2. A plain 500 must not be treated as a rate limit and must retry as
//    transient, then give up with an error.
BeplusRateLimitStub::$queue = array(
	array( 'success' => false, 'alt_text' => '', 'error' => 'Internal error', 'status' => 500 ),
	array( 'success' => false, 'alt_text' => '', 'error' => 'Internal error', 'status' => 500 ),
	array( 'success' => false, 'alt_text' => '', 'error' => 'Internal error', 'status' => 500 ),
);
BeplusRateLimitStub::$calls = 0;

$beplus_result = BatchProcessor::process_single( $beplus_id, $beplus_settings, false );

beplus_rl_check( 'a 500 is retried as transient', BeplusRateLimitStub::$calls > 1, 'calls: ' . BeplusRateLimitStub::$calls );
beplus_rl_check( 'a 500 ends as an error row', 'error' === ( $beplus_result['status'] ?? '' ), (string) ( $beplus_result['status'] ?? '' ) );
beplus_rl_check( 'a 500 is not labelled rate_limit', 'rate_limit' !== ( $beplus_result['error_kind'] ?? '' ), (string) ( $beplus_result['error_kind'] ?? '' ) );

// 3. A hard 400 (bad model) must not retry.
BeplusRateLimitStub::$queue = array(
	array( 'success' => false, 'alt_text' => '', 'error' => 'model does not support images', 'status' => 400 ),
);
BeplusRateLimitStub::$calls = 0;

$beplus_result = BatchProcessor::process_single( $beplus_id, $beplus_settings, false );

beplus_rl_check( 'a 400 is not retried', 1 === BeplusRateLimitStub::$calls, 'calls: ' . BeplusRateLimitStub::$calls );
beplus_rl_check( 'a 400 ends as an error row', 'error' === ( $beplus_result['status'] ?? '' ) );

// 4. Exhausted retries on a persistent 429 must report rate_limit.
BeplusRateLimitStub::$queue = array(
	array( 'success' => false, 'alt_text' => '', 'error' => 'quota exceeded', 'status' => 429, 'retry_after' => 0 ),
	array( 'success' => false, 'alt_text' => '', 'error' => 'quota exceeded', 'status' => 429, 'retry_after' => 0 ),
	array( 'success' => false, 'alt_text' => '', 'error' => 'quota exceeded', 'status' => 429, 'retry_after' => 0 ),
);
BeplusRateLimitStub::$calls = 0;

$beplus_result = BatchProcessor::process_single( $beplus_id, $beplus_settings, false );

beplus_rl_check( 'persistent 429 stops after 3 attempts', 3 === BeplusRateLimitStub::$calls, 'calls: ' . BeplusRateLimitStub::$calls );
beplus_rl_check( 'persistent 429 reports error_kind=rate_limit', 'rate_limit' === ( $beplus_result['error_kind'] ?? '' ), (string) ( $beplus_result['error_kind'] ?? '' ) );

// 5. A Retry-After longer than the inline limit must NOT be slept inside the
//    request; it is handed back so the browser can hold the whole pool.
BeplusRateLimitStub::$queue = array(
	array( 'success' => false, 'alt_text' => '', 'error' => 'quota exceeded', 'status' => 429, 'retry_after' => 30 ),
);
BeplusRateLimitStub::$calls = 0;

$beplus_started = microtime( true );
$beplus_result  = BatchProcessor::process_single( $beplus_id, $beplus_settings, false );
$beplus_elapsed = microtime( true ) - $beplus_started;

beplus_rl_check( 'a long Retry-After is not slept inline', $beplus_elapsed < 3, round( $beplus_elapsed, 2 ) . 's' );
beplus_rl_check( 'a long Retry-After is reported to the pool', 'rate_limit' === ( $beplus_result['error_kind'] ?? '' ) );
beplus_rl_check( 'the delay is forwarded', 30 === (int) ( $beplus_result['retry_after'] ?? 0 ), (string) ( $beplus_result['retry_after'] ?? 0 ) );

echo "\n" . ( 0 === $beplus_fail ? 'rate-limit test: pass' : "rate-limit test: {$beplus_fail} failure(s)" ) . "\n";
exit( 0 === $beplus_fail ? 0 : 1 );
