<?php
/**
 * AdminMenu — Registers admin menus and submenus.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Admin
 */

namespace BeplusAiImageAltTextGenerator\Admin;

use BeplusAiImageAltTextGenerator\Core\AbstractModule;
use BeplusAiImageAltTextGenerator\Settings\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the top-level "Beplus Alt Text" menu and its two submenus.
 */
class AdminMenu extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
	}

	/**
	 * Register menu items.
	 *
	 * @return void
	 */
	public function register_menus(): void {
		// Top-level menu.
		add_menu_page(
			__( 'Beplus Alt Text', 'beplus-ai-image-alt-text-generator' ),
			__( 'Beplus Alt Text', 'beplus-ai-image-alt-text-generator' ),
			'manage_options',
			'beplus-ai-image-alt-text-generator',
			array( $this, 'render_bulk_generator' ),
			beplus_ai_image_alt_text_generator_menu_icon( 'image' ),
			58
		);

		// Submenu 1: Alt Bulk Generator (default).
		add_submenu_page(
			'beplus-ai-image-alt-text-generator',
			__( 'Alt Bulk Generator', 'beplus-ai-image-alt-text-generator' ),
			__( 'Alt Bulk Generator', 'beplus-ai-image-alt-text-generator' ),
			'manage_options',
			'beplus-ai-image-alt-text-generator',
			array( $this, 'render_bulk_generator' )
		);

		// Submenu 2: Settings.
		$settings_registry = $this->container->get( SettingsRegistry::class );
		add_submenu_page(
			'beplus-ai-image-alt-text-generator',
			__( 'Settings & Rules', 'beplus-ai-image-alt-text-generator' ),
			__( 'Settings & Rules', 'beplus-ai-image-alt-text-generator' ),
			'manage_options',
			'beplus-ai-image-alt-text-generator-settings',
			array( $settings_registry, 'render_settings_page' )
		);
	}

	/**
	 * Render bulk generator page.
	 *
	 * @return void
	 */
	public function render_bulk_generator(): void {
		$page = $this->container->get( BulkGeneratorPage::class );
		if ( $page instanceof BulkGeneratorPage ) {
			$page->render();
		}
	}
}
