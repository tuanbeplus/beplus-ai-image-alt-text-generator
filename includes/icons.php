<?php
/**
 * Inline SVG icon set.
 *
 * One consistent 24px line-icon family (1.8 stroke, round caps) replaces the
 * WordPress dashicons previously used in the plugin UI. Every "generate" button
 * uses `sparkles`.
 *
 * @package BeplusAiImageAltTextGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Raw inner markup for every icon, drawn on a 24x24 grid.
 *
 * @return array<string, string>
 */
function beplus_ai_image_alt_text_generator_icon_paths(): array {
	static $paths = null;

	if ( null !== $paths ) {
		return $paths;
	}

	$paths = array(
		// AI / generate.
		'sparkles' => '<path d="M11 3.5c.7 3.7 1.8 4.8 5.5 5.5-3.7.7-4.8 1.8-5.5 5.5-.7-3.7-1.8-4.8-5.5-5.5 3.7-.7 4.8-1.8 5.5-5.5z"/><path d="M17.5 14.2c.4 2 1 2.6 3 3-2 .4-2.6 1-3 3-.4-2-1-2.6-3-3 2-.4 2.6-1 3-3z"/>',
		'search'   => '<circle cx="11" cy="11" r="7"/><path d="M16.2 16.2 21 21"/>',
		'refresh'  => '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4.5V11h-6.5"/>',
		'play'     => '<path d="M8 5.5 18.5 12 8 18.5z"/>',
		// Settings tabs.
		'settings' => '<path d="M4 7h9"/><path d="M17 7h3"/><circle cx="15" cy="7" r="2"/><path d="M4 17h4"/><path d="M12 17h8"/><circle cx="10" cy="17" r="2"/>',
		'cloud'    => '<path d="M7 18.5h9.5a4 4 0 0 0 .4-8 6 6 0 0 0-11.4-1A3.8 3.8 0 0 0 7 18.5z"/>',
		'shield'   => '<path d="M12 3.5 19 6v6c0 4.3-2.9 7.4-7 8.5-4.1-1.1-7-4.2-7-8.5V6z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
		'archive'  => '<rect x="4" y="4.5" width="16" height="4.5" rx="1.2"/><path d="M5.5 9v9.5A1.5 1.5 0 0 0 7 20h10a1.5 1.5 0 0 0 1.5-1.5V9"/><path d="M10 13h4"/>',
		'alert'    => '<path d="M12 4.5 20.5 19.5h-17z"/><path d="M12 9.5v4.5"/><path d="M12 17h.01"/>',
		'book'     => '<path d="M3.5 5.5c2.8-1.4 5.7-1.4 8.5 0 2.8-1.4 5.7-1.4 8.5 0v12.5c-2.8-1.4-5.7-1.4-8.5 0-2.8-1.4-5.7-1.4-8.5 0z"/><path d="M12 5.5v12.5"/>',
		'image'    => '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m20.5 15.5-5-5-9.5 9.5"/>',
	);

	return $paths;
}

/**
 * Render an inline SVG icon.
 *
 * @param string $name  Icon identifier.
 * @param string $class Extra class names.
 * @param int    $size  Square size in pixels.
 * @return string Trusted SVG markup (escaped attribute values only).
 */
function beplus_ai_image_alt_text_generator_icon( string $name, string $class = '', int $size = 18 ): string {
	$paths = beplus_ai_image_alt_text_generator_icon_paths();

	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}

	$classes = trim( 'beplus-icon ' . $class );

	return sprintf(
		'<svg class="%1$s" width="%2$d" height="%2$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%3$s</svg>',
		esc_attr( $classes ),
		$size,
		$paths[ $name ]
	);
}

/**
 * Base64 data URI of an icon, for the admin menu (`menu_icon`) argument.
 *
 * @param string $name  Icon identifier.
 * @param string $color Stroke color.
 * @return string Data URI, or empty string for an unknown icon.
 */
function beplus_ai_image_alt_text_generator_icon_data_uri( string $name, string $color = '#a7aaad' ): string {
	$paths = beplus_ai_image_alt_text_generator_icon_paths();

	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}

	$svg = sprintf(
		'<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="%1$s" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><g>%2$s</g></svg>',
		$color,
		$paths[ $name ]
	);

	return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}
