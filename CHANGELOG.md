# Changelog

All notable changes to **Fast Commerce Engine** will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

All release dates strictly follow the Indian standard date format: **`DD-MM-YYYY`**.

---

## [Unreleased]

### Added
- **DPDP / Privacy & Erasure Controls (`backend/bill-generator.php`, `core/beacon-log.php`, `assets/js/wa_cart.js`, `assets/js/drawer-ui.js`, `frontend/enqueue.php`, `frontend/components/request-item.php`, `integrations/ssl-security.php`)**: Added WordPress personal data exporter/eraser hooks for `swac_billing_customers` / `swac_bill` (reading `_swac_bill_payload` meta first, erasing drafts, retaining issued bills with filterable `swac_billing_retention_message`, and setting `can_export => false`) and `wp_swac_beacon_logs` (matching exact case-insensitive `customer_name`), 30-day TTL on `swac_customer_details` and `swac_last_order`, a **"Forget saved address & last order"** erasure button (`clearSavedCustomerData()`), neutral pre-collection WhatsApp/Meta privacy notices (linking to `get_privacy_policy_url()` when set), and filterable defensive HTTP security headers (`Referrer-Policy`, `X-Content-Type-Options`, `X-Frame-Options`, opt-in `Strict-Transport-Security` via `swac_send_hsts_header`).
- **1st-Order WhatsApp Location Reminder (`core/config.php`, `frontend/enqueue.php`, `assets/js/wa_cart.js`, `assets/js/order-serializer.js`)**: Appends a toggleable `location_note` reminder asking first-time customers (`swac_last_order` empty) to share their live WhatsApp location, alongside (not replacing) the existing pharmacy Rx note.

### Fixed
- **Standalone Request Form Dependency (`frontend/enqueue.php`, `frontend/components/request-item.php`)**: Registered `swac-delivery-engine` unconditionally and guarded `[swac_request_item]` script dependency with `wp_script_is('swac-delivery-engine', 'registered')` so disabling cart assets never silently drops `request-form.js`.
- **Address Cancel Button Guard (`assets/js/drawer-ui.js`)**: Matched edit-mode `Cancel` visibility condition to preview mode (`saved.name && saved.address && saved.pincode`).
- **Opt-In Address Persistence (`assets/js/drawer-ui.js`)**: Changed cart address `saveDefault` checkbox default from `true` to `false` so addresses are only saved when explicitly opted in.
- **WordPress 6.9.1+ Handle Dequeue Compatibility (`core/system-cleanup.php`)**: Replaced all 11 `wp_deregister_script` / `wp_deregister_style` calls with `wp_dequeue_*` only to avoid `_doing_it_wrong` dependency notices.

---

## [1.2.0] — 30-12-2026

### Added
- **Admin Non-GST Bill Generator (`backend/bill-generator.php`, `assets/js/admin-billing.js`, `assets/css/admin-billing.css`)**: Admin-only invoice builder under `WooCommerce → Bill Generator` with zero frontend/session/`WC_Order` overhead, private `swac_bill` CPT history (JSON stored in `_swac_bill_payload` post meta to prevent kses corruption), atomic `LAST_INSERT_ID()` sequential invoice numbering, non-autoloaded `swac_billing_customers` & `swac_billing_last_no` options, static `swac-search-index.json` autocomplete, editable `Qty`/`MRP`/`Disc %`/`Rate` rows with optional `Batch`/`Exp`, filterable `swac_billing_store_profile`, and A4 Portrait Print/PDF output.
- **Server-Side `?generic=1` Archive Filter (`frontend/archive/archive-loop.php`, `modules/seo/product-seo.php`, `modules/seo/taxonomy-seo.php`)**: Intercepts `?generic=1` via `request` → `pre_get_posts` nested `tax_query` (`swac_generic_term_slug`, default `'gen'`), emits `<meta name="robots" content="noindex, follow">`, and skips conflicting canonical/OG tags.
- **Clinical Info Resolution Helpers (`modules/pharmacy/pack-metrics.php`)**: Added `swac_format_category_use_text()` and `swac_resolve_clinical_info()` for `composition` → leaf `product_cat` fallback with `{form}` / `{medicine_form_factor}` substitution.
- **Configurable `Offer` Schema Filters (`modules/seo/product-seo.php`)**: Added `swac_seo_price_valid_until`, `swac_seo_shipping_details`, and `swac_seo_return_policy` filters.

### Fixed
- **Cart Drawer Controls (`assets/js/drawer-ui.js`)**: Aligned DOM IDs to `#swac-send-order`, `#swac-clear-cart`, and `#swac-clear-proceed`, and guarded `refreshLoyaltySection()` against missing `document`.
- **Instant Search (`assets/js/instant-search.js`)**: Switched `addItem()` → `addToCart()` with formatted price string, coerced numeric price/MRP fields, added `sanitizeUrl()` (`/` or `http(s)://`), and included `#swac-search-input` in outside-click handling.
- **Single-Product Add Button (`assets/js/wa_cart.js`)**: Bound `.swac-single-add-btn`, read `data-*` from clicked button / `#swac-product-data` / `.swac-action-row` fallback, and prevented rapid-click label corruption in `showAddedFeedback()`.
- **Security Hardening (`modules/seo/product-seo.php`, `core/helpers.php`, `assets/js/request-form.js`, `assets/js/order-serializer.js`)**: Added `JSON_HEX_TAG | JSON_HEX_AMP` to `swac_seo_print_jsonld()`, gated `swac_is_page_builder_preview()` query signatures behind `is_user_logged_in() && current_user_can('edit_posts')`, and sanitized CR/LF (and `*` inside bold spans) in WhatsApp order/request messages.
- **Early Config Caching & WPAI Batching (`core/config.php`, `core/cache-manager.php`)**: Decoupled `swac_is_module_active()` from `swac_get_config()`, deferred static config caching until `after_setup_theme`, removed premature `pmxi_saved_post` reset of `$GLOBALS['swac_in_wpai_post_import']`, and used `SWAC_TAX_BRAND` instead of hardcoded `'product_brand'`.
- **Bill Generator Reliability (`backend/bill-generator.php`, `assets/js/admin-billing.js`)**: Fixed `$cfg['phone_number']` and `$zones['zones']` nesting, rejected customers past cap (`500`), generated unique IDs when phone is empty, `esc_url_raw()`-sanitized `logo_url`, used 2-decimal grand totals, guarded popup-blocked print flow, reset `invoiceReserved` on bill deselect, and cleared stale `disc` when `mrp < price`.
- **Pack Metrics, Delivery & Quick Stock (`modules/pharmacy/pack-metrics.php`, `assets/js/delivery-engine.js`, `frontend/components/quick-stock.php`)**: Separated pack-size term vs title parsing, excluded `mg` strength from pack qty, stopped garment size `L` matching liters, prioritized `solid` over `weight`, normalized `l→ml` / `kg→g`, respected `swac_generic_term_slug`, respected explicit `gated` boolean and localized `cutoff_messages.{weekend,afternoon}`, and rejected non-numeric Quick Stock prices (`400`).
- **Sitemap, SEO & Uninstall Cleanup (`modules/seo/sitemap-generator.php`, `modules/seo/product-seo.php`, `uninstall.php`)**: Replaced `_swac_noindex` `LEFT JOIN` with `NOT EXISTS`, cleared nested output buffers, added `swac_sitemap_pages_limit`, decoded HTML entities before title/description truncation, and cleaned up `swac_bill` posts and `swac-search-index.json*` on uninstall.

### Changed
- **Currency Neutrality (`core/helpers.php`, `assets/js/{drawer-ui,instant-search,order-serializer,quick-stock}.js`, `frontend/components/quick-stock.php`, `modules/pharmacy/generic-upsell.php`)**: Removed remaining hardcoded `₹` / `&#8377;` fallbacks in favor of configured WooCommerce currency symbol (`fmtInr()` / `swac_get_currency_symbol()`).

---

## [1.1.3] — 27-12-2026

### Added
- **Archive Canonical & Taxonomy `BreadcrumbList` (`modules/seo/taxonomy-seo.php`)**: Added pagination-aware `<link rel="canonical">`, `og:type`, `og:url`, `og:image`, `twitter:*` tags, and `BreadcrumbList` JSON-LD on supported taxonomy archives.
- **Sitemap Pages Support (`modules/seo/sitemap-generator.php`)**: Included published WordPress `page` entries (excluding `_swac_noindex`, front page, and WooCommerce `cart`/`checkout`/`my-account` pages) in `/sitemap.xml`.
- **Theme Gating & Reverse-Proxy Filters (`frontend/enqueue.php`, `core/beacon-log.php`)**: Added `swac_should_load_cart_assets` filter so themes can skip cart JS on legal/landing pages, and `swac_beacon_client_ip` filter around `$_SERVER['REMOTE_ADDR']` for reverse-proxy / Cloudflare rate limiting.
- **WP All Import LiteSpeed Purge Batching (`core/cache-manager.php`)**: Suppressed per-row `litespeed_purge_url` calls during import (`pmxi_before_post_import` → `pmxi_saved_post`) and flushed once on `pmxi_after_xml_import`.

### Changed
- **SEO & Compatibility Hardening (`modules/seo/product-seo.php`, `fast-commerce-engine.php`, `frontend/enqueue.php`)**: Disabled duplicate WooCommerce core `Product` JSON-LD (`woocommerce_structured_data_product`), omitted `image` when empty instead of emitting `[]`, added `<meta name="robots" content="noindex, follow">` on `is_search()`, added `twitter:*` tags, switched product/taxonomy titles to word-boundary truncation, standardized currency fallbacks to WooCommerce settings (removed hardcoded `'₹'` / `'USD'`), and updated `WC tested up to: 11.9`.

### Removed
- **Dead WooCommerce Filter (`core/session-engine.php`)**: Removed non-existent `woocommerce_load_cart_on_every_request` filter.

---

## [1.1.2] — 09-12-2026

### Fixed
- **Admin Discount Badge (`backend/product-editor.php`)**: Fixed undefined array key `'discount_percent'` lookup by reading `'discount_percentage'` from `swac_calculate_price_data()`.
- **Search Index Rebuild Action (`backend/settings-page.php`)**: Wired the "Rebuild Search Index Now" button to `swac_build_search_index(true)` instead of the non-existent `swac_rebuild_search_index()`.
- **WhatsApp Beacon Log Telemetry (`assets/js/wa_cart.js`, `core/beacon-log.php`)**: Populated `beacon_log_enabled`, `rest_url`, `enable_repeat_order`, and `cutoff_hour` in client `CONFIG`, switched beacon total from `undefined` (`grandTotal`) to `totals.amountPayable`, sent numeric item prices instead of formatted currency strings, and used UTF-8-safe `mb_substr()` truncation in PHP.
- **Request Form Delivery Zone Gate (`assets/js/request-form.js`)**: Fixed namespace reference from `window.swacDeliveryEngine` to `window.swacDelivery` so postal code gating executes on `[swac_request_item]`.
- **Client Cutoff Hour (`assets/js/delivery-engine.js`)**: Honored configured `cutoff_hour` / `cutoffHour` (default `12`) in `getKolkataDeliveryCutoffMessage()` and `getKolkataDeliveryEstimate()`.
- **Data Attribute Entity Encoding (`frontend/archive/archive-loop.php`, `frontend/single/product-meta.php`)**: Decoded HTML entities from `wc_price()` before `esc_attr()` on `data-product-price`.
- **Admin Notice Branding (`backend/admin-tools.php`)**: Updated admin notices to display `Fast Commerce Engine`.

---

## [1.1.1] — 06-12-2026

### Changed
- **Plugin Slug & Text Domain**: Renamed main plugin file to `fast-commerce-engine.php` and updated slug/text domain references from `woocommerce-whatsapp-commerce` to `fast-commerce-engine`.
- **Admin Menu & Heading**: Aligned wp-admin submenu (`WooCommerce → Fast Commerce`) and settings page heading (`Fast Commerce Engine`) in `backend/settings-page.php` and `README.md`.
- **Storage Error Observability**: Added `SWAC_DEBUG`-gated `warnStorageError` logging to `localStorage` `catch` blocks in `assets/js/wa_cart.js`.
- **Documentation Structure**: Trimmed `README.md` to link to `docs/architecture.md`, added an **Installation** section, and moved `BACKLOG.md`, `CONTRIBUTING.md`, and `SECURITY.md` into `docs/`.

---

## [1.1.0] — 30-11-2026

### Added
- **WP-Admin No-Code Settings Page (`backend/settings-page.php`)**:
  - Added **WooCommerce → WhatsApp Commerce** settings UI (`manage_woocommerce`) for configuring WhatsApp phone, store name, city/service area, order disclaimer, shipping thresholds, always-free postal codes, cutoff hour, gated delivery mode, cart limits, and beacon logging without editing PHP files.
  - Updated `swac_get_config()` in `core/config.php` to read saved `wp_options` overrides with PHP constants as fallbacks.
  - Added a **Tools & Shortcodes** tab with a 1-click **Rebuild Search Index Now** action.
- **Optional "Lost WhatsApp Send" Beacon Log (`core/beacon-log.php`)**:
  - Added `SWAC_ENABLE_BEACON_LOG` (default `false`) and `POST /wp-json/swac/v1/beacon-log` (IP rate-limited) firing a lightweight `navigator.sendBeacon` snapshot on WhatsApp dispatch into a custom table (`wp_swac_beacon_logs`).
  - Added a **WhatsApp Beacon Logs** viewer & clear action in `wp-admin`, and full table/option cleanup in `uninstall.php`.
- **Mobile Quick Stock & Price Frontend (`[swac_quick_stock]`)**:
  - Added Shop-Manager-gated (`manage_woocommerce`) mobile frontend editor (`frontend/components/quick-stock.php`, `assets/js/quick-stock.js`, `assets/css/quick-stock.css`) with instant search, pagination, 1-tap `In Stock` / `Out of Stock` toggles, inline price updates, and cache purging.
- **Unlisted Item Request Form (`[swac_request_item]`)**:
  - Ported zero-DB client-side request form (`frontend/components/request-item.php`, `assets/js/request-form.js`, `assets/css/request-form.css`) supporting `?item=`/`?med=` prefill, postal code zone validation, and structured WhatsApp dispatch.
- **SVG Icon Engine & Integrations**:
  - Added server-side Lucide inline SVG icon helper (`core/icon-engine.php`: `swac_icon()`, `swac_get_icon_nodes()`).
  - Added WP All Import leaf-category pruner (`integrations/wp-all-import.php`) keeping only the most specific `product_cat` terms during batch CSV imports.
  - Added 0-dependency production ZIP packager (`scripts/package-plugin.js` via `npm run build`).

### Changed
- Compacted `AGENTS.md` for token efficiency and added an explicit `Never git push` rule.
- Refactored `README.md`, `BACKLOG.md`, `docs/architecture.md`, `docs/shortcodes.md`, `CONTRIBUTING.md`, and `SECURITY.md` to enforce single-source-of-truth documentation and remove completed backlog items.
- Updated automated PHP verification coverage to 43 PHP files (excluding `build/`).

### Removed
- **Wholesale & B2B Distribution Module**: Dropped `modules/wholesale/` entirely (`[swac_distributor_portal]`, PTR rates, schemes shorthand, 3-tier desk access control, retailer PIN auth, camera upload, CSV sync, and walled garden mode) in favor of pure retail fast commerce.
- **Breakdance Builder Compatibility Checks**: Dropped proprietary Breakdance preview parameter detection; page builder canvas detection now uses standard WordPress preview hooks.

---

## [1.0.0] — 21-11-2026

### Added
- **Stateless Zero-Session Commerce Core**:
  - Replaced `WC_Session` with `SWAC_Null_Session_Handler`, making database session writes and `wp_woocommerce_sessions` completely inert.
  - Suppressed WooCommerce guest tracking cookies (`woocommerce_set_cart_cookies`) and AJAX cart fragments polling (`?wc-ajax=get_refreshed_fragments`), enabling 100% full-page static caching (LiteSpeed Cache, Nginx `fastcgi_cache`, Cloudflare, Edge CDNs).
  - Implemented 302 guest lockdown redirect routing `/cart/`, `/checkout/`, and `/my-account/` safely back to `home_url('/')` while preserving visual page builder previews (Elementor, Bricks, Divi, Oxygen).
  - Built 0-dependency client-side LocalStorage cart state machine (`swac_cart`, `swac_customer_details`) with real-time DOM price reconciliation on drawer open.
  - Implemented slide-out cart drawer UI and floating WhatsApp order trigger bubble with item counters and interactive quantity steppers.
  - Added WhatsApp deep-link order serializer (`order-serializer.js`) formatting line items, savings, address routing, and footer disclaimers.
  - Repeat Last Order 1-tap refill engine (`swac_last_order`, `.swac-repeat-order-box`) snapshotting dispatched WhatsApp orders into browser localStorage and presenting a 1-tap cart refill card with automatic DOM price reconciliation when the cart drawer is empty.
  - Out-of-stock WhatsApp availability inquiry CTA (`swac_get_oos_inquiry_url`, `.swac-oos-inquiry-btn`) replacing dead disabled buttons across single product pages, archive loops, and predictive search results with pre-filled WhatsApp inquiries.
  - Sub-10ms zero-server-load static JSON search index compiler (`core/search-indexer.php`) compiling product titles, SKUs, brands, categories, and prices into `wp-content/uploads/swac-search-index.json` on product changes.
  - Client-side predictive instant search engine (`assets/js/instant-search.js`, `assets/css/instant-search.css`) featuring Levenshtein edit distance typo tolerance, phonetic and compact normalization, keyboard navigation (`ArrowUp`, `ArrowDown`, `Enter`, `Escape`), and 1-tap cart additions.
  - Configurable cart ceilings (`SWAC_MAX_CART_ITEMS`, `SWAC_MAX_QTY_PER_ITEM`) to prevent WhatsApp deep-link URL truncation (~2000 chars).
  - Optional loyalty incentive rewards system (`SWAC_LOYALTY_ENABLED`) triggered above configurable cart subtotal thresholds.
- **Delivery & Serviceability Engine**:
  - Timezone-aware delivery dispatch engine (`core/delivery-cutoff.php`, `assets/js/delivery-engine.js`) evaluating morning same-day, afternoon next-day, and weekend cutoffs in Kolkata IST (`wp_timezone()`).
  - Configurable cutoff hour (`SWAC_DELIVERY_CUTOFF_HOUR`) and custom cutoff message filter (`swac_delivery_cutoff_message`).
  - Multi-tier postal code zoning with Open mode and Gated mode (`SWAC_DELIVERY_GATED`).
  - Always-free postal codes configuration (`SWAC_ALWAYS_FREE_SHIPPING_POSTAL_CODES` and `swac_always_free_shipping_postal_codes` filter) waiving shipping fees regardless of subtotal.
  - Flat shipping fees and configurable free delivery subtotal threshold (`SWAC_FREE_SHIPPING_AT`, `SWAC_SHIPPING_CHARGE`).
- **Pharmacy & Health Module**:
  - Salt / active ingredient composition explorer shortcode (`[swac_explore_salts]`).
  - Prescription medicine indicators (`isRx`) and checkout compliance warnings.
  - Pack metrics badges (tablets, capsules, syrups, suspensions, strip counts).
  - Generic medicine alternative upsell box (`[swac_generic_box]`).
- **Explore & Navigation Module**:
  - Brand and category exploration directory grids (`[swac_explore_brands]`, `[swac_categories_grid]`) with instant client-side search filtering (`explore-search.js`).
- **SEO & Search Performance Module**:
  - High-performance, low-memory streaming XML sitemap generator (`/sitemap.xml`) bypassing post query limits.
  - Static JSON-LD Product & WebSite schema, canonical link generation, and OpenGraph social metadata.
  - Toggle `SWAC_ENABLE_SITEMAP` to prevent conflicts with external SEO suites.
  - Search engine stealth shield (`SWAC_PRIVATE_CATALOG`) emitting `X-Robots-Tag: noindex, nofollow`, disallowing crawling in `robots.txt`, and returning 404 on `/sitemap.xml` for staging environments.
- **Backend Utilities & Developer Tooling**:
  - Missing product image audit report shortcode (`[swac_missing_images_finder]`).
  - Select2 taxonomy UI integration using native WooCommerce core handles.
  - Developer feature flag control panel (`features.php`) for fine-grained toggling of cleanups, lockdown groups, and modules.
  - 0-dependency automated testing suite powered by native Node.js test runner (39 unit tests) and PHP static invariant linter.

### Changed
- Standardized baseline requirement to **PHP 8.2+** and **WooCommerce 8.0+** (tested up to 11.1).
- Declared full compatibility with WooCommerce High-Performance Order Storage (HPOS / `custom_order_tables`) and Cart/Checkout Blocks (`cart_checkout_blocks`).
- Standardized text domain and function namespacing across the entire codebase to `fast-commerce-engine` and `swac_*`.
- Decoupled client frontend engine into high-performance, zero-dependency ES modules: `delivery-engine.js`, `cart-math.js`, `order-serializer.js`, `drawer-ui.js`, `instant-search.js`, and `wa_cart.js`.
- Modernized script loading with WordPress 6.3+ `defer` strategy in footer.
- Optimized options loading with explicit `autoload = false` on heavy directories and tokens to prevent `wp_load_alloptions` cache bloat.
- Hardened canonical HTTPS redirection and CSP headers to safely bypass local development environments (`localhost`, `127.0.0.1`, `.test`, `.local`).
- Hardened single product shortcodes (`[swac_price_block]`, `[swac_action_row]`, `[swac_button]`, `[swac_delivery_notice]`) for robust rendering across visual page builders (Elementor, Bricks, Divi).

### Removed
- **WooCommerce Guest Sessions & Cookies**: Completely eliminated `WC_Session` writes, `wp_woocommerce_sessions` database queries, and guest tracking cookies.
- **Background Cron Wakeups**: Unregistered obsolete WooCommerce session garbage collection cron jobs.
- **Cart Fragments Polling**: Blocked native WooCommerce cart fragments script (`wc-cart-fragments`) and AJAX polling (`?wc-ajax=get_refreshed_fragments`).
- **Legacy Compatibility Shims & Prefixes**:
  - Purged all legacy `g1_*` and `cdr_*` shortcode aliases (`[g1_delivery_notice]`, `[cdr_whatsapp_button]`, `[cdr_generic_box]`, `[g1_generic_box]`, `[g1_composition_tag]`).
  - Purged legacy functions (`g1_get_delivery_cutoff_message()`, `cdr_whatsapp_button_shortcode()`, `cdr_generic_box_html()`).
  - Purged single-token fallback `swac_b2b_master_hash` in favor of multi-device session tokens map (`swac_b2b_desk_tokens`).
  - Purged obsolete CSS classes (`.cdr-alt-salt`, `.cdr-totals-loyalty .cdr-loyalty-gift-icon`).
