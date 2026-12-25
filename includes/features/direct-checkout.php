<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check if wiseCampaign PRO is active and licensed.
 */
function wisecampaign_dc_is_pro_active()
{
    if (class_exists('\WISECAMPAIGNPRO\Classes\ProPluginLicense')) {
        return \WISECAMPAIGNPRO\Classes\ProPluginLicense::getInstance()->is_activated();
    }
    return false;
}

/**
 * Default values for every Direct Checkout setting.
 */
function wisecampaign_dc_get_defaults()
{
    /**
     * Filters the default settings. Add-ons (wiseCampaign Pro) add defaults for their own settings.
     *
     * @param array $defaults Default settings.
     */
    return apply_filters('wisecampaign_dc_defaults', [
        'dc_enabled'             => '0',
        'dc_button_text'         => 'Buy Now',
        'dc_button_color'        => '#007cba',
        'dc_button_text_color'   => '#ffffff',
        'dc_redirect_to'         => 'checkout',
        'dc_redirect_custom_url' => '',
        'dc_display_on'          => [],
    ]);
}

function wisecampaign_get_dc_option($key, $default = '')
{
    $options = get_option('wisecampaign_dc_settings');
    return isset($options[$key]) ? $options[$key] : $default;
}

/**
 * Sanitizes a full settings payload. Add-ons sanitize their own settings (wisecampaign_dc_sanitize).
 */
function wisecampaign_dc_sanitize_settings($input)
{
    $input = is_array($input) ? $input : [];
    $defaults = wisecampaign_dc_get_defaults();

    // Reads a scalar field as a string; anything else (arrays, objects) counts as missing.
    $str = function ($key) use ($input) {
        return isset($input[$key]) && is_scalar($input[$key]) ? (string) $input[$key] : '';
    };

    $text = sanitize_text_field($str('dc_button_text'));

    $redirect_to = $str('dc_redirect_to');
    if (!in_array($redirect_to, ['checkout', 'cart', 'custom'], true)) {
        // Any other value is the permalink of one of the site's pages
        $redirect_to = filter_var($redirect_to, FILTER_VALIDATE_URL) ? esc_url_raw($redirect_to) : 'checkout';
    }

    $display_on = isset($input['dc_display_on']) && is_array($input['dc_display_on']) ? $input['dc_display_on'] : [];

    $settings = [
        'dc_enabled'             => filter_var($input['dc_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
        'dc_button_text'         => $text !== '' ? $text : $defaults['dc_button_text'],
        'dc_button_color'        => sanitize_hex_color($str('dc_button_color')) ?: $defaults['dc_button_color'],
        'dc_button_text_color'   => sanitize_hex_color($str('dc_button_text_color')) ?: $defaults['dc_button_text_color'],
        'dc_redirect_to'         => $redirect_to,
        'dc_redirect_custom_url' => esc_url_raw($str('dc_redirect_custom_url')),
        'dc_display_on'          => array_values(array_intersect(['single_product', 'shop_page'], array_map('sanitize_key', array_filter($display_on, 'is_string')))),
    ];

    /**
     * Filters the sanitized settings. Add-ons sanitize and add their own settings from $input.
     *
     * @param array $settings Sanitized settings.
     * @param array $input    The raw payload from the admin app.
     */
    return apply_filters('wisecampaign_dc_sanitize', $settings, $input);
}

/**
 * =================================================================
 * BACK-END ADMIN PAGE (React module: modules/wise-direct-checkout)
 * =================================================================
 */

function wisecampaign_dc_register_rest_routes()
{
    $permission = function () {
        return current_user_can('manage_options');
    };

    register_rest_route('wisecampaign/v1', '/direct-checkout', [
        [
            'methods'             => 'GET',
            'callback'            => 'wisecampaign_dc_rest_get_settings',
            'permission_callback' => $permission,
        ],
        [
            'methods'             => 'POST',
            'callback'            => 'wisecampaign_dc_rest_save_settings',
            'permission_callback' => $permission,
        ],
    ]);
}
add_action('rest_api_init', 'wisecampaign_dc_register_rest_routes');

/**
 * Settings plus everything the admin app needs to draw the live preview.
 */
function wisecampaign_dc_rest_get_settings()
{
    $saved = get_option('wisecampaign_dc_settings', []);
    $settings = array_merge(wisecampaign_dc_get_defaults(), is_array($saved) ? $saved : []);
    $settings['dc_display_on'] = array_values((array) $settings['dc_display_on']);

    $pages = array_map(function ($page) {
        return [
            'id'    => $page->ID,
            'title' => $page->post_title,
            'url'   => get_permalink($page->ID),
        ];
    }, get_pages(['sort_column' => 'post_title']));

    /**
     * Filters what the admin app gets. Add-ons add the data their own options need.
     *
     * @param array $data     Admin app data.
     * @param array $settings Saved settings merged over the defaults.
     */
    $data = apply_filters('wisecampaign_dc_admin_data', [
        'settings' => $settings,
        'pages'    => $pages,
        'isPro'    => wisecampaign_dc_is_pro_active(),
    ], $settings);

    $response = rest_ensure_response($data);
    // Some hosts cache REST responses; settings and license status must always be fresh.
    $response->header('Cache-Control', 'no-store');
    return $response;
}

function wisecampaign_dc_rest_save_settings(WP_REST_Request $request)
{
    $settings = wisecampaign_dc_sanitize_settings($request->get_json_params());
    // Keep what an add-on saved while it is switched off (its settings come back with it)
    $current = get_option('wisecampaign_dc_settings', []);
    if (is_array($current)) {
        $settings += $current;
    }
    update_option('wisecampaign_dc_settings', $settings);

    return rest_ensure_response([
        'success'  => true,
        'settings' => $settings,
    ]);
}

// The live preview renders the real storefront button, so it needs the storefront stylesheet.
function wisecampaign_direct_checkout_admin_scripts($hook)
{
    if (strpos($hook, 'wisecampaign_checkout') === false) {
        return;
    }
    wp_enqueue_style(
        'wisecampaign-dc-styles',
        WISECAMPAIGN_DIR_URL . 'includes/css/direct-checkout.css',
        [],
        '1.7.0'
    );
    /** Fires after the live preview's storefront styles are enqueued on the admin page (see wisecampaign_dc_enqueued). */
    do_action('wisecampaign_dc_admin_enqueued');
}
add_action('admin_enqueue_scripts', 'wisecampaign_direct_checkout_admin_scripts');

/**
 * =================================================================
 * FRONT-END LOGIC
 * =================================================================
 */

function wisecampaign_dc_enqueue_frontend_assets()
{
    $settings = get_option('wisecampaign_dc_settings');
    if (empty($settings['dc_enabled']) || '1' !== $settings['dc_enabled']) {
        return;
    }

    wp_enqueue_style(
        'wisecampaign-dc-styles',
        WISECAMPAIGN_DIR_URL . 'includes/css/direct-checkout.css',
        [],
        '1.7.0'
    );

    $button_bg_color = wisecampaign_get_dc_option('dc_button_color', '#007cba');
    $button_text_color = wisecampaign_get_dc_option('dc_button_text_color', '#ffffff');

    // Colors are applied through CSS variables in direct-checkout.css
    $custom_css = "
        .wisecampaign-buy-now-button {
            --wc-dc-bg: " . esc_attr($button_bg_color) . ";
            --wc-dc-text: " . esc_attr($button_text_color) . ";
        }
    ";
    wp_add_inline_style('wisecampaign-dc-styles', $custom_css);

    /**
     * Fires after the Buy Now button styles are enqueued on a storefront page. Add-ons enqueue the
     * styles for their own button options here.
     *
     * @param array $settings Saved settings.
     */
    do_action('wisecampaign_dc_enqueued', $settings);
}
add_action('wp_enqueue_scripts', 'wisecampaign_dc_enqueue_frontend_assets');

function wisecampaign_dc_initialize_frontend_button()
{
    $settings = get_option('wisecampaign_dc_settings');
    if (empty($settings['dc_enabled']) || '1' !== $settings['dc_enabled']) {
        return;
    }
    $display_locations = wisecampaign_get_dc_option('dc_display_on', []);

    if (in_array('single_product', (array) $display_locations)) {
        /**
         * Filters the WooCommerce hook that prints Buy Now on product pages. Add-ons with other
         * placements return woocommerce_before_add_to_cart_button for "before Add to Cart".
         *
         * @param string $hook     Action hook name.
         * @param array  $settings Saved settings.
         */
        $hook = apply_filters('wisecampaign_dc_single_product_hook', 'woocommerce_after_add_to_cart_button', $settings);
        add_action($hook, 'wisecampaign_dc_render_buy_now_button');
    }
    if (in_array('shop_page', (array) $display_locations)) {
        add_action('woocommerce_after_shop_loop_item', 'wisecampaign_dc_render_buy_now_button', 15);
    }
}
add_action('wp', 'wisecampaign_dc_initialize_frontend_button');

/**
 * Determines the redirect URL and renders the "Buy Now" button on storefront.
 */
function wisecampaign_dc_render_buy_now_button()
{
    global $product;
    if (!$product || !$product->is_purchasable()) {
        return;
    }
    if ((is_shop() || is_product_category() || is_product_tag()) && !$product->is_type('simple')) {
        return;
    }

    $button_text = wisecampaign_get_dc_option('dc_button_text', 'Buy Now');
    $redirect_to = wisecampaign_get_dc_option('dc_redirect_to', 'checkout');
    $redirect_url = '';

    switch ($redirect_to) {
        case 'cart':
            $redirect_url = wc_get_cart_url();
            break;
        case 'checkout':
            $redirect_url = wc_get_checkout_url();
            break;
        case 'custom':
            $custom_url = wisecampaign_get_dc_option('dc_redirect_custom_url', '');
            if (!empty($custom_url)) {
                $redirect_url = esc_url($custom_url);
            }
            break;
        default:
            if (filter_var($redirect_to, FILTER_VALIDATE_URL)) {
                $redirect_url = esc_url($redirect_to);
            }
            break;
    }

    // Fallback to the checkout page if no valid URL was determined
    if (empty($redirect_url)) {
        $redirect_url = wc_get_checkout_url();
    }

    // wisecampaign_source credits the sale to Direct Checkout in WiseCampaign Analytics
    $buy_now_url = add_query_arg(['add-to-cart' => $product->get_id(), 'wisecampaign_source' => 'checkout'], $redirect_url);
    $extra_classes = [];

    if (is_shop() || is_product_category() || is_product_tag()) {
        $extra_classes[] = 'wisecampaign-buy-now-loop';
    }

    $settings = (array) get_option('wisecampaign_dc_settings', []);

    /**
     * Filters the Buy Now button's extra CSS classes. Add-ons add their template, animation, hover
     * and placement classes.
     *
     * @param string[]    $extra_classes CSS classes.
     * @param array       $settings      Saved settings.
     * @param \WC_Product $product       The product.
     */
    $extra_classes = (array) apply_filters('wisecampaign_dc_button_classes', $extra_classes, $settings, $product);

    /**
     * Filters the Buy Now button's inner HTML (the escaped button text). Add-ons add an icon.
     *
     * @param string      $button_content Inner HTML.
     * @param array       $settings       Saved settings.
     * @param \WC_Product $product        The product.
     */
    $button_content = (string) apply_filters('wisecampaign_dc_button_content', esc_html($button_text), $settings, $product);

    $class_attr = !empty($extra_classes) ? ' ' . implode(' ', $extra_classes) : '';
    // Text plus an add-on's inline SVG icon
    $allowed_html = [
        'span' => ['class' => true],
        'svg'  => ['viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'xmlns' => true, 'aria-hidden' => true, 'focusable' => true],
        'path' => ['d' => true, 'fill' => true],
    ];

    echo '<a href="' . esc_url($buy_now_url) . '" rel="nofollow" class="' . esc_attr('button alt wisecampaign-buy-now-button' . $class_attr) . '">' . wp_kses($button_content, $allowed_html) . '</a>';
}
