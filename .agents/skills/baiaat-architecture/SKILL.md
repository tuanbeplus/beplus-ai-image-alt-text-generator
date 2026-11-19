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
| Providers | `src/Providers/` | `ProviderInterface`, `AbstractProvider`, `ProviderRegistry`, Gemini/OpenAI/Anthropic |
| Engine | `src/Engine/` | `ImageEncoder`, `ContextEnricher`, `PromptBuilder`, `RuleValidator`, `Scanner`, `AttachmentResolver`, `ContentDiscovery` |
| Batch | `src/Batch/` | `BatchProcessor` (per image), `RateLimiter` (throttle/backoff) |
| Storage | `src/Storage/` | `MetaWriter` (`_wp_attachment_image_alt`), `BackupManager` (JSON snapshots) |
| Settings | `src/Settings/` | `SettingsRegistry` (option, sanitization, page shell) + `Tabs/` |
| Admin | `src/Admin/` | `AdminMenu`, `BulkGeneratorPage`, `MediaLibraryIntegration` |
| REST | `src/REST/` | `ScanController`, `BatchController`, `BackupController`, `TestConnectionController`, `ModelController`, `LogController` |
| Assets | `admin/js/src/`, `admin/scss/` | admin behaviour and styling |

## “Where do I add X?”

| Change | File |
| --- | --- |
| New hook name | `src/Core/HookManager.php` (constant) |
| New setting + validation | `SettingsRegistry::get_defaults()` + `sanitize_settings()` + owning tab |
| New provider | new class in `src/Providers/` implementing `ProviderInterface`; return it from `ProviderRegistry::get_providers()` |
| Prompt / brand rules | `src/Engine/PromptBuilder.php`, enforcement in `RuleValidator.php` |
| Context resolution | `src/Engine/ContextEnricher.php` |
| Image payload size / format | `src/Engine/ImageEncoder.php` |
| New scan scope | `src/Engine/Scanner.php` (`SCOPES` + builder method) + scope `<select>` in `src/Admin/BulkGeneratorPage.php` |
| New REST endpoint | controller in `src/REST/`, register in `Plugin::init_rest_controllers()` |
| New UI icon | path in `includes/icons.php`, then `beplus_ai_image_alt_text_generator_icon()` (never `dashicons-*`) |
| Bulk behaviour | `src/Batch/BatchProcessor.php` + `admin/js/src/bulk-generator.js` |
| Admin UI element | matching tab under `src/Settings/Tabs/` or page class in `src/Admin/` |

## Request flow (generate)

```text
Browser -> POST /scan -> Scanner::scan( scope, missing_only, {post_types,taxonomies} )
            -> stats + ids + items (thumbnail, context, current alt)
Browser -> POST /batch/generate (chunks; first chunk sends is_first_batch + all_target_ids)
   -> BackupManager::create_snapshot()
   -> BatchProcessor::process_single()
      -> ImageEncoder -> ContextEnricher -> PromptBuilder
      -> ProviderRegistry::get_active_provider() -> provider API
      -> RuleValidator -> MetaWriter (always writes)
Browser rows update in place (Saved / Error, button -> Regenerate)
```

## Invariants

- Single option array; merge-based sanitization.
- Single meta key for alt text.
- Snapshot before the first write of every run.
- Providers never bypass `RuleValidator`.
- Scopes come from `Scanner::SCOPES`; the advanced scope whitelists post types/taxonomies.
- REST namespace `beplus-ai-image-alt-text-generator/v1`; capability `manage_options`.

## Detailed reference

`docs/ARCHITECTURE.md` has the full flows, backup JSON schema and settings model.
