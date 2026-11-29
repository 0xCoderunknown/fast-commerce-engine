# Product & Engineering Backlog — Stateless WhatsApp Commerce

> Tracks future roadmap items and architectural improvements for `woocommerce-whatsapp-commerce`.

---

## 1. Onboarding & Plugin Architecture

### 1.1 WP-Admin Settings Page (No-Code Store Setup) — [COMPLETED]
- **Goal:** Allow store owners/agencies to configure WhatsApp number, store name, delivery pincode zones, cutoff timers, and feature flags from **WooCommerce → WhatsApp Commerce** in `wp-admin` without editing `features.php` or `core/config.php`.
- **Notes:** Keep `features.php` / `core/config.php` constants as optional code-level overrides.
- **Status:** Implemented in `backend/settings-page.php` with `wp_options` integration in `core/config.php`.

### 1.2 Prune `modules/wholesale/` (Focus 100% on Retail Fast Commerce) — [COMPLETED]
- **Goal:** Remove `modules/wholesale/` (`distributor-desk.js`, `walled-garden.php`, `retailer-auth.php`) since B2B wholesale distribution is now a dedicated standalone platform.
- **Benefit:** Reduces plugin surface area and keeps the FOSS plugin cleanly focused on local retail, food, and boutique WhatsApp commerce.
- **Status:** Pruned entire `modules/wholesale/` directory, wholesale assets, REST endpoints, and test suites.

### 1.3 Optional "Lost WhatsApp Send" Beacon Log — [COMPLETED]
- **Goal:** Keep checkout 100% stateless and static-cache friendly, while optionally firing a lightweight `navigator.sendBeacon` / REST call on **"Order via WhatsApp"** click to log the cart into a tiny custom table (never heavy `wp_woocommerce_sessions` or `WC_Order`).
- **Benefit:** Recovers orders if a customer taps checkout but gets interrupted before pressing Send in WhatsApp.
- **Status:** Implemented in `core/beacon-log.php`, `assets/js/wa_cart.js`, and viewable under **WooCommerce → WhatsApp Commerce → WhatsApp Beacon Logs**.

### 1.4 Drop Breakdance Builder Support — [COMPLETED]
- **Goal:** Remove Breakdance-specific compatibility code/workarounds and rely strictly on standard WooCommerce hooks and generic shortcodes.
- **Benefit:** Eliminates builder lock-in and maintenance overhead across WordPress/WooCommerce updates.
- **Status:** Removed Breakdance preview query detection and references across core codebase and documentation.

### 1.5 Minimal Mobile "Quick Price & Stock" Frontend (Repurposed) — [COMPLETED]
- **Goal:** Repurpose a lightweight, Shop-Manager-gated frontend page (adapted from the `desk-template.php` pattern) for 5-second mobile `In/Out of Stock` toggles and price edits, while keeping streamlined `wp-admin` (`product-editor.php`) for desktop bulk/new product additions.
- **Benefit:** Non-technical boutique/bakery owners can update stock and prices from their phone without wrestling with `wp-admin` on a small screen.
- **Status:** Implemented via `[swac_quick_stock]` shortcode in `frontend/components/quick-stock.php`, `assets/js/quick-stock.js`, and `assets/css/quick-stock.css`.

---

## 2. Conversion & Speed Upgrades (Proven in `coderunknown_toolbox`)

### 2.1 Repeat Last Order (`localStorage` 1-Tap Refill) — [COMPLETED]
- **Goal:** Before clearing `swac_cart` on WhatsApp dispatch, snapshot the submitted cart into `localStorage` (`swac_last_order`). When the cart drawer opens empty, show a 1-tap `Repeat Last Order` card.
- **Benefit:** Ideal for repeat customers of cloud kitchens, bakeries, grocers, and pharmacies with zero server state.
- **Status:** Implemented in `assets/js/wa_cart.js`, `assets/js/drawer-ui.js`, and `assets/css/cart-drawer.css` with DOM price reconciliation.

### 2.2 Out-of-Stock WhatsApp Availability Inquiry — [COMPLETED]
- **Goal:** Replace dead Out-of-Stock buttons on product cards and single product pages with a 1-tap *"Ask on WhatsApp when back in stock"* button.
- **Benefit:** Turns out-of-stock visits into direct customer conversations instead of lost bounces.
- **Status:** Implemented via `swac_get_oos_inquiry_url()` in `core/helpers.php`, integrated in `frontend/single/product-meta.php` and `frontend/archive/archive-loop.php`, and styled in `assets/css/frontend.css`.

### 2.3 Static JSON Instant Search Index (Zero-DB Predictive Search) — [COMPLETED]
- **Goal:** Generate a lightweight static JSON catalog index on product save (similar to `coderunknown_toolbox`'s `search-indexer.php`) with sub-10ms client-side search and typo tolerance.
- **Benefit:** Eliminates slow WordPress `?s=` database queries on 500–4,000+ product stores while preserving full-page LiteSpeed caching.
- **Status:** Implemented via `core/search-indexer.php`, `assets/js/instant-search.js`, and `assets/css/instant-search.css` with Levenshtein edit distance, phonetic normalization, and 1-tap Add to Cart.
