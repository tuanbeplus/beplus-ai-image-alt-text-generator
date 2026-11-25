<?php
/**
 * ModelCatalog — the models the settings screen offers, bundled with the plugin.
 *
 * The model dropdowns are no longer discovered at runtime. A static catalogue is
 * shipped and refreshed in plugin releases, which means:
 *
 *  - no outbound API call is made just to render the settings page,
 *  - the list is identical for every install and does not depend on what an API
 *    key happens to return at that moment,
 *  - the list can be curated: only models that accept an image AND answer with
 *    text are listed. A text-only or image-generation model in this list fails
 *    every generation with `invalid_media`, and five such failures in a row abort
 *    a whole run (D-032), so the filter matters.
 *
 * Images are rejected, not ignored, by text-only models, therefore every id here
 * is a multimodal chat model from a family the provider documents as accepting
 * image input. When a provider publishes a new family, add it here and bump the
 * plugin version; `REST\ModelController` can be called with the live key to see
 * what a gateway currently reports, but the UI never calls it (D-038).
 *
 * The manual-entry escape hatch stays available on every card: an id that is not
 * in this list can still be typed, so a brand-new model is never a blocker.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

use BeplusAiImageAltTextGenerator\Core\HookManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static, curated catalogue of vision-capable chat models.
 */
final class ModelCatalog {

	/**
	 * Models per provider id, as `model_id => label`, newest/most useful first.
	 *
	 * `custom` is intentionally absent: its endpoint belongs to the user, so the
	 * available ids are unknown here and the card offers manual entry only.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function all(): array {
		$catalog = array(
			'gemini'      => array(
				'gemini-flash-latest'      => __( 'Gemini Flash Latest — recommended', 'beplus-ai-image-alt-text-generator' ),
				'gemini-flash-lite-latest' => __( 'Gemini Flash-Lite Latest — fastest', 'beplus-ai-image-alt-text-generator' ),
				'gemini-3.8-flash'         => 'Gemini 3.8 Flash',
				'gemini-3.7-flash'         => 'Gemini 3.7 Flash',
				'gemini-3.6-flash'         => 'Gemini 3.6 Flash',
				'gemini-3.5-flash'         => 'Gemini 3.5 Flash',
				'gemini-3.5-flash-lite'    => 'Gemini 3.5 Flash-Lite',
				'gemini-3.1-flash-lite'    => 'Gemini 3.1 Flash-Lite',
				'gemini-3-flash-preview'   => 'Gemini 3 Flash (preview)',
				'gemini-2.5-flash'         => 'Gemini 2.5 Flash',
				'gemini-2.5-flash-lite'    => 'Gemini 2.5 Flash-Lite',
				'gemini-pro-latest'        => __( 'Gemini Pro Latest — highest accuracy', 'beplus-ai-image-alt-text-generator' ),
				'gemini-3.1-pro-preview'   => 'Gemini 3.1 Pro (preview)',
				'gemini-2.5-pro'           => 'Gemini 2.5 Pro',
				'gemini-4-neon'            => 'Gemini 4 Neon',
				'gemini-4-argon'           => 'Gemini 4 Argon',
				'gemini-4-carbon'          => 'Gemini 4 Carbon',
				'gemini-4-hydrogen'        => 'Gemini 4 Hydrogen',
			),
			'openai'      => array(
				'gpt-4o-mini'       => __( 'GPT-4o Mini — fast and cheap', 'beplus-ai-image-alt-text-generator' ),
				'gpt-4o'            => __( 'GPT-4o — flagship accuracy', 'beplus-ai-image-alt-text-generator' ),
				'gpt-4.1-mini'      => 'GPT-4.1 Mini',
				'gpt-4.1'           => 'GPT-4.1',
				'gpt-5-mini'        => 'GPT-5 Mini',
				'gpt-5'             => 'GPT-5',
				'chatgpt-4o-latest' => 'ChatGPT 4o Latest',
			),
			'anthropic'   => array(
				'claude-3-5-sonnet-20241022' => __( 'Claude 3.5 Sonnet — high accuracy', 'beplus-ai-image-alt-text-generator' ),
				'claude-3-5-haiku-20241022'  => __( 'Claude 3.5 Haiku — fast and cheap', 'beplus-ai-image-alt-text-generator' ),
				'claude-3-7-sonnet-20250219' => 'Claude 3.7 Sonnet',
				'claude-sonnet-4-20250514'   => 'Claude Sonnet 4',
				'claude-opus-4-20250514'     => 'Claude Opus 4',
				'claude-haiku-4-5-20251001'  => 'Claude Haiku 4.5',
			),
			'commandcode' => array(
				'claude-sonnet-5'              => 'Claude Sonnet 5',
				'claude-sonnet-5-5'            => 'Claude Sonnet 5.5',
				'claude-sonnet-4-6'            => 'Claude Sonnet 4.6',
				'claude-haiku-5-5'             => 'Claude Haiku 5.5',
				'claude-haiku-4-5-20251001'    => 'Claude Haiku 4.5',
				'claude-opus-5'                => 'Claude Opus 5',
				'claude-opus-5-5'              => 'Claude Opus 5.5',
				'claude-opus-4-8'              => 'Claude Opus 4.8',
				'claude-opus-4-7'              => 'Claude Opus 4.7',
				'claude-fable-5'               => 'Claude Fable 5',
				'claude-fable-5-1'             => 'Claude Fable 5.1',
				'claude-fable-5-2'             => 'Claude Fable 5.2',
				'gpt-5.4-mini'                 => 'GPT-5.4 Mini',
				'gpt-5.4'                      => 'GPT-5.4',
				'gpt-5.5'                      => 'GPT-5.5',
				'gpt-5.6-luna'                 => 'GPT-5.6 Luna',
				'gpt-5.6-terra'                => 'GPT-5.6 Terra',
				'gpt-5.6-sol'                  => 'GPT-5.6 Sol',
				'gpt-6-luna'                   => 'GPT-6 Luna',
				'gpt-6-sol'                    => 'GPT-6 Sol',
				'gpt-6.1-terra'                => 'GPT-6.1 Terra',
				'gpt-6.1-sol'                  => 'GPT-6.1 Sol',
				'gpt-6.2-sol'                  => 'GPT-6.2 Sol',
				'gpt-6.2-astra'                => 'GPT-6.2 Astra',
				'gpt-6-astra'                  => 'GPT-6 Astra',
				'google/gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite (via Command Code)',
				'google/gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite (via Command Code)',
				'google/gemini-3.5-flash'      => 'Gemini 3.5 Flash (via Command Code)',
				'google/gemini-3.6-flash'      => 'Gemini 3.6 Flash (via Command Code)',
				'google/gemini-3.7-flash'      => 'Gemini 3.7 Flash (via Command Code)',
				'google/gemini-3.8-flash'      => 'Gemini 3.8 Flash (via Command Code)',
				'google/gemini-4-argon'        => 'Gemini 4 Argon (via Command Code)',
				'google/gemini-4-carbon'       => 'Gemini 4 Carbon (via Command Code)',
				'google/gemini-4-neon'         => 'Gemini 4 Neon (via Command Code)',
				'xai/grok-4.5'                 => 'Grok 4.5 (via Command Code)',
				'xai/grok-4.6'                 => 'Grok 4.6 (via Command Code)',
				'xai/grok-4.7'                 => 'Grok 4.7 (via Command Code)',
				'nvidia/nemotron-3.5-super-vl' => 'Nemotron 3.5 Super VL (via Command Code)',
			),
			'deepseek'    => array(
				'deepseek-v4-flash'            => __( 'DeepSeek V4 Flash — vision', 'beplus-ai-image-alt-text-generator' ),
				'deepseek-v4-flash-vision-exp' => 'DeepSeek V4 Flash Vision (experimental)',
			),
			'grok'        => array(
				'grok-4.7' => __( 'Grok 4.7 — accepts images', 'beplus-ai-image-alt-text-generator' ),
				'grok-4.6' => 'Grok 4.6',
				'grok-4.5' => 'Grok 4.5',
			),
			'openrouter'  => array(
				'google/gemini-2.5-flash'      => __( 'Gemini 2.5 Flash — recommended', 'beplus-ai-image-alt-text-generator' ),
				'google/gemini-2.5-flash-lite' => 'Gemini 2.5 Flash-Lite',
				'google/gemini-2.5-pro'        => 'Gemini 2.5 Pro',
				'openai/gpt-4o-mini'           => 'GPT-4o Mini',
				'openai/gpt-4o'                => 'GPT-4o',
				'anthropic/claude-3.5-sonnet'  => 'Claude 3.5 Sonnet',
				'qwen/qwen2.5-vl-72b-instruct' => 'Qwen2.5 VL 72B',
			),
		);

		/**
		 * Filter the bundled catalogue.
		 *
		 * @param array<string, array<string, string>> $catalog Models per provider.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		$filtered = apply_filters( HookManager::MODEL_CATALOG, $catalog );

		return is_array( $filtered ) ? $filtered : $catalog;
	}

	/**
	 * Models for one provider, or an empty array when it has no fixed list.
	 *
	 * The provider's saved model is appended when it is missing from the bundled
	 * list, so an id typed manually (or picked from an older release) stays
	 * selected instead of silently resetting on the next save.
	 *
	 * @param string $provider_id Provider id.
	 * @param string $current     Currently stored model id.
	 * @return array<string, string>
	 */
	public static function for_provider( string $provider_id, string $current = '' ): array {
		$catalog = self::all();
		$models  = $catalog[ $provider_id ] ?? array();

		$current = trim( $current );

		if ( '' !== $current && ! isset( $models[ $current ] ) ) {
			/* translators: %s: model identifier */
			$models[ $current ] = sprintf( __( '%s (current)', 'beplus-ai-image-alt-text-generator' ), $current );
		}

		return $models;
	}

	/**
	 * Whether a provider has a bundled model list.
	 *
	 * `custom` does not: its endpoint is user-supplied, so the card renders manual
	 * entry only.
	 *
	 * @param string $provider_id Provider id.
	 * @return bool
	 */
	public static function has_list( string $provider_id ): bool {
		$catalog = self::all();

		return ! empty( $catalog[ $provider_id ] );
	}
}
