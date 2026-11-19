<?php
/**
 * ScanController — scan targets, rebuild table rows, and persist scan state.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage REST
 */

namespace BeplusAiImageAltTextGenerator\REST;

use BeplusAiImageAltTextGenerator\Engine\ContentDiscovery;
use BeplusAiImageAltTextGenerator\Engine\ContextEnricher;
use BeplusAiImageAltTextGenerator\Engine\Scanner;
use BeplusAiImageAltTextGenerator\Storage\BackupManager;
use BeplusAiImageAltTextGenerator\Storage\MetaWriter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ScanController extends \WP_REST_Controller {

	protected $namespace = 'beplus-ai-image-alt-text-generator/v1';
	protected $rest_base = 'scan';

	/**
	 * Max attachments stored in the per-user scan state.
	 */
	private const MAX_STATE_IDS = 20000;

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'scan_media' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/discover',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'discover' ),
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

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/rows',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'get_rows' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/state',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_state' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_state' ),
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
	 * Scan media library callback.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function scan_media( \WP_REST_Request $request ): \WP_REST_Response {
		$scope        = sanitize_key( $request->get_param( 'scope' ) ?: 'all_linked' );
		$missing_only = (bool) $request->get_param( 'missing_only' );

		$post_types = $request->get_param( 'post_types' );
		$taxonomies = $request->get_param( 'taxonomies' );

		$args = array(
			'post_types' => is_array( $post_types ) ? $post_types : array(),
			'taxonomies' => is_array( $taxonomies ) ? $taxonomies : array(),
		);

		$scan  = Scanner::scan( $scope, $missing_only, $args );
		$stats = $scan['stats'];
		$found = count( $scan['ids'] );

		$settings = beplus_ai_image_alt_text_generator_get_settings();
		$max_ids  = (int) ( $settings['max_scan_images'] ?? 500 );
		$max_ids  = $max_ids > 0 ? min( 500, $max_ids ) : 500;

		$ids = array_slice( $scan['ids'], 0, $max_ids );

		$items = array();
		foreach ( $ids as $attachment_id ) {
			$items[] = $this->build_row( $attachment_id );
		}

		return rest_ensure_response(
			array(
				'success'        => true,
				'scope'          => $scope,
				'missing_only'   => $missing_only,
				'total_targeted' => $stats['total_targeted'],
				'missing_alt'    => $stats['missing_alt'],
				'has_alt'        => $stats['has_alt'],
				'attachment_ids' => $ids,
				'items'          => $items,
				'found'          => $found,
				'truncated'      => $found > count( $ids ),
				'max_scan_images' => $max_ids,
				'discover'       => ContentDiscovery::should_discover( $scope ),
			)
		);
	}

	/**
	 * One chunk of content, builder-meta, or rendered-HTML discovery.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function discover( \WP_REST_Request $request ): \WP_REST_Response {
		$scope = sanitize_key( (string) ( $request->get_param( 'scope' ) ?: 'all_linked' ) );
		if ( ! in_array( $scope, Scanner::SCOPES, true ) ) {
			$scope = 'all_linked';
		}

		$phase = sanitize_key( (string) ( $request->get_param( 'phase' ) ?: 'discover' ) );
		if ( ! in_array( $phase, array( 'discover', 'crawl' ), true ) ) {
			$phase = 'discover';
		}

		$cursor = (string) $request->get_param( 'cursor' );
		if ( ! preg_match( '/^[a-z0-9:]*$/i', $cursor ) ) {
			$cursor = '';
		}

		$post_types = $request->get_param( 'post_types' );
		$taxonomies = $request->get_param( 'taxonomies' );
		$args       = array(
			'post_types' => is_array( $post_types ) ? $post_types : array(),
			'taxonomies' => is_array( $taxonomies ) ? $taxonomies : array(),
		);

		$step = ContentDiscovery::step(
			$phase,
			$cursor,
			ContentDiscovery::post_types_for_scope( $scope, $args ),
			ContentDiscovery::taxonomies_for_scope( $scope, $args ),
			(bool) $request->get_param( 'missing_only' ),
			2
		);

		return rest_ensure_response(
			array(
				'success'    => true,
				'phase'      => $phase,
				'ids'        => $step['ids'],
				'cursor'     => $step['cursor'],
				'done'       => $step['done'],
				'warning'    => $step['warning'],
				'unresolved' => $step['unresolved'],
				'label'      => $step['label'],
			)
		);
	}

	/**
	 * Delete alt text for the current scope. Hidden from production sites.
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

		$scope      = sanitize_key( (string) ( $request->get_param( 'scope' ) ?: 'all_media' ) );
		$post_types = $request->get_param( 'post_types' );
		$taxonomies = $request->get_param( 'taxonomies' );
		$scan       = Scanner::scan(
			$scope,
			false,
			array(
				'post_types' => is_array( $post_types ) ? $post_types : array(),
				'taxonomies' => is_array( $taxonomies ) ? $taxonomies : array(),
			)
		);
		$extra = $request->get_param( 'attachment_ids' );
		$extra = is_array( $extra ) ? array_map( 'absint', $extra ) : array();
		$ids   = array_slice(
			array_values( array_unique( array_merge( $scan['ids'], $extra ) ) ),
			0,
			self::MAX_STATE_IDS
		);

		if ( empty( $ids ) ) {
			return rest_ensure_response(
				array(
					'success' => true,
					'cleared' => 0,
				)
			);
		}

		$snapshot = BackupManager::create_snapshot( $ids, 'Alt text clear snapshot' );
		$cleared  = MetaWriter::delete_alt_text_bulk( $ids );
		delete_user_meta( get_current_user_id(), $this->get_state_key() );

		return rest_ensure_response(
			array(
				'success'   => true,
				'cleared'   => $cleared,
				'backup_id' => (string) ( $snapshot['backup_id'] ?? '' ),
			)
		);
	}

	/**
	 * Build rows for a set of attachment IDs (used when restoring a saved scan).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_rows( \WP_REST_Request $request ): \WP_REST_Response {
		$ids = $request->get_param( 'attachment_ids' );

		if ( ! is_array( $ids ) || empty( $ids ) ) {
			return rest_ensure_response( array( 'success' => false, 'items' => array() ) );
		}

		$ids   = array_slice( array_values( array_filter( array_map( 'absint', $ids ) ) ), 0, 500 );
		$items = array();

		foreach ( $ids as $attachment_id ) {
			$items[] = $this->build_row( $attachment_id );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'items'   => $items,
			)
		);
	}

	/**
	 * Load the current user's saved scan state.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_state(): \WP_REST_Response {
		$state = get_user_meta( get_current_user_id(), $this->get_state_key(), true );

		if ( ! is_array( $state ) ) {
			$state = array();
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'state'   => $state,
			)
		);
	}

	/**
	 * Persist the current scan state for the user.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_state( \WP_REST_Request $request ): \WP_REST_Response {
		$ids = $request->get_param( 'attachment_ids' );
		$ids = is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();

		$statuses = $request->get_param( 'statuses' );
		$statuses = is_array( $statuses ) ? $statuses : array();

		$clean_statuses = array();
		foreach ( $statuses as $id => $status ) {
			$id     = absint( $id );
			$status = sanitize_key( (string) $status );

			if ( $id > 0 && in_array( $status, array( 'pending', 'saved', 'error' ), true ) ) {
				$clean_statuses[ (string) $id ] = $status;
			}
		}

		$post_types = $request->get_param( 'post_types' );
		$taxonomies = $request->get_param( 'taxonomies' );
		$stats      = $request->get_param( 'stats' );
		$stats      = is_array( $stats ) ? $stats : array();

		$state = array(
			'updated'        => time(),
			'scope'          => sanitize_key( $request->get_param( 'scope' ) ?: 'all_linked' ),
			'missing_only'   => (bool) $request->get_param( 'missing_only' ),
			'post_types'     => is_array( $post_types ) ? array_values( array_map( 'sanitize_key', $post_types ) ) : array(),
			'taxonomies'     => is_array( $taxonomies ) ? array_values( array_map( 'sanitize_key', $taxonomies ) ) : array(),
			'stats'          => array(
				'total_targeted' => absint( $stats['total_targeted'] ?? 0 ),
				'missing_alt'    => absint( $stats['missing_alt'] ?? 0 ),
				'has_alt'        => absint( $stats['has_alt'] ?? 0 ),
			),
			'attachment_ids' => array_slice( $ids, 0, self::MAX_STATE_IDS ),
			'statuses'       => $clean_statuses,
			'discovery'      => $this->sanitize_discovery( $request->get_param( 'discovery' ) ),
		);

		update_user_meta( get_current_user_id(), $this->get_state_key(), $state );

		return rest_ensure_response(
			array(
				'success' => true,
				'saved'   => count( $state['attachment_ids'] ),
			)
		);
	}

	/**
	 * Per-user state meta key.
	 *
	 * @return string
	 */
	private function get_state_key(): string {
		return 'beplus_alt_text_scan_state';
	}

	/**
	 * Keep only the discovery cursor the UI needs to resume a long scan.
	 *
	 * @param mixed $discovery Raw payload.
	 * @return array<string, mixed>
	 */
	private function sanitize_discovery( $discovery ): array {
		if ( ! is_array( $discovery ) ) {
			$discovery = array();
		}

		$phase = sanitize_key( (string) ( $discovery['phase'] ?? '' ) );
		if ( ! in_array( $phase, array( 'discover', 'crawl', '' ), true ) ) {
			$phase = '';
		}

		$cursor = (string) ( $discovery['cursor'] ?? '' );
		if ( ! preg_match( '/^[a-z0-9:]*$/i', $cursor ) ) {
			$cursor = '';
		}

		return array(
			'active'     => ! empty( $discovery['active'] ),
			'phase'      => $phase,
			'cursor'     => $cursor,
			'rendered'   => ! empty( $discovery['rendered'] ),
			'unresolved' => absint( $discovery['unresolved'] ?? 0 ),
			'warning'    => sanitize_text_field( (string) ( $discovery['warning'] ?? '' ) ),
		);
	}

	/**
	 * Build the table row payload for one attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, mixed>
	 */
	private function build_row( int $attachment_id ): array {
		$context = ContextEnricher::enrich( $attachment_id );

		return array(
			'attachment_id' => $attachment_id,
			'thumb_url'     => (string) ( wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) ?: '' ),
			'title'         => (string) ( $context['product_title'] ?? get_the_title( $attachment_id ) ),
			'role'          => (string) ( $context['role'] ?? '' ),
			'filename'      => (string) ( $context['filename'] ?? '' ),
			'old_alt'       => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'status'        => 'pending',
		);
	}
}
