<?php
/**
 * Presets — the prompt formulas offered in Brand Rules & Presets.
 *
 * Four presets ship with the plugin. Each one owns its system prompt, the closing
 * instruction of the user prompt, its character limit hint and the list of terms it
 * forbids. Nothing site-specific lives here: the store vocabulary belongs to
 * `SiteProfile`, which is generated from the install that runs the plugin (D-040).
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Engine
 */

namespace BeplusAiImageAltTextGenerator\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of prompt presets.
 */
final class Presets {

	/**
	 * General SEO & accessibility. The default, and the only preset that makes an
	 * assumption about nothing but "there is an image on a website".
	 */
	public const GENERAL = 'general';

	/**
	 * Product photography on an online store.
	 */
	public const ECOMMERCE = 'ecommerce';

	/**
	 * Generated from the current install by `SiteProfile`.
	 */
	public const SITE_BRAND = 'site_brand';

	/**
	 * User-supplied system and user prompts.
	 */
	public const CUSTOM = 'custom';

	/**
	 * Filter hook for the preset registry.
	 */
	public const FILTER = 'beplus_alt_text.presets';

	/**
	 * System prompt for the general preset.
	 *
	 * Kept deliberately free of e-commerce language: this is what a blog, a
	 * portfolio, a corporate site and a shop all get by default.
	 *
	 * @return string
	 */
	private static function general_system(): string {
		return "You write alternative text for images on a website.\n"
			. "The reader is someone using a screen reader who cannot see the image.\n"
			. "Rules:\n"
			. "1. One sentence. Describe what matters, in the order a reader needs it.\n"
			. "2. Describe what is visible. Do not guess intent, mood, brand or price.\n"
			. "3. Do not repeat the filename, the page title or a nearby caption.\n"
			. "4. Never open with Image of, Photo of, Picture of or Graphic of.\n"
			. "5. If the image is purely decorative, describe it plainly anyway.\n"
			. '6. Output only the alt text: no quotes, no labels, no trailing punctuation wrapper.';
	}

	/**
	 * System prompt for the e-commerce preset.
	 *
	 * Written around what a product photo actually has to communicate: item type,
	 * distinguishing attributes, and the specific detail when the shot is a close-up.
	 *
	 * @return string
	 */
	private static function ecommerce_system(): string {
		return "You write alternative text for product photography on an online store.\n"
			. "The reader is a shopper using a screen reader.\n"
			. "Rules:\n"
			. "1. Lead with the product type, then the attributes that tell products apart:\n"
			. "   colour, material, pattern, silhouette and notable construction details.\n"
			. "2. For a close-up or detail shot, name the part shown (zip, sole, label,\n"
			. "   clasp, stitching, print) instead of repeating the product name.\n"
			. "3. Describe only what the photograph shows. Never state or imply age,\n"
			. "   condition, origin, authenticity or licensing.\n"
			. "4. Never invent a brand, size, price, discount or stock status.\n"
			. "5. One sentence. No keyword stuffing. Never open with Image of or Photo of.\n"
			. '6. Output only the alt text: no quotes, no labels, no preamble.';
	}

	/**
	 * Every preset, keyed by id.
	 *
	 * `system` is null for the two presets whose prompt depends on stored settings.
	 * `instruction` closes the user prompt, after the context block.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		$presets = array(
			self::GENERAL    => array(
				'label'       => __( 'General SEO & Accessibility (any website)', 'beplus-ai-image-alt-text-generator' ),
				'description' => __( 'Works on any site: describes the image for a screen-reader user and for image search. Makes no assumption about what the site sells.', 'beplus-ai-image-alt-text-generator' ),
				'system'      => self::general_system(),
				'instruction' => 'Inspect the image and write its alternative text.',
				'prohibited'  => array(),
				'max_length'  => 125,
			),
			self::ECOMMERCE  => array(
				'label'       => __( 'E-commerce Product Photography', 'beplus-ai-image-alt-text-generator' ),
				'description' => __( 'For shops: names the product type and the attributes that distinguish it, and handles detail shots without repeating the product name.', 'beplus-ai-image-alt-text-generator' ),
				'system'      => self::ecommerce_system(),
				'instruction' => 'Describe this product photograph so a shopper who cannot see it knows exactly what is shown.',
				'prohibited'  => array( 'authentic', 'official', 'licensed', 'genuine', 'counterfeit', 'replica', 'fake' ),
				'max_length'  => 125,
			),
			self::SITE_BRAND => array(
				'label'       => __( 'Current Site Brand (built from this site)', 'beplus-ai-image-alt-text-generator' ),
				'description' => __( 'Reads this site and writes a formula that fits it: its name, language, catalogue and vocabulary. Re-run the analysis whenever the site changes.', 'beplus-ai-image-alt-text-generator' ),
				'system'      => null,
				'instruction' => null,
				'prohibited'  => array(),
				'max_length'  => 125,
			),
			self::CUSTOM     => array(
				'label'       => __( 'Custom Prompt (define your own)', 'beplus-ai-image-alt-text-generator' ),
				'description' => __( 'Supplies your own system and user prompts. Available tags: {PRODUCT_TITLE}, {PRODUCT_CATEGORIES}, {IMAGE_FILENAME}, {FEATURED_OR_GALLERY}, {ATTRIBUTES}, {SITE_NAME}, {SITE_LANGUAGE}.', 'beplus-ai-image-alt-text-generator' ),
				'system'      => null,
				'instruction' => null,
				'prohibited'  => array(),
				'max_length'  => 125,
			),
		);

		/**
		 * Filter the available prompt presets.
		 *
		 * @param array<string, array<string, mixed>> $presets Preset definitions.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- own constant; the value is prefixed.
		$filtered = apply_filters( self::FILTER, $presets );

		return is_array( $filtered ) ? $filtered : $presets;
	}

	/**
	 * Every valid preset id.
	 *
	 * @return array<int, string>
	 */
	public static function ids(): array {
		return array_keys( self::all() );
	}

	/**
	 * One preset definition, or null when the id is unknown.
	 *
	 * @param string $id Preset id.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $id ): ?array {
		$all = self::all();

		return $all[ $id ] ?? null;
	}

	/**
	 * The default preset id.
	 *
	 * @return string
	 */
	public static function default_id(): string {
		return self::GENERAL;
	}

	/**
	 * Terms a preset forbids, before the user's own additions are merged in.
	 *
	 * `site_brand` derives its list from the analysed profile, because whether
	 * "authentic" is a risky word depends on what the site actually sells.
	 *
	 * @param string                    $id      Preset id.
	 * @param array<string, mixed>|null $profile Analysed site profile.
	 * @return array<int, string>
	 */
	public static function prohibited_for( string $id, ?array $profile = null ): array {
		if ( self::SITE_BRAND === $id ) {
			return is_array( $profile ) ? SiteProfile::suggested_prohibited( $profile ) : array();
		}

		$preset = self::get( $id );

		if ( ! $preset || ! is_array( $preset['prohibited'] ) ) {
			return array();
		}

		return array_values( array_map( 'strval', $preset['prohibited'] ) );
	}

	/**
	 * Whether a preset needs a site analysis before it can produce a prompt.
	 *
	 * @param string $id Preset id.
	 * @return bool
	 */
	public static function needs_site_profile( string $id ): bool {
		return self::SITE_BRAND === $id;
	}
}
