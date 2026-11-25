---
name: baiaat-ai-contracts
description: Contracts for AI providers, prompts, brand rules, model discovery and batch safety in Beplus AI Image Alt Text Generator. Use when changing Gemini/OpenAI/Anthropic providers, prompt presets, prohibited-word handling, model selection, or write/backup behaviour.
---

# AI contracts

## Providers

`Providers\ProviderInterface` requires:

```php
get_id(): string
get_name(): string
get_models(): array          // reference list only, not a validation gate
get_default_model(): string
is_configured(): bool
test_connection(): array     // ['success' => bool, 'message' => string]
generate_alt_text( array $image_data, array $context, array $options = array() ): array
                             // ['success' => bool, 'alt_text' => string, 'error' => ?string]
```

`AbstractProvider` supplies `get_api_key()`, `get_model()`, `post_json()` and
`clean_alt_text()`. Reuse them instead of new HTTP code.

### Image payload

`Engine\ImageEncoder::encode_attachment()` returns:

```php
[
  'success' => bool,
  'url' => string,
  'mime_type' => string,
  'base64_clean' => string,   // raw base64, for Gemini/Anthropic inlineData
  'data_uri' => string,       // data:image/...;base64,..., for OpenAI fallback
  'filename' => string,
]
```

- Gemini and Anthropic always use `base64_clean`.
- OpenAI uses `url` unless `send_as_base64` is enabled or the URL is local.
- Prefer the `medium_large` intermediate (768px), then `large`, then the original file. The returned URL must match the file that was encoded.
- Only `VISION_MIME_TYPES` (png/jpeg/webp/gif) may reach a provider (D-037). AVIF and other
  raster formats are converted to JPEG/PNG in memory first; SVG is rasterised with Imagick
  when present, else `svg_description()` reads the whole document (`<title>`, `<desc>`,
  `<text>`/`<tspan>`, ARIA labels, `<metadata>` dc:*, `id`/`class` words, shapes, colour
  names, orientation) and writes that as the alt text with no API call. A converted payload
  returns an **empty `url`** — use `data_uri`. Only a file with nothing readable at all
  returns `error_kind: 'unsupported'`, which must not count as a provider failure.

### System rules

- `PromptBuilder::build_system_prompt()` → rules.
- `PromptBuilder::build_user_prompt()` → context.
- Gemini: put the system prompt in the request body as `systemInstruction.parts[0].text`.
- OpenAI: `messages[0]` with `role: system`; Anthropic: the `system` top-level field.
- Never concatenate both prompts into a single user message.

## Presets and prohibited terms

Presets are `ecommerce` (default) and `custom`. There is **no** `vintage` preset any more;
`SettingsRegistry::sanitize_settings()` rejects it and `Plugin::migrate_legacy_settings()`
rewrites a stored value to `ecommerce`.

Prohibited terms (auto-sanitised and flagged, enforced for every preset):
`authentic`, `official`, `original vintage`, `licensed`, `genuine`, `counterfeit`,
`replica`, `fake`, plus anything the user adds in `custom_prohibited_words`.

Length: 70–130 characters optimal; hard cap from the `max_length` setting (default 130,
clamped 50–250). Redundant prefixes (`Image of`, `Photo of`, `Picture showing`) are removed.

`Engine\RuleValidator::validate()` must run for **every** provider. Do not bypass it.

## Model selection

- Stored value is a free-text model id (setting `<provider>_model`).
- `AbstractProvider::get_model()` returns the stored string when non-empty; never
  reject it because it is missing from `get_models()`.
- The dropdown is rendered server-side from `Providers\ModelCatalog` (D-038). The
  settings page makes **no** discovery request, and there is no Reload button. To
  offer a new model, edit the catalogue and bump the plugin version.
- Only vision-capable chat models may enter the catalogue. Image-generation
  (`-image`, `nano-banana`, `imagen`, `veo`, `lyria`, `sora`), retrieval
  (`embedding`, `aqa`), audio (`whisper`, `tts`) and code/reasoner families
  (`codex`, `coder`, `reasoner`, `thinking`) are excluded: they fail every
  generation and five failures in a row abort a run (D-032). `bin/verify.php`
  enforces this.
- Manual entry stays on every card, and a saved id missing from the catalogue is
  appended to the dropdown (`ModelCatalog::for_provider()`), never dropped.
- `custom` has no bundled list — its endpoint is user-supplied.
- `REST\ModelController` is release tooling only: `POST /models` reports what a
  gateway currently exposes with `is_vision_model()` applied. Its Gemini fallback
  reads the same catalogue, so tooling and UI cannot disagree.
- The API also accepts ids with a `models/` prefix; strip it before building URLs.
- `ProviderRegistry::get_active_provider()` returns the **saved** provider only. Never
  add a "first configured provider" fallback: a missing key must surface as an error
  (and as the "Missing API Key" pill / tab warning), not as a quiet downgrade to the
  bundled Gemini key (D-028).
- The Providers tab is a two-column layout: `.beplus-providers-toc` (sticky sidebar,
  one link per card) and `.beplus-providers-cards`. Card order and TOC order must
  stay identical, `Custom Provider` is always card 2, and the active provider carries
  `<span class="beplus-active-badge">` after its status pill. `bin/verify.php`
  asserts all of it.

## Batch safety

- Scanning is the only preview step; generation always persists (no `mode` parameter).
- Every run creates a snapshot before its first write. The browser sends
  `is_first_batch` + `all_target_ids` on the first chunk of a row / selected / all run.
- Quick-generate buttons (Media Library column, media modal, attachment edit screen) must send the same fields.
- `Storage\MetaWriter::update_alt_text()` is the only writer. `update_post_meta()`
  returning `false` for an unchanged value is a success, not a failure.
- `RateLimiter` handles HTTP 429 / timeout retries with exponential backoff (max 2 retries).
- `POST /batch/generate` is the endpoint; `/batch/process` remains as an alias.
- `apply-single` / `apply-bulk` persist manual edits and snapshot first.
- Generation is browser-only. `POST /batch/generate` accepts `time_budget` seconds
  (default 15, capped at 45), always processes at least one image, and returns
  `remaining` for the IDs it did not reach. The browser puts `remaining` back at the
  front of its 25-ID queue; a response with no `results` marks the chunk failed rather
  than looping. Do not raise the budget above the cap or process the whole queue in one
  request — that is what timed out on real hosts.
- The browser keeps up to `concurrency` (1–6, default 5) `batch/generate` requests in
  flight (D-035). A single request is never made longer; the pool only overlaps them.
  Clamp in both places (`SettingsRegistry` and `MAX_CONCURRENCY` in the JS). A
  `cooldown` in the response must hold **every** slot, not just the worker that saw it.
  Never sleep a long `Retry-After` inside the request (`MAX_INLINE_RETRY_WAIT` = 5 s):
  hand `retry_after` back and let the pool wait.
- Rate limits are decided from the HTTP status, never from the message text (D-036).
  `post_json()` returns `status` + `retry_after`; providers forward both;
  `AbstractProvider::is_rate_limited()` is the only judge. A 429 without `Retry-After`
  waits 5 s, the header is capped at 120 s, and only status 0 / 5xx / timeouts are
  transient — never retry a 400.
- Progress is **not** persisted. Resume relies on the `missing_only` filter: generated
  images drop out of the list, so a reload shows what is left. With the filter off, a
  reload restarts the list and the toolbar hint says so. Do not reintroduce a persisted
  scan state or a "Continue generation" button (D-031).
- There is no run lock and no CLI command; do not reintroduce `RunLock`, `src/CLI/`,
  `/cli/*` routes or a `cli_binary` setting (see D-027).
- Icons are dashicons (D-030): call `beplus_ai_image_alt_text_generator_icon( 'sparkles' )`,
  never write a `dashicons-*` class at the call site. `admin/scss/_icons.scss` owns the
  hardening (`!important` box/font guards + `::before`), so size icons only through
  `--beplus-icon-size`. If a status update rewrites a button, target `.beplus-btn-label`
  so the icon survives.
- The table is paged: `POST /media/query` returns one page (1–500 rows, default from
  `images_per_page`) in 6–12 queries. Do not build a path that returns every row or every
  ID to the browser. `POST /media/ids` is the only bulk ID path and it must stay a cursor
  (`ID > after_id`), not `OFFSET`.
- Clearing alt (`POST /media/clear-alt`) snapshots every image matching the current filter
  first and deletes only `_wp_attachment_image_alt`; it never edits post content. The
  button exists only when `wp_get_environment_type() !== 'production'` and the route
  returns 403 there.
- `POST /media/snapshot` creates the single backup for a "Generate All" run (up to
  `MediaQuery::MAX_SWEEP`). Do not have the browser send thousands of IDs for a snapshot.

## Failure reporting

Return `success=false` with a readable `error`. Never return an invented alt text.
The batch UI shows the error in the status column; the quick-generate buttons alert it.
