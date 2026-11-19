<?php
/**
 * Scanner — Discovers and filters target image attachments based on scope and alt-text state.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Engine
 */

namespace BeplusAiImageAltTextGenerator\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scanner {

	/**
	 * Supported scope identifiers.
	 */
	public const SCOPES = array( 'all_linked', 'wc_products', 'product_cats', 'pages', 'all_media', 'advanced', 'frontend' );

	/**
	 * Scan a scope once and return both statistics and the target attachment IDs.
	 *
	 * @param string               $scope        Scope identifier.
	 * @param bool                 $missing_only Whether the returned IDs should only include images without alt text.
	 * @param array<string, mixed> $args         Extra arguments (`post_types`, `taxonomies` for the advanced scope).
	 * @return array{stats: array{total_targeted: int, missing_alt: int, has_alt: int}, ids: array<int>}
	 */
	public static function scan( string $scope = 'all_linked', bool $missing_only = true, array $args = array() ): array {
		global $wpdb;

		$all_ids = self::query_attachment_ids( $scope, false, $args );
		$total   = count( $all_ids );

		if ( 0 === $total ) {
			return array(
				'stats' => array(
					'total_targeted' => 0,
					'missing_alt'    => 0,
					'has_alt'        => 0,
				),
				'ids'   => array(),
			);
		}

		$missing_ids = array();
		foreach ( array_chunk( $all_ids, 5000 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$with_alt     = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
					WHERE meta_key = '_wp_attachment_image_alt'
					AND TRIM(meta_value) != ''
					AND post_id IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					...$chunk
				)
			);

			$with_alt    = array_map( 'intval', $with_alt );
			$missing_ids = array_merge( $missing_ids, array_values( array_diff( $chunk, $with_alt ) ) );
		}

		$missing_count = count( $missing_ids );
		$has_count     = max( 0, $total - $missing_count );

		return array(
			'stats' => array(
				'total_targeted' => $missing_only ? $missing_count : $total,
				'missing_alt'    => $missing_count,
				'has_alt'        => $has_count,
			),
			'ids'   => $missing_only ? array_values( $missing_ids ) : array_values( $all_ids ),
		);
	}

	/**
	 * Get list of attachment IDs to process.
	 *
	 * @param string               $scope        Scope identifier.
	 * @param bool                 $missing_only Only images without alt text.
	 * @param int                  $limit        Limit (or -1 for all).
	 * @param int                  $offset       Offset.
	 * @param array<string, mixed> $args         Extra scope arguments.
	 * @return array<int> Attachment IDs.
	 */
	public static function get_attachment_ids( string $scope = 'all_linked', bool $missing_only = true, int $limit = -1, int $offset = 0, array $args = array() ): array {
		$scan = self::scan( $scope, $missing_only, $args );
		$ids  = $scan['ids'];

		if ( $limit > 0 ) {
			return array_slice( $ids, $offset, $limit );
		}

		return $ids;
	}

	/**
	 * Public post types that can own a featured image.
	 *
	 * @return array<string, string> key => label
	 */
	public static function get_scannable_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		$out   = array();

		foreach ( $types as $type ) {
			if ( in_array( $type->name, array( 'attachment', 'revision', 'nav_menu_item' ), true ) ) {
				continue;
			}
			$out[ $type->name ] = $type->labels->singular_name . ' (' . $type->name . ')';
		}

		asort( $out );

		return $out;
	}

	/**
	 * Public taxonomies that may store term thumbnails.
	 *
	 * @return array<string, string> key => label
	 */
	public static function get_scannable_taxonomies(): array {
		$taxes = get_taxonomies( array( 'public' => true ), 'objects' );
		$out   = array();

		foreach ( $taxes as $tax ) {
			if ( in_array( $tax->name, array( 'post_format', 'nav_menu', 'link_category' ), true ) ) {
				continue;
			}
			$out[ $tax->name ] = $tax->labels->singular_name . ' (' . $tax->name . ')';
		}

		asort( $out );

		return $out;
	}

	/**
	 * Run query for attachment IDs.
	 *
	 * @param string               $scope        Scope.
	 * @param bool                 $missing_only Missing alt text only.
	 * @param array<string, mixed> $args         Extra scope arguments.
	 * @return array<int>
	 */
	private static function query_attachment_ids( string $scope, bool $missing_only, array $args = array() ): array {
		global $wpdb;

		if ( ! in_array( $scope, self::SCOPES, true ) ) {
			$scope = 'all_linked';
		}

		$attachment_ids = array();

		// 1. Products images.
		if ( in_array( $scope, array( 'all_linked', 'wc_products' ), true ) ) {
			$attachment_ids = array_merge( $attachment_ids, self::ids_from_featured_images( self::with_product_variations( array( 'product' ) ) ) );
			$attachment_ids = array_merge( $attachment_ids, self::ids_from_galleries() );
			$attachment_ids = array_merge( $attachment_ids, self::ids_from_parent_posts( array( 'product' ) ) );
		}

		// 2. Product Categories images.
		if ( in_array( $scope, array( 'all_linked', 'product_cats' ), true ) ) {
			$attachment_ids = array_merge( $attachment_ids, self::ids_from_term_thumbnails( array( 'product_cat' ) ) );
		}

		// 3. Pages hero / featured images.
		if ( in_array( $scope, array( 'all_linked', 'pages' ), true ) ) {
			$attachment_ids = array_merge( $attachment_ids, self::ids_from_featured_images( array( 'page' ) ) );
			$attachment_ids = array_merge( $attachment_ids, self::ids_from_parent_posts( array( 'page' ) ) );
		}

		// 4. Advanced: user-picked post types and taxonomies.
		if ( 'advanced' === $scope ) {
			$post_types = self::sanitize_list( $args['post_types'] ?? array() );
			$taxonomies = self::sanitize_list( $args['taxonomies'] ?? array() );

			if ( $post_types ) {
				$attachment_ids = array_merge( $attachment_ids, self::ids_from_featured_images( self::with_product_variations( $post_types ) ) );
				$attachment_ids = array_merge( $attachment_ids, self::ids_from_parent_posts( $post_types ) );
				if ( in_array( 'product', $post_types, true ) ) {
					$attachment_ids = array_merge( $attachment_ids, self::ids_from_galleries() );
				}
			}

			if ( $taxonomies ) {
				$attachment_ids = array_merge( $attachment_ids, self::ids_from_term_thumbnails( $taxonomies ) );
			}
		}

		// 5. Front end: every public type, plus variation images when products exist.
		//    Content, builder meta and rendered HTML are added by ContentDiscovery.
		if ( 'frontend' === $scope ) {
			$post_types = array_keys( self::get_scannable_post_types() );
			$taxonomies = array_keys( self::get_scannable_taxonomies() );
			$attachment_ids = array_merge( $attachment_ids, self::ids_from_featured_images( self::with_product_variations( $post_types ) ) );
			$attachment_ids = array_merge( $attachment_ids, self::ids_from_parent_posts( $post_types ) );
			if ( in_array( 'product', $post_types, true ) ) {
				$attachment_ids = array_merge( $attachment_ids, self::ids_from_galleries() );
			}
			$attachment_ids = array_merge( $attachment_ids, self::ids_from_term_thumbnails( $taxonomies ) );
		}

		// 6. All Media library images.
		if ( 'all_media' === $scope ) {
			$all_images     = $wpdb->get_col(
				"SELECT ID FROM {$wpdb->posts}
				WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'"
			);
			$attachment_ids = array_map( 'intval', $all_images );
		}

		$attachment_ids = array_values( array_unique( array_filter( $attachment_ids ) ) );

		if ( empty( $attachment_ids ) ) {
			return array();
		}

		// Validate that these IDs are real image attachments (deleted IDs and
		// non-image attachments can appear in stale meta), and optionally keep
		// only those without alt text.
		$valid = array();
		foreach ( array_chunk( $attachment_ids, 5000 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$alt_clause   = $missing_only
				? "AND (pm.meta_value IS NULL OR TRIM(pm.meta_value) = '')"
				: '';

			$chunk_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT a.ID FROM {$wpdb->posts} a
					LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = a.ID AND pm.meta_key = '_wp_attachment_image_alt'
					WHERE a.ID IN ($placeholders)
					AND a.post_type = 'attachment'
					AND a.post_mime_type LIKE 'image/%%'
					$alt_clause", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					...$chunk
				)
			);

			$valid = array_merge( $valid, array_map( 'intval', $chunk_ids ) );
		}

		return array_values( array_unique( $valid ) );
	}

	/**
	 * Attachment IDs used as `_thumbnail_id` for the given post types.
	 *
	 * @param array<int, string> $post_types Post type names.
	 * @return array<int>
	 */
	private static function ids_from_featured_images( array $post_types ): array {
		global $wpdb;

		$post_types = self::sanitize_list( $post_types );
		if ( ! $post_types ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$ids          = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT CAST(pm.meta_value AS UNSIGNED) FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value > 0
				AND p.post_type IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				...$post_types
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Attachments whose direct parent is one of the given post types.
	 *
	 * @param array<int, string> $post_types Post type names.
	 * @return array<int>
	 */
	private static function ids_from_parent_posts( array $post_types ): array {
		global $wpdb;

		$post_types = self::sanitize_list( $post_types );
		if ( ! $post_types ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$ids          = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT a.ID FROM {$wpdb->posts} a
				INNER JOIN {$wpdb->posts} p ON p.ID = a.post_parent
				WHERE a.post_type = 'attachment' AND a.post_mime_type LIKE 'image/%%'
				AND p.post_type IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				...$post_types
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Attachment IDs stored in `_product_image_gallery`.
	 *
	 * @return array<int>
	 */
	private static function ids_from_galleries(): array {
		global $wpdb;

		$rows = $wpdb->get_col(
			"SELECT pm.meta_value FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = '_product_image_gallery' AND p.post_type = 'product' AND TRIM(pm.meta_value) != ''"
		);

		$ids = array();
		foreach ( $rows as $row ) {
			foreach ( explode( ',', (string) $row ) as $id ) {
				$id = absint( trim( $id ) );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}
		}

		return $ids;
	}

	/**
	 * Attachment IDs stored as term `thumbnail_id` for the given taxonomies.
	 *
	 * @param array<int, string> $taxonomies Taxonomy names.
	 * @return array<int>
	 */
	private static function ids_from_term_thumbnails( array $taxonomies ): array {
		global $wpdb;

		$taxonomies = self::sanitize_list( $taxonomies );
		if ( ! $taxonomies ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
		$ids          = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT CAST(tm.meta_value AS UNSIGNED) FROM {$wpdb->termmeta} tm
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
				WHERE tm.meta_key IN ('thumbnail_id', 'image_id') AND tm.meta_value > 0
				AND tt.taxonomy IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				...$taxonomies
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Include variation thumbnails when products are in scope.
	 *
	 * @param array<int, string> $post_types Post type names.
	 * @return array<int, string>
	 */
	private static function with_product_variations( array $post_types ): array {
		$post_types = self::sanitize_list( $post_types );
		if ( in_array( 'product', $post_types, true ) && post_type_exists( 'product_variation' ) ) {
			$post_types[] = 'product_variation';
		}

		return array_values( array_unique( $post_types ) );
	}

	/**
	 * Sanitize a list of slugs.
	 *
	 * @param mixed $list Raw list.
	 * @return array<int, string>
	 */
	private static function sanitize_list( $list ): array {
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
