# AGENTS.md — Working Notes for AI Agents

> Shared working memory for AI coding agents (and humans) on **Beplus AI Image Alt Text Generator**.

**This file is injected into every AI request, so it is deliberately short.** It holds
only rules, environment gotchas and current state. Durable decisions live in
[`docs/DECISIONS.md`](docs/DECISIONS.md); open work in [`docs/TODO.md`](docs/TODO.md).

---

## 0. How to use this file

1. **Read this file first** before changing anything.
2. Then read only what the task needs: [`docs/AI_CONTEXT.md`](docs/AI_CONTEXT.md),
   [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md), [`docs/PROJECT_RULES.md`](docs/PROJECT_RULES.md),
   [`docs/DECISIONS.md`](docs/DECISIONS.md), [`docs/TODO.md`](docs/TODO.md).
3. After a task: add **one line** to §3 here (max ~200 characters). That is the whole
   history protocol — there is no separate task log.
4. Durable rules go in `docs/DECISIONS.md`; open work goes in `docs/TODO.md`. Do not
   duplicate them in §3.
5. **Compiled assets are committed.** Keep `npm run dev` (watch) running while
   developing. **Never run `npm run build` or build a zip unless the user explicitly asks**
   — this repo is mid-development (live-site task + WordPress.org submission), and dev
   output is the expected state. State in your report which mode the assets are.
6. Do not `git commit` / `git push` unless asked. Leave changes in the working tree.
7. **Unfamiliar SCSS/JS style changes are the user's.** If a file differs from what you
   wrote and you did not write it, leave it alone and mention it — do not "fix" or revert
   it. The user edits styles directly while `npm run dev` is running.
8. Task-scoped instructions live in `.agents/skills/<id>/SKILL.md` (see §5). Load at most
   one or two per task.

---

## 1. Project facts (quick reference)

| Item | Value |
| --- | --- |
| Plugin slug | `beplus-ai-image-alt-text-generator` |
| PHP namespace | `BeplusAiImageAltTextGenerator\` → `src/` (PSR-4) |
| Text domain | `beplus-ai-image-alt-text-generator` |
| Option key | `beplus_ai_image_alt_text_generator_settings` (single array) |
| Constants | `BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_*` |
| REST namespace | `beplus-ai-image-alt-text-generator/v1` |
| Requirements | PHP 7.4+, WordPress 6.0+, WooCommerce optional (soft dependency) |
| Backup storage | `wp-content/uploads/beplus-alt-backups/` (JSON, `.htaccess` + `index.php` protected) |
| Alt text storage | `_wp_attachment_image_alt` post meta only |
| Dev harness | `bin/wp-bootstrap.php`, `bin/verify.php`, `bin/build-zip.sh` (all excluded from the shipped zip) |

---

## 2. Environment & tooling gotchas

### 2.1 Build commands

| Command | Purpose |
| --- | --- |
| `npm run dev` | webpack **watch**, development mode (unminified + source maps) |
| `npm run build` | webpack production (minified) — release only |
| `npm run lint:js` / `npm run lint:js:fix` | ESLint on `admin/js/src/**` |
| `npm run lint:scss` | Stylelint on `admin/scss/**` |

Compiled outputs: `admin/js/admin-settings.js`, `admin/js/bulk-generator.js`,
`admin/css/admin.css` (+ `*.asset.php`).

### 2.2 `node_modules/.bin/*` can fail on macOS

The npm shims occasionally lack the execute bit or have a broken `../package.json`.
Workarounds:

```bash
node node_modules/eslint/bin/eslint.js "admin/js/src/**/*.js"
node node_modules/stylelint/bin/stylelint.mjs "admin/scss/**/*.scss"
```

### 2.3 Dev build overwrites production assets

`npm run dev` rewrites committed compiled assets as unminified builds with `*.map`.
Run `npm run build` before release so the committed assets are production output.

### 2.4 PHP tooling

- `composer install` is not required to run the plugin (the bootstrap falls back to a
  manual PSR-4 autoloader), but it **is** required for PHPCS: `composer run lint`.
- `php -l` is the quick syntax gate for every changed file.

### 2.5 Release zip

**Only when the user explicitly asks.** This is not a normal step and must not be run
"to leave things tidy" — the project is mid-development and dev builds are the expected
state of the working tree.

```bash
npm run build              # production assets (unminified dev output is not shippable)
bash bin/build-zip.sh      # writes <slug>-<version>.zip to $HOME/Desktop
```

`build-zip.sh` copies the tree through `.distignore`, so `bin/`, `docs/`, sources,
configs and `vendor/` never ship.

### 2.6 Verification

```bash
php bin/verify.php            # assertions: settings, media browser, routes, renders
php bin/verify.php --writes   # also exercises backup create/delete
php -r 'require "bin/wp-bootstrap.php"; /* assertions */'
```

`bin/wp-bootstrap.php` loads WordPress with the Local DB socket resolved automatically
(`BEPLUS_WP_SOCKET` → first `mysqld.sock` under `~/Library/Application Support/Local/run`)
and sets user 1. Never hard-code a socket path in docs or scripts.

**Text assertions only.** Prove UI changes by rendering markup in PHP and asserting on it
(`strpos` for presence, order, counts), plus `php -l`, ESLint, Stylelint and PHPCS. That is
the whole verification surface for an agent.

**Never take screenshots, and only read images the user sends.** No headless browser, no
`--screenshot`, and no `read` of a `.png`/`.jpg`/`.webp` from the filesystem. An image is
embedded in the request as base64 and re-sent on every later turn: one 300 KB screenshot
costs ~90k tokens forever.

* An image the user attaches in the conversation is **their input** — reading it is allowed
  and expected.
* An image the agent would produce itself (screenshot, headless render, generated PNG) is
  **never created and never read**.

**The user tests the real UI.** State plainly which parts you proved and which you did not
("layout/visual behaviour not verified by me"). Do not claim to have seen a rendered page.

---

## 3. Recent changes (rolling summary)

Newest first. **Hard cap: 8 lines, one line per change, max ~200 characters each.** Drop
the oldest line when adding one. Detail belongs in `docs/DECISIONS.md` (the *why*) and in
the code itself.

- **2026-11-27** — Generator shows a Setup summary (provider / preset / max length, each linked) + a 3-step first-run walkthrough; `site_profile` now persists as JSON (it was never saved, so the card said "Not analysed" with a full textarea); `auto_generate_on_upload` defaults to on, capped at 5/request. D-043.
- **2026-11-27** — General settings fixed (D-042): `max_output_tokens` now reaches Gemini/OpenAI/Anthropic (was hard-coded 100, ceilings 2000/4000); new `time_budget` setting; `batch_size` capped at 20; auto-upload now snapshots first.
- **2026-11-27** — Vision guard (D-041): a model whose gateway says `vision:false` is refused before the request, and a reply that opens with "I cannot see…" is rejected — `flint-v1.0` was storing a fabricated "pair of sneakers" for a desk photo. `error_kind: no_vision` stops the run.
- **2026-11-27** — Brand Rules & Presets: 4 presets (`general` default, `ecommerce`, `site_brand` generated from the install, `custom`); banned terms moved from a global constant to each preset. D-040.
- **2026-11-27** — `beplus_free` now uses the Beplus gateway with a 9-model failover list (`QuotaState` parks a spent model per day); `stream: false` fixes SSE replies; card moved below Active Provider, key-count badge removed. D-039.
- **2026-11-25** — API Providers: sidebar TOC, Custom card moved to 2nd, "Active" badge next to the status pill; model lists now bundled in `Providers\ModelCatalog` (no discovery, no Reload button). D-038.
- **2026-11-25** — Generator Reload now clears and hides the run monitor (refused mid-run); toolbar "Only images missing alt text" checkbox became a "Show" select. 117 checks.
- **2026-11-23** — Generation runs a browser pool of 5 concurrent requests (`concurrency` 1–6 setting); rate limits use the HTTP status + `Retry-After` and hold the pool. D-035/D-036.

---

## 4. Known issues / backlog

See [`docs/TODO.md`](docs/TODO.md). **No known correctness bug is open as of 2026-11-20.**
Backlog items are features/quality work, not regressions.

Behaviour rules that must not be "fixed" casually are recorded in
[`docs/DECISIONS.md`](docs/DECISIONS.md).

---

## 5. Project skills

Reusable, task-scoped instructions live in `.agents/skills/<id>/SKILL.md` (open Agent
Skills standard). OpenCode reads them through the symlink
`.opencode/skills → ../.agents/skills`; Cursor/Warp read `.agents/skills/` directly. Edit
only `.agents/skills/`.

| Skill id | Load it when |
| --- | --- |
| `baiaat-workflow` | Starting/finishing any task; build/commit/report rules. |
| `baiaat-architecture` | Deciding where code belongs; tracing a request flow. |
| `baiaat-assets-build` | Touching JS/SCSS, linting, regenerating compiled assets. |
| `baiaat-verify` | Proving behaviour with `bin/verify.php` or REST calls. |
| `baiaat-ai-contracts` | Changing providers, prompts, brand rules, model discovery, or batch safety. |

`AGENTS.md` remains authoritative — if a skill disagrees, fix the skill.
