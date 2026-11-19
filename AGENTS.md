# AGENTS.md — Working Notes for AI Agents

> Shared working memory for AI coding agents (and humans) on **Beplus AI Image Alt Text Generator**.
> Last updated: **2026-11-17**.

**Why this file is short:** `AGENTS.md` is injected into every AI request, so it holds only rules, environment gotchas and current state. Full history lives in [`docs/TASK_LOG.md`](docs/TASK_LOG.md); read it only when you need the background of a specific change.

---

## 0. How to use this file

1. **Read this file first** before changing anything.
2. Then read, as needed: [`docs/AI_CONTEXT.md`](docs/AI_CONTEXT.md), [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md), [`docs/PROJECT_RULES.md`](docs/PROJECT_RULES.md), [`docs/DECISIONS.md`](docs/DECISIONS.md), [`docs/TODO.md`](docs/TODO.md).
3. After a task: **append** a dated entry to the bottom of `docs/TASK_LOG.md` (template in §2) and add one line to §4 here. Never rewrite or delete a past entry.
4. Durable rules go in `docs/DECISIONS.md`; open work goes in `docs/TODO.md`. Do not duplicate them in the log.
5. Keep entries short and factual: what changed, which files, why, how it was verified.
6. **Compiled assets are committed.** During development keep `npm run dev` (watch) running. Run `npm run build` only when the user asks (release/commit). Note in your report which mode the committed assets currently are.
7. Do not `git commit` / `git push` unless asked. Leave changes in the working tree.
8. Task-scoped instructions live in `.agents/skills/<id>/SKILL.md` (see §6). Load at most one or two per task.

---

## 1. Project facts (quick reference)

| Item | Value |
| --- | --- |
| Plugin slug | `beplus-ai-image-alt-text-generator` |
| PHP namespace | `BeplusAiImageAltTextGenerator\` → `src/` (PSR-4) |
| Text domain | `beplus-ai-image-alt-text-generator` |
| Option key | `beplus_ai_image_alt_text_generator_settings` (single array) |
| Constants | `BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_*` |
| REST namespace | `beplus-ai-image-alt-text-generator/v1` |
| Requirements | PHP 7.4+, WordPress 6.0+, WooCommerce optional (soft dependency) |
| Backup storage | `wp-content/uploads/beplus-alt-backups/` (JSON, `.htaccess` + `index.php` protected) |
| Alt text storage | `_wp_attachment_image_alt` post meta only |

---

## 2. Task entry template

Append to the bottom of [`docs/TASK_LOG.md`](docs/TASK_LOG.md):

```markdown
### YYYY-MM-DD — <short title>
- **Agent:** <model id>
- **Goal:** <what was asked>
- **Changed:**
  - `path/to/file` — <what changed and why>
  - (state explicitly if compiled assets were regenerated, and in which mode)
- **Verification:** <commands run / result>
- **Notes / follow-ups:** <gotchas, open questions, next steps>
```

---

## 3. Environment & tooling gotchas

### 3.1 Build commands

| Command | Purpose |
| --- | --- |
| `npm run dev` | webpack **watch**, development mode (unminified + source maps) |
| `npm run build` | webpack production (minified) — release only |
| `npm run lint:js` / `npm run lint:js:fix` | ESLint on `admin/js/src/**` |
| `npm run lint:scss` | Stylelint on `admin/scss/**` |

Compiled outputs: `admin/js/admin-settings.js`, `admin/js/bulk-generator.js`, `admin/css/admin.css` (+ `*.asset.php`).

### 3.2 `node_modules/.bin/*` can fail on macOS

The npm shims occasionally are copied files missing the execute bit or a broken `../package.json` reference. Workarounds:

```bash
chmod +x node_modules/.bin/webpack node_modules/webpack/bin/webpack.js
node node_modules/eslint/bin/eslint.js "admin/js/src/**/*.js"
node node_modules/stylelint/bin/stylelint.mjs "admin/scss/**/*.scss"
```

### 3.3 Dev build overwrites production assets

`npm run dev` rewrites committed compiled assets as unminified builds with `*.map`. Run `npm run build` before release so committed assets are production output.

### 3.4 PHP tooling

- `composer install` is not required for the plugin to run; the bootstrap falls back to a manual PSR-4 autoloader when `vendor/` is absent.
- `composer run lint` (PHPCS/WPCS) only works after `composer install`.
- `php -l` (PHP 8.3 CLI here) is the quick syntax gate for every changed file.

### 3.5 Verification environment (Local by Flywheel)

- Site root: `/Users/macbookpro/Local_Sites/beplus-plugins/app/public`.
- MySQL socket (this machine, may differ): `/Users/macbookpro/Library/Application Support/Local/run/GbQB4tfO_/mysql/mysqld.sock`.
- Bootstrap scripts with:

```php
php -r '
ini_set("mysqli.default_socket", "/Users/macbookpro/Library/Application Support/Local/run/GbQB4tfO_/mysql/mysqld.sock");
require_once "/Users/macbookpro/Local_Sites/beplus-plugins/app/public/wp-load.php";
// assertions here
'
```

- No automated test suite. Behaviour claims must be verified with a real bootstrap script / REST call, not by reading source alone.
- There is no vision: do not claim to have inspected an image.

---

## 4. Recent changes (rolling summary)

Newest first. Full detail in [`docs/TASK_LOG.md`](docs/TASK_LOG.md).

- **2026-11-19 — Inline SVG icons, media alt buttons, scan cap, 5000-token default.** `includes/icons.php` replaces every dashicon (generate actions use `sparkles`; the admin menu uses a data URI). A “Generate alt text” button is injected under the alt field on the attachment edit screen and inside the Media Library modal via `initMediaAltButtons()`, so the bundle now loads on the attachment edit screen and every screen where that modal opens (`post.php`, `post-new.php`, `edit.php`, `term.php`, `edit-tags.php`, `widgets.php`, `customize.php`, `upload.php`). New `max_scan_images` setting (cap 500, default 500) limits `/scan`; `max_output_tokens` default is 5000. See D-030.
- **2026-11-19 — Product editor metabox removed.** `src/Admin/ProductEditorMeta.php`, its DI service/module registration, its `bulk-generator.js` handler, the `.beplus-success-text`/`.beplus-error-text` styles and the `doneCount` i18n key are gone; `AssetLoader` stopped loading on `post.php`/`post-new.php` at that point (reverted later the same day for the media-modal button). Product images go through the generator screen or the Media column (D-029).
- **2026-11-19 — Banner artwork + shared header mixin.** `@mixin beplus-header-banner` now drives both `.beplus-alt-header` (200 px) and `.beplus-alt-settings__header` (`aspect-ratio: 6/1`); the settings badge was stretching as a flex child and now uses `align-self: flex-start`. Artwork URL is injected from `BulkGeneratorPage` and `SettingsRegistry`.
- **2026-11-19 — Header banner artwork.** `admin/imgs/beplus-ai-alt-text-generator-banner.webp` (1200×200) is injected as the `--beplus-header-banner` custom property from `BulkGeneratorPage` (no webpack image rule exists) and painted under a left-dark gradient at `right center / cover`; header is 200 px tall, plain gradient below 900 px.
- **2026-11-19 — “Scan Targets” card spacing cleanup.** The filter bar, the rendered-HTML option and the clear-alt row got their own separated blocks (dividers, 40 px controls, muted 78ch hints); the checkbox label no longer inherits the uppercase field label. Markup IDs unchanged.
- **2026-11-19 — Selected provider is never silently replaced.** `ProviderRegistry::get_active_provider()` returned the first *configured* provider when the saved one had no key, so picking Command Code without a key generated with Gemini while the page reported Gemini. The fallback is gone: the pill and the Providers tab warn about the missing key, and `BatchProcessor` returns an error naming the provider. D-028.
- **2026-11-19 — Browser-only generation, time-boxed chunks, resume after reload.** All CLI work was removed (`src/CLI/`, `Batch\RunLock`, `REST\CliController`, `/cli/*`, the CLI button/panel, the `cli_binary` setting and its Settings card). `POST /batch/generate` now takes `time_budget` (default 15 s, cap 45 s, always processes ≥ 1 image) and returns `remaining`; the browser re-queues those IDs at the front of its 25-ID queue. The persisted scan state (statuses per user) powers a **Continue generation (N)** button after a reload, and a response with no `results` marks the chunk failed instead of looping. `Plugin::boot()` still clears the legacy cron/option/transient once. See D-027 (D-024/D-026 superseded).
- **2026-11-19 — Builder/discovery scan + `frontend` scope.** New `Engine\AttachmentResolver` maps sized/CDN upload URLs to attachments host-agnostically; `Engine\ContentDiscovery` walks content, builder meta, ACF references, term data and (opt-in) rendered HTML in small DB-cursor chunks. New `frontend` scope. Non-production admin gets a clear-alt button. Alt is never written back into page HTML. (The background queue + CLI commands added with this change were removed later the same day.)
- **2026-11-18 — Model-choice guidance.** API Providers shows a note under the provider select: use a vision model that answers directly (`gemini-3.5-flash-lite`, `gpt-4o-mini`, `claude-3-5-haiku`); skip thinking/reasoner/medium/pro/o1/o3. Same guidance is on Documentation and in the readme FAQ. Max Output Tokens no longer tells users to raise the budget for thinking models.
- **2026-11-18 — Connected badges, bundled Gemini key, DeepSeek/Grok/OpenRouter.** Provider cards show Connected when a key is saved. Gemini defaults to a bundled free key and `gemini-3.5-flash-lite`. DeepSeek (`api.deepseek.com`, `deepseek-flash`), Grok (`api.x.ai/v1`, `grok-4.7`) and OpenRouter extend `OpenAICompatibleProvider`.
- **2026-11-18 — Image payload is `medium_large`; settings UI matches the swatches shell.** `ImageEncoder` sends the 768px intermediate (URL and Base64) and falls back to `large` then the original. Settings tabs are pill links with dashicons, section cards, toggle switches and a sticky save bar. URL navigation is unchanged.
- **2026-11-18 — Reasoning-model empty responses fixed.** The 9router log showed `content: ""` with `finish_reason: "length"` and the image analysis sitting in `reasoning_content` — the model burned the 100-token cap while thinking. OpenAI-compatible providers now start from a configurable **Max Output Tokens** (Settings → General, default 5000 since 2026-11-19, max 16,384) and retry automatically with ×4 budget when a response is truncated before producing content.
- **2026-11-18 — Error log + clearer generation errors.** New `Core\Logger` writes JSON-lines to `uploads/beplus-alt-logs/alt-text-YYYY-MM-DD.log` (5 MB rotation, `.htaccess` + `index.php` protected). Failures from `BatchProcessor` and the OpenAI-compatible provider (status, model, body) are logged; a new **Settings → Error Log** tab reads/clears them via `GET /logs` and `POST /logs/clear`. Row errors are also printed under the status badge in the generator table.
- **2026-11-18 — Scan state restored on reload.** The page saves the scan (scope, advanced selection, stats, IDs, row statuses) to user meta via `POST /scan/state`; on load `GET /scan/state` + `POST /scan/rows` rebuild the table so no re-scan is needed. Statuses/text are re-applied per row.
- **2026-11-18 — New providers: Command Code + Custom.** Added `OpenAICompatibleProvider` base, `CommandCodeProvider` (`https://api.commandcode.ai/provider/v1`) and a user-defined `CustomProvider` (base URL + key + model), with model discovery and connection tests.
- **2026-11-18 — Loading indicators no longer shift layout.** The Scan button keeps its label width and floats a CSS spinner via `.is-loading` (no more text swap / width jump). Per-row **Generate** shows a spinner overlay on the row's Generated-Alt textarea instead of the top progress bar; the bulk progress bar is only used for Generate Selected/All.
- **2026-11-18 — Generated-alt column + icon/checkbox polish.** Results table gained an editable **Generated Alt Text** textarea column with a per-row **Save** button (only shown when the text is edited); fixed icon baseline inside buttons and added `margin: 18px 0` to the row checkbox.
- **2026-11-18 — Generator flow simplified to scan → generate.** Removed the review/direct modes and the `generation_mode` selector; results table now has a `#` column, row checkboxes, per-row **Generate**, plus **Generate Selected** / **Generate All**. New `POST /batch/generate` (the old `/batch/process` stays as an alias) always persists and snapshots on the first chunk.
- **2026-11-18 — “Advanced Settings” target scope.** New `advanced` scope scans any combination of public post types and taxonomies (featured images, attached media, term thumbnails; product galleries included when `product` is ticked). The panel only appears when that scope is selected.
- **2026-11-17 — Settings header recoloured to WordPress blue.** Header gradient/`$beplus-primary` now use `#007cba → #135e96` with a softer shadow; progress fill, focus ring and loading hint follow the same blue.
- **2026-11-17 — AI-agent documentation added.** `AGENTS.md` + full `docs/` set + `.agents/skills/` (mirrored at `.opencode/skills`). No code change.
- **2026-11-17 — Bug sweep (settings, providers, scanner, safety).** Duplicate settings nav removed; Gemini now sends `systemInstruction`; scan is a single-pass chunked query with accurate counts >10k; quick-generate creates a rollback snapshot; `MetaWriter` treats unchanged values as success; API keys no longer localized to JS; assets loaded per page; review table HTML-escaped; uninstall removes backups; mbstring fallback in `RuleValidator`.
- **2026-11-17 — Settings save is merge-based.** `sanitize_settings()` merges the stored option and only updates submitted keys, so saving one tab can never wipe the Providers tab (or vice versa). Tabs use standard URL navigation.
- **2026-11-17 — Dynamic model discovery.** New `REST\ModelController` (`GET|POST /models`) queries Gemini (`v1beta` → `v1` fallback) or WordPress Native Connectors, returns recommended/all groups; settings UI is a dropdown + “Reload Models” + manual-entry toggle.
---

## 5. Known issues / backlog

See [`docs/TODO.md`](docs/TODO.md). **No known correctness bug is open as of 2026-11-17.** Backlog items are features/quality work, not regressions.

Behaviour rules that must not be “fixed” casually are recorded in [`docs/DECISIONS.md`](docs/DECISIONS.md).

---

## 6. Project skills

Reusable, task-scoped instructions live in `.agents/skills/<id>/SKILL.md` (open Agent Skills standard). OpenCode reads them through the symlink `.opencode/skills → ../.agents/skills`; Cursor/Warp read `.agents/skills/` directly. Edit only `.agents/skills/`.

| Skill id | Load it when |
| --- | --- |
| `baiaat-workflow` | Starting/finishing any task; build/commit/report rules. |
| `baiaat-architecture` | Deciding where code belongs; tracing a request flow. |
| `baiaat-assets-build` | Touching JS/SCSS, linting, regenerating compiled assets. |
| `baiaat-verify` | Proving behaviour with the Local DB bootstrap or REST calls. |
| `baiaat-ai-contracts` | Changing providers, prompts, brand rules, model discovery, or batch safety. |

`AGENTS.md` remains authoritative — if a skill disagrees, fix the skill.
