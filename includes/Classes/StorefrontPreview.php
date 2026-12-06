<?php

namespace WISECAMPAIGN\Classes;

if (!defined('ABSPATH')) {
    exit;
}

use WISECAMPAIGN\Traits\SingletonTrait;

/**
 * Lets a store admin see a design on the real storefront before it goes live.
 *
 * A link such as /?wisecampaign_preview=banner shows that design to the logged-in admin only,
 * whether it is switched on or not, with a small note that only they can see it. Visitors never
 * see a design that is off, and previews are not counted in analytics.
 */
class StorefrontPreview
{
    use SingletonTrait;

    const PARAM = 'wisecampaign_preview';

    public function __construct()
    {
        add_action('wp_footer', [$this, 'render_notice'], 99);
    }

    /**
     * Labels of the designs that can be previewed, by key.
     */
    public static function modules()
    {
        return [
            'banner'       => __('banner', 'wisecampaign'),
            'popup'        => __('exit-intent popup', 'wisecampaign'),
            'stockbar'     => __('stock bar', 'wisecampaign'),
            'notification' => __('sales notification', 'wisecampaign'),
        ];
    }

    /**
     * The design this storefront request previews, or '' when it is a normal page view.
     */
    public static function current()
    {
        if (is_admin() || wp_doing_ajax() || empty($_GET[self::PARAM])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return '';
        }
        $module = sanitize_key(wp_unslash($_GET[self::PARAM])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!isset(self::modules()[$module]) || !current_user_can('manage_options')) {
            return '';
        }
        return $module;
    }

    /**
     * Whether this request previews the given design.
     */
    public static function is($module)
    {
        return self::current() === $module;
    }

    /**
     * Storefront links that open each preview: the stock bar opens on a product page.
     */
    public static function urls()
    {
        $home = home_url('/');
        $product = $home;
        if (function_exists('wc_get_products')) {
            // A product that tracks stock shows the bar with real numbers
            $ids = wc_get_products(['status' => 'publish', 'limit' => 1, 'return' => 'ids', 'manage_stock' => true]);
            if (!$ids) {
                $ids = wc_get_products(['status' => 'publish', 'limit' => 1, 'return' => 'ids']);
            }
            if ($ids) {
                $product = get_permalink($ids[0]) ?: $home;
            }
        }

        $urls = [];
        foreach (array_keys(self::modules()) as $module) {
            $urls[$module] = add_query_arg(self::PARAM, $module, $module === 'stockbar' ? $product : $home);
        }
        return $urls;
    }

    /**
     * A small note on preview pages, so the admin knows visitors don't see the design.
     */
    public function render_notice()
    {
        $module = self::current();
        if ($module === '') {
            return;
        }
        $exit = remove_query_arg(self::PARAM);
        /* translators: %s: design name, such as "banner" */
        $text = sprintf(__('Preview of your %s. Only you can see it here.', 'wisecampaign'), self::modules()[$module]);
        ?>
        <div id="wisecampaign-preview-note" role="status" style="position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:2147483646;display:flex;align-items:center;gap:12px;max-width:calc(100% - 32px);padding:10px 12px 10px 16px;border-radius:999px;background:#0f172a;color:#fff;font:600 13px/1.4 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;box-shadow:0 10px 30px rgba(15,23,42,.35);">
            <span style="width:8px;height:8px;flex:none;border-radius:50%;background:#f59e0b;"></span>
            <span><?php echo esc_html($text); ?></span>
            <a href="<?php echo esc_url($exit); ?>" style="flex:none;padding:6px 12px;border-radius:999px;background:#fff;color:#0f172a;text-decoration:none;font-weight:700;"><?php esc_html_e('Exit preview', 'wisecampaign'); ?></a>
        </div>
        <?php
    }
}
