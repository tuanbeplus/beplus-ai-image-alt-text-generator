# AI Context

## Purpose

**Beplus AI Image Alt Text Generator** inspects images (WooCommerce products, product categories, pages and the Media Library) with a Vision AI provider and writes SEO-optimised, accessibility-compliant `alt` text into `_wp_attachment_image_alt`.

It exists to close an audit finding on a client shop where 88% of image tags had `alt=""`. The code base is intended for WordPress.org, so no client-specific rule lives in the code: presets are `ecommerce` (default) and `custom`, and the prohibited-term list is a setting. The old `vintage` preset was removed on 2026-11-20.

## Start here

1. Read the root [`AGENTS.md`](../AGENTS.md) (rules, environment traps, current state).
2. Read [`PROJECT_RULES.md`](PROJECT_RULES.md) before editing.
3. Use [`ARCHITECTURE.md`](ARCHITECTURE.md) to locate the responsible module.
4. Check [`TODO.md`](TODO.md) before duplicating known work.
5. Read [`DECISIONS.md`](DECISIONS.md) before changing settings, prompts, providers, browsing or backups.

## Runtime contract

- WordPress 6.0+, PHP 7.4+. WooCommerce is **optional**; when active it enables product/category context enrichment in prompts and the Context column.
- Alt text is stored **only** in `_wp_attachment_image_alt`. Never introduce a parallel meta key.
- Settings are one option array (`beplus_ai_image_alt_text_generator_settings`). Saving one tab must never erase another tab.
- The flow is **browse → generate** (row / selected / all); there is no dry-run mode. The table is a paginated Media Library browser (`/media/query`), not a scan. Every run snapshots before its first write.
- The plugin only ever writes `_wp_attachment_image_alt`. Page content, builder data and saved markup are never read into a crawl nor edited.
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
| Context + prompt + validation + paged browsing | `src/Engine/` |
| Media Library paging, search, filters | `src/Engine/MediaQuery.php` |
| Per-image batch processing + throttle | `src/Batch/` |
| Alt text writes + backups | `src/Storage/` |
| Admin screens | `src/Admin/` |
| REST endpoints | `src/REST/` |
| Admin JS sources | `admin/js/src/` |
| Admin SCSS | `admin/scss/admin.scss` |

## Important current state

_Updated 2026-11-20._

- Version 1.0.0, feature-complete for the Vintage Football Shop task. The generator table browses the Media Library page by page (search, missing-only, name/date sort, 25–500 per page) in 6–12 queries per page regardless of library size (D-031).
- Settings are **URL-tabbed server-side rendering**: one form per settings tab, one panel at a time. Do not reintroduce client-side tab hijacking (an earlier `preventDefault()` version broke tab switching).
- `sanitize_settings()` is **merge-based**: it starts from `array_merge( defaults, stored option )` and only overwrites keys present in the submission.
- Model lists are **bundled**, not discovered: the Providers tab renders every dropdown from `Providers\ModelCatalog` and makes no outbound request (D-038). Add a vision-capable model by editing that catalogue in the release, then bump the version. Never add a text-only or image-generation model; five failures in a row abort a run (D-032). Manual entry stays available on every card.
- Gemini receives its rules through `systemInstruction` (not as part of `contents`).
- Generation always writes; `Storage\BackupManager::create_snapshot()` runs on the first chunk of every run (row / selected / all).
- Generation runs **only in the admin tab**. `POST /batch/generate` is time-boxed (`time_budget`, default 15 s, max 45 s, at least one image) and returns `remaining`; the browser re-queues those IDs and continues. There is no saved scan state, no WP-Cron, no CLI command and no run lock: resume relies on the `missing_only` filter, because generated images drop out of the list (D-027, D-031).
- No PHPUnit suite. `php bin/verify.php` is the recurring gate (settings, media browser, routes, admin renders, backup round-trip with `--writes`); one-off checks use `require "bin/wp-bootstrap.php"`. Recipes are in the `baiaat-verify` skill.

## Documentation ownership

These files are agent-facing project documentation. Update the relevant document when
architecture, policy, decisions or backlog changes, and add one line to `AGENTS.md` §3.
There is no task log: a durable decision goes in `DECISIONS.md`, remaining work in
`TODO.md`.
