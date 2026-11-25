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

class RuleValidator {

	/**
	 * Default prohibited words for Vintage Football Shop.
	 */
	public const DEFAULT_PROHIBITED_WORDS = array(
		'authentic',
		'official',
		'original vintage',
		'licensed',
		'genuine',
		'counterfeit',
		'replica',
		'fake',
	);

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
		);
		$cleaned = preg_replace( $redundant_patterns, '', $cleaned );

		// 2. Strip prohibited words. Runs for every preset; never bypassed.
		$prohibited_list = self::get_prohibited_words( $settings );

		foreach ( $prohibited_list as $word ) {
			$pattern = '/\b' . preg_quote( $word, '/' ) . '\b/i';
			if ( preg_match( $pattern, $cleaned ) ) {
				$flags[] = sprintf( 'Prohibited word detected: "%s"', $word );

				// Safe auto-replacements.
				if ( in_array( strtolower( $word ), array( 'authentic', 'official', 'genuine', 'licensed' ), true ) ) {
					$cleaned = preg_replace( $pattern, 'classic', $cleaned );
				} elseif ( in_array( strtolower( $word ), array( 'replica', 'fake', 'counterfeit' ), true ) ) {
					$cleaned = preg_replace( $pattern, 'retro kit', $cleaned );
				} elseif ( 'original vintage' === strtolower( $word ) ) {
					$cleaned = preg_replace( $pattern, 'vintage', $cleaned );
				} else {
					$cleaned = preg_replace( $pattern, '', $cleaned );
				}
			}
		}

		// Clean multiple spaces.
		$cleaned = trim( (string) preg_replace( '/\s+/', ' ', $cleaned ) );

		// 3. Length checks (80-125 chars optimal, 150 max).
		$max_length = (int) ( $settings['max_length'] ?? 150 );
		$current_len = self::safe_length( $cleaned );
		if ( $current_len > $max_length ) {
			$flags[] = sprintf( 'Truncated from %d characters to %d max', $current_len, $max_length );
			$cleaned = self::truncate_text( $cleaned, $max_length );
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
	 * Get combined prohibited words list.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<string>
	 */
	public static function get_prohibited_words( array $settings ): array {
		$words = self::DEFAULT_PROHIBITED_WORDS;

		// Merge user-defined custom prohibited words from settings.
		if ( ! empty( $settings['custom_prohibited_words'] ) ) {
			$custom = explode( ',', (string) $settings['custom_prohibited_words'] );
			foreach ( $custom as $w ) {
				$w = trim( $w );
				if ( ! empty( $w ) && ! in_array( $w, $words, true ) ) {
					$words[] = $w;
				}
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		return apply_filters( HookManager::PROHIBITED_WORDS, $words, $settings );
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
