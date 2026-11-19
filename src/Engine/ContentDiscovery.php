<?php
/**
 * ContentDiscovery — Find attachment IDs stored outside featured-image meta.
 *
 * Layered on purpose, and not tied to one builder or one site:
 * 1. Post content / excerpt (Gutenberg, classic, shortcodes, raw URLs).
 * 2. Post meta blobs that contain an uploads URL (Elementor, Bricks, ACF URL
 *    fields, and anything else that persists the file URL).
 * 3. ACF-style field references (sibling meta `field_*` + an attachment ID),
 *    including galleries serialized as quoted IDs.
 * 4. Term descriptions and term meta.
 * 5. Rendered HTML, requested by the caller one small batch at a time.
 *
 * Each call does a bounded chunk so a large live site cannot exhaust a single
 * PHP request. The cursor names the next chunk.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Engine
 */

namespace BeplusAiImageAltTextGenerator\Engine;

use BeplusAiImageAltTextGenerator\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ContentDiscovery {

	/**
	 * Sub-phases of the database pass, in order.
	 */
	private const DISCOVER_CHAIN = array( 'content', 'meta', 'acf', 'tacf', 'tdesc', 'tmeta' );

	/**
	 * Post statuses whose stored content can reference an image.
	 */
	private const STORED_STATUSES = array( 'publish', 'private', 'future', 'draft' );

	/**
	 * Whether this scope should run the database discovery pass.
	 *
	 * @param string $scope Scope identifier.
	 * @return bool
	 */
	public static function should_discover( string $scope ): bool {
		return 'all_media' !== $scope;
	}

	/**
	 * Public post types whose content/meta should be read for a scope.
	 *
	 * @param string               $scope Scope.
	 * @param array<string, mixed> $args  `post_types` for the advanced scope.
	 * @return array<int, string>
	 */
	public static function post_types_for_scope( string $scope, array $args = array() ): array {
		if ( 'all_media' === $scope ) {
			return array();
		}

		if ( 'wc_products' === $scope ) {
			return post_type_exists( 'product' ) ? array( 'product' ) : array();
		}

		if ( 'pages' === $scope ) {
			return array( 'page' );
		}

		if ( 'product_cats' === $scope ) {
			return array();
		}

		if ( 'advanced' === $scope ) {
			return self::sanitize_slugs( $args['post_types'] ?? array() );
		}

		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		return array_values( $types );
	}

	/**
	 * Taxonomies whose terms may store images for a scope.
	 *
	 * @param string               $scope Scope.
	 * @param array<string, mixed> $args  `taxonomies` for the advanced scope.
	 * @return array<int, string>
	 */
	public static function taxonomies_for_scope( string $scope, array $args = array() ): array {
		if ( in_array( $scope, array( 'all_media', 'wc_products', 'pages' ), true ) ) {
			return array();
		}

		if ( 'product_cats' === $scope ) {
			return taxonomy_exists( 'product_cat' ) ? array( 'product_cat' ) : array();
		}

		if ( 'advanced' === $scope ) {
			return self::sanitize_slugs( $args['taxonomies'] ?? array() );
		}

		return array_values( get_taxonomies( array( 'public' => true ), 'names' ) );
	}

	/**
	 * Template / library post types that are not public but are rendered.
	 *
	 * Any show_ui type is included, minus core bookkeeping types. This covers
	 * FSE templates and builder libraries without naming a builder.
	 *
	 * @param array<int, string> $post_types Scope post types.
	 * @return array<int, string>
	 */
	public static function content_post_types( array $post_types ): array {
		$exclude = array(
			'attachment',
			'revision',
			'nav_menu_item',
			'custom_css',
			'customize_changeset',
			'oembed_cache',
			'user_request',
			'wp_navigation',
			'wp_global_styles',
			'wp_font_family',
			'wp_font_face',
			'shop_order',
			'shop_order_placehold',
			'shop_coupon',
			'scheduled-action',
			'acf-field',
			'acf-field-group',
		);

		$out = self::sanitize_slugs( $post_types );
		if ( empty( $out ) ) {
			return array();
		}

		// Non-public libraries (builder templates, FSE parts) render into the
		// requested content, so they are always included. Public types stay
		// limited to what the caller asked for.
		$ui  = get_post_types( array( 'public' => false, 'show_ui' => true ), 'names' );
		$out = array_merge( $out, array_diff( array_values( $ui ), $exclude ) );

		foreach ( array( 'wp_block', 'wp_template', 'wp_template_part' ) as $extra ) {
			if ( post_type_exists( $extra ) ) {
				$out[] = $extra;
			}
		}

		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * Run one bounded chunk.
	 *
	 * `discover` walks content, meta and field references. `crawl` fetches a
	 * few public URLs and reads the HTML the front end actually sends.
	 *
	 * @param string             $phase        `discover` or `crawl`.
	 * @param string             $cursor       Opaque cursor from the previous chunk.
	 * @param array<int, string> $post_types   Scope post types.
	 * @param array<int, string> $taxonomies   Scope taxonomies.
	 * @param bool               $missing_only Drop attachments that already have alt text.
	 * @param int                $crawl_batch  URLs to fetch in one crawl chunk.
	 * @return array{ids: array<int, int>, cursor: string, done: bool, warning: string, unresolved: int, label: string}
	 */
	public static function step( string $phase, string $cursor, array $post_types, array $taxonomies, bool $missing_only, int $crawl_batch = 2 ): array {
		$post_types = self::sanitize_slugs( $post_types );
		$taxonomies = self::sanitize_slugs( $taxonomies );

		if ( 'crawl' === $phase ) {
			// `all_media` has no stored-content scope; when it asks for rendered
			// HTML, crawl every public URL so the library can be narrowed to what
			// the front end actually prints.
			if ( empty( $post_types ) && empty( $taxonomies ) ) {
				$public     = get_post_types( array( 'public' => true ), 'names' );
				unset( $public['attachment'] );
				$post_types = array_values( $public );
				$taxonomies = array_values( get_taxonomies( array( 'public' => true ), 'names' ) );
			}

			return self::step_crawl( $cursor, $post_types, $taxonomies, $missing_only, max( 1, min( 8, $crawl_batch ) ) );
		}

		return self::step_discover( $cursor, $post_types, $taxonomies, $missing_only );
	}

	/**
	 * Walk the database sub-phases.
	 *
	 * @param string             $cursor       Cursor.
	 * @param array<int, string> $post_types   Post types.
	 * @param array<int, string> $taxonomies   Taxonomies.
	 * @param bool               $missing_only Missing alt only.
	 * @return array{ids: array<int, int>, cursor: string, done: bool, warning: string, unresolved: int, label: string}
	 */
	private static function step_discover( string $cursor, array $post_types, array $taxonomies, bool $missing_only ): array {
		$parsed = self::parse_cursor( $cursor, 'content' );
		$guard  = 0;

		while ( $guard < 8 ) {
			++$guard;
			$sub = $parsed['sub'];

			if ( ! in_array( $sub, self::DISCOVER_CHAIN, true ) ) {
				return self::result( array(), '', true, '', 0, '' );
			}

			if ( self::subphase_skipped( $sub, $post_types, $taxonomies ) ) {
				$next = self::next_subphase( $sub );
				if ( null === $next ) {
					return self::result( array(), '', true, '', 0, '' );
				}
				$parsed = array( 'sub' => $next, 'pos' => 0 );
				continue;
			}

			$chunk = self::run_subphase( $sub, $parsed['pos'], $post_types, $taxonomies, $missing_only );
			if ( ! $chunk['sub_done'] ) {
				return self::result(
					$chunk['ids'],
					$sub . ':' . $chunk['pos'],
					false,
					'',
					$chunk['unresolved'],
					self::label_for( $sub )
				);
			}

			$next = self::next_subphase( $sub );
			if ( null === $next ) {
				return self::result( $chunk['ids'], '', true, '', $chunk['unresolved'], self::label_for( $sub ) );
			}

			if ( $chunk['ids'] || $chunk['unresolved'] ) {
				return self::result(
					$chunk['ids'],
					$next . ':0',
					false,
					'',
					$chunk['unresolved'],
					self::label_for( $next )
				);
			}

			$parsed = array( 'sub' => $next, 'pos' => 0 );
		}

		return self::result( array(), $parsed['sub'] . ':' . $parsed['pos'], false, '', 0, self::label_for( $parsed['sub'] ) );
	}

	/**
	 * Whether a sub-phase has nothing to read for this scope.
	 *
	 * @param string             $sub        Sub-phase.
	 * @param array<int, string> $post_types Post types.
	 * @param array<int, string> $taxonomies Taxonomies.
	 * @return bool
	 */
	private static function subphase_skipped( string $sub, array $post_types, array $taxonomies ): bool {
		if ( in_array( $sub, array( 'content', 'meta', 'acf' ), true ) ) {
			return empty( self::content_post_types( $post_types ) );
		}

		return empty( $taxonomies );
	}

	/**
	 * Dispatch one sub-phase chunk.
	 *
	 * @param string             $sub          Sub-phase.
	 * @param int                $pos          Cursor position.
	 * @param array<int, string> $post_types   Post types.
	 * @param array<int, string> $taxonomies   Taxonomies.
	 * @param bool               $missing_only Missing alt only.
	 * @return array{ids: array<int, int>, pos: int, sub_done: bool, unresolved: int}
	 */
	private static function run_subphase( string $sub, int $pos, array $post_types, array $taxonomies, bool $missing_only ): array {
		$stored = self::content_post_types( $post_types );

		switch ( $sub ) {
			case 'content':
				return self::step_content( $pos, $stored, $missing_only );
			case 'meta':
				return self::step_meta( $pos, $stored, $missing_only );
			case 'acf':
				return self::step_acf_posts( $pos, $stored, $missing_only );
			case 'tacf':
				return self::step_acf_terms( $pos, $taxonomies, $missing_only );
			case 'tdesc':
				return self::step_term_descriptions( $pos, $taxonomies, $missing_only );
			case 'tmeta':
				return self::step_term_meta( $pos, $taxonomies, $missing_only );
		}

		return array(
			'ids'        => array(),
			'pos'        => $pos,
			'sub_done'   => true,
			'unresolved' => 0,
		);
	}

	/**
	 * Read a window of post content and excerpts.
	 *
	 * @param int                $pos          Last scanned post ID.
	 * @param array<int, string> $post_types   Scope post types.
	 * @param bool               $missing_only Missing alt only.
	 * @return array{ids: array<int, int>, pos: int, sub_done: bool, unresolved: int}
	 */
	private static function step_content( int $pos, array $post_types, bool $missing_only ): array {
		global $wpdb;

		$types = self::sanitize_slugs( $post_types );
		$max   = self::max_id( $wpdb->posts, 'ID' );
		if ( empty( $types ) || $pos >= $max ) {
			return self::sub_result( array(), $pos, true, 0 );
		}

		$end          = $pos + 200;
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$status_in    = implode( ',', array_fill( 0, count( self::STORED_STATUSES ), '%s' ) );
		$like_sql     = self::like_sql( array( 'post_content', 'post_excerpt' ) );
		$params       = array_merge( array( $pos, $end ), $types, self::STORED_STATUSES, $like_sql['params'] );

		$sql = "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts}
			WHERE ID > %d AND ID <= %d
			AND post_type IN ($placeholders)
			AND post_status IN ($status_in)
			AND ({$like_sql['sql']})
			ORDER BY ID ASC
			LIMIT 8";

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = is_array( $rows ) ? $rows : array();

		$found      = array();
		$unresolved = 0;
		foreach ( $rows as $row ) {
			$parsed     = self::analyze_blob( (string) $row->post_content . "\n" . (string) $row->post_excerpt );
			$found      = array_merge( $found, $parsed['ids'] );
			$unresolved += $parsed['unresolved'];
		}

		$next = count( $rows ) >= 8 ? (int) end( $rows )->ID : $end;

		return self::sub_result( $found, $next, $next >= $max && count( $rows ) < 8, $unresolved, $missing_only );
	}

	/**
	 * Read a window of post meta for uploads URLs.
	 *
	 * @param int                $pos          Last scanned meta_id.
	 * @param array<int, string> $post_types   Scope post types.
	 * @param bool               $missing_only Missing alt only.
	 * @return array{ids: array<int, int>, pos: int, sub_done: bool, unresolved: int}
	 */
	private static function step_meta( int $pos, array $post_types, bool $missing_only ): array {
		global $wpdb;

		if ( empty( $post_types ) || $pos >= self::max_id( $wpdb->postmeta, 'meta_id' ) ) {
			return self::sub_result( array(), $pos, true, 0 );
		}

		$end          = $pos + 600;
		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$status_in    = implode( ',', array_fill( 0, count( self::STORED_STATUSES ), '%s' ) );
		$like_sql     = self::like_sql( array( 'pm.meta_value' ) );
		$params       = array_merge( array( $pos, $end ), $post_types, self::STORED_STATUSES, $like_sql['params'] );

		$sql = "SELECT pm.meta_id, pm.meta_value FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_id > %d AND pm.meta_id <= %d
			AND p.post_type IN ($placeholders)
			AND p.post_status IN ($status_in)
			AND pm.meta_key NOT IN ('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes')
			AND ({$like_sql['sql']})
			ORDER BY pm.meta_id ASC
			LIMIT 12";

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = is_array( $rows ) ? $rows : array();

		$found      = array();
		$unresolved = 0;
		$last       = $end;
		foreach ( $rows as $row ) {
			$parsed     = self::analyze_blob( (string) $row->meta_value );
			$found      = array_merge( $found, $parsed['ids'] );
			$unresolved += $parsed['unresolved'];
			$last       = (int) $row->meta_id;
		}

		$next = count( $rows ) >= 12 ? $last : $end;
		$max  = self::max_id( $wpdb->postmeta, 'meta_id' );

		return self::sub_result( $found, $next, $next >= $max && count( $rows ) < 12, $unresolved, $missing_only );
	}

	/**
	 * ACF-style post fields: a `field_*` reference beside a value.
	 *
	 * @param int                $pos          Last scanned reference meta_id.
	 * @param array<int, string> $post_types   Scope post types.
	 * @param bool               $missing_only Missing alt only.
	 * @return array{ids: array<int, int>, pos: int, sub_done: bool, unresolved: int}
	 */
	private static function step_acf_posts( int $pos, array $post_types, bool $missing_only ): array {
		global $wpdb;

		if ( empty( $post_types ) ) {
			return self::sub_result( array(), $pos, true, 0 );
		}

		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$status_in    = implode( ',', array_fill( 0, count( self::STORED_STATUSES ), '%s' ) );
		$params       = array_merge(
			array( $pos, $wpdb->esc_like( 'field_' ) . '%', $wpdb->esc_like( '_' ) . '%' ),
			$post_types,
			self::STORED_STATUSES
		);

		$sql = "SELECT pm.meta_id, pm.post_id, pm.meta_key FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_id > %d
			AND pm.meta_value LIKE %s
			AND pm.meta_key LIKE %s
			AND p.post_type IN ($placeholders)
			AND p.post_status IN ($status_in)
			ORDER BY pm.meta_id ASC
			LIMIT 40";

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = is_array( $rows ) ? $rows : array();

		$ids = self::ids_from_acf_siblings( $rows, $wpdb->postmeta, 'post_id' );
		$next = $rows ? (int) end( $rows )->meta_id : $pos;

		return self::sub_result( $ids, $next, count( $rows ) < 40, 0, $missing_only );
	}

	/**
	 * ACF-style term fields.
	 *
	 * @param int                $pos          Last scanned term meta_id.
	 * @param array<int, string> $taxonomies   Taxonomies.
	 * @param bool               $missing_only Missing alt only.
	 * @return array{ids: array<int, int>, pos: int, sub_done: bool, unresolved: int}
	 */
	private static function step_acf_terms( int $pos, array $taxonomies, bool $missing_only ): array {
		global $wpdb;

		if ( empty( $taxonomies ) ) {
			return self::sub_result( array(), $pos, true, 0 );
		}

		$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
		$params       = array_merge(
			array( $pos, $wpdb->esc_like( 'field_' ) . '%', $wpdb->esc_like( '_' ) . '%' ),
			$taxonomies
		);

		$sql = "SELECT tm.meta_id, tm.term_id, tm.meta_key FROM {$wpdb->termmeta} tm
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
			WHERE tm.meta_id > %d
			AND tm.meta_value LIKE %s
			AND tm.meta_key LIKE %s
			AND tt.taxonomy IN ($placeholders)
			ORDER BY tm.meta_id ASC
			LIMIT 40";

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = is_array( $rows ) ? $rows : array();

		$ids  = self::ids_from_acf_siblings( $rows, $wpdb->termmeta, 'term_id' );
		$next = $rows ? (int) end( $rows )->meta_id : $pos;

		return self::sub_result( $ids, $next, count( $rows ) < 40, 0, $missing_only );
	}

	/**
	 * Images embedded in term descriptions.
	 *
	 * @param int                $pos          Last scanned term_taxonomy_id.
	 * @param array<int, string> $taxonomies   Taxonomies.
	 * @param bool               $missing_only Missing alt only.
	 * @return array{ids: array<int, int>, pos: int, sub_done: bool, unresolved: int}
	 */
	private static function step_term_descriptions( int $pos, array $taxonomies, bool $missing_only ): array {
		global $wpdb;

		if ( empty( $taxonomies ) ) {
			return self::sub_result( array(), $pos, true, 0 );
		}

		$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
		$like_sql     = self::like_sql( array( 'description' ) );
		$params       = array_merge( array( $pos ), $taxonomies, $like_sql['params'] );

		$sql = "SELECT term_taxonomy_id, description FROM {$wpdb->term_taxonomy}
			WHERE term_taxonomy_id > %d
			AND taxonomy IN ($placeholders)
			AND ({$like_sql['sql']})
			ORDER BY term_taxonomy_id ASC
			LIMIT 20";

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = is_array( $rows ) ? $rows : array();

		$found      = array();
		$unresolved = 0;
		foreach ( $rows as $row ) {
			$parsed     = self::analyze_blob( (string) $row->description );
			$found      = array_merge( $found, $parsed['ids'] );
			$unresolved += $parsed['unresolved'];
		}

		$next = $rows ? (int) end( $rows )->term_taxonomy_id : $pos;

		return self::sub_result( $found, $next, count( $rows ) < 20, $unresolved, $missing_only );
	}

	/**
	 * Term meta that stores an uploads URL.
	 *
	 * @param int                $pos          Last scanned term meta_id.
	 * @param array<int, string> $taxonomies   Taxonomies.
	 * @param bool               $missing_only Missing alt only.
	 * @return array{ids: array<int, int>, pos: int, sub_done: bool, unresolved: int}
	 */
	private static function step_term_meta( int $pos, array $taxonomies, bool $missing_only ): array {
		global $wpdb;

		if ( empty( $taxonomies ) || $pos >= self::max_id( $wpdb->termmeta, 'meta_id' ) ) {
			return self::sub_result( array(), $pos, true, 0 );
		}

		$end          = $pos + 400;
		$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
		$like_sql     = self::like_sql( array( 'tm.meta_value' ) );
		$params       = array_merge( array( $pos, $end ), $taxonomies, $like_sql['params'] );

		$sql = "SELECT tm.meta_id, tm.meta_value FROM {$wpdb->termmeta} tm
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
			WHERE tm.meta_id > %d AND tm.meta_id <= %d
			AND tt.taxonomy IN ($placeholders)
			AND tm.meta_key NOT IN ('thumbnail_id', 'image_id')
			AND ({$like_sql['sql']})
			ORDER BY tm.meta_id ASC
			LIMIT 20";

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = is_array( $rows ) ? $rows : array();

		$found      = array();
		$unresolved = 0;
		foreach ( $rows as $row ) {
			$parsed     = self::analyze_blob( (string) $row->meta_value );
			$found      = array_merge( $found, $parsed['ids'] );
			$unresolved += $parsed['unresolved'];
		}

		$next = count( $rows ) >= 20 && $rows ? (int) end( $rows )->meta_id : $end;
		$max  = self::max_id( $wpdb->termmeta, 'meta_id' );

		return self::sub_result( $found, $next, $next >= $max && count( $rows ) < 20, $unresolved, $missing_only );
	}

	/**
	 * Fetch a few public URLs and read the HTML they render.
	 *
	 * Cursor: `home`, `post:{id}`, `term:{term_taxonomy_id}`.
	 *
	 * @param string             $cursor       Cursor.
	 * @param array<int, string> $post_types   Post types.
	 * @param array<int, string> $taxonomies   Taxonomies.
	 * @param bool               $missing_only Missing alt only.
	 * @param int                $batch        URLs per chunk.
	 * @return array{ids: array<int, int>, cursor: string, done: bool, warning: string, unresolved: int, label: string}
	 */
	private static function step_crawl( string $cursor, array $post_types, array $taxonomies, bool $missing_only, int $batch ): array {
		if ( '' === $cursor ) {
			$cursor = 'home';
		}

		$urls = array();
		$next = '';

		if ( 'home' === $cursor ) {
			$urls = self::entry_urls();
			$next = 'post:0';
		} elseif ( 0 === strpos( $cursor, 'post:' ) ) {
			$batch_posts = self::next_singular_urls( (int) substr( $cursor, 5 ), $post_types, $batch );
			$urls        = $batch_posts['urls'];
			$next        = $batch_posts['done'] ? 'term:0' : 'post:' . $batch_posts['pos'];
		} elseif ( 0 === strpos( $cursor, 'term:' ) ) {
			$archives = self::crawl_taxonomies( $taxonomies );
			$batch_terms = self::next_term_urls( (int) substr( $cursor, 5 ), $archives, $batch );
			$urls        = $batch_terms['urls'];
			$next        = $batch_terms['done'] ? '' : 'term:' . $batch_terms['pos'];
		} else {
			return self::result( array(), '', true, '', 0, '' );
		}

		$urls = array_values( array_unique( array_filter( $urls ) ) );
		if ( empty( $urls ) && '' === $next ) {
			return self::result( array(), '', true, '', 0, self::label_for( 'crawl' ) );
		}

		$found      = array();
		$unresolved = 0;
		$attempts   = 0;
		$blocked    = 0;

		foreach ( $urls as $url ) {
			++$attempts;
			$fetched = self::fetch_html( $url );
			if ( ! $fetched['ok'] ) {
				if ( $fetched['connect_error'] ) {
					++$blocked;
				}
				continue;
			}

			$parsed     = self::analyze_blob( $fetched['html'] );
			$found      = array_merge( $found, $parsed['ids'] );
			$unresolved += $parsed['unresolved'];
		}

		$warning = '';
		$done    = '' === $next;
		if ( $attempts > 0 && $blocked === $attempts ) {
			$warning = __( 'This server could not fetch its own pages, so rendered HTML was skipped. Content and builder data already found are kept. A host firewall, HTTP authentication, or a maintenance plugin usually causes this.', 'beplus-ai-image-alt-text-generator' );
			$done    = true;
			$next    = '';
			Logger::log( 'scan', 'Rendered HTML scan stopped: loopback fetch failed.', array( 'cursor' => $cursor ) );
		}

		$found = self::finalize_ids( $found, $missing_only );

		return self::result( $found, $next, $done, $warning, $unresolved, self::label_for( 'crawl' ) );
	}

	/**
	 * Homepage, posts page and shop page.
	 *
	 * @return array<int, string>
	 */
	private static function entry_urls(): array {
		$urls = array( home_url( '/' ) );

		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page > 0 ) {
			$link = get_permalink( $posts_page );
			if ( is_string( $link ) && '' !== $link ) {
				$urls[] = $link;
			}
		}

		if ( function_exists( 'wc_get_page_id' ) ) {
			$shop = (int) wc_get_page_id( 'shop' );
			if ( $shop > 0 ) {
				$link = get_permalink( $shop );
				if ( is_string( $link ) && '' !== $link ) {
					$urls[] = $link;
				}
			}
		}

		return $urls;
	}

	/**
	 * Next published singular permalinks.
	 *
	 * @param int                $after      Last post ID.
	 * @param array<int, string> $post_types Post types.
	 * @param int                $batch      How many.
	 * @return array{urls: array<int, string>, pos: int, done: bool}
	 */
	private static function next_singular_urls( int $after, array $post_types, int $batch ): array {
		$types = array_values(
			array_filter(
				$post_types,
				function ( $type ) {
					$obj = get_post_type_object( $type );
					return $obj && $obj->public;
				}
			)
		);

		if ( empty( $types ) ) {
			return array(
				'urls' => array(),
				'pos'  => $after,
				'done' => true,
			);
		}

		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$params       = array_merge( array( $after ), $types, array( $batch ) );
		$found_ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				WHERE ID > %d AND post_status = 'publish' AND post_type IN ($placeholders)
				ORDER BY ID ASC
				LIMIT %d",
				$params
			)
		);

		$urls = array();
		$pos  = $after;
		foreach ( array_map( 'intval', (array) $found_ids ) as $id ) {
			$pos  = $id;
			$link = get_permalink( $id );
			if ( is_string( $link ) && '' !== $link ) {
				$urls[] = $link;
			}
		}

		return array(
			'urls' => $urls,
			'pos'  => $pos,
			'done' => count( (array) $found_ids ) < $batch,
		);
	}

	/**
	 * Hierarchical taxonomies, plus any the user explicitly selected.
	 *
	 * Flat tags mostly repeat images already found on singular URLs.
	 *
	 * @param array<int, string> $taxonomies Taxonomies.
	 * @return array<int, string>
	 */
	private static function crawl_taxonomies( array $taxonomies ): array {
		$out = array();
		foreach ( $taxonomies as $taxonomy ) {
			$obj = get_taxonomy( $taxonomy );
			if ( $obj && $obj->public ) {
				$out[] = $taxonomy;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Next term-archive URLs.
	 *
	 * @param int                $after      Last term_taxonomy_id.
	 * @param array<int, string> $taxonomies Taxonomies.
	 * @param int                $batch      How many.
	 * @return array{urls: array<int, string>, pos: int, done: bool}
	 */
	private static function next_term_urls( int $after, array $taxonomies, int $batch ): array {
		global $wpdb;

		if ( empty( $taxonomies ) ) {
			return array(
				'urls' => array(),
				'pos'  => $after,
				'done' => true,
			);
		}

		$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
		$params       = array_merge( array( $after ), $taxonomies, array( $batch ) );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT term_taxonomy_id, term_id, taxonomy FROM {$wpdb->term_taxonomy}
				WHERE term_taxonomy_id > %d AND taxonomy IN ($placeholders) AND count > 0
				ORDER BY term_taxonomy_id ASC
				LIMIT %d",
				$params
			)
		);

		$urls = array();
		$pos  = $after;
		foreach ( (array) $rows as $row ) {
			$pos  = (int) $row->term_taxonomy_id;
			$link = get_term_link( (int) $row->term_id, (string) $row->taxonomy );
			if ( ! is_wp_error( $link ) && is_string( $link ) ) {
				$urls[] = $link;
			}
		}

		return array(
			'urls' => $urls,
			'pos'  => $pos,
			'done' => count( (array) $rows ) < $batch,
		);
	}

	/**
	 * Fetch one public URL from this server.
	 *
	 * @param string $url URL.
	 * @return array{ok: bool, connect_error: bool, html: string}
	 */
	private static function fetch_html( string $url ): array {
		$sslverify = ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type();
		$response  = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 3,
				'sslverify'   => $sslverify,
				'user-agent'  => 'BeplusAltTextScanner/' . ( defined( 'BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_VERSION' ) ? BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_VERSION : '1' ) . '; ' . home_url( '/' ),
				'headers'     => array(
					'Accept' => 'text/html',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'            => false,
				'connect_error' => true,
				'html'          => '',
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$html = (string) wp_remote_retrieve_body( $response );

		return array(
			'ok'            => $code >= 200 && $code < 400 && '' !== $html,
			'connect_error' => false,
			'html'          => $html,
		);
	}

	/**
	 * Attachment IDs referenced by a blob, plus unresolved library-looking URLs.
	 *
	 * @param string $blob Markup, JSON or shortcode text.
	 * @return array{ids: array<int, int>, unresolved: int}
	 */
	private static function analyze_blob( string $blob ): array {
		$ids = array();

		if ( preg_match_all( '/wp-image-(\d+)/', $blob, $matches ) ) {
			foreach ( $matches[1] as $id ) {
				$ids[] = (int) $id;
			}
		}

		if ( preg_match_all( '/<!--\s+wp:(?:image|gallery|cover|media-text)\s+(\{.*?\})\s+/s', $blob, $blocks ) ) {
			foreach ( $blocks[1] as $json ) {
				$data = json_decode( $json, true );
				if ( ! is_array( $data ) ) {
					continue;
				}
				if ( ! empty( $data['id'] ) ) {
					$ids[] = (int) $data['id'];
				}
				if ( ! empty( $data['ids'] ) && is_array( $data['ids'] ) ) {
					foreach ( $data['ids'] as $id ) {
						$ids[] = (int) $id;
					}
				}
			}
		}

		if ( preg_match_all( '/\[gallery\b[^\]]*?\bids=(["\'])([0-9,\s]+)\1/i', $blob, $galleries ) ) {
			foreach ( $galleries[2] as $list ) {
				foreach ( explode( ',', $list ) as $id ) {
					$id = (int) trim( $id );
					if ( $id > 0 ) {
						$ids[] = $id;
					}
				}
			}
		}

		if ( preg_match_all( '/\b(?:image_id|img_id|attachment_id|attach_id|media_id)=(["\'])(\d+)\1/i', $blob, $attrs ) ) {
			foreach ( $attrs[2] as $id ) {
				$ids[] = (int) $id;
			}
		}

		if ( preg_match_all( '/\[[a-z0-9_-]*image[a-z0-9_-]*\b[^\]]*?\bimage=(["\'])(\d+)\1/i', $blob, $shortcodes ) ) {
			foreach ( $shortcodes[2] as $id ) {
				$ids[] = (int) $id;
			}
		}

		$unresolved = 0;
		foreach ( AttachmentResolver::extract_urls( $blob ) as $url ) {
			$id = AttachmentResolver::resolve( $url );
			if ( $id > 0 ) {
				$ids[] = $id;
				continue;
			}
			if ( AttachmentResolver::is_library_candidate( $url ) ) {
				++$unresolved;
			}
		}

		return array(
			'ids'        => AttachmentResolver::filter_image_ids( $ids ),
			'unresolved' => $unresolved,
		);
	}

	/**
	 * Read sibling values for ACF field references and keep image IDs.
	 *
	 * @param array<int, object> $rows     Reference rows with meta_id, owner id, meta_key.
	 * @param string             $table    postmeta or termmeta.
	 * @param string             $owner_id Column holding the owner (`post_id` or `term_id`).
	 * @return array<int, int>
	 */
	private static function ids_from_acf_siblings( array $rows, string $table, string $owner_id ): array {
		global $wpdb;

		$pairs = array();
		foreach ( $rows as $row ) {
			$key = (string) $row->meta_key;
			if ( 0 !== strpos( $key, '_' ) ) {
				continue;
			}
			$sibling = substr( $key, 1 );
			if ( '' === $sibling || 0 === strpos( $sibling, '_' ) ) {
				continue;
			}
			$pairs[] = array(
				'owner' => (int) $row->{$owner_id},
				'key'   => $sibling,
			);
		}

		if ( empty( $pairs ) ) {
			return array();
		}

		$clauses = array();
		$params  = array();
		foreach ( $pairs as $pair ) {
			$clauses[] = "($owner_id = %d AND meta_key = %s)";
			$params[]  = $pair['owner'];
			$params[]  = $pair['key'];
		}

		$sql    = "SELECT meta_value FROM {$table} WHERE " . implode( ' OR ', $clauses );
		$values = $wpdb->get_col( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$ids    = array();

		foreach ( (array) $values as $value ) {
			$ids = array_merge( $ids, self::ids_in_field_value( (string) $value ) );
		}

		return AttachmentResolver::filter_image_ids( $ids );
	}

	/**
	 * IDs stored as a plain number, a serialized list, or a JSON list.
	 *
	 * @param string $value Field value.
	 * @return array<int, int>
	 */
	private static function ids_in_field_value( string $value ): array {
		$value = trim( $value );
		if ( '' === $value ) {
			return array();
		}

		if ( preg_match( '/^\d+$/', $value ) ) {
			return array( (int) $value );
		}

		if ( ! preg_match( '/^(a:\d+:|\[|\{)/', $value ) ) {
			return array();
		}

		$ids = array();
		if ( preg_match_all( '/"(\d+)"/', $value, $matches ) ) {
			foreach ( $matches[1] as $id ) {
				$ids[] = (int) $id;
			}
		}

		return $ids;
	}

	/**
	 * LIKE fragments for image-ish blobs. Values are escaped, not interpolated.
	 *
	 * @param array<int, string> $columns Column names already known to be safe.
	 * @return array{sql: string, params: array<int, string>}
	 */
	private static function like_sql( array $columns ): array {
		global $wpdb;

		$needles = array( 'uploads/', 'uploads\\/', '.jpg', '.jpeg', '.png', '.gif', '.webp', '.avif', 'wp-image-', '[gallery' );
		$sql     = array();
		$params  = array();

		foreach ( $columns as $column ) {
			foreach ( $needles as $needle ) {
				$sql[]    = $column . ' LIKE %s';
				$params[] = '%' . $wpdb->esc_like( $needle ) . '%';
			}
		}

		return array(
			'sql'    => implode( ' OR ', $sql ),
			'params' => $params,
		);
	}

	/**
	 * Finish a sub-phase chunk.
	 *
	 * @param array<int, int> $ids          Candidate IDs.
	 * @param int             $pos          Next position.
	 * @param bool            $sub_done     Sub-phase finished.
	 * @param int             $unresolved   Unresolved URLs.
	 * @param bool            $missing_only Filter to missing alt. Default false for internal skips.
	 * @return array{ids: array<int, int>, pos: int, sub_done: bool, unresolved: int}
	 */
	private static function sub_result( array $ids, int $pos, bool $sub_done, int $unresolved, bool $missing_only = false ): array {
		return array(
			'ids'        => self::finalize_ids( $ids, $missing_only ),
			'pos'        => $pos,
			'sub_done'   => $sub_done,
			'unresolved' => $unresolved,
		);
	}

	/**
	 * Drop utility images, non-images, and (optionally) images that have alt.
	 *
	 * @param array<int, mixed> $ids          Candidate IDs.
	 * @param bool              $missing_only Missing alt only.
	 * @return array<int, int>
	 */
	private static function finalize_ids( array $ids, bool $missing_only ): array {
		$ids = array_values( array_diff( AttachmentResolver::filter_image_ids( $ids ), AttachmentResolver::utility_ids() ) );

		if ( ! $missing_only || empty( $ids ) ) {
			return $ids;
		}

		global $wpdb;

		$keep = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$with_alt     = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
					WHERE meta_key = '_wp_attachment_image_alt'
					AND TRIM(meta_value) != ''
					AND post_id IN ($placeholders)",
					$chunk
				)
			);
			$with_alt = array_map( 'intval', (array) $with_alt );
			$keep     = array_merge( $keep, array_values( array_diff( $chunk, $with_alt ) ) );
		}

		return array_values( array_unique( array_map( 'intval', $keep ) ) );
	}

	/**
	 * Standard step payload.
	 *
	 * @param array<int, int> $ids        IDs.
	 * @param string          $cursor     Next cursor.
	 * @param bool            $done       Finished.
	 * @param string          $warning    Human-readable warning.
	 * @param int             $unresolved Unresolved URL count.
	 * @param string          $label      Progress label.
	 * @return array{ids: array<int, int>, cursor: string, done: bool, warning: string, unresolved: int, label: string}
	 */
	private static function result( array $ids, string $cursor, bool $done, string $warning, int $unresolved, string $label ): array {
		return array(
			'ids'        => array_values( array_unique( array_map( 'intval', $ids ) ) ),
			'cursor'     => $cursor,
			'done'       => $done,
			'warning'    => $warning,
			'unresolved' => $unresolved,
			'label'      => $label,
		);
	}

	/**
	 * Progress label for a sub-phase.
	 *
	 * @param string $sub Sub-phase.
	 * @return string
	 */
	private static function label_for( string $sub ): string {
		switch ( $sub ) {
			case 'content':
				return __( 'Reading page content…', 'beplus-ai-image-alt-text-generator' );
			case 'meta':
				return __( 'Reading builder and custom field data…', 'beplus-ai-image-alt-text-generator' );
			case 'acf':
			case 'tacf':
				return __( 'Reading image fields…', 'beplus-ai-image-alt-text-generator' );
			case 'tdesc':
			case 'tmeta':
				return __( 'Reading categories and terms…', 'beplus-ai-image-alt-text-generator' );
			case 'crawl':
				return __( 'Reading rendered pages…', 'beplus-ai-image-alt-text-generator' );
		}

		return __( 'Scanning…', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * Next database sub-phase.
	 *
	 * @param string $sub Current sub-phase.
	 * @return string|null
	 */
	private static function next_subphase( string $sub ): ?string {
		$index = array_search( $sub, self::DISCOVER_CHAIN, true );
		if ( false === $index ) {
			return null;
		}

		$next = $index + 1;

		return isset( self::DISCOVER_CHAIN[ $next ] ) ? self::DISCOVER_CHAIN[ $next ] : null;
	}

	/**
	 * Split `sub:pos`.
	 *
	 * @param string $cursor Cursor.
	 * @param string $fallback Sub-phase when the cursor is empty.
	 * @return array{sub: string, pos: int}
	 */
	private static function parse_cursor( string $cursor, string $fallback ): array {
		if ( '' === $cursor ) {
			return array(
				'sub' => $fallback,
				'pos' => 0,
			);
		}

		$parts = explode( ':', $cursor, 2 );
		$sub   = sanitize_key( $parts[0] );
		$pos   = isset( $parts[1] ) ? absint( $parts[1] ) : 0;

		if ( ! in_array( $sub, self::DISCOVER_CHAIN, true ) ) {
			$sub = $fallback;
			$pos = 0;
		}

		return array(
			'sub' => $sub,
			'pos' => $pos,
		);
	}

	/**
	 * Highest ID in a column, cached for this request.
	 *
	 * @param string $table  Trusted table name.
	 * @param string $column Trusted column name.
	 * @return int
	 */
	private static function max_id( string $table, string $column ): int {
		static $cache = array();

		$key = $table . '.' . $column;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		global $wpdb;
		$cache[ $key ] = (int) $wpdb->get_var( "SELECT MAX({$column}) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $cache[ $key ];
	}

	/**
	 * Sanitize a list of slugs.
	 *
	 * @param mixed $list Raw list.
	 * @return array<int, string>
	 */
	private static function sanitize_slugs( $list ): array {
		if ( ! is_array( $list ) ) {
			return array();
		}

		$out = array();
		foreach ( $list as $item ) {
			$item = sanitize_key( (string) $item );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}

		return array_values( array_unique( $out ) );
	}
}
