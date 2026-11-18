<?php
/**
 * PromptBuilder — Assembles system & user prompts for AI Vision according to preset rules.
 *
 * @package BeplusAiImageAltTextGenerator
 * @subpackage Engine
 */

namespace BeplusAiImageAltTextGenerator\Engine;

use BeplusAiImageAltTextGenerator\Core\HookManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PromptBuilder {

	/**
	 * Build system prompt.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return string
	 */
	public static function build_system_prompt( array $settings ): string {
		$preset = $settings['prompt_preset'] ?? 'vintage';

		if ( 'custom' === $preset && ! empty( $settings['custom_system_prompt'] ) ) {
			$system_prompt = (string) $settings['custom_system_prompt'];
		} elseif ( 'ecommerce' === $preset || 'custom' === $preset ) {
			// "custom" with an empty template falls back to the generic rules.
			$system_prompt = "You are an expert e-commerce SEO and accessibility specialist.\n"
				. "Your task is to generate a single, descriptive, SEO-friendly alt text for a product or web image.\n"
				. "Rules:\n"
				. "1. Be natural, concise, and descriptive.\n"
				. "2. Length MUST be between 70 and 130 characters.\n"
				. "3. Never start with 'Image of' or 'Photo of'.\n"
				. "4. Output ONLY the raw alt text string with no quotes or preamble.";
		} else {
			// Vintage Football Shop Preset (Default / Specific requirement).
			$system_prompt = "You are an expert vintage football (soccer) kit archivist and SEO accessibility specialist for Vintage Football Shop.\n"
				. "Your task is to generate a single, highly descriptive, SEO-optimized image alt text for a product image of a retro football shirt.\n\n"
				. "Strict Rules:\n"
				. "1. NEVER use the words: \"authentic\", \"official\", \"original vintage\", \"licensed\", \"genuine\", \"replica\", or \"fake\".\n"
				. "2. Use approved terms: \"retro football shirt\", \"classic football kit\", \"vintage soccer jersey\", or \"retro jersey\".\n"
				. "3. Length MUST be between 70 and 130 characters (maximum 150 characters).\n"
				. "4. Output format: Return ONLY the raw alt text string. No quotation marks, no preamble, no markdown formatting.\n"
				. "5. Identify the view angle: front view, back view (include player name and number if clearly visible), close-up of crest/badge, close-up of sponsor, or collar/detail view.\n"
				. "6. Do NOT start with 'Image of...' or 'Picture showing...'.";
		}

		return apply_filters( HookManager::SYSTEM_PROMPT, $system_prompt, $preset, $settings );
	}

	/**
	 * Build user prompt for a specific image context.
	 *
	 * @param array<string, mixed> $context  Context dictionary from ContextEnricher.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return string
	 */
	public static function build_user_prompt( array $context, array $settings ): string {
		$preset = $settings['prompt_preset'] ?? 'vintage';

		if ( 'custom' === $preset && ! empty( $settings['custom_user_prompt'] ) ) {
			$template = (string) $settings['custom_user_prompt'];
			$replacements = array(
				'{PRODUCT_TITLE}'      => $context['product_title'] ?? '',
				'{PRODUCT_CATEGORIES}' => $context['categories'] ?? '',
				'{IMAGE_FILENAME}'     => $context['filename'] ?? '',
				'{FEATURED_OR_GALLERY}'=> $context['role'] ?? '',
				'{ATTRIBUTES}'         => $context['attributes'] ?? '',
			);
			$prompt = str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
		} elseif ( 'product_cat' === ( $context['target_type'] ?? '' ) ) {
			// Category Hub context.
			$prompt = sprintf(
				"This image is the category banner card for: %s.\n"
				. "Context:\n"
				. "- Category Name: %s\n"
				. "- Category Path: %s\n"
				. "- Filename: %s\n\n"
				. "Inspect this image carefully and generate a high quality alt text adhering to the approved rules.",
				$context['product_title'] ?? '',
				$context['product_title'] ?? '',
				$context['categories'] ?? '',
				$context['filename'] ?? ''
			);
		} elseif ( 'page' === ( $context['target_type'] ?? '' ) ) {
			// Page Hero image context.
			$prompt = sprintf(
				"This image is a hero or featured image on website page: %s.\n"
				. "Context:\n"
				. "- Page Title: %s\n"
				. "- Page Slug: %s\n"
				. "- Filename: %s\n\n"
				. "Generate a concise, descriptive alt text matching the page purpose.",
				$context['product_title'] ?? '',
				$context['product_title'] ?? '',
				$context['categories'] ?? '',
				$context['filename'] ?? ''
			);
		} else {
			// Product or standard image.
			$prompt = "Context:\n"
				. sprintf( "- Product / Item: %s\n", $context['product_title'] ?? 'N/A' )
				. sprintf( "- Category: %s\n", $context['categories'] ?? 'N/A' )
				. sprintf( "- Image Role: %s\n", $context['role'] ?? 'Image' )
				. sprintf( "- Image Filename: %s\n", $context['filename'] ?? 'N/A' );

			if ( ! empty( $context['attributes'] ) ) {
				$prompt .= sprintf( "- Attributes: %s\n", $context['attributes'] );
			}

			$prompt .= "\nInspect this image carefully and provide the optimal alt text according to the rules.";
		}

		return apply_filters( HookManager::PROMPT, $prompt, $context, $settings );
	}
}
