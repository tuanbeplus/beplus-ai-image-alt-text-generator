<?php
/**
 * Plugin bootstrap class.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Core
 */

namespace BeplusAiImageAltTextGenerator\Core;

use BeplusAiImageAltTextGenerator\Settings\SettingsRegistry;
use BeplusAiImageAltTextGenerator\Providers\ProviderRegistry;
use BeplusAiImageAltTextGenerator\Admin\AdminMenu;
use BeplusAiImageAltTextGenerator\Admin\BulkGeneratorPage;
use BeplusAiImageAltTextGenerator\Admin\MediaLibraryIntegration;
use BeplusAiImageAltTextGenerator\REST\MediaController;
use BeplusAiImageAltTextGenerator\REST\BatchController;
use BeplusAiImageAltTextGenerator\REST\BackupController;
use BeplusAiImageAltTextGenerator\REST\TestConnectionController;
use BeplusAiImageAltTextGenerator\REST\ModelController;
use BeplusAiImageAltTextGenerator\REST\LogController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	/**
	 * DI Container.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->container = new Container();
	}

	/**
	 * Get the DI container.
	 *
	 * @return Container
	 */
	public function get_container(): Container {
		return $this->container;
	}

	/**
	 * Boot the plugin.
	 *
	 * @return void
	 */
	public function boot(): void {
		$this->register_core_services();
		$this->register_services_from_filter();
		$this->boot_registered_modules();

		add_action( 'rest_api_init', array( $this, 'init_rest_controllers' ) );

		$this->cleanup_legacy_background_queue();
		$this->migrate_legacy_settings();
	}

	/**
	 * Copy the retired scan settings into their replacements, once.
	 *
	 * @return void
	 */
	private function migrate_legacy_settings(): void {
		$stored = get_option( SettingsRegistry::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$dirty  = false;

		// Presets were renamed: `vintage` became `ecommerce`, and `ecommerce` became
		// the site-neutral `general` now that the e-commerce formula is its own,
		// more specific preset (D-040). Existing installs keep a working formula.
		if ( isset( $stored['prompt_preset'] ) ) {
			if ( 'vintage' === $stored['prompt_preset'] ) {
				$stored['prompt_preset'] = 'ecommerce';
				$dirty                   = true;
			}
		}

		if ( ! get_option( 'beplus_alt_text_settings_migrated' ) ) {
			if ( ! array_key_exists( 'images_per_page', $stored ) && isset( $stored['max_scan_images'] ) ) {
				$legacy = absint( $stored['max_scan_images'] );

				if ( $legacy > 0 ) {
					$stored['images_per_page'] = min( 500, $legacy );
					$dirty                     = true;
				}
			}

			// Scope-based scanning is gone; drop the select value so a stale
			// `default_scope` cannot be rendered anywhere.
			if ( isset( $stored['default_scope'] ) || isset( $stored['max_scan_images'] ) ) {
				unset( $stored['default_scope'], $stored['max_scan_images'] );
				$dirty = true;
			}

			update_option( 'beplus_alt_text_settings_migrated', 1, false );
		}

		if ( $dirty ) {
			update_option( SettingsRegistry::OPTION_KEY, $stored );
			beplus_ai_image_alt_text_generator_reset_settings_cache();
		}
	}

	/**
	 * Remove the WP-Cron queue left behind by the earlier background release.
	 *
	 * @return void
	 */
	private function cleanup_legacy_background_queue(): void {
		if ( get_option( 'beplus_alt_text_legacy_queue_cleaned' ) ) {
			return;
		}

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'beplus_alt_text_background_tick', array(), 'beplus-alt-text' );
		}

		wp_clear_scheduled_hook( 'beplus_alt_text_background_tick' );
		delete_option( 'beplus_alt_text_background_job' );
		delete_transient( 'beplus_alt_text_queue_tick' );
		update_option( 'beplus_alt_text_legacy_queue_cleaned', 1, false );
	}

	/**
	 * Register services into DI container.
	 *
	 * @return void
	 */
	private function register_core_services(): void {
		$this->container->set( SettingsRegistry::class, function ( Container $c ) {
			return new SettingsRegistry( $c );
		} );

		$this->container->set( AssetLoader::class, function ( Container $c ) {
			return new AssetLoader( $c );
		} );

		$this->container->set( ProviderRegistry::class, function ( Container $c ) {
			return new ProviderRegistry( $c );
		} );

		$this->container->set( AdminMenu::class, function ( Container $c ) {
			return new AdminMenu( $c );
		} );

		$this->container->set( BulkGeneratorPage::class, function ( Container $c ) {
			return new BulkGeneratorPage( $c );
		} );

		$this->container->set( MediaLibraryIntegration::class, function ( Container $c ) {
			return new MediaLibraryIntegration( $c );
		} );
	}

	/**
	 * Allow third-party extensions to register custom services via filter.
	 *
	 * @return void
	 */
	private function register_services_from_filter(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		$services = apply_filters( HookManager::SERVICES, array() );
		if ( is_array( $services ) && ! empty( $services ) ) {
			$this->container->register( $services );
		}
	}

	/**
	 * Instantiate and call register() on all registered modules.
	 *
	 * @return void
	 */
	private function boot_registered_modules(): void {
		$modules = array(
			SettingsRegistry::class,
			AssetLoader::class,
			ProviderRegistry::class,
			AdminMenu::class,
			BulkGeneratorPage::class,
			MediaLibraryIntegration::class,
		);

		foreach ( $modules as $module_class ) {
			if ( $this->container->has( $module_class ) ) {
				$module = $this->container->get( $module_class );
				if ( $module instanceof AbstractModule ) {
					$module->register();
				}
			}
		}
	}

	/**
	 * Initialize REST API controllers.
	 *
	 * @return void
	 */
	public function init_rest_controllers(): void {
		$media_controller = new MediaController();
		$media_controller->register_routes();

		$batch_controller = new BatchController();
		$batch_controller->register_routes();

		$backup_controller = new BackupController();
		$backup_controller->register_routes();

		$test_controller = new TestConnectionController();
		$test_controller->register_routes();

		$model_controller = new ModelController();
		$model_controller->register_routes();

		$site_controller = new \BeplusAiImageAltTextGenerator\REST\SiteProfileController();
		$site_controller->register_routes();

		$log_controller = new LogController();
		$log_controller->register_routes();
	}

	/**
	 * Plugin activation actions.
	 *
	 * @return void
	 */
	public function activate(): void {
		if ( false === get_option( SettingsRegistry::OPTION_KEY ) ) {
			add_option( SettingsRegistry::OPTION_KEY, SettingsRegistry::get_defaults(), '', 'yes' );
		}
	}
}
