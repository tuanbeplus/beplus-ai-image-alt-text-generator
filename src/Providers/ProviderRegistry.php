<?php
/**
 * ProviderRegistry — Manages and resolves AI Vision providers.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Providers
 */

namespace BeplusAiImageAltTextGenerator\Providers;

use BeplusAiImageAltTextGenerator\Core\AbstractModule;
use BeplusAiImageAltTextGenerator\Core\HookManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProviderRegistry extends AbstractModule {

	/**
	 * Registered providers cache.
	 *
	 * @var array<string, ProviderInterface>
	 */
	private array $providers = array();

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		// Module registered in DI container.
	}

	/**
	 * Initialize and return all registered providers.
	 *
	 * @return array<string, ProviderInterface>
	 */
	public function get_providers(): array {
		if ( ! empty( $this->providers ) ) {
			return $this->providers;
		}

		$settings = beplus_ai_image_alt_text_generator_get_settings();

		$default_providers = array(
			BeplusFreeProvider::ID => new BeplusFreeProvider( $settings ),
			GeminiProvider::ID      => new GeminiProvider( $settings ),
			OpenAIProvider::ID      => new OpenAIProvider( $settings ),
			AnthropicProvider::ID   => new AnthropicProvider( $settings ),
			CommandCodeProvider::ID => new CommandCodeProvider( $settings ),
			DeepSeekProvider::ID    => new DeepSeekProvider( $settings ),
			GrokProvider::ID        => new GrokProvider( $settings ),
			OpenRouterProvider::ID  => new OpenRouterProvider( $settings ),
			CustomProvider::ID      => new CustomProvider( $settings ),
		);

		/**
		 * Filter available AI Vision providers.
		 *
		 * @param array<string, ProviderInterface> $providers
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		$filtered = apply_filters( HookManager::PROVIDERS, $default_providers );

		$this->providers = is_array( $filtered ) ? $filtered : $default_providers;
		return $this->providers;
	}

	/**
	 * Get a specific provider by ID.
	 *
	 * @param string $id Provider ID.
	 * @return ProviderInterface|null
	 */
	public function get_provider( string $id ): ?ProviderInterface {
		$providers = $this->get_providers();
		return $providers[ $id ] ?? null;
	}

	/**
	 * Get the currently active provider based on settings.
	 *
	 * The selection is honoured even when the provider is not configured: this
	 * method never substitutes another provider. Callers must check
	 * `is_configured()` so a missing key surfaces as an error instead of
	 * silently generating with a different provider.
	 *
	 * @return ProviderInterface|null
	 */
	public function get_active_provider(): ?ProviderInterface {
		$active_id = (string) beplus_ai_image_alt_text_generator_get_setting( 'active_provider', GeminiProvider::ID );

		return $this->get_provider( $active_id );
	}
}
