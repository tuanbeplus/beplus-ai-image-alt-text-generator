<?php
/**
 * BatchProcessor — Processes a batch of attachment IDs using AI Vision and applies rules.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Batch
 */

namespace BeplusAiImageAltTextGenerator\Batch;

use BeplusAiImageAltTextGenerator\Providers\AbstractProvider;
use BeplusAiImageAltTextGenerator\Providers\ProviderRegistry;
use BeplusAiImageAltTextGenerator\Engine\ImageEncoder;
use BeplusAiImageAltTextGenerator\Engine\ContextEnricher;
use BeplusAiImageAltTextGenerator\Engine\PromptBuilder;
use BeplusAiImageAltTextGenerator\Engine\RuleValidator;
use BeplusAiImageAltTextGenerator\Storage\MetaWriter;
use BeplusAiImageAltTextGenerator\Core\HookManager;
use BeplusAiImageAltTextGenerator\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BatchProcessor {

	/**
	 * Longest `Retry-After` that is waited inside the request.
	 *
	 * Anything longer is handed back to the browser, which holds the whole
	 * request pool for that delay. Sleeping 30 s in a 15 s-budget request used to
	 * overshoot the cap and, with parallel workers, stall every other slot.
	 */
	private const MAX_INLINE_RETRY_WAIT = 5;

	/**
	 * Process a single image attachment.
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param array<string, mixed> $settings      Plugin settings.
	 * @param bool                 $auto_apply    Whether to write directly to database.
	 * @return array<string, mixed> Item result dictionary.
	 */
	public static function process_single( int $attachment_id, array $settings, bool $auto_apply = true ): array {
		$old_alt = MetaWriter::get_alt_text( $attachment_id );
		$thumb   = wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) ?: '';

		// 1. Prepare image payload.
		$image_data = ImageEncoder::encode_attachment( $attachment_id );
		if ( ! $image_data['success'] ) {
			Logger::log(
				'image',
				'Image encoding failed.',
				array(
					'attachment_id' => $attachment_id,
					'error'         => $image_data['error'] ?? '',
					'error_kind'    => $image_data['error_kind'] ?? '',
				)
			);

			return array(
				'attachment_id' => $attachment_id,
				'thumb_url'     => $thumb,
				'title'         => get_the_title( $attachment_id ),
				'old_alt'       => $old_alt,
				'new_alt'       => '',
				'status'        => 'error',
				'flags'         => array(),
				'error'         => $image_data['error'] ?? 'Image encoding failed.',
				// A format the API cannot read is a per-image limitation, not a
				// broken provider: it must not trip the five-failure guard.
				'error_kind'    => ( 'unsupported' === ( $image_data['error_kind'] ?? '' ) ) ? 'unsupported' : '',
			);
		}

		// 1b. SVG on a host without a rasteriser: the document's own text is a
		// usable alt text, so write it and skip the API entirely.
		if ( ! empty( $image_data['text'] ) ) {
			$svg_text  = (string) $image_data['text'];
			$validated = RuleValidator::validate( $svg_text, $settings );
			$final_alt = $validated['text'];

			if ( '' === trim( (string) $final_alt ) ) {
				return array(
					'attachment_id' => $attachment_id,
					'thumb_url'     => $thumb,
					'title'         => get_the_title( $attachment_id ),
					'old_alt'       => $old_alt,
					'new_alt'       => '',
					'status'        => 'error',
					'flags'         => $validated['flags'],
					'applied'       => false,
					'error'         => __( 'The SVG text was empty after the rules were applied. Nothing was saved.', 'beplus-ai-image-alt-text-generator' ),
					'error_kind'    => 'empty',
				);
			}

			$written = ! $auto_apply || MetaWriter::update_alt_text( $attachment_id, $final_alt );

			if ( ! $written ) {
				return array(
					'attachment_id' => $attachment_id,
					'thumb_url'     => $thumb,
					'title'         => get_the_title( $attachment_id ),
					'old_alt'       => $old_alt,
					'new_alt'       => $final_alt,
					'status'        => 'error',
					'flags'         => $validated['flags'],
					'applied'       => false,
					'error'         => __( 'The alt text was generated but could not be saved to the attachment.', 'beplus-ai-image-alt-text-generator' ),
					'error_kind'    => 'write',
				);
			}

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
			do_action( HookManager::AFTER_GENERATE, $attachment_id, $final_alt, $validated['flags'] );

			return array(
				'attachment_id' => $attachment_id,
				'thumb_url'     => $thumb,
				'title'         => get_the_title( $attachment_id ),
				'old_alt'       => $old_alt,
				'new_alt'       => $final_alt,
				'status'        => 'success',
				'flags'         => $validated['flags'],
				'applied'       => $auto_apply,
				'error'         => null,
				'source'        => 'svg_text',
			);
		}

		// 2. Enrich context.
		$context = ContextEnricher::enrich( $attachment_id );

		// 3. Build prompts.
		$system_prompt = PromptBuilder::build_system_prompt( $settings );
		$user_prompt   = PromptBuilder::build_user_prompt( $context, $settings );

		// 4. Resolve active provider.
		/** @var ProviderRegistry $registry */
		$registry = beplus_ai_image_alt_text_generator_container()->get( ProviderRegistry::class );
		$provider = $registry->get_active_provider();

		if ( ! $provider || ! $provider->is_configured() ) {
			Logger::log(
				'generate',
				'No configured AI provider.',
				array(
					'attachment_id' => $attachment_id,
					'provider'      => $provider ? $provider->get_id() : 'none',
				)
			);

			if ( $provider ) {
				$error = sprintf(
					/* translators: %s: provider name selected in Settings → API Providers */
					__( 'The selected AI provider (%s) is not configured. Add its API key in Settings → API Providers.', 'beplus-ai-image-alt-text-generator' ),
					$provider->get_name()
				);
			} else {
				$error = __( 'The selected AI provider does not exist. Pick one in Settings → API Providers.', 'beplus-ai-image-alt-text-generator' );
			}

			return array(
				'attachment_id' => $attachment_id,
				'thumb_url'     => $thumb,
				'title'         => $context['product_title'] ?? get_the_title( $attachment_id ),
				'old_alt'       => $old_alt,
				'new_alt'       => '',
				'status'        => 'error',
				'flags'         => array(),
				'error'         => $error,
				// A missing key is not an image problem: the whole run is doomed.
				'error_kind'    => 'config',
			);
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		do_action( HookManager::BEFORE_GENERATE, $attachment_id, $context, $provider->get_id() );

		// 5. Call the provider, retrying a rate limit (429) with the delay the
		// API asked for. The old check searched for "429" inside the error
		// message, but every provider replaces that message with its own
		// wording ("quota exceeded", "rate limit reached"), so the retry never
		// fired. The status code now travels on the result instead.
		$gen_result  = null;
		$max_retries = 2;

		for ( $attempt = 0; $attempt <= $max_retries; $attempt++ ) {
			$gen_result = $provider->generate_alt_text(
				$image_data,
				$context,
				array(
					'prompt'        => $user_prompt,
					'system_prompt' => $system_prompt,
				)
			);

			if ( $gen_result['success'] ) {
				break;
			}

			$rate_limited = AbstractProvider::is_rate_limited( $gen_result );

			if ( $attempt >= $max_retries || ( ! $rate_limited && ! self::is_transient_error( $gen_result ) ) ) {
				break;
			}

			// Honour `Retry-After` when the API sent one; otherwise use the
			// exponential backoff.
			$wait = $rate_limited && ! empty( $gen_result['retry_after'] )
				? (int) $gen_result['retry_after']
				: RateLimiter::get_backoff_delay( $attempt + 1 );

			// A long wait must not be slept inside a request that is capped at a
			// 15 s budget: it would overshoot the budget and, with the browser
			// pool, keep every other worker waiting on one slot. Return the rate
			// limit instead so the caller can hold the whole pool for that delay.
			if ( $wait > self::MAX_INLINE_RETRY_WAIT ) {
				break;
			}

			$wait = max( 1, $wait );

			if ( $rate_limited ) {
				Logger::log(
					'generate',
					'Rate limited by the provider; backing off.',
					array(
						'attachment_id' => $attachment_id,
						'provider'      => $provider->get_id(),
						'status'        => (int) ( $gen_result['status'] ?? 0 ),
						'wait_seconds'  => $wait,
						'attempt'       => $attempt + 1,
					)
				);
			}

			sleep( $wait );
		}

		if ( ! $gen_result['success'] ) {
			$provider_kind = (string) ( $gen_result['error_kind'] ?? '' );

			Logger::log(
				'generate',
				'Provider returned an error.',
				array(
					'attachment_id' => $attachment_id,
					'provider'      => $provider->get_id(),
					'model'         => (string) ( $settings[ $provider->get_id() . '_model' ] ?? '' ),
					'status'        => (int) ( $gen_result['status'] ?? 0 ),
					'error'         => $gen_result['error'],
				)
			);

			// A provider may classify its own failure. `quota` and `no_vision` are
			// checked first: both arrive as ordinary errors from the transport, but each
			// is a run-level condition that must not be treated as a slow-down.
			if ( 'quota' === $provider_kind || 'no_vision' === $provider_kind ) {
				$error_kind = $provider_kind;
			} elseif ( AbstractProvider::is_rate_limited( $gen_result ) ) {
				$error_kind = 'rate_limit';
			} else {
				$error_kind = $provider_kind;
			}

			return array(
				'attachment_id' => $attachment_id,
				'thumb_url'     => $thumb,
				'title'         => $context['product_title'] ?? get_the_title( $attachment_id ),
				'old_alt'       => $old_alt,
				'new_alt'       => '',
				'status'        => 'error',
				'flags'         => array(),
				'error'         => $gen_result['error'],
				// A rate limit is a run-level condition, not a bad image: surface
				// it so the browser can slow down instead of counting 5 errors.
				// `retry_after` lets the pool wait exactly as long as the API asked.
				'error_kind'    => $error_kind,
				'retry_after'   => (int) ( $gen_result['retry_after'] ?? 0 ),
			);
		}

		// 6. Validate & sanitize rules (prohibited words, length, prefixes).
		$validated = RuleValidator::validate( $gen_result['alt_text'], $settings );
		$final_alt = $validated['text'];

		// An empty result after validation means nothing would be written. Report
		// it as an error instead of a silent success with an empty textarea.
		if ( '' === trim( (string) $final_alt ) ) {
			Logger::log(
				'generate',
				'Generated alt text was empty after validation.',
				array(
					'attachment_id' => $attachment_id,
					'provider'      => $provider->get_id(),
					'raw_length'    => strlen( (string) $gen_result['alt_text'] ),
					'flags'         => $validated['flags'],
				)
			);

			return array(
				'attachment_id' => $attachment_id,
				'thumb_url'     => $thumb,
				'title'         => $context['product_title'] ?? get_the_title( $attachment_id ),
				'role'          => $context['role'] ?? '',
				'old_alt'       => $old_alt,
				'new_alt'       => '',
				'status'        => 'error',
				'flags'         => $validated['flags'],
				'applied'       => false,
				'error'         => __( 'The provider returned no usable alt text after the rules were applied. Nothing was saved.', 'beplus-ai-image-alt-text-generator' ),
				'error_kind'    => 'empty',
			);
		}

		// 7. Apply directly if auto_apply is true.
		if ( $auto_apply ) {
			$written = MetaWriter::update_alt_text( $attachment_id, $final_alt );

			if ( ! $written ) {
				Logger::log( 'generate', 'Failed to write alt text.', array( 'attachment_id' => $attachment_id ) );

				return array(
					'attachment_id' => $attachment_id,
					'thumb_url'     => $thumb,
					'title'         => $context['product_title'] ?? get_the_title( $attachment_id ),
					'role'          => $context['role'] ?? '',
					'old_alt'       => $old_alt,
					'new_alt'       => $final_alt,
					'status'        => 'error',
					'flags'         => $validated['flags'],
					'applied'       => false,
					'error'         => __( 'The alt text was generated but could not be saved to the attachment.', 'beplus-ai-image-alt-text-generator' ),
					'error_kind'    => 'write',
				);
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		do_action( HookManager::AFTER_GENERATE, $attachment_id, $final_alt, $validated['flags'] );

		return array(
			'attachment_id' => $attachment_id,
			'thumb_url'     => $thumb,
			'title'         => $context['product_title'] ?? get_the_title( $attachment_id ),
			'role'          => $context['role'] ?? '',
			'old_alt'       => $old_alt,
			'new_alt'       => $final_alt,
			'status'        => 'success',
			'flags'         => $validated['flags'],
			'applied'       => $auto_apply,
			'error'         => null,
		);
	}

	/**
	 * Whether a failed result is worth retrying (timeout, network, 5xx).
	 *
	 * @param array<string, mixed> $result Provider result.
	 * @return bool
	 */
	private static function is_transient_error( array $result ): bool {
		$status = (int) ( $result['status'] ?? 0 );

		if ( 0 === $status || $status >= 500 ) {
			// status 0 is a transport failure (timeout, DNS, TLS).
			return true;
		}

		$error = strtolower( (string) ( $result['error'] ?? '' ) );

		return false !== strpos( $error, 'timeout' ) || false !== strpos( $error, 'timed out' );
	}

	/**
	 * Process a chunk of attachment IDs.
	 *
	 * @param array<int>           $attachment_ids Array of IDs.
	 * @param array<string, mixed> $settings       Plugin settings.
	 * @param bool                 $auto_apply     Whether to write directly to DB.
	 * @param int                  $throttle_ms    Delay between images in ms.
	 * @return array<array<string, mixed>> Results map.
	 */
	public static function process_batch( array $attachment_ids, array $settings, bool $auto_apply = true, int $throttle_ms = 0 ): array {
		$results = array();

		foreach ( $attachment_ids as $id ) {
			$id = (int) $id;
			if ( $id <= 0 ) {
				continue;
			}

			$results[] = self::process_single( $id, $settings, $auto_apply );

			if ( $throttle_ms > 0 ) {
				RateLimiter::throttle( $throttle_ms );
			}
		}

		return $results;
	}
}
