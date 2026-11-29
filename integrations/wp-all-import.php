<?php
/**
 * 📥 INTEGRATIONS: WP ALL IMPORT CATEGORY HIERARCHY FILTER
 *
 * Bridge to WP All Import during batch catalog imports.
 * Prunes redundant parent categories whenever a more specific descendant term
 * is assigned on 'product_cat', keeping product breadcrumbs and archives clean.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (defined('PMXI_VERSION')) {
    add_filter(
        'wp_all_import_set_post_terms',
        function ($term_taxonomy_ids, $tx_name, $pid, $import_id) {
            if (
                'product_cat' !== $tx_name ||
                empty($term_taxonomy_ids) ||
                !is_array($term_taxonomy_ids)
            ) {
                return $term_taxonomy_ids;
            }

            static $ancestor_cache = [];
            $terms = [];

            foreach ($term_taxonomy_ids as $term_taxonomy_id) {
                $term = get_term_by('term_taxonomy_id', (int)$term_taxonomy_id, 'product_cat');
                if ($term && !is_wp_error($term)) {
                    $terms[(int)$term_taxonomy_id] = $term;
                }
            }

            $remove = [];

            foreach ($terms as $term_taxonomy_id => $term) {
                foreach ($terms as $other_taxonomy_id => $other_term) {
                    if ($term_taxonomy_id === $other_taxonomy_id) {
                        continue;
                    }

                    $other_id = (int)$other_term->term_id;

                    if (!isset($ancestor_cache[$other_id])) {
                        $ancestor_cache[$other_id] = get_ancestors($other_id, 'product_cat');
                    }

                    if (in_array($term->term_id, $ancestor_cache[$other_id], true)) {
                        $remove[] = $term_taxonomy_id;
                        break;
                    }
                }
            }

            if (!empty($remove)) {
                $term_taxonomy_ids = array_values(array_diff($term_taxonomy_ids, $remove));
            }

            return $term_taxonomy_ids;
        },
        10,
        4
    );
}
