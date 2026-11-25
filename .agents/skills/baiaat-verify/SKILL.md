---
name: baiaat-verify
description: How to prove behaviour in Beplus AI Image Alt Text Generator using the Local WordPress bootstrap, REST calls and direct DB queries. Use before claiming a fix works.
---

# Verification

There is no PHPUnit suite. `php bin/verify.php` covers the recurring assertions; anything
specific to your change still needs a real bootstrap script or REST call.

## 0. Hard limits

- **Text assertions only.** Render markup in PHP and assert with `strpos`/counts; run
  `php -l`, ESLint, Stylelint, PHPCS. That is the whole surface.
- **Never screenshot and never read a file image.** No headless browser, no
  `--screenshot`, no `read` of a `.png`/`.jpg`/`.webp` from disk. Each image is embedded as
  base64 and re-sent on every later turn — one 300 KB screenshot costs ~90k tokens forever.
  The user tests the real UI; say clearly what you did and did not verify.
- **Only the user's images may be read.** An image the user attaches in the conversation is
  their input — reading it is allowed and expected. An image the agent would produce itself
  (screenshot, headless render, generated PNG) is never created and never read.

## 1. Run the harness first

```bash
php bin/verify.php            # settings, media browser, routes, admin renders
php bin/verify.php --writes   # adds backup create/delete
php bin/test-rate-limit.php   # 429 / Retry-After path, stub provider, no credits
php bin/test-unsupported-formats.php  # SVG / AVIF conversion matrix
node bin/test-pool.mjs        # request-pool scheduling
node bin/test-pool-edge.mjs   # stop / cooldown / drain edge cases
```

Exit code is non-zero on any failure, so it is the default gate before reporting.

## 2. Bootstrap for one-off assertions

```bash
php -r 'require "bin/wp-bootstrap.php"; /* assertions */'
```

`bin/wp-bootstrap.php` resolves the Local DB socket itself (`BEPLUS_WP_SOCKET`, then the
first `mysqld.sock` under `~/Library/Application Support/Local/run`), loads WordPress and
sets user 1. Never hard-code a socket path — a stale path is the usual cause of
“Error establishing a database connection”, which is an environment problem, not a bug.

## 3. Settings persistence

```php
$reg = new \BeplusAiImageAltTextGenerator\Settings\SettingsRegistry(
    beplus_ai_image_alt_text_generator_container()
);
$providers = $reg->sanitize_settings( array(
    'active_provider' => 'gemini',
    'gemini_api_key'  => 'KEY_X',
    'gemini_model'    => 'gemini-flash-latest',
) );
update_option( \BeplusAiImageAltTextGenerator\Settings\SettingsRegistry::OPTION_KEY, $providers );

$general = $reg->sanitize_settings( array( 'images_per_page' => '100', 'batch_size' => '20' ) );
// assert: $general['gemini_api_key'] === 'KEY_X'
// assert: $general['images_per_page'] === 100
```

## 4. Media browser / paging

```php
use BeplusAiImageAltTextGenerator\Engine\MediaQuery;

$filters = MediaQuery::filters( array( 'missing_only' => true, 'orderby' => 'date', 'order' => 'desc' ) );
$page    = MediaQuery::page( $filters, 1, 50, true );

printf( "total=%d pages=%d from=%d to=%d rows=%d\n",
    $page['total'], $page['total_pages'], $page['from'], $page['to'], count( $page['items'] ) );
// assert: count($page['items']) <= 50, $page['total_pages'] === ceil($page['total']/50)
// assert: $page['stats']['total_images'] === total image attachments in the library
```

Cost check (must not grow with library size):

```php
global $wpdb;
$before = $wpdb->num_queries;
MediaQuery::page( $filters, 1, 500 );
printf( "queries for 500 rows: %d\n", $wpdb->num_queries - $before );   // expect < 15
```

Cursor stability for "Generate All":

```php
$all = array(); $after = 0;
do {
    $batch  = MediaQuery::ids( $filters, $after, 50 );
    $all    = array_merge( $all, $batch['ids'] );
    $after  = $batch['after_id'];
} while ( ! $batch['done'] );
// assert: count($all) === count(array_unique($all))
// assert: count($all) === count( MediaQuery::sweep_ids( $filters ) )
```

Search must match product names, file names and attachment titles:

```php
$milan = MediaQuery::page( MediaQuery::filters( array( 'search' => 'milan' ) ), 1, 10 );
// assert: every row's title/filename/product title contains "milan"
```

## 5. REST routes registered

```php
$routes = array_keys( rest_get_server()->get_routes() );
$ours   = array_filter( $routes, fn( $r ) => 0 === strpos( $r, '/beplus-ai-image-alt-text-generator' ) );
// expect: media/query, media/ids, media/snapshot, media/clear-alt,
//         batch/generate, batch/process (alias), batch/apply-single,
//         batch/apply-bulk, backups/rollback, backups/delete, test-connection, models,
//         logs, logs/clear
```

## 6. Model catalogue (no discovery)

The settings UI never fetches models (D-038). Assert the catalogue instead:

```php
$catalog = \BeplusAiImageAltTextGenerator\Providers\ModelCatalog::all();
// expect: gemini/openai/anthropic/commandcode/deepseek/grok/openrouter present,
//         'custom' absent; every id is a vision chat model
var_dump( \BeplusAiImageAltTextGenerator\Providers\ModelCatalog::for_provider( 'gemini', 'not-in-list' ) );
// expect: the unknown id is appended as "<id> (current)"
```

`REST\ModelController` is release tooling only. Use it to refresh the catalogue, not
to render the page:

```php
$c   = new \BeplusAiImageAltTextGenerator\REST\ModelController();
$req = new WP_REST_Request( 'GET', '/x' );
$req->set_param( 'provider', 'commandcode' );
$data = $c->get_available_models( $req )->get_data();
// expect ok=true, and every id vision-capable (no '-image', 'coder', 'reasoner'...)
```

## 7. Settings page render

```php
require_once ABSPATH . 'wp-admin/includes/template.php';
$reg = new \BeplusAiImageAltTextGenerator\Settings\SettingsRegistry(
    beplus_ai_image_alt_text_generator_container()
);
foreach ( array( 'general', 'providers', 'rules', 'backups', 'logs', 'docs' ) as $tab ) {
    $_GET['tab'] = $tab;
    ob_start(); $reg->render_settings_page(); $html = ob_get_clean();
    printf( "%s: tabs=%d forms=%d\n", $tab,
        substr_count( $html, 'beplus-alt-settings__tab' ),
        substr_count( $html, '<form' ) );
}
// assert: 'general' has images_per_page + orderby + order fields and no default_scope / max_scan_images
```

## 8. Backups

```php
use BeplusAiImageAltTextGenerator\Storage\BackupManager;
$c = BackupManager::create_snapshot( array( 123, 124 ), 'test' );
BackupManager::restore_backup( $c['backup_id'] );
BackupManager::delete_backup( $c['backup_id'] );
```

## 9. Real API call

Never fabricate provider results. If you have no API key, say so. A live check is:

```php
$registry = beplus_ai_image_alt_text_generator_container()
    ->get( \BeplusAiImageAltTextGenerator\Providers\ProviderRegistry::class );
echo wp_json_encode( $registry->get_active_provider()->test_connection() );
```

## 10. UI changes: assert the markup, never look at it

There is no screenshot step. Render the page in PHP and assert on the string:

```php
$page = beplus_ai_image_alt_text_generator_container()->get( \BeplusAiImageAltTextGenerator\Admin\BulkGeneratorPage::class );
ob_start(); $page->render(); $html = ob_get_clean();

// presence of the ids the JS binds to
// ordering that CSS alone cannot express
// one occurrence per column header
```

`bin/verify.php` already covers the generator page, every settings tab and the backup
viewer this way. Add a check there instead of taking a picture.

## Reporting

State exactly what you ran and what it returned. If a tool or key is unavailable,
say that plainly. Never claim to have seen a rendered page or an image — the user tests
the UI.
