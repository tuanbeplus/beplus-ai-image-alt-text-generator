<?php
/**
 * ImageEncoder — Prepares attachment files as URLs or Base64 streams for AI.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Engine
 */

namespace BeplusAiImageAltTextGenerator\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ImageEncoder {

	/**
	 * MIME types every supported vision API accepts as-is.
	 *
	 * Anything outside this list must be converted (or skipped) before it is
	 * sent: `image/svg+xml` and `image/avif` are rejected with
	 * `invalid_media` ("An image or video URL did not return that kind of
	 * media") by OpenAI, Gemini and Anthropic alike.
	 */
	public const VISION_MIME_TYPES = array(
		'image/png',
		'image/jpeg',
		'image/jpg',
		'image/webp',
		'image/gif',
	);

	/**
	 * Rasterise an unsupported image into PNG or JPEG bytes.
	 *
	 * Only raster formats GD or Imagick can decode are handled here; SVG needs a
	 * dedicated path (see `svg_payload()`).
	 *
	 * @param string $file_path Source file.
	 * @param string $mime_type Source MIME type.
	 * @param int    $max_edge  Longest edge of the result.
	 * @return array{bytes: string, mime_type: string}|null Null when decoding is unavailable.
	 */
	public static function rasterize( string $file_path, string $mime_type, int $max_edge = 768 ): ?array {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return null;
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- GD warns on undecodable input and the result is checked.
		$image = @imagecreatefromstring( (string) file_get_contents( $file_path ) );

		if ( ! $image ) {
			return null;
		}

		return self::encode_gd_image( $image, $max_edge );
	}

	/**
	 * Encode a GD resource, downscaled and recompressed for the API.
	 *
	 * JPEG is used when the image is opaque (it is ~35% smaller than PNG for a
	 * photo); PNG is kept when transparency would be lost.
	 *
	 * @param resource|\GdImage $image    Source image.
	 * @param int               $max_edge Longest edge.
	 * @return array{bytes: string, mime_type: string}
	 */
	private static function encode_gd_image( $image, int $max_edge ): array {
		$width  = imagesx( $image );
		$height = imagesy( $image );

		$scale         = $width > 0 && $height > 0 ? min( 1, $max_edge / max( $width, $height ) ) : 1;
		$target_width  = max( 1, (int) round( $width * $scale ) );
		$target_height = max( 1, (int) round( $height * $scale ) );

		$canvas = imagecreatetruecolor( $target_width, $target_height );

		if ( ! $canvas ) {
			ob_start();
			imagejpeg( $image, null, 85 );
			$bytes = (string) ob_get_clean();
			imagedestroy( $image );

			return array(
				'bytes'     => $bytes,
				'mime_type' => 'image/jpeg',
			);
		}

		// Keep transparency: a subject cut out on a white background tells the
		// model something different from a black one.
		$has_alpha = self::has_alpha( $image );

		if ( $has_alpha ) {
			imagealphablending( $canvas, false );
			imagesavealpha( $canvas, true );
			$transparent = imagecolorallocatealpha( $canvas, 0, 0, 0, 127 );
			imagefilledrectangle( $canvas, 0, 0, $target_width, $target_height, $transparent );
		}

		imagecopyresampled( $canvas, $image, 0, 0, 0, 0, $target_width, $target_height, $width, $height );
		imagedestroy( $image );

		ob_start();

		if ( $has_alpha ) {
			imagepng( $canvas, null, 7 );
			$mime = 'image/png';
		} else {
			imagejpeg( $canvas, null, 85 );
			$mime = 'image/jpeg';
		}

		$bytes = (string) ob_get_clean();
		imagedestroy( $canvas );

		return array(
			'bytes'     => $bytes,
			'mime_type' => $mime,
		);
	}

	/**
	 * Whether a GD image actually uses transparency.
	 *
	 * Palette images report alpha only through their colour table, which is why
	 * `imagecolortransparent()` is checked as well.
	 *
	 * @param resource|\GdImage $image Image resource.
	 * @return bool
	 */
	private static function has_alpha( $image ): bool {
		if ( ! function_exists( 'imageistruecolor' ) || ! imageistruecolor( $image ) ) {
			return false !== imagecolortransparent( $image );
		}

		return imagecolorat( $image, 0, 0 ) !== false
			&& 0 !== ( imagecolorsforindex( $image, imagecolorat( $image, 0, 0 ) )['alpha'] ?? 0 );
	}

	/**
	 * Structure and labels read out of an SVG document.
	 *
	 * An SVG is XML, so everything a human would read is in the markup: `<title>`
	 * and `<desc>`, visible `<text>`, ARIA labels, the `<metadata>` block that
	 * Illustrator/Inkscape write, plus the shapes and their colours. When a host
	 * cannot rasterise SVG this is the only description available, so read all of
	 * it rather than the three obvious tags.
	 *
	 * @param string $file_path SVG file.
	 * @return array{title: string, desc: string, text: string, meta: string, aria: string, ids: array<int, string>, shapes: array<int, string>, colors: array<int, string>, width: int, height: int, full: string}
	 */
	public static function svg_description( string $file_path ): array {
		$empty = array(
			'title'  => '',
			'desc'   => '',
			'text'   => '',
			'meta'   => '',
			'aria'   => '',
			'ids'    => array(),
			'shapes' => array(),
			'colors' => array(),
			'width'  => 0,
			'height' => 0,
			'full'   => '',
		);

		$raw = (string) file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local uploaded file.

		if ( '' === trim( $raw ) ) {
			return $empty;
		}

		// SVG is attacker-controlled markup; LIBXML_NONET stops libxml fetching
		// external entities from a doctype.
		$previous = libxml_use_internal_errors( true );
		$dom      = new \DOMDocument();
		$loaded   = $dom->loadXML( $raw, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded || ! $dom->documentElement ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			return $empty;
		}

		$description = $empty;
		$root        = $dom->documentElement; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.

		// 1. Dimensions, so the description can state the orientation.
		$width  = self::svg_length( (string) $root->getAttribute( 'width' ) );
		$height = self::svg_length( (string) $root->getAttribute( 'height' ) );

		if ( ( $width <= 0 || $height <= 0 ) && '' !== $root->getAttribute( 'viewBox' ) ) {
			$box = preg_split( '/[\s,]+/', trim( $root->getAttribute( 'viewBox' ) ) );
			if ( is_array( $box ) && 4 === count( $box ) ) {
				$width  = $width > 0 ? $width : (int) round( (float) $box[2] );
				$height = $height > 0 ? $height : (int) round( (float) $box[3] );
			}
		}

		$description['width']  = $width;
		$description['height'] = $height;

		// 2. Explicit labels, in the order a screen reader would use them.
		$description['title'] = self::first_text( $dom, array( 'title' ) );
		$description['desc']  = self::first_text( $dom, array( 'desc' ) );

		// 3. Illustrator / Inkscape metadata (dc:title, dc:description, dc:subject).
		$meta = array();
		foreach ( array( 'http://purl.org/dc/elements/1.1/' ) as $ns ) {
			foreach ( array( 'title', 'description', 'subject' ) as $tag ) {
				$nodes = $dom->getElementsByTagNameNS( $ns, $tag );
				foreach ( $nodes as $node ) {
					$value = self::clean_text( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
					if ( '' !== $value ) {
						$meta[] = $value;
					}
				}
			}
		}
		$description['meta'] = implode( ' ', array_unique( $meta ) );

		// 4. ARIA labels, and the text of any id they point at.
		$aria = array();
		$ids  = array();

		foreach ( $dom->getElementsByTagName( '*' ) as $node ) {
			if ( ! $node instanceof \DOMElement ) {
				continue;
			}

			$label = self::clean_text( $node->getAttribute( 'aria-label' ) );
			if ( '' !== $label ) {
				$aria[] = $label;
			}

			$labelled = trim( $node->getAttribute( 'aria-labelledby' ) );
			if ( '' !== $labelled ) {
				foreach ( preg_split( '/\s+/', $labelled ) as $target ) {
					$target = trim( $target );
					if ( '' === $target ) {
						continue;
					}

					$referenced = $dom->getElementById( $target );
					if ( $referenced ) {
						$value = self::clean_text( $referenced->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
						if ( '' !== $value ) {
							$aria[] = $value;
						}
					}
				}
			}
		}
		$description['aria'] = implode( ' ', array_unique( array_filter( $aria ) ) );

		// 5. Visible text anywhere in the document, not only direct <text>.
		$texts = array();
		foreach ( array( 'text', 'tspan', 'textPath' ) as $tag ) {
			foreach ( $dom->getElementsByTagName( $tag ) as $node ) {
				$value = self::clean_text( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				if ( '' !== $value ) {
					$texts[] = $value;
				}
			}
		}
		$description['text'] = implode( ' ', array_unique( $texts ) );

		// 6. Shape kinds, colours and semantic id/class tokens.
		$shape_tags = array( 'path', 'rect', 'circle', 'ellipse', 'polygon', 'polyline', 'line', 'image', 'use', 'g' );
		$shape_hits = array();
		$colors     = array();
		$id_tokens  = array();

		foreach ( $dom->getElementsByTagName( '*' ) as $node ) {
			if ( ! $node instanceof \DOMElement ) {
				continue;
			}

			$tag = strtolower( $node->tagName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.

			if ( in_array( $tag, $shape_tags, true ) && 'g' !== $tag ) {
				$shape_hits[ $tag ] = ( $shape_hits[ $tag ] ?? 0 ) + 1;
			}

			foreach ( array( 'fill', 'stroke', 'stop-color' ) as $attribute ) {
				$value = trim( $node->getAttribute( $attribute ) );
				if ( '' !== $value ) {
					$colors[] = $value;
				}
			}

			$style = (string) $node->getAttribute( 'style' );
			if ( '' !== $style && preg_match_all( '/(?:fill|stroke|stop-color)\s*:\s*([^;]+)/i', $style, $matches ) ) {
				foreach ( $matches[1] as $value ) {
					$colors[] = trim( $value );
				}
			}

			// ids and classes are often the only human-authored words in an icon.
			foreach ( array( 'id', 'class' ) as $attribute ) {
				$value = trim( (string) $node->getAttribute( $attribute ) );
				if ( '' === $value ) {
					continue;
				}

				foreach ( preg_split( '/[\s,_]+/', $value ) as $token ) {
					$token = strtolower( trim( (string) preg_replace( '/([a-z])([A-Z])/', '$1 $2', $token ) ) );
					if ( strlen( $token ) >= 3 && preg_match( '/^[a-z][a-z0-9-]{2,}$/', $token ) ) {
						$id_tokens[] = str_replace( '-', ' ', $token );
					}
				}
			}
		}

		// Drop library noise ("layer", "clip0", "svg2") but keep real words.
		$noise = array( 'layer', 'layer 1', 'clip', 'clip path', 'defs', 'svg', 'group', 'root', 'path', 'shape', 'g', 'rect', 'artboard', 'unnamed', 'untitled' );
		$id_tokens = array_values(
			array_filter(
				array_unique( $id_tokens ),
				static function ( $token ) use ( $noise ) {
					return ! in_array( $token, $noise, true ) && ! preg_match( '/^(layer|clip|group|svg|path|rect|artboard)[\s-]?\d*$/', $token );
				}
			)
		);
		$description['ids'] = array_slice( $id_tokens, 0, 6 );

		$description['shapes'] = array_keys( $shape_hits );

		$friendly = array();

		foreach ( $colors as $value ) {
			$name = self::color_name( $value );
			if ( '' !== $name ) {
				$friendly[] = $name;
			}
		}

		if ( ! empty( $friendly ) ) {
			$description['colors'] = array_slice( array_values( array_unique( $friendly ) ), 0, 4 );
		}

		$description['full'] = self::compose_svg_description( $description );

		return $description;
	}

	/**
	 * Readable description of an SVG document.
	 *
	 * @param string $file_path SVG file.
	 * @return string Description, or an empty string when the file is unreadable.
	 */
	public static function svg_text( string $file_path ): string {
		$description = self::svg_description( $file_path );

		return (string) $description['full'];
	}

	/**
	 * Build the final sentence from the collected parts.
	 *
	 * Explicit labels win; structure is only described when the author left no
	 * words at all, because "blue icon, 64x64" is a last resort, not a good
	 * description.
	 *
	 * @param array<string, mixed> $description Collected parts.
	 * @return string
	 */
	private static function compose_svg_description( array $description ): string {
		$explicit = array();

		foreach ( array( 'title', 'desc', 'meta', 'aria', 'text' ) as $key ) {
			$value = trim( (string) ( $description[ $key ] ?? '' ) );
			if ( '' !== $value ) {
				$explicit[] = $value;
			}
		}

		// Keep fragment texts in one sentence without repeating identical strings.
		$explicit = array_values( array_unique( $explicit ) );

		$parts = array();
		$words = array();

		if ( ! empty( $explicit ) ) {
			$words[] = implode( '. ', $explicit );
		}

		// Names from ids/classes are human words: "logo", "basket", "shipping".
		if ( ! empty( $description['ids'] ) ) {
			$words[] = implode( ', ', array_slice( (array) $description['ids'], 0, 4 ) );
		}

		$colors = array_slice( (array) $description['colors'], 0, 2 );

		// Structure only when there is nothing else to say.
		if ( empty( $words ) ) {
			$shape_label = self::shape_phrase( (array) $description['shapes'] );
			$color_label = implode( ' and ', $colors );

			$sentence = '';
			if ( '' !== $color_label ) {
				$sentence .= $color_label . ' ';
			}
			$sentence .= $shape_label;

			$orientation = self::orientation_phrase( (int) $description['width'], (int) $description['height'] );
			if ( '' !== $orientation ) {
				$sentence .= ', ' . $orientation;
			}

			$words[] = trim( $sentence );
		} elseif ( ! empty( $colors ) && self::color_adds_detail( $colors ) ) {
			// Labels already say what the thing is; colour is only worth adding
			// when it is a real brand/foreground colour, not a white backdrop.
			$labels_text = strtolower( implode( ' ', $words ) );

			// "Green hexagon badge. in green." is noise: skip a colour the label
			// already names.
			$colors = array_values(
				array_filter(
					$colors,
					static function ( $color ) use ( $labels_text ) {
						return false === strpos( $labels_text, $color );
					}
				)
			);

			if ( ! empty( $colors ) ) {
				// Continuation, not a new sentence: "badge, in green." reads
				// correctly, whereas "badge. In green." reads like a fragment.
				$words[ count( $words ) - 1 ] = rtrim( (string) $words[ count( $words ) - 1 ], ". \t" ) . ', in ' . implode( ' and ', $colors );
			}
		}

		$parts = array_values( array_filter( array_map( 'trim', $words ) ) );

		// A label usually already ends in a full stop; joining with ". " would
		// produce "badge. in green".
		$sentence = '';
		foreach ( $parts as $index => $part ) {
			if ( 0 === $index ) {
				$sentence = $part;
				continue;
			}

			$sentence = rtrim( $sentence, ". \t" ) . '. ' . $part;
		}

		$sentence = self::clean_text( $sentence );

		// Only one sentence fragment: keep it, but close it like a sentence.
		if ( '' !== $sentence && ! preg_match( '/[.!?]$/u', $sentence ) ) {
			$sentence .= '.';
		}

		return $sentence;
	}

	/**
	 * Whether a colour list says something a reader would use.
	 *
	 * A white or transparent backdrop is the default canvas, not a description.
	 * If every colour is neutral the sentence is better without it.
	 *
	 * @param array<int, string> $colors Plain colour names.
	 * @return bool
	 */
	private static function color_adds_detail( array $colors ): bool {
		foreach ( $colors as $color ) {
			if ( ! in_array( $color, array( 'white', 'black', 'gray' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Human phrase for the shapes found.
	 *
	 * @param array<int, string> $shapes Shape tags present.
	 * @return string
	 */
	private static function shape_phrase( array $shapes ): string {
		$labels = array(
			'circle'   => __( 'circular', 'beplus-ai-image-alt-text-generator' ),
			'ellipse'  => __( 'oval', 'beplus-ai-image-alt-text-generator' ),
			'rect'     => __( 'rectangular', 'beplus-ai-image-alt-text-generator' ),
			'polygon'  => __( 'angular', 'beplus-ai-image-alt-text-generator' ),
			'polyline' => __( 'line-drawn', 'beplus-ai-image-alt-text-generator' ),
			'path'     => __( 'illustrated', 'beplus-ai-image-alt-text-generator' ),
			'image'    => __( 'image-filled', 'beplus-ai-image-alt-text-generator' ),
			'use'      => __( 'component', 'beplus-ai-image-alt-text-generator' ),
		);

		$found = array();
		foreach ( $shapes as $shape ) {
			if ( isset( $labels[ $shape ] ) ) {
				$found[] = $labels[ $shape ];
			}
		}

		$found = array_values( array_unique( $found ) );

		if ( empty( $found ) ) {
			return __( 'vector graphic', 'beplus-ai-image-alt-text-generator' );
		}

		return implode( ' ', array_slice( $found, 0, 2 ) ) . ' ' . __( 'vector graphic', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * Orientation phrase for a size.
	 *
	 * @param int $width  Width in pixels.
	 * @param int $height Height in pixels.
	 * @return string
	 */
	private static function orientation_phrase( int $width, int $height ): string {
		if ( $width <= 0 || $height <= 0 ) {
			return '';
		}

		$ratio = $width / $height;

		if ( $ratio > 1.15 ) {
			return __( 'landscape format', 'beplus-ai-image-alt-text-generator' );
		}

		if ( $ratio < 0.87 ) {
			return __( 'portrait format', 'beplus-ai-image-alt-text-generator' );
		}

		return __( 'square format', 'beplus-ai-image-alt-text-generator' );
	}

	/**
	 * Map a CSS colour value to a plain name.
	 *
	 * Alt text says "blue", not "#007cba"; the exact hex is noise a reader cannot
	 * use.
	 *
	 * @param string $value Raw colour value.
	 * @return string Plain name, or an empty string for unusable values.
	 */
	private static function color_name( string $value ): string {
		$value = strtolower( trim( $value ) );

		if ( '' === $value || 'none' === $value || 'transparent' === $value || 'currentcolor' === $value ) {
			return '';
		}

		if ( 0 === strpos( $value, 'url(' ) ) {
			// A gradient reference is a paint server, not a colour name.
			return '';
		}

		$named = array(
			'black'  => array( 'black', 'silver', 'gray', 'grey' ),
			'white'  => array( 'white', 'whitesmoke', 'ivory', 'snow' ),
			'red'    => array( 'red', 'crimson', 'firebrick', 'darkred' ),
			'orange' => array( 'orange', 'coral', 'tomato', 'orangered' ),
			'yellow' => array( 'yellow', 'gold', 'khaki' ),
			'green'  => array( 'green', 'lime', 'seagreen', 'forestgreen', 'olive' ),
			'blue'   => array( 'blue', 'navy', 'royalblue', 'dodgerblue', 'steelblue', 'teal', 'cyan', 'aqua' ),
			'purple' => array( 'purple', 'violet', 'indigo', 'magenta' ),
			'pink'   => array( 'pink', 'hotpink', 'salmon' ),
			'brown'  => array( 'brown', 'maroon', 'chocolate', 'sienna', 'tan' ),
		);

		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value, $hex ) ) {
			$hex = $hex[1];

			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}

			$r = hexdec( substr( $hex, 0, 2 ) );
			$g = hexdec( substr( $hex, 2, 2 ) );
			$b = hexdec( substr( $hex, 4, 2 ) );

			return self::rgb_to_name( (int) $r, (int) $g, (int) $b );
		}

		if ( preg_match( '/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/', $value, $rgb ) ) {
			return self::rgb_to_name( (int) $rgb[1], (int) $rgb[2], (int) $rgb[3] );
		}

		foreach ( $named as $canonical => $aliases ) {
			if ( in_array( $value, $aliases, true ) ) {
				return $canonical;
			}
		}

		if ( preg_match( '/^[a-z]+$/', $value ) && strlen( $value ) <= 20 ) {
			return $value;
		}

		return '';
	}

	/**
	 * Nearest plain colour name for an RGB triplet.
	 *
	 * @param int $r Red 0-255.
	 * @param int $g Green 0-255.
	 * @param int $b Blue 0-255.
	 * @return string
	 */
	private static function rgb_to_name( int $r, int $g, int $b ): string {
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );

		if ( $max - $min <= 28 ) {
			if ( $max >= 230 ) {
				return 'white';
			}
			if ( $max <= 45 ) {
				return 'black';
			}
			return 'gray';
		}

		// Hue in degrees.
		$delta = $max - $min;
		if ( $max === $r ) {
			$hue = 60 * fmod( ( $g - $b ) / $delta, 6 );
		} elseif ( $max === $g ) {
			$hue = 60 * ( ( $b - $r ) / $delta + 2 );
		} else {
			$hue = 60 * ( ( $r - $g ) / $delta + 4 );
		}

		if ( $hue < 0 ) {
			$hue += 360;
		}

		if ( $hue < 15 || $hue >= 345 ) {
			return 'red';
		}
		if ( $hue < 40 ) {
			return 'orange';
		}
		if ( $hue < 70 ) {
			return 'yellow';
		}
		if ( $hue < 165 ) {
			return 'green';
		}
		if ( $hue < 200 ) {
			return 'teal';
		}
		if ( $hue < 260 ) {
			return 'blue';
		}
		if ( $hue < 320 ) {
			return 'purple';
		}

		return 'pink';
	}

	/**
	 * First non-empty text among the given tags.
	 *
	 * @param \DOMDocument       $dom  Document.
	 * @param array<int, string> $tags Tag names.
	 * @return string
	 */
	private static function first_text( \DOMDocument $dom, array $tags ): string {
		foreach ( $tags as $tag ) {
			foreach ( $dom->getElementsByTagName( $tag ) as $node ) {
				$value = self::clean_text( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				if ( '' !== $value ) {
					return $value;
				}
			}
		}

		return '';
	}

	/**
	 * Collapse whitespace in an extracted string.
	 *
	 * @param string $value Raw text.
	 * @return string
	 */
	private static function clean_text( string $value ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
	}

	/**
	 * Parse an SVG length attribute to pixels.
	 *
	 * @param string $value Raw value, e.g. "64", "64px", "10cm".
	 * @return int
	 */
	private static function svg_length( string $value ): int {
		$value = trim( $value );

		if ( '' === $value || 0 === strpos( $value, '%' ) ) {
			return 0;
		}

		return (int) round( (float) $value );
	}


	/**
	 * Whether a MIME type can be sent to a vision API without conversion.
	 *
	 * @param string $mime_type MIME type.
	 * @return bool
	 */
	public static function is_vision_supported( string $mime_type ): bool {
		return in_array( strtolower( $mime_type ), self::VISION_MIME_TYPES, true );
	}

	/**
	 * Turn an unsupported image into a payload a vision API accepts.
	 *
	 * AVIF/HEIC and other raster formats go through GD or Imagick. SVG cannot be
	 * rasterised unless the host has Imagick with SVG support; when it does not,
	 * the document's own `<title>` / `<desc>` / `<text>` is returned as text so
	 * the caller can skip the API and still write something useful.
	 *
	 * @param string $file_path Source file.
	 * @param string $mime_type Source MIME type.
	 * @return array{success: bool, bytes: string, mime_type: string, error: string, text: string}
	 */
	private static function convert_unsupported( string $file_path, string $mime_type ): array {
		$failed = static function ( string $message ): array {
			return array(
				'success'   => false,
				'bytes'     => '',
				'mime_type' => '',
				'error'     => $message,
				'text'      => '',
			);
		};

		// 1. SVG: try Imagick, then fall back to the document's own text.
		if ( 'image/svg+xml' === $mime_type || 'image/svg' === $mime_type ) {
			$raster = self::rasterize_with_imagick( $file_path );

			if ( null !== $raster ) {
				return array(
					'success'   => true,
					'bytes'     => $raster['bytes'],
					'mime_type' => $raster['mime_type'],
					'error'     => '',
					'text'      => '',
				);
			}

			// No rasteriser. An SVG is XML, so its own `<title>` / `<desc>` /
			// `<text>` is a usable description without any API call.
			$text = self::svg_text( $file_path );

			if ( '' !== $text ) {
				return array(
					'success'   => true,
					'bytes'     => '',
					'mime_type' => 'image/svg+xml',
					'error'     => '',
					'text'      => $text,
				);
			}

			return $failed(
				__( 'SVG cannot be sent to the AI provider and this server cannot convert it (the Imagick extension is missing). The SVG also has no <title>, <desc> or <text> to use instead. Add one, or upload a PNG.', 'beplus-ai-image-alt-text-generator' )
			);
		}

		// 2. Other raster formats (AVIF, HEIC, BMP, TIFF): GD first, Imagick next.
		$raster = self::rasterize( $file_path, $mime_type );

		if ( null === $raster ) {
			$raster = self::rasterize_with_imagick( $file_path );
		}

		if ( null !== $raster ) {
			return array(
				'success'   => true,
				'bytes'     => $raster['bytes'],
				'mime_type' => $raster['mime_type'],
				'error'     => '',
				'text'      => '',
			);
		}

		// 3. Unknown format: the model cannot see it.
		return $failed(
			sprintf(
				/* translators: %s: MIME type, e.g. image/avif */
				__( 'The AI provider cannot read %s files, and this server has no image library able to convert them. Upload a PNG, JPEG, WebP or GIF instead.', 'beplus-ai-image-alt-text-generator' ),
				$mime_type
			)
		);
	}

	/**
	 * Rasterise with Imagick, when the extension can read the format.
	 *
	 * @param string $file_path Source file.
	 * @return array{bytes: string, mime_type: string}|null Null when unavailable.
	 */
	private static function rasterize_with_imagick( string $file_path ): ?array {
		if ( ! class_exists( '\Imagick' ) || ! is_readable( $file_path ) ) {
			return null;
		}

		try {
			$imagick = new \Imagick( $file_path );

			// A transparent background keeps cut-outs honest.
			$imagick->setImageBackgroundColor( new \ImagickPixel( 'transparent' ) );
			$imagick->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );

			$width  = $imagick->getImageWidth();
			$height = $imagick->getImageHeight();

			if ( $width > 768 || $height > 768 ) {
				$imagick->thumbnailImage( 768, 768, true );
			}

			$imagick->setImageFormat( 'png' );

			return array(
				'bytes'     => $imagick->getImageBlob(),
				'mime_type' => 'image/png',
			);
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Encode attachment image into Base64 and URL payload.
	 *
	 * Sends the `medium_large` intermediate (768px) when WordPress has generated
	 * it. That size stays readable for vision models and is smaller than `large`.
	 * Falls back to `large`, then the original file. The returned URL matches the
	 * file that was encoded, so URL mode and Base64 mode send the same size.
	 *
	 * @param int    $attachment_id WordPress attachment ID.
	 * @param string $size          Preferred image size. Default `medium_large`.
	 * @return array{success: bool, attachment_id: int, url: string, mime_type: string, base64_clean: string, data_uri: string, filename: string, text?: string, source?: string, converted?: bool, error?: string, error_kind?: string}
	 */
	public static function encode_attachment( int $attachment_id, string $size = 'medium_large' ): array {
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return array(
				'success'       => false,
				'attachment_id' => $attachment_id,
				'url'           => '',
				'mime_type'     => '',
				'base64_clean'  => '',
				'data_uri'      => '',
				'filename'      => '',
				'error'         => __( 'Attachment is not an image.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$file_path = get_attached_file( $attachment_id );
		$url       = wp_get_attachment_url( $attachment_id ) ?: '';

		$candidates = array( $size );
		if ( 'medium_large' === $size ) {
			$candidates[] = 'large';
		}

		$image_meta = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $image_meta ) && ! empty( $file_path ) ) {
			foreach ( $candidates as $candidate ) {
				if ( empty( $image_meta['sizes'][ $candidate ]['file'] ) ) {
					continue;
				}

				$sized_file = path_join( dirname( $file_path ), $image_meta['sizes'][ $candidate ]['file'] );
				if ( ! file_exists( $sized_file ) ) {
					continue;
				}

				$file_path = $sized_file;
				$sized_url = wp_get_attachment_image_url( $attachment_id, $candidate );
				if ( is_string( $sized_url ) && '' !== $sized_url ) {
					$url = $sized_url;
				}
				break;
			}
		}

		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return array(
				'success'       => false,
				'attachment_id' => $attachment_id,
				'url'           => $url,
				'mime_type'     => '',
				'base64_clean'  => '',
				'data_uri'      => '',
				'filename'      => basename( (string) $url ),
				'error'         => __( 'Attachment file does not exist on disk.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$checked   = wp_check_filetype( $file_path );
		$mime_type = ! empty( $checked['type'] ) ? $checked['type'] : ( get_post_mime_type( $attachment_id ) ?: 'image/jpeg' );

		// WordPress does not know SVG, so `wp_check_filetype()` returns nothing
		// for it and the attachment's own MIME type has to win.
		$post_mime = (string) get_post_mime_type( $attachment_id );
		if ( 'image/svg+xml' === $post_mime || 'image/svg' === $post_mime ) {
			$mime_type = 'image/svg+xml';
		}

		$filename = basename( $file_path );

		// A file this large cannot be a useful vision payload: base64 makes it a third
		// larger before the request is even built, and the provider rejects it anyway.
		// Refuse before reading the bytes into memory.
		$max_source_bytes = 8 * MB_IN_BYTES;
		$source_size      = filesize( $file_path );

		if ( false !== $source_size && $source_size > $max_source_bytes ) {
			return array(
				'success'       => false,
				'attachment_id' => $attachment_id,
				'url'           => $url,
				'mime_type'     => $mime_type,
				'base64_clean'  => '',
				'data_uri'      => '',
				'filename'      => $filename,
				'error'         => sprintf(
					/* translators: 1: file size, 2: limit */
					__( 'This image is %1$s, over the %2$s limit for AI vision requests. Upload a smaller copy (the 768px version is enough).', 'beplus-ai-image-alt-text-generator' ),
					size_format( $source_size, 1 ),
					size_format( $max_source_bytes, 0 )
				),
				'error_kind'    => 'unsupported',
			);
		}

		// A vision API rejects SVG and AVIF with `invalid_media`. Convert what can
		// be converted, and report the rest instead of sending a doomed request.
		if ( ! self::is_vision_supported( $mime_type ) ) {
			$converted = self::convert_unsupported( $file_path, $mime_type );

			if ( ! $converted['success'] ) {
				return array(
					'success'       => false,
					'attachment_id' => $attachment_id,
					'url'           => $url,
					'mime_type'     => $mime_type,
					'base64_clean'  => '',
					'data_uri'      => '',
					'filename'      => $filename,
					'error'         => $converted['error'],
					'error_kind'    => 'unsupported',
				);
			}

			$mime_type = $converted['mime_type'];

			// SVG without a rasteriser yields text, not bytes: the caller writes
			// it directly and never calls the API.
			if ( '' !== $converted['text'] ) {
				return array(
					'success'       => true,
					'attachment_id' => $attachment_id,
					'url'           => '',
					'mime_type'     => $mime_type,
					'base64_clean'  => '',
					'data_uri'      => '',
					'filename'      => $filename,
					'text'          => $converted['text'],
					'source'        => 'svg_text',
				);
			}

			$raw_bytes = $converted['bytes'];

			return array(
				'success'       => true,
				'attachment_id' => $attachment_id,
				// A converted payload only exists in memory, so no public URL can
				// point at it: callers must use the Base64 form.
				'url'           => '',
				'mime_type'     => $mime_type,
				'base64_clean'  => base64_encode( $raw_bytes ),
				'data_uri'      => sprintf( 'data:%s;base64,%s', $mime_type, base64_encode( $raw_bytes ) ),
				'filename'      => $filename,
				'converted'     => true,
			);
		}

		$raw_bytes = file_get_contents( $file_path );

		if ( false === $raw_bytes || empty( $raw_bytes ) ) {
			return array(
				'success'       => false,
				'attachment_id' => $attachment_id,
				'url'           => $url,
				'mime_type'     => $mime_type,
				'base64_clean'  => '',
				'data_uri'      => '',
				'filename'      => $filename,
				'error'         => __( 'Failed to read attachment file bytes.', 'beplus-ai-image-alt-text-generator' ),
			);
		}

		$base64_clean = base64_encode( $raw_bytes );
		$data_uri     = sprintf( 'data:%s;base64,%s', $mime_type, $base64_clean );

		return array(
			'success'       => true,
			'attachment_id' => $attachment_id,
			'url'           => $url,
			'mime_type'     => $mime_type,
			'base64_clean'  => $base64_clean,
			'data_uri'      => $data_uri,
			'filename'      => $filename,
		);
	}
}
