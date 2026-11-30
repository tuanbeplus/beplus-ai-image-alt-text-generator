<?php
/**
 * PromptBuilder — Assembles the system and user prompts for the active preset.
 *
 * Every formula lives in `Presets`; this class only assembles the context block and
 * dispatches. The two presets whose text depends on the install (`site_brand` and
 * `custom`) read their prompt from the settings, because the user can review and
 * edit it before it is used (D-040).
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
 * Assembles the system and the user prompt for the active preset.
 *
 * The formulas live in `Presets` and, for the two install-specific presets, in the
 * settings; this class only builds the per-image context block and dispatches.
 */
class PromptBuilder {

	/**
	 * Build system prompt.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return string
	 */
	public static function build_system_prompt( array $settings ): string {
		$preset_id = self::preset_id( $settings );
		$preset    = Presets::get( $preset_id );

		if ( Presets::CUSTOM === $preset_id ) {
			$custom = trim( (string) ( $settings['custom_system_prompt'] ?? '' ) );
			$system = '' !== $custom ? $custom : self::fallback_system();
		} elseif ( Presets::SITE_BRAND === $preset_id ) {
			$system = trim( (string) ( $settings['site_system_prompt'] ?? '' ) );

			// A saved profile without a saved prompt is possible after an upgrade:
			// rebuild it rather than sending an empty system message.
			if ( '' === $system ) {
				$profile = SiteProfile::stored_profile( $settings );
				$system  = is_array( $profile ) ? SiteProfile::to_system_prompt( $profile ) : self::fallback_system();
			}
		} else {
			$system = (string) ( $preset['system'] ?? '' );

			if ( '' === $system ) {
				$system = self::fallback_system();
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		return apply_filters( HookManager::SYSTEM_PROMPT, $system, $preset_id, $settings );
	}

	/**
	 * Build user prompt for a specific image context.
	 *
	 * @param array<string, mixed> $context  Context dictionary from ContextEnricher.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return string
	 */
	public static function build_user_prompt( array $context, array $settings ): string {
		$preset_id  = self::preset_id( $settings );
		$preset     = Presets::get( $preset_id );
		$max_length = (int) ( $settings['max_length'] ?? 125 );

		if ( Presets::CUSTOM === $preset_id && ! empty( $settings['custom_user_prompt'] ) ) {
			$prompt = self::render_template( (string) $settings['custom_user_prompt'], $context, $settings );
		} else {
			$instruction = self::instruction( $preset_id, $preset, $settings );
			$instruction = self::append_length_hint( $instruction, $max_length );
			$prompt      = self::context_block( $context ) . "\n\n" . $instruction;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- name is a HookManager constant; the value is prefixed.
		return apply_filters( HookManager::PROMPT, $prompt, $context, $settings );
	}

	/**
	 * Closing instruction of the user prompt, per preset.
	 *
	 * @param string                    $preset_id Preset id.
	 * @param array<string, mixed>|null $preset    Preset definition.
	 * @param array<string, mixed>      $settings  Settings.
	 * @return string
	 */
	private static function instruction( string $preset_id, ?array $preset, array $settings ): string {
		if ( Presets::SITE_BRAND === $preset_id ) {
			$instruction = trim( (string) ( $settings['site_instruction'] ?? '' ) );

			if ( '' !== $instruction ) {
				return $instruction;
			}

			$profile = SiteProfile::stored_profile( $settings );

			return is_array( $profile )
				? SiteProfile::to_instruction( $profile )
				: self::generic_instruction();
		}

		$instruction = (string) ( $preset['instruction'] ?? '' );

		return '' !== $instruction ? $instruction : self::generic_instruction();
	}

	/**
	 * The per-image context block shared by every non-custom preset.
	 *
	 * @param array<string, mixed> $context Image context.
	 * @return string
	 */
	private static function context_block( array $context ): string {
		$target = (string) ( $context['target_type'] ?? '' );
		$lines  = array( 'Context:' );

		if ( 'product_cat' === $target ) {
			$lines[] = sprintf( '- Category: %s', (string) ( $context['product_title'] ?? '' ) );
			$lines[] = sprintf( '- Category path: %s', (string) ( $context['categories'] ?? '' ) );
			$lines[] = sprintf( '- Image role: %s', (string) ( $context['role'] ?? 'Category banner' ) );
		} elseif ( 'page' === $target ) {
			$lines[] = sprintf( '- Page: %s', (string) ( $context['product_title'] ?? '' ) );
			$lines[] = sprintf( '- Image role: %s', (string) ( $context['role'] ?? 'Page image' ) );
		} else {
			$title    = trim( (string) ( $context['product_title'] ?? '' ) );
			$category = trim( (string) ( $context['categories'] ?? '' ) );

			$lines[] = sprintf( '- Item: %s', '' !== $title ? $title : 'unavailable' );
			$lines[] = sprintf( '- Category: %s', '' !== $category ? $category : 'unavailable' );
			$lines[] = sprintf( '- Image role: %s', (string) ( $context['role'] ?? 'Image' ) );

			if ( ! empty( $context['attributes'] ) ) {
				$lines[] = sprintf( '- Attributes: %s', (string) $context['attributes'] );
			}
		}

		// The filename is the one piece of context that is usually noise: it leaks a
		// camera name, a SKU or a slug into the description. Kept last and labelled
		// as a hint, never as a fact.
		$filename = trim( (string) ( $context['filename'] ?? '' ) );
		if ( '' !== $filename ) {
			$lines[] = sprintf( '- Filename (use only as a hint, do not repeat it): %s', $filename );
		}

		return implode( "\n", $lines );
	}

	/**
	 * Append a character-limit hint to a closing instruction.
	 *
	 * The hint is added in plain English so every model can follow it regardless
	 * of how it handles tokens. It goes at the end of the instruction so it does
	 * not break the sentence that came before it.
	 *
	 * @param string $instruction Base instruction.
	 * @param int    $max_length  Maximum character count from settings.
	 * @return string
	 */
	private static function append_length_hint( string $instruction, int $max_length ): string {
		if ( $max_length <= 0 ) {
			return $instruction;
		}

		return rtrim( $instruction, '.' )
			. sprintf( ' Keep the response under %d characters.', $max_length );
	}

	/**
	 * Fallback closing line, used when a preset has no instruction of its own.
	 *
	 * @return string
	 */
	private static function generic_instruction(): string {
		return 'Inspect the image and write its alternative text.';
	}

	/**
	 * Fill the tag placeholders of a custom user prompt.
	 *
	 * @param string               $template Template.
	 * @param array<string, mixed> $context  Image context.
	 * @param array<string, mixed> $settings Settings.
	 * @return string
	 */
	private static function render_template( string $template, array $context, array $settings ): string {
		$profile = SiteProfile::stored_profile( $settings );

		$replacements = array(
			'{PRODUCT_TITLE}'       => (string) ( $context['product_title'] ?? '' ),
			'{PRODUCT_CATEGORIES}'  => (string) ( $context['categories'] ?? '' ),
			'{IMAGE_FILENAME}'      => (string) ( $context['filename'] ?? '' ),
			'{FEATURED_OR_GALLERY}' => (string) ( $context['role'] ?? '' ),
			'{ATTRIBUTES}'          => (string) ( $context['attributes'] ?? '' ),
			'{SITE_NAME}'           => is_array( $profile ) ? (string) ( $profile['name'] ?? '' ) : (string) get_bloginfo( 'name' ),
			'{SITE_LANGUAGE}'       => is_array( $profile ) ? (string) ( $profile['language_name'] ?? 'English' ) : 'English',
		);

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
	}

	/**
	 * System prompt used when a preset cannot produce one.
	 *
	 * @return string
	 */
	private static function fallback_system(): string {
		$general = Presets::get( Presets::GENERAL );

		return (string) ( $general['system'] ?? 'Write a short, descriptive alternative text for the image. Output only the text.' );
	}

	/**
	 * The preset saved in settings, defaulted and validated.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return string
	 */
	private static function preset_id( array $settings ): string {
		$preset_id = (string) ( $settings['prompt_preset'] ?? Presets::default_id() );

		return null === Presets::get( $preset_id ) ? Presets::default_id() : $preset_id;
	}
}
