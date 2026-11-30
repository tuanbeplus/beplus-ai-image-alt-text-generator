<?php
/**
 * Icon helper.
 *
 * The plugin uses the WordPress dashicon font shipped in core. Call sites pass a
 * semantic name (`sparkles`, `refresh`, …) and this file maps it to the matching
 * `dashicons-*` class, so the markup stays readable and a future icon change is
 * one line here.
 *
 * @package BeplusAiImageAltTextGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Semantic name to dashicon class map.
 *
 * @return array<string, string>
 */
function beplus_ai_image_alt_text_generator_icon_map(): array {
	static $map = null;

	if ( null !== $map ) {
		return $map;
	}

	$map = array(
		// AI / generate.
		'sparkles' => 'dashicons-superhero-alt',
		'search'   => 'dashicons-search',
		'refresh'  => 'dashicons-update',
		'play'     => 'dashicons-controls-play',
		'up'       => 'dashicons-arrow-up-alt2',
		// Settings tabs.
		'settings' => 'dashicons-admin-generic',
		'cloud'    => 'dashicons-cloud',
		'shield'   => 'dashicons-shield',
		'archive'  => 'dashicons-backup',
		'alert'    => 'dashicons-warning',
		'book'     => 'dashicons-book',
		'image'      => 'dashicons-format-image',
		'lightbulb'  => 'dashicons-lightbulb',
	);

	return $map;
}

/**
 * Resolve the dashicon class for a semantic name.
 *
 * @param string $name Semantic icon name.
 * @return string Dashicon class, or an empty string for an unknown name.
 */
function beplus_ai_image_alt_text_generator_icon_class( string $name ): string {
	$map = beplus_ai_image_alt_text_generator_icon_map();

	return $map[ $name ] ?? '';
}

/**
 * Render a dashicon span.
 *
 * Sizing is CSS-driven (`font-size` / `width` / `height` in the admin styles),
 * so the historical `$size` argument is no longer needed.
 *
 * @param string $name        Semantic icon name.
 * @param string $extra_class Extra class names.
 * @return string Trusted markup (class names are trusted, `aria-hidden` set).
 */
function beplus_ai_image_alt_text_generator_icon( string $name, string $extra_class = '' ): string {
	$dashicon = beplus_ai_image_alt_text_generator_icon_class( $name );

	if ( '' === $dashicon ) {
		return '';
	}

	$classes = trim( 'dashicons ' . $dashicon . ' beplus-icon ' . $extra_class );

	return '<span class="' . esc_attr( $classes ) . '" aria-hidden="true"></span>';
}

/**
 * Dashicon class for the admin menu icon argument.
 *
 * @param string $name Semantic icon name.
 * @return string Dashicon class, or an empty string for an unknown name.
 */
function beplus_ai_image_alt_text_generator_menu_icon( string $name = 'image' ): string {
	return beplus_ai_image_alt_text_generator_icon_class( $name );
}
