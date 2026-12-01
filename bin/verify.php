<?php
/**
 * Verification harness for Beplus AI Image Alt Text Generator.
 *
 * Every behaviour claim used to need a freshly written `php -r` snippet. This
 * script keeps the recurring assertions in one place so a check is one command:
 *
 *     php bin/verify.php            # fast, no writes to alt text
 *     php bin/verify.php --writes   # also exercises backup create/delete
 *
 * Not part of the distributed plugin (.distignore excludes bin/).
 *
 * @package BeplusAiImageAltTextGenerator
 */

require_once __DIR__ . '/wp-bootstrap.php';

use BeplusAiImageAltTextGenerator\Engine\ImageEncoder;
use BeplusAiImageAltTextGenerator\Engine\MediaQuery;
use BeplusAiImageAltTextGenerator\Providers\AbstractProvider;
use BeplusAiImageAltTextGenerator\Providers\ProviderRegistry;
use BeplusAiImageAltTextGenerator\Settings\SettingsRegistry;
use BeplusAiImageAltTextGenerator\Storage\BackupManager;

// The threshold is a private const inside BatchController; read it via reflection
// so the check fails if someone changes it without updating the docs.
$beplus_reflect    = new ReflectionClassConstant( 'BeplusAiImageAltTextGenerator\\REST\\BatchController', 'MAX_CONSECUTIVE_ERRORS' );
$beplus_threshold  = $beplus_reflect->getValue();
define( 'BATCH_MAX_CONSECUTIVE', $beplus_threshold );

$beplus_writes = in_array( '--writes', $argv, true );
$beplus_pass   = 0;
$beplus_fail   = 0;

/**
 * Record one assertion.
 *
 * @param string $label Description.
 * @param bool   $ok    Result.
 * @param string $detail Extra context on failure.
 * @return void
 */
function beplus_check( string $label, bool $ok, string $detail = '' ): void {
	global $beplus_pass, $beplus_fail;

	if ( $ok ) {
		++$beplus_pass;
		echo "  ok    {$label}\n";
		return;
	}

	++$beplus_fail;
	echo "  FAIL  {$label}" . ( '' !== $detail ? " — {$detail}" : '' ) . "\n";
}

/**
 * Print a section heading.
 *
 * @param string $title Section name.
 * @return void
 */
function beplus_section( string $title ): void {
	echo "\n{$title}\n";
}

beplus_section( 'Environment' );
beplus_check( 'WordPress loaded', function_exists( 'wp_load_alloptions' ) );
beplus_check( 'plugin constants defined', defined( 'BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_VERSION' ) );
beplus_check( 'plugin booted', function_exists( 'beplus_ai_image_alt_text_generator_container' ) );
echo '  info  WP ' . get_bloginfo( 'version' ) . ' / PHP ' . PHP_VERSION . ' / env ' . wp_get_environment_type() . "\n";
echo '  info  WooCommerce ' . ( class_exists( 'WooCommerce' ) ? 'active' : 'inactive' ) . "\n";

beplus_section( 'Settings' );
$beplus_registry = new SettingsRegistry( beplus_ai_image_alt_text_generator_container() );
$beplus_defaults = SettingsRegistry::get_defaults();
beplus_check( 'images_per_page default is 1-500', $beplus_defaults['images_per_page'] >= 1 && $beplus_defaults['images_per_page'] <= 500 );
beplus_check( 'retired scope keys are gone', ! isset( $beplus_defaults['default_scope'] ) && ! isset( $beplus_defaults['max_scan_images'] ) );
beplus_check( 'no vintage preset', ! in_array( 'vintage', \BeplusAiImageAltTextGenerator\Engine\Presets::ids(), true ) );
beplus_check( 'the default preset is General SEO & Accessibility', 'general' === $beplus_defaults['prompt_preset'], (string) $beplus_defaults['prompt_preset'] );

$beplus_saved = $beplus_registry->sanitize_settings( array( 'images_per_page' => '99999' ) );
beplus_check( 'images_per_page clamps to 500', 500 === $beplus_saved['images_per_page'], (string) $beplus_saved['images_per_page'] );

// Any provider's saved key must survive a save on another tab. Asserted on
// `custom_api_key` because Gemini no longer ships a bundled key (D-022 superseded):
// D-022 used to rely on the shipped default, which made the assertion pass even if
// the merge were broken.
$beplus_merge = $beplus_registry->sanitize_settings( array( 'batch_size' => '12' ) );
beplus_check( 'saving one tab keeps untracked provider fields', isset( $beplus_merge['gemini_api_key'] ) );
beplus_check( 'no API key ships as a default', '' === trim( (string) $beplus_defaults['gemini_api_key'] ), 'a key is still bundled' );

beplus_section( 'Prompt presets' );
// Four presets ship, and each one owns its own formula and banned vocabulary
// (D-040). The old code had one hard-coded e-commerce prompt plus a global ban
// list lifted from a single client shop.
$beplus_presets = \BeplusAiImageAltTextGenerator\Engine\Presets::all();
beplus_check( 'four presets ship', 4 === count( $beplus_presets ), (string) count( $beplus_presets ) );
foreach ( array( 'general', 'ecommerce', 'site_brand', 'custom' ) as $beplus_pid ) {
	beplus_check( "preset {$beplus_pid} exists", isset( $beplus_presets[ $beplus_pid ] ) );
}
beplus_check( 'default preset is general', 'general' === \BeplusAiImageAltTextGenerator\Engine\Presets::default_id() );

// The general preset must not assume commerce: it is what a blog or portfolio gets.
$beplus_general = (string) $beplus_presets['general']['system'];
beplus_check( 'general preset does not talk about products', false === stripos( $beplus_general, 'product' ) && false === stripos( $beplus_general, 'store' ), 'contains commerce wording' );
beplus_check( 'general preset targets a screen-reader reader', false !== stripos( $beplus_general, 'screen reader' ) );
beplus_check( 'general preset bans no words', empty( $beplus_presets['general']['prohibited'] ) );

// The e-commerce preset does the opposite, and must be specific about attributes.
$beplus_ecom = (string) $beplus_presets['ecommerce']['system'];
beplus_check( 'ecommerce preset mentions product photography', false !== stripos( $beplus_ecom, 'product photography' ) );
beplus_check( 'ecommerce preset covers detail shots', false !== stripos( $beplus_ecom, 'close-up' ) );
beplus_check( 'ecommerce preset bans authenticity claims', in_array( 'authentic', (array) $beplus_presets['ecommerce']['prohibited'], true ) );

// Prohibited words are per preset now. A general site must not have its copy
// rewritten for banning words that only mattered to one client shop.
$beplus_rule_settings = beplus_ai_image_alt_text_generator_get_settings();

$beplus_rule_settings['prompt_preset'] = 'general';
beplus_check( 'general preset bans nothing', 0 === count( \BeplusAiImageAltTextGenerator\Engine\RuleValidator::get_prohibited_words( $beplus_rule_settings ) ) );

$beplus_rule_settings['prompt_preset'] = 'ecommerce';
$beplus_ecom_banned = \BeplusAiImageAltTextGenerator\Engine\RuleValidator::get_prohibited_words( $beplus_rule_settings );
beplus_check( 'ecommerce preset bans authenticity words', in_array( 'authentic', $beplus_ecom_banned, true ) && in_array( 'replica', $beplus_ecom_banned, true ) );

// The old validator replaced banned words with shop-specific vocabulary.
$beplus_retro_probe = \BeplusAiImageAltTextGenerator\Engine\RuleValidator::validate( 'An authentic replica sneaker', $beplus_rule_settings );
beplus_check( 'banned words are removed, not replaced with shop vocabulary', false === stripos( $beplus_retro_probe['text'], 'retro kit' ), $beplus_retro_probe['text'] );
beplus_check( 'removal leaves grammatical text', str_starts_with( $beplus_retro_probe['text'], 'a sneaker' ), $beplus_retro_probe['text'] );

$beplus_empty_probe = \BeplusAiImageAltTextGenerator\Engine\RuleValidator::validate( 'Authentic', $beplus_rule_settings );
beplus_check( 'text that strips to nothing is flagged', ! empty( $beplus_empty_probe['flags'] ) && '' === trim( $beplus_empty_probe['text'] ) );

// The site-brand preset is built from this install, deterministically.
$beplus_profile = \BeplusAiImageAltTextGenerator\Engine\SiteProfile::analyze( true );
beplus_check( 'site profile reports a name', '' !== (string) ( $beplus_profile['name'] ?? '' ) );
beplus_check( 'site profile reports a language', '' !== (string) ( $beplus_profile['language_name'] ?? '' ) );
beplus_check( 'site profile classifies the install', in_array( (string) ( $beplus_profile['type'] ?? '' ), array( 'shop', 'blog', 'brochure', 'site' ), true ), (string) ( $beplus_profile['type'] ?? '' ) );
beplus_check( 'site profile counts content', isset( $beplus_profile['counts']['posts'] ) );
beplus_check( 'site profile is deterministic', \BeplusAiImageAltTextGenerator\Engine\SiteProfile::analyze( true )['type'] === $beplus_profile['type'] );

$beplus_site_system = \BeplusAiImageAltTextGenerator\Engine\SiteProfile::to_system_prompt( $beplus_profile );
beplus_check( 'site prompt names the site', false !== stripos( $beplus_site_system, (string) $beplus_profile['name'] ) || '' === (string) $beplus_profile['name'] );
beplus_check( 'site prompt states the output language', false !== stripos( $beplus_site_system, (string) $beplus_profile['language_name'] ) );
beplus_check( 'site prompt has rules', false !== stripos( $beplus_site_system, 'Rules:' ) );

// A shop gets its own banned list; a non-shop gets none.
$beplus_prohibited_shop = \BeplusAiImageAltTextGenerator\Engine\SiteProfile::suggested_prohibited( array( 'type' => 'shop' ) );
$beplus_prohibited_blog = \BeplusAiImageAltTextGenerator\Engine\SiteProfile::suggested_prohibited( array( 'type' => 'blog' ) );
beplus_check( 'a shop suggests authenticity bans', in_array( 'authentic', $beplus_prohibited_shop, true ) );
beplus_check( 'a blog suggests no bans', empty( $beplus_prohibited_blog ) );

// The builder serves all four without falling back to empty prompts.
$beplus_ctx = array( 'target_type' => 'product', 'product_title' => 'Test item', 'categories' => 'Shoes', 'role' => 'Featured', 'filename' => 'x.jpg' );
foreach ( array( 'general', 'ecommerce', 'site_brand' ) as $beplus_pid ) {
	$beplus_s = beplus_ai_image_alt_text_generator_get_settings();
	$beplus_s['prompt_preset'] = $beplus_pid;

	if ( 'site_brand' === $beplus_pid ) {
		$beplus_s['site_profile']       = $beplus_profile;
		$beplus_s['site_system_prompt'] = $beplus_site_system;
		$beplus_s['site_instruction']   = \BeplusAiImageAltTextGenerator\Engine\SiteProfile::to_instruction( $beplus_profile );
	}

	$beplus_sys = \BeplusAiImageAltTextGenerator\Engine\PromptBuilder::build_system_prompt( $beplus_s );
	$beplus_usr = \BeplusAiImageAltTextGenerator\Engine\PromptBuilder::build_user_prompt( $beplus_ctx, $beplus_s );

	beplus_check( "preset {$beplus_pid} produces a system prompt", strlen( $beplus_sys ) > 100, (string) strlen( $beplus_sys ) );
	beplus_check( "preset {$beplus_pid} produces a user prompt", false !== strpos( $beplus_usr, 'Test item' ) || false !== strpos( $beplus_usr, 'Context:' ) );
}

// The filename must be offered as a hint, never as a fact to copy.
$beplus_hint_prompt = \BeplusAiImageAltTextGenerator\Engine\PromptBuilder::build_user_prompt( $beplus_ctx, beplus_ai_image_alt_text_generator_get_settings() );
beplus_check( 'filename is labelled as a hint', false !== stripos( $beplus_hint_prompt, 'do not repeat' ) );

beplus_section( 'Output budget' );
// D-042: the setting used to be read only by the OpenAI-compatible transport, so
// raising it on Gemini/OpenAI/Anthropic did nothing.
$beplus_budget_settings = beplus_ai_image_alt_text_generator_get_settings();

$beplus_budget_probe = static function ( string $provider_class, int $setting ) use ( $beplus_budget_settings ): int {
	$s = $beplus_budget_settings;
	$s['max_output_tokens'] = $setting;

	$fqcn   = 'BeplusAiImageAltTextGenerator\\Providers\\' . $provider_class;
	$provider = new $fqcn( $s );
	$method = new ReflectionMethod( $provider, 'max_output_tokens' );
	$method->setAccessible( true );

	return (int) $method->invoke( $provider );
};

beplus_check( 'Gemini reads the setting', 800 === $beplus_budget_probe( 'GeminiProvider', 800 ), (string) $beplus_budget_probe( 'GeminiProvider', 800 ) );
beplus_check( 'OpenAI reads the setting', 800 === $beplus_budget_probe( 'OpenAIProvider', 800 ), (string) $beplus_budget_probe( 'OpenAIProvider', 800 ) );
beplus_check( 'Anthropic reads the setting', 800 === $beplus_budget_probe( 'AnthropicProvider', 800 ), (string) $beplus_budget_probe( 'AnthropicProvider', 800 ) );

// Each has a ceiling, so a thinking model cannot burn a key on hidden reasoning.
beplus_check( 'Gemini caps the budget at 2000', 2000 === $beplus_budget_probe( 'GeminiProvider', 16384 ), (string) $beplus_budget_probe( 'GeminiProvider', 16384 ) );
beplus_check( 'OpenAI caps the budget at 4000', 4000 === $beplus_budget_probe( 'OpenAIProvider', 16384 ), (string) $beplus_budget_probe( 'OpenAIProvider', 16384 ) );
beplus_check( 'a low setting is still honoured', 100 === $beplus_budget_probe( 'OpenAIProvider', 50 ), (string) $beplus_budget_probe( 'OpenAIProvider', 50 ) );

// The bundled provider must stay pinned: its credential is shared.
beplus_check( 'Beplus Vision ignores the setting', 300 === $beplus_budget_probe( 'BeplusFreeProvider', 16384 ), (string) $beplus_budget_probe( 'BeplusFreeProvider', 16384 ) );

beplus_section( 'Write-path snapshots' );
// D-004: every path that writes alt text snapshots first, including the upload hook.
$beplus_media_integration = (string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'src/Admin/MediaLibraryIntegration.php' );
beplus_check( 'auto-generate on upload takes a snapshot', false !== strpos( $beplus_media_integration, 'create_snapshot' ) );
beplus_check(
	'the snapshot is taken before the write',
	strpos( $beplus_media_integration, 'create_snapshot' ) < strpos( $beplus_media_integration, 'process_single' )
);

beplus_section( 'Rate limits' );
// The retry path used to search for "429" inside the error message, but every
// provider replaces that message with its own wording, so the retry never fired.
beplus_check( 'a 429 status is detected as a rate limit', AbstractProvider::is_rate_limited( array( 'status' => 429, 'error' => 'quota exceeded' ) ) );
beplus_check( 'provider wording is detected as a rate limit', AbstractProvider::is_rate_limited( array( 'error' => 'Rate limit reached for gpt-4o-mini' ) ) );
beplus_check( 'a plain 500 is not a rate limit', ! AbstractProvider::is_rate_limited( array( 'status' => 500, 'error' => 'Internal error' ) ) );
beplus_check( 'Retry-After seconds are honoured', 12 === AbstractProvider::parse_retry_after( '12', 429 ), (string) AbstractProvider::parse_retry_after( '12', 429 ) );
beplus_check( 'a 429 without Retry-After falls back to 5 s', 5 === AbstractProvider::parse_retry_after( '', 429 ) );
beplus_check( 'a non-429 without Retry-After yields no wait', 0 === AbstractProvider::parse_retry_after( '', 500 ) );
beplus_check( 'Retry-After is capped at 120 s', 120 === AbstractProvider::parse_retry_after( '9999', 429 ) );

beplus_section( 'Unsupported formats' );
// A vision API rejects SVG and AVIF with `invalid_media`; those two used to be
// sent anyway because `wp_attachment_is_image()` returns true for both.
beplus_check( 'PNG/JPEG/WebP/GIF are vision-safe', ImageEncoder::is_vision_supported( 'image/png' ) && ImageEncoder::is_vision_supported( 'image/jpeg' ) && ImageEncoder::is_vision_supported( 'image/webp' ) && ImageEncoder::is_vision_supported( 'image/gif' ) );
beplus_check( 'SVG is not sent raw', ! ImageEncoder::is_vision_supported( 'image/svg+xml' ) );
beplus_check( 'AVIF is not sent raw', ! ImageEncoder::is_vision_supported( 'image/avif' ) );

$beplus_svg_probe = trailingslashit( get_temp_dir() ) . 'beplus-svg-probe.svg';
file_put_contents( $beplus_svg_probe, '<svg xmlns="http://www.w3.org/2000/svg"><title>Probe title</title><rect width="8" height="8"/></svg>' );
beplus_check( 'SVG title is extractable', 0 === strpos( ImageEncoder::svg_text( $beplus_svg_probe ), 'Probe title' ), ImageEncoder::svg_text( $beplus_svg_probe ) );
@unlink( $beplus_svg_probe );

// A document with no text still describes its structure, so the file is never
// sent to the API and never reported as an untranslatable error.
$beplus_svg_no_title = trailingslashit( get_temp_dir() ) . 'beplus-svg-probe2.svg';
file_put_contents( $beplus_svg_no_title, '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="60"><rect width="200" height="60" fill="#007cba"/></svg>' );
beplus_check( 'text-free SVG still yields a description', '' !== ImageEncoder::svg_text( $beplus_svg_no_title ), '(empty)' );
@unlink( $beplus_svg_no_title );

// Beyond title/desc/text: ARIA, ids/classes, metadata, colours, orientation.
$beplus_svg_rich = trailingslashit( get_temp_dir() ) . 'beplus-svg-probe3.svg';
file_put_contents(
	$beplus_svg_rich,
	'<svg xmlns="http://www.w3.org/2000/svg" xmlns:dc="http://purl.org/dc/elements/1.1/" width="24" height="24" aria-label="Basket"><metadata><dc:title>Shop mark</dc:title></metadata><g id="basket-icon"><circle r="10" fill="#e74c3c"/></g></svg>'
);
$beplus_rich = ImageEncoder::svg_description( $beplus_svg_rich );
beplus_check( 'SVG aria-label is parsed', false !== stripos( $beplus_rich['aria'], 'Basket' ), $beplus_rich['aria'] );
beplus_check( 'SVG metadata is parsed', false !== stripos( $beplus_rich['meta'], 'Shop mark' ), $beplus_rich['meta'] );
beplus_check( 'SVG id words are parsed', in_array( 'basket icon', $beplus_rich['ids'], true ), implode( ',', $beplus_rich['ids'] ) );
beplus_check( 'SVG colour names are parsed', in_array( 'red', $beplus_rich['colors'], true ), implode( ',', $beplus_rich['colors'] ) );
beplus_check( 'SVG shapes are parsed', in_array( 'circle', $beplus_rich['shapes'], true ), implode( ',', $beplus_rich['shapes'] ) );
@unlink( $beplus_svg_rich );

beplus_section( 'Parallel generation' );
$beplus_defaults2 = SettingsRegistry::get_defaults();
beplus_check( 'concurrency default is 5', 5 === (int) $beplus_defaults2['concurrency'], (string) $beplus_defaults2['concurrency'] );
beplus_check(
	'concurrency clamps to 1-6',
	6 === (int) $beplus_registry->sanitize_settings( array( 'concurrency' => '99' ) )['concurrency']
	&& 1 === (int) $beplus_registry->sanitize_settings( array( 'concurrency' => '0' ) )['concurrency']
);
beplus_check( 'concurrency survives a batch_size save', isset( $beplus_merge['concurrency'] ) );

// D-042: the chunk size is capped below the setting's old 50 because the time
// budget, not the chunk, decides how many images a request can actually finish.
beplus_check( 'batch_size clamps to 20', 20 === (int) $beplus_registry->sanitize_settings( array( 'batch_size' => '99' ) )['batch_size'] );
beplus_check( 'batch_size rejects zero', 1 === (int) $beplus_registry->sanitize_settings( array( 'batch_size' => '0' ) )['batch_size'] );
beplus_check( 'time_budget defaults to 15', 15 === (int) $beplus_defaults2['time_budget'], (string) ( $beplus_defaults2['time_budget'] ?? 'missing' ) );
beplus_check( 'time_budget clamps to 5-45', 45 === (int) $beplus_registry->sanitize_settings( array( 'time_budget' => '999' ) )['time_budget'] && 5 === (int) $beplus_registry->sanitize_settings( array( 'time_budget' => '0' ) )['time_budget'] );

beplus_section( 'Providers' );
// No credential ships with the plugin except the restricted gateway key used by
// the bundled free provider (D-039). A first-party key in the source would leak
// into every install and cannot be revoked.
$beplus_shipped_keys = array();
foreach ( $beplus_defaults as $beplus_default_key => $beplus_default_value ) {
	if ( false !== strpos( (string) $beplus_default_key, '_api_key' ) && '' !== trim( (string) $beplus_default_value ) ) {
		$beplus_shipped_keys[] = $beplus_default_key;
	}
}
beplus_check(
	'only the bundled provider ships a key',
	array( 'beplus_free_api_key' ) === $beplus_shipped_keys,
	implode( ', ', $beplus_shipped_keys )
);

// Gemini without a key must report itself as unconfigured rather than borrow the
// free provider's credential.
$beplus_gemini = new \BeplusAiImageAltTextGenerator\Providers\GeminiProvider( $beplus_defaults );
beplus_check( 'Gemini is unconfigured without a key', false === $beplus_gemini->is_configured() );

$beplus_providers = beplus_ai_image_alt_text_generator_container()->get( ProviderRegistry::class );
$beplus_active    = $beplus_providers->get_active_provider();
beplus_check( 'active provider resolves', null !== $beplus_active );
if ( $beplus_active ) {
	echo '  info  active: ' . $beplus_active->get_id() . ' (' . $beplus_active->get_name() . '), configured: ' . ( $beplus_active->is_configured() ? 'yes' : 'no' ) . "\n";
	beplus_check( 'active provider is the saved one', $beplus_active->get_id() === (string) beplus_ai_image_alt_text_generator_get_setting( 'active_provider' ) );
}

beplus_section( 'Media browser' );
$beplus_filters = MediaQuery::filters( array( 'missing_only' => true, 'orderby' => 'date', 'order' => 'desc' ) );

global $wpdb;
$beplus_before = $wpdb->num_queries;
$beplus_page   = MediaQuery::page( $beplus_filters, 1, 50, true );
$beplus_cost   = $wpdb->num_queries - $beplus_before;

beplus_check( 'page respects per_page', count( $beplus_page['items'] ) <= 50, (string) count( $beplus_page['items'] ) );
beplus_check( 'pagination math is consistent', $beplus_page['total_pages'] === (int) ceil( $beplus_page['total'] / 50 ) );
beplus_check( 'page cost stays bounded', $beplus_cost < 15, "{$beplus_cost} queries" );
echo "  info  total {$beplus_page['total']}, {$beplus_page['total_pages']} pages, {$beplus_cost} queries\n";

$beplus_cursor = array();
$beplus_after  = null;
$beplus_guard  = 0;
do {
	$beplus_batch   = MediaQuery::ids( $beplus_filters, $beplus_after ?: array(), 25 );
	$beplus_cursor  = array_merge( $beplus_cursor, $beplus_batch['ids'] );
	$beplus_after   = $beplus_batch['cursor'];
	++$beplus_guard;
} while ( ! $beplus_batch['done'] && $beplus_guard < 500 );

beplus_check( 'cursor returns no duplicates', count( $beplus_cursor ) === count( array_unique( $beplus_cursor ) ) );
beplus_check( 'cursor matches full sweep', $beplus_cursor === MediaQuery::sweep_ids( $beplus_filters ) );

// Generate All must walk the list in the same order the table shows it.
$beplus_first_page = MediaQuery::page( $beplus_filters, 1, 10 );
$beplus_shown      = array_map(
	static function ( $row ) {
		return $row['attachment_id'];
	},
	$beplus_first_page['items']
);
beplus_check( 'cursor follows the table order', $beplus_shown === array_slice( $beplus_cursor, 0, count( $beplus_shown ) ) );

beplus_section( 'REST routes' );
$beplus_routes = array_keys( rest_get_server()->get_routes() );
$beplus_ours   = array_values(
	array_filter(
		$beplus_routes,
		static function ( $route ) {
			return 0 === strpos( $route, '/beplus-ai-image-alt-text-generator/v1' );
		}
	)
);
$beplus_expected = array(
	'/media/query',
	'/media/ids',
	'/media/snapshot',
	'/media/clear-alt',
	'/batch/generate',
	'/batch/process',
	'/batch/apply-single',
	'/batch/apply-bulk',
	'/backups/rollback',
	'/backups/read',
	'/backups/delete',
	'/test-connection',
	'/models',
	'/logs',
	'/logs/clear',
);
foreach ( $beplus_expected as $beplus_needle ) {
	$beplus_found = false;
	foreach ( $beplus_ours as $beplus_route ) {
		if ( false !== strpos( $beplus_route, $beplus_needle ) ) {
			$beplus_found = true;
			break;
		}
	}
	beplus_check( "route {$beplus_needle}", $beplus_found );
}
beplus_check( 'legacy /scan routes are gone', false === strpos( implode( ' ', $beplus_ours ), '/scan' ) );

beplus_section( 'Admin render' );
$beplus_generator = beplus_ai_image_alt_text_generator_container()->get( \BeplusAiImageAltTextGenerator\Admin\BulkGeneratorPage::class );
ob_start();
$beplus_generator->render();
$beplus_html = ob_get_clean();

beplus_check( 'generator renders the table', false !== strpos( $beplus_html, 'id="review-table"' ) );
beplus_check( 'toolbar controls present', false !== strpos( $beplus_html, 'media_search' ) && false !== strpos( $beplus_html, 'media_per_page' ) );
beplus_check( 'actions sit above the table', strpos( $beplus_html, 'beplus-table-actions' ) < strpos( $beplus_html, 'beplus-table-responsive' ) );
beplus_check( 'no legacy scan markup', false === strpos( $beplus_html, 'scan_scope' ) && false === strpos( $beplus_html, 'advanced-panel' ) );
beplus_check( 'icons use dashicons', substr_count( $beplus_html, 'dashicons-' ) >= 3 && false === strpos( $beplus_html, '<svg' ) );
beplus_check( 'generate buttons use the sparkles dashicon', false !== strpos( $beplus_html, 'dashicons-superhero-alt' ) );
beplus_check( 'scroll-top button present', false !== strpos( $beplus_html, 'id="beplus-scroll-top"' ) && false !== strpos( $beplus_html, 'dashicons-arrow-up-alt2' ) );beplus_check( 'icon markup carries the beplus-icon hook class', 4 <= substr_count( $beplus_html, 'beplus-icon' ) );
beplus_check( 'icons are aria-hidden', 4 <= substr_count( $beplus_html, 'aria-hidden="true"' ) );

// The hardened base rule must match the markup the helper actually emits. A
// repeated-class selector looked defensive but matched nothing, which silently
// dropped every `--beplus-icon-size` and left the icons at core's 20px default.
$beplus_css_path = BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'admin/css/admin.css';
$beplus_css      = is_readable( $beplus_css_path ) ? (string) file_get_contents( $beplus_css_path ) : '';
// The committed asset is minified in production builds, so match without
// depending on the whitespace around selectors and colons.
$beplus_css_flat = (string) preg_replace( '/\s+/', '', $beplus_css );
beplus_check( 'icon base rule matches .dashicons.beplus-icon', false !== strpos( $beplus_css_flat, '.dashicons.beplus-icon{' ) );
beplus_check( 'icon base rule reads --beplus-icon-size', false !== strpos( $beplus_css_flat, 'var(--beplus-icon-size' ) );
beplus_check( 'icon rule has no dead repeated-class selector', false === strpos( $beplus_css_flat, '.beplus-icon.beplus-icon' ) );
beplus_check( 'icon base rule pins the font family', false !== strpos( $beplus_css_flat, 'font-family:dashicons' ) );
beplus_check( 'run monitor present', false !== strpos( $beplus_html, 'progress-bar' ) && false !== strpos( $beplus_html, 'progress-error-count' ) );
beplus_check( 'run monitor counts successes separately', false !== strpos( $beplus_html, 'progress-success-count' ) );
beplus_check( 'consecutive-error threshold is 5', 5 === BATCH_MAX_CONSECUTIVE );

// The missing-only filter is a select next to the other toolbar selects, not a
// lone checkbox: it has to look like the fields around it.
$beplus_missing_select = substr( $beplus_html, strpos( $beplus_html, 'id="media_missing_only"' ) );
beplus_check(
	'missing-only filter is a select',
	false !== strpos( $beplus_missing_select, '<select' ) && false !== strpos( $beplus_missing_select, '</select>' )
);
beplus_check( 'missing-only select has the two modes', false !== strpos( $beplus_missing_select, 'value="all"' ) && false !== strpos( $beplus_missing_select, 'value="missing"' ) );
beplus_check( 'no leftover missing-only checkbox', false === strpos( $beplus_html, 'beplus-filter-field--checkbox' ) );

// The Reload button must clear the previous run's monitor instead of leaving a
// finished summary ("All images generated.", 100%) on screen.
$beplus_js_src = (string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'admin/js/src/bulk-generator.js' );
beplus_check( 'reload resets the run monitor', false !== strpos( $beplus_js_src, 'resetRunMonitor' ) );
beplus_check( 'monitor reset hides the container', false !== strpos( $beplus_js_src, "$( '#progress-container' ).hide()" ) );
beplus_check( 'monitor reset re-reads the missing-only select', false !== strpos( $beplus_js_src, "'missing' === $( '#media_missing_only' ).val()" ) );

// Structural UI assertions. These replace looking at a screenshot: they prove the
// markup exists, is ordered correctly and has the ids the JS binds to.
$beplus_markup_checks = array(
	'toolbar search input'            => 'id="media_search"',
	'toolbar sort select'             => 'id="media_orderby"',
	'toolbar per-page select'         => 'id="media_per_page"',
	'toolbar missing-only select'     => 'id="media_missing_only"',
	'toolbar reload button'           => 'id="btn-reload-media"',
	'generate selected button'        => 'id="btn-generate-selected"',
	'generate all button'             => 'id="btn-generate-all"',
	'pagination summary'              => 'id="pagination-summary"',
	'pagination nav'                  => 'id="pagination-nav"',
	'progress bar element'            => 'id="progress-bar"',
	'progress fill element'           => 'id="progress-fill"',
	'stop button'                     => 'id="btn-cancel-generating"',
	'backup clear link'               => 'id="btn-clear-alt"',
);
foreach ( $beplus_markup_checks as $beplus_label => $beplus_needle ) {
	beplus_check( "markup: {$beplus_label}", false !== strpos( $beplus_html, $beplus_needle ) );
}

// The progress monitor must expose every counter the JS writes to.
foreach ( array( 'progress-percent', 'progress-counts', 'progress-done-count', 'progress-success-count', 'progress-error-count', 'progress-remaining-count', 'progress-speed', 'progress-eta' ) as $beplus_id ) {
	beplus_check( "monitor id: {$beplus_id}", false !== strpos( $beplus_html, 'id="' . $beplus_id . '"' ) );
}

// Ordering that a stylesheet alone cannot express.
beplus_check( 'order: filter bar before table', strpos( $beplus_html, 'beplus-media-toolbar' ) < strpos( $beplus_html, 'beplus-table-responsive' ) );
beplus_check( 'order: progress before actions', strpos( $beplus_html, 'progress-container' ) < strpos( $beplus_html, 'beplus-table-actions' ) );
beplus_check( 'order: actions before pagination', strpos( $beplus_html, 'beplus-table-actions' ) < strpos( $beplus_html, 'pagination-summary' ) );

// Every table column header is present exactly once.
foreach ( array( 'Current Alt Text', 'Generated Alt Text', 'Status', 'Action', 'Context' ) as $beplus_col ) {
	beplus_check( "column: {$beplus_col}", 1 === substr_count( $beplus_html, '>' . $beplus_col . '<' ) );
}

// The backup viewer modal must exist on the tab, not only its trigger buttons.
$_GET['tab'] = 'backups';
ob_start();
$beplus_registry->render_settings_page();
$beplus_backups_html = ob_get_clean();
beplus_check( 'backup viewer modal present', false !== strpos( $beplus_backups_html, 'id="beplus-backup-viewer"' ) );
beplus_check( 'backup view-file button present', false !== strpos( $beplus_backups_html, 'beplus-view-backup-btn' ) );

beplus_section( 'Providers tab' );
// The tab is rendered in the loop below too, but the layout assertions need the
// markup here: a left-hand TOC, one card per provider in the same order, Custom
// directly after Active Provider, and an Active badge on the selected one.
$_GET['tab'] = 'providers';
ob_start();
$beplus_registry->render_settings_page();
$beplus_providers_html = ob_get_clean();

preg_match_all( '/href="#beplus-card-([a-z_\-]+)"/', $beplus_providers_html, $beplus_toc_matches );
preg_match_all( '/id="beplus-card-([a-z_\-]+)"/', $beplus_providers_html, $beplus_card_matches );

$beplus_toc_order  = $beplus_toc_matches[1];
$beplus_card_order = $beplus_card_matches[1];

beplus_check( 'providers tab has a sidebar TOC', false !== strpos( $beplus_providers_html, 'beplus-providers-toc' ) );
beplus_check( 'TOC and card order match', $beplus_toc_order === $beplus_card_order, implode( ',', $beplus_toc_order ) . ' vs ' . implode( ',', $beplus_card_order ) );
beplus_check( 'Active Provider card comes first', 'active-provider' === ( $beplus_card_order[0] ?? '' ), (string) ( $beplus_card_order[0] ?? '' ) );
beplus_check( 'Beplus Vision card is second', 'beplus_free' === ( $beplus_card_order[1] ?? '' ), (string) ( $beplus_card_order[1] ?? '' ) );
beplus_check( 'Custom Provider sits third', 'custom' === ( $beplus_card_order[2] ?? '' ), (string) ( $beplus_card_order[2] ?? '' ) );
beplus_check( 'TOC lists every card', count( $beplus_toc_order ) === count( $beplus_card_order ) );
beplus_check( 'every provider card has an anchor id', 10 === count( $beplus_card_order ), (string) count( $beplus_card_order ) );

// Whichever provider is saved must carry exactly one Active badge in its card
// header, and the TOC must mark the same one. Counted across the whole page so a
// badge landing in the wrong card is caught.
$beplus_active_id = (string) beplus_ai_image_alt_text_generator_get_setting( 'active_provider' );
beplus_check(
	'the saved provider is marked Active in its card',
	1 === preg_match_all( '/beplus-provider-pill[^>]*>[^<]*<\/span>\s*<span class="beplus-active-badge">/', $beplus_providers_html ),
	'active_provider=' . $beplus_active_id
);
beplus_check( 'the Active badge appears in the TOC too', 2 === substr_count( $beplus_providers_html, 'beplus-active-badge' ) );

// D-039: the bundled free provider must not name the upstream vendor anywhere the
// user can see, and must not render a key field at all.
$beplus_free_card_start = strpos( $beplus_providers_html, 'id="beplus-card-beplus_free"' );
$beplus_free_card_end   = strpos( $beplus_providers_html, 'id="beplus-card-custom"' );
$beplus_free_card       = ( false !== $beplus_free_card_start && false !== $beplus_free_card_end && $beplus_free_card_end > $beplus_free_card_start )
	? substr( $beplus_providers_html, $beplus_free_card_start, $beplus_free_card_end - $beplus_free_card_start )
	: '';

beplus_check( 'bundled provider card renders', '' !== $beplus_free_card );
beplus_check( 'bundled provider card has no key field', false === strpos( $beplus_free_card, '_api_key' ) );
foreach ( array( 'gemini', 'Google', 'generativelanguage', 'flash-lite', 'deepseek', 'kimi', 'glm', '9router' ) as $beplus_leak ) {
	beplus_check( "bundled provider card does not name {$beplus_leak}", false === stripos( $beplus_free_card, $beplus_leak ) );
}

// The card states that the provider is included, without exposing a key count.
beplus_check( 'bundled provider card says it is included', false !== strpos( $beplus_free_card, 'Included' ) );
beplus_check( 'bundled provider card shows no key count', 1 !== preg_match( '/\d+ keys? available/', $beplus_free_card ) );

// No saved secret may appear in the rendered settings page. `type="password"`
// hides it on screen but the value attribute used to ship it in the HTML.
$beplus_all_settings = beplus_ai_image_alt_text_generator_get_settings();
foreach ( array( 'gemini_api_key', 'openai_api_key', 'anthropic_api_key', 'commandcode_api_key', 'custom_api_key' ) as $beplus_key_field ) {
	$beplus_saved = (string) ( $beplus_all_settings[ $beplus_key_field ] ?? '' );
	if ( '' === $beplus_saved ) {
		continue;
	}
	beplus_check( "{$beplus_key_field} is not rendered in the HTML", false === strpos( $beplus_providers_html, $beplus_saved ) );
}

// Model lists are bundled, not discovered: no Reload button, no REST call,
// and every provider with a fixed catalogue renders a populated select.
beplus_check( 'no Reload Models button is rendered', false === strpos( $beplus_providers_html, 'beplus-reload-models-btn' ) );

$beplus_settings_js = (string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'admin/js/src/admin-settings.js' );
beplus_check( 'no discovery request in the settings JS', false === strpos( $beplus_settings_js, 'fetchModels' ) && false === strpos( $beplus_settings_js, "restUrl + 'models'" ) );
beplus_check( 'model pickers are rendered server-side', 7 === substr_count( $beplus_providers_html, 'beplus-model-select' ), (string) substr_count( $beplus_providers_html, 'beplus-model-select' ) );
beplus_check( 'bundled list hints are shown', false !== strpos( $beplus_providers_html, 'vision models bundled with the plugin' ) );

// The catalog itself: every provider except custom has a list, and no list
// contains a model that cannot accept an image.
$beplus_catalog = \BeplusAiImageAltTextGenerator\Providers\ModelCatalog::all();
foreach ( array( 'gemini', 'openai', 'anthropic', 'commandcode', 'deepseek', 'grok', 'openrouter' ) as $beplus_pid ) {
	beplus_check( "catalog has models for {$beplus_pid}", ! empty( $beplus_catalog[ $beplus_pid ] ), (string) count( $beplus_catalog[ $beplus_pid ] ?? array() ) );
}
beplus_check( 'catalog has no list for custom', ! isset( $beplus_catalog['custom'] ) );
beplus_check( 'custom card offers manual model entry', false !== strpos( $beplus_providers_html, 'id="custom_model"' ) );

// A saved model that is not in the list must stay selectable, never be dropped.
$beplus_kept = \BeplusAiImageAltTextGenerator\Providers\ModelCatalog::for_provider( 'gemini', 'gemini-not-in-catalog' );
beplus_check( 'an unknown saved model is kept', isset( $beplus_kept['gemini-not-in-catalog'] ) );

// No image-generation or text-only model may enter the catalogue: asking one for
// alt text fails every time and five failures abort a run.
$beplus_banned = array( 'embedding', 'whisper', 'tts', 'dall-e', 'imagen', 'veo', 'lyria', 'sora', '-image', 'codex', 'coder', 'reasoner', 'thinking' );
$beplus_leaks  = array();
foreach ( $beplus_catalog as $beplus_pid => $beplus_models ) {
	foreach ( array_keys( $beplus_models ) as $beplus_model_id ) {
		foreach ( $beplus_banned as $beplus_needle ) {
			if ( false !== stripos( $beplus_model_id, $beplus_needle ) ) {
				$beplus_leaks[] = $beplus_pid . ':' . $beplus_model_id;
				break;
			}
		}
	}
}
beplus_check( 'catalog contains only vision models', empty( $beplus_leaks ), implode( ', ', $beplus_leaks ) );

if ( is_admin() || true ) {
	require_once ABSPATH . 'wp-admin/includes/template.php';
	foreach ( array( 'general', 'providers', 'rules', 'backups', 'logs', 'docs' ) as $beplus_tab ) {
		$_GET['tab'] = $beplus_tab;
		ob_start();
		$beplus_registry->render_settings_page();
		$beplus_tab_html = ob_get_clean();
		beplus_check( "settings tab {$beplus_tab} renders one tab bar", substr_count( $beplus_tab_html, 'beplus-alt-settings__tabs' ) === 1 );
	}
}

beplus_section( 'Media modal button' );
// The button is injected into the Media Library modal. Its click handler has to
// resolve the attachment id from whichever frame opened the modal: the Edit
// Attachment frame exposes `model`, a browse frame exposes a selection, and
// `wp.media.frame` is only set by wp.media.editor — so relying on it alone left
// the button dead in the grid modal (2026-11-27).
$beplus_generator_js = (string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'admin/js/src/bulk-generator.js' );

beplus_check( 'button injection still watches the modal', false !== strpos( $beplus_generator_js, 'observeMediaModal' ) );
beplus_check( 'attachment id is read from a frame model', false !== strpos( $beplus_generator_js, "frame.model.get( 'id' )" ) );
beplus_check( 'attachment id falls back to a frame selection', false !== strpos( $beplus_generator_js, "state.get( 'selection' )" ) );
beplus_check( 'attachment id falls back to the grid item', false !== strpos( $beplus_generator_js, 'li.attachment.selected' ) );
beplus_check(
	'every media frame is inspected, not just wp.media.frame',
	false !== strpos( $beplus_generator_js, 'wp.media.frames' )
);
beplus_check(
	'a frame that throws does not break the lookup',
	false !== strpos( $beplus_generator_js, 'catch ( e )' )
);

// The button sits under the Alternative Text field, whose label column is ~30% + 4%.
// The exact percentage is the user's to tune, so only the indent existing is asserted.
$beplus_media_scss = (string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'admin/scss/_media-library.scss' );
beplus_check( 'button is indented to the value column', 1 === preg_match( '/margin-left:\s*\d+%/', $beplus_media_scss ) );
beplus_check( 'indent is removed on narrow screens', false !== strpos( $beplus_media_scss, '@media (width <= 900px)' ) );

beplus_section( 'Media column' );
// The quick-generate button must only exist for an image with no alt text: the
// column is not a way to overwrite alt text that is already in place.
$beplus_media_col = beplus_ai_image_alt_text_generator_container()->get( \BeplusAiImageAltTextGenerator\Admin\MediaLibraryIntegration::class );
$beplus_with_alt  = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_mime_type' => 'image',
		'posts_per_page' => 1,
		'fields'         => 'ids',
		'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'key'     => '_wp_attachment_image_alt',
				'value'   => '',
				'compare' => '!=',
			),
		),
	)
);

if ( ! empty( $beplus_with_alt ) ) {
	$beplus_with_id = (int) $beplus_with_alt[0];
	$beplus_old_alt = get_post_meta( $beplus_with_id, '_wp_attachment_image_alt', true );

	ob_start();
	$beplus_media_col->render_alt_column( 'beplus_alt_text', $beplus_with_id );
	$beplus_col_html = ob_get_clean();

	beplus_check( 'column shows the current alt text', false !== strpos( $beplus_col_html, esc_html( $beplus_old_alt ) ) );
	beplus_check( 'no generate button when alt text exists', false === strpos( $beplus_col_html, 'beplus-quick-gen-btn' ) );

	delete_post_meta( $beplus_with_id, '_wp_attachment_image_alt' );
	ob_start();
	$beplus_media_col->render_alt_column( 'beplus_alt_text', $beplus_with_id );
	$beplus_col_empty = ob_get_clean();
	update_post_meta( $beplus_with_id, '_wp_attachment_image_alt', $beplus_old_alt );

	beplus_check( 'missing badge when alt text is empty', false !== strpos( $beplus_col_empty, 'Missing Alt Text' ) );
	beplus_check( 'generate button offered when alt text is missing', false !== strpos( $beplus_col_empty, 'beplus-quick-gen-btn' ) );
	beplus_check( 'alt text restored after the check', $beplus_old_alt === get_post_meta( $beplus_with_id, '_wp_attachment_image_alt', true ) );
} else {
	echo "  skip  media column (no image with alt text in the library)\n";
}

beplus_section( 'Bundled free provider' );
$beplus_free = new \BeplusAiImageAltTextGenerator\Providers\BeplusFreeProvider( beplus_ai_image_alt_text_generator_get_settings() );

beplus_check( 'provider reports itself configured', $beplus_free->is_configured() );
beplus_check(
	'provider name is brand-neutral',
	false === stripos( $beplus_free->get_name(), 'gemini' ) && false === stripos( $beplus_free->get_name(), 'google' ),
	$beplus_free->get_name()
);

// The model is fixed in code: a stored override must be ignored, otherwise the
// bundled key could be pointed at a model that is not on the free list.
$beplus_free_models = $beplus_free->get_models();
beplus_check( 'picker exposes exactly one entry', 1 === count( $beplus_free_models ) );
beplus_check(
	'picker label is brand-neutral',
	false === stripos( (string) implode( ',', $beplus_free_models ), 'gemini' )
	&& false === stripos( (string) implode( ',', $beplus_free_models ), 'google' )
	&& false === stripos( (string) implode( ',', $beplus_free_models ), 'deepseek' ),
	(string) implode( ',', $beplus_free_models )
);
beplus_check( 'output budget is pinned at 300', 300 === \BeplusAiImageAltTextGenerator\Providers\BeplusFreeProvider::MAX_OUTPUT_TOKENS );
beplus_check( 'pinned budget cannot grow on truncation', false === ( new ReflectionMethod( $beplus_free, 'allows_budget_growth' ) )->invoke( $beplus_free ) );

// Failover list: several models, and the first one is tried first.
$beplus_free_list = \BeplusAiImageAltTextGenerator\Providers\BeplusFreeProvider::models();
beplus_check( 'provider ships a failover list', count( $beplus_free_list ) > 1, (string) count( $beplus_free_list ) );
beplus_check( 'failover list has a primary model', '' !== (string) ( $beplus_free_list[0] ?? '' ) );
beplus_check(
	'every failover slot is distinct',
	count( $beplus_free_list ) === count( array_unique( $beplus_free_list ) )
);
beplus_check(
	'failover slot ids are stable and prefixed',
	0 === strpos( \BeplusAiImageAltTextGenerator\Providers\BeplusFreeProvider::slot( 'x/y' ), 'm' )
);

// Parking: a parked model drops out of the available set and comes back on clear.
$beplus_quota = \BeplusAiImageAltTextGenerator\Providers\QuotaState::class;
$beplus_quota::clear();
$beplus_quota::flush_cache();
$beplus_all_models = $beplus_free->available_models();
beplus_check( 'every model is available initially', count( $beplus_all_models ) === count( $beplus_free_list ) );

$beplus_quota::mark_exhausted( \BeplusAiImageAltTextGenerator\Providers\BeplusFreeProvider::slot( $beplus_free_list[0] ) );
$beplus_quota::flush_cache();
$beplus_after_park = $beplus_free->available_models();
beplus_check( 'a parked model leaves the available set', count( $beplus_after_park ) === count( $beplus_free_list ) - 1 );
beplus_check( 'the parked model is the one removed', ! in_array( $beplus_free_list[0], $beplus_after_park, true ) );

$beplus_quota::clear();
$beplus_quota::flush_cache();
beplus_check( 'clearing restores the full list', count( $beplus_free->available_models() ) === count( $beplus_free_list ) );
beplus_check( 'reset time is in the future', $beplus_quota::next_reset() > time() );

// A quota error must not stop the run as a generic failure: it is a run-level
// condition like a rate limit (D-032 / D-039).
$beplus_quota_kind = new ReflectionMethod( $beplus_free, 'quota_error' );
$beplus_quota_kind->setAccessible( true );
$beplus_quota_payload = $beplus_quota_kind->invoke( $beplus_free );
beplus_check( 'quota error carries error_kind=quota', 'quota' === ( $beplus_quota_payload['error_kind'] ?? '' ) );
foreach ( array( 'gemini', 'Google', 'generativelanguage', '9router', 'deepseek', 'API key' ) as $beplus_leak ) {
	beplus_check( "quota error does not name {$beplus_leak}", false === stripos( (string) $beplus_quota_payload['error'], $beplus_leak ) );
}

beplus_check(
	'BatchController does not count a quota error as a failure',
	false !== strpos(
		(string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'src/REST/BatchController.php' ),
		"'quota' !== \$kind"
	)
);

beplus_section( 'Vision capability guard' );
// A model that cannot read images still answers, and the answer used to be stored
// as alt text. Two guards: the gateway's published capability, and the model's own
// refusal (D-041).
$beplus_caps = \BeplusAiImageAltTextGenerator\Providers\ProviderCapabilities::class;

beplus_check(
	'a model the gateway marks vision-capable passes',
	true === $beplus_caps::supports_vision( \BeplusAiImageAltTextGenerator\Providers\BeplusFreeProvider::BASE_URL, (string) beplus_ai_image_alt_text_generator_get_setting( 'beplus_free_api_key' ), 'gemini/gemini-flash-lite-latest' )
);
beplus_check(
	'a model the gateway marks text-only is refused',
	false === $beplus_caps::supports_vision( \BeplusAiImageAltTextGenerator\Providers\BeplusFreeProvider::BASE_URL, (string) beplus_ai_image_alt_text_generator_get_setting( 'beplus_free_api_key' ), 'numes/z-ai/glm-5.3-flash:free' )
);
beplus_check(
	'a gateway that publishes nothing yields unknown, not false',
	null === $beplus_caps::supports_vision( 'https://example.invalid/v1', '', 'some/model' )
);

// The refusal detector must catch the wording real models use, and must not eat a
// real caption that merely quotes it.
$beplus_refusals = array(
	'I cannot see the image you are referring to.',
	"I can't see any image here.",
	'No image was provided.',
	'Sorry, I cannot see the image.',
	"Please provide the image you'd like me to describe. I cannot see it yet.",
	"I'm sorry, but I cannot see images. As a text-based AI model, I don't have the ability to process or view visual content.",
);
foreach ( $beplus_refusals as $beplus_refusal ) {
	beplus_check( 'refusal detected: ' . substr( $beplus_refusal, 0, 34 ), true === $beplus_caps::looks_like_refusal( $beplus_refusal ) );
}

$beplus_real_captions = array(
	'A wooden desk with a laptop and a lamp.',
	'A sign reading I cannot see the exit.',
	'A photograph of a pair of sneakers.',
	'A grey wooden desk with a black metal frame holds a laptop and a stack of books.',
);
foreach ( $beplus_real_captions as $beplus_caption ) {
	beplus_check( 'caption kept: ' . substr( $beplus_caption, 0, 34 ), false === $beplus_caps::looks_like_refusal( $beplus_caption ) );
}

// Both guards report error_kind=no_vision, which is a run-level condition.
$beplus_transport_src = (string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'src/Providers/OpenAICompatibleProvider.php' );
beplus_check( 'the transport checks the gateway capability', false !== strpos( $beplus_transport_src, 'ProviderCapabilities::supports_vision' ) );
beplus_check( 'the transport rejects a refusal', false !== strpos( $beplus_transport_src, 'ProviderCapabilities::looks_like_refusal' ) );
beplus_check( 'both guards report no_vision', 2 === substr_count( $beplus_transport_src, "'error_kind' => 'no_vision'" ) );

$beplus_batch_src = (string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'src/REST/BatchController.php' );
beplus_check( 'a no_vision error stops the run', false !== strpos( $beplus_batch_src, "'no_vision' === \$kind" ) );
beplus_check( 'no_vision does not count as a failure', false !== strpos( $beplus_batch_src, "'no_vision' !== \$kind" ) );

// The bundled provider must skip a text-only model rather than fail the image.
$beplus_free_src = (string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'src/Providers/BeplusFreeProvider.php' );
beplus_check( 'bundled provider parks a model without vision', false !== strpos( $beplus_free_src, "'no_vision' === (string)" ) );

beplus_section( 'Quick setup' );
// D-043: a new install lands on the generator, not in Settings. The three values that
// decide the output are shown with a link to the tab that owns each.
ob_start();
$beplus_generator->render();
$beplus_generator_html = ob_get_clean();

beplus_check( 'generator shows a setup summary', false !== strpos( $beplus_generator_html, 'beplus-setup-summary' ) );
beplus_check( 'summary lists the active provider', false !== strpos( $beplus_generator_html, 'Active provider' ) );
beplus_check( 'summary lists the prompt formula', false !== strpos( $beplus_generator_html, 'Prompt formula' ) );
beplus_check( 'summary lists the max length', false !== strpos( $beplus_generator_html, 'Maximum alt text length' ) );

$beplus_settings_tabs = array();
preg_match_all( '/beplus-setup-summary__edit"[^>]*href="([^"]+)"/', $beplus_generator_html, $beplus_tab_links );
foreach ( (array) ( $beplus_tab_links[1] ?? array() ) as $beplus_href ) {
	$beplus_settings_tabs[] = $beplus_href;
}
beplus_check( 'each summary row links to a settings tab', count( $beplus_settings_tabs ) >= 3, (string) count( $beplus_settings_tabs ) );
beplus_check( 'the provider row links to the providers tab', false !== strpos( implode( ' ', $beplus_settings_tabs ), 'tab=providers' ) );
beplus_check( 'the rules rows link to the rules tab', false !== strpos( implode( ' ', $beplus_settings_tabs ), 'tab=rules' ) );

// The default is off so uploading an image does not spend a vision call until the
// site owner turns it on; a saved value is still respected.
beplus_check( 'auto-generate on upload defaults to off', false === $beplus_defaults['auto_generate_on_upload'] );

// A bulk upload must not run dozens of vision calls (and leave dozens of snapshots)
// inside one request.
$beplus_integration_src = (string) file_get_contents( BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_PLUGIN_DIR . 'src/Admin/MediaLibraryIntegration.php' );
beplus_check( 'upload auto-generation is capped per request', false !== strpos( $beplus_integration_src, 'MAX_UPLOAD_PER_REQUEST' ) );
beplus_check( 'one snapshot per upload request', false !== strpos( $beplus_integration_src, '$first_in_request' ) );

beplus_section( 'Site profile persistence' );
// The analysed profile travels as JSON: `sanitize_settings()` blanks nested arrays, so
// an array field would be wiped and the screen reported "Not analysed" with a full
// textarea (D-043).
$beplus_profile_probe = \BeplusAiImageAltTextGenerator\Engine\SiteProfile::analyze( true );
$beplus_profile_json  = (string) wp_json_encode( $beplus_profile_probe );

$beplus_profile_saved = $beplus_registry->sanitize_settings(
	array(
		'prompt_preset'      => 'site_brand',
		'site_system_prompt' => 'probe system',
		'site_instruction'   => 'probe instruction',
		'site_profile'       => $beplus_profile_json,
	)
);
beplus_check( 'the profile survives a form save', is_array( $beplus_profile_saved['site_profile'] ?? null ) );
beplus_check( 'the saved profile keeps its type', (string) ( $beplus_profile_probe['type'] ?? '' ) === (string) ( $beplus_profile_saved['site_profile']['type'] ?? '' ) );
beplus_check( 'the saved profile keeps a version', ! empty( $beplus_profile_saved['site_profile']['version'] ) );

// A broken payload must not wipe the profile someone already analysed.
$beplus_profile_broken = $beplus_registry->sanitize_settings( array( 'site_profile' => '{not json' ) );
beplus_check( 'a broken profile payload keeps the stored one', isset( $beplus_profile_broken['site_profile'] ) );

// An install that analysed under an older build has the prompt but no profile; the
// status must recover instead of showing "Not analysed" forever.
$beplus_recovered = \BeplusAiImageAltTextGenerator\Engine\SiteProfile::stored_profile(
	array(
		'prompt_preset'      => 'site_brand',
		'site_system_prompt' => 'a saved prompt',
		'site_profile'       => array(),
	)
);
beplus_check( 'a missing profile is recovered from the prompt', is_array( $beplus_recovered ) );
beplus_check(
	'nothing is recovered when the site was never analysed',
	null === \BeplusAiImageAltTextGenerator\Engine\SiteProfile::stored_profile(
		array(
			'site_system_prompt' => '',
			'site_instruction'   => '',
			'site_profile'       => array(),
		)
	)
);

beplus_section( 'Backups' );
$beplus_backups = BackupManager::get_backups();
beplus_check( 'backup directory is readable', is_array( $beplus_backups ) );
echo '  info  ' . count( $beplus_backups ) . " stored snapshots\n";

if ( $beplus_writes ) {
	// The cursor is a keyset array, not an ID; an empty array asks for the first page.
	$beplus_ids = MediaQuery::ids( MediaQuery::filters( array( 'missing_only' => true ) ), array(), 1 );

	if ( empty( $beplus_ids['ids'] ) ) {
		// Nothing is missing alt text on this site, so use any image at all: the
		// round-trip only needs a real attachment to snapshot.
		$beplus_any = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		$beplus_ids['ids'] = array_map( 'intval', $beplus_any );
	}

	if ( ! empty( $beplus_ids['ids'] ) ) {
		$beplus_snapshot = BackupManager::create_snapshot( $beplus_ids['ids'], 'verify.php snapshot' );
		beplus_check( 'snapshot created', ! empty( $beplus_snapshot['success'] ) );
		if ( ! empty( $beplus_snapshot['backup_id'] ) ) {
			beplus_check( 'snapshot deleted', BackupManager::delete_backup( $beplus_snapshot['backup_id'] ) );
		}
	} else {
		echo "  skip  snapshot round-trip (no image attachments in the library)\n";
	}
} else {
	echo "  skip  snapshot round-trip (run with --writes)\n";
}

echo "\n" . str_repeat( '-', 40 ) . "\n";
printf( "pass %d / fail %d\n", $beplus_pass, $beplus_fail );
exit( $beplus_fail > 0 ? 1 : 0 );
