<?php
/**
 * Plugin Name: Beplus AI Image Alt Text Generator
 * Plugin URI:  https://beplusthemes.com/
 * Description: AI-powered image alt text generator for WordPress and WooCommerce. Inspects product and media images using AI Vision (Gemini, OpenAI, Claude) to create accurate, SEO-optimized, accessibility-compliant alt texts.
 * Version:     1.0.0
 * Author:      Beplus
 * Author URI:  https://beplusthemes.com/
 * Text Domain: beplus-ai-image-alt-text-generator
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package BeplusAiImageAltTextGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_VERSION', '1.0.0' );
define( 'BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Autoloader: Composer if available, otherwise manual PSR-4 fallback.
$beplus_alt_text_autoload = BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'vendor/autoload.php';
if ( file_exists( $beplus_alt_text_autoload ) ) {
	require_once $beplus_alt_text_autoload;
} else {
	spl_autoload_register(
		function ( string $class_name ) {
			$prefix = 'BeplusAiImageAltTextGenerator\\';
			if ( strncmp( $class_name, $prefix, strlen( $prefix ) ) !== 0 ) {
				return;
			}

			$relative_class = substr( $class_name, strlen( $prefix ) );
			$file           = BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR
				. 'src/'
				. str_replace( '\\', '/', $relative_class )
				. '.php';

			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	);
}

// Procedural helpers and hooks.
require_once BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'includes/common.php';
require_once BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'includes/icons.php';
require_once BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'includes/hooks.php';

/**
 * Boot plugin singleton instance.
 *
 * @return \BeplusAiImageAltTextGenerator\Core\Plugin
 */
function beplus_ai_image_alt_text_generator_boot(): \BeplusAiImageAltTextGenerator\Core\Plugin {
	static $plugin = null;

	if ( null === $plugin ) {
		$plugin = new \BeplusAiImageAltTextGenerator\Core\Plugin();
		$plugin->boot();
	}

	return $plugin;
}

add_action( 'plugins_loaded', 'beplus_ai_image_alt_text_generator_init' );

/**
 * Load plugin textdomain.
 *
 * @return void
 */
function beplus_ai_image_alt_text_generator_load_textdomain(): void {
	load_plugin_textdomain(
		'beplus-ai-image-alt-text-generator',
		false,
		dirname( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_BASENAME ) . '/languages'
	);
}

add_action( 'init', 'beplus_ai_image_alt_text_generator_load_textdomain' );

/**
 * Init callback on plugins_loaded.
 *
 * @return void
 */
function beplus_ai_image_alt_text_generator_init(): void {
	beplus_ai_image_alt_text_generator_boot();
}

register_activation_hook( __FILE__, 'beplus_ai_image_alt_text_generator_activate' );

/**
 * Plugin activation hook.
 *
 * @return void
 */
function beplus_ai_image_alt_text_generator_activate(): void {
	if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			esc_html__( 'Beplus AI Image Alt Text Generator requires PHP 7.4 or higher.', 'beplus-ai-image-alt-text-generator' ),
			'Plugin Activation Error',
			array( 'back_link' => true )
		);
	}

	$plugin = new \BeplusAiImageAltTextGenerator\Core\Plugin();
	$plugin->activate();
}
