---
name: baiaat-assets-build
description: Build, lint and regenerate the admin assets of Beplus AI Image Alt Text Generator (webpack, ESLint, Stylelint). Use when touching JS/SCSS, when npm scripts fail, or before a release.
---

# Assets & build

## Sources and outputs

| Source | Output |
| --- | --- |
| `admin/js/src/admin-settings.js` | `admin/js/admin-settings.js` + `.asset.php` |
| `admin/js/src/bulk-generator.js` | `admin/js/bulk-generator.js` + `.asset.php` |
| `admin/scss/admin.scss` | `admin/css/admin.css` |

Never hand-edit the compiled files.

## Commands

```bash
npm run dev        # watch, development mode (unminified + .map) — keep running
npm run build      # production, minified — ONLY on explicit request (never "to be safe")
npm run lint:js
npm run lint:scss
npm run lint:js:fix
```

## If the npm scripts fail on macOS

```bash
chmod +x node_modules/.bin/webpack node_modules/webpack/bin/webpack.js
chmod +x node_modules/.bin/eslint
node node_modules/eslint/bin/eslint.js "admin/js/src/**/*.js"
node node_modules/stylelint/bin/stylelint.mjs "admin/scss/**/*.scss"
```

`Cannot find module '../package.json'` from a `.bin` shim means the shim is a
broken copy — invoke the package entrypoint directly as shown above.

## Asset enqueue rules

`src/Core/AssetLoader.php` decides what loads where:

- `admin-settings.js` → settings screen only.
- `bulk-generator.js` → bulk generator, `upload.php`, `post.php`, `post-new.php`.
- `admin.css` → both.
- Escaping hatch: `beplus_alt_text.load_admin_assets` filter.

When adding data for JS, extend the `$localized` allowlist in `AssetLoader`.
Never add API keys or other secrets.

## Release note

The watcher writes unminified assets with source maps into tracked paths. Before a
release or commit — and only on explicit request — run `npm run build` and state that
compiled assets are production
output in the task log.
