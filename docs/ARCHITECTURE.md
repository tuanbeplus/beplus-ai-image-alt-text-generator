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
      -> Admin\BulkGeneratorPage (media browser UI, paged table)
      -> Admin\MediaLibraryIntegration (media column, quick generate, auto-generate)
      -> REST controllers on rest_api_init (media, batch, backups, models, logs)
```

## Request flows

### 1. Browse

1. User opens **Beplus Alt Text → Bulk Generator**. The table loads by itself — there is no scan button and no scope select.
2. On DOM ready the UI reads the filter set from the URL (`page`, `per_page`, `search`, `missing_only`, `orderby`, `order`), falling back to the saved settings, and calls `POST /media/query`.
3. `REST\MediaController::query()` → `Engine\MediaQuery::page()`:
   - sanitizes the filter set once (`filters()`), clamps the page size (`clamp_per_page()`, cap 500),
   - resolves the page's IDs (one `WP_Query`; the total comes from the same query's `found_posts`),
   - hydrates those IDs with `get_posts( post__in )` and the post meta cache primed,
   - gets context labels from `ContextEnricher::bulk_hints()` (three batched queries),
   - returns `total`, `total_pages`, `from`, `to`, `items` and the library `stats`.
   Cost is 6–12 queries per page and does not grow with the size of the library.
4. Toolbar changes (search with a 400 ms debounce, the "Show" filter, sort, page size) reset to page 1; the filter set is mirrored into the URL with `history.replaceState`, so a reload keeps the view.

### 1b. Text search

WordPress attachment search only matches the attachment's own columns, so the query would miss a product name. When `search` is set, `MediaQuery::search_ids()` runs a prepared SQL query that also matches `_wp_attached_file`, the featured-image post title (`_thumbnail_id` → post) and the parent post title, then counts with `COUNT(DISTINCT)`.

### 2. Generate

There is **no** review/dry-run mode. Generation always persists.

1. Three entry points: the **Generate** button on a row, **Generate Selected**, **Generate All**.
2. Row and "Generate Selected" send chunks of `batch_size` IDs to `POST /batch/generate`. The browser keeps up to `concurrency` (1–6, default 5) of those requests in flight at once; each one is still an independent, time-boxed call. The **first** chunk of the run also sends `is_first_batch` + `all_target_ids`, so `BatchController` creates one JSON snapshot before any write.
3. **Generate All** first calls `POST /media/snapshot` (one backup for the whole filtered set, up to `MediaQuery::MAX_SWEEP` = 50 000 IDs) and then streams IDs from `POST /media/ids`. That endpoint walks a keyset cursor over the table's own sort column (`post_date`/`post_title` plus `ID` as tiebreaker), so the run follows the visible order — top row first — and images that stop matching the filter mid-run (their alt text was just written) cannot shift the window and make a neighbour be skipped or repeated.
4. For each ID `Batch\BatchProcessor::process_single()`:
   - `Engine\ImageEncoder` reads the attachment (`medium_large` when available, else `large`, else original) → base64 + data URI + matching URL,
   - `Engine\ContextEnricher::enrich()` resolves product/category/page/media context (full, with attributes — this is the only place the expensive version is used),
   - `Engine\PromptBuilder` builds system + user prompts,
   - `Providers\ProviderRegistry::get_active_provider()` calls the provider,
   - `Engine\RuleValidator` strips prohibited words, prefixes and over-length text,
   - `Storage\MetaWriter::update_alt_text()` writes `_wp_attachment_image_alt`.
5. The row updates in place (current alt text + Saved/Error badge) and the button becomes **Regenerate**.

### 2b. Resume after a reload

There is no persisted run state. With the **Show** filter on **Missing alt text only**, generated images drop out of the filter, so reloading the page shows exactly what is left and the run continues naturally. With **All images** selected, a reload restarts the full list; the toolbar shows a hint saying so.

### 3. Single-image quick generate

- Media Library column button, and the "Generate alt text" button under the alt field in the media modal / attachment edit screen, call `POST /batch/generate` with `attachment_ids=[id]`, `is_first_batch=true`, `all_target_ids=[id]`. The column button renders **only when the image has no alt text** and disappears after a successful generate, so the column cannot be used to overwrite existing text; the modal and attachment-edit buttons are always available because there the user is deliberately replacing the value.

  Resolving *which* attachment that button belongs to is the fragile part: the modal has no `data-id` on the details pane, and `wp.media.frame` is only assigned by `wp.media.editor` (the "Add Media" button), so it is empty in the Media Library grid modal. `modalAttachmentId()` therefore walks every `wp.media.frames` entry and tries, in order: the frame's own `model` (the Edit Attachment frame is built with `model:` and has no selection), then `state().get('selection').first()`, then the highlighted `li.attachment.selected`. Each probe is wrapped so an unopened frame cannot throw.
- `Admin\MediaLibraryIntegration::handle_auto_generate_on_upload()` runs the same synchronously on `add_attachment` when **Auto-Generate on Upload** is enabled.

### 4. Manual edits

`POST /batch/apply-single` and `POST /batch/apply-bulk` persist hand-edited alt text (used by the backup/restore tooling and integrations); both snapshot first.

### 5. Clear alt text

`POST /media/clear-alt` snapshots every image matching the current filter and then deletes `_wp_attachment_image_alt`. The button renders only when `wp_get_environment_type() !== 'production'` and the route returns 403 there.

### 5. Rollback

`GET` the Backups tab → `Storage\BackupManager::get_backups()` lists JSON files. Each row has **View file** (`POST /backups/read` returns the parsed payload), **Rollback** (`POST /backups/rollback` restores every stored `_wp_attachment_image_alt` value and clears post caches) and **Delete** (`POST /backups/delete`).

### 5. Model selection

Settings → API Providers does **not** call the network. Every model dropdown is rendered server-side from `Providers\ModelCatalog` (D-038):

- The catalogue is a curated `provider => (model_id => label)` map shipped with the plugin, limited to multimodal chat models. Refresh it in a release by calling `POST /models` (below), copying the filtered ids in, and bumping the version.
- `custom` has no list: that endpoint is user-supplied, so the card offers manual entry only.
- Manual entry is available on every card, and a saved id missing from the catalogue is appended to its dropdown so it is never silently reset.
- `REST\ModelController` still exists as **release tooling**: `POST /models` with `provider`, optional `api_key` and optional `base_url` returns what that gateway currently reports, filtered through `is_vision_model()`.
  - Gemini: direct `GET /v1beta/models?key=…` (falls back to `/v1`); without a key it reads WordPress Native Connectors (`\WordPress\GoogleAiProvider\…`); with neither it returns the bundled catalogue.
  - OpenAI: `GET /v1/models` filtered to vision families.
  - Anthropic: a static list (its `/models` endpoint is not public).
  - Command Code: `GET {base}/models` on `https://api.commandcode.ai/provider/v1`.
  - Custom: `GET {base}/models` on the user-supplied base URL.
- The response groups models into `recommended` (Flash/Mini families) and all models.

## Storage and data contracts

| Data | Where |
| --- | --- |
| Settings | option `beplus_ai_image_alt_text_generator_settings` (array) |
| Alt text | post meta `_wp_attachment_image_alt` |
| Backups | `wp-content/uploads/beplus-alt-backups/backup-YYYY-MM-DD-HHMMSS-xxxxxx.json` |
| Error log | `wp-content/uploads/beplus-alt-logs/alt-text-YYYY-MM-DD.log` |

There is **no** persisted browser state: the table is rebuilt from the URL filter set on every load, and generation progress is not stored (see §2b).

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
- Checkbox groups are only rewritten when their owning tab is submitted (guarded by an “anchor” field such as `images_per_page`).
- Text fields are never blanked by accident: model keys only update when the submitted value is non-empty.

The settings page renders **one tab panel per request** (server-side), with standard `admin.php?page=…&tab=…` navigation and a hidden `current_tab` field so `preserve_settings_tab()` can keep the user on the same tab after `options.php` redirects.

## Source layout

| Path | Responsibility |
| --- | --- |
| `src/Core/` | bootstrap, container, abstract module, hook constants, asset loader |
| `src/Providers/` | provider contract, base HTTP/cleanup logic, registry, Gemini/OpenAI/Anthropic, OpenAI-compatible base + Command Code + Custom |
| `src/Engine/` | image encoding, context enrichment (`bulk_hints()` for the table, `enrich()` for generation), prompt building, rule validation, paginated media browsing (`MediaQuery`) |
| `src/Batch/` | per-image processing (`BatchProcessor`), throttle/backoff (`RateLimiter`) |
| `src/Storage/` | alt text writes/deletes, backup/rollback |
| `src/Settings/` | option registration, sanitization, page shell, tabs |
| `src/Admin/` | menu, bulk generator UI (paginated media browser), media library |
| `src/REST/` | media browser, batch, backups, test-connection, models, logs |
| `admin/js/src/` | `admin-settings.js`, `bulk-generator.js` |
| `admin/scss/` | `admin.scss` entry → `_tokens.scss` (variables + banner mixin), `_icons.scss` (hardened dashicon base), `_generator.scss`, `_settings.scss`, `_media-library.scss` |
| `includes/` | helper functions (`common.php`), dashicon name map (`icons.php`), plugin action links (`hooks.php`) |

## JavaScript responsibilities

`bulk-generator.js`

- URL-driven filter state (`page`, `per_page`, `search`, `missing_only`, `orderby`, `order`), mirrored with `history.replaceState`.
- Page load (`/media/query`): skeleton rows, then stat-free table rendering (HTML-escaped, `#` column, row checkboxes) and the pagination footer (summary, page buttons, jump field).
- Debounced search (400 ms) plus Enter, the "Show" select (all / missing alt text only), sort select and per-page select; each resets to page 1. Reload re-fetches the current page after clearing the run monitor (the previous run's summary, counters and bar are reset, not left on screen) and is refused while a run is in progress.
- Selection helpers: select-all on the current page, “Generate Selected”, “Generate All”, per-row **Generate**.
- `Generate All` → `/media/snapshot` once, then `/media/ids` cursor pages streamed into `batch/generate`.
- Chunked `batch/generate` loop: `batch_size` per request, `time_budget: 15` per request, Stop, per-row status updates. IDs the server did not reach (`remaining`) go back to the front of the in-page queue.
- Request pool: up to `concurrency` (1–6, default 5) `batch/generate` calls in flight (`pump()` / `launchChunk()` / `maybeFinish()` / `drainAndFinish()`). A worker starts only while a slot is free, so no single request grows longer. A `cooldown` in the response holds every slot until it expires (rate limit), and Stop drains the in-flight requests before reporting.
- Run monitor: percentage, progress bar with `aria-valuenow`, done/remaining/speed/time-left/errors counters.
- Floating error toasts (top-right) that stay until dismissed; repeats of the same message collapse with a counter. No `window.alert` anywhere in this bundle.
- Clear-alt button (non-production only) via `/media/clear-alt`.
- Quick-generate handlers for the media column and the injected media-modal / attachment-edit buttons (always request a snapshot).

`admin-settings.js`

- API connection tests (`test-connection`).
- Model picker: dropdown ↔ manual entry toggle and submit-time value sync. The options are rendered by PHP from `Providers\ModelCatalog`; there is no discovery request (D-038).
- Preset toggle (custom prompt rows).
- Backup rollback/delete.

## Extensibility

All hook names are constants in `src/Core/HookManager.php`:

- `beplus_alt_text.services`, `beplus_alt_text.providers`
- `beplus_alt_text.context`, `.prompt`, `.system_prompt`, `.generated_alt`, `.prohibited_words`
- `beplus_alt_text.attachment_data`, `.load_admin_assets`
- `beplus_alt_text.before_batch`, `.after_batch`, `.before_generate`, `.after_generate`, `.alt_updated`, `.backup_created`, `.backup_restored`

A provider implements `Providers\ProviderInterface` (`get_id`, `get_name`, `get_models`, `get_default_model`, `is_configured`, `test_connection`, `generate_alt_text`) and is registered through the `providers` filter.
