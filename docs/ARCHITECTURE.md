# Architecture

## System overview

The plugin uses a small service container plus WordPress hooks. `Core\Plugin::boot()` registers services, boots every module (`register()`), and registers the REST controllers on `rest_api_init`.

```text
beplus-ai-image-alt-text-generator.php
  -> Core\Plugin + Core\Container
      -> SettingsRegistry        (option, defaults, sanitization, settings page shell)
      -> Core\AssetLoader        (admin CSS/JS + localized REST payload)
      -> Providers\ProviderRegistry (Gemini / OpenAI / Anthropic)
      -> Admin\AdminMenu         (top-level menu: Bulk Generator, Settings)
      -> Admin\BulkGeneratorPage (wizard UI, review table)
      -> Admin\MediaLibraryIntegration (media column, quick generate, auto-generate)
      -> Admin\ProductEditorMeta (product metabox)
      -> REST controllers on rest_api_init
```

## Request flows

### 1. Scan

1. User opens **Beplus Alt Text → Bulk Generator**, picks a scope (All Linked / Products / Categories / Pages / Media Library / **Advanced Settings**) and optionally “Only images missing alt text”.
2. With **Advanced Settings** the page reveals a panel listing every public post type and taxonomy; the user ticks what to include.
3. `POST /scan` → `Engine\Scanner::scan( $scope, $missing_only, $args )`:
   - builds the ID set from featured images, galleries, parent attachments and term thumbnails for the selected targets,
   - validates every ID is an existing `attachment` with an `image/*` mime type,
   - chunked (5 000 IDs) meta lookups split IDs into “has alt” / “missing alt”,
   - returns `stats` **and** `items` (one row per attachment with thumbnail, context, current alt text), so the table renders immediately.
4. The page then persists the scan (`POST /scan/state`: scope, advanced selections, stats, IDs, status map) to user meta.

### 1b. Reload / restore

On page load the UI calls `GET /scan/state`. If a scan exists it restores the form controls, re-renders the statistics and rebuilds the table through `POST /scan/rows` (200 IDs per request). Saved rows are rehydrated with their generated text and status, so no re-scan is needed.

### 2. Generate

There is **no** review/dry-run mode. Generation always persists.

1. Three entry points: the **Generate** button on a row, **Generate Selected**, **Generate All**.
2. The browser sends chunks of `batch_size` IDs to `POST /batch/generate`.
3. The **first** chunk also sends `is_first_batch` + `all_target_ids`, so `BatchController` creates one JSON snapshot before any write.
4. For each ID `Batch\BatchProcessor::process_single()`:
   - `Engine\ImageEncoder` reads the attachment (`medium_large` when available, else `large`, else original) → base64 + data URI + matching URL,
   - `Engine\ContextEnricher` resolves product/category/page/media context,
   - `Engine\PromptBuilder` builds system + user prompts,
   - `Providers\ProviderRegistry::get_active_provider()` calls the provider,
   - `Engine\RuleValidator` strips prohibited words, prefixes and over-length text,
   - `Storage\MetaWriter::update_alt_text()` writes `_wp_attachment_image_alt`.
5. The row updates in place (current alt text + Saved/Error badge) and the button becomes **Regenerate**.

### 3. Single-image quick generate

- Media Library column button and product metabox button call `POST /batch/generate` with `attachment_ids=[id]`, `is_first_batch=true`, `all_target_ids=[id]`.
- `Admin\MediaLibraryIntegration::handle_auto_generate_on_upload()` runs the same synchronously on `add_attachment` when **Auto-Generate on Upload** is enabled.

### 4. Manual edits

`POST /batch/apply-single` and `POST /batch/apply-bulk` persist hand-edited alt text (used by the backup/restore tooling and integrations); both snapshot first.

### 5. Rollback

`GET` the Backups tab → `Storage\BackupManager::get_backups()` lists JSON files. **Rollback** → `POST /backups/rollback` restores every stored `_wp_attachment_image_alt` value and clears post caches.

### 5. Model discovery

Settings → API Providers:
- `POST /models` with `provider`, optional `api_key` and optional `base_url`.
- Gemini: direct `GET /v1beta/models?key=…` (falls back to `/v1`) using the typed key; if no key, WordPress Native Connectors (`\WordPress\GoogleAiProvider\…`) are used; finally a static fallback list.
- OpenAI: `GET /v1/models` filtered to chat/vision families; static fallback.
- Anthropic: static list.
- Command Code: `GET {base}/models` on `https://api.commandcode.ai/provider/v1` (public catalogue, 100+ models).
- Custom provider: `GET {base}/models` on the user-supplied base URL (requires the base URL; key optional).
- Response groups models into `recommended` (Flash/Mini families) and all models; the UI preselects the first recommended model when none is stored.

## Storage and data contracts

| Data | Where |
| --- | --- |
| Settings | option `beplus_ai_image_alt_text_generator_settings` (array) |
| Alt text | post meta `_wp_attachment_image_alt` |
| Backups | `wp-content/uploads/beplus-alt-backups/backup-YYYY-MM-DD-HHMMSS-xxxxxx.json` |
| Scan state | user meta `beplus_alt_text_scan_state` (per admin user) |
| Error log | `wp-content/uploads/beplus-alt-logs/alt-text-YYYY-MM-DD.log` |

Backup JSON shape:

```json
{
  "backup_id": "backup-2026-11-17-083636-dUvOmt",
  "created": "2026-11-17T08:36:36+00:00",
  "total": 1204,
  "note": "Automated bulk update snapshot",
  "items": { "1204": "old alt text", "1205": "" }
}
```

## Settings model

`Settings\SettingsRegistry::get_defaults()` is the single defaults source. `sanitize_settings()` **merges**:

```text
stored   = get_option( OPTION_KEY )                 // may be empty
base     = array_merge( defaults, stored )
result   = base, then overwrite only keys present in the submitted input
```

Consequences:

- Saving the **Providers** tab cannot wipe General/Rules values and vice versa.
- Checkbox groups are only rewritten when their owning tab is submitted (guarded by an “anchor” field such as `default_scope`).
- Text fields are never blanked by accident: model keys only update when the submitted value is non-empty.

The settings page renders **one tab panel per request** (server-side), with standard `admin.php?page=…&tab=…` navigation and a hidden `current_tab` field so `preserve_settings_tab()` can keep the user on the same tab after `options.php` redirects.

## Source layout

| Path | Responsibility |
| --- | --- |
| `src/Core/` | bootstrap, container, abstract module, hook constants, asset loader |
| `src/Providers/` | provider contract, base HTTP/cleanup logic, registry, Gemini/OpenAI/Anthropic, OpenAI-compatible base + Command Code + Custom |
| `src/Engine/` | image encoding, context enrichment, prompt building, rule validation, scanning, URL→attachment resolution (`AttachmentResolver`), layered content discovery (`ContentDiscovery`) |
| `src/Batch/` | per-image processing (`BatchProcessor`), throttle/backoff (`RateLimiter`) |
| `src/Storage/` | alt text writes/deletes, backup/rollback |
| `src/Settings/` | option registration, sanitization, page shell, tabs |
| `src/Admin/` | menu, bulk generator UI, media library, product metabox |
| `src/REST/` | scan + discovery, batch, backups, test-connection, models, logs |
| `admin/js/src/` | `admin-settings.js`, `bulk-generator.js` |
| `admin/scss/` | `admin.scss` |
| `includes/` | helper functions (`common.php`) and plugin action links (`hooks.php`) |

## JavaScript responsibilities

`bulk-generator.js`

- Scope toggle: reveals the Advanced panel only for the `advanced` scope; `frontend` locks the rendered-HTML checkbox on.
- Scanner request (`/scan`), stats + full table rendering (HTML-escaped, `#` column, row checkboxes).
- Discovery loop (`/scan/discover`): runs `discover` then optional `crawl`, appends new rows via `/scan/rows`, dedupes by ID, resumes from the saved cursor after a reload, and can be stopped mid-run.
- Clear-alt button (non-production only) via `/scan/clear-alt`.
- Selection helpers: select-all, “Generate Selected”, “Generate All”, per-row **Generate**, and “Continue generation” for IDs still unsaved after a reload.
- Chunked `batch/generate` loop: 25-ID chunks, `time_budget: 15` per request, progress, ETA, Stop, per-row status updates. IDs the server did not reach (`remaining`) go back to the front of the in-page queue.
- Scan-state persistence (`/scan/state`) so a reload rebuilds the table and offers “Continue generation” instead of a re-scan.
- Quick-generate handlers for the media column and product metabox (always request a snapshot).

`admin-settings.js`

- API connection tests (`test-connection`).
- Model discovery (`models`), “Reload Models”, manual-entry toggle, submit-time value sync.
- Preset toggle (custom prompt rows).
- Backup rollback/delete.

## Extensibility

All hook names are constants in `src/Core/HookManager.php`:

- `beplus_alt_text.services`, `beplus_alt_text.providers`
- `beplus_alt_text.context`, `.prompt`, `.system_prompt`, `.generated_alt`, `.prohibited_words`
- `beplus_alt_text.attachment_data`, `.load_admin_assets`
- `beplus_alt_text.before_batch`, `.after_batch`, `.before_generate`, `.after_generate`, `.alt_updated`, `.backup_created`, `.backup_restored`

A provider implements `Providers\ProviderInterface` (`get_id`, `get_name`, `get_models`, `get_default_model`, `is_configured`, `test_connection`, `generate_alt_text`) and is registered through the `providers` filter.
