<?php
/**
 * ⚙️ BACKEND: WP-ADMIN SETTINGS PAGE (NO-CODE STORE SETUP)
 *
 * Adds WooCommerce → WhatsApp Commerce settings page in wp-admin so store owners
 * can configure WhatsApp phone, store name, shipping thresholds, postal codes,
 * cutoff hours, order limits, and optional Beacon Log without editing PHP files.
 *
 * Constants in core/config.php and features.php act as defaults when DB options
 * are not yet saved.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('swac_register_admin_settings_menu')) {
    add_action('admin_menu', 'swac_register_admin_settings_menu', 60);

    /**
     * Register the WhatsApp Commerce submenu under WooCommerce.
     */
    function swac_register_admin_settings_menu(): void
    {
        add_submenu_page(
            'woocommerce',
            __('WhatsApp Commerce', 'woocommerce-whatsapp-commerce'),
            __('WhatsApp Commerce', 'woocommerce-whatsapp-commerce'),
            'manage_woocommerce',
            'swac-settings',
            'swac_render_settings_page'
        );
    }
}

if (!function_exists('swac_register_settings_fields')) {
    add_action('admin_init', 'swac_register_settings_fields');
    add_filter('option_page_capability_swac_settings', function (): string {
        return 'manage_woocommerce';
    });

    /**
     * Register WordPress options for no-code configuration.
     */
    function swac_register_settings_fields(): void
    {
        $group = 'swac_settings';

        register_setting($group, 'swac_store_phone', [
            'type' => 'string',
            'sanitize_callback' => function ($val): string {
                return preg_replace('/[^0-9]/', '', (string)$val);
            },
        ]);
        register_setting($group, 'swac_store_name', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        register_setting($group, 'swac_city_name', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        register_setting($group, 'swac_order_disclaimer', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ]);

        register_setting($group, 'swac_free_shipping_at', [
            'type' => 'number',
            'sanitize_callback' => function ($val): float {
                return max(0.0, (float)$val);
            },
        ]);
        register_setting($group, 'swac_shipping_charge', [
            'type' => 'number',
            'sanitize_callback' => function ($val): float {
                return max(0.0, (float)$val);
            },
        ]);
        register_setting($group, 'swac_always_free_shipping_postal_codes', [
            'type' => 'string',
            'sanitize_callback' => function ($val): string {
                $parts = array_filter(array_map('trim', explode(',', (string)$val)));
                $clean = array_values(array_unique(array_map(function ($p) {
                    return preg_replace('/[^a-zA-Z0-9\- ]/', '', $p);
                }, $parts)));
                return implode(', ', $clean);
            },
        ]);
        register_setting($group, 'swac_delivery_cutoff_hour', [
            'type' => 'integer',
            'sanitize_callback' => function ($val): int {
                return max(0, min(23, (int)$val));
            },
        ]);
        register_setting($group, 'swac_delivery_gated', [
            'type' => 'boolean',
            'sanitize_callback' => function ($val): int {
                return !empty($val) ? 1 : 0;
            },
        ]);

        register_setting($group, 'swac_max_cart_items', [
            'type' => 'integer',
            'sanitize_callback' => function ($val): int {
                return max(1, min(50, (int)$val));
            },
        ]);
        register_setting($group, 'swac_max_qty_per_item', [
            'type' => 'integer',
            'sanitize_callback' => function ($val): int {
                return max(1, min(100, (int)$val));
            },
        ]);
        register_setting($group, 'swac_enable_beacon_log', [
            'type' => 'boolean',
            'sanitize_callback' => function ($val): int {
                return !empty($val) ? 1 : 0;
            },
        ]);
    }
}

if (!function_exists('swac_handle_admin_tool_actions')) {
    add_action('admin_init', 'swac_handle_admin_tool_actions');

    /**
     * Handle manual admin actions (e.g., Rebuild Search Index, Clear Beacon Logs).
     */
    function swac_handle_admin_tool_actions(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        if (isset($_POST['swac_action']) && $_POST['swac_action'] === 'rebuild_search_index') {
            check_admin_referer('swac_rebuild_search_index_nonce');
            if (function_exists('swac_rebuild_search_index')) {
                swac_rebuild_search_index();
            }
            wp_safe_redirect(add_query_arg([
                'page' => 'swac-settings',
                'tab' => 'tools',
                'swac_msg' => 'index_rebuilt',
            ], admin_url('admin.php')));
            exit;
        }

        if (isset($_POST['swac_action']) && $_POST['swac_action'] === 'clear_beacon_logs') {
            check_admin_referer('swac_clear_beacon_logs_nonce');
            if (function_exists('swac_clear_beacon_logs')) {
                swac_clear_beacon_logs();
            }
            wp_safe_redirect(add_query_arg([
                'page' => 'swac-settings',
                'tab' => 'beacon-logs',
                'swac_msg' => 'logs_cleared',
            ], admin_url('admin.php')));
            exit;
        }
    }
}

if (!function_exists('swac_render_settings_page')) {
    /**
     * Render the WooCommerce → WhatsApp Commerce settings page.
     */
    function swac_render_settings_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'woocommerce-whatsapp-commerce'));
        }

        $active_tab = isset($_GET['tab']) ? sanitize_key((string)$_GET['tab']) : 'general';
        if (!in_array($active_tab, ['general', 'beacon-logs', 'tools'], true)) {
            $active_tab = 'general';
        }

        $msg = isset($_GET['swac_msg']) ? sanitize_key((string)$_GET['swac_msg']) : '';
        $cfg = swac_get_config(true);

        $always_free_str = is_array($cfg['always_free_shipping_postal_codes'])
            ? implode(', ', $cfg['always_free_shipping_postal_codes'])
            : (string)$cfg['always_free_shipping_postal_codes'];
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Stateless WhatsApp Commerce', 'woocommerce-whatsapp-commerce'); ?> <span style="font-size:13px; color:#64748b; font-weight:400;">v<?php echo esc_html(SWAC_VERSION); ?></span></h1>

            <?php if ($msg === 'index_rebuilt') : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('Instant search JSON index rebuilt successfully.', 'woocommerce-whatsapp-commerce'); ?></p></div>
            <?php elseif ($msg === 'logs_cleared') : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('Beacon logs cleared.', 'woocommerce-whatsapp-commerce'); ?></p></div>
            <?php endif; ?>

            <nav class="nav-tab-wrapper" style="margin-bottom: 20px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=swac-settings&tab=general')); ?>" class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html__('Store & Delivery Settings', 'woocommerce-whatsapp-commerce'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=swac-settings&tab=beacon-logs')); ?>" class="nav-tab <?php echo $active_tab === 'beacon-logs' ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html__('WhatsApp Beacon Logs', 'woocommerce-whatsapp-commerce'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=swac-settings&tab=tools')); ?>" class="nav-tab <?php echo $active_tab === 'tools' ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html__('Tools & Shortcodes', 'woocommerce-whatsapp-commerce'); ?>
                </a>
            </nav>

            <?php if ($active_tab === 'general') : ?>
                <form method="post" action="options.php">
                    <?php settings_fields('swac_settings'); ?>

                    <h2><?php echo esc_html__('Store Identity & WhatsApp', 'woocommerce-whatsapp-commerce'); ?></h2>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="swac_store_phone"><?php echo esc_html__('WhatsApp Phone Number', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_store_phone" id="swac_store_phone" type="text" class="regular-text" value="<?php echo esc_attr((string)$cfg['phone_number']); ?>" placeholder="919876543210">
                                <p class="description"><?php echo esc_html__('E.164 format without "+" or spaces (e.g. 919876543210).', 'woocommerce-whatsapp-commerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="swac_store_name"><?php echo esc_html__('Store Display Name', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_store_name" id="swac_store_name" type="text" class="regular-text" value="<?php echo esc_attr((string)$cfg['store_name']); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="swac_city_name"><?php echo esc_html__('City / Service Area', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_city_name" id="swac_city_name" type="text" class="regular-text" value="<?php echo esc_attr((string)$cfg['city_name']); ?>" placeholder="Mumbai">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="swac_order_disclaimer"><?php echo esc_html__('Order Disclaimer', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_order_disclaimer" id="swac_order_disclaimer" type="text" class="large-text" value="<?php echo esc_attr((string)$cfg['order_disclaimer']); ?>">
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h2><?php echo esc_html__('Delivery & Shipping', 'woocommerce-whatsapp-commerce'); ?></h2>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="swac_free_shipping_at"><?php echo esc_html__('Free Shipping Threshold', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_free_shipping_at" id="swac_free_shipping_at" type="number" step="0.01" min="0" class="small-text" value="<?php echo esc_attr((string)$cfg['free_shipping_at']); ?>">
                                <p class="description"><?php echo esc_html__('Cart subtotal required for free shipping (0 to disable threshold).', 'woocommerce-whatsapp-commerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="swac_shipping_charge"><?php echo esc_html__('Flat Shipping Charge', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_shipping_charge" id="swac_shipping_charge" type="number" step="0.01" min="0" class="small-text" value="<?php echo esc_attr((string)$cfg['shipping_charge']); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="swac_always_free_shipping_postal_codes"><?php echo esc_html__('Always-Free Postal Codes', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_always_free_shipping_postal_codes" id="swac_always_free_shipping_postal_codes" type="text" class="regular-text" value="<?php echo esc_attr($always_free_str); ?>" placeholder="781001, 781005">
                                <p class="description"><?php echo esc_html__('Comma-separated postal codes that always receive free delivery.', 'woocommerce-whatsapp-commerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="swac_delivery_cutoff_hour"><?php echo esc_html__('Same-Day Cutoff Hour (0–23)', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_delivery_cutoff_hour" id="swac_delivery_cutoff_hour" type="number" min="0" max="23" class="small-text" value="<?php echo esc_attr((string)$cfg['cutoff_hour']); ?>">
                                <p class="description"><?php echo esc_html__('24-hour clock in WordPress site timezone (default 12 = 12:00 PM noon).', 'woocommerce-whatsapp-commerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Gated Delivery Mode', 'woocommerce-whatsapp-commerce'); ?></th>
                            <td>
                                <label>
                                    <input name="swac_delivery_gated" type="checkbox" value="1" <?php checked(!empty($cfg['delivery_gated'])); ?>>
                                    <?php echo esc_html__('Restrict orders to registered delivery zone postal codes only', 'woocommerce-whatsapp-commerce'); ?>
                                </label>
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h2><?php echo esc_html__('Order Limits & Recovery', 'woocommerce-whatsapp-commerce'); ?></h2>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="swac_max_cart_items"><?php echo esc_html__('Max Distinct Items Per Order', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_max_cart_items" id="swac_max_cart_items" type="number" min="1" max="50" class="small-text" value="<?php echo esc_attr((string)$cfg['max_cart_items']); ?>">
                                <p class="description"><?php echo esc_html__('Prevents WhatsApp URL truncation (recommended: 10–15, hard max: 50).', 'woocommerce-whatsapp-commerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="swac_max_qty_per_item"><?php echo esc_html__('Max Quantity Per Item', 'woocommerce-whatsapp-commerce'); ?></label></th>
                            <td>
                                <input name="swac_max_qty_per_item" id="swac_max_qty_per_item" type="number" min="1" max="100" class="small-text" value="<?php echo esc_attr((string)$cfg['max_qty_per_item']); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Lost WhatsApp Send Beacon Log', 'woocommerce-whatsapp-commerce'); ?></th>
                            <td>
                                <label>
                                    <input name="swac_enable_beacon_log" type="checkbox" value="1" <?php checked(!empty($cfg['beacon_log_enabled'])); ?>>
                                    <?php echo esc_html__('Fire a lightweight navigator.sendBeacon log when a customer taps "Order via WhatsApp" (zero PHP sessions, stored in custom log table).', 'woocommerce-whatsapp-commerce'); ?>
                                </label>
                            </td>
                        </tr>
                    </table>

                    <?php submit_button(__('Save Settings', 'woocommerce-whatsapp-commerce')); ?>
                </form>

            <?php elseif ($active_tab === 'beacon-logs') : ?>
                <?php
                if (function_exists('swac_render_beacon_logs_tab')) {
                    swac_render_beacon_logs_tab();
                } else {
                    echo '<p>' . esc_html__('Beacon log module is not loaded.', 'woocommerce-whatsapp-commerce') . '</p>';
                }
                ?>

            <?php elseif ($active_tab === 'tools') : ?>
                <div class="card" style="max-width:720px; padding:16px 20px; margin-bottom:20px;">
                    <h2 style="margin-top:0;"><?php echo esc_html__('Static JSON Instant Search Index', 'woocommerce-whatsapp-commerce'); ?></h2>
                    <p><?php echo esc_html__('Recompiles published products, SKUs, brands, and prices into wp-content/uploads/swac-search-index.json for zero-DB predictive search.', 'woocommerce-whatsapp-commerce'); ?></p>
                    <form method="post">
                        <?php wp_nonce_field('swac_rebuild_search_index_nonce'); ?>
                        <input type="hidden" name="swac_action" value="rebuild_search_index">
                        <?php submit_button(__('Rebuild Search Index Now', 'woocommerce-whatsapp-commerce'), 'secondary', 'submit', false); ?>
                    </form>
                </div>

                <div class="card" style="max-width:720px; padding:16px 20px;">
                    <h2 style="margin-top:0;"><?php echo esc_html__('Store Manager Utility Shortcodes', 'woocommerce-whatsapp-commerce'); ?></h2>
                    <p><code>[swac_quick_stock]</code> — <?php echo esc_html__('Place on a private page for 5-second mobile In/Out of Stock toggles and price edits (requires manage_woocommerce capability).', 'woocommerce-whatsapp-commerce'); ?></p>
                    <p><code>[swac_missing_images_finder]</code> — <?php echo esc_html__('Lists published products missing a featured image.', 'woocommerce-whatsapp-commerce'); ?></p>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
