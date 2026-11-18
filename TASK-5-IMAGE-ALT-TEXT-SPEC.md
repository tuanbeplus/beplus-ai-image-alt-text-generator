# TASK 5: AI-POWERED IMAGE ALT TEXT PLUGIN SPECIFICATION & PROJECT BRIEF

---

## 1. PROJECT BACKGROUND & BUSINESS CONTEXT

* **Website Domain:** `https://vintagefootball.shop/`
* **Niche:** E-commerce store specializing in classic, retro, and vintage football shirts (club kits, national team jerseys, and football legend shirts).
* **Platform:** WordPress + WooCommerce + Elementor + XStore Child Theme.
* **Objective:** Build a dedicated, standalone WordPress plugin in a separate local workspace to inspect, read (via AI Vision API), and bulk-generate optimized, SEO-compliant `alt` text for all product images.

---

## 2. PROBLEM STATEMENT & AUDIT DATA (PHASE 4 AUDIT)

* **Audit Finding:**
  * **13,006 out of 13,917 image tags (88%)** on product pages had **no `alt` text** (`alt=""`).
  * Most featured/thumbnail images only had a `title` attribute or raw file name.
  * Google Search Console showed **0 image search clicks**, representing a massive missed opportunity for Google Image Search and AEO (Answer Engine Optimization).
* **Goal:**
  * 100% of product images (featured images + gallery images) must have unique, descriptive, human-grade, and keyword-rich `alt` text.
  * The `alt` text must be stored directly in WordPress attachment metadata (`_wp_attachment_image_alt`) so it persists across theme updates, CDN caches, and WooCommerce templates.

---

## 3. STRICT BRAND & LEGAL RULES (CRITICAL)

The client enforces strict brand and trademark safety rules. The AI prompt and plugin logic **MUST NEVER** violate these constraints:

### ❌ PROHIBITED TERMS (NEVER USE)
* `authentic`
* `official`
* `original vintage`
* `licensed`
* `genuine`
* `counterfeit` / `replica` / `fake`

###  APPROVED BRAND VOCABULARY
* `retro football shirt` / `retro football jersey`
* `classic football kit` / `classic soccer jersey`
* `vintage football shirt`
* `retro kit`

###  ALT TEXT WRITING PRINCIPLES
1. **Length:** 80 to 125 characters (maximum 150 characters).
2. **Clarity:** Natural, descriptive, and concise. No keyword-stuffing.
3. **Specifics:** Identify the team/club, season/era, kit type (Home, Away, Third, Goalkeeper), view angle (front, back, collar, crest, sponsor), and player nameset if visible.
4. **No redundancy:** Do NOT start with "Image of...", "Picture showing...", or "Photo of...".

---

## 4. STANDARD ALT TEXT FORMULAS

The AI should classify the image type and follow these standardized formulas:

1. **Front View (Full Shirt):**
   * Formula: `[Year/Season] [Club or National Team] [Kit Type] retro football shirt - front view`
   * *Example:* `1993-95 Liverpool away retro football shirt - front view`
   * *Example:* `2014-15 Barcelona home retro football jersey - front view`

2. **Back View (With Player Nameset):**
   * Formula: `[Year/Season] [Club or Team] [Kit Type] retro shirt - back view with [Player Name] [Number]`
   * *Example:* `1998 France home retro kit - back view with Zidane 10`
   * *Example:* `2006-07 AC Milan away retro shirt - back view with Kaka 22`

3. **Back View (Plain / No Nameset):**
   * Formula: `[Year/Season] [Club or Team] [Kit Type] retro football jersey - back view`
   * *Example:* `1978 Argentina home retro kit - plain back view`

4. **Close-up / Detail View (Crest or Badge):**
   * Formula: `Close-up of [Club or Team] crest on [Year/Season] [Kit Type] retro football shirt`
   * *Example:* `Close-up of embroidered Arsenal crest on 1991-93 bruised banana away shirt`

5. **Close-up / Detail View (Sponsor, Collar, or Material):**
   * Formula: `Detail of [Sponsor/Collar/Fabric texture] on [Year/Season] [Club/Team] [Kit Type] classic jersey`
   * *Example:* `Detail of Opel sponsor and collar on 1995-97 AC Milan home retro shirt`

---

## 5. DATABASE & WORDPRESS ARCHITECTURE

In WordPress, media files are stored as posts of type `attachment`:
* **Attachment Post Table:** `wp_posts` (`post_type = 'attachment'`, `post_mime_type LIKE 'image/%'`).
* **Attachment Meta Key for Alt Text:** `_wp_attachment_image_alt` in `wp_postmeta`.

### Connecting Images to Content (Target Discovery):
1. **WooCommerce Products (`post_type = 'product'`):**
   * **Featured Image:** Stored in product's `wp_postmeta` under `meta_key = '_thumbnail_id'`.
   * **Gallery Images:** Stored in product's `wp_postmeta` under `meta_key = '_product_image_gallery'` (comma-separated list of attachment IDs, e.g., `1204,1205,1206`).
   * **Direct Parent:** Attachments where `wp_posts.post_parent` equals a published `product` ID.
2. **Product Categories (`taxonomy = 'product_cat'`):**
   * **Category Thumbnail/Card Image:** Stored in `wp_termmeta` under `meta_key = 'thumbnail_id'` (used on Category Hub cards like `/clubs/`, `/national-teams/`, `/legends/`).
3. **WordPress Pages (`post_type = 'page'`):**
   * **Page Featured/Hero Image:** Stored in page's `wp_postmeta` under `meta_key = '_thumbnail_id'`.
   * **Direct Parent:** Attachments where `wp_posts.post_parent` equals a published `page` ID.

### Associated Context to Fetch for AI Vision:
When processing an attachment, automatically determine what it is linked to and fetch relevant context:
* **For Products:**
  1. `Product Title` (e.g., "1993-1995 Liverpool Away Kit", "2014-2015 Barcelona Jersey retro kit").
  2. `Product Categories` (e.g., Clubs → Premier League → Liverpool).
  3. `Product Attributes` (e.g., Team, Year/Era, Kit Type if configured).
  4. `Image Filename` (e.g., `Retro-Barcelona-1415-home-1.webp`).
  5. `Image Role` (`Featured Image` vs `Gallery Image #1, #2...`).
* **For Product Categories:**
  1. `Category Name` (e.g., "AC Milan", "Brazil", "Zinedine Zidane").
  2. `Parent Category` (e.g., "Clubs", "National Teams", "Legends").
  3. `Image Filename` (e.g., `wallpaperflare.com_wallpaper.jpg`, `arg.jpg`, `brazil_improved.webp`).
  4. `Target Formula:` `[Club/Nation/Legend Name] retro football shirts category banner` or `Collection of [Team Name] classic kits and jerseys`.
* **For Pages:**
  1. `Page Title` (e.g., "About Us", "Shipping & Delivery", "Sizing Guide").
  2. `Page Slug` (e.g., `shipping`, `sizing`, `reviews`).
  3. `Target Formula:` Concise description matching page purpose (e.g., `Vintage Football Shop sizing chart and measurement guide`, `Vintage football shirts delivery and order fulfillment overview`).

---

## 6. AI VISION PROMPT SPECIFICATION

### System Prompt (for GPT-4o / Claude 3.5 Sonnet / Gemini 1.5/2.0):
```text
You are an expert vintage football (soccer) kit archivist and SEO accessibility specialist for Vintage Football Shop.
Your task is to generate a single, highly descriptive, SEO-optimized image alt text for a product image of a retro football shirt.

Strict Rules:
1. NEVER use the words: "authentic", "official", "original vintage", "licensed", "genuine", "replica", or "fake".
2. Use approved terms: "retro football shirt", "classic football kit", "vintage soccer jersey", or "retro jersey".
3. Length MUST be between 70 and 130 characters.
4. Output format: Return ONLY the raw alt text string. No quotation marks, no preamble, no markdown formatting.
5. Identify the view: front view, back view (include player name and number if visible), close-up of crest/badge, close-up of sponsor, or tag detail.
```

### User Prompt Template:
```text
Context:
- Product Name: {PRODUCT_TITLE}
- Category: {PRODUCT_CATEGORIES}
- Image Filename: {IMAGE_FILENAME}
- Image Role: {FEATURED_OR_GALLERY}

Inspect this image carefully and provide the optimal alt text according to the rules.
```

---

## 7. RECOMMENDED PLUGIN ARCHITECTURE (FOR LOCAL SITE / WORKSPACE)

When building the custom plugin in your local environment, follow this robust architecture:

### A. Core Features & Workflow:
1. **Attachment Discovery & Filtering:**
   * **Target Scope Options:**
     - **WooCommerce Products:** Attachments linked via `_thumbnail_id`, `_product_image_gallery`, or `post_parent = product.ID`.
     - **Product Categories:** Category banner/card attachments linked via `thumbnail_id` in `wp_termmeta` (`product_cat`).
     - **WordPress Pages:** Page hero/featured attachments linked via `_thumbnail_id` or `post_parent = page.ID`.
     - **All Linked Images:** Comprehensive sweep of all media linked to Products, Categories, and Pages.
   * **Safe Exclusion:** Skip unlinked/decorative utility assets (site logos, payment icons, UI arrows, social badges).
   * **State Filter:** Allow selecting "Images missing alt text only" (default) or "Scan/overwrite all targeted images".
2. **Context Enrichment Engine:**
   * Automatically resolve what each attachment is linked to:
     - If Product: retrieve Product Title, Category hierarchy (Clubs/Nations/Legends), and Filename.
     - If Category: retrieve Category Name, Parent taxonomy, and Filename.
     - If Page: retrieve Page Title, Page Slug, and Filename.
3. **AI Vision API Provider Selection:**
   * Support for OpenAI (GPT-4o / GPT-4o-mini), Anthropic (Claude 3.5 Sonnet), or Google Gemini (Gemini 1.5 Flash / 2.0 Flash) via API Key.
   * Send image as public URL or Base64 encoded string.
4. **Batch Processing & Rate Limiting:**
   * Batch size: Process 10–25 images per chunk via AJAX.
   * Progress bar with percentage, current image preview, and estimated time remaining.
   * Pause / Resume / Stop capabilities.
   * Error retry mechanism (for API timeouts or rate limits 429).
5. **Dry-Run (Review Mode) & Bulk Apply:**
   * Option 1: Preview table showing `[Thumbnail] | [Product Name] | [Old Alt] | [AI Generated Alt] | [Status]` with inline edit.
   * Option 2: Automatic direct save to `_wp_attachment_image_alt`.
6. **Export & Backup:**
   * Automatically backup existing alt texts to a JSON file before updating.
   * Export CSV/JSON log of all generated alt texts.

---

## 8. DEPLOYMENT & TESTING CHECKLIST

1. **Local Test Batch:** Run on 20–50 images first.
2. **Check Meta Integrity:** Verify in `wp_postmeta` that `_wp_attachment_image_alt` is updated.
3. **Frontend Verification:** Inspect product gallery DOM on single product pages to ensure `<img alt="...">` reflects the new alt text.
4. **Google Search Console Monitor:** Submit updated sitemaps and monitor Google Image Search indexation and impressions over 2–4 weeks.
