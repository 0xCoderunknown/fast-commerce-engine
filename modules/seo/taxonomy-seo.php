<?php
/**
 * 🏷️ SEO MODULE: TAXONOMY ARCHIVE METADATA & OPENGRAPH
 *
 * Generates SEO titles, meta descriptions, and OpenGraph tags for archive pages
 * across custom and native WooCommerce taxonomies.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('swac_is_module_active') || !swac_is_module_active('seo')) {
    return;
}

if (!function_exists('swac_seo_is_supported_taxonomy')) {
    function swac_seo_is_supported_taxonomy(): bool
    {
        return is_tax() || is_category() || (function_exists('is_product_category') && is_product_category()) || (function_exists('is_product_taxonomy') && is_product_taxonomy());
    }
}

if (!function_exists('swac_seo_get_taxonomy_title')) {
    function swac_seo_get_taxonomy_title(string $title = ''): string
    {
        if (!swac_seo_is_supported_taxonomy()) {
            return $title;
        }

        $queried_object = get_queried_object();
        if ($queried_object && isset($queried_object->name)) {
            $term_name = single_term_title('', false) ?: $queried_object->name;
            $taxonomy = $queried_object->taxonomy ?? '';
            $tax_obj = get_taxonomy($taxonomy);
            $label = $tax_obj ? ($tax_obj->labels->singular_name ?: $tax_obj->label) : '';

            $store_name = get_bloginfo('name') ?: 'Store';

            $formatted_title = !empty($label)
                ? sprintf('%s %s | %s', $term_name, $label, $store_name)
                : sprintf('%s | %s', $term_name, $store_name);

            if (mb_strlen($formatted_title) > 60) {
                $short_title = sprintf('%s | %s', $term_name, $store_name);
                if (mb_strlen($short_title) <= 60) {
                    return $short_title;
                }
                $max_term = max(12, 57 - mb_strlen(' | ' . $store_name));
                $cut = mb_substr($term_name, 0, $max_term);
                $space = mb_strrpos($cut, ' ');
                $trimmed = ($space !== false && $space > 12) ? mb_substr($cut, 0, $space) : $cut;
                return rtrim($trimmed, " ,.-") . '... | ' . $store_name;
            }
            return $formatted_title;
        }

        return $title;
    }
}

add_filter('pre_get_document_title', 'swac_seo_get_taxonomy_title', 99);

if (!function_exists('swac_seo_get_taxonomy_description')) {
    function swac_seo_get_taxonomy_description(): string
    {
        if (!swac_seo_is_supported_taxonomy()) {
            return '';
        }

        $queried_object = get_queried_object();
        if ($queried_object && isset($queried_object->term_id)) {
            $raw_desc = term_description($queried_object->term_id, $queried_object->taxonomy);
            $clean_desc = (!empty($raw_desc) && !is_wp_error($raw_desc))
                ? trim(strip_tags((string)$raw_desc))
                : '';

            if (!empty($clean_desc)) {
                if (mb_strlen($clean_desc) > 155) {
                    return mb_substr($clean_desc, 0, 152) . '...';
                }
                return $clean_desc;
            }

            $term_name = single_term_title('', false) ?: $queried_object->name;
            $store_name = get_bloginfo('name') ?: 'Store';
            $loc_suffix = (string)apply_filters('swac_seo_location_suffix', '');

            if (!empty($loc_suffix)) {
                return sprintf(
                /* translators: 1: term name, 2: location suffix, 3: store name */
                    __('Browse %1$s online in %2$s with direct WhatsApp ordering at %3$s.', 'fast-commerce-engine'),
                    $term_name,
                    $loc_suffix,
                    $store_name
                );
            }

            return sprintf(
            /* translators: 1: term name, 2: store name */
                __('Browse %1$s online with direct WhatsApp ordering at %2$s.', 'fast-commerce-engine'),
                $term_name,
                $store_name
            );
        }

        return '';
    }
}

add_action('wp_head', function () {
    if (!swac_seo_is_supported_taxonomy()) {
        return;
    }

    if (isset($_GET['generic']) && (string)wp_unslash($_GET['generic']) === '1') {
        return;
    }

    $description = swac_seo_get_taxonomy_description();
    $title = swac_seo_get_taxonomy_title();
    $store_name = get_bloginfo('name') ?: 'Store';
    $term = get_queried_object();
    $og_url = ($term instanceof WP_Term) ? get_term_link($term) : '';
    if (is_wp_error($og_url)) {
        $og_url = '';
    }
    $og_image = function_exists('get_site_icon_url') ? (string) get_site_icon_url(512) : '';

    if (!empty($description)) {
        echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
        echo '<meta property="og:description" content="' . esc_attr($description) . '">' . "\n";
        echo '<meta name="twitter:description" content="' . esc_attr($description) . '">' . "\n";
    }

    echo '<meta property="og:type" content="website">' . "\n";
    echo '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n";
    echo '<meta property="og:site_name" content="' . esc_attr($store_name) . '">' . "\n";
    if (!empty($og_url)) {
        echo '<meta property="og:url" content="' . esc_url($og_url) . '">' . "\n";
        $paged = max(1, (int) get_query_var('paged'));
        $canonical_url = $paged > 1 ? trailingslashit($og_url) . 'page/' . $paged . '/' : $og_url;
        echo '<link rel="canonical" href="' . esc_url($canonical_url) . '">' . "\n";
    }
    echo '<meta name="twitter:card" content="summary">' . "\n";
    echo '<meta name="twitter:title" content="' . esc_attr($title) . '">' . "\n";
    if (!empty($og_image)) {
        echo '<meta property="og:image" content="' . esc_url($og_image) . '">' . "\n";
        echo '<meta name="twitter:image" content="' . esc_url($og_image) . '">' . "\n";
    }
}, 1);

// Emit BreadcrumbList JSON-LD on supported taxonomy archives
add_action('wp_head', function () {
    if (!swac_seo_is_supported_taxonomy() || !function_exists('swac_seo_print_jsonld')) {
        return;
    }

    $term = get_queried_object();
    if (!$term instanceof WP_Term || empty($term->term_id) || empty($term->taxonomy)) {
        return;
    }

    $items = [
        [
            '@type'    => 'ListItem',
            'position' => 1,
            'name'     => __('Home', 'fast-commerce-engine'),
            'item'     => home_url('/'),
        ],
    ];
    $position = 2;

    $ancestor_ids = array_reverse(get_ancestors((int) $term->term_id, $term->taxonomy, 'taxonomy'));
    foreach ($ancestor_ids as $ancestor_id) {
        $ancestor = get_term($ancestor_id, $term->taxonomy);
        if ($ancestor instanceof WP_Term) {
            $link = get_term_link($ancestor);
            if (!is_wp_error($link)) {
                $items[] = [
                    '@type'    => 'ListItem',
                    'position' => $position++,
                    'name'     => $ancestor->name,
                    'item'     => $link,
                ];
            }
        }
    }

    $term_link = get_term_link($term);
    if (!is_wp_error($term_link)) {
        $items[] = [
            '@type'    => 'ListItem',
            'position' => $position,
            'name'     => $term->name,
            'item'     => $term_link,
        ];
    }

    swac_seo_print_jsonld([
        '@context'        => 'https://schema.org/',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $items,
    ]);
}, 6);
