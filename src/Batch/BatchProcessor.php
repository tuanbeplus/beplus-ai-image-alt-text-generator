<?php
/**
 * BatchProcessor — Processes a batch of attachment IDs using AI Vision and applies rules.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Batch
 */

namespace BeplusAiImageAltTextGenerator\Batch;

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

			/* translators: %s: provider name selected in Settings → API Providers */
			$error = $provider
				? sprintf( __( 'The selected AI provider (%s) is not configured. Add its API key in Settings → API Providers.', 'beplus-ai-image-alt-text-generator' ), $provider->get_name() )
				: __( 'The selected AI provider does not exist. Pick one in Settings → API Providers.', 'beplus-ai-image-alt-text-generator' );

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

		do_action( HookManager::BEFORE_GENERATE, $attachment_id, $context, $provider->get_id() );

		// 5. Call Provider with retry for transient 429 rate limit.
		$gen_result = null;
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

			// If rate limit error or timeout, backoff and retry.
			if ( $attempt < $max_retries && ( strpos( (string) $gen_result['error'], '429' ) !== false || strpos( (string) $gen_result['error'], 'timeout' ) !== false ) ) {
				sleep( RateLimiter::get_backoff_delay( $attempt + 1 ) );
			}
		}

		if ( ! $gen_result['success'] ) {
			Logger::log(
				'generate',
				'Provider returned an error.',
				array(
					'attachment_id' => $attachment_id,
					'provider'      => $provider->get_id(),
					'model'         => (string) ( $settings[ $provider->get_id() . '_model' ] ?? '' ),
					'error'         => $gen_result['error'],
				)
			);

			return array(
				'attachment_id' => $attachment_id,
				'thumb_url'     => $thumb,
				'title'         => $context['product_title'] ?? get_the_title( $attachment_id ),
				'old_alt'       => $old_alt,
				'new_alt'       => '',
				'status'        => 'error',
				'flags'         => array(),
				'error'         => $gen_result['error'],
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
