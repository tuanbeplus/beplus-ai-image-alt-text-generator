# Roadmap

Planning guidance only — not release commitments. Nothing here is a known bug;
open work is tracked in [`TODO.md`](TODO.md). Architecture contracts live in
[`DECISIONS.md`](DECISIONS.md) — read them before planning in those areas.

## Where the project stands (2026-11-17)

Shipped and functional on the local site:

- Multi-provider Vision AI: Google Gemini, OpenAI, Anthropic.
- Dynamic model discovery (API key → WordPress Native Connectors → static fallback).
- Context enrichment for WooCommerce products, product categories, pages and media.
- Prompt presets (Vintage Football Shop, general e-commerce, custom) plus brand-rule
  validation (prohibited terms, approved vocabulary, length limits).
- Bulk generator with scope filters, review mode, direct apply, pause/resume/cancel,
  progress + ETA.
- JSON backup snapshots and 1-click rollback.
- Media Library column + quick generate; product editor metabox.
- Settings: General, API Providers, Rules & Presets, Backups & Rollback, Docs.

## Next candidates (rough priority order)

1. **Verified end-to-end run on the real catalog.** Run a 20–50 image batch against
   the live Vintage Football Shop data, confirm `_wp_attachment_image_alt` integrity
   and that product/category templates render the new `alt` attributes. This is the
   Phase 4 acceptance test and currently only smoke-tested on local sample data.
2. **Resumable batch state.** Pause/resume works in-memory; a page reload loses the
   queue. Persisting progress in a transient/user option would let a 13k-image run
   survive navigation and timeouts.
3. **CSV export.** Export `attachment_id, context, old_alt, new_alt, flags, status`
   after a run for client reporting.
4. **Rollback of a single image from the UI.** Backups store per-ID values, but the
   UI only restores a whole snapshot.
5. **WP.org submission packaging.** Trim `.distignore`, add screenshots, verify
   `readme.txt` tags/description against review guidelines, run Plugin Check.
6. **Automated coverage.** PHPUnit for `RuleValidator`, `PromptBuilder`,
   `Scanner::scan` and `SettingsRegistry::sanitize_settings`; a REST smoke test for
   scan → process (mocked provider) → apply.
7. **OpenAI/Anthropic model discovery.** OpenAI is discovered; Anthropic is a static
   list because its models endpoint is not public.
8. **Per-provider prompt overrides.** Today the preset applies to all providers; a
   provider-specific override is a plausible future setting.
9. **WP-Cron / Action Scheduler integration.** Optional unattended generation for new
   uploads in large catalogs instead of the synchronous `add_attachment` hook.
10. **Multisite-aware uninstall and backups.** Backups are per-site uploads today.
