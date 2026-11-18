# Contributing

**How** to work in this repo. The constraints themselves live in
[`PROJECT_RULES.md`](PROJECT_RULES.md); session rules and environment traps live in
root [`AGENTS.md`](../AGENTS.md). Do not duplicate them here.

## Before you edit

1. Read root `AGENTS.md`, then [`AI_CONTEXT.md`](AI_CONTEXT.md) and [`PROJECT_RULES.md`](PROJECT_RULES.md).
2. Locate the **source** file, not the compiled output.
3. Check [`TODO.md`](TODO.md) and [`DECISIONS.md`](DECISIONS.md) for the area you touch.

## Local workflow

```bash
npm run dev        # development watcher (keep running); unminified output + maps
npm run build      # production/minified output — only when the user asks
npm run lint:js
npm run lint:scss
php -l path/to/file.php
composer install   # only needed to make PHPCS/WPCS available
composer run lint  # requires vendor/
```

Known environment traps are documented in `AGENTS.md` §3 (broken `node_modules/.bin`
shims, the watcher overwriting production assets, absent `vendor/`, Local DB socket).

## Checks before reporting

- `php -l` on every changed PHP file.
- ESLint on changed JS sources; Stylelint on changed SCSS.
- **No** `npm run build` unless the user asked for a release — state in your report
  whether compiled assets are development or production output.
- Behaviour claims: verify with the `baiaat-verify` skill (bootstrap script, REST
  call, DB query). "It should work" is not a verification.
- Manual smoke test when relevant:
  - Settings: switch all five tabs, save on General and on Providers, reload, confirm
    the API key and model survive.
  - Bulk generator: scan a small scope (including **Advanced** with two post types),
    confirm row numbering + checkboxes, then generate one row, a selection and all.
  - Backups: confirm a JSON snapshot exists after a run and roll it back.

## Change expectations

- Keep changes narrowly scoped; preserve public filters, actions, settings and
  REST response shapes unless a migration is included.
- List source and generated files separately in the summary.
- Update the relevant `docs/` file, then append a task entry to `TASK_LOG.md` and add
  a one-line summary to `AGENTS.md` §4.
