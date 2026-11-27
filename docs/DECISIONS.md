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

## D-009 — Model identifiers are free text

**Status:** Active (the discovery half is superseded by D-038)
**Decision:** The UI stores an arbitrary model string, and manual entry stays available on every provider card (D-038). The `Reload Models` button and per-page discovery are gone; the dropdown is rendered from the bundled `Providers\ModelCatalog`.

**Why:** Google retires models frequently (`gemini-1.5-flash`, `gemini-2.5-flash` both became unavailable for new keys), so the stored id must never be validated against a hard-coded list before an API call.

**Consequence:** Do not validate the stored model against `get_models()` before calling the API. `get_models()` is reference data only. A saved id that is missing from the catalogue is appended to the dropdown instead of being reset.

## D-022 — A bundled Gemini key is the free default

**Status:** Superseded by D-039 (the bundled key was removed on 2026-11-27)

**Decision (historical):** `get_defaults()` shipped a Gemini key so a fresh install could generate alt text without creating one. An empty saved key fell back to that pair.

**Why it was dropped:** The key lived in the plugin source, so it was readable by anyone who downloaded the plugin and could not be revoked or rotated. The free allowance it drew from was the same allowance every install shared. When a separate bundled provider (`beplus_free`, D-039) took over the "works out of the box" job, the Gemini key had no purpose left and only added an unrevocable secret.

**Consequence:** `gemini_api_key` defaults to `''` and `includes/common.php` no longer substitutes the shipped value, so an empty Gemini key is a real *not configured* state that surfaces as the "Missing API Key" pill instead of silently working. A user who wants Gemini supplies their own key. Do not reintroduce a first-party credential in `get_defaults()`; `bin/verify.php` asserts that `beplus_free_api_key` is the only key the plugin ships.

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

**Status:** Superseded by D-031 (the scan was removed on 2026-11-20)
**Decision:** `Scanner::scan()` performs one target-building pass plus chunked meta lookups and returns stats, IDs and table rows together.

**Why:** The earlier code ran the heavy scope query up to three times and capped statistics at 10 000 rows, which was wrong for the 13 000-image target site.

**Consequence:** Keep chunk size at 5 000; do not reintroduce `post__in` with the full ID list. New scopes must be added to `Scanner::SCOPES` and to the scope `<select>` in `BulkGeneratorPage`.

## D-016 — Advanced scope targets any post type / taxonomy

**Status:** Superseded by D-031 (scopes removed on 2026-11-20)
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

**Status:** Superseded by D-031 (scan state removed on 2026-11-20)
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
**Decision:** `npm run dev` runs during development; `npm run build` and any distribution zip are release steps performed **only on an explicit request**. Dev output (unminified + maps) is the expected state of the working tree.

**Why:** The watcher writes unminified assets and source maps into tracked paths.

**Consequence:** Before a release/commit, run the production build and say so in the task log.

## D-023 — Discovery is layered and never rewrites page HTML

**Status:** Superseded by D-031 (discovery removed on 2026-11-20)
**Decision:** A scan starts from attachment meta and then runs `Engine\ContentDiscovery` in bounded sub-phases: post content, builder/URL meta, ACF field references, term descriptions/meta, and optionally rendered HTML. Discovery only maps URLs/IDs to attachments. Page content, builder data and HTML are never modified. Builder-baked empty `alt=""` is reported through the unresolved count, not fixed.

**Why:** A live builder site stores images outside `post_content`; reading only attachment meta misses them. Rewriting page HTML is destructive and builders regenerate it.

**Consequence:** URLs resolve through `Engine\AttachmentResolver` by uploads-relative path (ignoring host, scheme, CDN prefix, `-WxH`, `-scaled`, `-rotated`, extension swaps) with a unique-basename fallback. Theme/plugin/core/gravatar URLs are ignored. Site icon, custom logo and the WooCommerce placeholder are excluded from content/crawl but stay in `all_media`. If the host blocks loopback requests, DB results are kept and a warning is shown.

## D-024 — CLI and browser generation share one run lock

**Status:** Superseded by D-027 (the CLI runner and `RunLock` were removed on 2026-11-19).
**Decision:** `Batch\RunLock` (transient `beplus_alt_text_run_lock`, 6 h TTL refreshed every 25 images) is the only single-run guard. The detached WP-CLI runner (`CLI\Runner` → `wp beplus-alt generate --lock-owner=cli-<run-id>`), a manual `wp beplus-alt generate` and the browser chunk loop all take it. Every start creates a backup snapshot first.

**Why:** Two runners writing the same attachment is wasteful and races with snapshots. The previous chained WP-Cron queue was removed: on real hosts it stalled when cron was not hit, so a detached process on the same server is the only reliable "keeps going after the tab closes" path.

**Consequence:** Starting a non-shard run fails while any owner holds the lock. `--shard` processes own `shard-<slice>-<pid>` keys that may exist together (they cover disjoint IDs) but never next to a normal run; each shard releases only its own key. `stop`, the shutdown handler and the end of `generate` release the rest. A stale lock is cleared by `Runner::forget()`, the 6 h TTL, or `wp beplus-alt clear` (which is explicit about it). New runners must call `RunLock::acquire()`.

## D-025 — Clearing alt text is a non-production tool

**Status:** Active
**Decision:** The admin clear button is rendered only when `wp_get_environment_type() !== 'production'`; the REST route returns 403 on production. Clearing snapshots first and deletes only `_wp_attachment_image_alt`.

**Why:** Repeated local/staging generation tests need a clean starting point without touching page content or production data.

**Consequence:** Production sites must use a backup rollback to restore values. Clearing never edits `post_content` or builder data.

## D-026 — Detached CLI is opt-in per server, with no stored credentials

**Status:** Superseded by D-027 (the CLI runner and `cli_binary` setting were removed on 2026-11-19).
**Decision:** The admin screen can hand a batch to `wp beplus-alt generate` on the same server, but only after `CLI\Runner::detect()` passes. The check covers a PHP CLI binary next to the web PHP binary (`PHP_BINDIR`, never a `*-fpm` binary), a WP-CLI binary (configured `cli_binary`, then `wp` on PATH, then `wp-cli.phar` in/near `ABSPATH`), `exec()` or `proc_open()`, and a writable `uploads/beplus-alt-runs/` (`.htaccess` + `index.php` protected). When any check fails the button is disabled and the reasons are printed with a Settings link; the user runs the same command over SSH. Result cached in the `beplus_alt_cli_environment` transient for 5 minutes and flushed on settings save.

**Why:** Shared hosts differ wildly. Storing SSH keys or DB credentials in the option table is unacceptable, and faking "background" with cron is what failed before.

**Consequence:** The spawn is non-blocking: `( cd ABSPATH && nohup CMD > output 2>&1 < /dev/null ) > /dev/null 2>&1 & echo $!`. A bare `cd && nohup … &` blocked `exec()` until the child exited. The parent PHP ini's `mysqli.default_socket` / `pdo_mysql.default_socket` / `mysql.default_socket` are forwarded with `-d` so Local-style socket hosts can connect. The child rewrites `progress-<id>.json` atomically after every image (with its own `pid`), appends `run-<id>.jsonl`, and stops gracefully when `stop-<id>` exists. Status treats a dead PID as `failed` and prefers the child's PID over the shell `$!`.

## D-027 — Generation runs only in the browser, in time-boxed chunks that can resume

**Status:** Active (replaces D-024 and D-026)

**Decision:** The admin generator tab is the only generation path. `POST /batch/generate` accepts `time_budget` (seconds, default 15, capped at 45), processes images until that budget is spent, always processes at least one image, and returns both `results` and `remaining` (IDs it did not reach). The browser keeps a 25-ID logical chunk, puts `remaining` back at the front of its queue and sends the next request immediately. Progress lives in the per-user scan state (`beplus_alt_text_scan_state`): after a reload the table is rebuilt from `attachment_ids`, and a “Continue generation (N)” button appears for every ID whose status is not `saved`.

**Why:** A single request covering thousands of images dies on `max_execution_time` or on a host/proxy timeout. WP-Cron stalled on real hosts, and a detached WP-CLI runner needed a spawnable binary, `exec()`/`proc_open()` and a writable run directory — requirements a normal shared host often does not meet. Time-boxing keeps every request short and works with nothing but HTTP.

**Consequence:** Throughput is limited by request latency, so a 7,000-image library takes hours and should be started with “Generate All” and left running; closing the tab is safe because the next visit offers “Continue generation”. A zero-progress response (no `results`) marks the chunk failed instead of looping. Timeouts or a closed tab leave already-saved rows marked `saved` and the rest pending, so a resume never regenerates work that was already written. The snapshot is created on the first chunk of a run; there is no cross-process lock, so do not start the same run in two tabs.

## D-028 — The selected provider is never silently substituted

**Status:** Active

**Decision:** `ProviderRegistry::get_active_provider()` returns the provider saved in `active_provider` and nothing else, whether or not it has an API key. Callers check `is_configured()`: the generator page renders that provider's name with “Missing API Key” plus a warning, the Providers tab warns that generation will fail, and `BatchProcessor` returns an error naming the provider instead of generating.

**Why:** The previous “fall back to the first configured provider” behaviour made a misconfigured selection invisible. On a default install Gemini always counts as configured (bundled free key), so selecting Command Code without a key still produced alt text — from Gemini — while the generator page reported Gemini, which looks like the setting was ignored.

**Consequence:** A missing key is a hard error, not a quiet downgrade. The bundled free provider (D-039) keeps a fresh install working, so there is no need for a fallback. Do not reintroduce an automatic fallback; if one is ever wanted it must be explicit in the UI and in the response.

## D-029 — No product editor metabox

**Status:** Active

**Decision:** `Admin\ProductEditorMeta` was removed entirely (class, DI service, module registration and its `bulk-generator.js` handler), together with the `post.php` / `post-new.php` asset load it needed. Product images are handled from the Bulk Generator screen and the Media Library column, which both offer a review step and a snapshot.

**Why:** The box wrote alt text for every image of a product in one click from a side panel, with no preview, while duplicating what the generator already does. An earlier attempt to hide it only on `production` (`wp_get_environment_type()`) was dropped: the box is unwanted on every environment, and environment-based hiding is invisible to whoever debugs a staging site.

**Consequence:** Nothing registers in `add_meta_boxes`, so the product and post edit screens have no Beplus panel. The bundle still loads on those screens, but only to power the Media Library modal button below the alt field (see D-030). `wc_get_product()` gallery lookups tied to the box are gone. If per-product generation is wanted again, build it on `/batch/generate` with a review step instead of a one-click write.

## D-030 — UI icons are dashicons

**Status:** Active (supersedes the inline-SVG experiment of the same day)

**Decision:** `includes/icons.php` maps semantic names (`sparkles`, `refresh`, `up`, `settings`, …) to WordPress core `dashicons-*` classes and renders them through `beplus_ai_image_alt_text_generator_icon()`. `beplus_ai_image_alt_text_generator_menu_icon()` supplies the `menu_icon` argument. `admin.css` declares `dashicons` as a style dependency.

**Why:** The custom 24 px line glyphs (1.8 stroke) read as thin and unfamiliar next to core WordPress controls — the author rejected them as ugly. Dashicons are already loaded in the admin, need no extra request, and match every other admin button.

**Consequence:** Do not hand-write `dashicons-*` class names at call sites: add the semantic name to the map and call the helper, so one change re-skins every button. The old `$size` argument is gone. JS-rendered rows still receive the markup through `beplusAltText.icons.sparkles`, and labels must stay in `.beplus-btn-label` so swapping text never removes the icon.

**Third-party hardening (shipped 2026-11-23):** the plugin runs on arbitrary sites, so `admin/scss/_icons.scss` is the single place that owns dashicon rendering. The base rule must be `.dashicons.beplus-icon` — that is the class pair the helper actually emits. A repeated-class selector (`.beplus-icon.beplus-icon.beplus-icon`, specificity 0,3,0) looked more defensive but matched **no element**, so every `--beplus-icon-size` was ignored and the glyphs fell back to core's 20px default on the wrong baseline. Pin the box, font metrics, background and shadow with `!important`, and repeat the guards on `::before` because core paints the glyph there. Size is themed only through `--beplus-icon-size`; partials must not declare `font-size` / `width` / `height` on `.beplus-icon`. Colour stays `inherit` so button hover states keep working.

## D-031 — The generator browses the Media Library page by page

**Status:** Active (supersedes D-012, D-016, D-017 and D-023)

**Decision:** The generator page has no scan step. `POST /media/query` takes `page`, `per_page` (1–500, default from the `images_per_page` setting), `search`, `missing_only`, `orderby` (`title`|`date`) and `order`, and returns one page of rows plus `total`/`total_pages`/`from`/`to`. Row cost is bounded: one ID query, one hydrate query and three batched context queries, so a page costs the same on a 200-image and a 20 000-image library. `POST /media/ids` streams an ID cursor (`ID > after_id`, ascending) for "Generate All", `POST /media/snapshot` writes one backup for the whole filtered set, and `POST /media/clear-alt` replaces the scan-scoped clear.

**Why:** The scan looked like the bottleneck but was not — it needed 8 queries and 5 ms. Row building was: `ContextEnricher::enrich()` costs ~6.1 queries per image (product featured image, gallery `LIKE`, term thumbnail, parent post, terms, attributes) and `get_the_title()` added one more per row because the scanner only returned IDs, so 500 rows meant ~3 070 queries. The old design also materialised the entire ID list before slicing to `max_scan_images`, persisted up to 20 000 IDs in user meta, and offered scopes whose discovery passes read builder meta with leading-wildcard `LIKE`s.

**Consequence:** The table lists every image in the library, including unused ones; the `all_linked` / `wc_products` / `product_cats` / `pages` / `advanced` / `frontend` scopes and the rendered-HTML crawler are gone (deliberate, requested). Do not reintroduce a library-wide ID list, a scope select, or per-row `ContextEnricher::enrich()` — the table must use `bulk_hints()`, and `enrich()` stays for `BatchProcessor` where the prompt needs attributes. Resume after a reload relies on `missing_only`: generated images drop out of the filter, so the remaining list continues naturally; with the filter off the UI states that a reload restarts the list. `images_per_page` replaces `max_scan_images` and is migrated once in `Plugin::migrate_legacy_settings()`.


## D-032 — A failed image is an error, never a silent success

**Status:** Active

**Decision:** `BatchProcessor::process_single()` returns `status: 'error'` (with `error_kind`) when (a) the provider is not configured, (b) the generated text is empty after `RuleValidator`, and (c) `MetaWriter` fails to write. `POST /batch/generate` refuses to start at all when the active provider has no key, returning `success: false, error_kind: 'config'` with zero results. The browser independently checks the localized `provider.configured` flag before sending anything.

**Why:** A run with 50 failed images reported "100% · All images generated." with a green bar, because progress counted *processed* images and the completion label was hard-coded. Worse, an empty result after validation was reported as `success` even though nothing was written, so the row showed Saved with an empty textarea.

**Consequence:** Progress is still `processed / total`, but the monitor also shows **Succeeded** and **Errors** separately, the bar turns orange when partial and red when nothing succeeded, and the final message is a real summary (`Finished: 3 succeeded, 3 failed.` / `Nothing was generated: …`). Never reintroduce a hard-coded success label: `finishGeneration()` derives the tone from `successCount`/`errorCount`/`stopReason`. A config error aborts the whole run so a missing key cannot burn one request per image.

**Threshold:** five failures *in a row* abort the run, not just produce more error rows. The rule lives in both places on purpose: `BatchController::MAX_CONSECUTIVE_ERRORS` stops the server loop and returns `stopped: true` with the untouched IDs, and `bulk-generator.js` re-checks its own streak so an in-flight chunk cannot keep going. A success resets the streak, and the client judges it only **after** a whole chunk is applied — five failures followed by successes inside the same chunk must not abort. Unreached images are reported as "N not processed", never as failures.


## D-033 — "Generate All" follows the table order, not internal IDs

**Status:** Active (refines D-031)

**Decision:** `MediaQuery::ids()` returns a **keyset cursor** — `{orderby, order, value, id}` — over the column the table sorts by (`post_date` or `post_title`) with `ID` as the tiebreaker, and `POST /media/ids` accepts that object back. It no longer walks `ID ASC`.

**Why:** The table shows newest-first (`date DESC`) while the cursor walked `ID ASC`, so Generate All processed the library bottom-to-top — the opposite of what the user sees. Two further traps surfaced while fixing it: (a) the cursor must compare the sort column against the sort direction but compare `ID` with `>` in **both** directions, because the query orders ties `ID ASC`; using `ID <` for a DESC cursor silently skipped images that share a second; (b) the cursor must be produced on the first page too, otherwise `cursor` came back empty and every page repeated page 1.

**Consequence:** Cursor order is asserted equal to `sweep_ids()` order for every sort/missing-only combination, and the first page of the table is asserted equal to the start of the cursor walk (`bin/verify.php`). Do not switch the cursor back to `ID`-only ordering, and do not hard-code `ID <` for descending sorts.


## D-034 — Verification is text-only; images are never read by an agent

**Status:** Active

**Decision:** An agent proves its work with `php -l`, ESLint, Stylelint, PHPCS, `bin/verify.php` and PHP one-off assertions (including `strpos` checks on rendered markup). It must not run a headless browser, take a screenshot, or `read` a `.png`/`.jpg`/`.webp`. Reading an image the *user* attaches in the conversation is allowed and expected — it is their input. An image the agent would generate itself (screenshot, headless render) is never created and never read. The user is the one who tests the real UI.

**Why:** One developer session reached ~550k input tokens with almost none of it spent on code. Measuring the session database showed 11 `read` calls that embedded screenshots as base64 — 2.3 MB, ~582k tokens, ~106% of the reported figure. The screenshots cost almost nothing to *take* (~2.7k tokens of command output); the cost is embedding them, because the data URI stays in the conversation and is re-sent with every later request. `shot.png` was read twice, which doubled it. No rule ever asked for screenshots.

**Consequence:** Visual/behavioural confidence comes from structural assertions, not pixels. `bin/verify.php` renders the generator page, all six settings tabs and the backup viewer and asserts ids, ordering and column counts (78 checks), which also catches regressions a screenshot only showed by eye. When a change is genuinely visual (spacing, colour, hover), say so plainly and leave it to the user instead of inventing a verification.

## D-035 — Parallel generation is a browser-side request pool

**Status:** Active (refines D-027)

**Decision:** The generator keeps up to `concurrency` (1–6, default 5) independent `POST /batch/generate` requests in flight. A small pool in `bulk-generator.js` (`pump()` / `launchChunk()` / `maybeFinish()` / `drainAndFinish()`) starts a worker only while a slot is free, so each request still carries its own 15 s budget and its own chunk of `batch_size` IDs. No request is made longer than it was before.

**Why:** A 50–100 image run took 3–5 minutes because the browser sent one chunk at a time and each vision call blocks for 2–5 s. Parallel independent requests cut that roughly 5× without the risks of a server-side `curl_multi` implementation (which would have to break `ProviderInterface` into a two-phase build/parse contract across eight providers and still could not be interrupted by the time budget).

**Consequence:** The browser limit, not the server, decides the ceiling: HTTP/1.1 opens ~6 connections per host, so `concurrency` is clamped to 6 and values above that only queue. Snapshot creation is claimed by the first request (`snapshotClaimed`) and must not be repeated per worker. A rate limit is a run-level condition: `BatchProcessor` reports `error_kind: 'rate_limit'` plus `retry_after`, `BatchController` returns `cooldown`, and the pool holds every slot until it expires instead of counting it towards the five-consecutive-failure guard. A `Retry-After` longer than `BatchProcessor::MAX_INLINE_RETRY_WAIT` (5 s) is never slept inside the request — it is handed back to the pool, because sleeping 30 s in a 15 s-budget request overshoots the cap and blocks every other slot. `beginRun()` restores the configured concurrency, because a single-row run forces 1 and must not leave the next bulk run sequential.

## D-036 — Rate limits are read from the HTTP status, not the message

**Status:** Active (fixes a dead retry path)

**Decision:** `AbstractProvider::post_json()` returns `status` and `retry_after` on every result, `generate_alt_text()` forwards both, and `AbstractProvider::is_rate_limited()` decides from the status first (falling back to the known provider wording). `BatchProcessor` retries with the `Retry-After` delay when the API sent one, and only retries transient failures (status 0 or 5xx, timeouts) — a 400 is never retried.

**Why:** The previous check was `strpos( $gen_result['error'], '429' )`, but every provider replaces `API error (429): …` with the API's own `error.message` ("quota exceeded", "rate limit reached", "Number of requests has exceeded"), none of which contains the code. The retry therefore never fired, so a rate limit became a permanent `error` row and could trip the five-failure guard.

**Consequence:** Never decide a retry from a human-readable message when the HTTP status is available. `Retry-After` is parsed as seconds or an HTTP date and capped at 120 s; a 429 without the header waits 5 s, a non-429 without it waits 0. `bin/test-rate-limit.php` drives the whole path with a stub provider and `bin/test-pool.mjs` / `bin/test-pool-edge.mjs` cover the pool algorithm.

## D-043 — Setup is visible on the generator, and the profile is persisted

**Status:** Active

**Decision:** Three additions to the generator screen and one fix to the settings screen.

1. **Setup summary card** below the header: the active provider (with a Ready/Missing-key pill), the prompt formula label, and the maximum alt-text length — each with a link to the settings tab that owns it (`&tab=providers` or `&tab=rules`). A new install lands on this screen, not in Settings, so the values that decide the output have to be visible here.
2. **First-run walkthrough** (`#beplus-quick-setup`): a fixed panel with three steps — provider configured, prompt formula chosen, at least one image with alt text — a progress bar and a "Step N of M" count. It renders server-side **only** when a step fails and the current user has not dismissed it; `POST /site/setup-dismissed` writes user meta `beplus_quick_setup_dismissed`. "Remind me later" hides it for this page view without writing.
3. **`auto_generate_on_upload` now defaults to `true`**, so a fresh install fills alt text without visiting settings. The upload hook is capped at `MAX_UPLOAD_PER_REQUEST` (5) images per request and takes **one** snapshot per request rather than one per file: a gallery import would otherwise run dozens of vision calls inside the upload request and leave dozens of backup files.
4. **The analysed profile is persisted.** `site_profile` travels as a JSON string in a hidden input, because `sanitize_settings()` blanks any non-scalar value — an array field was wiped on every save.

**Why:** The settings screen is not where a new user starts. Without a summary they generated with whatever default happened to ship, and only discovered the provider or formula later. The profile bug was concrete: analysing the site filled both textareas, saving stored the prompt, and the card still said "Not analysed" because `site_profile` had never been written — the analyse endpoint previews by design and nothing called `/site/apply`.

**Consequence:** `stored_profile()` now recovers a missing profile from the saved prompt by re-running the cached analysis, so an install that hit the bug heals itself instead of asking the user to analyse again. Keep that guard: it only fires when a generated prompt exists, so an install that never analysed still reports correctly. Do not "simplify" the profile field back into an array — the scalar guard will silently drop it. The walkthrough is per user on purpose: the next admin should still see the steps on an unfinished install.

## D-042 — The output budget is one setting, and the time budget is another

**Status:** Active (supersedes the "hard-coded 100" behaviour of the first three providers)

**Decision:** `SettingsRegistry::get_defaults()` holds `max_output_tokens` (5000) and a new `time_budget` (15, clamped 5–45). `batch_size` is clamped to **1–20**, not 1–50.

`AbstractProvider::max_output_tokens()` is now the single implementation: it reads the setting and clamps to 100–4000. `GeminiProvider` narrows the ceiling to 2000 (`min( 2000, parent::max_output_tokens() )`); `OpenAICompatibleProvider` and `AnthropicProvider` inherit the base; `BeplusFreeProvider` overrides with a pinned 300.

`BatchController` falls back to the saved `time_budget` instead of a literal 15, and `bulk-generator.js` sends `state.timeBudget`, read from the localized settings.

**Why:** The setting shipped in the first commit but was only ever read by `OpenAICompatibleProvider`. Gemini, OpenAI and Anthropic each hard-coded `100`, so raising *Max Output Tokens* on those providers changed nothing — and a model that reasons before answering spent the 100 tokens on hidden reasoning and returned an empty string, which reads as a broken setting rather than a wrong model. Separately, `batch_size` allowed 50 while a 15 s request completes 5–10 images at 1.5–3 s each: the surplus never ran, it just circled back through the queue, and the number implied control the plugin did not have.

**Consequence:** A user on their own key can now size the budget for a thinking model. The ceilings are not arbitrary: past 2000 a Gemini model spends the extra on reasoning that never reaches the answer, and a description needs ~60 tokens. Do not raise them to "fix" an empty reply — pick a non-thinking model instead. `BeplusFreeProvider` must keep its pinned 300: its credential is shared by every install (D-039), so its budget is not the user's to set. `time_budget` is the knob for slow hosts; keep it under `max_execution_time`. Every write path snapshots first, including `MediaLibraryIntegration::handle_auto_generate_on_upload()`, which used to be the one exception (D-004).

## D-041 — A model that cannot see the image is never allowed to write alt text

**Status:** Active

**Decision:** Two independent guards, both in `Providers\OpenAICompatibleProvider`:

1. **Before the request.** `Providers\ProviderCapabilities::supports_vision()` reads `GET {base}/models` once an hour and checks `capabilities.vision` (or OpenRouter's older `architecture.input_modalities`). When the gateway explicitly says `false`, the request is never sent and the result is `error_kind: 'no_vision'`. A gateway that publishes nothing yields **null — unknown**, not false, so an old gateway is not blocked.
2. **After the request.** `ProviderCapabilities::looks_like_refusal()` rejects an answer whose opening is a refusal ("I cannot see…", "Please provide the image…"), or that talks about itself ("as a text-based AI", "I don't have the ability to process"). A caption that merely quotes those words ("A sign reading I cannot see the exit") is kept: the phrase must open the reply, within 12 characters.

`error_kind: 'no_vision'` is a **run-level** condition. `BatchController` stops the chunk immediately, hands the untouched IDs back, and does not count it towards the five-failure guard; `bulk-generator.js` stops the run on the first one.

**Why:** On 2026-11-27 a run with `recursive/flint-v1.0:free` reported `success` and stored **"A photograph of a pair of sneakers."** for a photo of a desk. The model had answered "I cannot see the image you are referring to" — an HTTP 200 with text, which `clean_alt_text()` accepted and `RuleValidator` could not catch (no banned word, no filler prefix, correct length). The user prompt carries enough context (title, category, filename) for a blind model to fabricate something plausible, which makes this the worst kind of failure: wrong, silent, and marked as saved.

**Consequence:** Never store a model reply without checking it. Do not "fix" a refusal by retrying the same model — it cannot see. The bundled provider treats `no_vision` like an exhausted model and parks it for the day, moving to the next one, because its list mixes vision and text-only models. For a user-selected provider this is a hard stop: D-028 forbids silently substituting the model the user chose. When adding a provider or gateway, prefer one that publishes capabilities; the refusal check is a net for the rest, not a substitute.

## D-040 — Four prompt presets, and one of them is generated from the site

**Status:** Active (supersedes the preset half of D-031 and replaces the client-specific constants)

**Decision:** `Engine\Presets` is the single registry of prompt formulas. Four ship:

| id | For | System prompt | Banned terms |
| --- | --- | --- | --- |
| `general` (default) | any website | describes for a screen-reader user, no commerce wording | none |
| `ecommerce` | product photography | product type, distinguishing attributes, detail shots | authenticity claims (`authentic`, `official`, `licensed`, `genuine`, `counterfeit`, `replica`, `fake`) |
| `site_brand` | this install | generated by `Engine\SiteProfile` from the site itself | derived: the authenticity list only when the site looks like a shop |
| `custom` | anyone | user-supplied | user-supplied |

`PromptBuilder` reads its formula from the registry; it no longer holds a prompt string of its own. `RuleValidator::get_prohibited_words()` asks the preset for its list, so the per-provider ban is a property of the preset rather than a global constant.

`Engine\SiteProfile::analyze()` reads the install — site name, tagline, language, WooCommerce presence, taxonomy names, and the **titles** of recent products/pages/posts — and classifies it as `shop`, `blog`, `brochure` or `site`. It never reads `post_content`, builder data or rendered markup, so the analysis is a handful of indexed queries and cannot leak page copy into a prompt (D-023). It is cached in a transient for an hour and costs no API call, which matters because the free tier is the scarce resource.

`POST /site/analyze` returns the profile and the prompt it would produce **without writing anything**, so the user can read and edit it; `POST /site/apply` is the explicit save. Both are admin-only.

**Why:** The plugin is distributed on WordPress.org, so no formula may assume what a site sells. The previous code had one hard-coded e-commerce prompt (wrong for a blog) plus a global prohibited list lifted from a single client shop — that list rewrote copy on every install, and the validator replaced banned words with `retro kit`, vocabulary that exists on exactly one kind of store.

**Consequence:** A general site now bans nothing, which is correct: "official" is a normal word unless a shop is implying a licence it does not have. Do not restore a global ban list, and do not restore word *replacement* — removal plus tidying is the only site-neutral behaviour. `is_fragment()` treats a result of fewer than two words as empty so the caller reports an error instead of saving "A" (D-032).

Changing the default preset to `general` matters for upgrades: an install that stored `ecommerce` keeps `ecommerce` (the formula it was already using), and a stored `vintage` is migrated to `ecommerce` in `Plugin::migrate_legacy_settings()`. Do not migrate `ecommerce` to `general` — that would silently change the wording of every existing install's output.

Adding a preset means adding an entry to `Presets::all()` and, if it owns a prompt, either a method there or a saved field like `site_system_prompt`. The `beplus_alt_text.presets` filter exists for third parties.

## D-039 — The bundled free provider hides the vendor and pins the model

**Status:** Active (temporary — see "Consequence" for the exit plan)

**Decision:** `Providers\BeplusFreeProvider` (`id: beplus_free`) is the default provider. It is an `OpenAICompatibleProvider` pointed at a restricted Beplus gateway, and it holds a **failover list of models** in `BeplusFreeProvider::models()`. `generate_alt_text()` walks that list and returns the first model that answers, so one exhausted or unavailable model does not fail a run.

`Providers\QuotaState` parks a model that reports a quota/limit error in the option `beplus_free_quota` until the next midnight in `America/Los_Angeles`, keyed by `BeplusFreeProvider::slot( $model )`. A parked model drops out of `available_models()` and is not retried for the rest of the day; when every model is parked, `POST /batch/generate` refuses the chunk before encoding a single image and returns `error_kind: 'quota'`.

Everything the user can see is brand-neutral: the card is titled "Beplus Vision (Free)", the picker shows one "automatic" entry rather than the nine upstream ids, no key field is rendered, and error text is scrubbed (`scrub_error()`) so neither the vendor, the model id nor the gateway host reaches a toast or the table. The error log still records the real text, because that is admin-only and is what makes a failure diagnosable.

The model list, the output budget (300) and the base URL are **fixed in code**. `get_model()`, `max_output_tokens()`, `allows_budget_growth()` and `get_base_url()` all ignore settings, and `sanitize_settings()` unsets `beplus_free_model` / `_base_url`, so a crafted `options.php` POST cannot move this provider onto a different model, a longer completion or another host.

**Why:** The plugin must generate alt text on a fresh install with no account. A separate id keeps the bundled allowance independent of the user's own provider keys, so saving a personal key does not overwrite the shared credential, and the shared credential is not exposed as an editable field. A list rather than a single model exists because the upstream free tier limits **per model**: when one runs dry the next is usually still usable.

**Consequence — this is a stopgap.** The gateway host and the credential still appear in `src/Providers/BeplusFreeProvider.php`; hiding the transport from someone reading the source is impossible, so the guarantee is "no vendor name in the UI", not "the vendor is secret". The allowance is shared by every install, and the parked state is per-site, so a site that spends a model costs every other site one wasted request before they discover it. Only a small number of the listed models are vision-capable at any moment, and upstream availability changes without notice — that is exactly why the failover list exists.

When Beplus' own gateway is ready, replace `BASE_URL` and the model list; delete the credential if the gateway then authenticates by site token. Do not remove the pieces that are correct regardless: pinned model list, pinned output budget, key never in the HTML, `stream: false` on every request, and `error_kind: 'quota'` being a run-level condition.

Also part of this change, and permanent:

- API keys are no longer rendered into the settings HTML. `type="password"` hides a value only on screen; the `value` attribute shipped the secret to anyone who opened the page source. `render_key_input()` leaves the field empty with a "key saved" placeholder, and an empty submission means "keep the stored key".
- Gemini calls send the credential in the `x-goog-api-key` header instead of the `?key=` query parameter, so it cannot leak into a proxy or access log.
- `OpenAICompatibleProvider` sends `stream: false` explicitly. The Beplus gateway streams by default, which returns SSE and breaks JSON decoding when the flag is absent.

## D-038 — Model lists are bundled, not discovered at render time

**Status:** Active (supersedes the discovery behaviour of D-009)

**Decision:** `Providers\ModelCatalog` holds the model ids the settings screen offers, as `provider => (model_id => label)`. Every model dropdown is rendered server-side from that list. The Providers tab makes **no** outbound request, has no `Reload Models` button, and the settings bundle no longer calls `REST\ModelController`. The saved model is appended to the list when it is missing, so a hand-typed id survives a save. `custom` has no list at all: its endpoint belongs to the user, so that card is manual entry only. `REST\ModelController` remains, but only as release tooling that reports what a gateway currently exposes with `is_vision_model()` applied.

**Why:** Runtime discovery made the dropdown depend on the moment the page loaded: an expired key, a 429, a transient timeout, or a key not yet saved each produced a different list, and the UI had to carry a spinner, a "Reload" affordance and a manual fallback for every provider. The list also had to be re-fetched before the first save, which meant the settings page could not be rendered without network access. A curated static list is identical on every install, can be reviewed in a diff, and lets the release decide which models are offered.

**Consequence:** Only vision-capable chat models may be added: a text-only or image-generation model fails the generation with `invalid_media`, and five such failures in a row abort a run (D-032). `bin/verify.php` asserts that no catalogue id matches the banned families (`embedding`, `-image`, `codex`, `coder`, `reasoner`, `thinking`, `tts`, `dall-e`, `imagen`, `veo`, `lyria`, `sora`). Refreshing the list is a release step: call `POST /models` for the provider, filter the ids already applied by `is_vision_model()`, update `ModelCatalog::all()`, and bump the plugin version. Do not reintroduce a discovery request on page load, and do not delete the manual-entry path — it is how a model released between two plugin versions is still usable. The catalogue is filterable through `beplus_alt_text.model_catalog`.

## D-037 — SVG and AVIF are converted or skipped, never sent raw

**Status:** Active

**Decision:** `Engine\ImageEncoder` gates every attachment against `VISION_MIME_TYPES` (`image/png`, `image/jpeg`, `image/webp`, `image/gif`). Anything else goes through `convert_unsupported()` before a request is built: AVIF/HEIC and other raster formats are decoded with GD (then Imagick) and re-encoded as JPEG (opaque) or PNG (has alpha), downscaled to 768 px; SVG is rasterised with Imagick when present. When it is not, `svg_description()` reads the **whole document** — `<title>`, `<desc>`, `<text>`/`<tspan>`/`<textPath>`, `aria-label`/`aria-labelledby`, Illustrator/Inkscape `<metadata>` (`dc:title`, `dc:description`, `dc:subject`), human words from `id`/`class`, shape kinds, plain colour names and orientation — and that becomes the alt text with no API call. A format that cannot be converted *and* has nothing readable returns `error_kind: 'unsupported'`, which is **not** counted towards the five-consecutive-failure guard.

**Why:** `wp_attachment_is_image()` returns true for `image/svg+xml` and `image/avif`, so both were offered in the media browser and sent as `data:image/svg+xml;base64,…`. OpenAI, Gemini and Anthropic all reject those MIME types with `{"code":"invalid_media"}` ("An image or video URL did not return that kind of media"). Base64 does not help: the problem is the format, not the transport. Reading only `<title>`/`<desc>`/`<text>` left every icon that has none of them with a hard error on hosts without Imagick, which is most shared hosting.

**Consequence:** A converted payload exists only in memory, so `encode_attachment()` returns an empty `url` for it and the providers must use `data_uri` — that is already how the `send_as_base64` / local-host branch works. A structural description ("blue rectangular vector graphic, square format") is a last resort and only appears when the author left no words at all. Do not remove the gate to "let the API decide": one unsupported file used to abort a whole run after five failures. `bin/test-unsupported-formats.php` covers the matrix and creates its own throwaway attachments, and `bin/verify.php` asserts the whitelist plus every SVG parsing surface.
