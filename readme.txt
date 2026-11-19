=== Beplus AI Image Alt Text Generator ===
Contributors: beplusthemes
Tags: alt text, image alt, ai alt text, seo, woocommerce, accessibility
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: beplus-ai-image-alt-text-generator
Domain Path: /languages

Automatically inspect images and generate SEO-optimized, accessibility-compliant alt text using AI Vision (Gemini, OpenAI, Claude).

== Description ==

**Beplus AI Image Alt Text Generator** automatically inspects your WordPress Media Library, WooCommerce product images, category thumbnails, and content hero images to generate natural, descriptive, human-grade, and keyword-rich `alt` text using modern Vision AI models.

Missing alt text hurts both search engine visibility (Google Image Search, Answer Engine Optimization / AEO) and screen-reader accessibility for visually impaired users. This plugin provides both 1-click single image generation and robust bulk generation capabilities with safety rollback protection.

= Key Features =

* **Multi-Provider AI Vision Support:**
  * **Google Gemini:** automatically discovers every available Gemini model (Flash / Pro) for your API key or WordPress Native Connectors.
  * **OpenAI:** GPT-4o, GPT-4o-mini Vision.
  * **Anthropic:** Claude 3.5 Sonnet, Claude 3 Haiku.
  * **Command Code (commandcode.ai):** one key for Claude, GPT, Gemini and open models via the OpenAI-compatible Provider API.
  * **DeepSeek, Grok (xAI) and OpenRouter:** OpenAI-compatible vision endpoints, with model discovery.
  * **Custom Provider:** point the plugin at any OpenAI-compatible endpoint (base URL + key + model) and discover its models.
* **Context-Aware Enrichment:** Intelligently fetches product titles, category hierarchies, product attributes, page titles, and filenames before asking AI to describe the image.
* **Smart Roles Discovery:** Distinguishes between WooCommerce Featured Images, Gallery Images, Category Thumbnails, and Page Hero banners.
* **Strict Brand & Legal Rule Enforcement:** Set prohibited keywords (e.g. `authentic`, `replica`, `official`) and enforce approved vocabulary.
* **Review Mode (Dry Run):** Preview generated alt text in an interactive table with live thumbnail, old alt text, new suggestion, and inline editing before applying.
* **Direct Bulk Apply:** Background batching with adjustable chunk size (5-25 images) and automatic rate-limit (HTTP 429) backoff.
* **Automatic JSON Backups & 1-Click Rollback:** Automatically snapshots original alt text before overwriting, allowing complete restoration at any time.
* **Media Library Integration:** Adds a quick "Generate Alt" button directly in the WordPress Media Library (`upload.php`) and WooCommerce Product Editor.
* **Local & Staging Friendly:** Supports direct Base64 image encoding for local environments or password-protected staging sites without public URLs.
* **Developer Friendly:** Clean PSR-4 architecture with comprehensive hooks and filters.

= Developer Hooks & Filters =

The plugin provides extensive filters:
* `beplus_alt_text.providers` — Register custom AI Vision providers.
* `beplus_alt_text.context` — Modify resolved context data before prompt generation.
* `beplus_alt_text.prompt` — Customize the final prompt sent to Vision AI.
* `beplus_alt_text.generated_alt` — Filter the generated alt text string before saving.
* `beplus_alt_text.prohibited_words` — Programmatically extend or customize prohibited terms.

== Installation ==

1. Upload `beplus-ai-image-alt-text-generator` to `/wp-content/plugins/` directory, or install via WordPress Plugins menu.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Navigate to **Beplus Alt Text → Settings** in your WordPress admin menu.
4. Add your API Key (Google Gemini, OpenAI, or Anthropic) in the **API Providers** tab and test the connection.
5. Go to **Beplus Alt Text → Bulk Generator** to scan your library and start generating alt text.

== Frequently Asked Questions ==

= Does this plugin work without WooCommerce? =
Yes. While it features deep context-aware integration for WooCommerce products and categories, it works seamlessly with standard WordPress posts, pages, and media attachments.

= Does it overwrite existing alt text? =
By default, the scanner only targets images missing alt text. You can choose to overwrite existing alt text if desired, and the plugin automatically creates a JSON backup beforehand so you can rollback anytime.

= Which AI models should I use? =

Use a vision model that writes the answer directly: `gemini-3.5-flash-lite`, `gpt-4o-mini`, or `claude-3-5-haiku`. Skip models whose name contains thinking, reasoner, medium, pro, o1, or o3. Those spend the token budget on hidden reasoning and return an empty alt text. Raising Max Output Tokens does not fix that.

= How does the scan find images added by page builders? =
The scan reads attachment meta, post content, builder and custom-field data, image fields, term data, and optionally rendered page HTML. Images stored only inside builder data (Elementor, ACF, Divi-style layouts, and similar) are matched to the media library by their upload path. Alt text is always written to the attachment; page content and saved HTML are never edited. If a builder hard-codes an empty alt attribute, the scan reports the URL as unresolved instead of rewriting markup.

= Why are some image URLs counted as unresolved? =
The URL did not match any attachment, usually because it is a theme/plugin asset, a hotlink, or a CDN/offloaded path that no longer matches the stored file. They are reported so nothing is dropped silently.

= How do I process thousands of images faster? =
Generation runs in the admin tab in small, time-boxed requests: each request handles as many images as it can in about 15 seconds (always at least one) and hands the rest back, so no single request hits a PHP or proxy timeout. Scan results, IDs and row statuses are saved per user, so if the tab is closed or the run is interrupted, reopening the Bulk Generator rebuilds the table and shows a **Continue generation** button that picks up exactly the images that were not saved yet. A 7,000-image library can take hours; start it with **Generate All** and leave the tab open, or come back later and continue. Do not run the same batch in two tabs at once.

= Does it work on local development sites like Local by Flywheel? =
Yes! When direct public URLs are not accessible by external APIs, enable the **Base64 Image Encoding** option in Settings. The image bytes are sent directly to the Vision API securely. On non-production sites the Bulk Generator also shows a **Clear alt text in this scope** button so you can re-run tests; it snapshots first and only deletes attachment alt text.

== Changelog ==

= 1.0.0 =
* Initial release.
* Multi-provider vision support (Google Gemini, OpenAI, Anthropic).
* Context-enrichment engine for WooCommerce products and categories.
* Review Mode with inline editing.
* Bulk AJAX generator with rate-limit recovery.
* Backup and 1-click rollback system.

== Upgrade Notice ==

= 1.0.0 =
Initial stable release.
