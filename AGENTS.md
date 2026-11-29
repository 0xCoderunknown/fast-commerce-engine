# AI Maintenance Operating Manual (`AGENTS.md`)

This operational manual documents architectural mental models, immutable invariants, and maintenance procedures for AI
coding agents and developers working on **Stateless WhatsApp Commerce for WooCommerce (`woocommerce-whatsapp-commerce`)**.

> 📖 **Documentation Single Source of Truth**:
> - Architecture & Caching Deep Dive: [docs/architecture.md](docs/architecture.md)
> - Shortcode Reference & Attributes: [docs/shortcodes.md](docs/shortcodes.md)
> - Store Owner Configuration Guide: [README.md](README.md)
> - FOSS Contribution Guidelines: [CONTRIBUTING.md](CONTRIBUTING.md)
> - Release History & Version Log: [CHANGELOG.md](CHANGELOG.md)

---

## 1. The Stateless WhatsApp Catalog Mental Model

`woocommerce-whatsapp-commerce` transforms stateful WooCommerce into a **zero-session, high-performance public catalog**
coupled with a **client-side WhatsApp commerce engine**.

1. **Zero Server Sessions**: WordPress maintains **zero user cart state** and **no guest sessions**. `WC_Session` is replaced with `SWAC_Null_Session_Handler`, making `wp_woocommerce_sessions` completely inert.
2. **No Guest Cookies**: Guest account creation and passwords on public storefront pages are suppressed. `/cart/`, `/checkout/`, and `/my-account/` routes 302-redirect to `home_url('/')`.
3. **Full-Page Cache Friendliness**: Public catalog pages are servable as static HTML directly from LiteSpeed Cache (LSCache), Nginx `fastcgi_cache`, Cloudflare, or Edge CDNs with **zero PHP execution** on cache hits.
4. **Client-Side State Engine**: Cart items (`localStorage['swac_cart']`) and customer addresses (`localStorage['swac_customer_details']`) live strictly in the visitor's browser. Cached prices are reconciled against fresh DOM nodes on drawer open.

*For complete technical breakdown and diagrams, consult [docs/architecture.md](docs/architecture.md).*

---

## 2. Immutable Invariants

Any pull request, refactor, or AI-generated edit **MUST NOT** violate these non-negotiable architectural invariants:

1. **No `session_start` or Native Session Usage**:
    - Never call `session_start()`, never access `$_SESSION`, and never invoke `WC()->session->set()`.
    - Never reintroduce WooCommerce native session initialization on public pages.
2. **No Guest Cookies**:
    - Never issue cookies (`setcookie`, `woocommerce_set_cart_cookies`) to guests or catalog visitors.
    - Any cookie headers sent to public guests break LiteSpeed and reverse-proxy static page caching.
3. **Unified Shortcode Architecture (`swac_*`)**:
    - All shortcodes and public template tags strictly use the unified `swac_*` namespace.
    - Legacy aliases (`[g1_*]`, `[cdr_*]`) and old shims have been completely migrated and purged in v1.7.3+.
    - Never introduce un-namespaced or custom third-party prefixed shortcodes. Consult [docs/shortcodes.md](docs/shortcodes.md) before making shortcode edits.
4. **4-Way Version Synchronization**:
    - When bumping the plugin version, update all four files in tandem:
        1. [woocommerce-whatsapp-commerce.php](file:///woocommerce-whatsapp-commerce.php) (`Version: X.Y.Z`)
        2. [core/config.php](file:///core/config.php) (`define('SWAC_VERSION', 'X.Y.Z');`)
        3. [package.json](file:///package.json) (`"version": "X.Y.Z"`)
        4. [CHANGELOG.md](file:///CHANGELOG.md) (`## [X.Y.Z] — DD-MM-YYYY`)
5. **Indian Date Format Standard**:
    - All dates in `CHANGELOG.md`, documentation, and commit references **MUST** strictly follow the Indian standard
      date format: **`DD-MM-YYYY`** (e.g., `10-10-2026`).
    - Never use ISO `YYYY-MM-DD` or US `MM/DD/YYYY` in release logs.
6. **Public FOSS & Vendor-Neutral Codebase**:
    - This is an open-source GPL v2+ public project on GitHub. Never hardcode private merchant phone numbers, client-specific business names, proprietary tokens, or private delivery routes in source code or documentation. All examples, tests, and defaults must remain generic.
7. **Single Source of Truth Documentation**:
    - Never scatter duplicate parameter dictionaries or architectural essays across multiple markdown files. Update the single authoritative source of truth file identified in the Documentation Matrix.
8. **Page Builder Preview Exemption**:
    - Always preserve `swac_is_page_builder_preview()`. Visual page builders (Elementor, Bricks, Divi, Oxygen, Beaver Builder, Customizer) load previews and editing canvases in iframes. They MUST be exempted from the 302 guest lockdown redirect and null session handler to guarantee visual template editing without canvas crashes.
9. **Strict Zero-Legacy Policy & Zero Legacy Support**:
    - Never introduce, maintain, or tolerate backward-compatibility shims, deprecated constant aliases, transitional wrappers, or legacy shortcode aliases. Breakdance and B2B wholesale distribution support have been fully dropped in favor of pure retail fast commerce.
    - All systems use the canonical `swac_*` architecture natively. Drop legacy code ruthlessly on sight.

---

## 3. Delivery Zones & Postal Code Invariants

- **Modes**: Open Mode (`SWAC_DELIVERY_GATED = false`, accepts all postal codes) vs. Gated Mode (`SWAC_DELIVERY_GATED = true`, only registered tiers serviceable).
- **Configurable Cutoff Hour**:
    - Constant: `SWAC_DELIVERY_CUTOFF_HOUR` in [core/config.php](file:///core/config.php) (default `12` noon).
    - Filter: `swac_delivery_cutoff_message` allowing runtime customization of cutoff notices.
- **Always-Free Postal Codes**:
    - Constant: `SWAC_ALWAYS_FREE_SHIPPING_POSTAL_CODES` in [core/config.php](file:///core/config.php).
    - Filter: `swac_always_free_shipping_postal_codes`.
    - Helper: `swac_is_always_free_shipping_postal_code($code)`.
    - Localization: `window.swacZones.always_free_shipping_codes`.
    - Client Math: `computeCartTotals(cart, pincode)` waives shipping charges (`shipping = 0`, `isAlwaysFree = true`).
    - Cutoffs: Timezone-aware cutoff windows evaluated using WordPress `wp_timezone()`.

---

## 4. Testing & Verification

Automated testing is 0-dependency and powered by Node.js native test runner and the PHP static verification runner:

```bash
# Complete test suite (Unit tests + PHP domain/invariant linting)
npm test

# Windows 1-Click Launcher (no Node on PATH required)
run-tests.cmd
```

### 4.1. Test Suite Composition

- **Unit Tests (`tests/unit/`)**:
    - `cart-math.test.js`: Cart totals, MRP, discounts, savings percentage, loyalty adjustments.
    - `shipping-thresholds.test.js`: Free shipping threshold evaluation, flat shipping fees, always-free postal codes.
    - `delivery-cutoff.test.js`: IST timezone cutoff windows (morning same-day, afternoon next-day, weekend Monday cutoff).
    - `delimiter-safety.test.js`: WhatsApp base URL `?`/`&` parameter concatenation, address line-break injection sanitization, emoji encoding.
    - `instant-search.test.js`: Typo-tolerant predictive search, Levenshtein distance, compact normalization, item scoring.
    - `oos-inquiry.test.js`: Out-of-stock WhatsApp availability inquiry CTA and URL construction.
    - `repeat-order.test.js`: 1-tap cart refill snapshotting, empty drawer refill, and DOM price reconciliation.
    - `modular-engines.test.js`: Direct isolated validation of delivery-engine.js and cart-math.js without DOM dependencies.
- **PHP Verification Runner (`tests/php/runner.js`)**:
    - Validates `woocommerce-whatsapp-commerce` text domain across all i18n calls.
    - Enforces `session_start`, `setcookie`, and `$_SESSION` bans.
    - Enforces 4-way version synchronization.
    - Validates structural PHP token balance and HPOS compatibility.

Before submitting any changes, execute `npm test` or `run-tests.cmd` and verify that all test suites pass with 0 failures.

---

## 5. Instant Search & Retail Conversion Invariants

The retail conversion suite provides high-speed commerce for local retail, food, bakeries, and pharmacies:

1. **Sub-10ms Predictive Search Indexer (`core/search-indexer.php`)**:
    - Automatically compiles product titles, SKUs, brands, categories, and prices into `wp-content/uploads/swac-search-index.json` on product changes.
    - Operates 100% in client browser memory with zero database load during user typing.
    - Typo-tolerant Levenshtein edit distance ($\le 2$), phonetic and compact normalization (`pan-40` matches `pan40`).
2. **Out-of-Stock WhatsApp Availability Fallback**:
    - Replaces dead disabled buttons with an interactive WhatsApp CTA (`.swac-oos-inquiry-btn`) on product pages, archive loops, and predictive search results.
    - Pre-fills store name, product title, and SKU to turn lost visits into direct customer conversations.
3. **Repeat Last Order (1-Tap Cart Refill)**:
    - Snapshots dispatched cart items into `localStorage['swac_last_order']`.
    - When the drawer opens empty, presents a 1-tap refill prompt (`.swac-repeat-order-box`) with automatic DOM price reconciliation.

---

## 6. Subsystem Map & File Ownership

| Subsystem | Directory / Files | Primary Responsibility |
|:---|:---|:---|
| **Plugin Entry** | `woocommerce-whatsapp-commerce.php` | Bootstrap, HPOS declaration, rewrite rules, and module loading. |
| **Developer Flags** | `features.php` | Single source of truth for toggling lockdown groups and modules. |
| **Store Config** | `core/config.php` | Merchant WhatsApp number, store name, shipping tiers, cutoff hours, city name. |
| **Core Utilities** | `core/helpers.php` | Shared telephone sanitizer, wa.me URL builder, currency & pincode helpers, page builder preview detection, OOS inquiry URL generator. |
| **Zero-Session Core** | `core/session-engine.php`, `core/catalog-lockdown.php` | `SWAC_Null_Session_Handler`, `/cart/` 302 redirects, AJAX fragment blocker. |
| **System Cleanup** | `core/system-cleanup.php` | Tunable bloat cleanups (head bloat, comments, admin menus, script dequeuing, search engine stealth). |
| **Pricing Engine** | `core/pricing-engine.php` | Strike-through MRP HTML formatting, savings calculation, discount %. |
| **Delivery Engine** | `core/delivery-zones.php`, `core/delivery-cutoff.php` | Pincode zoning, always-free postal codes, Kolkata IST cutoff timers. |
| **Cache Coordination** | `core/cache-manager.php` | Surgical LiteSpeed / Nginx cache purging for updated products. |
| **Security & SSL** | `integrations/ssl-security.php` | Canonical HTTPS enforcement, CSP upgrade headers, and local/development environment bypass. |
| **Backend Utilities** | `backend/admin-tools.php`, `backend/product-editor.php`, `backend/taxonomy-ui.php` | Product image audit report (`[swac_missing_images_finder]`), product editor streamlining, Select2 taxonomy UI. |
| **Frontend UI / Drawer** | `frontend/components/cart-drawer.php`, `frontend/enqueue.php` | Floating trigger bubble, slide-out drawer markup, asset localization, repeat order box. |
| **Single Product** | `frontend/single/product-meta.php`, `frontend/single/notices.php` | `[swac_price_block]`, `[swac_action_row]`, `[swac_button]`, `[swac_delivery_notice]`, `[swac_stock_status]`, OOS inquiry button. |
| **Archive Loop** | `frontend/archive/archive-loop.php` | Loop card buttons, OOS inquiry fallback, brand display, price block integration. |
| **Client Engine** | `assets/js/wa_cart.js`, `assets/js/drawer-ui.js`, `assets/js/delivery-engine.js`, `assets/js/cart-math.js`, `assets/js/order-serializer.js` | 0-dependency cart state machine, drawer presentation, delivery cutoff math, cart totals, DOM price reconciliation, WhatsApp order serialization, 1-tap refill. |
| **Instant Search & Indexer** | `core/search-indexer.php`, `assets/js/instant-search.js`, `assets/css/instant-search.css` | Sub-10ms zero-DB static JSON index compiler, Levenshtein typo-tolerant predictive client search, 1-tap cart additions, and OOS WhatsApp inquiry. |
| **Pharmacy Module** | `modules/pharmacy/` | Salt composition explorer (`[swac_explore_salts]`), prescription flags (`isRx`), pack size badges, generic medicine upsell box (`[swac_generic_box]`). |
| **Explore Module** | `modules/explore/`, `assets/js/explore-search.js` | Brand and category directory grids (`[swac_explore_brands]`, `[swac_categories_grid]`) with live client-side search. |
| **SEO Module** | `modules/seo/` | Static JSON-LD Product & WebSite schema, canonical tags, OpenGraph meta, independent XML sitemap (`modules/seo/sitemap-generator.php`). |

---

## 7. State Registry (Client & Server)

### 7.1. Browser LocalStorage Keys

- `swac_cart`: Array of cart items `[{ id, name, price, mrp, salePrice, qty, isRx }]`.
- `swac_last_order`: Last dispatched order snapshot `{ items, timestamp }` for 1-tap empty drawer cart refills.
- `swac_customer_details`: Customer delivery object `{ name, address, landmark, area, pincode }`.

### 7.2. WordPress `wp_options` Keys

- `swac_search_index_version`: Timestamp integer representing current static JSON catalog search index version.
- `swac_explore_cache_version`: Atomic integer version for directory transients invalidation.
- `swac_cron_cleaned`: One-time flag indicating obsolete WooCommerce background sessions cron was unregistered.
- `swac_store_phone`: Overridden WhatsApp business phone number (string).
- `swac_store_name`: Overridden store display name (string).
- `swac_city_name`: Overridden store city / territory focus (string).
- `swac_free_shipping_at`: Overridden free delivery subtotal threshold (float).
- `swac_shipping_charge`: Overridden flat delivery charge (float).
- `swac_order_disclaimer`: Overridden footer disclaimer on outgoing WhatsApp order messages (string).

---

## 8. AI Anti-Patterns & Common Traps

When modifying or refactoring this codebase, AI agents MUST avoid these common mistakes:

1. ❌ **Do NOT reintroduce WooCommerce Cart sessions**:
    - Never call `WC()->cart->add_to_cart()`, `WC()->session->set()`, or `session_start()`.
2. ❌ **Do NOT introduce external frontend dependencies**:
    - Do NOT import jQuery, React, Vue, Alpine, or external CDNs into frontend assets. Keep `assets/js/wa_cart.js` strictly 0-dependency vanilla JavaScript.
3. ❌ **Do NOT remove or bypass page builder preview detection**:
    - Always keep `swac_is_page_builder_preview()` active in `core/catalog-lockdown.php` and `core/session-engine.php`. Never remove or bypass this helper when modifying redirect logic.
4. ❌ **Do NOT use unhoisted scoped helpers across functions**:
    - Ensure serialization helpers like `safeStr()` are scoped so they cannot trigger `ReferenceError: Cannot access before initialization`.
5. ❌ **Do NOT alter Date Format standards**:
    - Releases, changelogs, and docs must strictly use Indian standard `DD-MM-YYYY`.
