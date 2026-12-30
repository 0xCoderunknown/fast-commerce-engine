<?php
/**
 * 🏷️ SEO MODULE: PRODUCT METADATA & SCHEMA ENGINE
 *
 * Generates dynamic SEO titles, meta descriptions, OpenGraph tags, and Schema.org JSON-LD
 * for single product pages without external SEO plugins.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('swac_is_module_active') || !swac_is_module_active('seo')) {
    return;
}

if (!function_exists('swac_seo_get_deepest_term')) {
    function swac_seo_get_deepest_term(int $product_id, string $taxonomy): ?WP_Term
    {
        $terms = function_exists('swac_get_product_terms_memoized')
            ? swac_get_product_terms_memoized($product_id, $taxonomy)
            : get_the_terms($product_id, $taxonomy);

        if (empty($terms) || is_wp_error($terms)) {
            return null;
        }

        $parent_ids = wp_list_pluck($terms, 'parent');
        $deepest = null;

        foreach ($terms as $term) {
            if (!in_array($term->term_id, $parent_ids, true)) {
                $deepest = $term;
                break;
            }
        }

        return $deepest ?? $terms[0];
    }
}

if (!function_exists('swac_seo_build_description')) {
    function swac_seo_build_description(int $product_id): string
    {
        $product_name = html_entity_decode(wp_strip_all_tags((string)get_the_title($product_id)), ENT_QUOTES, 'UTF-8');
        $loc_suffix = (string)apply_filters('swac_seo_location_suffix', '');

        $sentences = [];
        if (!empty($loc_suffix)) {
            $sentences[] = sprintf(__('Buy %s online in %s.', 'fast-commerce-engine'), $product_name, $loc_suffix);
        } else {
            $sentences[] = sprintf(__('Buy %s online.', 'fast-commerce-engine'), $product_name);
        }

        $cat_term = swac_seo_get_deepest_term($product_id, 'product_cat');
        if ($cat_term && isset($cat_term->name)) {
            $sentences[] = trim((string)$cat_term->name) . '.';
        }

        if (!empty($loc_suffix)) {
            $sentences[] = sprintf(__('Fast delivery in %s.', 'fast-commerce-engine'), $loc_suffix);
        } else {
            $sentences[] = __('Fast and reliable dispatch available.', 'fast-commerce-engine');
        }

        $description = implode(' ', $sentences);

        if (mb_strlen($description) > 155) {
            $trimmed = '';
            foreach ($sentences as $sentence) {
                $candidate = $trimmed === '' ? $sentence : $trimmed . ' ' . $sentence;
                if (mb_strlen($candidate) <= 155) {
                    $trimmed = $candidate;
                } else {
                    break;
                }
            }
            $description = $trimmed !== '' ? $trimmed : mb_substr($description, 0, 155);
        }

        return $description;
    }
}

if (!function_exists('swac_seo_get_custom_title')) {
    function swac_seo_get_custom_title(string $title = ''): string
    {
        if (!function_exists('is_product') || !is_product()) {
            return $title;
        }

        $product_id = get_queried_object_id();
        if (!$product_id) {
            return $title;
        }

        $product_name = html_entity_decode(wp_strip_all_tags((string)get_the_title($product_id)), ENT_QUOTES, 'UTF-8');
        $store_name = html_entity_decode(wp_strip_all_tags((string)(get_bloginfo('name') ?: 'Store')), ENT_QUOTES, 'UTF-8');
        $loc_suffix = (string)apply_filters('swac_seo_location_suffix', '');

        if (!empty($loc_suffix)) {
            $full_title = sprintf('%s - Buy Online in %s | %s', $product_name, $loc_suffix, $store_name);
        } else {
            $full_title = sprintf('%s - Buy Online | %s', $product_name, $store_name);
        }

        if (mb_strlen($full_title) > 60) {
            $max_name = max(12, 57 - mb_strlen(' | ' . $store_name));
            $cut = mb_substr($product_name, 0, $max_name);
            $space = mb_strrpos($cut, ' ');
            $trimmed = ($space !== false && $space > 12) ? mb_substr($cut, 0, $space) : $cut;
            return rtrim($trimmed, " ,.-") . '... | ' . $store_name;
        }

        return $full_title;
    }
}

// Prevent WooCommerce core from outputting a duplicate Product JSON-LD block.
add_filter('woocommerce_structured_data_product', '__return_empty_array');

add_filter('pre_get_document_title', 'swac_seo_get_custom_title', 98);

/**
 * Output OpenGraph and Meta tags
 */
add_action('wp_head', function () {
    if (is_search() || (isset($_GET['generic']) && (string)wp_unslash($_GET['generic']) === '1')) {
        echo '<meta name="robots" content="noindex, follow">' . "\n";
        return;
    }

    if (!function_exists('is_product') || !is_product()) {
        return;
    }

    $product_id = get_queried_object_id();
    if (!$product_id) {
        return;
    }

    $description = swac_seo_build_description($product_id);
    $store_name = get_bloginfo('name') ?: 'Store';
    $title = swac_seo_get_custom_title();
    $permalink = get_permalink($product_id);
    $img_url = get_the_post_thumbnail_url($product_id, 'large') ?: '';

    echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
    echo '<meta property="og:type" content="product">' . "\n";
    echo '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n";
    echo '<meta property="og:description" content="' . esc_attr($description) . '">' . "\n";
    echo '<meta property="og:url" content="' . esc_url($permalink) . '">' . "\n";
    echo '<meta property="og:site_name" content="' . esc_attr($store_name) . '">' . "\n";
    echo '<meta name="twitter:card" content="summary">' . "\n";
    echo '<meta name="twitter:title" content="' . esc_attr($title) . '">' . "\n";
    echo '<meta name="twitter:description" content="' . esc_attr($description) . '">' . "\n";

    if (!empty($img_url)) {
        echo '<meta property="og:image" content="' . esc_url($img_url) . '">' . "\n";
        echo '<meta name="twitter:image" content="' . esc_url($img_url) . '">' . "\n";
    }
}, 10);

/**
 * 4. Output Schema.org Product JSON-LD
 */
if (!function_exists('swac_seo_print_jsonld')) {
    /**
     * Outputs a structured JSON-LD <script> block directly into document head.
     *
     * @param array $schema Schema definition array.
     * @return void
     */
    function swac_seo_print_jsonld(array $schema): void
    {
        echo '<script type="application/ld+json">' . "\n";
        echo wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRETTY_PRINT);
        echo "\n" . '</script>' . "\n";
    }
}
/**
 */
add_action('wp_head', function () {
    if (!function_exists('is_product') || !is_product()) {
        return;
    }

    $product = function_exists('swac_get_current_product')
        ? swac_get_current_product()
        : null;

    if (!$product instanceof WC_Product) {
        return;
    }

    $product_id = $product->get_id();
    $permalink = get_permalink($product_id);
    $price = (float)$product->get_price();
    $sku = $product->get_sku() ?: (string)$product_id;
    $img_url = get_the_post_thumbnail_url($product_id, 'large') ?: '';
    $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '';

    $offer = array_filter([
        '@type' => 'Offer',
        'url' => $permalink,
        'priceCurrency' => $currency !== '' ? $currency : null,
        'price' => number_format($price, 2, '.', ''),
        'availability' => $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
    ], static fn($v) => $v !== null);

    $price_valid_until = (string)apply_filters('swac_seo_price_valid_until', '', $product);
    if ($price_valid_until !== '') {
        $offer['priceValidUntil'] = $price_valid_until;
    }

    $shipping_details = apply_filters('swac_seo_shipping_details', null, $product);
    if (is_array($shipping_details) && !empty($shipping_details)) {
        $offer['shippingDetails'] = $shipping_details;
    }

    $return_policy = apply_filters('swac_seo_return_policy', null, $product);
    if (is_array($return_policy) && !empty($return_policy)) {
        $offer['hasMerchantReturnPolicy'] = $return_policy;
    }

    $schema = [
        '@context' => 'https://schema.org/',
        '@type' => 'Product',
        'name' => $product->get_name(),
        'description' => swac_seo_build_description($product_id),
        'sku' => $sku,
        'offers' => $offer,
    ];

    if (!empty($img_url)) {
        $schema['image'] = [$img_url];
    }

    if (function_exists('swac_seo_print_jsonld')) {
        swac_seo_print_jsonld($schema);
    }
}, 5);
