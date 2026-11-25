<?php
/**
 * MediaQuery — Paginated Media Library browsing for the generator table.
 *
 * Every page is fetched with a bounded number of queries; cost must not grow
 * with the size of the library. Nothing here builds a library-wide ID list for
 * the table, and no state is written to user meta.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Engine
 */

namespace BeplusAiImageAltTextGenerator\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paginated Media Library browsing and ordered ID cursors.
 */
class MediaQuery {

	/**
	 * Alt text storage key.
	 */
	public const ALT_META_KEY = '_wp_attachment_image_alt';

	/**
	 * Hard page-size cap.
	 */
	public const MAX_PER_PAGE = 500;

	/**
	 * Hard cap for a full ID sweep (snapshot / clear).
	 */
	public const MAX_SWEEP = 50000;

	/**
	 * Whitelisted sort columns.
	 */
	public const ORDERBY = array( 'title', 'date' );

	/**
	 * Sanitize the browsing filter set.
	 *
	 * @param array<string, mixed> $input Raw request values.
	 * @return array{search: string, missing_only: bool, orderby: string, order: string}
	 */
	public static function filters( array $input ): array {
		$orderby = isset( $input['orderby'] ) ? sanitize_key( (string) $input['orderby'] ) : 'date';
		if ( ! in_array( $orderby, self::ORDERBY, true ) ) {
			$orderby = 'date';
		}

		$order = isset( $input['order'] ) ? strtolower( sanitize_key( (string) $input['order'] ) ) : 'desc';
		if ( ! in_array( $order, array( 'asc', 'desc' ), true ) ) {
			$order = 'desc';
		}

		$search = isset( $input['search'] ) ? sanitize_text_field( (string) $input['search'] ) : '';
		$search = trim( $search );
		$search = function_exists( 'mb_substr' ) ? mb_substr( $search, 0, 100 ) : substr( $search, 0, 100 );

		return array(
			'search'       => $search,
			'missing_only' => ! empty( $input['missing_only'] ),
			'orderby'      => $orderby,
			'order'        => $order,
		);
	}

	/**
	 * Clamp a requested page size, falling back to the saved default.
	 *
	 * @param mixed $per_page Raw value.
	 * @return int
	 */
	public static function clamp_per_page( $per_page ): int {
		$per_page = absint( $per_page );

		if ( $per_page < 1 ) {
			$per_page = absint( beplus_ai_image_alt_text_generator_get_setting( 'images_per_page', 50 ) );
		}

		return min( self::MAX_PER_PAGE, max( 1, $per_page ) );
	}

	/**
	 * Build one page of table rows.
	 *
	 * @param array<string, mixed> $filters    Sanitized filters.
	 * @param int                  $page       1-based page number.
	 * @param int                  $per_page   Page size.
	 * @param bool                 $with_stats Whether to add library statistics.
	 * @return array<string, mixed>
	 */
	public static function page( array $filters, int $page, int $per_page, bool $with_stats = false ): array {
		$per_page = min( self::MAX_PER_PAGE, max( 1, $per_page ) );
		$page     = max( 1, $page );

		$match = self::matching_ids( $filters, $per_page, ( $page - 1 ) * $per_page );

		$total       = (int) $match['total'];
		$total_pages = (int) ceil( $total / $per_page );
		$posts       = self::hydrate( $match['ids'] );

		$hints = ContextEnricher::bulk_hints( $match['ids'] );
		$items = array();

		foreach ( $posts as $post ) {
			$items[] = self::row( $post, $hints[ (int) $post->ID ] ?? array() );
		}

		$from = 0;
		$to   = 0;
		if ( ! empty( $items ) ) {
			$from = ( ( $page - 1 ) * $per_page ) + 1;
			$to   = $from + count( $items ) - 1;
		}

		$payload = array(
			'success'     => true,
			'page'        => $page,
			'per_page'    => $per_page,
			'total'       => $total,
			'total_pages' => $total_pages,
			'from'        => $from,
			'to'          => $to,
			'items'       => $items,
			'filters'     => $filters,
		);

		if ( $with_stats ) {
			$payload['stats'] = self::stats();
		}

		return $payload;
	}

	/**
	 * One cursor page of attachment IDs, in the table's display order.
	 *
	 * The cursor is a keyset over the same column the table sorts by, plus ID as
	 * the tiebreaker. That keeps two guarantees: the order matches what the user
	 * sees (top row first), and rows that stop matching the filter mid-run
	 * (because their alt text was just written) cannot shift the window and make
	 * a neighbour be skipped or repeated.
	 *
	 * @param array<string, mixed> $filters Sanitized filters.
	 * @param array<string, mixed> $cursor  Cursor from the previous page, or empty for the first.
	 * @param int                  $limit   Page size.
	 * @return array{ids: array<int>, cursor: array<string, mixed>, done: bool}
	 */
	public static function ids( array $filters, array $cursor, int $limit ): array {
		$limit = min( self::MAX_PER_PAGE, max( 1, $limit ) );

		$match = self::matching_ids( $filters, $limit, 0, $cursor );

		$ids       = $match['ids'];
		$next      = $cursor;
		$last_post = $match['last'];

		if ( $last_post ) {
			$next = array(
				'orderby' => $filters['orderby'],
				'order'   => $filters['order'],
				'value'   => 'title' === $filters['orderby']
					? (string) $last_post->post_title
					: (string) $last_post->post_date,
				'id'      => (int) $last_post->ID,
			);
		}

		return array(
			'ids'    => $ids,
			'cursor' => $next,
			'done'   => count( $ids ) < $limit,
		);
	}

	/**
	 * Full ID sweep for snapshot / clear operations, in table order.
	 *
	 * @param array<string, mixed> $filters Sanitized filters.
	 * @param int                  $cap     Maximum IDs to collect.
	 * @return array<int>
	 */
	public static function sweep_ids( array $filters, int $cap = self::MAX_SWEEP ): array {
		$cap    = min( self::MAX_SWEEP, max( 1, $cap ) );
		$ids    = array();
		$cursor = array();

		$collected = 0;

		do {
			$batch = self::ids( $filters, $cursor, min( self::MAX_PER_PAGE, $cap - $collected ) );

			$ids       = array_merge( $ids, $batch['ids'] );
			$cursor    = $batch['cursor'];
			$collected = count( $ids );
		} while ( ! $batch['done'] && $collected < $cap );

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Library-wide statistics, independent of the search box.
	 *
	 * @return array{total_images: int, missing_alt: int, has_alt: int}
	 */
	public static function stats(): array {
		$total   = self::count_images( false );
		$missing = self::count_images( true );

		return array(
			'total_images' => $total,
			'missing_alt'  => $missing,
			'has_alt'      => max( 0, $total - $missing ),
		);
	}

	/**
	 * Count image attachments.
	 *
	 * @param bool $missing_only Only those without alt text.
	 * @return int
	 */
	private static function count_images( bool $missing_only ): int {
		$args = array(
			'post_type'              => 'attachment',
			'post_status'            => array( 'inherit', 'private' ),
			'post_mime_type'         => 'image',
			'posts_per_page'         => 1,
			'paged'                  => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		);

		if ( $missing_only ) {
			$args['meta_query'] = self::missing_meta_query(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		$query = new \WP_Query( $args );

		return (int) $query->found_posts;
	}

	/**
	 * Resolve the matching attachment IDs for a window.
	 *
	 * @param array<string, mixed> $filters Sanitized filters.
	 * @param int                  $limit   Window size.
	 * @param int                  $offset  Offset (page mode).
	 * @param array<string, mixed> $cursor  Keyset cursor (generation mode); empty for the first page.
	 * @return array{ids: array<int>, total: int, last: ?object}
	 */
	private static function matching_ids( array $filters, int $limit, int $offset, array $cursor = array() ): array {
		$keyset = self::cursor_clause( $filters, $cursor );

		if ( '' !== $filters['search'] ) {
			return self::search_ids( $filters, $limit, $offset, $keyset );
		}

		$is_keyset = '' !== $keyset['sql'];

		$args = array(
			'post_type'              => 'attachment',
			'post_status'            => array( 'inherit', 'private' ),
			'post_mime_type'         => 'image',
			'posts_per_page'         => $limit,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'no_found_rows'          => $is_keyset,
			// Full objects so the cursor can read post_date / post_title.
			'orderby'                => array(
				$filters['orderby'] => strtoupper( $filters['order'] ),
				'ID'                => 'ASC',
			),
		);

		if ( ! $is_keyset && $offset > 0 ) {
			$args['offset'] = $offset;
		}

		if ( $filters['missing_only'] ) {
			$args['meta_query'] = self::missing_meta_query(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		if ( $is_keyset ) {
			add_filter( 'posts_where', $keyset['filter'], 10, 2 );
		}

		$query = new \WP_Query( $args );

		if ( $is_keyset ) {
			remove_filter( 'posts_where', $keyset['filter'], 10 );
		}

		$posts = $query->posts;

		return array(
			'ids'   => array_map( 'intval', wp_list_pluck( $posts, 'ID' ) ),
			'total' => $is_keyset ? 0 : (int) $query->found_posts,
			'last'  => $posts ? $posts[ count( $posts ) - 1 ] : null,
		);
	}

	/**
	 * Build the keyset WHERE fragment for a cursor.
	 *
	 * @param array<string, mixed> $filters Sanitized filters.
	 * @param array<string, mixed> $cursor  Cursor payload.
	 * @return array{sql: string, filter: callable, args: array<int, mixed>}
	 */
	private static function cursor_clause( array $filters, array $cursor ): array {
		$value = isset( $cursor['value'] ) ? (string) $cursor['value'] : '';
		$id    = isset( $cursor['id'] ) ? absint( $cursor['id'] ) : 0;

		// A cursor only counts when it belongs to the current sort.
		if ( '' === $value || $id < 1 ) {
			return array(
				'sql'    => '',
				'filter' => '__return_true',
				'args'   => array(),
			);
		}

		$column = 'title' === $filters['orderby'] ? 'post_title' : 'post_date';
		$desc   = 'desc' === $filters['order'];

		// The query sorts by the column in the requested direction but always
		// breaks ties with `ID ASC`. The keyset must therefore compare the column
		// against the direction and the ID always with `>`; using `ID <` for a
		// DESC sort silently skipped rows that share the same second.
		$clause = $desc
			? " AND ( {$column} < %s OR ( {$column} = %s AND ID > %d ) )"
			: " AND ( {$column} > %s OR ( {$column} = %s AND ID > %d ) )";

		$args = array( $value, $value, $id );

		return array(
			'sql'    => $clause,
			'filter' => static function ( $where ) use ( $clause, $args ) {
				global $wpdb;

				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- clause is a fixed string built above.
				return $where . $wpdb->prepare( $clause, ...$args );
			},
			'args'   => $args,
		);
	}

	/**
	 * ID lookup for a text search.
	 *
	 * WordPress attachment search only covers the attachment's own fields, so a
	 * product name typed into the box would find nothing. This query also matches
	 * the featured-image post title and the attachment's parent title.
	 *
	 * @param array<string, mixed>                                          $filters Sanitized filters.
	 * @param int                                                           $limit   Window size.
	 * @param int                                                           $offset  Offset.
	 * @param array{sql: string, filter: callable, args: array<int, mixed>} $keyset Keyset clause.
	 * @return array{ids: array<int>, total: int, last: ?object}
	 */
	private static function search_ids( array $filters, int $limit, int $offset, array $keyset ): array {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- hand-written JOIN across postmeta/posts; WP_Query cannot express it.
		global $wpdb;

		$like = '%' . $wpdb->esc_like( $filters['search'] ) . '%';

		$where = array(
			'a.post_type = %s',
			'a.post_mime_type LIKE %s',
		);
		$args  = array( 'attachment', 'image/%' );

		if ( $filters['missing_only'] ) {
			$where[] = "( alt.meta_id IS NULL OR TRIM( alt.meta_value ) = '' )";
		}

		$where[] = '( a.post_title LIKE %s OR file.meta_value LIKE %s OR parent.post_title LIKE %s OR featured.post_title LIKE %s )';
		$args[]  = $like;
		$args[]  = $like;
		$args[]  = $like;
		$args[]  = $like;

		$joins = "LEFT JOIN {$wpdb->postmeta} alt ON alt.post_id = a.ID AND alt.meta_key = '_wp_attachment_image_alt'
			LEFT JOIN {$wpdb->postmeta} file ON file.post_id = a.ID AND file.meta_key = '_wp_attached_file'
			LEFT JOIN {$wpdb->postmeta} thumb ON thumb.post_id = a.ID AND thumb.meta_key = '_thumbnail_id'
			LEFT JOIN {$wpdb->posts} featured ON featured.ID = thumb.meta_value AND featured.post_type NOT IN ('attachment','revision')
			LEFT JOIN {$wpdb->posts} parent ON parent.ID = a.post_parent";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- joins and clause are fixed strings.
		$clause = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT( DISTINCT a.ID ) FROM {$wpdb->posts} a $joins WHERE $clause";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/join/clause are fixed strings; every value is bound below.
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$args ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$order = sprintf(
			'%s %s, a.ID ASC',
			'title' === $filters['orderby'] ? 'a.post_title' : 'a.post_date',
			'asc' === $filters['order'] ? 'ASC' : 'DESC'
		);

		// The keyset clause is written against bare column names; the search query
		// aliases the posts table as `a`, so prefix every column reference.
		$keyset_clause = '';
		$keyset_args   = array();

		if ( '' !== $keyset['sql'] ) {
			$keyset_clause = str_replace(
				array( 'post_title', 'post_date', ' ID ' ),
				array( 'a.post_title', 'a.post_date', ' a.ID ' ),
				$keyset['sql']
			);
			$keyset_args   = $keyset['args'];
		}

		// A keyset cursor already narrows the window, so no OFFSET is applied.
		$window = '' === $keyset_clause
			? 'LIMIT %d OFFSET %d'
			: 'LIMIT %d OFFSET 0';

		$sql = "SELECT DISTINCT a.ID, a.post_title, a.post_date FROM {$wpdb->posts} a $joins WHERE $clause $keyset_clause ORDER BY $order $window";

		$sql_args = array_merge( $args, $keyset_args, array( $limit ) );

		if ( '' === $keyset_clause ) {
			$sql_args[] = max( 0, $offset );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/join/clause are fixed strings; every value is bound below.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$sql_args ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$ids  = array();
		$last = null;

		foreach ( (array) $rows as $row ) {
			$ids[] = (int) $row->ID;

			$last = (object) array(
				'ID'         => (int) $row->ID,
				'post_title' => (string) $row->post_title,
				'post_date'  => (string) $row->post_date,
			);
		}

		return array(
			'ids'   => $ids,
			'total' => $total,
			'last'  => $last,
		);
	}

	/**
	 * Load the post objects for an ID window, preserving the requested order.
	 *
	 * @param array<int> $ids Attachment IDs.
	 * @return array<int, \WP_Post>
	 */
	private static function hydrate( array $ids ): array {
		if ( empty( $ids ) ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => array( 'inherit', 'private' ),
				'post__in'               => $ids,
				'orderby'                => 'post__in',
				'posts_per_page'         => count( $ids ),
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => true,
			)
		);
	}

	/**
	 * Meta query matching attachments with no usable alt text.
	 *
	 * Covers both "no meta row at all" and "row present but empty".
	 *
	 * @return array<int|string, mixed>
	 */
	private static function missing_meta_query(): array {
		return array(
			'relation' => 'OR',
			array(
				'key'     => self::ALT_META_KEY,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::ALT_META_KEY,
				'value'   => '',
				'compare' => '=',
			),
		);
	}

	/**
	 * Build one table row from an already-loaded post object.
	 *
	 * The meta cache is primed by `hydrate()`, so none of these calls may touch
	 * the database.
	 *
	 * @param \WP_Post             $post Attachment post.
	 * @param array<string, mixed> $hint Batched context hint.
	 * @return array<string, mixed>
	 */
	private static function row( \WP_Post $post, array $hint ): array {
		$id       = (int) $post->ID;
		$file     = $id > 0 ? get_attached_file( $id ) : '';
		$filename = $file ? basename( $file ) : '';
		$thumb    = wp_get_attachment_image_url( $id, 'thumbnail' );

		$title = (string) ( $hint['title'] ?? '' );
		if ( '' === $title ) {
			$title = '' !== (string) $post->post_title ? (string) $post->post_title : $filename;
		}

		return array(
			'attachment_id' => $id,
			'title'         => $title,
			'filename'      => (string) $filename,
			'date'          => (string) $post->post_date,
			'thumb_url'     => (string) ( $thumb ? $thumb : '' ),
			'old_alt'       => (string) get_post_meta( $id, self::ALT_META_KEY, true ),
			'target_type'   => (string) ( $hint['target_type'] ?? 'media' ),
			'role'          => (string) ( $hint['role'] ?? '' ),
			'edit_url'      => admin_url( 'post.php?post=' . $id . '&action=edit' ),
		);
	}
}
