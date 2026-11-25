<?php
/**
 * ContextEnricher — Resolves associated WooCommerce and WordPress content context for an image.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Engine
 */

namespace BeplusAiImageAltTextGenerator\Engine;

use BeplusAiImageAltTextGenerator\Core\HookManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the product / category / page / media context a prompt is built from.
 *
 * `bulk_hints()` is the batched version used by the media table (three queries for
 * a whole page); `enrich()` is the full version used per image during generation.
 */
class ContextEnricher {

	// Every query below joins postmeta/termmeta in ways WP_Query cannot express
	// (D-031). Arguments are bound with $wpdb->prepare(); the cache notices are
	// accepted because these rows are read once per page render/attachment.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

	/**
	 * Enrich context for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, mixed> Context dictionary.
	 */
	public static function enrich( int $attachment_id ): array {
		$attachment = get_post( $attachment_id );
		if ( ! $attachment ) {
			return array(
				'attachment_id' => $attachment_id,
				'target_type'   => 'unknown',
				'title'         => '',
				'categories'    => '',
				'role'          => 'Media Library Image',
				'filename'      => '',
			);
		}

		$filename = basename( (string) get_attached_file( $attachment_id ) );

		// 1. Check if linked to a WooCommerce Product.
		$wc_context = self::resolve_product_context( $attachment_id, $attachment );
		if ( ! empty( $wc_context ) ) {
			$wc_context['filename'] = $filename;
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
			return apply_filters( HookManager::CONTEXT, $wc_context, $attachment_id );
		}

		// 2. Check if linked to a Product Category (Category Hub Card / Banner).
		$cat_context = self::resolve_category_context( $attachment_id );
		if ( ! empty( $cat_context ) ) {
			$cat_context['filename'] = $filename;
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
			return apply_filters( HookManager::CONTEXT, $cat_context, $attachment_id );
		}

		// 3. Check if linked to a WordPress Page.
		$page_context = self::resolve_page_context( $attachment_id, $attachment );
		if ( ! empty( $page_context ) ) {
			$page_context['filename'] = $filename;
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
			return apply_filters( HookManager::CONTEXT, $page_context, $attachment_id );
		}

		// 4. Default / General Post or Media Library image.
		$default_context = self::resolve_general_context( $attachment_id, $attachment, $filename );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		return apply_filters( HookManager::CONTEXT, $default_context, $attachment_id );
	}

	/**
	 * Cheap, batched context labels for a page of attachments.
	 *
	 * Used by the generator table, where one row must not cost several queries.
	 * It resolves featured images, term thumbnails and parent posts in three
	 * queries for the whole page; gallery-only images fall back to a media label.
	 * `enrich()` stays the authoritative resolver because the prompt needs the
	 * full attribute text.
	 *
	 * @param array<int> $attachment_ids Attachment IDs.
	 * @return array<int, array{target_type: string, title: string, role: string}>
	 */
	public static function bulk_hints( array $attachment_ids ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $attachment_ids ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$hints       = array();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// 1. Featured images (`_thumbnail_id`) of any post type.
		$featured = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT CAST(pm.meta_value AS UNSIGNED) AS attachment_id, p.ID AS parent_id, p.post_type, p.post_title
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_thumbnail_id'
				AND CAST(pm.meta_value AS UNSIGNED) IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a generated list of %d, matched by the spread args.
				...$ids
			)
		);

		foreach ( $featured as $row ) {
			$attachment_id = (int) $row->attachment_id;
			if ( isset( $hints[ $attachment_id ] ) ) {
				continue;
			}

			$type  = (string) $row->post_type;
			$roles = array(
				'product'           => 'Featured Image (Main Product View)',
				'page'              => 'Page Hero / Featured Image',
				'product_variation' => 'Variation Image',
			);

			$hints[ $attachment_id ] = array(
				'target_type' => $type,
				'title'       => (string) $row->post_title,
				'role'        => $roles[ $type ] ?? ucfirst( $type ) . ' Featured Image',
			);
		}

		// 2. Term thumbnails (category banners).
		$terms = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT CAST(tm.meta_value AS UNSIGNED) AS attachment_id, t.term_id, t.name, tt.taxonomy
				FROM {$wpdb->termmeta} tm
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
				INNER JOIN {$wpdb->terms} t ON t.term_id = tm.term_id
				WHERE tm.meta_key IN ('thumbnail_id', 'image_id')
				AND CAST(tm.meta_value AS UNSIGNED) IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a generated list of %d, matched by the spread args.
				...$ids
			)
		);

		foreach ( $terms as $row ) {
			$attachment_id = (int) $row->attachment_id;
			if ( isset( $hints[ $attachment_id ] ) ) {
				continue;
			}

			$hints[ $attachment_id ] = array(
				'target_type' => 'product_cat' === (string) $row->taxonomy ? 'product_cat' : (string) $row->taxonomy,
				'title'       => (string) $row->name,
				'role'        => 'Category Hub / Banner Card',
			);
		}

		// 3. Attachments attached to a post.
		$parents = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.ID AS attachment_id, p.ID AS parent_id, p.post_type, p.post_title
				FROM {$wpdb->posts} a
				INNER JOIN {$wpdb->posts} p ON p.ID = a.post_parent
				WHERE a.ID IN ($placeholders) AND a.post_parent > 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a generated list of %d, matched by the spread args.
				...$ids
			)
		);

		foreach ( $parents as $row ) {
			$attachment_id = (int) $row->attachment_id;
			if ( isset( $hints[ $attachment_id ] ) ) {
				continue;
			}

			$hints[ $attachment_id ] = array(
				'target_type' => (string) $row->post_type,
				'title'       => (string) $row->post_title,
				'role'        => 'Attached Media',
			);
		}

		return $hints;
	}

	/**
	 * Resolve WooCommerce product context.
	 *
	 * @param int      $attachment_id Attachment ID.
	 * @param \WP_Post $attachment    Attachment post object.
	 * @return array<string, mixed>|null
	 */
	private static function resolve_product_context( int $attachment_id, \WP_Post $attachment ): ?array {
		global $wpdb;

		$product_id = 0;
		$role       = 'Product Image';

		// A. Check if featured image of a product (_thumbnail_id).
		$found_product = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value = %d AND p.post_type = 'product'
				LIMIT 1",
				$attachment_id
			)
		);

		if ( $found_product ) {
			$product_id = (int) $found_product;
			$role       = 'Featured Image (Main Product View)';
		}

		// B. Check if in product gallery (_product_image_gallery).
		if ( ! $product_id ) {
			$gallery_product = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE pm.meta_key = '_product_image_gallery'
					AND (pm.meta_value = %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s)
					AND p.post_type = 'product'
					LIMIT 1",
					(string) $attachment_id,
					$attachment_id . ',%',
					'%,' . $attachment_id,
					'%,' . $attachment_id . ',%'
				)
			);

			if ( $gallery_product ) {
				$product_id = (int) $gallery_product->post_id;
				$ids = array_map( 'trim', explode( ',', $gallery_product->meta_value ) );
				$pos = array_search( (string) $attachment_id, $ids, true );
				$idx = false !== $pos ? ( $pos + 1 ) : 1;
				$role = sprintf( 'Gallery Image #%d', $idx );
			}
		}

		// C. Check direct post_parent if it is a product.
		if ( ! $product_id && $attachment->post_parent > 0 ) {
			$parent = get_post( $attachment->post_parent );
			if ( $parent && 'product' === $parent->post_type ) {
				$product_id = $parent->ID;
				$role       = 'Product Image';
			}
		}

		if ( ! $product_id ) {
			return null;
		}

		$product_title = get_the_title( $product_id );

		// Fetch category terms (e.g. Clubs -> Premier League -> Liverpool).
		$cats = array();
		$terms = get_the_terms( $product_id, 'product_cat' );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$cats[] = $term->name;
			}
		}

		// Fetch product attributes if available.
		$attributes_text = '';
		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				$attrs = array();
				foreach ( $product->get_attributes() as $attribute ) {
					if ( is_object( $attribute ) && method_exists( $attribute, 'get_name' ) ) {
						$attr_name  = wc_attribute_label( $attribute->get_name(), $product );
						$attr_value = $product->get_attribute( $attribute->get_name() );
						if ( ! empty( $attr_value ) ) {
							$attrs[] = sprintf( '%s: %s', $attr_name, $attr_value );
						}
					}
				}
				$attributes_text = implode( ', ', $attrs );
			}
		}

		return array(
			'attachment_id' => $attachment_id,
			'target_type'   => 'product',
			'parent_id'     => $product_id,
			'product_title' => $product_title,
			'categories'    => implode( ' > ', $cats ),
			'attributes'    => $attributes_text,
			'role'          => $role,
		);
	}

	/**
	 * Resolve Product Category thumbnail context.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, mixed>|null
	 */
	private static function resolve_category_context( int $attachment_id ): ?array {
		global $wpdb;

		$term_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT term_id FROM {$wpdb->termmeta}
				WHERE meta_key = 'thumbnail_id' AND meta_value = %d
				LIMIT 1",
				$attachment_id
			)
		);

		if ( ! $term_id ) {
			return null;
		}

		$term = get_term( (int) $term_id, 'product_cat' );
		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}

		$parent_name = '';
		if ( $term->parent > 0 ) {
			$parent = get_term( $term->parent, 'product_cat' );
			if ( $parent && ! is_wp_error( $parent ) ) {
				$parent_name = $parent->name;
			}
		}

		return array(
			'attachment_id' => $attachment_id,
			'target_type'   => 'product_cat',
			'parent_id'     => (int) $term_id,
			'product_title' => $term->name,
			'categories'    => ! empty( $parent_name ) ? sprintf( '%s > %s', $parent_name, $term->name ) : $term->name,
			'attributes'    => '',
			'role'          => 'Product Category Hub / Banner Card',
		);
	}

	/**
	 * Resolve WordPress Page hero/featured image context.
	 *
	 * @param int      $attachment_id Attachment ID.
	 * @param \WP_Post $attachment    Attachment post.
	 * @return array<string, mixed>|null
	 */
	private static function resolve_page_context( int $attachment_id, \WP_Post $attachment ): ?array {
		global $wpdb;

		$page_id = 0;

		$found_page = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value = %d AND p.post_type = 'page'
				LIMIT 1",
				$attachment_id
			)
		);

		if ( $found_page ) {
			$page_id = (int) $found_page;
		} elseif ( $attachment->post_parent > 0 ) {
			$parent = get_post( $attachment->post_parent );
			if ( $parent && 'page' === $parent->post_type ) {
				$page_id = $parent->ID;
			}
		}

		if ( ! $page_id ) {
			return null;
		}

		$page = get_post( $page_id );

		return array(
			'attachment_id' => $attachment_id,
			'target_type'   => 'page',
			'parent_id'     => $page_id,
			'product_title' => get_the_title( $page_id ),
			'categories'    => 'Page: ' . ( $page->post_name ?? '' ),
			'attributes'    => '',
			'role'          => 'Page Hero / Featured Image',
		);
	}

	/**
	 * Resolve general / fallback context.
	 *
	 * @param int      $attachment_id Attachment ID.
	 * @param \WP_Post $attachment    Attachment post.
	 * @param string   $filename      Filename.
	 * @return array<string, mixed>
	 */
	private static function resolve_general_context( int $attachment_id, \WP_Post $attachment, string $filename ): array {
		$parent_title = '';
		$parent_type  = 'media';

		if ( $attachment->post_parent > 0 ) {
			$parent = get_post( $attachment->post_parent );
			if ( $parent ) {
				$parent_title = $parent->post_title;
				$parent_type  = $parent->post_type;
			}
		}

		$title = ! empty( $parent_title ) ? $parent_title : ( $attachment->post_title ?: pathinfo( $filename, PATHINFO_FILENAME ) );

		return array(
			'attachment_id' => $attachment_id,
			'target_type'   => $parent_type,
			'parent_id'     => $attachment->post_parent,
			'product_title' => $title,
			'categories'    => '',
			'attributes'    => '',
			'role'          => 'Media Library Image',
			'filename'      => $filename,
		);
	}

	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching
}
