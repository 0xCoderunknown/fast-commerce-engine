# `AGENTS.md` — Stateless WhatsApp Commerce (`swac_*`)

Zero-session, static-cache-friendly WooCommerce catalog with client-side WhatsApp checkout (`localStorage`).
Docs: [README.md](README.md) · [docs/architecture.md](docs/architecture.md) · [docs/shortcodes.md](docs/shortcodes.md) · [CHANGELOG.md](CHANGELOG.md)

## 1. Non-Negotiable Rules
1. **Never `git push`**: Do not run `git push` unless the user explicitly asks in that turn.
2. **Zero Sessions & Zero Guest Cookies**: Never call `session_start()`, access `$_SESSION`, call `WC()->session->set()`, `WC()->cart->add_to_cart()`, or issue guest `setcookie()` / `woocommerce_set_cart_cookies`. `SWAC_Null_Session_Handler` keeps `wp_woocommerce_sessions` inert.
3. **Zero External Frontend Deps**: Keep `assets/js/*.js` 0-dependency vanilla JS (no jQuery/React/CDNs).
4. **Canonical `swac_*` & Zero Legacy**: Use `swac_*` for all PHP/shortcodes/options and `woocommerce-whatsapp-commerce` text domain. No legacy shims (`g1_*`, `cdr_*`), no Breakdance, no B2B wholesale.
5. **Builder Preview Exemption**: Preserve `swac_is_page_builder_preview()` in `core/catalog-lockdown.php` and `core/session-engine.php`.
6. **4-Way Version Sync & Dates**: Version bumps must match across `woocommerce-whatsapp-commerce.php`, `core/config.php` (`SWAC_VERSION`), `package.json`, and `CHANGELOG.md`. Use `DD-MM-YYYY` dates.
7. **FOSS Neutrality**: Never hardcode private phone numbers, store names, or tokens.
8. **Token Efficiency**: Locate symbols with `rg` before reading line ranges; avoid reading large docs unless directly needed; run `npm test` once after final edits.

## 2. Testing
```bash
npm test       # Unit tests (tests/unit/*.test.js) + PHP lint & invariants (tests/php/runner.js)
run-tests.cmd  # Windows launcher
```

## 3. Subsystem Map
| Area | Files | Notes |
|:---|:---|:---|
| Bootstrap & Flags | `woocommerce-whatsapp-commerce.php`, `features.php`, `core/config.php` | HPOS declared, `swac_get_config()` (reads `wp_options` with constant fallbacks) |
| Core Engines | `core/{helpers,icon-engine,pricing-engine,delivery-zones,delivery-cutoff}.php` | `wa.me` builder, inline SVGs, MRP savings, IST cutoffs (`wp_timezone()`), always-free pincodes |
| Zero-Session & Cache | `core/session-engine.php`, `core/catalog-lockdown.php`, `core/system-cleanup.php`, `core/cache-manager.php` | Null session, `/cart/` 302s, AJAX fragment block, LSCache/Nginx purge |
| Search & Beacon | `core/search-indexer.php`, `core/beacon-log.php`, `assets/js/instant-search.js` | Static JSON index (`swac-search-index.json`), Levenshtein search, optional `sendBeacon` log |
| Frontend & Shortcodes | `frontend/enqueue.php`, `frontend/components/{cart-drawer,whatsapp-button,quick-stock,request-item}.php`, `frontend/single/*`, `frontend/archive/*` | Drawer UI, OOS inquiry CTA, `[swac_quick_stock]`, `[swac_request_item]` |
| Client JS (`0-dep`) | `assets/js/{wa_cart,drawer-ui,delivery-engine,cart-math,order-serializer,quick-stock,request-form}.js` | `localStorage` cart, DOM price reconciliation, 1-tap repeat order |
| Admin Backend | `backend/{settings-page,admin-tools,product-editor,taxonomy-ui}.php` | **WooCommerce → WhatsApp Commerce** settings, `[swac_missing_images_finder]`, Select2 |
| Optional Modules | `modules/{pharmacy,explore,seo}/` | Salt explorer/Rx, brand/cat grids, JSON-LD & `/sitemap.xml` |
| Security & Imports | `integrations/{ssl-security,wp-all-import}.php`, `scripts/package-plugin.js` | HTTPS/CSP enforcement, WP All Import leaf-category pruner, `npm run build` ZIP packager |

## 4. State Keys
- **`localStorage`**: `swac_cart`, `swac_last_order`, `swac_customer_details`
- **`wp_options`**: `swac_store_phone`, `swac_store_name`, `swac_city_name`, `swac_free_shipping_at`, `swac_shipping_charge`, `swac_order_disclaimer`, `swac_always_free_shipping_postal_codes`, `swac_delivery_cutoff_hour`, `swac_delivery_gated`, `swac_max_cart_items`, `swac_max_qty_per_item`, `swac_enable_beacon_log`, `swac_beacon_table_version`, `swac_search_index_version`, `swac_explore_cache_version`, `swac_cron_cleaned`
- **Custom Table (optional)**: `{$wpdb->prefix}swac_beacon_logs`
