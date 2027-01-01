# AGENTS.md — Fast Commerce Engine (`swac_*`)
Zero-session WooCommerce catalog + `localStorage` WhatsApp checkout. Docs: `README.md`, `docs/{architecture,shortcodes}.md`, `CHANGELOG.md`.

## Rules
1. **No `git push`** unless explicitly requested in that turn.
2. **Zero Sessions/Guest Cookies**: Never call `session_start()`, `$_SESSION`, `WC()->session->set()`, `WC()->cart->add_to_cart()`, `setcookie()`, or `woocommerce_set_cart_cookies`. Keep `SWAC_Null_Session_Handler`.
3. **0-Dep Frontend JS**: `assets/js/*.js` must be vanilla JS (no jQuery/React/CDNs).
4. **Canonical `swac_*`**: Use `swac_*` (PHP/shortcodes/options) and `fast-commerce-engine` text domain. No legacy shims (`g1_*`, `cdr_*`), Breakdance, or B2B wholesale.
5. **Builder Preview**: Preserve `swac_is_page_builder_preview()` in `core/{catalog-lockdown,session-engine}.php`.
6. **4-Way Version Sync**: Match versions in `fast-commerce-engine.php`, `core/config.php` (`SWAC_VERSION`), `package.json`, `CHANGELOG.md`. Dates: `DD-MM-YYYY`.
7. **FOSS Neutrality**: Never hardcode private phones, store names, or tokens.
8. **Token Efficiency**: Search with `rg`/`git grep` before reading line ranges; run `npm test` once after final edits.

## Test
`npm test` (unit tests + PHP lint/invariants) | `run-tests.cmd` (Windows)

## Map
- **Bootstrap**: `fast-commerce-engine.php`, `features.php`, `core/config.php` (HPOS, `swac_get_config()`)
- **Core**: `core/{helpers,icon-engine,pricing-engine,delivery-zones,delivery-cutoff}.php`
- **Lockdown/Cache**: `core/{session-engine,catalog-lockdown,system-cleanup,cache-manager}.php`
- **Search/Beacon**: `core/{search-indexer,beacon-log}.php`, `assets/js/instant-search.js`
- **Frontend**: `frontend/enqueue.php`, `frontend/components/{cart-drawer,whatsapp-button,quick-stock,request-item}.php`, `frontend/{single,archive}/*`
- **JS (0-dep)**: `assets/js/{wa_cart,drawer-ui,delivery-engine,cart-math,order-serializer,quick-stock,request-form}.js`
- **Admin**: `backend/{settings-page,admin-tools,product-editor,taxonomy-ui,bill-generator}.php`, `assets/js/admin-billing.js`
- **Modules**: `modules/{pharmacy,explore,seo}/`
- **Integrations/Build**: `integrations/{ssl-security,wp-all-import}.php`, `scripts/package-plugin.js` (`npm run build`)

## State Keys
- `localStorage`: `swac_cart`, `swac_last_order`, `swac_customer_details`
- `wp_options`: `swac_store_phone`, `swac_store_name`, `swac_city_name`, `swac_free_shipping_at`, `swac_shipping_charge`, `swac_order_disclaimer`, `swac_always_free_shipping_postal_codes`, `swac_delivery_cutoff_hour`, `swac_delivery_gated`, `swac_max_cart_items`, `swac_max_qty_per_item`, `swac_enable_beacon_log`, `swac_beacon_table_version`, `swac_search_index_version`, `swac_explore_cache_version`, `swac_cron_cleaned`, `swac_billing_customers`, `swac_billing_last_no`
- Table (optional): `{$wpdb->prefix}swac_beacon_logs`
