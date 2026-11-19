<?php
/**
 * AttachmentResolver — Map an image URL back to a media-library attachment.
 *
 * Host-agnostic: CDN, offload and http/https differences are ignored when the
 * uploads-relative path (or a unique filename) still matches `_wp_attached_file`.
 * Sized (`-768x768`), `-scaled` and `-rotated` variants map to the original.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Engine
 */

namespace BeplusAiImageAltTextGenerator\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AttachmentResolver {

	/**
	 * Relative path => attachment ID.
	 *
	 * @var array<string, int>
	 */
	private static $by_path = array();

	/**
	 * Unique basename (size suffix stripped) => attachment ID.
	 *
	 * @var array<string, int>
	 */
	private static $by_basename = array();

	/**
	 * Image attachment IDs.
	 *
	 * @var array<int, bool>
	 */
	private static $image_ids = array();

	/**
	 * Whether the index has been built for this request.
	 *
	 * @var bool
	 */
	private static $ready = false;

	/**
	 * Resolve one URL to an attachment ID.
	 *
	 * @param string $url Image URL, protocol-relative URL, or uploads path.
	 * @return int Attachment ID, or 0 when it is not in the media library.
	 */
	public static function resolve( string $url ): int {
		self::warm();

		$url = self::normalize_url( $url );
		if ( '' === $url || self::is_ignored_url( $url ) ) {
			return 0;
		}

		$relative = self::relative_path( $url );
		if ( '' !== $relative ) {
			foreach ( self::variants( $relative ) as $variant ) {
				if ( isset( self::$by_path[ $variant ] ) ) {
					return self::$by_path[ $variant ];
				}
			}

			$base = self::basename_key( $relative );
			if ( '' !== $base && isset( self::$by_basename[ $base ] ) ) {
				return self::$by_basename[ $base ];
			}
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base = self::basename_key( $path );
		if ( '' !== $base && isset( self::$by_basename[ $base ] ) ) {
			return self::$by_basename[ $base ];
		}

		return 0;
	}

	/**
	 * Keep only IDs that are real image attachments.
	 *
	 * @param array<int, mixed> $ids Candidate IDs.
	 * @return array<int, int>
	 */
	public static function filter_image_ids( array $ids ): array {
		self::warm();

		$out = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id > 0 && isset( self::$image_ids[ $id ] ) ) {
				$out[ $id ] = $id;
			}
		}

		return array_values( $out );
	}

	/**
	 * Site icon, theme logo and the WooCommerce placeholder.
	 *
	 * These are real attachments but not content images. Callers that scan the
	 * front end should skip them; the full media library should not.
	 *
	 * @return array<int, int>
	 */
	public static function utility_ids(): array {
		$ids = array(
			(int) get_option( 'site_icon' ),
			(int) get_theme_mod( 'custom_logo' ),
			(int) get_option( 'woocommerce_placeholder_image' ),
		);

		return self::filter_image_ids( $ids );
	}

	/**
	 * Pull image URLs out of HTML, JSON, shortcodes or escaped builder data.
	 *
	 * @param string $blob Arbitrary stored or rendered markup.
	 * @return array<int, string>
	 */
	public static function extract_urls( string $blob ): array {
		if ( '' === $blob ) {
			return array();
		}

		if ( strlen( $blob ) > 4000000 ) {
			$blob = substr( $blob, 0, 4000000 );
		}

		$blob = str_replace(
			array( '\\/', '\\u002F', '\\u002f' ),
			'/',
			$blob
		);
		$blob = html_entity_decode( $blob, ENT_QUOTES, 'UTF-8' );

		$urls = array();
		$abs  = '~(?:https?:)?//[^\s"\'<>\\\\)\]}]+?\.(?:jpe?g|png|gif|webp|avif|svg)(?:\?[^\s"\'<>\\\\)\]}]*)?~i';
		if ( preg_match_all( $abs, $blob, $matches ) ) {
			foreach ( $matches[0] as $url ) {
				$urls[] = self::normalize_url( $url );
			}
		}

		$rel = '~(?:^|["\'\s(=])(/wp-content/uploads/[^\s"\'<>\\\\)\]}]+\.(?:jpe?g|png|gif|webp|avif|svg))~i';
		if ( preg_match_all( $rel, $blob, $matches ) ) {
			foreach ( $matches[1] as $url ) {
				$urls[] = self::normalize_url( $url );
			}
		}

		return array_values( array_unique( array_filter( $urls ) ) );
	}

	/**
	 * A URL that looks like it should live in the media library.
	 *
	 * Theme, plugin and core assets are ignored so a homepage full of icons
	 * does not inflate the "unresolved" count.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_library_candidate( string $url ): bool {
		$url = self::normalize_url( $url );
		if ( '' === $url || self::is_ignored_url( $url ) ) {
			return false;
		}

		if ( false !== stripos( $url, 'wp-content/uploads' ) ) {
			return true;
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( preg_match( '~/\d{4}/\d{2}/~', $path ) ) {
			return true;
		}

		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$site = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		return '' !== $host && '' !== $site && 0 === strcasecmp( $host, $site );
	}

	/**
	 * Drop the in-request index. Used by long scan runs after uploads change.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$by_path     = array();
		self::$by_basename = array();
		self::$image_ids   = array();
		self::$ready       = false;
	}

	/**
	 * Build the path index once per request.
	 *
	 * @return void
	 */
	private static function warm(): void {
		if ( self::$ready ) {
			return;
		}

		global $wpdb;

		self::$by_path     = array();
		self::$by_basename = array();
		self::$image_ids   = array();

		$rows = $wpdb->get_results(
			"SELECT p.ID, pm.meta_value AS file
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_attached_file'
			WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'"
		);

		$basename_owner = array();

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$id   = (int) $row->ID;
				$file = ltrim( (string) $row->file, '/' );
				if ( $id <= 0 || '' === $file ) {
					continue;
				}

				self::$image_ids[ $id ] = true;

				foreach ( self::variants( $file ) as $variant ) {
					if ( ! isset( self::$by_path[ $variant ] ) ) {
						self::$by_path[ $variant ] = $id;
					}
				}

				$base = self::basename_key( $file );
				if ( '' === $base ) {
					continue;
				}

				if ( ! isset( $basename_owner[ $base ] ) ) {
					$basename_owner[ $base ] = $id;
				} elseif ( $basename_owner[ $base ] !== $id ) {
					$basename_owner[ $base ] = 0;
				}
			}
		}

		foreach ( $basename_owner as $base => $id ) {
			if ( $id > 0 ) {
				self::$by_basename[ $base ] = $id;
			}
		}

		self::$ready = true;
	}

	/**
	 * Normalize a URL enough to parse it.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private static function normalize_url( string $url ): string {
		$url = trim( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) );
		$url = str_replace( array( '\\/', '\\u002F', '\\u002f' ), '/', $url );

		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}

		$cut = strpbrk( $url, '?#' );
		if ( false !== $cut ) {
			$url = strstr( $url, $cut[0], true );
		}

		return rawurldecode( (string) $url );
	}

	/**
	 * URLs that are never media-library files.
	 *
	 * @param string $url Normalized URL.
	 * @return bool
	 */
	private static function is_ignored_url( string $url ): bool {
		$needles = array(
			'/wp-content/themes/',
			'/wp-content/plugins/',
			'/wp-includes/',
			'gravatar.com',
			'data:',
		);

		foreach ( $needles as $needle ) {
			if ( false !== stripos( $url, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Uploads-relative path, independent of host and scheme.
	 *
	 * @param string $url Normalized URL or path.
	 * @return string
	 */
	private static function relative_path( string $url ): string {
		$lower = strtolower( $url );
		$mark  = 'wp-content/uploads/';
		$pos   = strpos( $lower, $mark );
		if ( false !== $pos ) {
			return ltrim( substr( $url, $pos + strlen( $mark ) ), '/' );
		}

		$baseurl = '';
		$uploads = wp_get_upload_dir();
		if ( is_array( $uploads ) && ! empty( $uploads['baseurl'] ) ) {
			$baseurl = (string) $uploads['baseurl'];
		}

		if ( '' !== $baseurl && 0 === strpos( $url, $baseurl ) ) {
			return ltrim( substr( $url, strlen( $baseurl ) ), '/' );
		}

		$url_path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base_path = '' !== $baseurl ? (string) wp_parse_url( $baseurl, PHP_URL_PATH ) : '';
		if ( '' !== $base_path && '' !== $url_path && 0 === strpos( $url_path, $base_path ) ) {
			return ltrim( substr( $url_path, strlen( $base_path ) ), '/' );
		}

		$haystack = '' !== $url_path ? $url_path : $url;
		if ( preg_match( '~(?:^|/)(\d{4}/\d{2}/[^/]+\.[a-z0-9]+)$~i', $haystack, $match ) ) {
			return $match[1];
		}

		return '';
	}

	/**
	 * Path variants that should hit the stored `_wp_attached_file`.
	 *
	 * @param string $relative Uploads-relative path.
	 * @return array<int, string>
	 */
	private static function variants( string $relative ): array {
		$relative = ltrim( $relative, '/' );
		$stripped = $relative;
		$prev     = '';

		while ( $stripped !== $prev ) {
			$prev     = $stripped;
			$stripped = (string) preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $stripped );
			$stripped = (string) preg_replace( '/-(?:scaled|rotated)(?=\.[a-z0-9]+$)/i', '', $stripped );
		}

		$out   = array( $relative, $stripped );
		$out[] = (string) preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', $stripped );

		$swapped = array();
		foreach ( $out as $path ) {
			$swapped[] = (string) preg_replace( '/\.jpeg$/i', '.jpg', $path );
			$swapped[] = (string) preg_replace( '/\.jpg$/i', '.jpeg', $path );
			if ( preg_match( '/\.webp$/i', $path ) ) {
				$swapped[] = (string) preg_replace( '/\.webp$/i', '.jpg', $path );
				$swapped[] = (string) preg_replace( '/\.webp$/i', '.png', $path );
			} else {
				$swapped[] = (string) preg_replace( '/\.[a-z0-9]+$/i', '.webp', $path );
			}
		}

		return array_values( array_unique( array_filter( array_merge( $out, $swapped ) ) ) );
	}

	/**
	 * Basename with size and scaled/rotated suffixes removed.
	 *
	 * @param string $path Path or URL path.
	 * @return string
	 */
	private static function basename_key( string $path ): string {
		$base = strtolower( (string) wp_basename( $path ) );
		$base = (string) preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $base );
		$base = (string) preg_replace( '/-(?:scaled|rotated)(?=\.[a-z0-9]+$)/i', '', $base );
		$base = (string) preg_replace( '/\.jpeg$/', '.jpg', $base );

		return $base;
	}
}
