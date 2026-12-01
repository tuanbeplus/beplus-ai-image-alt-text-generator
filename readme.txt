=== Beplus AI Image Alt Text Generator ===
Contributors: beplusthemes
Tags: alt text, image alt, ai alt text, seo, woocommerce
Requires at least: 6.0
Tested up to: 7.1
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
  * **Google Gemini:** a curated list of Gemini Flash and Pro vision models ships with the plugin and is refreshed in each release.
  * **OpenAI:** GPT-4o, GPT-4o-mini Vision.
  * **Anthropic:** Claude 3.5 Sonnet, Claude 3 Haiku.
  * **Command Code (commandcode.ai):** one key for Claude, GPT, Gemini and open models via the OpenAI-compatible Provider API.
  * **DeepSeek, Grok (xAI) and OpenRouter:** OpenAI-compatible vision endpoints with bundled model lists.
  * **Custom Provider:** point the plugin at any OpenAI-compatible endpoint (base URL + key + model).
* **Context-Aware Enrichment:** Intelligently fetches product titles, category hierarchies, product attributes, page titles, and filenames before asking AI to describe the image.
* **Smart Roles Discovery:** Distinguishes between WooCommerce Featured Images, Gallery Images, Category Thumbnails, and Page Hero banners.
* **Strict Brand & Legal Rule Enforcement:** Set prohibited keywords (e.g. `authentic`, `replica`, `official`) and enforce approved vocabulary.
* **Paginated Media Browser:** Browse the Media Library page by page (25-500 images per page) with a text search over file names, attachment titles and product names, an "only images missing alt text" filter, and sorting by name or date added. The table loads by itself and costs the same number of database queries on a 200-image and a 20,000-image library.
* **Bulk Generation:** Generate a single image, a selection, or every image matching the current filter, with adjustable chunk size, time-boxed requests that survive host timeouts, automatic rate-limit (HTTP 429) backoff, live progress and ETA.
* **Automatic JSON Backups & 1-Click Rollback:** Automatically snapshots original alt text before overwriting, allowing complete restoration at any time.
* **Media Library Integration:** Adds a quick "Generate Alt" button in the WordPress Media Library (`upload.php`) and a "Generate alt text" button under the Alternative Text field in the media modal and on the attachment edit screen.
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
5. Go to **Beplus Alt Text → Bulk Generator**. The image table loads by itself — search, filter to images missing alt text, choose a sort order and how many images per page, then generate one image, a selection, or everything matching the filter.

== Frequently Asked Questions ==

= Does this plugin work without WooCommerce? =
Yes. While it features deep context-aware integration for WooCommerce products and categories, it works seamlessly with standard WordPress posts, pages, and media attachments.

= Does it overwrite existing alt text? =
By default the table shows only images missing alt text; switch **Show** to **All images** to see the whole library. Existing alt text is never overwritten unless you generate for that image, and the plugin creates a JSON backup before its first write so you can rollback anytime.

= Which AI models should I use? =

The model dropdown on each provider card lists the vision models bundled with this plugin version, so pick one from the list. Use a model that writes the answer directly: `gemini-3.5-flash-lite`, `gpt-4o-mini`, or `claude-3-5-haiku`. Skip models whose name contains thinking, reasoner, medium, pro, o1, or o3. Those spend the token budget on hidden reasoning and return an empty alt text. Raising Max Output Tokens does not fix that.

= Can I use a model that is not in the list? =
Yes. Every card has a **Switch to manual model entry** link: type any model id the provider accepts and save. The dropdown list is refreshed with each plugin update; manual entry is how you use a model released in between.

= Does it work on libraries with thousands of images? =
Yes. The table is a paginated media browser: each page is one request that costs a handful of database queries no matter how large the library is, and you can show 25 to 500 images per page. A 20,000-image library loads page 1 as fast as a 200-image one.

= Does the search find images by product name? =
Yes. The search box matches the attachment title, the uploaded file name, the title of the post or product the image is the featured image of, and the title of the post the image is attached to.

= How do I process thousands of images faster? =
Generation runs in the admin tab in small, time-boxed requests: each request handles as many images as it can in about 15 seconds (always at least one) and hands the rest back, so no single request hits a PHP or proxy timeout. **Generate All** works through every image matching the current filter. Keep the **Show** filter on **Missing alt text only**: generated images leave the list, so if the tab is closed or the run is interrupted you can reload the page and simply press **Generate All** again to continue with what is left. A 7,000-image library can take hours — start it and leave the tab open. Do not run the same batch in two tabs at once.

= Does it work on local development sites like Local by Flywheel? =
Yes! When direct public URLs are not accessible by external APIs, enable the **Base64 Direct Image Stream** option in Settings. The image bytes are sent directly to the Vision API securely. On non-production sites the Bulk Generator also shows a **Clear alt text matching this filter** button so you can re-run tests; it snapshots first and only deletes attachment alt text.

= Which external services receive my images? =

Only the AI vision provider you select, and only when you ask it to generate: see **External services** below for every endpoint, the exact data that leaves your site, and the terms and privacy policy of each service.

== External services ==

This plugin does not collect analytics, telemetry or site data for itself. It sends an image to a third-party AI vision service only when a generation actually runs:

* you press **Generate Alt** for one image, **Generate alt text** in the media modal or on the attachment edit screen, or **Generate All** in the Bulk Generator; or
* a new image is uploaded while **Auto-Generate on Upload** is enabled. That setting is off by default, so uploading an image never spends a vision call unless you turn it on.

No other background request carries an image. **Test connection** in Settings → API Providers sends no image: it reads the provider's model list where the provider publishes one, otherwise it sends a one-word text prompt.

What every generation request contains: the image itself, and the text prompt. By default the image is sent as encoded image bytes, because **Base64 Direct Image Stream** is on out of the box; turn it off and the plugin sends the public image URL from your Media Library instead, which reveals your site address and uploads path. A site on localhost or a `.local` domain always sends the bytes. Gemini and Claude always receive the encoded bytes. The prompt contains the image's context, which may include the item or product title, its category path, product attributes, the image role (featured, gallery, category banner, page hero), the file name, and, when the Site Brand preset is used, your site name and language. Your API key travels in the request header. The response is the alt text, which is stored in your own database.

= Beplus Vision (Free) =

* **Service:** the default provider. A Beplus-operated gateway that routes each request to a free-tier vision model. It needs no account and no key from you; the plugin ships a restricted credential that only reaches free-tier models.
* **Endpoints:** `https://tuan-9router.beplus-agency.cloud/v1/chat/completions` for generation, `https://tuan-9router.beplus-agency.cloud/v1/models` for the model capability check.
* **When it is called:** every generation while Beplus Vision (Free) is the active provider, and only under the conditions listed above. Its **Test connection** button sends no request at all: it only reports how many free models are still available today.
* **What is sent:** the image and the prompt described above, plus the bundled credential.
* **Free-tier limits:** each free model has a daily allowance. When a model's allowance is spent, the plugin parks that model until the next daily reset and moves to the next one. When every free model is parked, the free provider stops for the rest of the day. This does not stop you generating: add your own key for Gemini, OpenAI, Anthropic, Command Code, DeepSeek, Grok or OpenRouter in Settings → API Providers and select that provider, and generation keeps working.
* **Terms:** https://beplusthemes.com/terms-of-service/
* **Privacy:** https://beplusthemes.com/privacy-policy/

= Google Gemini =

* **Service:** Google's Gemini API, used when you select it and enter your own Google AI Studio key.
* **Endpoints:** `https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent` for generation and for the connection test (falling back to the `v1` path when `v1beta` answers 404), and `https://generativelanguage.googleapis.com/v1beta/models` when the model list is refreshed.
* **When it is called:** each generation while Gemini is the active provider, plus the connection test.
* **What is sent:** the encoded image bytes (Gemini always receives the image inline), the prompt, and your key in a request header. The connection test sends a short text prompt and no image.
* **Terms:** https://ai.google.dev/gemini-api/terms
* **Privacy:** https://policies.google.com/privacy

= OpenAI =

* **Service:** the OpenAI API, used when you select it and enter your own key.
* **Endpoints:** `https://api.openai.com/v1/chat/completions` for generation and for the connection test, `https://api.openai.com/v1/models` when the model list is refreshed.
* **When it is called:** each generation while OpenAI is the active provider, plus the connection test.
* **What is sent:** a chat request with the prompt and either the image URL or encoded image bytes, and your key in a request header. The connection test sends a short text prompt and no image.
* **Terms:** https://openai.com/policies/terms-of-use/
* **Privacy:** https://openai.com/policies/privacy-policy/

= Anthropic Claude =

* **Service:** the Anthropic Messages API, used when you select it and enter your own key.
* **Endpoint:** `https://api.anthropic.com/v1/messages`
* **When it is called:** each generation while Anthropic is the active provider, plus the connection test.
* **What is sent:** the prompt, the encoded image bytes (Claude always receives the image inline), and your key in a request header. The connection test sends a short text prompt and no image.
* **Terms:** https://www.anthropic.com/legal/commercial-terms
* **Privacy:** https://www.anthropic.com/legal/privacy

= Command Code =

* **Service:** the Command Code provider API, an OpenAI-compatible gateway to Claude, GPT, Gemini and open models, used when you select it and enter your own key.
* **Endpoints:** `https://api.commandcode.ai/provider/v1/chat/completions` for generation, `https://api.commandcode.ai/provider/v1/models` for the connection test.
* **When it is called:** each generation while Command Code is the active provider, plus the connection test.
* **What is sent:** the prompt, the image URL or encoded image bytes, and your key in a request header. Command Code forwards the request to the model vendor behind the model you picked.
* **Terms:** https://commandcode.ai/terms
* **Privacy:** https://commandcode.ai/privacy

= DeepSeek =

* **Service:** the DeepSeek API, used when you select it and enter your own key.
* **Endpoints:** `https://api.deepseek.com/chat/completions` for generation, `https://api.deepseek.com/models` for the connection test.
* **When it is called:** each generation while DeepSeek is the active provider, plus the connection test.
* **What is sent:** the prompt, the image URL or encoded image bytes, and your key in a request header.
* **Terms:** https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html
* **Privacy:** https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html

= Grok (xAI) =

* **Service:** the xAI API, used when you select it and enter your own key.
* **Endpoints:** `https://api.x.ai/v1/chat/completions` for generation, `https://api.x.ai/v1/models` for the connection test.
* **When it is called:** each generation while Grok is the active provider, plus the connection test.
* **What is sent:** the prompt, the image URL or encoded image bytes, and your key in a request header.
* **Terms:** https://x.ai/legal/terms-of-service-enterprise
* **Privacy:** https://x.ai/legal/privacy-policy

= OpenRouter =

* **Service:** the OpenRouter gateway, used when you select it and enter your own key.
* **Endpoints:** `https://openrouter.ai/api/v1/chat/completions` for generation, `https://openrouter.ai/api/v1/models` for the connection test.
* **When it is called:** each generation while OpenRouter is the active provider, plus the connection test.
* **What is sent:** the prompt, the image URL or encoded image bytes, and your key in a request header. OpenRouter also receives your site address and this plugin's name in the `HTTP-Referer` and `X-Title` attribution headers. OpenRouter forwards the request to the model vendor behind the model you picked.
* **Terms:** https://openrouter.ai/terms
* **Privacy:** https://openrouter.ai/privacy

= Custom Provider =

* **Service:** whatever OpenAI-compatible endpoint you enter yourself in Settings → API Providers. This plugin does not define or operate it, so it has no terms or privacy policy of its own here; the agreement is between you and that endpoint's operator.
* **Endpoint:** the base URL you saved.
* **When it is called:** each generation while Custom Provider is the active provider, plus the connection test.
* **What is sent:** the prompt, the image URL or encoded image bytes, and your key in a request header.

= Model capability check =

For OpenAI-compatible providers, the plugin reads the provider's model list (`GET {base URL}/models`) to confirm a model can actually read images, and caches the answer for one hour. That request carries no image and no prompt: only your key, as required to read the list. A provider that publishes nothing is not blocked; the plugin then relies on the model's own reply.

== Changelog ==

= 1.0.0 =
* Initial release.
* Multi-provider vision support (Google Gemini, OpenAI, Anthropic).
* Context-enrichment engine for WooCommerce products and categories.
* Paginated media browser with search, filters and sorting, plus inline editing of generated alt text.
* Bulk AJAX generator with rate-limit recovery.
* Backup and 1-click rollback system.

== Upgrade Notice ==

= 1.0.0 =
Initial stable release.
