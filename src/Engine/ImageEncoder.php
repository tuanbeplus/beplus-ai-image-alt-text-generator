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
	 * Encode attachment image into Base64 and URL payload.
	 *
	 * Sends the `medium_large` intermediate (768px) when WordPress has generated
	 * it. That size stays readable for vision models and is smaller than `large`.
	 * Falls back to `large`, then the original file. The returned URL matches the
	 * file that was encoded, so URL mode and Base64 mode send the same size.
	 *
	 * @param int    $attachment_id WordPress attachment ID.
	 * @param string $size          Preferred image size. Default `medium_large`.
	 * @return array{success: bool, attachment_id: int, url: string, mime_type: string, base64_clean: string, data_uri: string, filename: string, error?: string}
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
		$filename  = basename( $file_path );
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
