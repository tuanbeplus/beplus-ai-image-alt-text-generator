# TODO

## Open correctness issues

_None open as of 2026-11-20._ New findings are added here only after they are
reproduced (bootstrap script / REST call / DB query), not from reading code alone.

## Open quality work

- [ ] The request pool (D-035) runs `concurrency` requests from one tab. A
      server-side `Requests::request_multiple()` implementation would remove the
      browser connection ceiling (~6 per host) and multiply provider-limit
      headroom, but it needs a two-phase `ProviderInterface` (build / parse) across
      eight providers. Not started; the browser pool already covers 50–100 image
      runs in minutes.
- [ ] `bin/test-pool.mjs` and `bin/test-pool-edge.mjs` are standalone Node scripts,
      not part of any runner. Wire them into a single `npm test` entry.
- [ ] Page jumps still use SQL `OFFSET`. Fine at 500 rows/page, but on libraries above
      ~100k images a search filter plus a deep page can be slow. A keyset page mode
      (`after_id` + `before_id`) would remove it; the cursor API already proves the pattern.
- [ ] The media browser cannot filter to "images actually used on the site". Removing the
      scopes means unused uploads are listed too; a read-only "unused" marker would help
      large libraries without bringing the old scope machinery back.
- [ ] Search matches attachment title, file name, featured-image post title and parent
      title. Builder-stored references (Elementor/ACF JSON) are not searched.

- [ ] Cleared the PHPCS blocker: `composer install` + `composer run lint` now work, and
      `bin/` is excluded in `phpcs.xml`. **131 errors / 173 warnings remain in 44 files,
      all pre-existing** (mostly missing docblocks and short ternaries); 171 are
      auto-fixable with `composer run lint:fix`. Run it in a dedicated pass so the diff
      stays reviewable. New files must be clean.
- [ ] Add automated coverage: PHPUnit for `RuleValidator`, `PromptBuilder`,
      `MediaQuery` (paging/filters/cursor), `SettingsRegistry::sanitize_settings`; a REST
      smoke test for `media/query → generate (mocked provider)`.
- [ ] Optional: let the user set the request time budget. It is fixed at 15 s in
      `bulk-generator.js` (server cap 45 s); slow hosts may want a number they can lower.
      The parallel pool (D-035) is configurable instead, which is the more useful knob.
- [ ] Bulk "Generate All" over a filtered set of 5 000+ images still takes hours (browser
      time-boxing, D-027). Concurrent requests (D-035) help request latency; the
      remaining cost is provider throughput.
- [ ] CSV export of a completed run.
- [ ] Per-image rollback from the Backups UI.
- [ ] WordPress.org Plugin Check pass and screenshot set. First real scan (2026-11-25)
      reported 57 errors / 82 warnings, but it scanned the source tree rather than the
      release zip: 51 of those are in `bin/`, agent docs and config files that
      `.distignore` excludes. Fixed in the same pass: 13 missing `translators:` comments,
      `unlink()` → `wp_delete_file()` (5), `rmdir()`/`rename()` suppressed with a reason,
      `DynamicHooknameFound` (18) and the false-positive DB notices suppressed inline,
      `Tested up to: 7.1`, 5 readme tags, and `*.md` added to `.distignore` so a local
      report can never ship. **The remaining actionable item is the `DirectIntegration`
      warning (23 hits):** Plugin Check recommends `wp_ai_client_prompt()` (WP 7.0+), which
      cannot replace direct calls while `Requires at least: 6.0`. Either document the
      choice in readme or add a ninth provider backed by the WP AI Client.
- [ ] `bin/build-zip.sh` builds the distribution zip from `.distignore` (version read
      from the plugin header). Run `npm run build` first; the script does not build.

## Known environment notes (NOT plugin bugs)

- The Local site's MySQL socket path is machine-specific; see `AGENTS.md` §2.5.
  A wrong socket looks like "Error establishing a database connection".
- `npm run dev` (watcher) rewrites compiled assets as development builds. If the
  committed `admin/*` bundles look unminified, run `npm run build` before release.
- The WordPress AI Client provider class (`\WordPress\GoogleAiProvider\…`) is only
  present when the site has Native Connectors configured; otherwise Gemini model
  discovery uses the direct API or the static fallback.

## Completed recently

### 2026-11-20

- [x] **Five failures in a row stop the run.** Enforced server-side (`stopped: true`) and
      client-side; a success resets the streak, and the check runs per chunk, not per image.
- [x] **Honest run results.** A failed image is `status: error` (missing key, empty text after
      rules, failed meta write); the monitor shows Succeeded/Errors, the bar turns orange/red,
      and the final message is a real summary. A config error stops the whole run before any
      request is sent. D-032.

- [x] **Run monitor + error toasts.** Progress bar restored with done/remaining/speed/ETA/error
      counters; generation errors show as persistent top-right toasts instead of `alert()`.
- [x] **Backups: view a snapshot.** `POST /backups/read` + a "View file" button per row.
- [x] **`vintage` preset removed.** Default and only non-custom preset is `ecommerce`;
      stored `vintage` values are migrated on boot.
- [x] **SCSS split.** `admin.scss` is now an entry importing four partials.

- [x] **Scan replaced by a paginated AJAX media browser.** `/media/query` (page, search,
      missing-only, name/date sort, 25–500 per page), `/media/ids` (ID cursor for
      Generate All), `/media/snapshot`, `/media/clear-alt`. New `Engine\MediaQuery` and
      `ContextEnricher::bulk_hints()`; `Scanner`, `ContentDiscovery`, `AttachmentResolver`
      and `ScanController` deleted. Page cost is 6–12 queries regardless of library size.
      See D-031.

### 2026-11-19

- [x] **Browser-only generation with time-boxed chunks and resume.** The WP-CLI runner,
      `RunLock`, `/cli/*` routes, the `cli_binary` setting and `src/CLI/` were all removed.
      `POST /batch/generate` now takes `time_budget` (default 15 s, max 45 s, always at least
      one image) and returns `remaining`, which the browser re-queues at the front of its
      25-ID chunk queue. The persisted scan state powers a **Continue generation (N)** button
      after a reload. See D-027.
- [x] **WP-Cron queue removed.** `BackgroundQueue`, `QueueController` and the
      `beplus_alt_text_background_tick` cron hook are gone; `Plugin::boot()` cleans the legacy
      option/transient once. The intermediate detached WP-CLI runner built on top of this was
      removed the same day (D-024 and D-026 are superseded).

### 2026-11-18

- [x] **Scan state survives reloads.** Scan config, stats, IDs and row statuses are saved
      per user; the table is rebuilt on load through `/scan/rows`, so no re-scan.
- [x] **Command Code + Custom providers.** Command Code (commandcode.ai, OpenAI-compatible,
      `https://api.commandcode.ai/provider/v1`) and a user-defined OpenAI-compatible
      provider (base URL + key + model) with model discovery and connection tests.
- [x] **Generator simplified: scan → generate.** The dry-run/direct switch is gone. The
      results table has a `#` column, per-row checkbox, row **Generate**, and
      **Generate Selected** / **Generate All** in the card header. `POST /batch/generate`
      always persists and snapshots on the first chunk.
- [x] **“Advanced Settings” target scope.** Pick any public post types and taxonomies;
      the scanner collects featured images, attached media and term thumbnails (plus
      product galleries when `product` is ticked).
- [x] **Filter bar layout.** Replaced the single cramped row with a labelled 3-column
      grid that collapses to one column below 900px; added a bordered advanced panel.

### 2026-11-17

- [x] **Settings persistence fixed.** Merge-based `sanitize_settings()`; saving one tab
      no longer wipes API keys/models defined on another tab. Tab navigation restored
      to standard URLs (removed the `preventDefault()` hijack).
- [x] **Duplicate settings nav removed.** The settings page rendered two tab bars after
      the tab refactor.
- [x] **Gemini system prompt.** Rules now travel in `systemInstruction`; previously the
      whole brand-rule block was dropped for Gemini.
- [x] **Scanner accuracy + performance.** Single-pass chunked scan; statistics are
      correct above 10 000 images; non-image / deleted IDs are filtered out.
- [x] **Rollback safety for quick generate.** Media Library and product metabox buttons
      now send `is_first_batch` + `all_target_ids`, so a snapshot is created.
- [x] **`MetaWriter` unchanged-value bug.** `update_post_meta()` returns `false` when the
      value is identical; that is now treated as success.
- [x] **API key leak removed.** Localized JS payload carries only non-sensitive values.
- [x] **Per-page asset loading.** Settings vs generator scripts are no longer loaded
      everywhere.
- [x] **Review table escaping.** Row HTML is escaped before insertion.
- [x] **Uninstall cleanup.** Backup files/directory are removed when the
      "delete data on uninstall" option is enabled.
- [x] **mbstring fallback** in `RuleValidator` for hosts without the extension.
- [x] **Anthropic model picker** converted to the dropdown + reload + manual-entry UI.
- [x] **Dynamic model discovery** shipped (`REST\ModelController`).
