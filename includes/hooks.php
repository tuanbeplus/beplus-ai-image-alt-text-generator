<?php
/**
 * Global hooks and plugin action links.
 *
 * @package BeplusAiImageAltTextGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'plugin_action_links_' . BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_BASENAME, 'beplus_ai_image_alt_text_generator_action_links' );

/**
 * Add settings and bulk generator links to plugins page row.
 *
 * @param array<string, string> $links Default plugin links.
 * @return array<string, string>
 */
function beplus_ai_image_alt_text_generator_action_links( array $links ): array {
	$settings_url  = admin_url( 'admin.php?page=beplus-ai-image-alt-text-generator-settings' );
	$generator_url = admin_url( 'admin.php?page=beplus-ai-image-alt-text-generator' );

	$custom_links = array(
		sprintf( '<a href="%s" style="font-weight:600;color:#2271b1;">%s</a>', esc_url( $generator_url ), esc_html__( 'Bulk Generator', 'beplus-ai-image-alt-text-generator' ) ),
		sprintf( '<a href="%s">%s</a>', esc_url( $settings_url ), esc_html__( 'Settings', 'beplus-ai-image-alt-text-generator' ) ),
	);

	return array_merge( $custom_links, $links );
}
