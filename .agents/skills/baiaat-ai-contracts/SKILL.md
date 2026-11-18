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

### System rules

- `PromptBuilder::build_system_prompt()` → rules.
- `PromptBuilder::build_user_prompt()` → context.
- Gemini: put the system prompt in the request body as `systemInstruction.parts[0].text`.
- OpenAI: `messages[0]` with `role: system`; Anthropic: the `system` top-level field.
- Never concatenate both prompts into a single user message.

## Brand rules (Vintage Football Shop preset)

Prohibited (auto-sanitised and flagged): `authentic`, `official`, `original vintage`,
`licensed`, `genuine`, `counterfeit`, `replica`, `fake`.

Approved vocabulary: `retro football shirt`, `retro football jersey`,
`classic football kit`, `classic soccer jersey`, `vintage football shirt`, `retro kit`.

Length: 70–130 characters optimal; hard cap from the `max_length` setting (default 130,
clamped 50–250). Redundant prefixes (`Image of`, `Photo of`, `Picture showing`) are removed.

`Engine\RuleValidator::validate()` must run for **every** provider. Do not bypass it.

## Model selection

- Stored value is a free-text model id (setting `<provider>_model`).
- `AbstractProvider::get_model()` returns the stored string when non-empty; never
  reject it because it is missing from `get_models()`.
- `REST\ModelController` discovery order for Gemini:
  1. direct `GET https://generativelanguage.googleapis.com/v1beta/models?...`
     using the typed key (retry on `/v1` for 404),
  2. WordPress Native Connectors (`\WordPress\GoogleAiProvider\...`) when no key,
  3. static fallback list.
- Sort so `gemini-flash-latest` and `gemini-3.8-flash` come first, then recommended
  (Flash) models, then alphabetical.
- The API also accepts ids with a `models/` prefix; strip it before building URLs.

## Batch safety

- Scanning is the only preview step; generation always persists (no `mode` parameter).
- Every run creates a snapshot before its first write. The browser sends
  `is_first_batch` + `all_target_ids` on the first chunk of a row / selected / all run.
- Quick-generate buttons (Media Library, product metabox) must send the same fields.
- `Storage\MetaWriter::update_alt_text()` is the only writer. `update_post_meta()`
  returning `false` for an unchanged value is a success, not a failure.
- `RateLimiter` handles HTTP 429 / timeout retries with exponential backoff (max 2 retries).
- `POST /batch/generate` is the endpoint; `/batch/process` remains as an alias.
- `apply-single` / `apply-bulk` persist manual edits and snapshot first.

## Failure reporting

Return `success=false` with a readable `error`. Never return an invented alt text.
The batch UI shows the error in the status column; the quick-generate buttons alert it.
