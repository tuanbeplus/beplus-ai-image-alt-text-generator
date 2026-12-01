<?php
/**
 * MediaController — Paginated Media Library browsing for the generator table.
 *
 * Replaces the old scan endpoints. One request returns one page; nothing keeps a
 * library-wide ID list in memory or in user meta.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage REST
 */

namespace BeplusAiImageAltTextGenerator\REST;

use BeplusAiImageAltTextGenerator\Engine\MediaQuery;
use BeplusAiImageAltTextGenerator\Storage\BackupManager;
use BeplusAiImageAltTextGenerator\Storage\MetaWriter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paginated Media Library browsing and generation sweeps.
 */
class MediaController extends \WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'beplus-ai-image-alt-text-generator/v1';

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'media';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/query',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'query' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/ids',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'ids' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/snapshot',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'snapshot' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/clear-alt',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'clear_alt' ),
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
	 * One page of the media browser.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function query( \WP_REST_Request $request ): \WP_REST_Response {
		$filters  = MediaQuery::filters( (array) $request->get_params() );
		$per_page = MediaQuery::clamp_per_page( $request->get_param( 'per_page' ) );
		$page     = max( 1, absint( $request->get_param( 'page' ) ) );

		$with_stats = null === $request->get_param( 'with_stats' )
			|| rest_sanitize_boolean( $request->get_param( 'with_stats' ) );

		return rest_ensure_response(
			MediaQuery::page( $filters, $page, $per_page, $with_stats )
		);
	}

	/**
	 * Cursor page of attachment IDs for "Generate All".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function ids( \WP_REST_Request $request ): \WP_REST_Response {
		$filters = MediaQuery::filters( (array) $request->get_params() );
		$limit   = MediaQuery::clamp_per_page( $request->get_param( 'limit' ) );

		// The cursor is a keyset in the table's own sort order, so "Generate All"
		// walks the list from the top row down instead of by internal ID.
		$raw    = $request->get_param( 'cursor' );
		$cursor = array();

		if ( is_array( $raw ) ) {
			$cursor = array(
				'value' => isset( $raw['value'] ) ? sanitize_text_field( (string) $raw['value'] ) : '',
				'id'    => isset( $raw['id'] ) ? absint( $raw['id'] ) : 0,
			);
		}

		$result = MediaQuery::ids( $filters, $cursor, $limit );

		return rest_ensure_response(
			array(
				'success' => true,
				'ids'     => $result['ids'],
				'cursor'  => $result['cursor'],
				'done'    => $result['done'],
			)
		);
	}

	/**
	 * Snapshot every image matching the current filter, in one file.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function snapshot( \WP_REST_Request $request ): \WP_REST_Response {
		$filters = MediaQuery::filters( (array) $request->get_params() );
		$ids     = MediaQuery::sweep_ids( $filters, MediaQuery::MAX_SWEEP );

		if ( empty( $ids ) ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'error'   => __( 'No images matched this filter, so there was nothing to back up.', 'beplus-ai-image-alt-text-generator' ),
				)
			);
		}

		$snapshot = BackupManager::create_snapshot( $ids, 'Alt text generation snapshot' );

		return rest_ensure_response(
			array(
				'success'   => ! empty( $snapshot['success'] ),
				'backup_id' => (string) ( $snapshot['backup_id'] ?? '' ),
				'count'     => (int) ( $snapshot['count'] ?? 0 ),
				'error'     => (string) ( $snapshot['error'] ?? '' ),
			)
		);
	}

	/**
	 * Delete alt text for every image matching the filter. Non-production only.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function clear_alt( \WP_REST_Request $request ) {
		if ( function_exists( 'wp_get_environment_type' ) && 'production' === wp_get_environment_type() ) {
			return new \WP_Error(
				'beplus_alt_clear_blocked',
				__( 'Clearing alt text is disabled on production sites.', 'beplus-ai-image-alt-text-generator' ),
				array( 'status' => 403 )
			);
		}

		$filters = MediaQuery::filters( (array) $request->get_params() );
		$ids     = MediaQuery::sweep_ids( $filters, MediaQuery::MAX_SWEEP );

		if ( empty( $ids ) ) {
			return rest_ensure_response(
				array(
					'success' => true,
					'cleared' => 0,
				)
			);
		}

		$snapshot = BackupManager::create_snapshot( $ids, 'Alt text clear snapshot' );

		// D-004: clearing alt text is not undoable without a snapshot.
		if ( empty( $snapshot['success'] ) ) {
			return rest_ensure_response(
				array(
					'success'    => false,
					'cleared'    => 0,
					'error_kind' => 'backup',
					/* translators: %s: error returned while writing the snapshot */
					'error'      => sprintf( __( 'Could not back up the current alt text, so nothing was cleared. %s', 'beplus-ai-image-alt-text-generator' ), (string) ( $snapshot['error'] ?? '' ) ),
				)
			);
		}

		$cleared = MetaWriter::delete_alt_text_bulk( $ids );

		return rest_ensure_response(
			array(
				'success'   => true,
				'cleared'   => $cleared,
				'backup_id' => (string) ( $snapshot['backup_id'] ?? '' ),
			)
		);
	}
}
