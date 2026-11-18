<?php
/**
 * AbstractModule base class for all modules.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Core
 */

namespace BeplusAiImageAltTextGenerator\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class AbstractModule {

	/**
	 * Service container.
	 *
	 * @var Container
	 */
	protected Container $container;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	protected string $version;

	/**
	 * Plugin directory path.
	 *
	 * @var string
	 */
	protected string $plugin_dir;

	/**
	 * Plugin URL.
	 *
	 * @var string
	 */
	protected string $plugin_url;

	/**
	 * Constructor.
	 *
	 * @param Container $container DI container.
	 */
	public function __construct( Container $container ) {
		$this->container  = $container;
		$this->version    = BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_VERSION;
		$this->plugin_dir = BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR;
		$this->plugin_url = BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_URL;
	}

	/**
	 * Register hooks, listeners, and filters.
	 *
	 * @return void
	 */
	abstract public function register(): void;
}
