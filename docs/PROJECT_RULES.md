# Project Rules

Normative constraints for this repository. **Workflow and commands** live in
[`CONTRIBUTING.md`](CONTRIBUTING.md); session rules and environment traps live in
root [`AGENTS.md`](../AGENTS.md).

## Source of truth

- Root `AGENTS.md` is authoritative. Its §3 rolling summary is capped at 8 one-line
  entries; drop the oldest when adding one. There is no task log — the *why* of a
  change belongs in `docs/DECISIONS.md`, the detail in the code and its docblocks.
- If `AGENTS.md`, a `docs/*` file and a skill disagree, `AGENTS.md` wins; fix the
  loser in the same change.
- Never revert, reformat, or delete work in a dirty tree unless explicitly asked.

## Source and build

- **Never hand-edit compiled output**: `admin/js/admin-settings.js`,
  `admin/js/bulk-generator.js`, `admin/css/admin.css`, `*.asset.php`.
- Edit the matching source under `admin/js/src/`, `admin/scss/`.
- `npm run dev` (watcher) is the development path; `npm run build` (production) is a
  release step run **only when the user asks**.
- Do not commit `node_modules`, `vendor`, or source maps.

## Data contracts

- Alt text lives **only** in `_wp_attachment_image_alt`. No parallel meta keys.
- Settings live in the single option `beplus_ai_image_alt_text_generator_settings`.
- `sanitize_settings()` must stay **merge-based**: start from stored + defaults and
  overwrite only submitted keys. Saving one tab must never erase another tab.
- Every generation run creates a backup snapshot on its first chunk
  (`Storage\BackupManager::create_snapshot()`). There is no dry-run mode.
- Rollback restores exactly the values recorded in the snapshot; do not "improve"
  values during restore.

## AI provider contracts

- API keys are server-side only; never localize them to JS, logs, or HTML.
- Rules for generation live in `Engine\PromptBuilder` and are enforced again in
  `Engine\RuleValidator`. A provider must never bypass the validator.
- Gemini takes system rules via `systemInstruction`; OpenAI/Anthropic take them via
  their system/role fields. Keep the distinction.
- Model identifiers are user-editable strings. Never validate them against a
  hard-coded list before calling the API.
- `Engine\ImageEncoder` must support both public URL and Base64 (Base64 is required
  for localhost / password-protected staging).

## Media browser contracts

- The table is a paginated Media Library browser (`Engine\MediaQuery`). There is no
  scope select and no library-wide ID list; do not reintroduce one (D-031).
- Every page must stay bounded: one ID query, one hydrate query, and the batched
  `ContextEnricher::bulk_hints()` lookup. Never call `ContextEnricher::enrich()` per
  table row — it costs ~6 queries per image.
- Page size is clamped to 1–500 (`MediaQuery::MAX_PER_PAGE`) and defaults to the
  `images_per_page` setting.
- Search, sort and the missing-only filter must be sanitized in `MediaQuery::filters()`
  and applied in SQL via `$wpdb->prepare`; `orderby` is a whitelist (`title`|`date`).
- Generation sweeps IDs with a **keyset** cursor (`MediaQuery::ids()`) over the same column
  the table sorts by, with `ID` as the tiebreaker, never with `OFFSET`. The run must follow
  the visible order and stay stable while rows drop out of the filter. When the sort is
  DESC the column comparison flips but the `ID` comparison stays `>`.

## Security and quality

- Check capability (`manage_options`) on every admin / REST mutation path.
- Verify nonces on form and REST mutations (`wp_rest` for REST).
- Sanitize on input, escape on output (HTML, URL, attribute, JS contexts). Batch
  results rendered in JS must go through the `esc()` helper.
- State limitations honestly — no test or tool unavailable is a report, not a guess.
- **Verify with text only.** UI claims are proved by rendering markup and asserting with
  `strpos`/counts, plus `php -l`, ESLint, Stylelint and PHPCS. Never take a screenshot: an
  image is base64 in the request and is re-sent on every later turn. The user tests the real
  interface.
- **Only the user's images may be read.** An image the user attaches in the conversation is
  their input — reading it is allowed and expected. An image the agent would produce itself
  (screenshot, headless render, generated PNG) is never created and never read.

## Compatibility

- PHP **7.4+**, WordPress **6.0+**.
- WooCommerce is a **soft dependency**: product/category context enrichment must
  degrade gracefully when WooCommerce is inactive (the table and the prompts still work).
- Guard WooCommerce functions with `function_exists` / `class_exists`.
- Keep hook names centralized in `src/Core/HookManager.php`.
- Do not use PHP 8-only syntax (`match`, `str_contains`, named arguments, enums).
- Multibyte string functions need a fallback (`mb_*` guarded by `function_exists`).

## WordPress.org readiness

- `readme.txt` follows the WP.org format; keep the stable tag and changelog in sync
  with the plugin header version.
- `.distignore` must exclude `node_modules`, `vendor`, `docs`, agent folders, sources
  and dev tooling.
- No bundled libraries without GPL-compatible licensing.
- All user-facing strings use the `beplus-ai-image-alt-text-generator` text domain.

## Explicitly rejected — do not "fix" these

| Do not | Why |
| --- | --- |
| Add client-side tab switching that calls `preventDefault()` | Broke settings navigation (2026-11-17). Tabs are URL-driven. |
| Reintroduce a scope select, a scan step or a persisted scan state | Replaced by the paginated media browser; the old row building cost ~6 queries per image (D-031). |
| Localize the whole settings array to JS | Leaked API keys. Only non-sensitive values may be localized. |
| Reset settings from `get_defaults()` on every save | Wiped other tabs (2026-11-17). Use merge-based sanitization. |
| Require `vendor/` at runtime | WordPress.org builds exclude it; the manual PSR-4 fallback must keep working. |
| Ship a hard-coded Gemini model list as the only option | Google retires models; discovery + free-text entry are required. |
| Hard-code one client's brand rules into provider or validator code | The plugin ships on WordPress.org; rules belong to a preset (D-040). |
| Reintroduce a dry-run / `mode` parameter | The flow is scan → generate only (D-005). |
| Build media SQL from raw request arrays | Filters are sanitized in `MediaQuery::filters()`; `orderby` is a whitelist and values are bound with `$wpdb->prepare`. |
