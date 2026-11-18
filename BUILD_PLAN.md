# BEPLUS AI IMAGE ALT TEXT GENERATOR - MASTER BUILD PLAN

> Standalone WordPress & WooCommerce Plugin for AI-powered Image Alt Text generation, targeting Vintage Football Shop (`https://vintagefootball.shop/`) requirements while maintaining standard WordPress.org plugin guidelines.

---

## 1. PROJECT METADATA & SPECS
* **Plugin Name:** Beplus AI Image Alt Text Generator
* **Plugin Slug:** `beplus-ai-image-alt-text-generator`
* **Namespace:** `BeplusAiImageAltTextGenerator\`
* **Text Domain:** `beplus-ai-image-alt-text-generator`
* **Constants Prefix:** `BEPLUS_AI_IMAGE_ALT_TEXT_GENERATOR_`
* **Functions Prefix:** `beplus_ai_image_alt_text_generator_`
* **Option Key:** `beplus_ai_image_alt_text_generator_settings`
* **PHP Minimum:** >= 7.4
* **WordPress Minimum:** >= 6.0
* **WooCommerce:** Soft-dependency / Enhanced integration when active
* **License:** GPLv2 or later

---

## 2. KEY CAPABILITIES & BUSINESS RULES

### A. Strict Brand Rules for Vintage Football Shop (VintageF Preset)
* **Prohibited Terms (Strictly banned):**
  * `authentic`, `official`, `original vintage`, `licensed`, `genuine`, `counterfeit`, `replica`, `fake`.
* **Approved Vocabulary:**
  * `retro football shirt`, `retro football jersey`, `classic football kit`, `classic soccer jersey`, `vintage football shirt`, `retro kit`.
* **Length Constraint:**
  * 70 to 125 characters (max 150).
* **View Identification:**
  * Front view, back view (nameset/number or plain), crest/badge close-up, sponsor/tag detail.

### B. WordPress.org General Compatibility (General Preset)
* Configurable custom prompt templates for general e-commerce and media files.
* Flexible scoping: All media, WooCommerce products only, Categories, Pages, or Missing Alt only.

### C. Multi-Provider Vision AI
* **Google Gemini:** dynamic discovery of all available Gemini models (Flash / Pro) via API key or WordPress Native Connectors.
* **OpenAI:** GPT-4o, GPT-4o-mini Vision.
* **Anthropic:** Claude 3.5 Sonnet, Claude 3 Haiku.
* **Image Transmission:** Public URL or direct Base64 encoding (supports localhost/staging).

### D. Safety & Batch Engine
* **Safety Rollback:** Automatic JSON snapshot of existing alt tags in `wp-content/uploads/beplus-alt-backups/` prior to overwrite.
* **Review Mode (Dry Run):** Interactive table showing preview, old alt, generated alt, inline editing, and 1-click apply.
* **Batch Processor:** AJAX/REST chunking (5–25 images/batch), pause/resume/stop, rate-limit backoff (HTTP 429).
* **Direct Bulk Apply:** Unattended background batching for large catalogs (13,000+ images).
* **Media Library Integration:** Single-click generate button in `upload.php` and product editor.

---

## 3. ARCHITECTURE OVERVIEW

```
beplus-ai-image-alt-text-generator/
├── beplus-ai-image-alt-text-generator.php
├── composer.json
├── package.json
├── webpack.config.js
├── phpcs.xml
├── .distignore
├── readme.txt
├── uninstall.php
├── includes/
│   ├── common.php
│   └── hooks.php
├── src/
│   ├── Core/
│   │   ├── Plugin.php
│   │   ├── Container.php
│   │   ├── AbstractModule.php
│   │   ├── HookManager.php
│   │   └── AssetLoader.php
│   ├── Providers/
│   │   ├── ProviderInterface.php
│   │   ├── AbstractProvider.php
│   │   ├── ProviderRegistry.php
│   │   ├── GeminiProvider.php
│   │   ├── OpenAIProvider.php
│   │   └── AnthropicProvider.php
│   ├── Engine/
│   │   ├── Scanner.php
│   │   ├── ContextEnricher.php
│   │   ├── PromptBuilder.php
│   │   ├── RuleValidator.php
│   │   └── ImageEncoder.php
│   ├── Batch/
│   │   ├── BatchProcessor.php
│   │   └── RateLimiter.php
│   ├── Storage/
│   │   ├── MetaWriter.php
│   │   └── BackupManager.php
│   ├── Settings/
│   │   ├── SettingsRegistry.php
│   │   └── Tabs/
│   │       ├── GeneralTab.php
│   │       ├── ApiProvidersTab.php
│   │       ├── PromptRulesTab.php
│   │       ├── BackupsTab.php
│   │       └── DocsTab.php
│   ├── Admin/
│   │   ├── AdminMenu.php
│   │   ├── BulkGeneratorPage.php
│   │   ├── MediaLibraryIntegration.php
│   │   └── ProductEditorMeta.php
│   └── REST/
│       ├── ScanController.php
│       ├── BatchController.php
│       ├── BackupController.php
│       └── TestConnectionController.php
├── templates/
│   └── admin/
│       ├── bulk-generator.php
│       ├── review-table-row.php
│       └── backup-list.php
└── admin/
    ├── scss/admin.scss
    ├── css/admin.css
    ├── js/src/
    │   ├── admin-settings.js
    │   └── bulk-generator.js
    └── js/
        ├── admin-settings.js
        └── bulk-generator.js
```

---

## 4. EXECUTION ROADMAP

* **Phase 1: Foundation & Scaffold** (Composer, package.json, webpack, bootstrap, core container, asset loader)
* **Phase 2: AI Vision Providers & Image Encoder** (Gemini, OpenAI, Anthropic, Base64 encoder, connection test)
* **Phase 3: Context Enricher, Prompt Builder & Rule Validator** (Product/Cat/Page context extraction, rules blacklist)
* **Phase 4: Scanner, Storage & Batch Engine** (Scanner, MetaWriter, BackupManager, RateLimiter, Batch REST API)
* **Phase 5: Admin UI & Generator Wizard** (Settings tabs, Bulk Generator Page, Media Library integration, Review mode)
* **Phase 6: Admin Assets, Styling & Compilation** (SCSS, JS AJAX orchestrator, live progress bar, pause/resume)
* **Phase 7: Validation, Readme & Distribution Prep** (Tested up to, linting checks, WP.org readiness)
