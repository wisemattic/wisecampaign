<?php

namespace WISECAMPAIGN\Compat;

if (!defined('ABSPATH')) {
    exit;
}

use WISECAMPAIGN\Traits\SingletonTrait;

/**
 * Makes wiseCampaign work with the WoodMart theme. Loaded only while WoodMart (or a child theme of it) is active.
 *
 * - Styles: WoodMart's base.css styles every button (position, background, colors) with the same specificity
 *   as our classes and loaded after our stylesheets, so it won: the floating wiseCart button lost its
 *   position: fixed and ended up below the footer. Our stylesheets now load after base.css.
 * - wiseCart: WoodMart opens its own side cart after Add to Cart and from its header and toolbar cart icons.
 *   While wiseCart is on, only wiseCart opens.
 * - Sticky add-to-cart bar: WoodMart prints the add-to-cart form a second time in its sticky bar, which runs
 *   our form hooks again. Callbacks that add blocks to the form skip it (in_sticky_add_to_cart()).
 * - Floating buttons and popups move above WoodMart's mobile bottom toolbar and sticky add-to-cart bar
 *   (includes/css/compat-woodmart.css).
 */
class WoodMart
{
    use SingletonTrait;

    /** WoodMart's base stylesheet: our stylesheets load after it. */
    const BASE_STYLE = 'wd-style-base';

    private function __construct()
    {
        add_action('wp_print_styles', [$this, 'load_styles_after_theme'], 1);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets'], 10001);
        add_filter('woodmart_localized_string_array', [$this, 'keep_theme_side_cart_closed']);
    }

    /**
     * True when the active theme is WoodMart or a child theme of it.
     */
    public static function is_active()
    {
        return 'woodmart' === get_template();
    }

    /**
     * True while WoodMart prints its sticky add-to-cart bar (woodmart_sticky_single_add_to_cart() runs on this
     * action). That bar has a fixed height, so blocks added to the add-to-cart form break it.
     */
    public static function in_sticky_add_to_cart()
    {
        return doing_action('woodmart_before_wp_footer');
    }

    /**
     * Makes every wiseCampaign stylesheet (free and Pro) depend on WoodMart's base.css, so it prints after it
     * and our rules win ties of specificity. Runs just before the head styles print.
     */
    public function load_styles_after_theme()
    {
        if (is_admin()) {
            return;
        }
        $styles = wp_styles();
        if (!isset($styles->registered[self::BASE_STYLE])) {
            return;
        }
        // Matches both wp-content/plugins/wisecampaign/ and wp-content/plugins/wisecampaign-pro/
        $prefix = WP_PLUGIN_URL . '/wisecampaign';
        foreach ($styles->queue as $handle) {
            $style = $styles->registered[$handle] ?? null;
            if (!$style || !is_string($style->src) || strpos($style->src, $prefix) !== 0) {
                continue;
            }
            if (!in_array(self::BASE_STYLE, $style->deps, true)) {
                $style->deps[] = self::BASE_STYLE;
            }
        }
    }

    public function enqueue_assets()
    {
        if (is_admin()) {
            return;
        }
        wp_enqueue_style('wisecampaign-compat-woodmart', WISECAMPAIGN_DIR_URL . 'includes/css/compat-woodmart.css', [], WISECAMPAIGN_VERSION);

        if ($this->wisecart_takes_over() && wp_script_is('wisecampaign-wisecart', 'enqueued')) {
            // WoodMart's cart icons (header and mobile toolbar) open its side cart from a click handler on body.
            // This listener runs first, in the capture phase, and opens wiseCart instead.
            wp_add_inline_script('wisecampaign-wisecart', "document.addEventListener('click', function (e) {
    var opener = e.target.closest && e.target.closest('.cart-widget-opener');
    if (!opener || typeof window.wiseCartOpenCart !== 'function') { return; }
    e.preventDefault();
    e.stopPropagation();
    window.wiseCartOpenCart();
}, true);");
        }
    }

    /**
     * WoodMart's "Action after add to cart" (Theme Settings > Shop) opens its side cart ("widget") or a popup
     * ("popup") after a product is added. wiseCart opens there too, so the theme's side cart is turned off,
     * and its popup too while wiseCart opens itself after Add to Cart.
     */
    public function keep_theme_side_cart_closed($settings)
    {
        if (!is_array($settings) || !$this->wisecart_takes_over()) {
            return $settings;
        }
        $action = $settings['add_to_cart_action'] ?? '';
        $auto_open = 'yes' === \WISECAMPAIGN\Features\WiseCart::getInstance()->get_option('wc_auto_open_cart');
        if ('widget' === $action || ('popup' === $action && $auto_open)) {
            $settings['add_to_cart_action'] = 'nothing';
        }
        return $settings;
    }

    /**
     * wiseCart replaces WoodMart's cart while it is on. Its drawer is printed even when the floating button
     * is set to "hidden" (wiseCart.php render_cart_components()), so the theme's cart icons open it then too.
     */
    private function wisecart_takes_over()
    {
        if (!class_exists('\WISECAMPAIGN\Features\WiseCart', false)) {
            return false;
        }
        return 'yes' === \WISECAMPAIGN\Features\WiseCart::getInstance()->get_option('wc_enable_wisecart');
    }
}
