# Decisions

Implementation decisions future maintainers should preserve or intentionally supersede.

## D-001 — Alt text is stored only in `_wp_attachment_image_alt`

**Status:** Active
**Decision:** Generated text is written to the core attachment meta key, never to a plugin-owned meta key.

**Why:** Themes, WooCommerce templates, page builders and CDNs read that key. A parallel key would not reach the front end.

**Consequence:** Rollback must restore that key. `Storage\MetaWriter` is the only writer; keep it that way.

## D-002 — Settings are one option array with merge-based sanitization

**Status:** Active
**Decision:** `SettingsRegistry::sanitize_settings()` starts from `array_merge( defaults, get_option() )` and overwrites only keys present in the submission.

**Why:** The settings screen renders one tab per request. The previous “start from defaults” implementation wiped API keys and models whenever another tab was saved.

**Consequence:** New settings must state which tab owns them; checkbox groups need an anchor key so they are only rewritten when their tab is submitted.

## D-003 — Settings tabs use standard URL navigation

**Status:** Active
**Decision:** Tabs are `admin.php?page=…&tab=…` links rendered server-side; the active panel is decided in PHP.

**Why:** A client-side implementation used `preventDefault()` and broke tab switching entirely.

**Consequence:** Do not add JS that intercepts tab clicks. The hidden `current_tab` field only exists to preserve the tab across the `options.php` redirect (`preserve_settings_tab()`).

## D-004 — Backups are JSON snapshots before any direct write

**Status:** Active
**Decision:** Every write path outside review mode creates a snapshot in `wp-content/uploads/beplus-alt-backups/` before modifying attachments.

**Why:** Bulk overwrites of `_wp_attachment_image_alt` are destructive and hard to reverse.

**Consequence:** New write paths must create a snapshot. The folder stays protected by `.htaccess` (Apache 2.4 + 2.2) and `index.php`.

## D-005 — Generation always persists; scanning is the only preview step

**Status:** Active
**Decision:** There is a single flow: scan → table of targets → generate (row / selected / all). The earlier `review` (dry run) and `direct_apply` modes were removed.

**Why:** Users asked for one obvious path. The scan table already shows the current alt text and context, so a separate dry-run pass duplicated work and confused the flow.

**Consequence:** `POST /batch/generate` always writes. A snapshot is created on the first chunk of every run. Do not reintroduce a `mode` parameter without an explicit product decision.

## D-006 — Images are sent as Base64 by default

**Status:** Active
**Decision:** Gemini and Anthropic always receive Base64 bytes; OpenAI uses a public URL unless `send_as_base64` is on or the URL is clearly local/unreachable.

**Why:** Vision APIs cannot fetch `localhost`, `.local`, or password-protected staging URLs.

**Consequence:** Keep `Engine\ImageEncoder` as the single image reader. It sends `medium_large` (768px) for both the Base64 bytes and the URL, falling back to `large` then the original file when that size was never generated.

## D-007 — System rules are provider-specific

**Status:** Active
**Decision:** `PromptBuilder` returns a system prompt and a user prompt; each provider maps them to its own API shape. Gemini uses `systemInstruction`.

**Why:** Gemini ignores a system message embedded in `contents`; early builds silently dropped the brand rules for Gemini.

**Consequence:** When adding a provider, wire both prompts explicitly and never concatenate them into a single message.

## D-008 — Brand rules are enforced twice

**Status:** Active
**Decision:** The prompt requests compliant output, and `Engine\RuleValidator` independently removes prohibited terms, redundant prefixes and over-length text.

**Why:** LLMs do not reliably honour negative constraints; the client has trademark constraints.

**Consequence:** Never rely on the prompt alone. The validator runs for every provider and records `flags` on the result row.

## D-009 — Model identifiers are free text with discovery

**Status:** Active
**Decision:** The UI stores an arbitrary model string; a `Reload Models` button discovers available models (API key first, WordPress Connectors second, static fallback third).

**Why:** Google retires models frequently (`gemini-1.5-flash`, `gemini-2.5-flash` both became unavailable for new keys).

**Consequence:** Do not validate the stored model against `get_models()` before calling the API. `get_models()` is reference data only.

## D-022 — A bundled Gemini key is the free default

**Status:** Active
**Decision:** `get_defaults()` ships a Gemini key and `gemini-3.5-flash-lite`. An empty saved key or the old `gemini-flash-latest` model falls back to that pair. A key the user saves replaces it.

**Why:** The plugin should generate alt text without forcing every install to create a Gemini key.

**Consequence:** The key is in the plugin source. Do not also put it in `wp_localize_script`. Replacing it is a settings change, not a code change, once a site has saved its own key.

## D-010 — API keys never reach the browser

**Status:** Active
**Decision:** The localized `beplusAltText` payload contains only `batch_size`, `throttle_ms`, `default_scope` and `missing_only`.

**Why:** The full settings array previously exposed every provider key in the admin HTML.

**Consequence:** Adding a setting to the JS payload requires an explicit, non-sensitive allowlist entry.

## D-011 — Admin assets load per page

**Status:** Active
**Decision:** `AssetLoader` loads `admin-settings.js` only on the settings screen and `bulk-generator.js` only on the generator, media library and post editor screens.

**Why:** Loading both everywhere wasted requests and could trigger model discovery on unrelated screens.

**Consequence:** New endpoints that need UI must be mapped to a page check, or use the `beplus_alt_text.load_admin_assets` filter.

## D-012 — Scanning is a single pass

**Status:** Active
**Decision:** `Scanner::scan()` performs one target-building pass plus chunked meta lookups and returns stats, IDs and table rows together.

**Why:** The earlier code ran the heavy scope query up to three times and capped statistics at 10 000 rows, which was wrong for the 13 000-image target site.

**Consequence:** Keep chunk size at 5 000; do not reintroduce `post__in` with the full ID list. New scopes must be added to `Scanner::SCOPES` and to the scope `<select>` in `BulkGeneratorPage`.

## D-016 — Advanced scope targets any post type / taxonomy

**Status:** Active
**Decision:** The `advanced` scope scans featured images, parent attachments and term thumbnails for explicitly selected public post types and taxonomies; `product` additionally includes the gallery.

**Why:** Merchants run images in CPTs (portfolio, brands, landing pages) that the fixed scopes do not cover.

**Consequence:** `Scanner::get_scannable_post_types()` / `get_scannable_taxonomies()` drive the checkbox lists. Selected slugs are sanitized with `sanitize_key()` and validated against the scope list; never pass raw request arrays into SQL.

## D-013 — WooCommerce is optional

**Status:** Active
**Decision:** WooCommerce-specific behaviour is guarded (`class_exists`, `function_exists`, `wc_get_product`).

**Why:** The plugin must work on plain WordPress sites and pass WordPress.org review without a hard WooCommerce dependency.

**Consequence:** Product/category scanning scopes simply return nothing without WooCommerce; the Media Library and Pages scopes still work.

## D-014 — Distribution excludes dev tooling

**Status:** Active
**Decision:** `.distignore` excludes `node_modules`, `vendor`, `docs`, `.agents`, `.opencode`, source assets and build config.

**Why:** WordPress.org builds must be small and must not ship a composer autoloader with dev dependencies.

**Consequence:** The manual PSR-4 fallback in the main plugin file is load-bearing; never make `vendor/autoload.php` mandatory.

## D-017 — Scan state is persisted per user

**Status:** Active
**Decision:** After a scan (and after every generation chunk) the page saves `scope`, `missing_only`, advanced selections, stats, the attachment ID list and a status map to user meta `beplus_alt_text_scan_state`.

**Why:** A 13k-image catalogue takes time to scan; a reload must not force a new scan.

**Consequence:** IDs are capped at 20 000 per state. Rows are rebuilt on load through `POST /scan/rows` in chunks of 200; generated text is not duplicated in the state because it already lives in `_wp_attachment_image_alt`.

## D-018 — OpenAI-compatible providers are one implementation

**Status:** Active
**Decision:** Command Code and the user-defined provider both extend `Providers\OpenAICompatibleProvider` (configurable base URL, `{base}/chat/completions`, `{base}/models`).

**Why:** Command Code and most aggregators speak the OpenAI Chat Completions schema; duplicating HTTP logic per gateway is unnecessary.

**Consequence:** New aggregators only need a subclass with an id, label and default base URL. Base URLs are stored per provider (`<id>_base_url`) and are user-editable.

## D-020 — Failures are logged to a protected file, never silently swallowed

**Status:** Active
**Decision:** `Core\Logger` appends JSON-lines to `uploads/beplus-alt-logs/alt-text-YYYY-MM-DD.log`; the Settings **Error Log** tab reads and clears it. Generation failures record provider id, model, HTTP status and a truncated response body.

**Why:** Provider gateways return useful diagnostics in the body (e.g. “model does not support image input”, quota errors) that the UI only shows as a tooltip. The connection test can pass while generation fails because the model, not the endpoint, is the problem.

**Consequence:** Never log API keys. Truncate bodies to ~1.2 KB. Rotate at 5 MB and delete the directory on uninstall when data removal is enabled.

## D-021 — Build timing

**Status:** Active
**Decision:** `npm run dev` runs during development; `npm run build` is a release step performed only on request.

**Why:** The watcher writes unminified assets and source maps into tracked paths.

**Consequence:** Before a release/commit, run the production build and say so in the task log.
