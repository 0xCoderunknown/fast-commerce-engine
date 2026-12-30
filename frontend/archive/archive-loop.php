<?php
/**
 * 📦 FRONTEND ARCHIVE: PRODUCT LOOP TRANSFORMATIONS
 *
 * Replaces standard WooCommerce catalog loop add-to-cart buttons with stateless
 * WhatsApp order actions, injects card pricing, and enforces in-stock sorting.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * 1. Remove Default WooCommerce Sale Flash
 */
add_filter('woocommerce_sale_flash', '__return_null');

/**
 * 2. Loop Add-to-Cart Button -> WhatsApp Add to Order
 */
add_filter('woocommerce_loop_add_to_cart_link', function ($button_html, $product) {
    if (!$product instanceof WC_Product) {
        return $button_html;
    }

    if (!$product->is_in_stock()) {
        $enable_oos = defined('SWAC_ENABLE_OOS_INQUIRY') ? SWAC_ENABLE_OOS_INQUIRY : true;
        if ($enable_oos && function_exists('swac_get_oos_inquiry_url')) {
            $wa_url = swac_get_oos_inquiry_url($product);
            if (!empty($wa_url)) {
                $icon = function_exists('swac_icon_svg') ? swac_icon_svg() : '';
                return sprintf(
                    '<a href="%s" target="_blank" rel="noopener noreferrer" class="button swac-oos-inquiry-btn swac-loop-oos-btn">' .
                    '<span class="swac-btn-icon" aria-hidden="true">%s</span> ' .
                    '<span>%s</span>' .
                    '</a>',
                    esc_url($wa_url),
                    $icon,
                    esc_html__('Ask on WhatsApp', 'fast-commerce-engine')
                );
            }
        }

        return sprintf(
            '<a href="%s" class="button swac-out-of-stock-btn">%s</a>',
            esc_url($product->get_permalink()),
            esc_html__('Out of Stock', 'fast-commerce-engine')
        );
    }

    $price = $product->get_price() ? html_entity_decode(strip_tags((string)wc_price($product->get_price())), ENT_QUOTES, 'UTF-8') : '';
    $name = $product->get_name();
    $url = $product->get_permalink();
    $product_id = $product->get_id();

    $mrp = (float)$product->get_regular_price();
    $sale_price = (float)$product->get_sale_price();
    if ($sale_price <= 0) {
        $sale_price = (float)$product->get_price();
    }
    $is_rx = (bool)apply_filters('swac_product_is_rx', false, $product);
    $button_label = (string)apply_filters('swac_loop_button_text', __('Add to Order', 'fast-commerce-engine'));
    $icon = function_exists('swac_icon_svg') ? swac_icon_svg() : '';

    return sprintf(
        '<a href="%s"
            class="button swac-loop-add"
            data-product-id="%s"
            data-product-name="%s"
            data-product-url="%s"
            data-product-price="%s"
            data-product-mrp="%s"
            data-product-sale-price="%s"
            data-is-rx="%s"
            aria-label="%s"
        >%s %s</a>',
        esc_url($url),
        esc_attr($product_id),
        esc_attr($name),
        esc_url($url),
        esc_attr($price),
        esc_attr($mrp),
        esc_attr($sale_price),
        $is_rx ? '1' : '0',
        esc_attr(sprintf(__('Add %s to order', 'fast-commerce-engine'), $name)),
        $icon,
        esc_html($button_label)
    );
}, 10, 2);

/**
 * 3. Unified Price Display for Loop Cards
 */
add_filter('woocommerce_get_price_html', function ($price_html, $product) {
    static $rendering = false;
    if ($rendering || is_admin() || !$product instanceof WC_Product) {
        return $price_html;
    }

    if (!function_exists('is_product') || !is_product()) {
        if (function_exists('swac_format_price_block_html')) {
            $rendering = true;
            $output = swac_format_price_block_html($product, true);
            $rendering = false;
            return $output;
        }
    }

    return $price_html;
}, 10, 2);

/**
 * 4. Brand Display on Loop Cards
 */
add_action('woocommerce_shop_loop_item_title', function () {
    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $brand_tax = defined('SWAC_TAX_BRAND') ? SWAC_TAX_BRAND : 'product_brand';
    $terms = function_exists('swac_get_product_terms_memoized')
        ? swac_get_product_terms_memoized($product->get_id(), $brand_tax)
        : get_the_terms($product->get_id(), $brand_tax);

    if (!empty($terms) && !is_wp_error($terms)) {
        $brand_name = current($terms)->name;
        echo '<div class="swac-loop-brand-title" style="font-size:12px; color:#64748b; margin-top:2px;">'
            . esc_html($brand_name)
            . '</div>';
    }
}, 15);

/**
 * 5. Stock-First SQL Sorting (In-Stock items appear first)
 */
add_filter('posts_clauses', function ($clauses, $query) {
    if (is_admin() || !$query->is_main_query()) {
        return $clauses;
    }

    if (function_exists('is_shop') && (is_shop() || is_product_taxonomy() || is_product_category())) {
        global $wpdb;

        $join = (string)($clauses['join'] ?? '');
        $orderby = (string)($clauses['orderby'] ?? '');

        if (!str_contains($join, 'wc_product_meta_lookup')) {
            $clauses['join'] .= " LEFT JOIN {$wpdb->wc_product_meta_lookup} AS wc_stock_lookup ON {$wpdb->posts}.ID = wc_stock_lookup.product_id ";
        }

        $stock_order = " CASE WHEN wc_stock_lookup.stock_status = 'instock' THEN 0 ELSE 1 END ASC, ";
        $clauses['orderby'] = $stock_order . $orderby;
    }

    return $clauses;
}, 20, 2);

/**
 * 6. Server-Side ?generic=1 Archive Filter (Pharmacy Module)
 *
 * Intercepts 'generic=1' in 'request' BEFORE WP_Query parses it, because the
 * generic taxonomy is registered as public and WP would otherwise query slug '1'.
 */
add_filter('request', static function (array $vars): array {
    if (isset($vars['generic']) && (string)$vars['generic'] === '1') {
        unset($vars['generic']);
        $vars['swac_generic_only'] = 1;
    }
    return $vars;
}, 1);

add_action('pre_get_posts', function (WP_Query $query): void {
    if (is_admin() || !$query->is_main_query() || (int)$query->get('swac_generic_only') !== 1) {
        return;
    }

    if (!function_exists('swac_is_module_active') || !swac_is_module_active('pharmacy')) {
        return;
    }

    $generic_tax = defined('SWAC_TAX_GENERIC') ? SWAC_TAX_GENERIC : 'generic';
    if (!taxonomy_exists($generic_tax)) {
        return;
    }

    $brand_tax = defined('SWAC_TAX_BRAND') ? SWAC_TAX_BRAND : 'product_brand';
    $salt_tax = defined('SWAC_TAX_SALT') ? SWAC_TAX_SALT : 'composition';
    $pack_size_tax = defined('SWAC_TAX_PACK_SIZE') ? SWAC_TAX_PACK_SIZE : 'pack_size';

    $is_catalog = (
        $query->is_post_type_archive('product') ||
        (function_exists('is_shop') && is_shop()) ||
        $query->is_tax(['product_cat', $brand_tax, $salt_tax, $pack_size_tax]) ||
        ($query->is_search() && $query->get('post_type') === 'product')
    );

    if (!$is_catalog || $query->is_tax($generic_tax)) {
        return;
    }

    $generic_slug = (string)apply_filters('swac_generic_term_slug', 'gen');
    $generic_clause = [
        'taxonomy' => $generic_tax,
        'field' => 'slug',
        'terms' => [$generic_slug],
    ];
    $existing_tax_query = $query->get('tax_query');
    if (is_array($existing_tax_query) && !empty($existing_tax_query)) {
        $query->set('tax_query', [
            'relation' => 'AND',
            $existing_tax_query,
            $generic_clause,
        ]);
    } else {
        $query->set('tax_query', [$generic_clause]);
    }
}, 20);
