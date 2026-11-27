<?php
/**
 * RuleValidator — Post-processing validation for brand safety and SEO rules.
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
 * Post-processing rules: removes filler prefixes, strips the banned terms of the
 * active preset, and enforces the length limit. Runs for every provider.
 */
class RuleValidator {

	/**
	 * Validate and sanitize generated alt text.
	 *
	 * @param string               $text     Generated alt text string.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array{valid: bool, text: string, flags: array<string>}
	 */
	public static function validate( string $text, array $settings ): array {
		$cleaned = trim( $text );
		$flags   = array();

		// 1. Remove redundant prefixes like "Image of", "Photo of".
		$redundant_patterns = array(
			'/^image\s+(of|showing)\s+/i',
			'/^photo\s+(of|showing)\s+/i',
			'/^picture\s+(of|showing)\s+/i',
			'/^photograph\s+(of|showing)\s+/i',
			'/^graphic\s+(of|showing)\s+/i',
			'/^screenshot\s+(of|showing)\s+/i',
		);
		$cleaned = preg_replace( $redundant_patterns, '', $cleaned );

		// 2. Strip prohibited words. Runs for every preset; never bypassed.
		$prohibited_list = self::get_prohibited_words( $settings );

		foreach ( $prohibited_list as $word ) {
			$pattern = '/\b' . preg_quote( $word, '/' ) . '\b/i';

			if ( ! preg_match( $pattern, $cleaned ) ) {
				continue;
			}

			$flags[] = sprintf( 'Prohibited word detected: "%s"', $word );

			// Removal only. Any replacement would have to be vocabulary for one
			// particular shop, and this plugin is distributed to every kind of site:
			// substituting "retro kit" for "replica" is wrong on a shop that sells
			// neither (D-040). The word is dropped and the sentence re-tidied below.
			$cleaned = preg_replace( $pattern, '', $cleaned );
		}

		// Tidy the gaps a removal can leave: doubled spaces, a space before
		// punctuation, a dangling comma, a capitalised fragment after a full stop.
		$cleaned = trim( (string) preg_replace( '/\s+/', ' ', (string) $cleaned ) );
		$cleaned = trim( (string) preg_replace( '/\s+([,.;:!?])/', '$1', $cleaned ) );
		$cleaned = trim( (string) preg_replace( '/([,;:])\s*(?=[,.;:!?])/', '$1', $cleaned ) );
		$cleaned = trim( (string) preg_replace( '/^[,;:.\s]+/', '', $cleaned ) );

		// Removing a word in the middle leaves the article behind ("An authentic
		// sneaker" -> "An sneaker"). Rewriting the sentence properly is not something
		// a regex can do, so fix the two articles that a removal actually produces:
		// "a" before a vowel and "an" before a consonant.
		$cleaned = (string) preg_replace( '/\ba\s+(?=[aeiou])/i', 'an ', $cleaned );
		$cleaned = (string) preg_replace( '/\ban\s+(?=[bcdfghjklmnpqrstvwxyz])/i', 'a ', $cleaned );

		// Length checks.
		$max_length  = (int) ( $settings['max_length'] ?? 125 );
		$current_len = self::safe_length( $cleaned );
		if ( $current_len > $max_length ) {
			$flags[] = sprintf( 'Truncated from %d characters to %d max', $current_len, $max_length );
			$cleaned = self::truncate_text( $cleaned, $max_length );
		}

		// A removal can leave a fragment that is no longer a description: a lone
		// article, a dangling preposition, or nothing at all. Treat it as empty so
		// the caller reports an error instead of saving it (D-032).
		if ( self::is_fragment( $cleaned ) ) {
			$flags[] = 'Nothing usable remained after the rules were applied';
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		$cleaned = apply_filters( HookManager::GENERATED_ALT, $cleaned, $text, $settings );

		return array(
			'valid' => empty( $flags ),
			'text'  => $cleaned,
			'flags' => $flags,
		);
	}

	/**
	 * Combined prohibited word list for the active preset.
	 *
	 * The base list comes from the preset, not from a constant: a general site bans
	 * nothing, an e-commerce preset bans claims a shop cannot back up, and the
	 * site-brand preset derives its list from what the site actually sells (D-040).
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<string>
	 */
	public static function get_prohibited_words( array $settings ): array {
		$preset_id = (string) ( $settings['prompt_preset'] ?? Presets::default_id() );

		if ( null === Presets::get( $preset_id ) ) {
			$preset_id = Presets::default_id();
		}

		$profile = SiteProfile::stored_profile( $settings );
		$words   = Presets::prohibited_for( $preset_id, $profile );

		// Merge user-defined custom prohibited words from settings.
		if ( ! empty( $settings['custom_prohibited_words'] ) ) {
			$custom = explode( ',', (string) $settings['custom_prohibited_words'] );
			foreach ( $custom as $w ) {
				$w = trim( $w );
				if ( '' !== $w && ! in_array( $w, $words, true ) ) {
					$words[] = $w;
				}
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		return apply_filters( HookManager::PROHIBITED_WORDS, $words, $settings );
	}

	/**
	 * Whether the cleaned text is too small to be a description.
	 *
	 * A stripping pass can leave "A", "An the", or a single dangling word. Writing
	 * that as alt text is worse than reporting the image as failed.
	 *
	 * @param string $text Cleaned text.
	 * @return bool
	 */
	/**
	 * Whether the cleaned text is too small to be a description.
	 *
	 * A stripping pass can leave nothing, or a single word ("Authentic" -> "").
	 * Writing that as alt text is worse than reporting the image as failed, so the
	 * caller turns it into an error (D-032). Two words ("A chair") are terse but
	 * still a description and are kept.
	 *
	 * @param string $text Cleaned text.
	 * @return bool
	 */
	private static function is_fragment( string $text ): bool {
		$text = trim( $text );

		if ( '' === $text ) {
			return true;
		}

		$words = preg_split( '/\s+/', $text );

		return ! is_array( $words ) || count( $words ) < 2;
	}

	/**
	 * Safely truncate string at word boundary.
	 *
	 * @param string $text   Original string.
	 * @param int    $length Maximum length.
	 * @return string
	 */
	private static function truncate_text( string $text, int $length ): string {
		if ( self::safe_length( $text ) <= $length ) {
			return $text;
		}

		if ( function_exists( 'mb_substr' ) ) {
			$sub        = mb_substr( $text, 0, $length );
			$last_space = mb_strrpos( $sub, ' ' );
		} else {
			$sub        = substr( $text, 0, $length );
			$last_space = strrpos( $sub, ' ' );
		}

		if ( false !== $last_space ) {
			$sub = function_exists( 'mb_substr' ) ? mb_substr( $sub, 0, $last_space ) : substr( $sub, 0, $last_space );
		}

		return rtrim( $sub, " \t\n\r\0\x0B,;:-" );
	}

	/**
	 * Multibyte-safe string length with graceful fallback.
	 *
	 * @param string $text Input string.
	 * @return int
	 */
	private static function safe_length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}
}
