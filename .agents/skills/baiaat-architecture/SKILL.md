---
name: baiaat-architecture
description: Where code lives in Beplus AI Image Alt Text Generator and how a request flows from the admin UI through REST, engines, providers and storage. Use when deciding which file a change belongs in.
---

# Architecture map

## Layers

| Layer | Path | Responsibility |
| --- | --- | --- |
| Bootstrap | `beplus-ai-image-alt-text-generator.php` | constants, autoloader, activation, hooks |
| Core | `src/Core/` | `Plugin`, `Container`, `AbstractModule`, `HookManager`, `AssetLoader` |
| AI providers | `src/Providers/` | `ProviderInterface`, `AbstractProvider`, `ProviderRegistry`, `ModelCatalog` (bundled model lists), `BeplusFreeProvider` + `QuotaState` (bundled free tier, D-039), Gemini/OpenAI/Anthropic |
| Engine | `src/Engine/` | `ImageEncoder`, `ContextEnricher` (`enrich()` + `bulk_hints()`), `PromptBuilder`, `RuleValidator`, `MediaQuery` (paged browsing) |
| Batch | `src/Batch/` | `BatchProcessor` (per image), `RateLimiter` (throttle/backoff) |
| Storage | `src/Storage/` | `MetaWriter` (`_wp_attachment_image_alt`), `BackupManager` (JSON snapshots) |
| Settings | `src/Settings/` | `SettingsRegistry` (option, sanitization, page shell) + `Tabs/` |
| Admin | `src/Admin/` | `AdminMenu`, `BulkGeneratorPage`, `MediaLibraryIntegration` |
| REST | `src/REST/` | `MediaController`, `BatchController`, `BackupController`, `TestConnectionController`, `ModelController`, `LogController` |
| Assets | `admin/js/src/`, `admin/scss/` | admin behaviour and styling |

## “Where do I add X?”

| Change | File |
| --- | --- |
| New hook name | `src/Core/HookManager.php` (constant) |
| New setting + validation | `SettingsRegistry::get_defaults()` + `sanitize_settings()` + owning tab |
| New provider | new class in `src/Providers/` implementing `ProviderInterface`; return it from `ProviderRegistry::get_providers()`; add its models to `Providers\ModelCatalog` (custom providers with unknown ids stay manual-entry) |
| Prompt / brand rules | `src/Engine/PromptBuilder.php`, enforcement in `RuleValidator.php` |
| Context resolution | `src/Engine/ContextEnricher.php` |
| Image payload size / format | `src/Engine/ImageEncoder.php` (`VISION_MIME_TYPES` gate, `rasterize()`, `svg_text()`) |
| Page size / search / sort behaviour | `src/Engine/MediaQuery.php` (`filters()`, `matching_ids()`, `search_ids()`) + toolbar in `src/Admin/BulkGeneratorPage.php` |
| Row payload for the table | `src/Engine/MediaQuery::row()`; context labels come from `ContextEnricher::bulk_hints()` |
| New REST endpoint | controller in `src/REST/`, register in `Plugin::init_rest_controllers()` |
| New UI icon | semantic name in `includes/icons.php` (dashicons map), then `beplus_ai_image_alt_text_generator_icon()`; size via `--beplus-icon-size`, never `font-size` |
| Bulk behaviour | `src/Batch/BatchProcessor.php` + `admin/js/src/bulk-generator.js` (request pool: `pump`/`launchChunk`) |
| Admin UI element | matching tab under `src/Settings/Tabs/` or page class in `src/Admin/` |

## Request flow (generate)

```text
On load      Browser -> POST /media/query {page, per_page, search, missing_only, orderby, order}
                      -> MediaQuery::page() = 1 ID query + 1 hydrate + bulk_hints()
                      -> items (thumbnail, title, file, date, current alt, role) + total/pages
Generate All Browser -> POST /media/snapshot {filter}   (one backup for the whole set)
             Browser -> POST /media/ids {filter, cursor, limit}  (keyset cursor, table order)
Batch        Browser -> POST /batch/generate x concurrency (1-6 in flight; first chunk of
                       row/selected sends snapshot fields; response carries `cooldown`)
   -> BackupManager::create_snapshot()   (skipped for Generate All: already done)
   -> BatchProcessor::process_single()
      -> ImageEncoder -> ContextEnricher::enrich() -> PromptBuilder
      -> ProviderRegistry::get_active_provider() -> provider API
         (429 -> Retry-After -> retry; result carries status + error_kind=rate_limit)
      -> RuleValidator -> MetaWriter (always writes)
Browser rows update in place (Saved / Error, button -> Regenerate)
```

## Invariants

- Single option array; merge-based sanitization.
- Single meta key for alt text.
- Snapshot before the first write of every run.
- Providers never bypass `RuleValidator`.
- The table is paged and bounded: never build a library-wide ID list or call
  `ContextEnricher::enrich()` per row (D-031).
- Generation sweeps IDs with an `ID > after_id` cursor, never `OFFSET`.
- REST namespace `beplus-ai-image-alt-text-generator/v1`; capability `manage_options`.

## Detailed reference

`docs/ARCHITECTURE.md` has the full flows, backup JSON schema and settings model.
