# Project Rules

Normative constraints for this repository. **Workflow and commands** live in
[`CONTRIBUTING.md`](CONTRIBUTING.md); session rules and environment traps live in
root [`AGENTS.md`](../AGENTS.md); the append-only task log lives in [`TASK_LOG.md`](TASK_LOG.md).

## Source of truth

- Root `AGENTS.md` is authoritative. Its §4 rolling summary may drop the oldest
  line; entries archived in `TASK_LOG.md` are append-only — never rewrite or
  remove a past entry.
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

## Scanner contracts

- `Scanner::SCOPES` is the authoritative scope list; the UI `<select>` must match it.
- The `advanced` scope only accepts slugs from `get_scannable_post_types()` /
  `get_scannable_taxonomies()`; sanitize with `sanitize_key()` and bind with `%s`.
- Every returned ID must be re-validated against `wp_posts` (`attachment` + `image/*`)
  so stale meta never enters the batch.

## Security and quality

- Check capability (`manage_options`) on every admin / REST mutation path.
- Verify nonces on form and REST mutations (`wp_rest` for REST).
- Sanitize on input, escape on output (HTML, URL, attribute, JS contexts). Batch
  results rendered in JS must go through the `esc()` helper.
- State limitations honestly — no test or tool unavailable is a report, not a guess.

## Compatibility

- PHP **7.4+**, WordPress **6.0+**.
- WooCommerce is a **soft dependency**: context enrichment, category scanning and
  the product metabox must degrade gracefully when WooCommerce is inactive.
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
| Localize the whole settings array to JS | Leaked API keys. Only non-sensitive values may be localized. |
| Reset settings from `get_defaults()` on every save | Wiped other tabs (2026-11-17). Use merge-based sanitization. |
| Require `vendor/` at runtime | WordPress.org builds exclude it; the manual PSR-4 fallback must keep working. |
| Ship a hard-coded Gemini model list as the only option | Google retires models; discovery + free-text entry are required. |
| Hard-code Vintage Football rules into provider code | They are a preset; the plugin must work for general stores. |
| Reintroduce a dry-run / `mode` parameter | The flow is scan → generate only (D-005). |
| Build the Advanced scope SQL from raw request arrays | Slugs must be sanitized and whitelisted against the scanner lists. |
