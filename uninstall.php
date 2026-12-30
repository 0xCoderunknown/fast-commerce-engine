<?php
/**
 * UNINSTALL: Stateless WhatsApp Commerce for WooCommerce
 *
 * Runs when the plugin is deleted via the WordPress admin.
 * Removes all plugin-created options and transients from the database.
 *
 * @package StatelessWaCommerce
 */

// Safety check - WordPress must trigger this, not direct access.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// 1. Remove the explore module cache and search index version counters.
delete_option('swac_explore_cache_version');
delete_option('swac_search_index_version');

// 2. Remove any swac_* transients left by the explore/pharmacy modules.
//    Transients expire naturally, but this gives a clean slate on uninstall.
global $wpdb;

$wpdb->query(
    "DELETE FROM {$wpdb->options}
     WHERE option_name LIKE '_transient_swac_%'
        OR option_name LIKE '_transient_timeout_swac_%'
",
);

// 3. Remove the cron lockdown flag.
delete_option('swac_cron_cleaned');

// 4. Remove orphaned legacy options if present.
delete_option('swac_b2b_approved_retailers');
delete_option('swac_b2b_master_pin');
delete_option('swac_b2b_staff_pin');
delete_option('swac_b2b_salesman_pin');
delete_option('swac_b2b_desk_tokens');
delete_option('swac_b2b_master_hash');

// 5. Remove store setting overrides & beacon log state.
delete_option('swac_store_phone');
delete_option('swac_store_name');
delete_option('swac_city_name');
delete_option('swac_free_shipping_at');
delete_option('swac_shipping_charge');
delete_option('swac_order_disclaimer');
delete_option('swac_always_free_shipping_postal_codes');
delete_option('swac_delivery_cutoff_hour');
delete_option('swac_delivery_gated');
delete_option('swac_max_cart_items');
delete_option('swac_max_qty_per_item');
delete_option('swac_enable_beacon_log');
delete_option('swac_beacon_table_version');
delete_option('swac_billing_customers');
delete_option('swac_billing_last_no');

// 6. Remove private billing CPT posts and their postmeta.
$bill_ids = get_posts([
    'post_type' => 'swac_bill',
    'post_status' => 'any',
    'posts_per_page' => -1,
    'fields' => 'ids',
    'no_found_rows' => true,
]);
foreach ($bill_ids as $bill_id) {
    wp_delete_post((int)$bill_id, true);
}

// 7. Remove static search index artifact.
$upload_dir = wp_upload_dir();
if (!empty($upload_dir['basedir'])) {
    $index_base = trailingslashit($upload_dir['basedir']) . 'swac-search-index.json';
    foreach (glob($index_base . '*') ?: [] as $index_file) {
        if (is_file($index_file)) {
            @unlink($index_file);
        }
    }
}

// 8. Drop custom beacon log table if created.
$beacon_table = $wpdb->prefix . 'swac_beacon_logs';
$wpdb->query("DROP TABLE IF EXISTS {$beacon_table}");

