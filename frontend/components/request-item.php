<?php
/**
 * 📝 FRONTEND: UNLISTED ITEM / PRODUCT REQUEST FORM
 *
 * Shortcode: [swac_request_item]
 *
 * Zero-server-state client-side inquiry form allowing visitors to request
 * unlisted or out-of-stock items directly via WhatsApp.
 *
 * @package StatelessWaCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('swac_request_item_shortcode')) {
    /**
     * Render the unlisted item request form shortcode.
     *
     * @param array $atts Shortcode attributes.
     * @return string
     */
    function swac_request_item_shortcode(array $atts = []): string
    {
        $cfg = swac_get_config();
        $parsed = shortcode_atts([
            'title' => __('Request an Unlisted Item', 'fast-commerce-engine'),
            'subtitle' => __('Can\'t find what you\'re looking for? Share the details below and we\'ll check availability on WhatsApp.', 'fast-commerce-engine'),
            'item_label' => __('Item Name & Details', 'fast-commerce-engine'),
            'placeholder' => __('e.g. Brand name, pack size, or quantity...', 'fast-commerce-engine'),
        ], $atts, 'swac_request_item');

        if (file_exists(SWAC_PATH . 'assets/css/request-form.css')) {
            wp_enqueue_style('swac-request-form-style', SWAC_URL . 'assets/css/request-form.css', [], SWAC_VERSION);
        }
        if (file_exists(SWAC_PATH . 'assets/js/request-form.js')) {
            $rf_deps = wp_script_is('swac-delivery-engine', 'registered') ? ['swac-delivery-engine'] : [];
            wp_enqueue_script('swac-request-form-script', SWAC_URL . 'assets/js/request-form.js', $rf_deps, SWAC_VERSION, [
                'strategy' => 'defer',
                'in_footer' => true,
            ]);
        }

        $prefill = '';
        if (isset($_GET['item'])) {
            $prefill = sanitize_text_field(wp_unslash((string)$_GET['item']));
        } elseif (isset($_GET['med'])) {
            $prefill = sanitize_text_field(wp_unslash((string)$_GET['med']));
        }

        $city_suffix = !empty($cfg['city_name']) ? ' (' . $cfg['city_name'] . ')' : '';

        ob_start();
        ?>
        <div class="swac-rf-wrap" id="swac-request-item-wrap">
            <div class="swac-rf-hero">
                <h2 class="swac-rf-title"><?php echo esc_html((string)$parsed['title']); ?></h2>
                <p class="swac-rf-subtitle"><?php echo esc_html((string)$parsed['subtitle']); ?></p>
            </div>

            <div class="swac-rf-card">
                <form id="swac-rf-form"
                      class="swac-rf-form"
                      data-wa-base-url="<?php echo esc_attr((string)$cfg['base_url']); ?>"
                      data-wa-name="<?php echo esc_attr((string)$cfg['store_name']); ?>"
                      data-city-name="<?php echo esc_attr((string)$cfg['city_name']); ?>"
                      novalidate>

                    <div class="swac-rf-field">
                        <label for="swac-rf-name">
                            <?php echo esc_html__('Your Name', 'fast-commerce-engine'); ?>
                            <span class="swac-rf-opt"><?php echo esc_html__('(optional)', 'fast-commerce-engine'); ?></span>
                        </label>
                        <input type="text" id="swac-rf-name" name="swac_rf_name" autocomplete="name" placeholder="<?php echo esc_attr__('e.g. Alex Smith', 'fast-commerce-engine'); ?>">
                    </div>

                    <div class="swac-rf-field">
                        <label for="swac-rf-phone">
                            <?php echo esc_html__('Phone Number', 'fast-commerce-engine'); ?> <span class="swac-rf-req" aria-hidden="true">*</span>
                        </label>
                        <input type="tel" id="swac-rf-phone" name="swac_rf_phone" autocomplete="tel" inputmode="tel" placeholder="<?php echo esc_attr__('Mobile / WhatsApp number', 'fast-commerce-engine'); ?>">
                        <p class="swac-rf-err" id="swac-rf-phone-err" role="alert"></p>
                    </div>

                    <div class="swac-rf-field">
                        <label for="swac-rf-pincode">
                            <?php echo esc_html__('Delivery Postal Code', 'fast-commerce-engine') . esc_html($city_suffix); ?> <span class="swac-rf-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" id="swac-rf-pincode" name="swac_rf_pincode" autocomplete="postal-code" maxlength="10" placeholder="<?php echo esc_attr__('e.g. 400001', 'fast-commerce-engine'); ?>">
                        <p class="swac-rf-err" id="swac-rf-pincode-err" role="alert"></p>
                    </div>

                    <div class="swac-rf-field">
                        <label for="swac-rf-items">
                            <?php echo esc_html((string)$parsed['item_label']); ?> <span class="swac-rf-req" aria-hidden="true">*</span>
                        </label>
                        <textarea id="swac-rf-items" name="swac_rf_items" rows="3" placeholder="<?php echo esc_attr((string)$parsed['placeholder']); ?>"><?php echo esc_textarea($prefill); ?></textarea>
                        <p class="swac-rf-err" id="swac-rf-items-err" role="alert"></p>
                    </div>

                    <div class="swac-rf-field">
                        <label for="swac-rf-notes">
                            <?php echo esc_html__('Additional Notes', 'fast-commerce-engine'); ?>
                            <span class="swac-rf-opt"><?php echo esc_html__('(optional)', 'fast-commerce-engine'); ?></span>
                        </label>
                        <input type="text" id="swac-rf-notes" name="swac_rf_notes" placeholder="<?php echo esc_attr__('Preferred brand, urgency, etc.', 'fast-commerce-engine'); ?>">
                    </div>

                    <?php
                    $privacy_url = function_exists('get_privacy_policy_url') ? (string)get_privacy_policy_url() : '';
                    ?>
                    <p class="swac-rf-privacy" style="font-size:11px;line-height:1.45;opacity:0.75;margin:8px 0 10px;text-align:center;">
                        <?php echo esc_html__('Details are not stored on this website — they open directly in WhatsApp (Meta) so our team can respond.', 'fast-commerce-engine'); ?>
                        <?php if ($privacy_url !== '') : ?>
                            <a href="<?php echo esc_url($privacy_url); ?>" target="_blank" rel="noopener" style="text-decoration:underline;"><?php echo esc_html__('Privacy Policy', 'fast-commerce-engine'); ?></a>.
                        <?php endif; ?>
                    </p>

                    <button type="submit" id="swac-rf-submit" class="swac-rf-submit">
                        <?php echo esc_html__('Send Request on WhatsApp', 'fast-commerce-engine'); ?>
                    </button>
                </form>

                <div id="swac-rf-success" class="swac-rf-success" hidden role="status" aria-live="polite">
                    <strong><?php echo esc_html__('WhatsApp is opening with your request.', 'fast-commerce-engine'); ?></strong>
                    <span><?php echo esc_html__('Please send the pre-filled message in WhatsApp (you can also attach a photo there if needed).', 'fast-commerce-engine'); ?></span>
                </div>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
    add_shortcode('swac_request_item', 'swac_request_item_shortcode');
}
