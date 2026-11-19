# Task Log — beplus-ai-image-alt-text-generator

> **Append-only history.** `AGENTS.md` keeps only a short rolling summary and links
> here; read this file only when you need the history of a specific change.
>
> **Rules**
> - Append new entries at the **bottom**, newest last, using the template in
>   `AGENTS.md` §2.
> - Never rewrite or delete a past entry.
> - If a finding here is still load-bearing, move it to `docs/DECISIONS.md`
>   (durable contract) or `docs/TODO.md` (open work).

---

### 2026-11-17 — Initial plugin build (1.0.0)

- **Agent:** deepseek-v4.1-flash
- **Goal:** Build the standalone AI image alt text plugin for the Vintage Football Shop SEO task, following the Beplus swatches plugin architecture.
- **Changed:**
  - Added plugin bootstrap, PSR-4 autoloader with manual fallback, constants, activation hook.
  - `src/Core/` — `Plugin`, `Container`, `AbstractModule`, `HookManager`, `AssetLoader`.
  - `src/Providers/` — contract, abstract HTTP/cleanup base, registry, Gemini/OpenAI/Anthropic.
  - `src/Engine/` — `ImageEncoder`, `ContextEnricher`, `PromptBuilder`, `RuleValidator`, `Scanner`.
  - `src/Batch/` — `BatchProcessor`, `RateLimiter`.
  - `src/Storage/` — `MetaWriter`, `BackupManager`.
  - `src/Settings/` — `SettingsRegistry` + five tabs.
  - `src/Admin/` — `AdminMenu`, `BulkGeneratorPage`, `MediaLibraryIntegration`, `ProductEditorMeta`.
  - `src/REST/` — scan, batch, backups, test-connection.
  - `admin/scss/admin.scss`, `admin/js/src/{admin-settings,bulk-generator}.js`.
  - Build config: `composer.json`, `package.json`, `webpack.config.js`, `phpcs.xml`, lint configs, `.distignore`, `readme.txt`, `uninstall.php`.
- **Verification:** `php -l` clean, ESLint/Stylelint clean, webpack production build succeeds.
- **Notes / follow-ups:** Provider calls not yet exercised with a real API key.

### 2026-11-17 — Dynamic AI model discovery

- **Agent:** deepseek-v4.1-flash
- **Goal:** Models returned by Google AI Studio are account-dependent; a hard-coded list caused "model not found" errors.
- **Changed:**
  - `src/REST/ModelController.php` — new `GET|POST /models`; Gemini `v1beta` → `v1` fallback; WordPress Native Connectors path; static fallback list; recommended/all grouping.
  - `src/Core/Plugin.php` — register the controller.
  - `src/Settings/Tabs/ApiProvidersTab.php` — dropdown + "Reload Models" + manual-entry toggle.
  - `admin/js/src/admin-settings.js` — discovery, debounced auto-fetch, submit-time sync.
  - `src/Providers/AbstractProvider.php` — stop validating the stored model against the static list.
  - `src/Providers/GeminiProvider.php` — strip a leading `models/`, `v1beta` → `v1` fallback.
- **Verification:** `/models` returns 11 Gemini fallback models, 3 OpenAI, 3 Anthropic; ordering puts `gemini-flash-latest` first.
- **Notes / follow-ups:** Connectors are only used when no API key is present.

### 2026-11-17 — Settings persistence and tab navigation fixed

- **Agent:** deepseek-v4.1-flash
- **Goal:** "Save API key and model, reload, values are gone."
- **Changed:**
  - `src/Settings/SettingsRegistry.php` — merge-based `sanitize_settings()` (stored option + defaults, update only submitted keys); scalar hardening; tab redirect fixed to check `option_page`; `submit_button`/`settings_fields` guards.
  - `admin/js/src/admin-settings.js` — removed the `preventDefault()` tab hijack that broke switching.
- **Verification:** Bootstrap script simulating "save Providers then save General" keeps `gemini_api_key` + `gemini_model`; each settings tab renders exactly one nav and one form.
- **Notes / follow-ups:** Durable rule recorded as D-002/D-003.

### 2026-11-17 — Bug sweep (providers, scanner, safety, escaping)

- **Agent:** deepseek-v4.1-flash
- **Goal:** Review the prior agent work and fix outstanding defects.
- **Changed:**
  - `src/Providers/GeminiProvider.php` — send rules through `systemInstruction`; refreshed model reference list.
  - `src/Engine/Scanner.php` — single-pass `scan()` with chunked meta lookups; validate image attachments; stats accurate >10k.
  - `src/REST/ScanController.php` — use `Scanner::scan()` once.
  - `src/Storage/MetaWriter.php` — unchanged values count as success.
  - `src/Core/AssetLoader.php` — per-page enqueue; localized payload no longer includes API keys.
  - `src/Engine/RuleValidator.php` — mbstring fallback.
  - `src/Engine/PromptBuilder.php` — `custom` preset with empty template falls back to generic rules.
  - `src/Storage/BackupManager.php` — hardened `.htaccess`/`index.php`, `delete_all_backups()`.
  - `admin/js/src/bulk-generator.js` — HTML escaping, snapshot args for quick generate, `.fail` handlers.
  - `uninstall.php` — remove backup files/directory.
  - `src/REST/ModelController.php` — direct API key takes precedence over Connectors; updated fallback models.
  - `src/Settings/Tabs/ApiProvidersTab.php` — Anthropic model picker converted to the shared dropdown UI.
- **Verification:** `php -l` clean; lint clean; webpack build clean; bootstrap script verified scan scopes, models endpoint, settings render, backup create/list/restore/delete.
- **Notes / follow-ups:** Compiled assets rebuilt in production mode for this pass.

### 2026-11-17 — AI-agent documentation

- **Agent:** deepseek-v4.1-flash
- **Goal:** Mirror the reference plugin's agent-facing docs.
- **Changed:**
  - Added `AGENTS.md` and `docs/{AI_CONTEXT,ARCHITECTURE,PROJECT_RULES,CONTRIBUTING,DECISIONS,ROADMAP,TODO,TASK_LOG}.md`.
  - Added `.agents/skills/baiaat-*` skills and the `.opencode/skills` symlink.
- **Verification:** Files are plain Markdown; no code touched.
- **Notes / follow-ups:** `docs/` and agent folders are excluded by `.distignore`.

### 2026-11-17 — Settings header recoloured to WordPress blue

- **Agent:** deepseek-v4.1-flash
- **Goal:** Replace the indigo/purple header gradient with a softer WordPress-blue palette (#007cba).
- **Changed:**
  - `admin/scss/admin.scss` — `$beplus-primary` → `#007cba`, `$beplus-primary-dark` → `#135e96`; header gradient `#007cba → #135e96` with a soft `rgb(0 124 186 / 18%)` shadow; progress fill, focus ring and loading hint now use the same blue.
  - Compiled `admin/css/admin.css` regenerated by the running dev watcher.
- **Verification:** `stylelint` clean; compiled CSS contains `#007cba`.
- **Notes / follow-ups:** No PHP/JS changes.

### 2026-11-18 — Reasoning-model empty responses fixed

- **Agent:** deepseek-v4.1-flash
- **Goal:** A Custom Provider (9router) passed the connection test but generation failed. The new log explained why.
- **Diagnosis:** `uploads/beplus-alt-logs/alt-text-2026-11-18.log` showed three responses with `"content": ""`, `"finish_reason": "length"`, `"completion_tokens": 100`. The image analysis (Ronaldo, Man Utd jersey, Champions League trophy) was in `reasoning_content` — the DeepSeek reasoning model consumed the entire 100-token budget while thinking, so no final content was produced. The model does support vision.
- **Changed:**
  - `src/Providers/OpenAICompatibleProvider.php` — `max_tokens` now starts from `max_output_tokens` (min 100) and retries up to 5 times with ×4 budget up to a 16,384 ceiling while `finish_reason === 'length'` and `content` is empty; HTTP/empty logs include `max_tokens` and `finish_reason`; the empty-response error now hints at the token budget.
  - `src/Settings/SettingsRegistry.php` — new `max_output_tokens` default 512 (sanitized 50–16,384).
  - `src/Settings/Tabs/GeneralTab.php` — **Max Output Tokens** field (50–16,384) explaining reasoning models and typical model ceilings.
- **Verification:** `php -l`, ESLint, Stylelint clean. Mock gateway test (returns empty content + `length` under 1000 tokens, real content above): provider retried 100 → 400 → 1600 and returned `1993-95 Liverpool away retro football shirt - front view`.
- **Notes / follow-ups:** Reasoning models may still need 800–1500 as the starting budget; the setting is exposed for that.

### 2026-11-18 — Error log + clearer generation errors

- **Agent:** deepseek-v4.1-flash
- **Goal:** Custom-provider generation fails while the connection test passes; add a log file to diagnose provider rejections.
- **Changed:**
  - `src/Core/Logger.php` — JSON-lines log at `uploads/beplus-alt-logs/alt-text-YYYY-MM-DD.log`, 5 MB rotation to `.1`, protected by `.htaccess` + `index.php`; `read()`, `clear()`, `get_files()`.
  - `src/Batch/BatchProcessor.php` — logs missing provider, image-encoding failures and provider errors (provider id, model from settings, error).
  - `src/Providers/OpenAICompatibleProvider.php` — logs HTTP failures (status + truncated body) and empty responses.
  - `src/REST/LogController.php` — `GET /logs` (tail, `lines` param) and `POST /logs/clear`.
  - `src/Core/Plugin.php` — register the controller.
  - `src/Settings/Tabs/LogsTab.php` + `SettingsRegistry` — new **Error Log** tab with file path, refresh, clear and a dark read-only textarea.
  - `admin/js/src/admin-settings.js` — refresh/clear handlers (`esc()` helper added).
  - `admin/scss/admin.scss` — log textarea/actions styles; `.beplus-row-error` + wider status column.
  - `admin/js/src/bulk-generator.js` — failed rows now print a truncated error message under the badge.
  - `uninstall.php` — remove the log directory too.
- **Verification:** `php -l` clean; ESLint/Stylelint clean; webpack dev build OK. Logger round-trip: a custom provider pointed at an unreachable URL produced `[provider] HTTP request failed. {"status":0,"error":"cURL error 7: ..."}` and `GET /logs` returned 1 line. Logs tab renders with the file contents.
- **Notes / follow-ups:** Fixed a fatal found during testing (`AbstractProvider::get_model()` is protected) — the log now reads the model from settings instead.

### 2026-11-18 — Scan-state persistence + Command Code/Custom providers

- **Agent:** deepseek-v4.1-flash
- **Goal:** Keep the scanned table after a reload, and add Command Code plus a user-configurable provider.
- **Changed:**
  - `src/REST/ScanController.php` — new `POST /scan/rows` (rebuild row payloads for stored IDs) and `GET|POST /scan/state` (per-user state in user meta `beplus_alt_text_scan_state`, capped at 20 000 IDs, statuses whitelisted).
  - `admin/js/src/bulk-generator.js` — persists state after scans and after every generation chunk; on load restores scope/advanced selections/stats, rebuilds rows in 200-ID chunks and re-applies saved statuses + generated text.
  - `src/Providers/OpenAICompatibleProvider.php` — shared OpenAI-compatible implementation (base URL, `{base}/chat/completions`, `{base}/models`, URL/Base64 images).
  - `src/Providers/CommandCodeProvider.php` — Command Code preset (`https://api.commandcode.ai/provider/v1`, default model `deepseek/deepseek-v4-flash`).
  - `src/Providers/CustomProvider.php` — user-defined base URL/key/model.
  - `src/Providers/ProviderRegistry.php` — registers both new providers.
  - `src/Settings/SettingsRegistry.php` — new provider defaults + sanitization, `commandcode`/`custom` added to the allowed `active_provider` values.
  - `src/Settings/Tabs/ApiProvidersTab.php` — Command Code section (key, base URL, model picker) and Custom Provider section (name, base URL, key, model picker); active-provider list extended.
  - `src/REST/ModelController.php` — discovery for Command Code/Custom through `{base}/models`; accepts `base_url`.
  - `src/REST/TestConnectionController.php` — accepts `base_url`, instantiates the new providers.
  - `admin/js/src/admin-settings.js` — sends `base_url`, auto-discovers for the new providers, guards Custom without a base URL.
  - `readme.txt` — provider list updated.
  - Compiled dev assets regenerated.
- **Verification:** `php -l` clean; ESLint + Stylelint clean; webpack dev build OK. Bootstrap: registry lists 5 providers; Command Code `/models` returns `ok=true count=104`; Custom returns `ok=false` without a base URL. Scan state save/load round-trip returned scope/ids/statuses; `/scan/rows` rebuilt 2 rows with titles.
- **Notes / follow-ups:** Command Code’s model list is public, so discovery works before a key is saved; generation still requires a key. Assets are development builds.

### 2026-11-18 — Loading indicators: no layout shift, row-level spinner

- **Agent:** deepseek-v4.1-flash
- **Goal:** Stop the Scan button from resizing while loading, and show single-row generation progress on the row instead of the top progress bar.
- **Changed:**
  - `admin/js/src/bulk-generator.js` — scan button uses `.is-loading` instead of replacing its label; `startGeneration( ids, singleRow )` tracks `state.singleRow`/`singleRowId`, adds `is-loading` to the row's `.beplus-col-gen` and disables that row's buttons; bulk-only progress updates; `finishGeneration()` clears row loading and re-enables controls.
  - `admin/scss/admin.scss` — `.beplus-btn-scan.is-loading` keeps the label (transparent) and floats a 16px spinner via `::after`; `.beplus-col-gen.is-loading` dims the textarea and floats an 18px spinner; shared `@keyframes beplus-spin`.
- **Verification:** ESLint + Stylelint clean; webpack dev build OK; compiled CSS contains `beplus-spin`, `is-loading` rules and the button spinner.
- **Notes / follow-ups:** Assets are development builds; run `npm run build` before release.

### 2026-11-18 — Generated-alt column + icon/checkbox polish

- **Agent:** deepseek-v4.1-flash
- **Goal:** Show the generated alt text (editable) in its own column; fix dashicon alignment in buttons and the row checkbox spacing.
- **Changed:**
  - `src/Admin/BulkGeneratorPage.php` — new **Generated Alt Text** column header.
  - `admin/js/src/bulk-generator.js` — per-row `<textarea class="beplus-gen-alt">` (disabled until generated), per-row **Save** button shown only when edited, `POST /batch/apply-single` on save; empty-state colspan 8.
  - `src/Core/AssetLoader.php` — `save`, `saving`, `genPlaceholder` i18n strings.
  - `admin/scss/admin.scss` — `.beplus-row-check { margin: 18px 0 }`; dashicons inside `.button` are inline-flex 16×16 with `line-height: 1` (14×14 for `.button-small`); new `.beplus-col-gen` / `.beplus-gen-alt` styles.
  - Compiled dev assets regenerated.
- **Verification:** ESLint + Stylelint clean; webpack dev build OK; rendered header row is `# | Image | Context | Current Alt Text | Generated Alt Text | Status | Action`; compiled CSS contains `18px 0` and the button icon rules.
- **Notes / follow-ups:** “Current Alt Text” keeps the value captured at scan time so the generated result can be compared side by side.

### 2026-11-18 — Generator: scan → generate, Advanced scope, filter-bar layout

- **Agent:** deepseek-v4.1-flash
- **Goal:** Drop the dry-run/direct-run switch, add an "Advanced Settings" target scope (choose CPTs and taxonomies), and rebuild the results table with row numbers, checkboxes and per-row/selection/all generation. Also fix the cramped single-row filter bar.
- **Changed:**
  - `src/Engine/Scanner.php` — `SCOPES` constant; `scan()` now accepts scope args and rebuilds targets from helper methods (`ids_from_featured_images`, `ids_from_parent_posts`, `ids_from_galleries`, `ids_from_term_thumbnails`); new `get_scannable_post_types()` / `get_scannable_taxonomies()`; `advanced` scope resolves selected post types + taxonomies.
  - `src/REST/ScanController.php` — accepts `post_types` / `taxonomies`, returns `items` rows (thumbnail, title, role, filename, current alt, status) so the table can render immediately.
  - `src/REST/BatchController.php` — new `POST /batch/generate` (alias `/batch/process`) that always persists and snapshots on the first chunk; removed the `mode` parameter.
  - `src/Admin/BulkGeneratorPage.php` — scope dropdown gains `advanced`; new advanced panel with post-type/taxonomy checkbox grids + "select all"; removed the execution-mode select and the old progress card; table now has check column, `#`, image, context, current alt, status, action; header actions are **Generate Selected** (with counter) and **Generate All**.
  - `admin/js/src/bulk-generator.js` — rewritten around the new flow: scope toggle, advanced selection, scan → table render, select-all/selection counter, per-row generate, chunked `/batch/generate` with progress + Stop, per-row status updates, quick-generate buttons updated.
  - `src/Core/AssetLoader.php` — new i18n strings for the flow (pending/saved/error/generate/regenerate/no images/pick target).
  - `admin/scss/admin.scss` — `beplus-filter-bar` is now a 3-column labelled grid with a mobile collapse; new styles for the advanced panel, numbered/checkbox table columns, count badge and progress row.
  - Compiled assets rebuilt in **development** mode (`admin/css/admin.css`, `admin/js/*.js` + maps) — production build still pending for release.
- **Verification:** `php -l` clean; ESLint + Stylelint clean; webpack compiles. Bootstrap checks: scannable CPTs `page, post, product`; taxonomies `product_brand, category, product_cat, post_tag, product_tag`; `all_linked=24`, `all_media=119`, `advanced(post+page+category+post_tag)=0`, `advanced(product+product_cat)=24`. `ScanController` returns 24 items with thumbnail/context/old alt. `BatchController::generate_batch` on IDs 495/496 with a real Gemini key returned `success`, wrote new alt text and created exactly one snapshot (test snapshot deleted afterwards).
- **Notes / follow-ups:** Docs updated (ARCHITECTURE, DECISIONS D-005/D-012/D-016, AI_CONTEXT, PROJECT_RULES, CONTRIBUTING, skills). Cancel stops after the in-flight chunk; queue is not persisted across reloads (see TODO).

### 2026-11-18 — medium_large payload + settings shell aligned with swatches

- **Agent:** grok-4.7
- **Goal:** Send the 768px intermediate instead of `large`, and restyle the settings tabs to match Beplus Advanced Swatches. Then make the first commit to the empty GitHub repo.
- **Changed:**
  - `src/Engine/ImageEncoder.php` — default size `medium_large`; fallback `large` then original; returned URL matches the encoded file; mime comes from that file.
  - `src/Settings/SettingsRegistry.php` — settings shell is now header + pill tabs (dashicons, real `?tab=` links) + sticky Save Changes. No client-side tab switching.
  - `src/Settings/Tabs/*.php` — each section is a card with title and description; General checkboxes are toggle switches.
  - `admin/scss/admin.scss` — `.beplus-alt-settings` design system, WordPress blue accent kept.
  - `docs/DECISIONS.md` D-006, `docs/ARCHITECTURE.md`, `.agents/skills/baiaat-ai-contracts/SKILL.md` — size contract updated.
- **Verification:** `php -l` and Stylelint clean. Attachment 1616 (2560²) encoded `…-768x768.jpg` and the returned URL matched that file; attachment 495 (750×1000, smaller than 768) correctly fell back to the original. Settings render: 6 pill links, no `nav-tab-wrapper`, one `is-active`, save button only on general/providers/rules.
- **Notes / follow-ups:** Compiled assets are production output after `npm run build`.

### 2026-11-18 — Connected badges, bundled Gemini key, three providers

- **Agent:** grok-4.7
- **Goal:** Show a Connected badge on provider cards, ship a free Gemini key and `gemini-3.5-flash-lite` as the default, and add DeepSeek, Grok and OpenRouter.
- **Changed:**
  - `src/Providers/DeepSeekProvider.php`, `GrokProvider.php`, `OpenRouterProvider.php` — OpenAI-compatible presets. OpenRouter adds `HTTP-Referer` and `X-Title`.
  - `src/Providers/OpenAICompatibleProvider.php` — `get_request_headers()`.
  - `src/Providers/ProviderRegistry.php`, `SettingsRegistry`, `REST/ModelController.php`, `REST/TestConnectionController.php` — register, sanitize, discover and test the new ids.
  - `src/Settings/Tabs/ApiProvidersTab.php` — Connected / Not connected pill; three new cards.
  - `includes/common.php` — empty Gemini key, or the old `gemini-flash-latest` model, falls back to the bundled default.
  - `admin/js/src/admin-settings.js`, `admin/scss/admin.scss` — discovery for the new fields; a successful test flips the pill.
- **Verification:** `php -l`, ESLint and Stylelint clean. Bootstrap: 8 providers registered; Gemini model `gemini-3.5-flash-lite`, key length 53; providers tab renders DeepSeek/Grok/OpenRouter and 3 Connected / 5 Not connected pills (local site already had two other keys).
- **Notes / follow-ups:** The bundled key is in source. A saved user key overrides it. Assets follow the running `npm run dev` watcher.

### 2026-11-18 — Model-choice guidance

- **Agent:** grok-4.7
- **Goal:** Tell users which models fit this plugin, next to the control where they pick one.
- **Changed:**
  - `src/Settings/Tabs/ApiProvidersTab.php` — note under Active Provider; Gemini/DeepSeek/Grok/OpenRouter descriptions no longer recommend thinking models.
  - `src/Settings/Tabs/DocsTab.php` — “Which models work” card.
  - `src/Settings/Tabs/GeneralTab.php` — Max Output Tokens no longer suggests raising the budget for thinking models.
  - `readme.txt` — FAQ entry.
  - `admin/scss/admin.scss` — `.beplus-model-note`.
- **Verification:** `php -l` and Stylelint clean. Providers, Documentation, and General tabs render the thinking-model warning.

### 2026-11-19 — Builder/content discovery, background queue, WP-CLI
- **Agent:** deepseek-v4.1-flash-free
- **Goal:** Make a ~7000-image live builder site (Elementor/ACF/Divi-style storage) find and process every image, not just attachment featured-image meta, without rewriting page HTML.
- **Changed:**
  - `src/Engine/AttachmentResolver.php` — new host-agnostic URL→attachment index over `_wp_attached_file`; strips `-WxH`, `-scaled`, `-rotated`, swaps extensions, unique-basename fallback; ignores theme/plugin/core/gravatar URLs; `filter_image_ids()` and `utility_ids()`.
  - `src/Engine/ContentDiscovery.php` — new layered, bounded discovery: `content → meta → acf → tacf → tdesc → tmeta`, plus `crawl` of rendered HTML (home/posts/shop, published singulars, public term archives). Each REST chunk is small; the cursor is persisted. Stops the crawl with a warning when every fetch is a connection error.
  - `src/REST/ScanController.php` — new `POST /scan/discover` and `POST /scan/clear-alt` (403 on production); scan response carries `discover`; scan state stores a sanitized `discovery` cursor.
  - `src/Engine/Scanner.php` — `frontend` in `SCOPES`, frontend featured/parent/gallery/term pass, `with_product_variations()`.
  - `src/Batch/BackgroundQueue.php`, `src/REST/QueueController.php` — chained background generation (Action Scheduler or WP-Cron, 2 images/tick), single-run transient lock, start/pause/resume/stop/status.
  - `src/CLI/Commands.php` — `wp beplus-alt scan|generate|clear` with `--scope`, `--post-types`, `--taxonomies`, `--all`, `--rendered`, `--shard=i/n`, `--throttle`; released via shutdown function; shares the queue lock.
  - `src/Storage/MetaWriter.php` — `delete_alt_text_bulk()`.
  - `src/Core/Plugin.php`, `src/Core/AssetLoader.php` — register queue hook/controller and CLI; new i18n strings.
  - `src/Admin/BulkGeneratorPage.php`, `src/Settings/Tabs/GeneralTab.php`, `src/Settings/SettingsRegistry.php` — frontend scope, rendered-HTML checkbox, clear-alt (non-production), background button + CLI hint, frontend as a valid default scope.
  - `admin/js/src/bulk-generator.js`, `admin/scss/admin.scss` — discovery orchestration/append/resume/stop, clear-alt flow, queue polling, rendered-option locking, styles.
  - `uninstall.php` — queue option, locks, scheduled hook, Action Scheduler group, scan-state user meta.
  - `docs/` + `AGENTS.md` + `readme.txt` — D-023…D-025, TODO notes, architecture map, FAQ.
  - Compiled assets regenerated in **development** mode (unminified + `*.map`) with a one-off webpack run; no production build was made.
- **Verification:** `php -l` clean on every changed/new PHP file; ESLint and Stylelint clean. Bootstrap (Local DB, environment `local`): `AttachmentResolver::resolve()` maps attachment 1616's `-768x768` and original URLs to 1616 and returns 0 for theme/plugin URLs; the `discover` walk returned 73 IDs over 37 bounded steps; the `crawl` walk returned 100 IDs across home, singulars and term archives; `Scanner::scan('frontend')` returned 1 missing of 30 linked; `/scan` response includes `discover`; `/scan/state` round-trips `discovery`; `BackgroundQueue::start([])` rejects cleanly, `stop()` returns idle with no lock; `Commands::register()` registers `beplus-alt` under a stubbed `WP_CLI`; the generator page renders the new checkbox, clear/background buttons, frontend option and status containers. Local counts are not treated as a live expectation.
- **Notes / follow-ups:** Rendering is verified by markup only (no browser). Builder-baked `alt=""` is reported via the unresolved count, not edited. Offloaded filenames that no longer match `_wp_attached_file` stay unresolved (documented). `wp` is not on PATH in this shell, so CLI execution was verified by class registration, not a live `wp` run.

### 2026-11-19 — WP-Cron queue replaced by a detached WP-CLI runner
- **Agent:** deepseek-v4.1-flash-free
- **Goal:** Remove the failing WP-Cron background queue and replace it with a same-server detached WP-CLI run that self-checks the environment and shows live progress in the admin UI.
- **Changed:**
  - `src/Batch/BackgroundQueue.php`, `src/REST/QueueController.php` — deleted.
  - `src/Batch/RunLock.php` — new shared single-run lock (transient `beplus_alt_text_run_lock`, 6 h TTL, acquire/release/refresh/holder). Shard owners (`shard-<slice>-<pid>`) may hold it together because they cover disjoint IDs; a normal run is still exclusive.
  - `src/CLI/Runner.php` — new: `detect()` (PHP CLI binary, WP-CLI binary via `cli_binary`/PATH/`wp-cli.phar`, `exec`/`proc_open`, writable `uploads/beplus-alt-runs/`), non-blocking detached spawn `( cd ABSPATH && nohup CMD > out 2>&1 < /dev/null ) > /dev/null 2>&1 &`, forwards `mysqli`/`pdo_mysql`/`mysql` socket ini to the child, reads progress JSON, tails the JSONL log, stop via stop file, `forget()` deletes run files.
  - `src/REST/CliController.php` — new `/cli/environment|status|start|stop|forget` routes.
  - `src/CLI/Commands.php` — `generate` accepts `--ids`, `--ids-file`, `--progress-file`, `--stop-file`, `--log-file`, `--lock-owner`; atomic progress JSON with `pid`; per-image JSONL log; shutdown handler writes `failed`; fixed the invalid `[--shard=<index/parts>]` synopsis.
  - `src/Core/Plugin.php` — register `CliController`, drop the cron hook, one-time `cleanup_legacy_background_queue()` guarded by `beplus_alt_text_legacy_queue_cleaned`.
  - `src/Admin/BulkGeneratorPage.php` — `btn-generate-cli`, `#cli-note` (reasons + Settings link when unavailable), `#cli-panel` progress markup.
  - `admin/js/src/bulk-generator.js`, `admin/scss/admin.scss` — `initCliRunner()` polling/stop/dismiss, `state.cliRunning` guard, post-run row refresh from `scan/rows`, `.beplus-cli-note` / `.beplus-cli-panel` / `.beplus-cli-log`.
  - `src/Settings/SettingsRegistry.php`, `src/Settings/Tabs/GeneralTab.php` — `cli_binary` default + sanitize (+ environment cache flush), WP-CLI Runner card with the live environment check.
  - `src/Core/AssetLoader.php` — CLI i18n strings replace the queue ones.
  - `uninstall.php` — new option/transient, `beplus-alt-runs` directory cleanup, keeps legacy cron cleanup.
  - `docs/`, `AGENTS.md`, `readme.txt`, `.agents/skills/` — queue references replaced; D-024 rewritten, D-026 added.
  - Compiled assets regenerated in **development** mode (unminified + `*.map`).
- **Verification:** `php -l` clean on every changed PHP file; ESLint and Stylelint clean. Bootstrap (Local DB, environment `local`, `cli_binary` = Local's `wp-cli.phar`): `/cli/*` routes registered and no `/queue` routes; `detect()` returned `available=true`; a held lock blocked `Runner::start()`; a real run went `starting → running → done` and wrote a real alt text to attachment 1616 (`{"id":1616,"status":"success"}` in the log); `stop()` returned `stopping` and the run finished as `stopped` with "Stopped by request."; the generator page renders the CLI button/panel and no old background button; Settings renders "WP-CLI Runner" and `id="cli_binary"`. Local counts are mechanism checks only.
- **Notes / follow-ups:** `Runner::start()` returns after the spawn (~0.1 s) but the child needs ~2–7 s for the first image; the UI polls, so this is expected. The bare `cd && nohup … &` form blocked `exec()` until the child exited, hence the parenthesised redirect. Socket forwarding is required on Local-style hosts. `wp` is not on PATH locally; the runner found Local's phar only because `cli_binary` was set, and that setting was restored to empty afterwards. Test artifacts (alts, snapshots, `uploads/beplus-alt-runs/`, options) were cleaned.
- **Follow-up (same day):** `RunLock` now stores an owner map so `--shard=0/4` actually works. Shard owners (`shard-<slice>-<pid>`) may hold the lock together; a normal (non-shard) run is still exclusive. Verified with two real shard processes (`--shard=0/2`, `--shard=1/2`) on attachments 1616/1615: both finished `done` (1/1 each), lock ended empty, snapshots removed, alts restored.

### 2026-11-19 — CLI runner removed; in-tab generation is time-boxed and resumable
- **Agent:** deepseek-v4.1-flash
- **Goal:** Drop the CLI direction entirely and make the original in-browser generator safe for a ~7,000-image library.
- **Changed:**
  - `src/CLI/Runner.php`, `src/CLI/Commands.php`, `src/Batch/RunLock.php`, `src/REST/CliController.php` — deleted (with `src/CLI/`).
  - `src/Core/Plugin.php` — removed the `CliController`/`Commands` imports, the `WP_CLI` branch and the `/cli/*` registration; the one-time legacy cron cleanup stays.
  - `src/Admin/BulkGeneratorPage.php` — CLI button, note and panel replaced by `#btn-generate-resume` + `#resume-label` (hidden until needed); `Runner::detect()` removed.
  - `src/Core/AssetLoader.php` — CLI i18n keys removed, `resumeGeneration` added.
  - `src/Settings/SettingsRegistry.php`, `src/Settings/Tabs/GeneralTab.php` — `cli_binary` default/sanitize and the WP-CLI Runner card removed.
  - `uninstall.php` — `cli_run` option, `run_lock`/`cli_environment` transients and `beplus-alt-runs` cleanup removed.
  - `src/REST/BatchController.php` — `generate_batch()` now loops with a `time_budget` (default 15 s, capped at 45 s, always processes at least one image) and returns `results` + `remaining`; `RateLimiter` throttling moved inline. `BatchProcessor::process_batch()` is now unused by the controller but left in place.
  - `admin/js/src/bulk-generator.js` — `initCliRunner()`/`refreshRowsAfterRun()`/`cliRunning` gone; `batchSize` 25, `time_budget: 15`, `remaining` pushed to the front of `state.queue`, zero-result response marks the chunk failed, new `pendingIds()` / `updateResumeButton()` and a resume click handler wired into restore, start and finish.
  - `admin/scss/admin.scss` — `.beplus-cli-*` rules removed.
  - `src/REST/ScanController.php`, `src/Engine/AttachmentResolver.php` — stale WP-CLI wording in a message and a docblock removed.
  - `docs/` (`ARCHITECTURE`, `AI_CONTEXT`, `DECISIONS` D-024/D-026 superseded + D-027 added, `TODO`, this log), `AGENTS.md` §4, `readme.txt`, `.agents/skills/baiaat-architecture|baiaat-ai-contracts` — CLI references removed, new chunk/resume contract documented.
  - Compiled assets regenerated in **development** mode (unminified + `*.map`).
- **Verification:** `php -l` clean on every changed PHP file; ESLint and Stylelint clean; `grep` shows no `Cli`/`RunLock`/`cli_binary`/`beplus-alt-runs` references left in `src/`, `admin/`, `uninstall.php` or the docs (only intentional "do not reintroduce" notes). REST via bootstrap on the Local DB: `rest_get_server()` has `/batch/generate` and zero `/cli/*` routes; `POST /batch/generate` with `time_budget: 0.001` returned 1 result and `remaining: [1615,1614]`, and a follow-up call with budget 30 processed both (`remaining: []`). Generator page render contains `btn-generate-resume`/`resume-label` and none of `cli-panel`/`btn-generate-cli`/`cli-note`/`cli-log`; Settings → General renders neither "WP-CLI" nor `cli_binary`. Test alts written to 1614/1615/1616 were reset to empty afterwards.
- **Notes / follow-ups:** Time-boxing bounds each request but not total throughput — a 7,000-image run still takes hours and depends on leaving the tab open; closing it is safe because the scan state (IDs + statuses) is persisted per user and the next visit offers **Continue generation (N)**. Snapshot is created on the first chunk of every run, including a resume. Resume logic was verified by state/markup reading only (no browser available). There is no cross-process lock any more: running the same batch in two tabs is unsupported.

### 2026-11-19 — Selected provider no longer silently replaced by Gemini
- **Agent:** deepseek-v4.1-flash
- **Goal:** Reported symptom: `active_provider` is saved as `commandcode` but the generator page still shows Gemini.
- **Root cause:** `commandcode_api_key` was empty in the option, `CommandCodeProvider::is_configured()` returned false, and `ProviderRegistry::get_active_provider()` fell back to the first configured provider — Gemini, which is always configured via the bundled free key. Both the page pill and `BatchProcessor` therefore used Gemini with no message.
- **Changed:**
  - `src/Providers/ProviderRegistry.php` — removed the silent fallback; the method returns the saved provider only (docblock states callers must check `is_configured()`).
  - `src/Batch/BatchProcessor.php` — the not-configured error now names the selected provider and points at Settings → API Providers (or says the saved provider id does not exist).
  - `src/Admin/BulkGeneratorPage.php` — the warning notice names the selected provider instead of the stale "Gemini, OpenAI, or Claude" copy; the pill now shows "Provider: Command Code (commandcode.ai) (Missing API Key)".
  - `src/Settings/Tabs/ApiProvidersTab.php` — new inline warning at the top of the tab when the active provider has no key.
  - `docs/DECISIONS.md` — D-028 added; `AGENTS.md` §4 line added.
- **Verification:** `php -l` clean on all four PHP files. Bootstrap (Local DB, `active_provider=commandcode`, key empty): `get_active_provider()` returns Command Code with `is_configured()=0` (previously Gemini); generator page pill reads "Provider: Command Code (commandcode.ai) (Missing API Key)" and the notice names Command Code; Providers tab renders the new warning; `POST /batch/generate` returns `status=error` with "The selected AI provider (Command Code (commandcode.ai)) is not configured…" and leaves alt text empty. With a temporary dummy key, `process_single()` hit `provider=commandcode` and failed with the gateway's "Invalid 'Authorization' header or token." (2.8 s), proving the selection is honoured; the key was then restored to empty and the test log file removed.
- **Notes / follow-ups:** The user still has to enter a real Command Code key; nothing was written to their option. `commandcode_model` is currently `deepseek/deepseek-v4.1-flash` — a reasoning model will likely return empty content, so switch to a direct-answer model when adding the key.

### 2026-11-19 — Scan Targets card: roomier layout
- **Agent:** deepseek-v4.1-flash
- **Goal:** The “1. Scan Targets” card looked cramped (options block glued to the filter bar, wall of description text, clear-alt row jammed against the button).
- **Changed:**
  - `src/Admin/BulkGeneratorPage.php` — the rendered-HTML checkbox + hint are wrapped in `.beplus-scan-option`; the clear-alt row is a `div` (was a `p`) so it can hold a button.
  - `admin/scss/admin.scss` — filter bar padding/gap up (20/22 px, 18 px gap), select + scan button + checkbox all 40 px tall; `.beplus-scan-options` now separated by a top border with 20/18 px spacing; `.beplus-scan-option` is a grid with a bold 13 px label and a 12.5 px muted hint capped at 78 ch; `.beplus-scan-options__tools` wraps with a divider above and a 56 ch hint; discovery status margin 16 px. Fixed the checkbox label specificity that kept “ONLY IMAGES MISSING ALT TEXT” uppercase.
  - Compiled assets regenerated in **development** mode.
- **Verification:** `php -l` clean; Stylelint and webpack build clean. Rendered the page through the plugin container and screenshotted the card headlessly with Chrome at 1280 px and 820 px (WP admin CSS + `admin/css/admin.css`): single-row layout on wide screens, stacked with a full-width Scan button under 900 px, both checkbox labels sentence case, no overflow.
- **Notes / follow-ups:** Screenshots come from a static snapshot of the rendered markup, not the logged-in admin; `button-primary` appears grey there because `wp-admin/css/colors` is not loaded. Markup IDs/classes used by `bulk-generator.js` are unchanged.

### 2026-11-19 — Banner artwork in the generator header
- **Agent:** deepseek-v4.1-flash
- **Goal:** Use the supplied banner image (`admin/imgs/beplus-ai-alt-text-generator-banner.webp`, 1200×200) as the generator page header background.
- **Changed:**
  - `src/Admin/BulkGeneratorPage.php` — `.beplus-alt-header` gets an inline `--beplus-header-banner: url(...)` custom property built from `$this->plugin_url`, so the path is correct for any install location and no build step has to resolve the image.
  - `admin/scss/admin.scss` — header is a flex column, `min-height: 200px` (matches the 6:1 artwork, so nothing is cropped), layered `background-image`: a 96° gradient that is ~94% dark navy on the left and fades to transparent by 86% over the artwork, then `var(--beplus-header-banner, <old brand gradient>)` at `right center / cover`. Below 900 px the artwork is dropped for the plain brand gradient (at that width `cover` would crop the illustration behind the heading). `padding` kept at the user's 42 px.
  - Compiled assets regenerated in **development** mode.
- **Verification:** `php -l`, Stylelint, webpack build clean. Rendered the page through the plugin container and screenshotted headlessly at 1280, 760 and 480 px: desktop shows the full artwork (WP sidebar, product rows, SEO/Accessibility/WooCommerce pills) with the heading over the empty left half at readable contrast; narrow widths fall back to the gradient with no overflow or text clipping.
- **Notes / follow-ups:** No webpack image rule exists (`url()` in SCSS would fail to resolve), hence the inline custom property. The header is 200 px tall now instead of ~180 px. Artwork text ("Generate Alt Text" etc.) is baked into the image and is decorative only; the real heading stays real HTML text.

### 2026-11-19 — Banner artwork on the Settings header; shared header mixin
- **Agent:** deepseek-v4.1-flash
- **Goal:** Give the settings page header the same branded banner as the generator page.
- **Changed:**
  - `admin/scss/admin.scss` — new `@mixin beplus-header-banner` (flex column, layered left-dark gradient + `var(--beplus-header-banner, brand gradient)` at `right center / cover`, plain gradient below 900 px). Both `.beplus-alt-header` and `.beplus-alt-settings__header` `@include` it instead of duplicating the rules. Settings header uses `aspect-ratio: 6 / 1` (1100 px wide → ~183 px tall) so the 6:1 artwork is never cropped; `auto` below 900 px. `.beplus-alt-settings__badge` gets `align-self: flex-start` — as a direct flex child it was being blockified and stretched into a full-width bar.
  - `src/Settings/SettingsRegistry.php` — `.beplus-alt-settings__header` gets the same inline `--beplus-header-banner: url(...)` custom property.
  - Compiled assets regenerated in **development** mode.
- **Verification:** `php -l`, Stylelint (had to add the required blank line after `@include`), webpack build clean. Rendered the settings page through the container and screenshotted headlessly at 1280 and 760 px: full artwork with readable text at desktop, compact gradient fallback on narrow widths, badge renders as a small pill instead of a full-width bar (a zoomed crop confirmed the SEO/Accessibility/WooCommerce pills are not clipped).
- **Notes / follow-ups:** The artwork is now referenced from two places (`BulkGeneratorPage`, `SettingsRegistry`); if it is ever replaced, both inline styles need updating. Generator header stays 200 px (1200 px wide) vs settings ~183 px (1100 px wide) — same 6:1 ratio, slightly different size.

### 2026-11-19 — Product metabox hidden on production
- **Agent:** deepseek-v4.1-flash
- **Goal:** Remove the `beplus_product_alt_text_meta` meta box from production.
- **Changed:**
  - `src/Admin/ProductEditorMeta.php` — `add_product_metabox()` returns early when `wp_get_environment_type() === 'production'`.
  - `src/Core/AssetLoader.php` — `post.php` / `post-new.php` no longer enqueue the plugin CSS/JS on production (the metabox was the only consumer there); `upload.php` and the plugin pages keep loading.
  - `docs/DECISIONS.md` — D-029; zip rebuilt.
- **Verification:** `php -l` clean on both files. Bootstrap on the Local DB: `do_action('add_meta_boxes','product')` with `set_current_screen('product')` registers `beplus_product_alt_text_meta` at `env=local` and registers nothing when `WP_ENVIRONMENT_TYPE=production` is pre-defined; `AssetLoader::enqueue_admin_assets('post.php')` queues nothing in production while `upload.php` still queues `beplus-alt-admin` + `beplus-alt-generator`.
- **Notes / follow-ups:** No files/assets were deleted, so local and staging keep the button. If the box should disappear everywhere, delete the module registration in `Plugin::register_core_services()` instead.

### 2026-11-19 — Product editor metabox removed (supersedes the production-only hide)
- **Agent:** deepseek-v4.1-flash
- **Goal:** Correction from the user: the meta box should be gone from the product edit screen everywhere, not only on production.
- **Changed:**
  - `src/Admin/ProductEditorMeta.php` — deleted (class, `add_product_metabox()`, `render_metabox()`).
  - `src/Core/Plugin.php` — removed the import, the DI service closure and the module entry.
  - `src/Core/AssetLoader.php` — dropped `$is_production` and `$is_post_page`; the bundle now loads only on the plugin pages and `upload.php`.
  - `admin/js/src/bulk-generator.js` — removed the `.beplus-btn-generate-product-images` handler (and the "product editor" wording); the Media Library quick-generate handler stays.
  - `admin/scss/admin.scss` — removed the now-unused `.beplus-success-text` / `.beplus-error-text` rules.
  - `src/Core/AssetLoader.php` — removed the unused `doneCount` string.
  - `docs/DECISIONS.md` — D-029 rewritten (was "local/staging only"); `docs/ARCHITECTURE.md`, `.agents/skills/baiaat-architecture`, `AGENTS.md` §4 updated.
- **Verification:** `php -l` clean on the changed PHP; ESLint and Stylelint clean. Bootstrap on the Local DB: `do_action('add_meta_boxes','product')` with `set_current_screen('product')` registers no `beplus_product_alt_text_meta` box; `AssetLoader::enqueue_admin_assets('post.php')` queues nothing while `upload.php` still queues `beplus-alt-admin` + `beplus-alt-generator`; the container resolves `ProviderRegistry`, `BulkGeneratorPage` and `SettingsRegistry` after the module removal.
- **Notes / follow-ups:** No zip was rebuilt (per the user's instruction). Compiled assets are the watcher's dev build; the JS/SCSS edits are picked up by `npm run dev`.

### 2026-11-19 — SVG icon set, media alt buttons, scan cap, 5000-token default
- **Agent:** deepseek-v4.1-flash
- **Goal:** Replace dashicons with self-drawn SVGs (generate buttons use a magic-AI icon), add a “Generate alt text” button under the alt field in the media modal and attachment edit screen, add a max-images-per-scan setting (cap 500, default 500), and raise the Max Output Tokens default to 5000.
- **Changed:**
  - `includes/icons.php` — new icon registry + `beplus_ai_image_alt_text_generator_icon()` / `..._icon_data_uri()` (11 glyphs, 24 px grid, `currentColor`); required from the main plugin file.
  - `src/Admin/AdminMenu.php` — menu icon is now the `image` glyph as a base64 data URI.
  - `src/Admin/BulkGeneratorPage.php`, `src/Settings/Tabs/ApiProvidersTab.php`, `src/Settings/SettingsRegistry.php`, `src/Admin/MediaLibraryIntegration.php` — all dashicons swapped for the helper; settings tabs carry icon names (`settings`, `cloud`, `shield`, `archive`, `alert`, `book`); generate buttons use `sparkles`.
  - `admin/scss/admin.scss` — `.beplus-icon` base rule, `.button` is `inline-flex` with a 16/14 px icon, dashicons sizing removed; new global `.beplus-media-gen` / `.beplus-media-gen__status` block for the injected button.
  - `src/Core/AssetLoader.php` — loads on the attachment edit screen (`base=post`, `post_type=attachment`); localizes `icons.sparkles` plus `generateAlt`, `generatingAlt`, `altGenerated`, `altFailed`, `scanCapped`.
  - `admin/js/src/bulk-generator.js` — `rowIcon()` + `.beplus-btn-label` wrappers (so status text never wipes an icon); `initMediaAltButtons()` injects the button under `#attachment_alt` and under `.setting.alt-text` in the media modal (rAF-throttled MutationObserver), generates through `/batch/generate`, writes the value back and fires `change` so the modal model saves it; scan cap notice wired into the discovery status line.
  - `src/Settings/SettingsRegistry.php` — new `max_scan_images` default 500 (sanitized 1–500); `max_output_tokens` default 512 → 5000.
  - `src/Settings/Tabs/GeneralTab.php` — new “Max Images per Scan” row; token hint updated.
  - `src/REST/ScanController.php` — `scan_media()` slices IDs to `max_scan_images` and returns `found`, `truncated`, `max_scan_images`.
  - `src/Providers/OpenAICompatibleProvider.php` — fallback budget 512 → 5000.
- **Verification:** `php -l` clean on every changed PHP; ESLint and Stylelint clean; webpack dev build succeeds. Bootstrap: defaults report `max_output_tokens=5000`, `max_scan_images=500`; `/scan` with `max_scan_images=3` returned 3 IDs/rows with `found=128`, `truncated=true` (option restored afterwards); generator page renders 4 SVG icons and 0 `dashicons-`, settings tabs 6 SVG icons and 0 `dashicons-`; `enqueue_admin_assets('post.php')` queues the bundle on an `attachment` screen and nothing on a `post` screen; localized payload contains `icons.sparkles`, `generateAlt` and `scanCapped`. Headless screenshots of the generator and settings pages show the new glyphs aligned inside the buttons and tab pills.
- **Notes / follow-ups:** The media-modal and attachment-edit button placement is verified against core markup and the localized payload only (no logged-in browser here); the modal re-save path relies on core binding `change [data-setting]` → `updateSetting`. No zip was built (per instruction); compiled assets are the dev build.

### 2026-11-19 — Fix: media modal “Generate alt text” button not showing
- **Agent:** deepseek-v4.1-flash
- **Goal:** The button was missing in the Media Library popup.
- **Root cause:** Two issues. (1) The bundle only loaded on `upload.php` and the attachment edit screen, so opening the modal from a post/term/widget editor never loaded the JS. (2) `injectModalButton()` required an `.attachment-details` ancestor, but the current two-column details template is rooted at `.attachment-media-view`, so the selector matched nothing even when the JS was present. The attachment ID lookup also fell back to `#post_ID` inside the modal, which is the post being edited, not the attachment.
- **Changed:**
  - `src/Core/AssetLoader.php` — loads on `post.php`, `post-new.php`, `edit.php`, `term.php`, `edit-tags.php`, `widgets.php`, `customize.php` in addition to `upload.php`, the plugin pages and the attachment edit screen.
  - `admin/js/src/bulk-generator.js` — modal injection now targets `.media-modal .setting.alt-text` (root-agnostic), runs once at setup in addition to the observer, is re-scheduled by a delegated click on the modal, and `mediaAttachmentId()` prefers the media frame selection → selected grid item, never `#post_ID` inside a modal.
  - `admin/js/bulk-generator.js` — observer callback schedules with `setTimeout(30)` instead of `requestAnimationFrame` (fires reliably during modal rendering).
  - `docs/DECISIONS.md` D-029 consequence, `AGENTS.md` §4 corrected.
- **Verification:** Built a static page with the core modal markup (`.media-modal > .attachment-media-view > .settings > span.setting.alt-text`) and the compiled bundle in headless Chrome: the button is injected after the alt field when the modal exists at load and when it is inserted later (MutationObserver path); a click captures `{"attachment_ids":[1616],"is_first_batch":true,"all_target_ids":[1616],"time_budget":15}` while `#post_ID` is `999`, confirming the ID comes from the selected media item; the attachment edit page injects under `#attachment_alt`; an unknown ID shows “Failed” and sends no request. `php -l`, ESLint, Stylelint and the webpack dev build are clean.
- **Notes / follow-ups:** Verified in a synthetic DOM, not in a logged-in browser. Upload/page flows that do not render `li.attachment.selected` or a media frame selection show “Failed” instead of guessing an ID.
