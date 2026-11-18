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

