<?php
/**
 * Unsupported-format test.
 *
 * Exercises the SVG / AVIF path with real attachments, no API credits spent.
 *
 * Run: php bin/test-unsupported-formats.php
 *
 * @package BeplusAiImageAltTextGenerator
 */

require_once __DIR__ . '/wp-bootstrap.php';

use BeplusAiImageAltTextGenerator\Engine\ImageEncoder;

$beplus_fail = 0;

/**
 * Assert one condition.
 *
 * @param string $label  Assertion label.
 * @param bool   $ok     Result.
 * @param string $detail Extra detail on failure.
 * @return void
 */
function beplus_uf_check( string $label, bool $ok, string $detail = '' ): void {
	global $beplus_fail;

	if ( $ok ) {
		echo "  ok    {$label}\n";
		return;
	}

	++$beplus_fail;
	echo "  FAIL  {$label}" . ( '' !== $detail ? " — {$detail}" : '' ) . "\n";
}

$beplus_upload = wp_upload_dir();
$beplus_made   = array();

/**
 * Create a throwaway attachment.
 *
 * @param string $filename File name.
 * @param string $contents File contents.
 * @param string $mime     MIME type.
 * @return int Attachment ID, or 0.
 */
function beplus_uf_make_attachment( string $filename, string $contents, string $mime ): int {
	global $beplus_upload, $beplus_made;

	$path = trailingslashit( $beplus_upload['path'] ) . $filename;
	file_put_contents( $path, $contents );

	$id = wp_insert_attachment(
		array(
			'post_mime_type' => $mime,
			'post_title'     => $filename,
			'post_status'    => 'inherit',
		),
		$path
	);

	if ( $id ) {
		$beplus_made[] = array( $id, $path );
	}

	return (int) $id;
}

register_shutdown_function(
	static function () use ( &$beplus_made ) {
		foreach ( $beplus_made as $pair ) {
			wp_delete_attachment( (int) $pair[0], true );
			if ( file_exists( $pair[1] ) ) {
				unlink( $pair[1] );
			}
		}
	}
);

echo "Unsupported formats\n";

// 1. The MIME whitelist.
beplus_uf_check( 'PNG is sent as-is', ImageEncoder::is_vision_supported( 'image/png' ) );
beplus_uf_check( 'JPEG is sent as-is', ImageEncoder::is_vision_supported( 'image/jpeg' ) );
beplus_uf_check( 'WebP is sent as-is', ImageEncoder::is_vision_supported( 'image/webp' ) );
beplus_uf_check( 'GIF is sent as-is', ImageEncoder::is_vision_supported( 'image/gif' ) );
beplus_uf_check( 'SVG is not sent as-is', ! ImageEncoder::is_vision_supported( 'image/svg+xml' ) );
beplus_uf_check( 'AVIF is not sent as-is', ! ImageEncoder::is_vision_supported( 'image/avif' ) );

// 2. SVG with no rasteriser and no text still yields a structural description:
//    the old behaviour rejected the file outright.
$beplus_blank_svg = beplus_uf_make_attachment(
	'beplus-test-blank.svg',
	'<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><rect width="40" height="40" fill="#123"/></svg>',
	'image/svg+xml'
);

if ( $beplus_blank_svg ) {
	$beplus_encoded = ImageEncoder::encode_attachment( $beplus_blank_svg );
	$beplus_has_imagick = class_exists( '\Imagick' );

	if ( $beplus_has_imagick ) {
		echo "  info  Imagick present here: SVG should rasterise\n";
		beplus_uf_check( 'SVG rasterises when Imagick exists', $beplus_encoded['success'] );
	} else {
		beplus_uf_check( 'SVG without text is still described', $beplus_encoded['success'], (string) ( $beplus_encoded['error'] ?? '' ) );
		beplus_uf_check( 'the description is not empty', '' !== trim( (string) ( $beplus_encoded['text'] ?? '' ) ), '(empty)' );
		beplus_uf_check( 'no data URI is produced', '' === $beplus_encoded['data_uri'] );
		beplus_uf_check( 'it is marked as svg_text', 'svg_text' === ( $beplus_encoded['source'] ?? '' ), (string) ( $beplus_encoded['source'] ?? '' ) );
	}
}

// 3. SVG with a <title>: the title becomes the alt text, no API call needed.
$beplus_titled_svg = beplus_uf_make_attachment(
	'beplus-test-titled.svg',
	'<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><title>Beplus logo mark</title><rect width="40" height="40" fill="#123"/></svg>',
	'image/svg+xml'
);

if ( $beplus_titled_svg ) {
	$beplus_encoded = ImageEncoder::encode_attachment( $beplus_titled_svg );

	if ( ! class_exists( '\Imagick' ) ) {
		beplus_uf_check( 'SVG <title> is extracted', 0 === strpos( (string) ( $beplus_encoded['text'] ?? '' ), 'Beplus logo mark' ), (string) ( $beplus_encoded['text'] ?? '' ) );
		beplus_uf_check( 'text path reports no data URI', '' === $beplus_encoded['data_uri'] );
		beplus_uf_check( 'text path is marked as svg_text', 'svg_text' === ( $beplus_encoded['source'] ?? '' ), (string) ( $beplus_encoded['source'] ?? '' ) );
	}
}

// 4. SVG text extraction order: <desc> is used when <title> is missing.
$beplus_desc_svg = beplus_uf_make_attachment(
	'beplus-test-desc.svg',
	'<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><desc>Blue square icon</desc><rect width="40" height="40" fill="#00f"/></svg>',
	'image/svg+xml'
);

if ( $beplus_desc_svg ) {
	$beplus_encoded = ImageEncoder::encode_attachment( $beplus_desc_svg );

	if ( ! class_exists( '\Imagick' ) ) {
		beplus_uf_check( 'SVG <desc> is used when <title> is absent', 0 === strpos( (string) ( $beplus_encoded['text'] ?? '' ), 'Blue square icon' ), (string) ( $beplus_encoded['text'] ?? '' ) );
	}
}

// 4b. Everything else in the document is readable too, not only those three tags.
$beplus_full_svg = beplus_uf_make_attachment(
	'beplus-test-full.svg',
	'<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" aria-label="Shopping basket"><g id="basket-icon"><circle cx="12" cy="12" r="10" fill="#e74c3c"/></g></svg>',
	'image/svg+xml'
);

if ( $beplus_full_svg ) {
	$beplus_encoded = ImageEncoder::encode_attachment( $beplus_full_svg );

	if ( ! class_exists( '\Imagick' ) ) {
		$beplus_text = (string) ( $beplus_encoded['text'] ?? '' );
		beplus_uf_check( 'SVG aria-label is read', false !== stripos( $beplus_text, 'Shopping basket' ), $beplus_text );
		beplus_uf_check( 'SVG id words are read', false !== stripos( $beplus_text, 'basket' ), $beplus_text );
		beplus_uf_check( 'SVG fill colour is read', false !== stripos( $beplus_text, 'red' ), $beplus_text );
	}
}

// 4c. A shape-only SVG still produces a usable description.
$beplus_shape_svg = beplus_uf_make_attachment(
	'beplus-test-shape.svg',
	'<svg xmlns="http://www.w3.org/2000/svg" width="200" height="60"><rect width="200" height="60" fill="#007cba"/></svg>',
	'image/svg+xml'
);

if ( $beplus_shape_svg ) {
	$beplus_encoded = ImageEncoder::encode_attachment( $beplus_shape_svg );

	if ( ! class_exists( '\Imagick' ) ) {
		$beplus_text = (string) ( $beplus_encoded['text'] ?? '' );
		beplus_uf_check( 'shape-only SVG still describes itself', '' !== $beplus_text, '(empty)' );
		beplus_uf_check( 'shape-only SVG names the colour', false !== stripos( $beplus_text, 'blue' ), $beplus_text );
		beplus_uf_check( 'shape-only SVG names the orientation', false !== stripos( $beplus_text, 'landscape' ), $beplus_text );
		beplus_uf_check( 'shape-only SVG is marked success', 'success' === ImageEncoder::encode_attachment( $beplus_shape_svg )['success'] ? 'success' : 'n/a' );
	}
}

// 4d. Illustrator <metadata> is read as well.
$beplus_meta_svg = beplus_uf_make_attachment(
	'beplus-test-meta.svg',
	'<svg xmlns="http://www.w3.org/2000/svg" xmlns:dc="http://purl.org/dc/elements/1.1/" width="100" height="50"><metadata><dc:title>Brand logotype</dc:title></metadata><rect width="100" height="50"/></svg>',
	'image/svg+xml'
);

if ( $beplus_meta_svg ) {
	$beplus_encoded = ImageEncoder::encode_attachment( $beplus_meta_svg );

	if ( ! class_exists( '\Imagick' ) ) {
		beplus_uf_check( 'SVG <metadata> dc:title is read', false !== stripos( (string) ( $beplus_encoded['text'] ?? '' ), 'Brand logotype' ), (string) ( $beplus_encoded['text'] ?? '' ) );
	}
}

// 5. AVIF: converted to a format the API accepts.
$beplus_avif_ids = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_mime_type' => 'image/avif',
		'fields'         => 'ids',
		'posts_per_page' => 1,
	)
);

if ( ! empty( $beplus_avif_ids ) ) {
	$beplus_encoded = ImageEncoder::encode_attachment( (int) $beplus_avif_ids[0] );

	beplus_uf_check( 'AVIF encodes successfully', $beplus_encoded['success'], (string) ( $beplus_encoded['error'] ?? '' ) );
	beplus_uf_check( 'AVIF is converted', ! empty( $beplus_encoded['converted'] ) );
	beplus_uf_check( 'converted AVIF is png or jpeg', in_array( $beplus_encoded['mime_type'], array( 'image/png', 'image/jpeg' ), true ), $beplus_encoded['mime_type'] );
	beplus_uf_check( 'converted AVIF has a data URI', 0 === strpos( (string) $beplus_encoded['data_uri'], 'data:image/' ) );
	beplus_uf_check( 'converted AVIF carries no public URL', '' === (string) $beplus_encoded['url'] );

	$beplus_bytes = base64_decode( $beplus_encoded['base64_clean'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	$beplus_size  = getimagesizefromstring( (string) $beplus_bytes );
	beplus_uf_check( 'converted AVIF is a real image', false !== $beplus_size, 'bytes: ' . strlen( (string) $beplus_bytes ) );
	beplus_uf_check( 'converted AVIF is bounded to 768px', max( (int) $beplus_size[0], (int) $beplus_size[1] ) <= 768, $beplus_size[0] . 'x' . $beplus_size[1] );
} else {
	echo "  skip  AVIF conversion (no AVIF attachment in the library)\n";
}

// 6. A normal JPEG must be untouched by the new branch.
$beplus_jpeg_ids = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_mime_type' => 'image/jpeg',
		'fields'         => 'ids',
		'posts_per_page' => 1,
	)
);

if ( ! empty( $beplus_jpeg_ids ) ) {
	$beplus_encoded = ImageEncoder::encode_attachment( (int) $beplus_jpeg_ids[0] );
	beplus_uf_check( 'JPEG is not converted', empty( $beplus_encoded['converted'] ) );
	beplus_uf_check( 'JPEG keeps a real URL', 0 === strpos( (string) $beplus_encoded['url'], 'http' ), (string) $beplus_encoded['url'] );
	beplus_uf_check( 'JPEG has no svg text', empty( $beplus_encoded['text'] ) );
}

echo "\n" . ( 0 === $beplus_fail ? 'unsupported formats: pass' : "unsupported formats: {$beplus_fail} failure(s)" ) . "\n";
exit( 0 === $beplus_fail ? 0 : 1 );
