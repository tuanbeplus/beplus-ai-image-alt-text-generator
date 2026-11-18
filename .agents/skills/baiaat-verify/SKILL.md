---
name: baiaat-verify
description: How to prove behaviour in Beplus AI Image Alt Text Generator using the Local WordPress bootstrap, REST calls and direct DB queries. Use before claiming a fix works.
---

# Verification

There is no test suite. Verify with real execution.

## 1. Bootstrap WordPress (Local by Flywheel)

```bash
php -r '
ini_set("mysqli.default_socket", "/Users/macbookpro/Library/Application Support/Local/run/GbQB4tfO_/mysql/mysqld.sock");
require_once "/Users/macbookpro/Local_Sites/beplus-plugins/app/public/wp-load.php";
wp_set_current_user(1);
// assertions
'
```

Find the socket if the path changed:

```bash
find "$HOME/Library/Application Support/Local/run" -name mysqld.sock
```

A wrong socket produces “Error establishing a database connection” — that is an
environment problem, not a plugin bug.

## 2. Settings persistence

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

$general = $reg->sanitize_settings( array( 'default_scope' => 'wc_products', 'batch_size' => '20' ) );
// assert: $general['gemini_api_key'] === 'KEY_X'
```

## 3. Scanner / stats

```php
$scan = \BeplusAiImageAltTextGenerator\Engine\Scanner::scan( 'all_media', true );
printf( "targeted=%d missing=%d has=%d ids=%d items=%d\n",
    $scan['stats']['total_targeted'], $scan['stats']['missing_alt'],
    $scan['stats']['has_alt'], count( $scan['ids'] ), count( $scan['items'] ) );
```

Advanced scope:

```php
$scan = \BeplusAiImageAltTextGenerator\Engine\Scanner::scan(
    'advanced',
    true,
    array( 'post_types' => array( 'post', 'page' ), 'taxonomies' => array( 'category' ) )
);
```

## 4. REST routes registered

```php
$routes = array_keys( rest_get_server()->get_routes() );
$ours   = array_filter( $routes, fn( $r ) => 0 === strpos( $r, '/beplus-ai-image-alt-text-generator' ) );
// expect: scan, batch/generate, batch/process (alias), batch/apply-single,
//         batch/apply-bulk, backups/rollback, backups/delete, test-connection, models
```

## 5. Models endpoint

```php
$c   = new \BeplusAiImageAltTextGenerator\REST\ModelController();
$req = new WP_REST_Request( 'POST', '/x' );
$req->set_param( 'provider', 'gemini' );
$data = $c->get_available_models( $req )->get_data();
// expect ok=true, count>0, first id 'gemini-flash-latest'
```

## 6. Settings page render

```php
require_once ABSPATH . 'wp-admin/includes/template.php';
$reg = new \BeplusAiImageAltTextGenerator\Settings\SettingsRegistry(
    beplus_ai_image_alt_text_generator_container()
);
foreach ( array( 'general', 'providers', 'rules', 'backups', 'docs' ) as $tab ) {
    $_GET['tab'] = $tab;
    ob_start(); $reg->render_settings_page(); $html = ob_get_clean();
    // assert substr_count( $html, 'beplus-nav-tabs' ) === 1
    // assert settings tabs contain exactly one <form>
}
```

## 7. Backups

```php
use BeplusAiImageAltTextGenerator\Storage\BackupManager;
$c = BackupManager::create_snapshot( array( 123, 124 ), 'test' );
BackupManager::restore_backup( $c['backup_id'] );
BackupManager::delete_backup( $c['backup_id'] );
```

## 8. Real API call

Never fabricate provider results. If you have no API key, say so. A live check is:

```php
$registry = beplus_ai_image_alt_text_generator_container()
    ->get( \BeplusAiImageAltTextGenerator\Providers\ProviderRegistry::class );
echo wp_json_encode( $registry->get_active_provider()->test_connection() );
```

## Reporting

State exactly what you ran and what it returned. If a tool or key is unavailable,
say that plainly. Do not claim to have seen an image.
