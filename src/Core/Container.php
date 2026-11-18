<?php
/**
 * Lightweight PSR-11 style dependency injection container.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Core
 */

namespace BeplusAiImageAltTextGenerator\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Container {

	/**
	 * Service definitions.
	 *
	 * @var array<string, mixed>
	 */
	private array $definitions = array();

	/**
	 * Resolved singleton instances.
	 *
	 * @var array<string, object>
	 */
	private array $instances = array();

	/**
	 * Register a service definition.
	 *
	 * @param string $id Service identifier or class name.
	 * @param mixed  $value Factory closure, instance, or class name.
	 * @return void
	 */
	public function set( string $id, $value ): void {
		$this->definitions[ $id ] = $value;
	}

	/**
	 * Check if a service is registered or already resolved.
	 *
	 * @param string $id Service identifier.
	 * @return bool
	 */
	public function has( string $id ): bool {
		return isset( $this->instances[ $id ] ) || isset( $this->definitions[ $id ] );
	}

	/**
	 * Get service instance.
	 *
	 * @param string $id Service identifier.
	 * @return object
	 * @throws \InvalidArgumentException When service is not registered.
	 */
	public function get( string $id ): object {
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->definitions[ $id ] ) ) {
			throw new \InvalidArgumentException( sprintf( 'Service %s is not registered.', esc_html( $id ) ) );
		}

		$def = $this->definitions[ $id ];
		if ( is_callable( $def ) ) {
			$instance = $def( $this );
		} elseif ( is_object( $def ) ) {
			$instance = $def;
		} else {
			$instance = new $def( $this );
		}

		$this->instances[ $id ] = $instance;
		return $instance;
	}

	/**
	 * Bulk register definitions.
	 *
	 * @param array<string, mixed> $services Services map.
	 * @return void
	 */
	public function register( array $services ): void {
		foreach ( $services as $id => $service ) {
			$this->set( $id, $service );
		}
	}
}
