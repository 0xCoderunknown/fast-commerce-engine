<?php
/**
 * 📱 FRONTEND: MINIMAL MOBILE "QUICK PRICE & STOCK" SHORTCODE
 *
 * Shortcode: [swac_quick_stock]
 *
 * Lightweight, Shop-Manager-gated frontend interface for 5-second mobile
 * In/Out of Stock toggles and price updates without navigating wp-admin.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function (): void {
    register_rest_route('swac/v1', '/quick-stock', [
        [
            'methods' => 'GET',
            'callback' => 'swac_quick_stock_list_rest',
            'permission_callback' => function (): bool {
                return current_user_can('manage_woocommerce');
            },
        ],
        [
            'methods' => 'POST',
            'callback' => 'swac_quick_stock_update_rest',
            'permission_callback' => function (): bool {
                return current_user_can('manage_woocommerce');
            },
        ],
    ]);
});

if (!function_exists('swac_quick_stock_list_rest')) {
    /**
     * List published products for the mobile quick stock & price editor.
     *
     * @param WP_REST_Request $request REST request object.
     * @return WP_REST_Response
     */
    function swac_quick_stock_list_rest(WP_REST_Request $request): WP_REST_Response
    {
        if (!function_exists('wc_get_products')) {
            return new WP_REST_Response(['items' => [], 'total' => 0, 'total_pages' => 0], 200);
        }

        $q = sanitize_text_field((string)$request->get_param('q'));
        $page = max(1, (int)$request->get_param('page'));
        $per_page = max(1, min(50, (int)($request->get_param('per_page') ?: 25)));

        $args = [
            'status' => ['publish', 'private'],
            'limit' => $per_page,
            'page' => $page,
            'paginate' => true,
            'orderby' => 'title',
            'order' => 'ASC',
        ];

        if ($q !== '') {
            $args['s'] = $q;
        }

        $results = wc_get_products($args);
        $items = [];

        foreach ($results->products as $product) {
            if (!$product instanceof WC_Product) {
                continue;
            }
            $items[] = [
                'id' => $product->get_id(),
                'name' => $product->get_name(),
                'sku' => $product->get_sku(),
                'regular_price' => $product->get_regular_price(),
                'sale_price' => $product->get_sale_price(),
                'stock_status' => $product->get_stock_status(),
            ];
        }

        return new WP_REST_Response([
            'items' => $items,
            'total' => (int)$results->total,
            'page' => $page,
            'total_pages' => (int)$results->max_num_pages,
        ], 200);
    }
}

if (!function_exists('swac_quick_stock_update_rest')) {
    /**
     * Update product stock status and/or prices via 1-tap mobile REST call.
     *
     * @param WP_REST_Request $request REST request object.
     * @return WP_REST_Response
     */
    function swac_quick_stock_update_rest(WP_REST_Request $request): WP_REST_Response
    {
        if (!function_exists('wc_get_product')) {
            return new WP_REST_Response(['error' => 'WooCommerce unavailable'], 500);
        }

        $body = json_decode((string)$request->get_body(), true);
        if (!is_array($body)) {
            $body = $request->get_params();
        }

        $product_id = absint($body['id'] ?? 0);
        $product = $product_id > 0 ? wc_get_product($product_id) : null;
        if (!$product instanceof WC_Product) {
            return new WP_REST_Response(['error' => 'Product not found'], 404);
        }

        if (isset($body['stock_status'])) {
            $status = sanitize_key((string)$body['stock_status']);
            if (in_array($status, ['instock', 'outofstock', 'onbackorder'], true)) {
                $product->set_stock_status($status);
            }
        }

        if (array_key_exists('regular_price', $body)) {
            $reg = trim((string)$body['regular_price']);
            if ($reg !== '' && !is_numeric($reg)) {
                return new WP_REST_Response(['error' => __('Invalid regular price.', 'fast-commerce-engine')], 400);
            }
            $product->set_regular_price($reg === '' ? '' : (string)max(0, (float)$reg));
        }

        if (array_key_exists('sale_price', $body)) {
            $sale = trim((string)$body['sale_price']);
            if ($sale !== '' && !is_numeric($sale)) {
                return new WP_REST_Response(['error' => __('Invalid sale price.', 'fast-commerce-engine')], 400);
            }
            $product->set_sale_price($sale === '' ? '' : (string)max(0, (float)$sale));
        }

        $product->save();

        if (function_exists('swac_purge_product_cache')) {
            swac_purge_product_cache($product_id);
        }

        return new WP_REST_Response([
            'updated' => true,
            'item' => [
                'id' => $product->get_id(),
                'name' => $product->get_name(),
                'sku' => $product->get_sku(),
                'regular_price' => $product->get_regular_price(),
                'sale_price' => $product->get_sale_price(),
                'stock_status' => $product->get_stock_status(),
            ],
        ], 200);
    }
}

if (!function_exists('swac_quick_stock_shortcode')) {
    /**
     * Render [swac_quick_stock] mobile stock & price manager.
     *
     * @return string
     */
    function swac_quick_stock_shortcode(): string
    {
        if (!is_user_logged_in() || !current_user_can('manage_woocommerce')) {
            $login_url = wp_login_url(get_permalink() ?: home_url('/'));
            return '<div class="swac-qs-denied" style="max-width:480px;margin:24px auto;padding:20px;border:1px solid #e2e8f0;border-radius:10px;text-align:center;">'
                . '<p style="margin:0 0 12px;font-weight:600;">' . esc_html__('Store Manager login required to manage quick stock and prices.', 'fast-commerce-engine') . '</p>'
                . '<a href="' . esc_url($login_url) . '" class="button" style="display:inline-block;padding:10px 18px;background:#0e6b5c;color:#fff;border-radius:6px;text-decoration:none;font-weight:600;">'
                . esc_html__('Log In as Store Manager', 'fast-commerce-engine')
                . '</a></div>';
        }

        if (file_exists(SWAC_PATH . 'assets/css/quick-stock.css')) {
            wp_enqueue_style('swac-quick-stock-style', SWAC_URL . 'assets/css/quick-stock.css', [], SWAC_VERSION);
        }

        if (file_exists(SWAC_PATH . 'assets/js/quick-stock.js')) {
            wp_enqueue_script('swac-quick-stock-script', SWAC_URL . 'assets/js/quick-stock.js', [], SWAC_VERSION, [
                'strategy' => 'defer',
                'in_footer' => true,
            ]);

            $cfg = swac_get_config();
            wp_localize_script('swac-quick-stock-script', 'swacQuickStock', [
                'restUrl' => esc_url_raw(rest_url('swac/v1/quick-stock')),
                'nonce' => wp_create_nonce('wp_rest'),
                'currency' => function_exists('swac_get_currency_symbol') ? swac_get_currency_symbol() : (string)($cfg['currency_symbol'] ?? ''),
            ]);
        }

        ob_start();
        ?>
        <div id="swac-quick-stock-app" class="swac-qs-wrap">
            <div class="swac-qs-header">
                <h2 class="swac-qs-title"><?php echo esc_html__('Quick Stock & Price', 'fast-commerce-engine'); ?></h2>
                <input type="search" id="swac-qs-search" class="swac-qs-search" placeholder="<?php echo esc_attr__('Search product name or SKU...', 'fast-commerce-engine'); ?>" autocomplete="off">
            </div>
            <div id="swac-qs-list" class="swac-qs-list">
                <div class="swac-qs-loading"><?php echo esc_html__('Loading products...', 'fast-commerce-engine'); ?></div>
            </div>
            <div id="swac-qs-pagination" class="swac-qs-pagination" style="display:none;">
                <button type="button" id="swac-qs-prev" class="swac-qs-page-btn"><?php echo esc_html__('← Prev', 'fast-commerce-engine'); ?></button>
                <span id="swac-qs-page-info" class="swac-qs-page-info"></span>
                <button type="button" id="swac-qs-next" class="swac-qs-page-btn"><?php echo esc_html__('Next →', 'fast-commerce-engine'); ?></button>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
    add_shortcode('swac_quick_stock', 'swac_quick_stock_shortcode');
}
