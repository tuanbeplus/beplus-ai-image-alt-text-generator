# AI Context

## Purpose

**Beplus AI Image Alt Text Generator** inspects images (WooCommerce products, product categories, pages and the Media Library) with a Vision AI provider and writes SEO-optimised, accessibility-compliant `alt` text into `_wp_attachment_image_alt`.

It exists to close the audit finding for `vintagefootball.shop`: 88% of image tags had `alt=""`. The same code base is intended to be published on WordPress.org, so every Vintage-specific rule (brand vocabulary, prohibited terms, kit-view formulas) is a **preset**, not hard-coded behaviour.

## Start here

1. Read the root [`AGENTS.md`](../AGENTS.md) (rules, environment traps, current state).
2. Read [`PROJECT_RULES.md`](PROJECT_RULES.md) before editing.
3. Use [`ARCHITECTURE.md`](ARCHITECTURE.md) to locate the responsible module.
4. Check [`TODO.md`](TODO.md) before duplicating known work.
5. Read [`DECISIONS.md`](DECISIONS.md) before changing settings, prompts, providers, scanning or backups.

Full append-only history lives in [`TASK_LOG.md`](TASK_LOG.md) — read it only when you need the background of a specific change.

## Runtime contract

- WordPress 6.0+, PHP 7.4+. WooCommerce is **optional**; when active it enables product/category context enrichment and the product-editor metabox.
- Alt text is stored **only** in `_wp_attachment_image_alt`. Never introduce a parallel meta key.
- Settings are one option array (`beplus_ai_image_alt_text_generator_settings`). Saving one tab must never erase another tab.
- The flow is **scan → generate** (row / selected / all); there is no dry-run mode. Every run snapshots before its first write.
- Scanning may read rendered HTML and builder data, but it only ever writes `_wp_attachment_image_alt`. Page content and saved markup are never edited.
- API keys are server-side only. They must never reach localized JS.

## Primary entry points

| Concern | Location |
| --- | --- |
| Plugin bootstrap / constants / autoloader | `beplus-ai-image-alt-text-generator.php` |
| Service registration / module boot | `src/Core/Plugin.php` |
| Hook name constants | `src/Core/HookManager.php` |
| Admin asset enqueue + localized payload | `src/Core/AssetLoader.php` |
| Settings page, defaults, sanitization | `src/Settings/SettingsRegistry.php` |
| Settings tab markup | `src/Settings/Tabs/` |
| AI providers | `src/Providers/` |
| Context + prompt + validation + scan | `src/Engine/` |
| URL→attachment mapping + layered discovery | `src/Engine/AttachmentResolver.php`, `src/Engine/ContentDiscovery.php` |
| Per-image batch processing + throttle | `src/Batch/` |
| Alt text writes + backups | `src/Storage/` |
| Admin screens | `src/Admin/` |
| REST endpoints | `src/REST/` |
| Admin JS sources | `admin/js/src/` |
| Admin SCSS | `admin/scss/admin.scss` |

## Important current state

_Updated 2026-11-19._

- Version 1.0.0, feature-complete for the Vintage Football Shop task.
- Settings are **URL-tabbed server-side rendering**: one form per settings tab, one panel at a time. Do not reintroduce client-side tab hijacking (an earlier `preventDefault()` version broke tab switching).
- `sanitize_settings()` is **merge-based**: it starts from `array_merge( defaults, stored option )` and only overwrites keys present in the submission.
- Model discovery prefers the API key entered in the form (direct provider API) and only falls back to WordPress Native Connectors, then to a static model list.
- Gemini receives its rules through `systemInstruction` (not as part of `contents`).
- Generation always writes; `Storage\BackupManager::create_snapshot()` runs on the first chunk of every run (row / selected / all).
- Generation runs **only in the admin tab**. `POST /batch/generate` is time-boxed (`time_budget`, default 15 s, max 45 s, at least one image) and returns `remaining`; the browser re-queues those IDs and continues. The scan state is persisted per user, so a reload offers **Continue generation** for every ID whose status is not `saved` (see D-027). There is no WP-Cron, no CLI command and no run lock.
- No automated tests. Verification recipes are in the `baiaat-verify` skill.

## Documentation ownership

These files are agent-facing project documentation. Update the relevant document when architecture, policy, decisions or backlog changes. Append a factual completion entry to `TASK_LOG.md` after every task and add one line to `AGENTS.md` §4.
