<?php
/**
 * ModelController — REST endpoint that lists what a provider currently reports.
 *
 * This is a **tooling** endpoint, not a UI dependency. The settings screen reads a
 * static catalogue (`Providers\ModelCatalog`, D-038) that ships with the plugin, so
 * it never calls this route: rendering the Providers tab must not depend on an
 * outbound API call or on what a key happens to return today.
 *
 * Use it when refreshing that catalogue for a release:
 *
 *   POST /beplus-ai-image-alt-text-generator/v1/models  {"provider":"commandcode"}
 *
 * The response is already filtered to models that can accept an image and answer
 * with text. Copy the ids into `ModelCatalog::all()` and bump the plugin version.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage REST
 */

namespace BeplusAiImageAltTextGenerator\REST;

use BeplusAiImageAltTextGenerator\Providers\ModelCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ModelController extends \WP_REST_Controller {

	protected $namespace = 'beplus-ai-image-alt-text-generator/v1';
	protected $rest_base = 'models';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_available_models' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'get_available_models' ),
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
	 * Report the models a provider currently exposes, filtered to vision models.
	 *
	 * Kept for release-time catalogue refreshes (see the file header); the settings
	 * UI does not call it.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_available_models( \WP_REST_Request $request ): \WP_REST_Response {
		$provider_id = sanitize_key( $request->get_param( 'provider' ) ?: 'gemini' );
		$api_key     = sanitize_text_field( $request->get_param( 'api_key' ) ?: '' );
		$base_url    = esc_url_raw( trim( (string) ( $request->get_param( 'base_url' ) ?: '' ) ) );

		$settings = beplus_ai_image_alt_text_generator_get_settings();
		if ( empty( $api_key ) ) {
			$api_key = (string) ( $settings[ $provider_id . '_api_key' ] ?? '' );
		}
		if ( empty( $base_url ) ) {
			$base_url = (string) ( $settings[ $provider_id . '_base_url' ] ?? '' );
		}

		$models        = array();
		$provider_name = 'AI Provider';

		if ( 'gemini' === $provider_id ) {
			$provider_name = 'Google Gemini';
			$models        = $this->fetch_gemini_models( $api_key );
		} elseif ( 'openai' === $provider_id ) {
			$provider_name = 'OpenAI';
			$models        = $this->fetch_openai_models( $api_key );
		} elseif ( 'anthropic' === $provider_id ) {
			$provider_name = 'Anthropic Claude';
			$models        = $this->fetch_anthropic_models();
		} elseif ( 'commandcode' === $provider_id ) {
			$provider_name = 'Command Code';
			if ( '' === $base_url ) {
				$base_url = 'https://api.commandcode.ai/provider/v1'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
			}
			$models = $this->fetch_openai_compatible_models( $base_url, $api_key, $provider_name );
		} elseif ( in_array( $provider_id, array( 'deepseek', 'grok', 'openrouter' ), true ) ) {
			$presets = array(
				'deepseek'   => array(
					'name'     => 'DeepSeek',
					'base_url' => 'https://api.deepseek.com', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
					'fallback' => array( 'deepseek-flash', 'deepseek-v4-pro' ),
				),
				'grok'       => array(
					'name'     => 'Grok',
					'base_url' => 'https://api.x.ai/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
					'fallback' => array( 'grok-4.7', 'grok-4.6' ),
				),
				'openrouter' => array(
					'name'     => 'OpenRouter',
					'base_url' => 'https://openrouter.ai/api/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
					'fallback' => array( 'google/gemini-2.5-flash', 'openai/gpt-4o-mini' ),
				),
			);
			$preset        = $presets[ $provider_id ];
			$provider_name = $preset['name'];
			if ( '' === $base_url ) {
				$base_url = $preset['base_url'];
			}
			$models = $this->fetch_openai_compatible_models( $base_url, $api_key, $provider_name );
			if ( empty( $models ) ) {
				$models = $this->fallback_models( $preset['fallback'], $provider_name );
			}
		} elseif ( 'custom' === $provider_id ) {
			$provider_name = (string) ( $settings['custom_name'] ?? '' ) ?: 'Custom Provider';
			$models        = '' !== $base_url ? $this->fetch_openai_compatible_models( $base_url, $api_key, $provider_name ) : array();
		}

		return rest_ensure_response(
			array(
				'ok'       => ! empty( $models ),
				'provider' => $provider_name,
				'count'    => count( $models ),
				'models'   => $models,
			)
		);
	}

	/**
	 * Whether a model id is worth listing for this plugin.
	 *
	 * Only multimodal chat models belong in the picker: a text-only model rejects
	 * the image with `invalid_media`, and five such failures in a row abort a run
	 * (D-032). Image-generation, audio, embedding and code-only families are
	 * excluded for the same reason.
	 *
	 * This is a heuristic on the id and only gates the release-time tooling. Every
	 * card still offers manual entry, so a brand-new id is never blocked.
	 *
	 * @param string $id Model identifier.
	 * @return bool
	 */
	private static function is_vision_model( string $id ): bool {
		// Never useful for alt text: retrieval, audio, image generation, image
		// editing, moderation and reranking models.
		if ( preg_match( '/embedding|embed-|whisper|\btts\b|dall-e|sora|moderation|rerank|aqa|imagen|veo|lyria/i', $id ) ) {
			return false;
		}

		// Image *output* models. A vision model reads an image; these write one,
		// and asking for alt text returns nothing usable.
		if ( preg_match( '/-image(-|$)|-image-preview|nano-banana|(^|-)omni|imagen|flux|stable-diffusion/i', $id ) ) {
			return false;
		}

		// Text-only or code-only families that do not accept an image.
		if ( preg_match( '/codex|code-|-code\b|coder|reasoner|-thinking|transcribe|robotics|computer-use|deep-research|antigravity|customtools/i', $id ) ) {
			return false;
		}

		// Known multimodal families.
		$patterns = array(
			'#^claude-#i',
			'#^gpt-(4o|4\.1|5|6)#i',
			'#^chatgpt-4o#i',
			'#^gemini-#i',
			'#^gemma-4#i',
			'#/gemini-#i',
			'#^grok-#i',
			'#/grok-#i',
			'#^qwen#i',
			'#/qwen#i',
			'#^Qwen/#i',
			'#vision#i',
			'#-vl#i',
			'#glm-5#i',
			'#GLM-5#i',
			'#mistral-large#i',
			'#deepseek-v4(-flash|\.1)?#i',
		);

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Fetch models from an OpenAI-compatible `/models` endpoint.
	 *
	 * @param string $base_url Base URL (without trailing slash).
	 * @param string $api_key  API key.
	 * @param string $label    Provider label.
	 * @return array<array{id: string, name: string, provider: string, recommended: bool}>
	 */
	private function fetch_openai_compatible_models( string $base_url, string $api_key, string $label ): array {
		$base_url = untrailingslashit( $base_url );
		$headers  = array( 'Accept' => 'application/json' );

		if ( '' !== $api_key ) {
			$headers['Authorization'] = 'Bearer ' . $api_key;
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
		$rows = array();

		if ( is_array( $body ) ) {
			if ( ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
				$rows = $body['data'];
			} elseif ( ! empty( $body['models'] ) && is_array( $body['models'] ) ) {
				$rows = $body['models'];
			}
		}

		$models = array();
		foreach ( $rows as $row ) {
			$id = '';

			if ( is_array( $row ) ) {
				$id = (string) ( $row['id'] ?? ( $row['name'] ?? '' ) );
			} elseif ( is_string( $row ) ) {
				$id = $row;
			}

			$id = preg_replace( '#^models/#', '', trim( $id ) );

			if ( '' === $id || ! self::is_vision_model( $id ) ) {
				continue;
			}

			$models[] = array(
				'id'          => $id,
				'name'        => $id,
				'provider'    => $label,
				'recommended' => ( false !== stripos( $id, 'flash' ) || false !== stripos( $id, 'mini' ) ),
			);
		}

		// Recommended first, then alphabetical.
		usort(
			$models,
			function ( $a, $b ) {
				if ( $a['recommended'] !== $b['recommended'] ) {
					return $a['recommended'] ? -1 : 1;
				}
				return strcmp( $a['id'], $b['id'] );
			}
		);

		return $models;
	}

	/**
	 * Static model list used when a gateway does not expose `/models`.
	 *
	 * @param array<int, string> $ids   Model ids.
	 * @param string             $label Provider label.
	 * @return array<int, array{id: string, name: string, provider: string, recommended: bool}>
	 */
	private function fallback_models( array $ids, string $label ): array {
		$models = array();

		foreach ( $ids as $index => $id ) {
			$models[] = array(
				'id'          => $id,
				'name'        => $id,
				'provider'    => $label,
				'recommended' => 0 === $index,
			);
		}

		return $models;
	}

	/**
	 * Fetch models from Google Gemini API and WordPress Native Connectors.
	 *
	 * @param string $api_key Gemini API key.
	 * @return array<array{id: string, name: string, provider: string, recommended: bool}>
	 */
	private function fetch_gemini_models( string $api_key ): array {
		$models = array();

		// 1. WordPress AI Client / Native Connectors (used when no key is entered).
		if ( empty( $api_key ) && class_exists( '\WordPress\GoogleAiProvider\Provider\GoogleProvider' ) ) {
			try {
				$google_provider = new \WordPress\GoogleAiProvider\Provider\GoogleProvider();
				$directory       = $google_provider->modelMetadataDirectory();
				$all_metadata    = $directory->listModelMetadata();

				foreach ( $all_metadata as $m ) {
					$has_generation = false;
					foreach ( $m->getSupportedCapabilities() as $capability ) {
						$val = is_object( $capability ) ? $capability->value : (string) $capability;
						if ( 'text_generation' === $val || 'generateContent' === $val ) {
							$has_generation = true;
							break;
						}
					}

					if ( $has_generation ) {
						$id       = (string) $m->getId();
						$clean_id = preg_replace( '#^models/#', '', $id );
						$name     = (string) $m->getName();
						$is_flash = ( false !== strpos( $clean_id, 'flash' ) && false === strpos( $clean_id, 'image' ) && false === strpos( $clean_id, 'tts' ) );

						$models[] = array(
							'id'          => $clean_id,
							'name'        => $name,
							'provider'    => 'Google Gemini',
							'recommended' => $is_flash,
						);
					}
				}
			} catch ( \Throwable $e ) {
				// Fall through to direct API call.
			}
		}

		// 2. Direct API query to Google AI Studio when an API key is provided.
		if ( ! empty( $api_key ) ) {
			// Query v1beta endpoint first.
			$url = sprintf(
				'https://generativelanguage.googleapis.com/v1beta/models?key=%s', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
				rawurlencode( $api_key )
			);

			$response = wp_remote_get( $url, array( 'timeout' => 15 ) );

			// If 404 on v1beta, try v1.
			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
				$url_v1   = sprintf(
					'https://generativelanguage.googleapis.com/v1/models?key=%s', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
					rawurlencode( $api_key )
				);
				$response = wp_remote_get( $url_v1, array( 'timeout' => 15 ) );
			}

			if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
				$body = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( ! empty( $body['models'] ) && is_array( $body['models'] ) ) {
					foreach ( $body['models'] as $m ) {
						$methods = $m['supportedGenerationMethods'] ?? array();
						if ( ! is_array( $methods ) || ! in_array( 'generateContent', $methods, true ) ) {
							continue;
						}

						$raw_name     = (string) ( $m['name'] ?? '' );
						$clean_id     = preg_replace( '#^models/#', '', $raw_name );
						$display_name = (string) ( $m['displayName'] ?? $clean_id );

						if ( empty( $clean_id ) || ! self::is_vision_model( $clean_id ) ) {
							continue;
						}

						$is_flash = ( false !== strpos( $clean_id, 'flash' ) && false === strpos( $clean_id, 'tts' ) );

						$models[] = array(
							'id'          => $clean_id,
							'name'        => $display_name,
							'provider'    => 'Google Gemini',
							'recommended' => $is_flash,
						);
					}
				}
			}
		}

		// 3. Fall back to the bundled catalogue when discovery returned nothing, so
		// the tooling and the settings UI cannot disagree about what exists.
		if ( empty( $models ) ) {
			foreach ( ModelCatalog::for_provider( 'gemini' ) as $model_id => $model_label ) {
				$models[] = array(
					'id'          => $model_id,
					'name'        => $model_label,
					'provider'    => 'Google Gemini',
					'recommended' => ( false !== stripos( $model_id, 'flash' ) && false === stripos( $model_id, 'pro' ) ),
				);
			}
		}

		// Deduplicate by id.
		$unique = array();
		foreach ( $models as $m ) {
			$unique[ $m['id'] ] = $m;
		}
		$models = array_values( $unique );

		// Sort: gemini-flash-latest first, then gemini-3.8-flash, then recommended models, then alpha.
		usort(
			$models,
			function ( $a, $b ) {
				if ( 'gemini-flash-latest' === $a['id'] ) {
					return -1;
				}
				if ( 'gemini-flash-latest' === $b['id'] ) {
					return 1;
				}
				if ( 'gemini-3.8-flash' === $a['id'] ) {
					return -1;
				}
				if ( 'gemini-3.8-flash' === $b['id'] ) {
					return 1;
				}
				if ( $a['recommended'] && ! $b['recommended'] ) {
					return -1;
				}
				if ( ! $a['recommended'] && $b['recommended'] ) {
					return 1;
				}
				return strcmp( $a['id'], $b['id'] );
			}
		);

		return $models;
	}

	/**
	 * Fetch models from OpenAI.
	 *
	 * @param string $api_key OpenAI API key.
	 * @return array<array{id: string, name: string, provider: string, recommended: bool}>
	 */
	private function fetch_openai_models( string $api_key ): array {
		$models = array();

		if ( ! empty( $api_key ) ) {
			$response = wp_remote_get(
				'https://api.openai.com/v1/models', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- direct integration is intentional; wp_ai_client_prompt() requires WP 7.0, plugin supports WP 6.0+.
				array(
					'headers' => array( 'Authorization' => 'Bearer ' . $api_key ),
					'timeout' => 15,
				)
			);

			if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
				$data = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( ! empty( $data['data'] ) && is_array( $data['data'] ) ) {
					foreach ( $data['data'] as $item ) {
						$id = (string) ( $item['id'] ?? '' );
						// Filter relevant vision / chat models.
						if ( preg_match( '/^(gpt-4|chatgpt-4|o1|o3)/i', $id ) ) {
							$is_rec = ( 'gpt-4o-mini' === $id || 'gpt-4o' === $id );
							$models[] = array(
								'id'          => $id,
								'name'        => $id,
								'provider'    => 'OpenAI',
								'recommended' => $is_rec,
							);
						}
					}
				}
			}
		}

		if ( empty( $models ) ) {
			$models = array(
				array( 'id' => 'gpt-4o-mini', 'name' => 'GPT-4o Mini (Fast & Cost Efficient)', 'provider' => 'OpenAI', 'recommended' => true ),
				array( 'id' => 'gpt-4o', 'name' => 'GPT-4o (Flagship Omni Vision)', 'provider' => 'OpenAI', 'recommended' => true ),
				array( 'id' => 'chatgpt-4o-latest', 'name' => 'ChatGPT 4o Latest', 'provider' => 'OpenAI', 'recommended' => false ),
			);
		}

		return $models;
	}

	/**
	 * Return Anthropic Claude models.
	 *
	 * @return array<array{id: string, name: string, provider: string, recommended: bool}>
	 */
	private function fetch_anthropic_models(): array {
		return array(
			array( 'id' => 'claude-3-5-sonnet-20241022', 'name' => 'Claude 3.5 Sonnet (High Accuracy Vision)', 'provider' => 'Anthropic', 'recommended' => true ),
			array( 'id' => 'claude-3-haiku-20240307', 'name' => 'Claude 3 Haiku (Fast & Cost Efficient)', 'provider' => 'Anthropic', 'recommended' => true ),
			array( 'id' => 'claude-3-opus-20240229', 'name' => 'Claude 3 Opus (Complex Analysis)', 'provider' => 'Anthropic', 'recommended' => false ),
		);
	}
}
