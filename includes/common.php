<?php
/**
 * Common helper functions for Beplus AI Image Alt Text Generator.
 *
 * @package BeplusAiImageAltTextGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check if WooCommerce is active.
 *
 * @return bool
 */
function beplus_ai_image_alt_text_generator_is_woocommerce_active(): bool {
	return class_exists( 'WooCommerce' );
}

/**
 * Get merged plugin settings.
 *
 * @return array<string, mixed>
 */
function beplus_ai_image_alt_text_generator_get_settings(): array {
	static $settings = null;

	if ( ! empty( $GLOBALS['beplus_alt_text_reset_settings_cache'] ) ) {
		$settings = null;
		unset( $GLOBALS['beplus_alt_text_reset_settings_cache'] );
	}

	if ( null !== $settings ) {
		return $settings;
	}

	$defaults = \BeplusAiImageAltTextGenerator\Settings\SettingsRegistry::get_defaults();
	$saved    = get_option( 'beplus_ai_image_alt_text_generator_settings', array() );

	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$settings = array_merge( $defaults, $saved );

	// Gemini ships without a key: the free bundled provider covers a fresh install
	// (D-039), so an empty Gemini key is a real "not configured" state and must not
	// be papered over. Only the model gets a convenience default, because a saved
	// legacy id would otherwise leave the dropdown pointing at a retired model.
	if ( '' === trim( (string) ( $settings['gemini_model'] ?? '' ) ) ) {
		$settings['gemini_model'] = $defaults['gemini_model'];
	}

	return $settings;
}

/**
 * Reset runtime cached settings.
 *
 * @return void
 */
function beplus_ai_image_alt_text_generator_reset_settings_cache(): void {
	$GLOBALS['beplus_alt_text_reset_settings_cache'] = true;
}

/**
 * Get a single setting value.
 *
 * @param string $key Setting key.
 * @param mixed  $default Fallback default.
 * @return mixed
 */
function beplus_ai_image_alt_text_generator_get_setting( string $key, $default = null ) {
	$settings = beplus_ai_image_alt_text_generator_get_settings();
	return $settings[ $key ] ?? $default;
}

/**
 * Get plugin DI container.
 *
 * @return \BeplusAiImageAltTextGenerator\Core\Container
 */
function beplus_ai_image_alt_text_generator_container(): \BeplusAiImageAltTextGenerator\Core\Container {
	static $fallback = null;

	$plugin = function_exists( 'beplus_ai_image_alt_text_generator_boot' )
		? beplus_ai_image_alt_text_generator_boot()
		: null;

	if ( $plugin instanceof \BeplusAiImageAltTextGenerator\Core\Plugin ) {
		return $plugin->get_container();
	}

	if ( null === $fallback ) {
		$fallback = new \BeplusAiImageAltTextGenerator\Core\Container();
	}

	return $fallback;
}
