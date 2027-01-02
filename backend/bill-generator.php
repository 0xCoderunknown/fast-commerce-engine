<?php
/**
 * 🧾 BACKEND: NON-GST BILL / INVOICE GENERATOR
 *
 * Admin-only, zero-frontend-overhead invoice builder for Fast Commerce Engine.
 * Features:
 *  - Saved repeat customers stored in a single non-autoloaded wp_option (`swac_billing_customers`).
 *  - Sequential invoice counter stored in a non-autoloaded wp_option (`swac_billing_last_no`).
 *  - Private `swac_bill` CPT for draft and issued bill history (zero REST/frontend exposure).
 *  - Instant product autocomplete from the static `swac-search-index.json` (zero extra DB load).
 *  - Editable Qty, MRP, Rate, and Discount % (two-way synced), plus optional Batch/Exp sub-lines.
 *  - Native Print / Save as PDF (A4 Portrait).
 *
 * Customization:
 *  - Filter `swac_billing_store_profile` to supply `logo_url`, `entity`, `address`,
 *    `alt_phone`, `licenses` (array of strings), or `invoice_prefix` (default `INV`).
 *
 * Security & Invariants:
 *  - Loaded strictly inside `is_admin()` (`fast-commerce-engine.php`).
 *  - Capability-gated to `manage_woocommerce`; all mutations require `check_ajax_referer()`.
 *  - Zero WC_Order writes, zero stock mutations, zero sessions/cookies, zero cache impact.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('SWAC_BILLING_CUSTOMERS_OPTION')) {
    define('SWAC_BILLING_CUSTOMERS_OPTION', 'swac_billing_customers');
}
if (!defined('SWAC_BILLING_LAST_NO_OPTION')) {
    define('SWAC_BILLING_LAST_NO_OPTION', 'swac_billing_last_no');
}
if (!defined('SWAC_BILLING_MAX_CUSTOMERS')) {
    define('SWAC_BILLING_MAX_CUSTOMERS', 500);
}
if (!defined('SWAC_BILLING_POST_TYPE')) {
    define('SWAC_BILLING_POST_TYPE', 'swac_bill');
}

/**
 * Registers the private, admin-only CPT for saved draft and issued bills.
 * Never exposed to frontend queries, REST API, sitemaps, or search.
 */
add_action('init', static function (): void {
    register_post_type(SWAC_BILLING_POST_TYPE, [
        'labels' => [
            'name' => __('Bills', 'fast-commerce-engine'),
            'singular_name' => __('Bill', 'fast-commerce-engine'),
        ],
        'public' => false,
        'publicly_queryable' => false,
        'exclude_from_search' => true,
        'show_ui' => false,
        'show_in_menu' => false,
        'show_in_nav_menus' => false,
        'show_in_admin_bar' => false,
        'show_in_rest' => false,
        'query_var' => false,
        'rewrite' => false,
        'has_archive' => false,
        'hierarchical' => false,
        'supports' => ['title'],
        'can_export' => false,
    ]);
});

/**
 * Builds the neutral, filterable store profile used on the invoice sheet.
 *
 * @return array{name: string, entity: string, logo_url: string, address: string, phone: string, alt_phone: string, licenses: array<int, string>, invoice_prefix: string, currency_symbol: string}
 */
function swac_billing_get_store_profile(): array
{
    $cfg = function_exists('swac_get_config') ? swac_get_config() : [];
    $store_name = !empty($cfg['store_name']) ? (string)$cfg['store_name'] : (get_bloginfo('name') ?: __('Store', 'fast-commerce-engine'));
    $store_phone = !empty($cfg['phone_number']) ? (string)$cfg['phone_number'] : '';
    $currency_symbol = function_exists('swac_get_currency_symbol') ? swac_get_currency_symbol() : '$';

    $defaults = [
        'name' => $store_name,
        'entity' => '',
        'logo_url' => '',
        'address' => '',
        'phone' => $store_phone,
        'alt_phone' => '',
        'licenses' => [],
        'invoice_prefix' => 'INV',
        'currency_symbol' => $currency_symbol,
    ];

    $profile = (array)apply_filters('swac_billing_store_profile', $defaults);
    $profile = array_merge($defaults, $profile);
    $profile['logo_url'] = $profile['logo_url'] !== '' ? esc_url_raw((string)$profile['logo_url']) : '';
    $profile['licenses'] = is_array($profile['licenses']) ? array_values(array_filter(array_map('strval', $profile['licenses']))) : [];
    $prefix = preg_replace('/[^A-Za-z0-9]/', '', (string)$profile['invoice_prefix']);
    $profile['invoice_prefix'] = $prefix !== '' ? strtoupper($prefix) : 'INV';

    return $profile;
}

/**
 * Sanitizes a full bill JSON payload for storage in post_content.
 * Preserves customer postal code strictly as string.
 *
 * @param array<string, mixed> $raw
 * @return array<string, mixed>
 */
function swac_billing_sanitize_bill_payload(array $raw): array
{
    $customer_raw = is_array($raw['customer'] ?? null) ? $raw['customer'] : [];
    $customer = [
        'id' => trim(sanitize_key((string)($customer_raw['id'] ?? ''))),
        'name' => trim(sanitize_text_field((string)($customer_raw['name'] ?? ''))),
        'phone' => preg_replace('/[^0-9+\-\s]/', '', trim(sanitize_text_field((string)($customer_raw['phone'] ?? '')))) ?? '',
        'address' => trim(sanitize_textarea_field((string)($customer_raw['address'] ?? ''))),
        'pincode' => (string)preg_replace('/[^A-Za-z0-9\-\s]/', '', (string)($customer_raw['pincode'] ?? '')),
    ];

    $items_raw = is_array($raw['items'] ?? null) ? $raw['items'] : [];
    $items = [];
    foreach (array_slice($items_raw, 0, 200) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $name = trim(sanitize_text_field((string)($row['name'] ?? '')));
        $mrp = max(0.0, (float)($row['mrp'] ?? 0));
        $price = max(0.0, (float)($row['price'] ?? 0));
        if ($name === '' && $mrp <= 0 && $price <= 0) {
            continue;
        }
        $items[] = [
            'name' => $name,
            'batch' => trim(sanitize_text_field((string)($row['batch'] ?? ''))),
            'exp' => trim(sanitize_text_field((string)($row['exp'] ?? ''))),
            'qty' => max(0.0, (float)($row['qty'] ?? 1)),
            'mrp' => round($mrp, 2),
            'disc' => max(0.0, min(100.0, round((float)($row['disc'] ?? 0), 2))),
            'price' => round($price, 2),
        ];
    }

    $date_raw = trim(sanitize_text_field((string)($raw['date'] ?? '')));
    $date_iso = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_raw) ? $date_raw : wp_date('Y-m-d');

    $subtotal = 0.0;
    foreach ($items as $it) {
        $subtotal += round($it['qty'] * $it['price'], 2);
    }
    $subtotal = round($subtotal, 2);
    $delivery = max(0.0, round((float)($raw['delivery'] ?? 0), 2));
    $grand = round($subtotal + $delivery, 2);

    return [
        'invoiceNo' => trim(sanitize_text_field((string)($raw['invoiceNo'] ?? ''))) ?: 'DRAFT',
        'dateIso' => $date_iso,
        'paper' => 'A4',
        'note' => trim(sanitize_text_field((string)($raw['note'] ?? ''))),
        'delivery' => $delivery,
        'customer' => $customer,
        'items' => $items,
        'subtotal' => $subtotal,
        'grand' => $grand,
    ];
}

/**
 * Builds a concise human-readable label for a saved bill post_title.
 *
 * @param array<string, mixed> $payload
 */
function swac_billing_build_post_title(array $payload, string $status): string
{
    $profile = swac_billing_get_store_profile();
    $sym = $profile['currency_symbol'];
    $prefix = $status === 'draft' ? '[Draft] ' : '';
    $inv = (string)($payload['invoiceNo'] ?? 'DRAFT');
    $cust = trim((string)($payload['customer']['name'] ?? ''));
    if ($cust === '') {
        $cust = __('Walk-in', 'fast-commerce-engine');
    }
    $grand = number_format((float)round((float)($payload['grand'] ?? 0), 2), 2, '.', ',');
    return sprintf('%s%s — %s — %s%s', $prefix, $inv, $cust, $sym, $grand);
}

/**
 * Lists recent saved draft & issued bills (lightweight, single query).
 *
 * @return array<int, array{id: int, status: string, title: string, modified: string}>
 */
function swac_billing_list_bills(int $limit = 100): array
{
    $posts = get_posts([
        'post_type' => SWAC_BILLING_POST_TYPE,
        'post_status' => ['draft', 'publish'],
        'posts_per_page' => max(1, min(300, $limit)),
        'orderby' => 'modified',
        'order' => 'DESC',
        'no_found_rows' => true,
    ]);

    $out = [];
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        $out[] = [
            'id' => (int)$post->ID,
            'status' => (string)$post->post_status,
            'title' => (string)$post->post_title,
            'modified' => (string)$post->post_modified,
        ];
    }
    return $out;
}

/**
 * Formats an integer sequence counter into an invoice number (e.g. INV-2026-0001).
 */
function swac_billing_format_invoice_no(int $seq, ?string $year = null, ?string $prefix = null): string
{
    $seq = max(1, $seq);
    $year = $year ?: (function_exists('wp_date') ? wp_date('Y') : gmdate('Y'));
    if ($prefix === null) {
        $profile = swac_billing_get_store_profile();
        $prefix = $profile['invoice_prefix'];
    }
    $clean_prefix = preg_replace('/[^A-Za-z0-9]/', '', $prefix);
    $clean_prefix = $clean_prefix !== '' ? strtoupper($clean_prefix) : 'INV';
    return sprintf('%s-%s-%04d', $clean_prefix, $year, $seq);
}

/**
 * Sanitizes a single saved customer record.
 * Preserves postal code strictly as string.
 *
 * @param array<string, mixed> $raw
 * @return array{id: string, name: string, phone: string, address: string, pincode: string}|null
 */
function swac_billing_sanitize_customer(array $raw): ?array
{
    $name = trim(sanitize_text_field((string)($raw['name'] ?? '')));
    if ($name === '') {
        return null;
    }

    $phone_raw = trim(sanitize_text_field((string)($raw['phone'] ?? '')));
    $phone = preg_replace('/[^0-9+\-\s]/', '', $phone_raw) ?? '';
    $address = trim(sanitize_textarea_field((string)($raw['address'] ?? '')));
    $pincode = (string)preg_replace('/[^A-Za-z0-9\-\s]/', '', (string)($raw['pincode'] ?? ''));

    $id = trim(sanitize_key((string)($raw['id'] ?? '')));
    if ($id === '') {
        $id = 'c_' . strtolower(wp_generate_password(10, false, false));
    }

    return [
        'id' => $id,
        'name' => $name,
        'phone' => $phone,
        'address' => $address,
        'pincode' => $pincode,
    ];
}

/**
 * Retrieves saved customers from the non-autoloaded wp_option.
 *
 * @return array<int, array{id: string, name: string, phone: string, address: string, pincode: string}>
 */
function swac_billing_get_customers(): array
{
    $stored = get_option(SWAC_BILLING_CUSTOMERS_OPTION, []);
    if (!is_array($stored)) {
        return [];
    }

    $clean = [];
    foreach ($stored as $row) {
        if (!is_array($row)) {
            continue;
        }
        $item = swac_billing_sanitize_customer($row);
        if ($item !== null) {
            $clean[] = $item;
        }
    }

    usort($clean, static function (array $a, array $b): int {
        return strcasecmp($a['name'], $b['name']);
    });

    return $clean;
}

/**
 * Persists saved customers list (autoload = false so frontend stays zero-overhead).
 *
 * @param array<int, array{id: string, name: string, phone: string, address: string, pincode: string}> $customers
 */
function swac_billing_save_customers(array $customers): bool
{
    $trimmed = array_slice(array_values($customers), 0, SWAC_BILLING_MAX_CUSTOMERS);
    return update_option(SWAC_BILLING_CUSTOMERS_OPTION, $trimmed, false);
}

/**
 * Returns the next preview invoice number without incrementing the counter.
 */
function swac_billing_peek_next_invoice_no(): string
{
    $last = (int)get_option(SWAC_BILLING_LAST_NO_OPTION, 0);
    return swac_billing_format_invoice_no($last + 1);
}

/**
 * Increments and persists the sequential invoice counter (autoload = false).
 */
function swac_billing_consume_next_invoice_no(): string
{
    global $wpdb;
    $option = SWAC_BILLING_LAST_NO_OPTION;

    // Seed row atomically if absent (autoload = 'no')
    $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'no')",
        $option
    ));

    // Atomic increment to avoid duplicate invoice numbers under concurrency
    $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1) WHERE option_name = %s",
        $option
    ));
    $next = (int)$wpdb->get_var('SELECT LAST_INSERT_ID()');
    wp_cache_delete($option, 'options');

    if ($next < 1) {
        $next = (int)get_option($option, 0) + 1;
        update_option($option, $next, false);
    }

    return swac_billing_format_invoice_no($next);
}

/**
 * Renders the WooCommerce -> Bill Generator admin screen.
 */
function swac_render_bill_generator_page(): void
{
    if (!current_user_can('manage_woocommerce')) {
        echo '<div class="wrap"><p>' . esc_html__('Access Denied: Insufficient Privileges.', 'fast-commerce-engine') . '</p></div>';
        return;
    }

    $profile = swac_billing_get_store_profile();
    $sym = $profile['currency_symbol'];
    ?>
    <div class="wrap swac-bill-wrap">
        <div class="swac-bill-toolbar">
            <div class="swac-bill-toolbar-row">
                <div class="swac-bill-group">
                    <select id="swac-bill-customer-select" aria-label="<?php esc_attr_e('Select saved customer', 'fast-commerce-engine'); ?>">
                        <option value=""><?php esc_html_e('Saved Customers (0)', 'fast-commerce-engine'); ?></option>
                    </select>
                    <button type="button" class="button" id="swac-bill-save-customer" title="<?php esc_attr_e('Save or update current customer details', 'fast-commerce-engine'); ?>"><?php esc_html_e('Save', 'fast-commerce-engine'); ?></button>
                    <button type="button" class="button button-link-delete" id="swac-bill-delete-customer" disabled title="<?php esc_attr_e('Delete selected customer', 'fast-commerce-engine'); ?>"><?php esc_html_e('Delete', 'fast-commerce-engine'); ?></button>
                    <button type="button" class="button" id="swac-bill-new-customer" title="<?php esc_attr_e('Clear customer fields', 'fast-commerce-engine'); ?>"><?php esc_html_e('New', 'fast-commerce-engine'); ?></button>
                </div>
                <div class="swac-bill-group">
                    <select id="swac-bill-history-select" aria-label="<?php esc_attr_e('Load saved draft or past bill', 'fast-commerce-engine'); ?>">
                        <option value=""><?php esc_html_e('Recent Bills (0)', 'fast-commerce-engine'); ?></option>
                    </select>
                    <button type="button" class="button" id="swac-bill-save-draft" title="<?php esc_attr_e('Save current bill as draft to resume later', 'fast-commerce-engine'); ?>"><?php esc_html_e('Save Draft', 'fast-commerce-engine'); ?></button>
                    <button type="button" class="button button-link-delete" id="swac-bill-delete-bill" disabled title="<?php esc_attr_e('Delete currently loaded saved bill', 'fast-commerce-engine'); ?>"><?php esc_html_e('Delete Bill', 'fast-commerce-engine'); ?></button>
                </div>
            </div>
            <div class="swac-bill-toolbar-row swac-bill-toolbar-row--actions">
                <div class="swac-bill-group">
                    <button type="button" class="button button-primary" id="swac-bill-print-btn"><?php esc_html_e('Print / Save PDF', 'fast-commerce-engine'); ?></button>
                    <button type="button" class="button button-link-delete" id="swac-bill-clear-btn"><?php esc_html_e('Clear Bill', 'fast-commerce-engine'); ?></button>
                </div>
                <div class="swac-bill-group swac-bill-group--status">
                    <span id="swac-bill-active-state" hidden></span>
                    <span class="swac-bill-status" id="swac-bill-status" role="status" aria-live="polite"></span>
                </div>
            </div>
        </div>

        <div class="swac-bill-sheet">
            <div class="swac-sheet-top">
                <div class="swac-sheet-brand">
                    <div class="swac-sheet-brand-head">
                        <?php if ($profile['logo_url'] !== '') : ?>
                            <img src="<?php echo esc_url($profile['logo_url']); ?>" alt="<?php echo esc_attr($profile['name']); ?>" class="swac-sheet-logo" onerror="this.style.display='none';this.nextElementSibling.style.display='block';">
                            <div class="swac-sheet-store-name" style="display:none;"><?php echo esc_html($profile['name']); ?></div>
                        <?php else : ?>
                            <div class="swac-sheet-store-name"><?php echo esc_html($profile['name']); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ($profile['entity'] !== '') : ?>
                        <div class="swac-sheet-store-meta swac-sheet-store-subline"><?php echo esc_html($profile['entity']); ?></div>
                    <?php endif; ?>
                    <?php if ($profile['address'] !== '') : ?>
                        <div class="swac-sheet-store-meta"><?php echo esc_html($profile['address']); ?></div>
                    <?php endif; ?>
                    <?php if ($profile['phone'] !== '' || $profile['alt_phone'] !== '') : ?>
                        <?php $phones = array_filter([$profile['phone'], $profile['alt_phone']]); ?>
                        <div class="swac-sheet-store-meta"><?php echo esc_html__('Phone / WhatsApp:', 'fast-commerce-engine') . ' ' . esc_html(implode(' / ', $phones)); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($profile['licenses'])) : ?>
                        <div class="swac-sheet-store-lic"><?php echo esc_html(implode(' | ', $profile['licenses'])); ?></div>
                    <?php endif; ?>
                </div>
                <div class="swac-sheet-meta">
                    <div class="swac-sheet-title"><?php esc_html_e('INVOICE', 'fast-commerce-engine'); ?></div>
                    <div class="swac-sheet-subtitle"><?php esc_html_e('Non-GST Bill of Supply', 'fast-commerce-engine'); ?></div>
                    <div class="swac-sheet-kv">
                        <span><?php esc_html_e('No:', 'fast-commerce-engine'); ?></span>
                        <input type="text" id="swac-bill-no" class="swac-inline-input swac-w-no" value="<?php echo esc_attr(swac_billing_peek_next_invoice_no()); ?>">
                    </div>
                    <div class="swac-sheet-kv">
                        <span><?php esc_html_e('Date:', 'fast-commerce-engine'); ?></span>
                        <input type="date" id="swac-bill-date" class="swac-inline-input" value="<?php echo esc_attr(wp_date('Y-m-d')); ?>">
                    </div>
                </div>
            </div>

            <div class="swac-sheet-billto">
                <div class="swac-sheet-sec-label"><?php esc_html_e('BILL TO', 'fast-commerce-engine'); ?></div>
                <input type="hidden" id="swac-bill-customer-id" value="">
                <div class="swac-sheet-bt-row">
                    <input type="text" id="swac-bill-customer-name" class="swac-inline-input swac-bt-name" placeholder="<?php esc_attr_e('Customer name', 'fast-commerce-engine'); ?>">
                    <input type="text" id="swac-bill-customer-phone" class="swac-inline-input swac-bt-phone" placeholder="<?php esc_attr_e('Phone number', 'fast-commerce-engine'); ?>">
                    <input type="text" id="swac-bill-customer-pincode" class="swac-inline-input swac-bt-pin" maxlength="12" placeholder="<?php esc_attr_e('Postal code', 'fast-commerce-engine'); ?>">
                </div>
                <textarea id="swac-bill-customer-address" class="swac-inline-input swac-bt-addr" rows="2" placeholder="<?php esc_attr_e('Customer address / landmark / area', 'fast-commerce-engine'); ?>"></textarea>
            </div>

            <div class="swac-sheet-table-wrap">
                <table class="swac-sheet-table">
                    <thead>
                        <tr>
                            <th class="col-idx">#</th>
                            <th class="col-name"><?php esc_html_e('Item', 'fast-commerce-engine'); ?></th>
                            <th class="col-qty"><?php esc_html_e('Qty', 'fast-commerce-engine'); ?></th>
                            <th class="col-num"><?php echo esc_html(sprintf(__('MRP (%s)', 'fast-commerce-engine'), $sym)); ?></th>
                            <th class="col-disc"><?php esc_html_e('Disc %', 'fast-commerce-engine'); ?></th>
                            <th class="col-num"><?php echo esc_html(sprintf(__('Rate (%s)', 'fast-commerce-engine'), $sym)); ?></th>
                            <th class="col-amt"><?php echo esc_html(sprintf(__('Amount (%s)', 'fast-commerce-engine'), $sym)); ?></th>
                            <th class="col-act"></th>
                        </tr>
                    </thead>
                    <tbody id="swac-bill-items-body"></tbody>
                </table>
            </div>

            <div class="swac-sheet-bottom">
                <div class="swac-sheet-note-box">
                    <div class="swac-sheet-sec-label"><?php esc_html_e('NOTE', 'fast-commerce-engine'); ?></div>
                    <input type="text" id="swac-bill-note" class="swac-inline-input swac-note-input" placeholder="<?php esc_attr_e('Optional note (delivery instructions, courier, etc.)', 'fast-commerce-engine'); ?>">
                    <div id="swac-bill-savings-pill" class="swac-sheet-savings-pill" hidden></div>
                </div>
                <div class="swac-sheet-totals">
                    <div class="swac-t-row">
                        <span><?php esc_html_e('Subtotal', 'fast-commerce-engine'); ?></span>
                        <strong id="swac-bill-subtotal"><?php echo esc_html($sym . '0.00'); ?></strong>
                    </div>
                    <div class="swac-t-row">
                        <span class="swac-deliv-label">
                            <?php esc_html_e('Delivery', 'fast-commerce-engine'); ?>
                            <button type="button" class="swac-mini-btn" id="swac-bill-auto-delivery" title="<?php esc_attr_e('Recalculate from delivery rule', 'fast-commerce-engine'); ?>"><?php esc_html_e('Auto', 'fast-commerce-engine'); ?></button>
                        </span>
                        <span class="swac-deliv-input-wrap">
                            <?php echo esc_html($sym); ?><input type="number" id="swac-bill-delivery" class="swac-inline-input swac-deliv-input" min="0" step="1" value="0">
                        </span>
                    </div>
                    <div id="swac-bill-zone-hint" class="swac-zone-hint"></div>
                    <div class="swac-t-row is-grand">
                        <span><?php esc_html_e('Grand Total', 'fast-commerce-engine'); ?></span>
                        <strong id="swac-bill-grand"><?php echo esc_html($sym . '0'); ?></strong>
                    </div>
                </div>
            </div>

            <div class="swac-sheet-footer">
                <?php echo esc_html(sprintf(__('Thank you for ordering with %s! • Computer-generated invoice.', 'fast-commerce-engine'), $profile['name'])); ?>
            </div>
        </div>
    </div>
    <?php
}

// ── Admin Menu & Asset Registration ──────────────────────────────────────────

add_action('admin_menu', static function (): void {
    add_submenu_page(
        'woocommerce',
        __('Bill Generator', 'fast-commerce-engine'),
        __('Bill Generator', 'fast-commerce-engine'),
        'manage_woocommerce',
        'swac-bill-generator',
        'swac_render_bill_generator_page'
    );
}, 98);

add_action('admin_enqueue_scripts', static function (string $hook): void {
    if ($hook !== 'woocommerce_page_swac-bill-generator') {
        return;
    }

    $css_file = SWAC_PATH . 'assets/css/admin-billing.css';
    $css_ver = file_exists($css_file) ? (string)filemtime($css_file) : SWAC_VERSION;
    wp_enqueue_style(
        'swac-admin-billing',
        SWAC_URL . 'assets/css/admin-billing.css',
        [],
        $css_ver
    );

    $js_file = SWAC_PATH . 'assets/js/admin-billing.js';
    $js_ver = file_exists($js_file) ? (string)filemtime($js_file) : SWAC_VERSION;
    wp_enqueue_script(
        'swac-admin-billing',
        SWAC_URL . 'assets/js/admin-billing.js',
        [],
        $js_ver,
        true
    );

    $cfg = function_exists('swac_get_config') ? swac_get_config() : [];
    $zones_data = function_exists('swac_get_delivery_zones') ? swac_get_delivery_zones() : [];
    $zones_map = isset($zones_data['zones']) && is_array($zones_data['zones']) ? $zones_data['zones'] : $zones_data;
    $same_day_pins = !empty($zones_map['same_day']['pincodes'])
        ? array_map('strval', array_keys((array)$zones_map['same_day']['pincodes']))
        : [];
    $outskirts_pins = !empty($zones_map['outskirts']['pincodes'])
        ? array_map('strval', array_keys((array)$zones_map['outskirts']['pincodes']))
        : [];
    $always_free_pins = !empty($cfg['always_free_shipping_postal_codes']) && is_array($cfg['always_free_shipping_postal_codes'])
        ? array_map('strval', $cfg['always_free_shipping_postal_codes'])
        : [];

    $profile = swac_billing_get_store_profile();

    wp_localize_script('swac-admin-billing', 'swacBilling', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('swac_billing_nonce'),
        'searchIndexUrl' => function_exists('swac_get_search_index_url') ? swac_get_search_index_url() : '',
        'locale' => str_replace('_', '-', get_locale()),
        'store' => [
            'name' => $profile['name'],
            'entity' => $profile['entity'],
            'logoUrl' => $profile['logo_url'],
            'phone' => $profile['phone'],
            'altPhone' => $profile['alt_phone'],
            'address' => $profile['address'],
            'licenses' => $profile['licenses'],
            'invoicePrefix' => $profile['invoice_prefix'],
            'currencySymbol' => $profile['currency_symbol'],
        ],
        'shipping' => [
            'freeAt' => isset($cfg['free_shipping_at']) ? (float)$cfg['free_shipping_at'] : 0.0,
            'charge' => isset($cfg['shipping_charge']) ? (float)$cfg['shipping_charge'] : 0.0,
            'alwaysFreePins' => $always_free_pins,
            'sameDayPins' => $same_day_pins,
            'outskirtsPins' => $outskirts_pins,
        ],
        'customers' => swac_billing_get_customers(),
        'bills' => swac_billing_list_bills(100),
        'nextInvoiceNo' => swac_billing_peek_next_invoice_no(),
        'today' => wp_date('Y-m-d'),
    ]);
});

// ── AJAX Handlers (Strictly Admin + Nonce Protected) ─────────────────────────

add_action('wp_ajax_swac_billing_save_customer', static function (): void {
    check_ajax_referer('swac_billing_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => __('Insufficient permissions.', 'fast-commerce-engine')], 403);
    }

    $record = swac_billing_sanitize_customer([
        'id' => wp_unslash($_POST['id'] ?? ''),
        'name' => wp_unslash($_POST['name'] ?? ''),
        'phone' => wp_unslash($_POST['phone'] ?? ''),
        'address' => wp_unslash($_POST['address'] ?? ''),
        'pincode' => wp_unslash($_POST['pincode'] ?? ''),
    ]);

    if ($record === null) {
        wp_send_json_error(['message' => __('Customer name is required.', 'fast-commerce-engine')], 400);
    }

    $customers = swac_billing_get_customers();
    $found = false;
    foreach ($customers as $i => $existing) {
        if ($existing['id'] === $record['id']) {
            $customers[$i] = $record;
            $found = true;
            break;
        }
    }
    if (!$found) {
        if (count($customers) >= SWAC_BILLING_MAX_CUSTOMERS) {
            wp_send_json_error(['message' => sprintf(__('Maximum limit of %d saved customers reached.', 'fast-commerce-engine'), SWAC_BILLING_MAX_CUSTOMERS)], 400);
        }
        $customers[] = $record;
    }

    swac_billing_save_customers($customers);

    wp_send_json_success([
        'customer' => $record,
        'customers' => swac_billing_get_customers(),
        'message' => $found ? __('Customer updated.', 'fast-commerce-engine') : __('Customer saved.', 'fast-commerce-engine'),
    ]);
});

add_action('wp_ajax_swac_billing_delete_customer', static function (): void {
    check_ajax_referer('swac_billing_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => __('Insufficient permissions.', 'fast-commerce-engine')], 403);
    }

    $id = sanitize_key((string)wp_unslash($_POST['id'] ?? ''));
    if ($id === '') {
        wp_send_json_error(['message' => __('Invalid customer ID.', 'fast-commerce-engine')], 400);
    }

    $customers = array_values(array_filter(
        swac_billing_get_customers(),
        static fn(array $c): bool => $c['id'] !== $id
    ));

    swac_billing_save_customers($customers);

    wp_send_json_success([
        'customers' => $customers,
        'message' => __('Customer deleted.', 'fast-commerce-engine'),
    ]);
});

add_action('wp_ajax_swac_billing_next_invoice_no', static function (): void {
    check_ajax_referer('swac_billing_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => __('Insufficient permissions.', 'fast-commerce-engine')], 403);
    }

    $invoice_no = swac_billing_consume_next_invoice_no();
    wp_send_json_success([
        'invoiceNo' => $invoice_no,
        'message' => sprintf(__('Reserved %s', 'fast-commerce-engine'), $invoice_no),
    ]);
});

add_action('wp_ajax_swac_billing_save_bill', static function (): void {
    check_ajax_referer('swac_billing_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => __('Insufficient permissions.', 'fast-commerce-engine')], 403);
    }

    $raw_json = (string)wp_unslash($_POST['payload'] ?? '');
    $decoded = json_decode($raw_json, true);
    if (!is_array($decoded)) {
        wp_send_json_error(['message' => __('Invalid bill payload.', 'fast-commerce-engine')], 400);
    }

    $status = ((string)wp_unslash($_POST['status'] ?? 'draft')) === 'publish' ? 'publish' : 'draft';
    $bill_id = (int)($_POST['id'] ?? 0);

    $payload = swac_billing_sanitize_bill_payload($decoded);
    if (empty($payload['items'])) {
        wp_send_json_error(['message' => __('Add at least one item before saving.', 'fast-commerce-engine')], 400);
    }

    $post_data = [
        'post_type' => SWAC_BILLING_POST_TYPE,
        'post_status' => $status,
        'post_title' => swac_billing_build_post_title($payload, $status),
        'post_content' => '',
    ];

    if ($bill_id > 0 && get_post_type($bill_id) === SWAC_BILLING_POST_TYPE) {
        $post_data['ID'] = $bill_id;
        $saved_id = wp_update_post($post_data, true);
    } else {
        $saved_id = wp_insert_post($post_data, true);
    }

    if (is_wp_error($saved_id) || !$saved_id) {
        wp_send_json_error(['message' => __('Could not save bill.', 'fast-commerce-engine')], 500);
    }

    // Store JSON in post meta so Shop Managers without unfiltered_html never trigger kses corruption
    update_post_meta((int)$saved_id, '_swac_bill_payload', wp_slash((string)wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));

    wp_send_json_success([
        'id' => (int)$saved_id,
        'status' => $status,
        'bills' => swac_billing_list_bills(100),
        'message' => $status === 'draft' ? __('Draft saved.', 'fast-commerce-engine') : __('Bill saved to history.', 'fast-commerce-engine'),
    ]);
});

add_action('wp_ajax_swac_billing_get_bill', static function (): void {
    check_ajax_referer('swac_billing_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => __('Insufficient permissions.', 'fast-commerce-engine')], 403);
    }

    $bill_id = (int)($_POST['id'] ?? 0);
    $post = $bill_id > 0 ? get_post($bill_id) : null;
    if (!$post instanceof WP_Post || $post->post_type !== SWAC_BILLING_POST_TYPE) {
        wp_send_json_error(['message' => __('Bill not found.', 'fast-commerce-engine')], 404);
    }

    $raw_meta = get_post_meta((int)$post->ID, '_swac_bill_payload', true);
    $raw_payload = is_string($raw_meta) && $raw_meta !== '' ? $raw_meta : (string)$post->post_content;
    $payload = json_decode($raw_payload, true);
    if (!is_array($payload)) {
        wp_send_json_error(['message' => __('Saved bill data is unreadable.', 'fast-commerce-engine')], 500);
    }

    wp_send_json_success([
        'id' => (int)$post->ID,
        'status' => (string)$post->post_status,
        'payload' => $payload,
    ]);
});

add_action('wp_ajax_swac_billing_delete_bill', static function (): void {
    check_ajax_referer('swac_billing_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => __('Insufficient permissions.', 'fast-commerce-engine')], 403);
    }

    $bill_id = (int)($_POST['id'] ?? 0);
    if ($bill_id <= 0 || get_post_type($bill_id) !== SWAC_BILLING_POST_TYPE) {
        wp_send_json_error(['message' => __('Invalid bill ID.', 'fast-commerce-engine')], 400);
    }

    wp_delete_post($bill_id, true);

    wp_send_json_success([
        'bills' => swac_billing_list_bills(100),
        'message' => __('Bill deleted.', 'fast-commerce-engine'),
    ]);
});

// ── WordPress Privacy Tools Integration (Exporter & Eraser) ─────────────────

/**
 * Read a bill post's JSON payload from meta (canonical) with legacy post_content fallback.
 *
 * @param WP_Post $post Bill post object.
 * @return array<string, mixed>|null
 */
function swac_billing_read_post_payload(WP_Post $post): ?array
{
    $raw_meta = get_post_meta((int)$post->ID, '_swac_bill_payload', true);
    $raw_payload = (is_string($raw_meta) && $raw_meta !== '') ? $raw_meta : (string)$post->post_content;
    $payload = json_decode($raw_payload, true);
    return is_array($payload) ? $payload : null;
}

/**
 * Match a customer identifier (phone digits or exact name) against saved billing records.
 * Saved billing records store name/phone/address/pincode (no email field).
 *
 * @param array<string, mixed> $customer Customer record.
 * @param string $needle Identifier entered in Tools -> Export/Erase Personal Data.
 * @return bool
 */
function swac_billing_match_identifier(array $customer, string $needle): bool
{
    $needle_clean = strtolower(trim($needle));
    if ($needle_clean === '') {
        return false;
    }

    $needle_digits = preg_replace('/\D/', '', $needle_clean) ?? '';
    $phone_digits = preg_replace('/\D/', '', (string)($customer['phone'] ?? '')) ?? '';

    if (strlen($needle_digits) >= 7 && $phone_digits !== '' && str_contains($phone_digits, $needle_digits)) {
        return true;
    }

    $name = strtolower(trim((string)($customer['name'] ?? '')));
    return $name !== '' && $name === $needle_clean;
}

add_filter('wp_privacy_personal_data_exporters', static function (array $exporters): array {
    $exporters['swac-billing'] = [
        'exporter_friendly_name' => __('Fast Commerce Billing Records', 'fast-commerce-engine'),
        'callback' => static function (string $identifier, int $page = 1): array {
            $export_items = [];

            if ($page === 1) {
                foreach (swac_billing_get_customers() as $c) {
                    if (!swac_billing_match_identifier($c, $identifier)) {
                        continue;
                    }
                    $export_items[] = [
                        'group_id' => 'swac-billing-customers',
                        'group_label' => __('Saved Billing Customers', 'fast-commerce-engine'),
                        'item_id' => 'swac-customer-' . $c['id'],
                        'data' => [
                            ['name' => 'Name', 'value' => $c['name']],
                            ['name' => 'Phone', 'value' => $c['phone']],
                            ['name' => 'Address', 'value' => $c['address']],
                            ['name' => 'Postal Code', 'value' => $c['pincode']],
                        ],
                    ];
                }
            }

            $posts = get_posts([
                'post_type' => SWAC_BILLING_POST_TYPE,
                'post_status' => ['draft', 'publish'],
                'posts_per_page' => 200,
                'paged' => max(1, $page),
                'orderby' => 'ID',
                'order' => 'ASC',
                'no_found_rows' => true,
            ]);

            foreach ($posts as $post) {
                if (!$post instanceof WP_Post) {
                    continue;
                }
                $payload = swac_billing_read_post_payload($post);
                if (!is_array($payload) || !is_array($payload['customer'] ?? null)) {
                    continue;
                }
                if (!swac_billing_match_identifier($payload['customer'], $identifier)) {
                    continue;
                }
                $c = $payload['customer'];
                $export_items[] = [
                    'group_id' => 'swac-billing-invoices',
                    'group_label' => __('Bills & Drafts', 'fast-commerce-engine'),
                    'item_id' => 'swac-bill-' . $post->ID,
                    'data' => [
                        ['name' => 'Invoice No', 'value' => (string)($payload['invoiceNo'] ?? '')],
                        ['name' => 'Status', 'value' => (string)$post->post_status],
                        ['name' => 'Date', 'value' => (string)($payload['dateIso'] ?? '')],
                        ['name' => 'Name', 'value' => (string)($c['name'] ?? '')],
                        ['name' => 'Phone', 'value' => (string)($c['phone'] ?? '')],
                        ['name' => 'Address', 'value' => (string)($c['address'] ?? '')],
                        ['name' => 'Postal Code', 'value' => (string)($c['pincode'] ?? '')],
                        ['name' => 'Grand Total', 'value' => (string)($payload['grand'] ?? '')],
                    ],
                ];
            }

            return [
                'data' => $export_items,
                'done' => count($posts) < 200,
            ];
        },
    ];
    return $exporters;
});

add_filter('wp_privacy_personal_data_erasers', static function (array $erasers): array {
    $erasers['swac-billing'] = [
        'eraser_friendly_name' => __('Fast Commerce Billing Records', 'fast-commerce-engine'),
        'callback' => static function (string $identifier, int $page = 1): array {
            $items_removed = false;
            $items_retained = false;
            $messages = [];

            if ($page === 1) {
                $existing = swac_billing_get_customers();
                $filtered = array_values(array_filter(
                    $existing,
                    static fn(array $c): bool => !swac_billing_match_identifier($c, $identifier)
                ));
                if (count($filtered) < count($existing)) {
                    swac_billing_save_customers($filtered);
                    $items_removed = true;
                }
            }

            // Advance offset only across non-deleted rows so deleting drafts never shifts
            // pagination and skips subsequent bills. Runs in bounded 200-row batches on page 1.
            $offset = 0;
            $batch_size = 200;
            $max_batches = 25;
            for ($b = 0; $b < $max_batches; $b++) {
                $posts = get_posts([
                    'post_type' => SWAC_BILLING_POST_TYPE,
                    'post_status' => ['draft', 'publish'],
                    'posts_per_page' => $batch_size,
                    'offset' => $offset,
                    'orderby' => 'ID',
                    'order' => 'ASC',
                    'no_found_rows' => true,
                ]);

                if (empty($posts)) {
                    break;
                }

                $deleted_in_batch = 0;
                foreach ($posts as $post) {
                    if (!$post instanceof WP_Post) {
                        continue;
                    }
                    $payload = swac_billing_read_post_payload($post);
                    if (!is_array($payload) || !is_array($payload['customer'] ?? null)) {
                        continue;
                    }
                    if (!swac_billing_match_identifier($payload['customer'], $identifier)) {
                        continue;
                    }
                    if ($post->post_status === 'draft') {
                        wp_delete_post((int)$post->ID, true);
                        $items_removed = true;
                        $deleted_in_batch++;
                    } else {
                        $items_retained = true;
                        $invoice_label = (string)($payload['invoiceNo'] ?? ('#' . $post->ID));
                        $default_msg = sprintf(
                            __('Issued bill %s retained for statutory tax and record-keeping requirements.', 'fast-commerce-engine'),
                            $invoice_label
                        );
                        $messages[] = (string)apply_filters('swac_billing_retention_message', $default_msg, $invoice_label, $post);
                    }
                }

                if (count($posts) < $batch_size) {
                    break;
                }
                $offset += count($posts) - $deleted_in_batch;
            }

            return [
                'items_removed' => $items_removed,
                'items_retained' => $items_retained,
                'messages' => array_values(array_unique($messages)),
                'done' => true,
            ];
        },
    ];
    return $erasers;
});
