<?php
/**
 * ⚡ CORE: STATIC CLIENT-SIDE SEARCH INDEX GENERATOR
 *
 * Compiles all published WooCommerce products into a high-performance,
 * static JSON index on disk (wp-content/uploads/swac-search-index.json).
 *
 * Enables sub-10ms instant client-side predictive search with zero server/DB load
 * and zero PHP execution during user typing.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('swac_get_search_index_file')) {
    /**
     * Gets the absolute filesystem path to the static search index file.
     *
     * @return string
     */
    function swac_get_search_index_file(): string
    {
        $upload_dir = wp_get_upload_dir();
        return trailingslashit($upload_dir['basedir']) . 'swac-search-index.json';
    }
}

if (!function_exists('swac_get_search_index_url')) {
    /**
     * Gets the public URL to the static search index file.
     * Reads version from memory-cached option (zero disk syscalls on visitor requests).
     *
     * @return string
     */
    function swac_get_search_index_url(): string
    {
        $upload_dir = wp_get_upload_dir();
        $ver = get_option('swac_search_index_version', null);
        if (!$ver) {
            $file = swac_get_search_index_file();
            $ver = file_exists($file) ? (string)filemtime($file) : (defined('SWAC_VERSION') ? SWAC_VERSION : '1.0');
        }
        return trailingslashit($upload_dir['baseurl']) . 'swac-search-index.json?v=' . rawurlencode((string)$ver);
    }
}

if (!function_exists('swac_build_search_index')) {
    /**
     * Compiles all published products and writes the compact search index.
     *
     * @param bool $force Force rebuild ignoring transient lock.
     * @return bool
     */
    function swac_build_search_index(bool $force = false): bool
    {
        global $wpdb;

        if (defined('SWAC_ENABLE_SEARCH_INDEXER') && !SWAC_ENABLE_SEARCH_INDEXER) {
            return false;
        }

        $file = swac_get_search_index_file();

        // Prevent duplicate concurrent builds within 60 seconds unless forced
        if (!$force && get_transient('swac_building_search_index')) {
            return false;
        }
        set_transient('swac_building_search_index', 1, 60);

        // 1. Fetch published products with pricing and thumbnail IDs in a single query
        $sql = "
            SELECT p.ID, p.post_title, p.post_name,
                   MAX(CASE WHEN pm.meta_key = '_price' THEN pm.meta_value END) as price,
                   MAX(CASE WHEN pm.meta_key = '_regular_price' THEN pm.meta_value END) as regular_price,
                   MAX(CASE WHEN pm.meta_key = '_thumbnail_id' THEN pm.meta_value END) as thumb_id,
                   MAX(CASE WHEN pm.meta_key = '_stock_status' THEN pm.meta_value END) as stock_status,
                   MAX(CASE WHEN pm.meta_key = '_sku' THEN pm.meta_value END) as sku
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key IN ('_price', '_regular_price', '_thumbnail_id', '_stock_status', '_sku')
            WHERE p.post_type = 'product' AND p.post_status = 'publish'
            GROUP BY p.ID
            ORDER BY p.ID DESC
        ";

        $rows = $wpdb->get_results($sql);
        if (empty($rows)) {
            delete_transient('swac_building_search_index');
            return false;
        }

        $product_ids = array_map('intval', array_column($rows, 'ID'));
        $brand_tax = defined('SWAC_TAX_BRAND') ? SWAC_TAX_BRAND : 'product_brand';

        // 2. Batch fetch taxonomy terms (brand, category, composition salt)
        $taxonomies = array_unique(['product_cat', $brand_tax, 'composition']);
        $tax_placeholders = implode("','", array_map('esc_sql', $taxonomies));

        $terms_sql = "
            SELECT tr.object_id, tt.taxonomy, t.name, t.slug
            FROM {$wpdb->term_relationships} tr
            INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
            INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
            WHERE tr.object_id IN (" . implode(',', $product_ids) . ")
              AND tt.taxonomy IN ('{$tax_placeholders}')
        ";

        $terms_rows = $wpdb->get_results($terms_sql);
        $product_terms = [];
        if (!empty($terms_rows)) {
            foreach ($terms_rows as $tr) {
                $product_terms[$tr->object_id][$tr->taxonomy][] = $tr->name;
            }
        }

        // 3. Batch fetch thumbnail attached files
        $thumb_ids = array_filter(array_map('intval', array_column($rows, 'thumb_id')));
        $thumbs_map = [];
        if (!empty($thumb_ids)) {
            $unique_thumb_ids = array_unique($thumb_ids);
            $thumb_sql = "
                SELECT p.ID, p.guid, pm.meta_value as attached_file
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attached_file'
                WHERE p.ID IN (" . implode(',', $unique_thumb_ids) . ")
            ";
            $thumb_rows = $wpdb->get_results($thumb_sql);
            if (!empty($thumb_rows)) {
                foreach ($thumb_rows as $t_row) {
                    if (!empty($t_row->attached_file)) {
                        $thumbs_map[$t_row->ID] = $t_row->attached_file;
                    } else {
                        $thumbs_map[$t_row->ID] = $t_row->guid;
                    }
                }
            }
        }

        // 4. Assemble compact index
        $index = [];
        foreach ($rows as $row) {
            $pid = (int)$row->ID;
            $brands = $product_terms[$pid][$brand_tax] ?? [];
            $cats = $product_terms[$pid]['product_cat'] ?? [];
            $salts = $product_terms[$pid]['composition'] ?? [];

            $thumb_file = $thumbs_map[$row->thumb_id] ?? '';
            if (!empty($thumb_file)) {
                // Strip any absolute URL prefix to save bandwidth
                $thumb_file = preg_replace('#^https?://[^/]+/wp-content/uploads/#', '', (string)$thumb_file);
            }

            $price = (float)($row->price ?: 0);
            $regular = (float)($row->regular_price ?: 0);
            $is_instock = ($row->stock_status !== 'outofstock') ? 1 : 0;

            $index[] = [
                'i' => $pid,
                't' => (string)$row->post_title,
                'k' => (string)($row->sku ?: ''),
                's' => implode(', ', $salts),
                'b' => implode(', ', $brands),
                'c' => implode(', ', array_slice($cats, 0, 2)),
                'p' => $price,
                'm' => $regular,
                'u' => '/product/' . $row->post_name . '/',
                'o' => $is_instock,
                'im' => $thumb_file,
            ];
        }

        $json = json_encode($index, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            delete_transient('swac_building_search_index');
            return false;
        }

        // Ensure target directory exists
        $dir = dirname($file);
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        // Write atomically via temporary file
        $tmp_file = $file . '.tmp';
        $written = @file_put_contents($tmp_file, $json);
        if ($written !== false) {
            @rename($tmp_file, $file);
            update_option('swac_search_index_version', (string)time(), false);
            delete_transient('swac_building_search_index');
            return true;
        }

        delete_transient('swac_building_search_index');
        return false;
    }
}

if (!function_exists('swac_schedule_search_index_rebuild')) {
    /**
     * Schedules a debounced rebuild of the search index on catalog changes.
     *
     * @return void
     */
    function swac_schedule_search_index_rebuild(): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        set_transient('swac_needs_search_index_rebuild', 1, 300);
    }
}

// ── Automated Build Hooks ─────────────────────────────────────────────────────

// Build index on shutdown if scheduled
add_action('shutdown', function () {
    if (get_transient('swac_needs_search_index_rebuild')) {
        delete_transient('swac_needs_search_index_rebuild');
        swac_build_search_index(true);
    }
});

// Trigger on product save or deletion
add_action('save_post_product', 'swac_schedule_search_index_rebuild', 20);
add_action('deleted_post', function ($post_id) {
    if (get_post_type($post_id) === 'product') {
        swac_schedule_search_index_rebuild();
    }
}, 20);

// Rebuild after bulk imports if present
add_action('pmxi_after_xml_import', function () {
    swac_build_search_index(true);
});

// Fail-safe: If index file is missing, generate it on admin_init (never blocks visitor requests)
add_action('admin_init', function () {
    if (defined('SWAC_ENABLE_SEARCH_INDEXER') && !SWAC_ENABLE_SEARCH_INDEXER) {
        return;
    }
    $file = swac_get_search_index_file();
    if (!file_exists($file)) {
        swac_build_search_index(true);
    }
}, 30);
