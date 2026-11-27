<?php
/**
 * SiteProfile — describes the current install well enough to write a prompt for it.
 *
 * The "Current Site Brand" preset is built from what this WordPress install already
 * knows: its name, its language, whether it is a shop, the categories it files
 * content under, and the titles it uses. It reads **titles only** — never
 * `post_content`, builder data or rendered markup — so the analysis stays a
 * handful of indexed queries and cannot leak page copy into a prompt (D-023, D-040).
 *
 * The result is deterministic: the same site produces the same profile, which means
 * a user can read it, edit it, and get the same prompt twice. It costs no API call,
 * which matters because the free tier is the scarce resource.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Engine
 */

namespace BeplusAiImageAltTextGenerator\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Analyses the current site and renders a prompt from the result.
 */
final class SiteProfile {

	/**
	 * Cache key for the analysed profile.
	 */
	public const CACHE_KEY = 'beplus_site_profile';

	/**
	 * How long an analysis stays fresh.
	 */
	public const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Titles read per post type. Enough to see the vocabulary, small enough to stay
	 * one indexed query per type.
	 */
	private const TITLE_SAMPLE = 12;

	/**
	 * Category names kept for the prompt.
	 */
	private const TERM_SAMPLE = 12;

	/**
	 * Analyse the site, using the cache unless a refresh was asked for.
	 *
	 * @param bool $refresh Ignore the cache and analyse again.
	 * @return array<string, mixed>
	 */
	public static function analyze( bool $refresh = false ): array {
		if ( ! $refresh ) {
			$cached = get_transient( self::CACHE_KEY );

			if ( is_array( $cached ) && ! empty( $cached['version'] ) ) {
				return $cached;
			}
		}

		$profile = self::build();

		set_transient( self::CACHE_KEY, $profile, self::CACHE_TTL );

		return $profile;
	}

	/**
	 * Drop the cached analysis.
	 *
	 * @return void
	 */
	public static function forget(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Build a profile without touching the cache.
	 *
	 * @return array<string, mixed>
	 */
	private static function build(): array {
		$has_wc = class_exists( 'WooCommerce' );

		$profile = array(
			// Bumped when the shape changes, so an old transient is discarded.
			'version'       => 1,
			'name'          => (string) get_bloginfo( 'name' ),
			'tagline'       => (string) get_bloginfo( 'description' ),
			'language'      => self::language_code(),
			'language_name' => self::language_name(),
			'has_wc'        => $has_wc,
			'type'          => 'site',
			'categories'    => array(),
			'products'      => array(),
			'content'       => array(),
			'counts'        => array(),
			'analyzed_at'   => time(),
		);

		$profile['counts'] = array(
			'products' => $has_wc ? (int) wp_count_posts( 'product' )->publish : 0,
			'posts'    => (int) wp_count_posts( 'post' )->publish,
			'pages'    => (int) wp_count_posts( 'page' )->publish,
		);

		// Taxonomy vocabulary. Product categories first: on a shop they describe the
		// catalogue better than blog categories do.
		if ( $has_wc ) {
			$profile['categories'] = self::term_names( 'product_cat' );
		}

		if ( empty( $profile['categories'] ) ) {
			$profile['categories'] = self::term_names( 'category' );
		}

		// Title samples, titles only.
		if ( $has_wc ) {
			$profile['products'] = self::titles( 'product', self::TITLE_SAMPLE );
		}

		$profile['content'] = array_merge(
			self::titles( 'page', self::TITLE_SAMPLE ),
			self::titles( 'post', self::TITLE_SAMPLE )
		);

		$profile['type'] = self::classify( $profile );

		return $profile;
	}

	/**
	 * Work out what kind of site this is, from counts rather than a setting.
	 *
	 * @param array<string, mixed> $profile Profile so far.
	 * @return string `shop`, `blog`, `brochure` or `site`.
	 */
	private static function classify( array $profile ): string {
		$products = (int) ( $profile['counts']['products'] ?? 0 );
		$posts    = (int) ( $profile['counts']['posts'] ?? 0 );
		$pages    = (int) ( $profile['counts']['pages'] ?? 0 );

		if ( $products > 0 ) {
			return 'shop';
		}

		if ( $posts > 0 && $posts >= $pages ) {
			return 'blog';
		}

		if ( $pages > 0 ) {
			return 'brochure';
		}

		return 'site';
	}

	/**
	 * Published titles for a post type.
	 *
	 * @param string $post_type Post type.
	 * @param int    $limit     How many.
	 * @return array<int, string>
	 */
	private static function titles( string $post_type, int $limit ): array {
		$ids = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => $limit,
				'fields'                 => 'ids',
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);

		$titles = array();

		foreach ( (array) $ids as $id ) {
			$title = trim( (string) get_the_title( (int) $id ) );

			if ( '' !== $title ) {
				$titles[] = $title;
			}
		}

		return $titles;
	}

	/**
	 * Top term names for a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, string>
	 */
	private static function term_names( string $taxonomy ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => self::TERM_SAMPLE,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}

		$names = array();

		foreach ( $terms as $term ) {
			$name = trim( (string) $term->name );

			if ( '' !== $name ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * Two-letter language of the site.
	 *
	 * @return string
	 */
	private static function language_code(): string {
		$locale = (string) get_bloginfo( 'language' );
		$parts  = explode( '-', str_replace( '_', '-', $locale ) );

		return strtolower( (string) ( $parts[0] ?? 'en' ) );
	}

	/**
	 * Human name of the site language, for the prompt.
	 *
	 * @return string
	 */
	private static function language_name(): string {
		$code = self::language_code();

		if ( function_exists( 'wp_get_available_translations' ) && 'en' !== $code ) {
			$translations = wp_get_available_translations();

			foreach ( (array) $translations as $translation ) {
				if ( isset( $translation['iso'] ) && is_array( $translation['iso'] ) && strtolower( (string) $translation['iso'][1] ) === $code ) {
					return (string) ( $translation['native_name'] ?? $code );
				}
			}
		}

		return 'en' === $code ? 'English' : $code;
	}

	/**
	 * Terms that make a claim a shop cannot back up.
	 *
	 * Only offered when the catalogue looks like branded goods; a shop selling
	 * plain housewares has no reason to ban the word "authentic".
	 *
	 * @param array<string, mixed> $profile Analysed profile.
	 * @return array<int, string>
	 */
	public static function suggested_prohibited( array $profile ): array {
		if ( 'shop' !== ( $profile['type'] ?? '' ) ) {
			return array();
		}

		return array( 'authentic', 'official', 'licensed', 'genuine', 'counterfeit', 'replica', 'fake' );
	}

	/**
	 * Build the system prompt for the site_brand preset.
	 *
	 * @param array<string, mixed> $profile Analysed profile.
	 * @return string
	 */
	public static function to_system_prompt( array $profile ): string {
		$name     = (string) ( $profile['name'] ?? '' );
		$name     = '' !== $name ? $name : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$type     = (string) ( $profile['type'] ?? 'site' );
		$language = (string) ( $profile['language_name'] ?? 'English' );

		$opening = array(
			'shop'     => sprintf( 'You write alternative text for %s, an online store.', $name ),
			'blog'     => sprintf( 'You write alternative text for %s, a website with articles.', $name ),
			'brochure' => sprintf( 'You write alternative text for %s, a business website.', $name ),
			'site'     => sprintf( 'You write alternative text for %s.', $name ),
		);

		$lines   = array();
		$lines[] = $opening[ $type ] ?? $opening['site'];
		$lines[] = 'The reader is someone using a screen reader who cannot see the image.';

		$tagline = trim( (string) ( $profile['tagline'] ?? '' ) );
		if ( '' !== $tagline ) {
			$lines[] = sprintf( 'The site describes itself as: "%s".', $tagline );
		}

		$categories = array_slice( (array) ( $profile['categories'] ?? array() ), 0, 8 );
		if ( ! empty( $categories ) ) {
			$lines[] = sprintf( 'Its subject areas are: %s.', implode( ', ', $categories ) );
		}

		$samples = array_slice(
			array_merge( (array) ( $profile['products'] ?? array() ), (array) ( $profile['content'] ?? array() ) ),
			0,
			6
		);
		if ( ! empty( $samples ) ) {
			$lines[] = sprintf( 'Items and pages on it include: %s.', implode( '; ', $samples ) );
		}

		$lines[] = 'Rules:';
		$lines[] = '1. One sentence, written in ' . $language . ', describing what is visible.';
		$lines[] = '2. Use the vocabulary this site already uses for its own items.';
		$lines[] = '3. Describe only the photograph. Do not guess intent, mood or price.';

		if ( 'shop' === $type ) {
			$lines[] = '4. Never state or imply age, condition, origin, authenticity or licensing, and never invent a brand, size or stock status.';
			$lines[] = '5. For a close-up, name the part shown instead of repeating the product name.';
			$lines[] = '6. Output only the alt text: no quotes, no labels, no preamble.';
		} else {
			$lines[] = '4. Do not repeat the filename, the page title or a nearby caption.';
			$lines[] = '5. Never open with Image of, Photo of, Picture of or Graphic of.';
			$lines[] = '6. Output only the alt text: no quotes, no labels, no preamble.';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Build the user-prompt instruction for the site_brand preset.
	 *
	 * @param array<string, mixed> $profile Analysed profile.
	 * @return string
	 */
	public static function to_instruction( array $profile ): string {
		$language = (string) ( $profile['language_name'] ?? 'English' );

		$name = trim( (string) ( $profile['name'] ?? '' ) );

		return sprintf(
			'Describe this image for %s in %s, following the rules above.',
			'' !== $name ? $name : 'this site',
			$language
		);
	}

	/**
	 * Everything the settings screen and the prompt need, in one call.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array{profile: ?array<string, mixed>, system: string, instruction: string}
	 */
	public static function resolved( array $settings ): array {
		$profile = self::stored_profile( $settings );

		if ( ! is_array( $profile ) ) {
			return array(
				'profile'     => null,
				'system'      => '',
				'instruction' => '',
			);
		}

		return array(
			'profile'     => $profile,
			'system'      => (string) ( $settings['site_system_prompt'] ?? '' ),
			'instruction' => (string) ( $settings['site_instruction'] ?? '' ),
		);
	}

	/**
	 * The profile saved with the settings, when it is still shaped as expected.
	 *
	 * Falls back to a live analysis when the saved prompt exists but the profile does
	 * not. That combination was produced by an earlier build that saved the generated
	 * prompt without the profile, and it left the settings screen reporting "Not
	 * analysed" while the textareas were full (D-043). The analysis is cached and
	 * costs no API call, so recovering here is cheaper than asking the user to run it
	 * again.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<string, mixed>|null
	 */
	public static function stored_profile( array $settings ): ?array {
		$profile = $settings['site_profile'] ?? null;

		if ( is_array( $profile ) && ! empty( $profile['version'] ) ) {
			return $profile;
		}

		// Only recover for a site that actually saved a generated prompt; otherwise an
		// install that has never analysed anything would suddenly look analysed.
		$has_prompt = ! empty( $settings['site_system_prompt'] ) || ! empty( $settings['site_instruction'] );

		if ( ! $has_prompt ) {
			return null;
		}

		return self::analyze();
	}
}
