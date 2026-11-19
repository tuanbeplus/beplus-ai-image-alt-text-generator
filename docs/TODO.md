# TODO

## Open correctness issues

_None open as of 2026-11-19._ New findings are added here only after they are
reproduced (bootstrap script / REST call / DB query), not from reading code alone.

## Open quality work

- [ ] Discovery reads builder meta with leading-wildcard `LIKE` queries. Correct but slow
      on very large `postmeta` tables; consider a dedicated index or row-count budget later.
- [ ] Offloaded or renamed uploads (CDN rewrite without `_wp_attached_file` parity) may not
      resolve. They are counted as unresolved URLs, not silently dropped.
- [ ] Builder-baked `alt=""` inside saved markup is reported, not rewritten (see D-023).
      A future read-only report could list those files/templates.
- [ ] Loopback-blocked hosts cannot run the rendered-HTML pass. A warning is shown and DB
      discovery still runs; the remaining work is detecting the block earlier in the UI
      setting flow.

- [ ] Run PHPCS/WPCS in a reproducible environment (`vendor/` must be installed via
      `composer install`; the plugin itself never requires it at runtime).
- [ ] Add automated coverage: PHPUnit for `RuleValidator`, `PromptBuilder`,
      `Scanner::scan`, `SettingsRegistry::sanitize_settings`; a REST smoke test for
      `scan → generate (mocked provider)`.
- [ ] Optional: let the user set the request time budget. It is fixed at 15 s in
      `bulk-generator.js` (server cap 45 s); slow hosts may want a number they can lower.
- [ ] CSV export of a completed run.
- [ ] Per-image rollback from the Backups UI.
- [ ] WordPress.org Plugin Check pass and screenshot set.

## Known environment notes (NOT plugin bugs)

- The Local site's MySQL socket path is machine-specific; see `AGENTS.md` §3.5.
  A wrong socket looks like "Error establishing a database connection".
- `npm run dev` (watcher) rewrites compiled assets as development builds. If the
  committed `admin/*` bundles look unminified, run `npm run build` before release.
- The WordPress AI Client provider class (`\WordPress\GoogleAiProvider\…`) is only
  present when the site has Native Connectors configured; otherwise Gemini model
  discovery uses the direct API or the static fallback.

## Completed recently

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
