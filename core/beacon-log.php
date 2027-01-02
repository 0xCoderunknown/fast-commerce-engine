<?php
/**
 * 📡 CORE: OPTIONAL "LOST WHATSAPP SEND" BEACON LOG
 *
 * Lightweight, zero-session order-intent recovery log.
 * When enabled, navigator.sendBeacon() posts a JSON snapshot when a visitor taps
 * "Order via WhatsApp" so merchants can inspect abandoned sends in wp-admin.
 *
 * Never touches wp_woocommerce_sessions or creates WC_Order records.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('swac_get_beacon_table_name')) {
    /**
     * Get the custom beacon logs table name.
     */
    function swac_get_beacon_table_name(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'swac_beacon_logs';
    }
}

if (!function_exists('swac_maybe_create_beacon_table')) {
    /**
     * Create the beacon logs table on demand if not yet provisioned.
     */
    function swac_maybe_create_beacon_table(): void
    {
        if (get_option('swac_beacon_table_version') === '1') {
            return;
        }

        global $wpdb;
        $table = swac_get_beacon_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            created_at datetime NOT NULL,
            customer_name varchar(120) NOT NULL DEFAULT '',
            pincode varchar(20) NOT NULL DEFAULT '',
            area varchar(120) NOT NULL DEFAULT '',
            address text NOT NULL,
            total_amount decimal(12,2) NOT NULL DEFAULT 0.00,
            items_count int(11) unsigned NOT NULL DEFAULT 0,
            items_summary text NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        update_option('swac_beacon_table_version', '1', false);
    }
}

add_action('rest_api_init', function (): void {
    register_rest_route('swac/v1', '/beacon-log', [
        'methods' => 'POST',
        'callback' => 'swac_handle_beacon_log_rest',
        'permission_callback' => '__return_true',
    ]);
});

if (!function_exists('swac_handle_beacon_log_rest')) {
    /**
     * Handle incoming navigator.sendBeacon JSON payload from checkout click.
     *
     * @param WP_REST_Request $request REST request object.
     * @return WP_REST_Response
     */
    function swac_handle_beacon_log_rest(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = swac_get_config();
        if (empty($cfg['beacon_log_enabled'])) {
            return new WP_REST_Response(['logged' => false, 'reason' => 'disabled'], 200);
        }

        $raw_ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '0.0.0.0';
        $ip = (string) apply_filters('swac_beacon_client_ip', $raw_ip, $request);
        $rl_key = 'swac_beacon_rl_' . md5($ip);
        $hits = (int)get_transient($rl_key);
        if ($hits >= 15) {
            return new WP_REST_Response(['logged' => false, 'reason' => 'rate_limited'], 429);
        }
        set_transient($rl_key, $hits + 1, MINUTE_IN_SECONDS);

        $raw = $request->get_body();
        $data = json_decode((string)$raw, true);
        if (!is_array($data) || empty($data['items']) || !is_array($data['items'])) {
            return new WP_REST_Response(['logged' => false, 'reason' => 'invalid_payload'], 400);
        }

        swac_maybe_create_beacon_table();

        $customer = is_array($data['customer'] ?? null) ? $data['customer'] : [];
        $customer_name = mb_substr(sanitize_text_field((string)($customer['name'] ?? '')), 0, 120, 'UTF-8');
        $pincode = mb_substr(sanitize_text_field((string)($customer['pincode'] ?? '')), 0, 20, 'UTF-8');
        $area = mb_substr(sanitize_text_field((string)($customer['area'] ?? '')), 0, 120, 'UTF-8');
        $address_parts = array_filter([
            sanitize_text_field((string)($customer['address'] ?? '')),
            sanitize_text_field((string)($customer['landmark'] ?? '')),
        ]);
        $address = mb_substr(implode(', ', $address_parts), 0, 500, 'UTF-8');

        $summary_lines = [];
        $items_count = 0;
        foreach (array_slice($data['items'], 0, 50) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $qty = max(1, (int)($item['qty'] ?? 1));
            $name = sanitize_text_field((string)($item['name'] ?? 'Item'));
            $price = (float)($item['price'] ?? 0);
            $items_count += $qty;
            $summary_lines[] = sprintf('%dx %s (%.2f)', $qty, $name, $price);
        }

        if ($items_count === 0) {
            return new WP_REST_Response(['logged' => false, 'reason' => 'empty_items'], 400);
        }

        $total_amount = max(0.0, (float)($data['total'] ?? 0));

        global $wpdb;
        $table = swac_get_beacon_table_name();
        $wpdb->insert(
            $table,
            [
                'created_at' => current_time('mysql'),
                'customer_name' => $customer_name,
                'pincode' => $pincode,
                'area' => $area,
                'address' => $address,
                'total_amount' => $total_amount,
                'items_count' => $items_count,
                'items_summary' => implode(' | ', $summary_lines),
            ],
            ['%s', '%s', '%s', '%s', '%s', '%f', '%d', '%s']
        );

        return new WP_REST_Response(['logged' => true], 200);
    }
}

if (!function_exists('swac_clear_beacon_logs')) {
    /**
     * Truncate all beacon logs.
     */
    function swac_clear_beacon_logs(): void
    {
        global $wpdb;
        $table = swac_get_beacon_table_name();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
            $wpdb->query("TRUNCATE TABLE {$table}");
        }
    }
}

if (!function_exists('swac_render_beacon_logs_tab')) {
    /**
     * Render the WhatsApp Beacon Logs admin tab.
     */
    function swac_render_beacon_logs_tab(): void
    {
        $cfg = swac_get_config();
        global $wpdb;
        $table = swac_get_beacon_table_name();
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
        $rows = $table_exists
            ? $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC LIMIT 50", ARRAY_A)
            : [];
        ?>
        <div style="display:flex; justify-content:space-between; align-items:center; max-width:960px; margin-bottom:14px;">
            <p style="margin:0;">
                <?php
                echo !empty($cfg['beacon_log_enabled'])
                    ? esc_html__('Status: Active — capturing lightweight WhatsApp click beacons.', 'fast-commerce-engine')
                    : esc_html__('Status: Inactive — enable "Lost WhatsApp Send Beacon Log" under Store & Delivery Settings.', 'fast-commerce-engine');
                ?>
            </p>
            <?php if (!empty($rows)) : ?>
                <form method="post" style="margin:0;">
                    <?php wp_nonce_field('swac_clear_beacon_logs_nonce'); ?>
                    <input type="hidden" name="swac_action" value="clear_beacon_logs">
                    <?php submit_button(__('Clear All Logs', 'fast-commerce-engine'), 'delete', 'submit', false); ?>
                </form>
            <?php endif; ?>
        </div>

        <?php if (empty($rows)) : ?>
            <div class="notice notice-info inline"><p><?php echo esc_html__('No WhatsApp beacon logs recorded yet.', 'fast-commerce-engine'); ?></p></div>
        <?php else : ?>
            <table class="widefat fixed striped" style="max-width:960px;">
                <thead>
                    <tr>
                        <th style="width:140px;"><?php echo esc_html__('Time', 'fast-commerce-engine'); ?></th>
                        <th style="width:150px;"><?php echo esc_html__('Customer', 'fast-commerce-engine'); ?></th>
                        <th style="width:140px;"><?php echo esc_html__('Location', 'fast-commerce-engine'); ?></th>
                        <th><?php echo esc_html__('Cart Summary', 'fast-commerce-engine'); ?></th>
                        <th style="width:100px;"><?php echo esc_html__('Total', 'fast-commerce-engine'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><?php echo esc_html((string)$row['created_at']); ?></td>
                            <td>
                                <strong><?php echo esc_html((string)($row['customer_name'] ?: '—')); ?></strong>
                                <?php if (!empty($row['address'])) : ?>
                                    <br><span style="color:#64748b; font-size:12px;"><?php echo esc_html((string)$row['address']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html((string)$row['pincode']); ?>
                                <?php if (!empty($row['area'])) : ?>
                                    <br><span style="color:#64748b; font-size:12px;"><?php echo esc_html((string)$row['area']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html((string)$row['items_summary']); ?></td>
                            <td><strong><?php echo esc_html((string)$cfg['currency_symbol'] . number_format((float)$row['total_amount'], 2)); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif;
    }
}

// ── WordPress Privacy Tools Integration (Exporter & Eraser) ─────────────────

add_filter('wp_privacy_personal_data_exporters', static function (array $exporters): array {
    $exporters['swac-beacon-logs'] = [
        'exporter_friendly_name' => __('Fast Commerce Beacon Logs', 'fast-commerce-engine'),
        'callback' => static function (string $identifier, int $page = 1): array {
            $needle = strtolower(trim($identifier));
            if ($needle === '') {
                return ['data' => [], 'done' => true];
            }

            global $wpdb;
            $table = swac_get_beacon_table_name();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                return ['data' => [], 'done' => true];
            }

            $limit = 200;
            $offset = (max(1, $page) - 1) * $limit;
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, created_at, customer_name, pincode, area, address, total_amount, items_count, items_summary FROM {$table} WHERE LOWER(customer_name) = %s ORDER BY id ASC LIMIT %d OFFSET %d",
                    $needle,
                    $limit,
                    $offset
                ),
                ARRAY_A
            );

            $export_items = [];
            foreach ((array)$rows as $row) {
                $export_items[] = [
                    'group_id' => 'swac-beacon-logs',
                    'group_label' => __('WhatsApp Order Beacon Logs', 'fast-commerce-engine'),
                    'item_id' => 'swac-beacon-' . (int)$row['id'],
                    'data' => [
                        ['name' => 'Timestamp', 'value' => (string)$row['created_at']],
                        ['name' => 'Customer Name', 'value' => (string)$row['customer_name']],
                        ['name' => 'Postal Code', 'value' => (string)$row['pincode']],
                        ['name' => 'Area', 'value' => (string)$row['area']],
                        ['name' => 'Address', 'value' => (string)$row['address']],
                        ['name' => 'Items', 'value' => (string)$row['items_summary']],
                        ['name' => 'Total', 'value' => (string)$row['total_amount']],
                    ],
                ];
            }

            return [
                'data' => $export_items,
                'done' => count((array)$rows) < $limit,
            ];
        },
    ];
    return $exporters;
});

add_filter('wp_privacy_personal_data_erasers', static function (array $erasers): array {
    $erasers['swac-beacon-logs'] = [
        'eraser_friendly_name' => __('Fast Commerce Beacon Logs', 'fast-commerce-engine'),
        'callback' => static function (string $identifier, int $page = 1): array {
            $needle = strtolower(trim($identifier));
            if ($needle === '' || $page > 1) {
                return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
            }

            global $wpdb;
            $table = swac_get_beacon_table_name();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
            }

            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$table} WHERE LOWER(customer_name) = %s",
                    $needle
                )
            );

            return [
                'items_removed' => is_int($deleted) && $deleted > 0,
                'items_retained' => false,
                'messages' => [],
                'done' => true,
            ];
        },
    ];
    return $erasers;
});
