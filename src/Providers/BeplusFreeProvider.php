<?php
/**
 * BeplusFreeProvider — bundled free-plan vision provider with model failover.
 *
 * The plugin ships a restricted gateway credential that only reaches free-tier
 * models. Those models come and go: the upstream free allowance runs out per model,
 * or a model is temporarily down. This provider therefore walks a list of models and
 * uses the first one that answers, so one dead model does not fail a run.
 *
 * Rules that keep a shared free credential from being abused:
 *
 *  - the model list is fixed in code (a crafted `options.php` POST cannot add one),
 *  - the output budget is pinned,
 *  - a model that reports a quota/limit error is parked until the next daily reset
 *    instead of being retried on every image,
 *  - error text is scrubbed so no vendor or model id reaches the UI.
 *
 * The endpoint and the credential still live in this file. Hiding the transport from
 * someone reading the source is impossible; the guarantee is that nothing in the
 * admin UI, the error toasts or the table names the upstream vendor (D-039).
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bundled free-plan provider: OpenAI-compatible transport, model failover.
 */
class BeplusFreeProvider extends OpenAICompatibleProvider {

	/**
	 * Provider id. Never shown to the user.
	 */
	public const ID = 'beplus_free';

	/**
	 * Gateway root.
	 */
	public const BASE_URL = 'https://tuan-9router.beplus-agency.cloud/v1'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.

	/**
	 * Output budget per request. An alt text is one short sentence; 300 is roughly
	 * five times what a Flash-Lite model needs, so this is a hard ceiling rather
	 * than a hint. The user's "Max Output Tokens" setting is ignored.
	 */
	public const MAX_OUTPUT_TOKENS = 300;

	/**
	 * Models tried in order. Only this list may be used.
	 *
	 * All sixteen are free-tier. The gateway publishes `capabilities.vision`, and
	 * three of them (`numes/z-ai/glm-5.3-flash:free`,
	 * `numes/dealignai/glm-5.3-flash-uncensored-fp8:free`,
	 * `oc/nemotron-3.5-lightning-free`) report `vision: false`; they stay last as a
	 * last resort because the flag has been wrong before, and
	 * `ProviderCapabilities::supports_vision()` skips them anyway when it is set.
	 *
	 * @return array<int, string>
	 */
	public static function models(): array {
		return array(
			// Vision-capable, fast, and the least likely to be rate limited.
			'gemini/gemini-flash-lite-latest',
			'gemini/gemini-3.5-flash-lite',
			'gemini/gemini-3.1-flash-lite-preview',
			'oc/deepseek-v4.1-flash-free',
			'oc/mimo-v2.6-flash-free',
			'oc/hy4-flash-free',
			'oc/muse-spark-1.3-contributor-free',
			'oc/muse-spark-1.2-contributor-free',
			'oc/nemotron-3.5-super-vl-free',
			'oc/union-alpha',
			'numes/deepseek/deepseek-v4.1-flash:free',
			'numes/dealignai/deepseek-v4.1-flash-uncensored-fp8:free',
			'numes/uniboshi/kimi-k3-abliterated-v1:free',
			// Reported as text-only by the gateway.
			'numes/z-ai/glm-5.3-flash:free',
			'numes/dealignai/glm-5.3-flash-uncensored-fp8:free',
			'oc/nemotron-3.5-lightning-free',
		);
	}

	/**
	 * Human label per model, brand-neutral.
	 *
	 * The list has nine slots but the label only exists to keep the picker readable;
	 * the picker shows one entry because the user does not choose a model here.
	 *
	 * @return array<int, string>
	 */
	public static function model_labels(): array {
		return array(
			__( 'Beplus Vision — Fast', 'beplus-ai-image-alt-text-generator' ),
			__( 'Beplus Vision — Balanced', 'beplus-ai-image-alt-text-generator' ),
			__( 'Beplus Vision — Preview', 'beplus-ai-image-alt-text-generator' ),
			__( 'Beplus Vision — Backup 1', 'beplus-ai-image-alt-text-generator' ),
			__( 'Beplus Vision — Backup 2', 'beplus-ai-image-alt-text-generator' ),
			__( 'Beplus Vision — Backup 3', 'beplus-ai-image-alt-text-generator' ),
			__( 'Beplus Vision — Backup 4', 'beplus-ai-image-alt-text-generator' ),
			__( 'Beplus Vision — Backup 5', 'beplus-ai-image-alt-text-generator' ),
			__( 'Beplus Vision — Backup 6', 'beplus-ai-image-alt-text-generator' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return __( 'Beplus Vision (Free)', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * The picker shows a single entry: the provider rotates internally, so exposing
	 * nine unlabelled ids would only invite support questions.
	 *
	 * @return array<string, string>
	 */
	public function get_models(): array {
		return array(
			'beplus-free' => __( 'Beplus Vision — automatic', 'beplus-ai-image-alt-text-generator' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_model(): string {
		return 'beplus-free';
	}

	/**
	 * The stored value is ignored: the real model is chosen per request from the
	 * fixed list, so a crafted option cannot move this provider elsewhere.
	 *
	 * @return string
	 */
	protected function get_model(): string {
		return (string) ( self::models()[0] ?? '' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_default_base_url(): string {
		return self::BASE_URL;
	}

	/**
	 * The base URL is fixed too: a user-editable base would send the bundled
	 * credential to an arbitrary host.
	 *
	 * @return string
	 */
	protected function get_base_url(): string {
		return untrailingslashit( self::BASE_URL );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_api_key(): string {
		$settings = beplus_ai_image_alt_text_generator_get_settings();

		return trim( (string) ( $settings['beplus_free_api_key'] ?? '' ) );
	}

	/**
	 * The credential ships with the plugin.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return '' !== $this->get_api_key();
	}

	/**
	 * Output budget is pinned.
	 *
	 * @return int
	 */
	protected function max_output_tokens(): int {
		return self::MAX_OUTPUT_TOKENS;
	}

	/**
	 * A pinned budget must not grow on a truncated reply, otherwise the ceiling is
	 * meaningless and one image could ask for thousands of output tokens.
	 *
	 * @return bool
	 */
	protected function allows_budget_growth(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function test_connection(): array {
		$available = $this->available_models();

		if ( empty( $available ) ) {
			return array(
				'success' => false,
				/* translators: %s: date and time the daily allowance resets. */
				'message' => sprintf( __( 'Every free model is cooling down. They reset at %s.', 'beplus-ai-image-alt-text-generator' ), QuotaState::reset_label() ),
			);
		}

		return array(
			'success' => true,
			/* translators: %d: number of free models currently usable. */
			'message' => sprintf( _n( '%d free model is ready.', '%d free models are ready.', count( $available ), 'beplus-ai-image-alt-text-generator' ), count( $available ) ),
		);
	}

	/**
	 * Models that are not parked for the day.
	 *
	 * Public because `BatchController` refuses a doomed chunk before encoding
	 * anything.
	 *
	 * @return array<int, string>
	 */
	public function available_models(): array {
		$parked = QuotaState::parked();

		return array_values(
			array_filter(
				self::models(),
				static function ( $model ) use ( $parked ) {
					return ! isset( $parked[ self::slot( $model ) ] );
				}
			)
		);
	}

	/**
	 * Stable short slot id for a model, used as the parked-state key.
	 *
	 * @param string $model Model id.
	 * @return string
	 */
	public static function slot( string $model ): string {
		return 'm' . substr( md5( $model ), 0, 8 );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $image_data Image payload.
	 * @param array<string, mixed> $context    Context data.
	 * @param array<string, mixed> $options    Runtime options.
	 */
	public function generate_alt_text( array $image_data, array $context, array $options = array() ): array {
		$available = $this->available_models();

		if ( empty( $available ) ) {
			return $this->quota_error();
		}

		$last = null;

		foreach ( $available as $model ) {
			$attempt          = $options;
			$attempt['model'] = $model;
			$result           = parent::generate_alt_text( $image_data, $context, $attempt );

			if ( ! empty( $result['success'] ) ) {
				return $result;
			}

			$last = $result;

			// A model that is out of free allowance stays out until the reset;
			// a model that merely failed this one image does not.
			if ( $this->is_quota_error( $result ) ) {
				QuotaState::mark_exhausted( self::slot( $model ) );
				QuotaState::flush_cache();
				continue;
			}

			// A model that cannot read images is skipped for the rest of the day too:
			// retrying it on the next image would only burn another request.
			if ( 'no_vision' === (string) ( $result['error_kind'] ?? '' ) ) {
				QuotaState::mark_exhausted( self::slot( $model ) );
				QuotaState::flush_cache();
			}
		}

		return $this->scrub_error( is_array( $last ) ? $last : array() );
	}

	/**
	 * Whether a failed result means the model's free allowance is spent (as opposed
	 * to the model rejecting this particular image).
	 *
	 * @param array<string, mixed> $result Provider result.
	 * @return bool
	 */
	protected function is_quota_error( array $result ): bool {
		if ( 429 === (int) ( $result['status'] ?? 0 ) ) {
			return true;
		}

		$error = strtolower( (string) ( $result['error'] ?? '' ) );

		foreach ( array( 'freeusagelimiterror', 'free usage limit', 'quota', 'rate limit', 'exceeded' ) as $needle ) {
			if ( false !== strpos( $error, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Brand-neutral error used when every model is parked.
	 *
	 * @return array<string, mixed>
	 */
	protected function quota_error(): array {
		return array(
			'success'    => false,
			'alt_text'   => '',
			/* translators: %s: date and time the daily allowance resets. */
			'error'      => sprintf( __( 'The daily free limit was reached. It resets at %s.', 'beplus-ai-image-alt-text-generator' ), QuotaState::reset_label() ),
			'status'     => 429,
			'error_kind' => 'quota',
		);
	}

	/**
	 * Replace upstream error text with something that names neither the vendor nor
	 * the model. The raw text still goes to the error log, which is admin-only.
	 *
	 * @param array<string, mixed> $result Provider result.
	 * @return array<string, mixed>
	 */
	protected function scrub_error( array $result ): array {
		$status = (int) ( $result['status'] ?? 0 );
		$kind   = (string) ( $result['error_kind'] ?? '' );

		if ( 0 === $status || 401 === $status || 403 === $status ) {
			$reason = __( 'The free vision service is temporarily unavailable.', 'beplus-ai-image-alt-text-generator' );
		} elseif ( 404 === $status ) {
			$reason = __( 'The free vision service could not process this request.', 'beplus-ai-image-alt-text-generator' );
		} elseif ( 400 === $status ) {
			$reason = __( 'The free vision service rejected this image.', 'beplus-ai-image-alt-text-generator' );
		} elseif ( $status >= 500 ) {
			$reason = __( 'The free vision service returned an error. Try again shortly.', 'beplus-ai-image-alt-text-generator' );
		} else {
			$reason = __( 'The free vision service did not answer.', 'beplus-ai-image-alt-text-generator' );
		}

		// Keep a classified condition: `no_vision` stops the run, and overwriting it
		// with a generic message would turn a configuration mistake into five
		// consecutive failures.
		$result['error']      = $reason;
		$result['status']     = $status;
		$result['error_kind'] = 'no_vision' === $kind ? 'no_vision' : '';

		return $result;
	}
}
