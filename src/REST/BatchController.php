<?php
/**
 * BatchController — REST endpoints to generate and persist alt text.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage REST
 */

namespace BeplusAiImageAltTextGenerator\REST;

use BeplusAiImageAltTextGenerator\Batch\BatchProcessor;
use BeplusAiImageAltTextGenerator\Batch\RateLimiter;
use BeplusAiImageAltTextGenerator\Providers\ProviderRegistry;
use BeplusAiImageAltTextGenerator\Storage\BackupManager;
use BeplusAiImageAltTextGenerator\Storage\MetaWriter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generation endpoints: time-boxed chunks, snapshot on the first one, and the
 * run-level conditions (`quota`, `no_vision`) that stop a doomed run early.
 */
class BatchController extends \WP_REST_Controller {

	/**
	 * Consecutive failures that abort the whole run.
	 */
	private const MAX_CONSECUTIVE_ERRORS = 5;

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'beplus-ai-image-alt-text-generator/v1';

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'batch';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/generate',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'generate_batch' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		// Backwards-compatible alias for the previous endpoint name.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/process',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'generate_batch' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/apply-single',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'apply_single' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/apply-bulk',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'apply_bulk' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Permissions check.
	 *
	 * @return bool
	 */
	public function permissions_check(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Generate alt text for a chunk of attachments and persist it.
	 *
	 * A snapshot of the existing alt text is created before the first write.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function generate_batch( \WP_REST_Request $request ): \WP_REST_Response {
		$raw_ids   = $request->get_param( 'attachment_ids' );
		$is_first  = (bool) $request->get_param( 'is_first_batch' );
		$total_ids = (array) $request->get_param( 'all_target_ids' );

		if ( ! is_array( $raw_ids ) || empty( $raw_ids ) ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'error'   => __( 'No attachment IDs provided.', 'beplus-ai-image-alt-text-generator' ),
				)
			);
		}

		$attachment_ids = array_values( array_filter( array_map( 'absint', $raw_ids ) ) );

		if ( empty( $attachment_ids ) ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'error'   => __( 'No valid attachment IDs provided.', 'beplus-ai-image-alt-text-generator' ),
				)
			);
		}

		// Refuse to start a run that cannot possibly work. Without this, a missing
		// API key produced one error per image plus a "success" progress bar.
		$registry = beplus_ai_image_alt_text_generator_container()->get( ProviderRegistry::class );
		$provider = $registry->get_active_provider();

		if ( ! $provider || ! $provider->is_configured() ) {
			$message = $provider
				? sprintf(
					/* translators: %s: provider name selected in Settings → API Providers */
					__( 'The selected AI provider (%s) is not configured. Add its API key in Settings → API Providers.', 'beplus-ai-image-alt-text-generator' ),
					$provider->get_name()
				)
				: __( 'The selected AI provider does not exist. Pick one in Settings → API Providers.', 'beplus-ai-image-alt-text-generator' );

			return rest_ensure_response(
				array(
					'success'    => false,
					'error'      => $message,
					'error_kind' => 'config',
					'results'    => array(),
					'remaining'  => array(),
				)
			);
		}

		if ( $is_first ) {
			$snapshot_ids = $total_ids ? array_values( array_filter( array_map( 'absint', $total_ids ) ) ) : $attachment_ids;
			$snapshot     = BackupManager::create_snapshot( $snapshot_ids, 'Alt text generation snapshot' );

			// D-004: a run that cannot be rolled back must not start. The browser
			// releases its snapshot claim on a non-success response, so the next
			// chunk asks again instead of writing without a backup.
			if ( empty( $snapshot['success'] ) ) {
				return rest_ensure_response(
					array(
						'success'    => false,
						/* translators: %s: error returned while writing the snapshot */
						'error'      => sprintf( __( 'Could not back up the current alt text, so nothing was generated. %s', 'beplus-ai-image-alt-text-generator' ), (string) ( $snapshot['error'] ?? '' ) ),
						'error_kind' => 'backup',
						'results'    => array(),
						'remaining'  => array(),
					)
				);
			}
		}

		// A bundled free provider whose models are all parked cannot serve a single
		// image, and each attempt still pays for image encoding. Refuse the chunk
		// before touching the first attachment.
		if ( $provider instanceof \BeplusAiImageAltTextGenerator\Providers\BeplusFreeProvider ) {
			$beplus_available = $provider->available_models();

			if ( empty( $beplus_available ) ) {
				return rest_ensure_response(
					array(
						'success'    => true,
						'results'    => array(),
						'remaining'  => $attachment_ids,
						'stopped'    => true,
						'error_kind' => 'quota',
						/* translators: %s: date and time the daily allowance resets. */
						'error'      => sprintf( __( 'The daily free limit was reached. It resets at %s.', 'beplus-ai-image-alt-text-generator' ), \BeplusAiImageAltTextGenerator\Providers\QuotaState::reset_label() ),
					)
				);
			}
		}

		$settings    = beplus_ai_image_alt_text_generator_get_settings();
		$throttle_ms = (int) ( $settings['throttle_ms'] ?? 300 );

		// Keep each request inside typical max_execution_time values. When the
		// budget is spent the untouched IDs go back to the browser unchanged;
		// at least one image is always processed so the queue cannot stall.
		// Fall back to the saved setting, not a hard-coded 15: a slow host may need a
		// budget the browser does not send, and the setting is the one place to change
		// it (D-042).
		$default_budget = (float) ( beplus_ai_image_alt_text_generator_get_setting( 'time_budget', 15 ) );
		$budget         = (float) $request->get_param( 'time_budget' );
		$budget         = $budget > 0 ? min( 45.0, $budget ) : min( 45.0, max( 5.0, $default_budget ) );
		$started_at     = microtime( true );

		$results   = array();
		$remaining = array();

		// Generation always persists; there is no dry-run mode.
		$consecutive_errors = 0;
		$cooldown           = 0;

		foreach ( $attachment_ids as $attachment_id ) {
			if ( ! empty( $results ) && ( microtime( true ) - $started_at ) >= $budget ) {
				$remaining[] = $attachment_id;
				continue;
			}

			$item      = BatchProcessor::process_single( $attachment_id, $settings, true );
			$results[] = $item;

			$kind = (string) ( $item['error_kind'] ?? '' );

			// A rate limit is not a broken image. It must not trip the
			// "five failures in a row" guard, which exists for a dead provider,
			// and the browser needs to know to slow down before the next chunk.
			if ( 'rate_limit' === $kind ) {
				$cooldown = max( $cooldown, max( 5, (int) ( $item['retry_after'] ?? 0 ) ) );
			}

			// An exhausted daily allowance will fail every remaining image exactly
			// the same way, and each attempt still pays for image encoding. Stop the
			// whole run immediately and hand the rest back untouched.
			if ( 'quota' === $kind ) {
				return rest_ensure_response(
					array(
						'success'    => true,
						'results'    => $results,
						'remaining'  => array_slice( $attachment_ids, count( $results ) ),
						'stopped'    => true,
						'error_kind' => 'quota',
						'error'      => (string) ( $item['error'] ?? '' ),
					)
				);
			}

			// A model that cannot read images is a configuration mistake, not a bad
			// image: every remaining picture would produce the same guess. Stop so the
			// user fixes the model instead of paying for a table full of fabrications.
			if ( 'no_vision' === $kind ) {
				return rest_ensure_response(
					array(
						'success'    => true,
						'results'    => $results,
						'remaining'  => array_slice( $attachment_ids, count( $results ) ),
						'stopped'    => true,
						'error_kind' => 'no_vision',
						'error'      => (string) ( $item['error'] ?? '' ),
					)
				);
			}

			// Neither is a file format the provider cannot read: skipping one SVG
			// says nothing about the next 200 JPEGs. An exhausted daily free
			// allowance is the same kind of run-level condition, not a bad image.
			$counts_as_failure = (
				'rate_limit' !== $kind
				&& 'unsupported' !== $kind
				&& 'quota' !== $kind
				&& 'no_vision' !== $kind
			);

			if ( 'success' === ( $item['status'] ?? '' ) ) {
				$consecutive_errors = 0;
			} elseif ( $counts_as_failure ) {
				++$consecutive_errors;

				// Five failures in a row means the run cannot succeed; stop
				// instead of burning a request per remaining image.
				if ( $consecutive_errors >= self::MAX_CONSECUTIVE_ERRORS ) {
					return rest_ensure_response(
						array(
							'success'    => true,
							'results'    => $results,
							'remaining'  => array_slice( $attachment_ids, count( $results ) ),
							'stopped'    => true,
							'error_kind' => 'consecutive',
							'error'      => sprintf(
								/* translators: %d: number of consecutive failures */
								__( 'Generation stopped after %d failed images in a row.', 'beplus-ai-image-alt-text-generator' ),
								self::MAX_CONSECUTIVE_ERRORS
							),
						)
					);
				}
			}

			if ( $throttle_ms > 0 ) {
				RateLimiter::throttle( $throttle_ms );
			}
		}

		return rest_ensure_response(
			array(
				'success'   => true,
				'results'   => $results,
				'remaining' => $remaining,
				// Seconds the browser should wait before the next chunk when the
				// provider asked us to slow down. 0 means "send immediately".
				'cooldown'  => $cooldown,
			)
		);
	}

	/**
	 * Persist an edited alt text for a single attachment.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function apply_single( \WP_REST_Request $request ): \WP_REST_Response {
		$attachment_id = absint( $request->get_param( 'attachment_id' ) );
		$alt_text      = sanitize_text_field( (string) ( $request->get_param( 'alt_text' ) ?: '' ) );

		if ( ! $attachment_id ) {
			return rest_ensure_response( array( 'success' => false, 'error' => 'Invalid attachment ID.' ) );
		}

		$snapshot = BackupManager::create_snapshot( array( $attachment_id ), 'Manual alt text edit snapshot' );

		// D-004: no snapshot, no write. A failed save can always be typed again;
		// a lost alt text without a backup cannot be recovered.
		if ( empty( $snapshot['success'] ) ) {
			return rest_ensure_response(
				array(
					'success'       => false,
					/* translators: %s: error returned while writing the snapshot */
					'error'         => sprintf( __( 'Could not back up the current alt text, so nothing was saved. %s', 'beplus-ai-image-alt-text-generator' ), (string) ( $snapshot['error'] ?? '' ) ),
					'error_kind'    => 'backup',
					'attachment_id' => $attachment_id,
				)
			);
		}

		$updated = MetaWriter::update_alt_text( $attachment_id, $alt_text );

		return rest_ensure_response(
			array(
				'success'       => $updated,
				'attachment_id' => $attachment_id,
				'alt_text'      => $alt_text,
			)
		);
	}

	/**
	 * Persist a list of edited alt texts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function apply_bulk( \WP_REST_Request $request ): \WP_REST_Response {
		$items = (array) $request->get_param( 'items' );

		if ( empty( $items ) ) {
			return rest_ensure_response( array( 'success' => false, 'error' => 'No items provided.' ) );
		}

		$ids_to_backup = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item['attachment_id'] ) ) {
				$ids_to_backup[] = absint( $item['attachment_id'] );
			}
		}

		if ( $ids_to_backup ) {
			$snapshot = BackupManager::create_snapshot( $ids_to_backup, 'Manual alt text edit snapshot' );

			// D-004: no snapshot, no write. A failed save can always be typed again;
			// a lost alt text without a backup cannot be recovered.
			if ( empty( $snapshot['success'] ) ) {
				return rest_ensure_response(
					array(
						'success'    => false,
						/* translators: %s: error returned while writing the snapshot */
						'error'      => sprintf( __( 'Could not back up the current alt text, so nothing was saved. %s', 'beplus-ai-image-alt-text-generator' ), (string) ( $snapshot['error'] ?? '' ) ),
						'error_kind' => 'backup',
						'applied'    => 0,
					)
				);
			}
		}

		$applied = 0;
		foreach ( $items as $item ) {
			$id   = absint( $item['attachment_id'] ?? 0 );
			$text = sanitize_text_field( (string) ( $item['alt_text'] ?? '' ) );

			if ( $id > 0 && '' !== $text ) {
				MetaWriter::update_alt_text( $id, $text );
				$applied++;
			}
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'applied' => $applied,
			)
		);
	}
}
