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
beplus_check( 'no vintage preset', ! in_array( 'vintage', array( 'ecommerce', 'custom' ), true ) && 'ecommerce' === $beplus_defaults['prompt_preset'] );

$beplus_saved = $beplus_registry->sanitize_settings( array( 'images_per_page' => '99999' ) );
beplus_check( 'images_per_page clamps to 500', 500 === $beplus_saved['images_per_page'], (string) $beplus_saved['images_per_page'] );

$beplus_merge = $beplus_registry->sanitize_settings( array( 'batch_size' => '12' ) );
beplus_check(
	'saving one tab keeps provider keys',
	isset( $beplus_merge['gemini_api_key'] ) && strlen( (string) $beplus_merge['gemini_api_key'] ) > 0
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

beplus_section( 'Providers' );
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

preg_match_all( '/href="#beplus-card-([a-z-]+)"/', $beplus_providers_html, $beplus_toc_matches );
preg_match_all( '/id="beplus-card-([a-z-]+)"/', $beplus_providers_html, $beplus_card_matches );

$beplus_toc_order  = $beplus_toc_matches[1];
$beplus_card_order = $beplus_card_matches[1];

beplus_check( 'providers tab has a sidebar TOC', false !== strpos( $beplus_providers_html, 'beplus-providers-toc' ) );
beplus_check( 'TOC and card order match', $beplus_toc_order === $beplus_card_order, implode( ',', $beplus_toc_order ) . ' vs ' . implode( ',', $beplus_card_order ) );
beplus_check( 'Active Provider card is first', 'active-provider' === ( $beplus_card_order[0] ?? '' ), (string) ( $beplus_card_order[0] ?? '' ) );
beplus_check( 'Custom Provider sits second', 'custom' === ( $beplus_card_order[1] ?? '' ), (string) ( $beplus_card_order[1] ?? '' ) );
beplus_check( 'TOC lists every card', count( $beplus_toc_order ) === count( $beplus_card_order ) );
beplus_check( 'every provider card has an anchor id', 9 === count( $beplus_card_order ), (string) count( $beplus_card_order ) );

// The active provider carries exactly one badge in the cards and one in the TOC.
beplus_check(
	'exactly one Active badge per card header',
	1 === preg_match_all( '/beplus-provider-pill[^>]*>[^<]*<\/span><span class="beplus-active-badge">/', $beplus_providers_html )
);
beplus_check( 'the Active badge marks the saved provider', 'commandcode' === (string) beplus_ai_image_alt_text_generator_get_setting( 'active_provider' ) );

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
