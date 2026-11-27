<?php
/**
 * ProviderCapabilities — asks a gateway which of its models can read an image.
 *
 * A model that cannot see images does not fail loudly: some gateways accept the
 * request and the model then answers "I cannot see the image", which the plugin
 * would otherwise store as alt text. Worse, it is an HTTP 200, so the run reports
 * success (observed 2026-11-27 with `recursive/flint-v1.0:free`).
 *
 * Most OpenAI-compatible gateways now publish `capabilities.vision` on
 * `GET {base}/models`. Reading that once per hour lets the provider refuse the
 * request instead of paying for a guess.
 *
 * A gateway that publishes nothing yields `null`, which means "unknown" — the call
 * is allowed and `looks_like_refusal()` catches the model's own rejection. Never
 * treat unknown as false: that would block every model on an old gateway.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vision capability lookup, cached per gateway.
 */
final class ProviderCapabilities {

	/**
	 * Transient prefix; the gateway URL is appended as a hash.
	 */
	public const CACHE_PREFIX = 'beplus_vision_caps_';

	/**
	 * How long a capability list is trusted.
	 */
	public const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Per-request memo, so one batch does not re-read the transient per image.
	 *
	 * @var array<string, array<string, bool>>
	 */
	private static array $memo = array();

	/**
	 * Vision support for one model on one gateway.
	 *
	 * @param string $base_url Gateway root, with or without a trailing slash.
	 * @param string $api_key  Credential for the models endpoint.
	 * @param string $model    Model id to look up.
	 * @return bool|null True/false when the gateway states it, null when it does not.
	 */
	public static function supports_vision( string $base_url, string $api_key, string $model ): ?bool {
		$model = trim( $model );

		if ( '' === $model ) {
			return null;
		}

		$caps = self::model_capabilities( $base_url, $api_key );

		// An exact id first, then the id with a provider prefix stripped: a gateway
		// may list `google/gemini-2.5-flash` while the user stored `gemini-2.5-flash`.
		if ( array_key_exists( $model, $caps ) ) {
			return $caps[ $model ];
		}

		$bare = (string) preg_replace( '#^[a-z0-9_-]+/#i', '', $model );

		if ( $bare !== $model && array_key_exists( $bare, $caps ) ) {
			return $caps[ $bare ];
		}

		return null;
	}

	/**
	 * The cached capability map for a gateway.
	 *
	 * @param string $base_url Gateway root.
	 * @param string $api_key  Credential.
	 * @return array<string, bool> Model id => can read images.
	 */
	public static function model_capabilities( string $base_url, string $api_key ): array {
		$base_url = untrailingslashit( trim( $base_url ) );

		if ( '' === $base_url ) {
			return array();
		}

		$key = self::CACHE_PREFIX . md5( $base_url );

		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}

		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			self::$memo[ $key ] = $cached;

			return $cached;
		}

		$caps = self::fetch( $base_url, $api_key );

		// Cache an empty answer too, but for less time: a gateway that was briefly
		// down must not keep every request retrying the lookup.
		set_transient( $key, $caps, empty( $caps ) ? 5 * MINUTE_IN_SECONDS : self::CACHE_TTL );

		self::$memo[ $key ] = $caps;

		return $caps;
	}

	/**
	 * Forget a gateway's cached capabilities.
	 *
	 * @param string $base_url Gateway root.
	 * @return void
	 */
	public static function forget( string $base_url ): void {
		$key = self::CACHE_PREFIX . md5( untrailingslashit( trim( $base_url ) ) );

		delete_transient( $key );
		unset( self::$memo[ $key ] );
	}

	/**
	 * Read `GET {base}/models` and extract the vision flag.
	 *
	 * Accepts the two shapes seen in the wild: `capabilities.vision` (the Beplus
	 * gateway, OpenRouter) and `architecture.input_modalities` (OpenRouter's older
	 * shape). A model that states neither is left out of the map, so the caller sees
	 * "unknown" rather than a wrong "no".
	 *
	 * @param string $base_url Gateway root.
	 * @param string $api_key  Credential.
	 * @return array<string, bool>
	 */
	private static function fetch( string $base_url, string $api_key ): array {
		$headers = array( 'Accept' => 'application/json' );

		if ( '' !== trim( $api_key ) ) {
			$headers['Authorization'] = 'Bearer ' . trim( $api_key );
		}

		$response = wp_remote_get(
			$base_url . '/models',
			array(
				'headers' => $headers,
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return array();
		}

		$rows = array();

		if ( ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
			$rows = $body['data'];
		} elseif ( ! empty( $body['models'] ) && is_array( $body['models'] ) ) {
			$rows = $body['models'];
		}

		$caps = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id = (string) ( $row['id'] ?? '' );

			if ( '' === $id ) {
				continue;
			}

			if ( isset( $row['capabilities']['vision'] ) ) {
				$caps[ $id ] = (bool) $row['capabilities']['vision'];
				continue;
			}

			$modalities = $row['architecture']['input_modalities'] ?? null;

			if ( is_array( $modalities ) ) {
				$caps[ $id ] = in_array( 'image', $modalities, true );
			}
		}

		return $caps;
	}

	/**
	 * Whether a model's answer is a refusal to look at the image.
	 *
	 * Second line of defence: a gateway may claim `vision: true`, or publish no
	 * capabilities at all, and the model still answers that it cannot see anything
	 * (observed 2026-11-27 with `recursive/flint-v1.0:free`, which the CommandCode
	 * gateway does not describe). Storing that sentence as alt text is worse than
	 * failing the image.
	 *
	 * The test is not "does it contain these words" but "is the whole reply about
	 * being unable to see". A real caption that quotes the phrase ("A sign reading I
	 * cannot see the exit") is concrete and does not match; a refusal either is short
	 * or spends its opening asking for the image.
	 *
	 * @param string $text Model output after cleanup.
	 * @return bool
	 */
	public static function looks_like_refusal( string $text ): bool {
		$text = strtolower( trim( $text ) );

		if ( '' === $text ) {
			return false;
		}

		// A model that talks about itself, or asks for the image, is refusing
		// wherever in the reply that appears. These phrases have no place in a
		// description, so they can be matched anywhere.
		foreach ( self::meta_phrases() as $needle ) {
			if ( false !== strpos( $text, $needle ) ) {
				return true;
			}
		}

		// Otherwise the phrase must open the reply. A caption may quote it in
		// passing — "A sign reading I cannot see the exit" starts 15 characters in —
		// and must survive; a refusal ("Sorry, I cannot see…") opens with it.
		foreach ( self::refusal_phrases() as $needle ) {
			$position = strpos( $text, $needle );

			if ( false !== $position && $position <= 12 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Phrases about the assistant itself, which never belong in alt text.
	 *
	 * @return array<int, string>
	 */
	private static function meta_phrases(): array {
		return array(
			'as a text-based',
			'text-based ai',
			'as a language model',
			"i don't have the ability to process",
			'i do not have the ability to process',
			'please provide the image',
			'please upload the image',
			'please share the image',
			'no image was provided',
			'no image provided',
			'no image attached',
		);
	}

	/**
	 * Phrases that only appear when a model is saying it cannot see the picture.
	 *
	 * @return array<int, string>
	 */
	private static function refusal_phrases(): array {
		return array(
			'i cannot see',
			"i can't see",
			'i am unable to see',
			'i do not see an image',
			'i do not see any image',
			"i don't see an image",
			"i don't see any image",
			'unable to view the image',
			'cannot view the image',
			"can't view the image",
			'i do not have access to the image',
			"i don't have access to the image",
			'there is no image',
		);
	}
}
