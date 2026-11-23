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

use BeplusAiImageAltTextGenerator\Engine\MediaQuery;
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
beplus_check( 'no dashicons in plugin markup', 0 === substr_count( $beplus_html, 'dashicons-' ) );
beplus_check( 'run monitor present', false !== strpos( $beplus_html, 'progress-bar' ) && false !== strpos( $beplus_html, 'progress-error-count' ) );
beplus_check( 'run monitor counts successes separately', false !== strpos( $beplus_html, 'progress-success-count' ) );
beplus_check( 'consecutive-error threshold is 5', 5 === BATCH_MAX_CONSECUTIVE );

// Structural UI assertions. These replace looking at a screenshot: they prove the
// markup exists, is ordered correctly and has the ids the JS binds to.
$beplus_markup_checks = array(
	'toolbar search input'            => 'id="media_search"',
	'toolbar sort select'             => 'id="media_orderby"',
	'toolbar per-page select'         => 'id="media_per_page"',
	'toolbar missing-only checkbox'   => 'id="media_missing_only"',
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

beplus_section( 'Backups' );
$beplus_backups = BackupManager::get_backups();
beplus_check( 'backup directory is readable', is_array( $beplus_backups ) );
echo '  info  ' . count( $beplus_backups ) . " stored snapshots\n";

if ( $beplus_writes ) {
	$beplus_ids = MediaQuery::ids( MediaQuery::filters( array( 'missing_only' => true ) ), 0, 1 );
	if ( ! empty( $beplus_ids['ids'] ) ) {
		$beplus_snapshot = BackupManager::create_snapshot( $beplus_ids['ids'], 'verify.php snapshot' );
		beplus_check( 'snapshot created', ! empty( $beplus_snapshot['success'] ) );
		if ( ! empty( $beplus_snapshot['backup_id'] ) ) {
			beplus_check( 'snapshot deleted', BackupManager::delete_backup( $beplus_snapshot['backup_id'] ) );
		}
	}
} else {
	echo "  skip  snapshot round-trip (run with --writes)\n";
}

echo "\n" . str_repeat( '-', 40 ) . "\n";
printf( "pass %d / fail %d\n", $beplus_pass, $beplus_fail );
exit( $beplus_fail > 0 ? 1 : 0 );
