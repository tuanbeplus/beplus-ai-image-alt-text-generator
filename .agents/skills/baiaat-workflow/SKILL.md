---
name: baiaat-workflow
description: Mandatory workflow for Beplus AI Image Alt Text Generator — before starting a task, before building, and before reporting back. Use for any change in this plugin.
---

# Workflow (Beplus AI Image Alt Text Generator)

## 1. Before editing

1. Read root `AGENTS.md` (rules, environment, current state).
2. Read `docs/PROJECT_RULES.md`; consult `docs/DECISIONS.md` for the area you touch.
3. Locate the **source** file (never edit compiled output).
4. Check `docs/TODO.md` to avoid duplicating known work.

## 2. While editing

- Keep changes narrowly scoped; preserve REST response shapes, hook names and
  settings keys unless a migration is included.
- PHP must stay 7.4-compatible (`function_exists` around `mb_*`).
- WooCommerce calls must be guarded (`class_exists`, `function_exists`, `wc_get_product`).
- Escape on output; sanitize on input; capability + nonce on mutations.
- Any new write path for alt text must create a backup snapshot first.

## 3. Before reporting

```bash
php -l <changed files>                     # always
npm run lint:js                            # JS sources changed
npm run lint:scss                          # SCSS changed
# npm run build                            # ONLY if the user asked for a release/commit
```

Behaviour claims need evidence: run a bootstrap script or a REST call (see
`baiaat-verify`). Do not say "it should work".

## 4. After the task

1. Add one line to `AGENTS.md` §3 (newest first, max 8 lines, drop the oldest).
   There is no task log — do not create one.
2. If the outcome is a durable contract → `docs/DECISIONS.md`.
3. If new work was discovered → `docs/TODO.md`.

## 5. Do not

- Commit or push unless asked.
- Run `npm run build` during normal development, and **never build a zip** unless the user
  asks explicitly. The project is mid-development (live task + WP.org submission); dev
  builds are the expected working state. A previous zip is already fine for the live site.
- Revert or "tidy" SCSS/JS changes you did not make. The user edits styles directly while
  the watcher runs — leave unfamiliar edits alone and mention them.
- Hand-edit `admin/js/*.js`, `admin/css/admin.css` or `*.asset.php`.
- Localize API keys to JS.
- Reintroduce client-side tab switching in the settings page.
