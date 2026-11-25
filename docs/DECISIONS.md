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

**Consequence:** A missing key is a hard error, not a quiet downgrade. The bundled Gemini key keeps a fresh install working because Gemini is the default `active_provider`. Do not reintroduce an automatic fallback; if a fallback is ever wanted it must be explicit in the UI and in the response.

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
