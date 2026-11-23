<?php
/**
 * BackupController — REST endpoints to rollback or delete backup snapshots.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage REST
 */

namespace BeplusAiImageAltTextGenerator\REST;

use BeplusAiImageAltTextGenerator\Storage\BackupManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BackupController extends \WP_REST_Controller {

	protected $namespace = 'beplus-ai-image-alt-text-generator/v1';
	protected $rest_base = 'backups';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/rollback',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rollback_backup' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/read',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'read_backup' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/delete',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'delete_backup' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Permissions check.
	 *
	 * @return bool
	 */
	public function permissions_check(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Rollback snapshot.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function rollback_backup( \WP_REST_Request $request ): \WP_REST_Response {
		$backup_id = sanitize_file_name( (string) $request->get_param( 'backup_id' ) );
		$result    = BackupManager::restore_backup( $backup_id );

		return rest_ensure_response( $result );
	}

	/**
	 * Read a snapshot's contents.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function read_backup( \WP_REST_Request $request ): \WP_REST_Response {
		$backup_id = sanitize_file_name( (string) $request->get_param( 'backup_id' ) );

		return rest_ensure_response( BackupManager::read_backup( $backup_id ) );
	}

	/**
	 * Delete snapshot.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function delete_backup( \WP_REST_Request $request ): \WP_REST_Response {
		$backup_id = sanitize_file_name( (string) $request->get_param( 'backup_id' ) );
		$deleted   = BackupManager::delete_backup( $backup_id );

		return rest_ensure_response( array( 'success' => $deleted ) );
	}
}
