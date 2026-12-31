<?php

use WISECAMPAIGN\Classes\SalesNotification;

/*
 * Plugin Name:       wiseCampaign – Side Cart, Countdown Timer, Exit Intent Popup & Loyalty Points for WooCommerce
 * Plugin URI:        https://wisemattic.com/wisecampaign
 * Description:       Increase WooCommerce average order value with a side cart and free shipping bar, countdown timer bar, exit intent popup, loyalty points, sales popups, stock scarcity bar and automatic discounts.
 * Version:           2.5.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * WC requires at least: 4.0
 * WC tested up to:   11.4
 * Author:            Wisemattic
 * Author URI:        https://wisemattic.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wisecampaign
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WISECAMPAIGN_VERSION')) {
    define('WISECAMPAIGN_VERSION', '2.5.0');
}


// Ensure plugin helper functions are available.
if (!function_exists('is_plugin_active')) {
    include_once ABSPATH . 'wp-admin/includes/plugin.php';
}

if (!function_exists('wisecampaign_is_wc_active')) {
    /**
     * Determine whether WooCommerce is active.
     *
     * @return bool
     */
    function wisecampaign_is_wc_active()
    {
        if (class_exists('WooCommerce')) {
            return true;
        }

        if (function_exists('is_plugin_active') && is_plugin_active('woocommerce/woocommerce.php')) {
            return true;
        }

        if (is_multisite()) {
            $network_plugins = get_site_option('active_sitewide_plugins', []);
            if (isset($network_plugins['woocommerce/woocommerce.php'])) {
                return true;
            }
        }

        return false;
    }
}

if (!defined('WISECAMPAIGN_HAS_WC')) {
    define('WISECAMPAIGN_HAS_WC', wisecampaign_is_wc_active());
}

// if (!WISECAMPAIGN_HAS_WC) {
//     add_action('admin_notices', 'wisecampaign_render_wc_missing_notice');
//}

/**
 * ------------------------------------------------------------------
 *  WooCommerce Compatibility Declarations for WC 10.3.5+
 * ------------------------------------------------------------------
 *  Declares compatibility with:
 *  - HPOS (custom_order_tables)
 *  - Cart & Checkout Blocks
 *  - Product Block Editor
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {

        // HPOS compatibility
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );

        // Cart & Checkout Blocks compatibility
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks',
            __FILE__,
            true
        );

        // Product Blocks compatibility
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'product_block_editor',
            __FILE__,
            true
        );
    }
});


/**
 * wiseCampaign Pro before 2.4.0 expects Pro code that this version moved into Pro, so some of
 * its features stay hidden until it is updated.
 */
add_action('admin_notices', function () {
    if (!defined('WISECAMPAIGN_PRO_VERSION') || version_compare(WISECAMPAIGN_PRO_VERSION, '2.4.0', '>=') || !current_user_can('update_plugins')) {
        return;
    }
    printf(
        '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
        esc_html(sprintf(
            /* translators: %s: installed wiseCampaign Pro version */
            __('wiseCampaign Pro %s is older than this version of wiseCampaign needs. Update wiseCampaign Pro to 2.4.0 or later; until then some of its features stay hidden.', 'wisecampaign'),
            WISECAMPAIGN_PRO_VERSION
        )),
        esc_url(admin_url('plugins.php')),
        esc_html__('Go to Plugins', 'wisecampaign')
    );
});

// Autoload required classes using Composer
require_once plugin_dir_path(__FILE__) . 'vendor/autoload.php';

if (!function_exists('wisecampaign_is_pro_active')) {
    /**
     * Whether wiseCampaign Pro is active, also before it is loaded.
     *
     * @return bool
     */
    function wisecampaign_is_pro_active()
    {
        return is_plugin_active('wisecampaign-pro/wisecampaign-pro.php');
    }
}

if (!function_exists('wisecampaign_fs') && !wisecampaign_is_pro_active()) {
    /**
     * Freemius SDK instance: opt-in usage statistics and the deactivation form.
     *
     * wiseCampaign Pro is the same Freemius product and starts the SDK itself, so this is for sites
     * without Pro. The ID and the slug must stay the same in both plugins: the SDK finds a site's saved
     * data by them. The slug must also differ from this plugin's folder name, or the SDK would answer
     * WordPress' requests for the free plugin with Pro.
     *
     * This function must stay in this file: the SDK finds the plugin's main file from its caller.
     *
     * @return Freemius
     */
    function wisecampaign_fs()
    {
        global $wisecampaign_fs;

        if (!isset($wisecampaign_fs)) {
            // Loaded here and not by Composer: Composer runs a package's file once per request, so it
            // would skip the copy of the SDK in wiseCampaign Pro, and the SDK has to see every copy to
            // use the newest one.
            require_once plugin_dir_path(__FILE__) . 'vendor/freemius/wordpress-sdk/start.php';

            $wisecampaign_fs = fs_dynamic_init([
                'id' => '16081',
                'slug' => 'wisecampaign-pro',
                'premium_slug' => 'wisecampaign-pro',
                'type' => 'plugin',
                'public_key' => 'pk_a5026ba144935f1bb0b7cc7a57a70',
                'is_premium' => false,
                'has_premium_version' => false,
                'has_addons' => false,
                'has_paid_plans' => false,
                'is_org_compliant' => true,
                // Pro runs next to this plugin. Without this, the SDK turns one of them off.
                'parallel_activation' => [
                    'enabled' => true,
                    'premium_version_basename' => 'wisecampaign-pro/wisecampaign-pro.php',
                ],
                'menu' => [
                    'slug' => 'wisecampaign_getting_started',
                    'account' => false,
                    'contact' => false,
                    'support' => false,
                    'pricing' => false,
                    'affiliation' => false,
                ],
            ]);
        }

        return $wisecampaign_fs;
    }

    wisecampaign_fs();
    // The SDK replaces our uninstall hook with its own when the plugin is deactivated
    wisecampaign_fs()->add_action('after_uninstall', ['WISECAMPAIGN\\Classes\\Uninstaller', 'run']);
}
\WISECAMPAIGN\Classes\OptIn::getInstance();

// Modules turned off on the Getting Started page are not loaded at all.
use WISECAMPAIGN\Classes\Modules;

// Sales Notification also runs without WooCommerce, using simulated orders.
if (Modules::is_enabled('socialproof')) {
    require_once plugin_dir_path(__FILE__) . 'includes/features/SalesNotification.php';
}

if (WISECAMPAIGN_HAS_WC) {
    if (Modules::is_enabled('checkout')) {
        require_once plugin_dir_path(__FILE__) . 'includes/features/direct-checkout.php';
    }
    if (Modules::is_enabled('wisecart')) {
        require_once plugin_dir_path(__FILE__) . 'includes/features/wiseCart.php';
    }
    // Lowercase "features": the folder name is case-sensitive on Linux servers.
    // WiseVideo Commerce: product videos in the gallery (wiseCampaign Pro adds shoppable reels through its hooks)
    if (Modules::is_enabled('wisevideo')) {
        require_once plugin_dir_path(__FILE__) . 'includes/features/WiseVideoCommerce.php';
    }
    // Product Table: [product_table id="N"] (wiseCampaign Pro adds designs, columns, sources, filters and "add selected")
    if (Modules::is_enabled('producttable')) {
        require_once plugin_dir_path(__FILE__) . 'includes/features/WiseProductTable.php';
    }
    // Discount Manager: "Simple" discounts (wiseCampaign Pro adds more discount types through its hooks)
    if (Modules::is_enabled('discountmanager')) {
        foreach (['DiscountManager', 'DiscountListTable', 'DiscountApplier', 'GlobalPromotions', 'Discounts'] as $wisecampaign_discount_class) {
            require_once plugin_dir_path(__FILE__) . 'includes/features/discounts/' . $wisecampaign_discount_class . '.php';
        }
        unset($wisecampaign_discount_class);
    }
}

// Import classes
use WISECAMPAIGN\Classes\Banner;
use WISECAMPAIGN\Classes\BannerAnalytics;
use WISECAMPAIGN\Classes\Menu;
use WISECAMPAIGN\Classes\Register;
use WISECAMPAIGN\Classes\StockBar;
use WISECAMPAIGN\Classes\WiseBannerV2;
use WISECAMPAIGN\Classes\LiveDefaults;
use WISECAMPAIGN\Classes\StorefrontPreview;

/**
 * Main class for the WiseCampaign plugin
 */
class Wisecampaign
{

    private static $instance;
    private static $plugin_dir_path;
    private static $plugin_dir_url;

    public static function get_instance()
    {
        if (!isset(self::$instance)) {
            self::$instance = new self();
            self::$instance->init();
        }
        return self::$instance;
    }

    private function init()
    {
        $this->include_require_files();
        $this->register_classes();
        $this->register_hooks();

        add_action('plugins_loaded', function () {
            do_action('wisecampaign_loaded');
        });
    }

    private function include_require_files()
    {
        self::$plugin_dir_path = plugin_dir_path(__FILE__);
        self::$plugin_dir_url = plugin_dir_url(__FILE__);

        define('WISECAMPAIGN_DIR_PATH', self::$plugin_dir_path);
        define('WISECAMPAIGN_DIR_URL', self::$plugin_dir_url);
    }

    private function register_classes()
    {
        Menu::getInstance();
        Register::getInstance();
        Banner::getInstance();

        // Initialize Modular System
        $module_manager = \WISECAMPAIGN\Classes\Modular\ModuleManager::get_instance();
        $module_manager->register_module('wise-stock-bar', [
            'name' => 'wiseStockBar',
            'menu_slug' => 'wise_stock_bar'
        ]);

        $module_manager->register_module('wise-banner-v2', [
            'name' => 'wiseBannerV2',
            'menu_slug' => 'wise_banner_v2'
        ]);

        $module_manager->register_module('getting-started', [
            'name' => 'Getting Started',
            'menu_slug' => 'wisecampaign_getting_started'
        ]);

        $module_manager->register_module('wise-analytics', [
            'name' => 'Analytics',
            'menu_slug' => 'wisecampaign_analytics',
            'dev_port' => 5179
        ]);

        $module_manager->register_module('wise-video-commerce', [
            'name' => 'WiseVideo Commerce',
            'menu_slug' => 'wise_video_commerce',
            'dev_port' => 5174
        ]);

        $module_manager->register_module('wise-product-table', [
            'name' => 'Wise Product Table',
            'menu_slug' => 'wise_product_table',
            'dev_port' => 5175
        ]);

        $module_manager->register_module('wise-direct-checkout', [
            'name' => 'Direct Checkout',
            'menu_slug' => 'wisecampaign_checkout',
            'dev_port' => 5176
        ]);

        $module_manager->register_module('wise-sales-notification', [
            'name' => 'Sales Notification',
            'menu_slug' => 'wisecampaign_notification',
            'dev_port' => 5177
        ]);

        $module_manager->register_module('wise-cart', [
            'name' => 'wiseCart',
            'menu_slug' => 'wisecampaign_cart',
            'dev_port' => 5178
        ]);

        $module_manager->register_module('wise-rewards', [
            'name' => 'wiseRewards',
            'menu_slug' => 'wisecampaign_rewards',
            'dev_port' => 5180
        ]);

        Modules::getInstance();
        // Admins can see a design on the storefront before it goes live
        StorefrontPreview::getInstance();
        // Store-wide analytics for every module; always on, modules that are off simply report nothing
        WISECAMPAIGN\Classes\Analytics::getInstance();

        if (Modules::is_enabled('socialproof')) {
            WISECAMPAIGN\Classes\SalesNotification::getInstance();
        }

        if (WISECAMPAIGN_HAS_WC) {
            if (Modules::is_enabled('stockbar')) {
                StockBar::getInstance();
            }
            if (Modules::is_enabled('wisecart')) {
                WISECAMPAIGN\Features\WiseCart::getInstance();
            }
            if (Modules::is_enabled('rewards')) {
                \WISECAMPAIGN\Rewards\Rewards::getInstance();
            }
            if (Modules::is_enabled('wisevideo')) {
                \WISECAMPAIGN\Features\WiseVideoCommerce::getInstance();
            }
            if (Modules::is_enabled('producttable')) {
                \WISECAMPAIGN\Features\WiseProductTable::getInstance();
            }
            if (Modules::is_enabled('discountmanager')) {
                \WISECAMPAIGN\Features\Discounts\Discounts::getInstance();
            }
        }

        // While Product Table is off (or WooCommerce is missing), pages keep their [product_table] shortcodes:
        // print nothing instead of the raw tag.
        add_action('init', function () {
            if (!shortcode_exists('product_table')) {
                add_shortcode('product_table', '__return_empty_string');
            }
        }, 99);

        if (Modules::is_enabled('banner')) {
            WiseBannerV2::getInstance();
            BannerAnalytics::getInstance();
        }

        // Theme fixes; after_setup_theme so a theme previewed in the Customizer counts as the active one
        add_action('after_setup_theme', function () {
            if (\WISECAMPAIGN\Compat\WoodMart::is_active()) {
                \WISECAMPAIGN\Compat\WoodMart::getInstance();
            }
        });
    }

    private function register_hooks()
    {
        $this->on_activation();
        // register_activation_hook(__FILE__, [$this, 'on_activation']);
        register_deactivation_hook(__FILE__, [$this, 'wise_campaign_deactivate']);
        register_uninstall_hook(__FILE__, ['Wisecampaign', 'uninstall']);
    }

    /**
     * Runs during plugin activation.
     *
     * @return void
     */
    public function on_activation()
    {
        // if (!WISECAMPAIGN_HAS_WC) {
        //     deactivate_plugins(plugin_basename(__FILE__));
        //     wp_die(
        //         esc_html__('wiseCampaign requires WooCommerce to be installed and active before it can be enabled.', 'wisecampaign'),
        //         esc_html__('Missing dependency', 'wisecampaign'),
        //         ['back_link' => true]
        //     );
        // }

        // Before any default is written: stores that already ran wiseCampaign keep what is on
        LiveDefaults::maybe_upgrade();
        $this->wise_campaign_create_banner_table();
    }

    public static function uninstall()
    {
        \WISECAMPAIGN\Classes\Uninstaller::run();
    }

    function wise_campaign_deactivate()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'wc_banners';

        $json_file = WISECAMPAIGN_DIR_PATH . 'includes/Database/banners.json';
        $banners = [];

        if (file_exists($json_file)) {
            $body = file_get_contents($json_file);
            $banners = json_decode($body, true) ?: [];
        }

        foreach ($banners as $banner) {
            $wpdb->update(
                $table_name,
                ['is_active' => 0],
                ['id' => $banner['id']]
            );
        }
    }

    public function wise_campaign_create_banner_table()
    {
        Banner::getInstance()->create_banner_table();
        // Creating these instances adds their storefront hooks, so modules that are off are skipped.
        // Their defaults are written on the first request after they are turned on.
        // if (WISECAMPAIGN_HAS_WC) {
        if (Modules::is_enabled('stockbar')) {
            StockBar::getInstance()->initialize_stockbar_defaults();
        }
        if (Modules::is_enabled('banner')) {
            WiseBannerV2::getInstance()->initialize_defaults();
        }
        // }
    }
}

// Initialize plugin
Wisecampaign::get_instance();
