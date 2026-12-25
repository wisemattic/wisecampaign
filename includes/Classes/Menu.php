<?php

namespace WISECAMPAIGN\Classes;

if (!defined('ABSPATH')) {
    exit;
}

use WP_REST_Request;
use WP_REST_Response;
use WISECAMPAIGN\Traits\SingletonTrait;

class Menu
{
    use SingletonTrait;
    private $option_name = 'wisecampaign_plugin_enabled';

    public function __construct()
    {
        add_action('admin_menu', [$this, 'wisecampaign_admin_menu']);
        // After the module pages and Pro's Discount Manager (10), before Pro's License (50)
        add_action('admin_menu', [$this, 'add_analytics_menu'], 40);
        add_action('admin_menu', [$this, 'add_help_and_upgrade_menus'], 999); // Run after Pro plugin menus
        add_action('admin_head', [$this, 'add_menu_link_styles']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_app_frame']);
        add_filter('plugin_action_links_wisecampaign/wisecampaign.php', [$this, 'add_plugin_action_links']);
        add_action('rest_api_init', [$this, 'register_settings']);
        add_shortcode('wise_banner', [$this, 'wise_banner_shortcode']);

        if (strtolower(get_option('banner_position')) == 'bottom') {
            add_action('wp_footer', function () {
                $this->wise_campaign_pro_banner_show(true, get_option('banner_type') == 'sticky');
            });
        }
        else {
            add_action('wp_head', function () {
                $this->wise_campaign_pro_banner_show(false, get_option('banner_type') == 'sticky');
            });
        }
        ;
    }

    public function register_settings()
    {
        register_rest_route('wise-campaign-plugin/v1', '/setting', [
            'methods' => 'GET',
            'callback' => function () {
            return ['enabled' => get_option('wisecampaign_plugin_enabled') == '1'];
        },
                        'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);

        register_rest_route('wise-campaign-plugin/v1', '/setting', [
            'methods' => 'POST',
            'callback' => function (WP_REST_Request $request) {
            $enabled = $request->get_json_params()['enabled'];
            update_option('wisecampaign_plugin_enabled', $enabled ? '1' : '0');
            return ['enabled' => $enabled];
        },
                        'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);

        register_rest_route('wisecampaign-plugin-theme/v1', '/setting', [
            'methods' => 'GET',
            'callback' => function () {
            return ['selected_banner' => get_option('wisecampaign_selected_banner')];
        },
                        'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);

        register_rest_route('wisecampaign-plugin-theme/v1', '/setting', [
            'methods' => 'POST',
            'callback' => function (WP_REST_Request $request) {
            $selected_banner = $request->get_json_params()['selected_banner'];
            update_option('wisecampaign_selected_banner', $selected_banner ? $selected_banner : 'default');
            return ['selected_banner' => $selected_banner];
        },
                        'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);

        register_rest_route('wise-campaign-plugin/v1', '/plugin-version', [
            'methods' => 'GET',
            'callback' => function () {
            return new WP_REST_Response(['is_pro_version' => Register::getInstance()->get_pro_status()], 200);
        },
                        'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);
    }

    function wisecampaign_admin_menu()
    {
        $icon_path = WISECAMPAIGN_DIR_URL . 'images/fe/wc_logo.png';
        add_menu_page('WiseCampaign', 'WiseCampaign', 'manage_options', 'wisecampaign_getting_started', [$this, 'getting_started_page'], $icon_path, 30);
        add_submenu_page('wisecampaign_getting_started', 'Getting Started', 'Getting Started', 'manage_options', 'wisecampaign_getting_started', [$this, 'getting_started_page']);

        // Modules turned off on the Getting Started page get no menu item and no admin page
        if (Modules::is_enabled('banner')) {
            add_submenu_page('wisecampaign_getting_started', 'wiseBanner', 'wiseBanner', 'manage_options', 'wise_banner_v2', [$this, 'wise_banner_v2_page']);
        }

        if (Modules::is_enabled('checkout')) {
            $this->add_wc_dependent_submenu(
                'wisecampaign_getting_started',
                __('Direct Checkout', 'wisecampaign'),
                __('Direct Checkout', 'wisecampaign'),
                'wisecampaign_checkout',
                [$this, 'wise_direct_checkout_page']
            );
        }

        // Works without WooCommerce too: it then shows simulated orders only.
        if (Modules::is_enabled('socialproof')) {
            add_submenu_page(
                'wisecampaign_getting_started',
                __('Sales Notification', 'wisecampaign'),
                __('Sales Notification', 'wisecampaign'),
                'manage_options',
                'wisecampaign_notification',
                [$this, 'wise_sales_notification_page']
            );
        }

        if (Modules::is_enabled('wisecart')) {
            $this->add_wc_dependent_submenu(
                'wisecampaign_getting_started',
                __('wiseCart', 'wisecampaign'),
                __('wiseCart', 'wisecampaign'),
                'wisecampaign_cart',
                [$this, 'wisecampaign_cart_page']
            );
        }

        if (Modules::is_enabled('rewards')) {
            $this->add_wc_dependent_submenu(
                'wisecampaign_getting_started',
                __('wiseRewards', 'wisecampaign'),
                __('wiseRewards', 'wisecampaign'),
                'wisecampaign_rewards',
                [$this, 'wisecampaign_rewards_page']
            );
        }

        // wiseStockBar (Modular)
        if (Modules::is_enabled('stockbar')) {
            add_submenu_page(
                'wisecampaign_getting_started',
                'StockBar',
                'StockBar',
                'manage_options',
                'wise_stock_bar',
                [$this, 'wise_stock_bar_page']
            );
        }

        // WiseVideo Commerce and Product Table, before Pro's Discount Manager
        if (Modules::is_enabled('wisevideo')) {
            $this->add_wc_dependent_submenu(
                'wisecampaign_getting_started',
                __('WiseVideo Commerce', 'wisecampaign'),
                __('WiseVideo Commerce', 'wisecampaign'),
                'wise_video_commerce',
                [$this, 'wise_video_commerce_page']
            );
        }

        if (Modules::is_enabled('producttable')) {
            $this->add_wc_dependent_submenu(
                'wisecampaign_getting_started',
                __('Product Table', 'wisecampaign'),
                __('Product Table', 'wisecampaign'),
                'wise_product_table',
                [$this, 'wise_product_table_page']
            );
        }
    }

    /**
     * Render the Product Table React app (modules/wise-product-table)
     */
    public function wise_product_table_page()
    {
?>
        <style>
            #wpbody-content { padding-bottom: 0 !important; }
            #wpcontent { padding-left: 0 !important; }
            .wrap { margin: 0 !important; max-width: none !important; padding: 0 !important; }
            #wise-product-table-app { width: 100%; margin: 0; }
            #wpfooter { display: none; }
            .notice, .updated, .error { display: none !important; }
        </style>
        <div id="wise-product-table-app" class="wisecampaign-app"></div>
<?php
    }

    /**
     * Render the WiseVideo Commerce React app (modules/wise-video-commerce)
     */
    public function wise_video_commerce_page()
    {
?>
        <style>
            #wpbody-content { padding-bottom: 0 !important; }
            #wpcontent { padding-left: 0 !important; }
            .wrap { margin: 0 !important; max-width: none !important; padding: 0 !important; }
            #wise-video-commerce-app { width: 100%; margin: 0; }
            #wpfooter { display: none; }
            .notice, .updated, .error { display: none !important; }
        </style>
        <div id="wise-video-commerce-app" class="wisecampaign-app"></div>
<?php
    }

    /**
     * Render the wiseStockBar modular React app
     */
    public function wise_stock_bar_page()
    {
?>
        <style>
            #wpbody-content {
                padding-bottom: 0 !important;
            }

            #wpcontent {
                padding-left: 0 !important;
            }

            .wrap {
                margin: 0 !important;
                max-width: none !important;
                padding: 0 !important;
            }

            #wise-stock-bar-app {
                width: 100%;
                margin: 0;
            }

            #wpfooter {
                display: none;
            }

            .notice,
            .updated,
            .error {
                display: none !important;
            }
        </style>
        <div id="wise-stock-bar-app" class="wisecampaign-app"></div>
        <?php
    }

    public function add_analytics_menu()
    {
        add_submenu_page('wisecampaign_getting_started', __('Analytics', 'wisecampaign'), __('Analytics', 'wisecampaign'), 'manage_options', 'wisecampaign_analytics', [$this, 'wise_analytics_page']);
    }

    /**
     * Render the Analytics modular React app (modules/wise-analytics)
     */
    public function wise_analytics_page()
    {
        ?>
        <style>
            #wpbody-content {
                padding-bottom: 0 !important;
            }

            #wpcontent {
                padding-left: 0 !important;
            }

            #wise-analytics-app {
                width: 100%;
                margin: 0;
            }

            #wpfooter {
                display: none;
            }

            .notice,
            .updated,
            .error {
                display: none !important;
            }
        </style>
        <div id="wise-analytics-app" class="wisecampaign-app"></div>
<?php
    }
 
    /**
     * Render the Getting Started modular React app
     */
    public function getting_started_page()
    {
?>
        <style>
            #wpbody-content {
                padding-bottom: 0 !important;
            }
 
            #wpcontent {
                padding-left: 0 !important;
            }
 
            .wrap {
                margin: 0 !important;
                max-width: none !important;
                padding: 0 !important;
            }
 
            #getting-started-app {
                width: 100%;
                margin: 0;
            }
 
            #wpfooter {
                display: none;
            }
 
            .notice,
            .updated,
            .error {
                display: none !important;
            }
        </style>
        <div id="getting-started-app" data-modules="<?php echo esc_attr(wp_json_encode(Modules::get_states())); ?>"></div>
        <?php
    }

    /**
     * Render the Direct Checkout modular React app
     */
    public function wise_direct_checkout_page()
    {
?>
        <style>
            #wpbody-content {
                padding-bottom: 0 !important;
            }

            #wpcontent {
                padding-left: 0 !important;
            }

            .wrap {
                margin: 0 !important;
                max-width: none !important;
                padding: 0 !important;
            }

            #wise-direct-checkout-app {
                width: 100%;
                margin: 0;
            }

            #wpfooter {
                display: none;
            }

            .notice,
            .updated,
            .error {
                display: none !important;
            }
        </style>
        <div id="wise-direct-checkout-app" class="wisecampaign-app"></div>
        <?php
    }

    /**
     * Render the Sales Notification modular React app
     */
    public function wise_sales_notification_page()
    {
?>
        <style>
            #wpbody-content {
                padding-bottom: 0 !important;
            }

            #wpcontent {
                padding-left: 0 !important;
            }

            .wrap {
                margin: 0 !important;
                max-width: none !important;
                padding: 0 !important;
            }

            #wise-sales-notification-app {
                width: 100%;
                margin: 0;
            }

            #wpfooter {
                display: none;
            }

            .notice,
            .updated,
            .error {
                display: none !important;
            }
        </style>
        <div id="wise-sales-notification-app" class="wisecampaign-app"></div>
        <?php
    }

    /**
     * Render the wiseBannerV2 modular React app
     */
    public function wise_banner_v2_page()
    {
?>
        <style>
            #wpbody-content {
                padding-bottom: 0 !important;
            }

            #wpcontent {
                padding-left: 0 !important;
            }

            .wrap {
                margin: 0 !important;
                max-width: none !important;
                padding: 0 !important;
            }

            #wise-banner-v2-app {
                width: 100%;
                margin: 0;
            }

            #wpfooter {
                display: none;
            }

            .notice,
            .updated,
            .error {
                display: none !important;
            }
        </style>
        <div id="wise-banner-v2-app" class="wisecampaign-app"></div>
        <?php
    }
    /**
     * Admin pages whose module app fills the screen next to the admin menu (includes/css/admin-app-frame.css).
     * The app's mount element needs the "wisecampaign-app" class.
     */
    public static function app_frame_pages()
    {
        /**
         * Filters the admin pages (page slugs) whose module app fills the screen next to the admin menu.
         *
         * @param string[] $pages
         */
        return (array) apply_filters('wisecampaign_app_frame_pages', [
            'wise_banner_v2',
            'wisecampaign_checkout',
            'wisecampaign_notification',
            'wisecampaign_cart',
            'wisecampaign_rewards',
            'wise_stock_bar',
            'wise_video_commerce',
            'wise_product_table',
            'wisecampaign_analytics',
        ]);
    }

    public function enqueue_app_frame()
    {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ($page && in_array($page, self::app_frame_pages(), true)) {
            wp_enqueue_style('wisecampaign-app-frame', WISECAMPAIGN_DIR_URL . 'includes/css/admin-app-frame.css', [], WISECAMPAIGN_VERSION);
        }
    }

    function add_help_and_upgrade_menus()
    {
        // Add Help submenu that redirects to support page
        add_submenu_page(
            'wisecampaign_getting_started',
            __('Help', 'wisecampaign'),
            __('Help', 'wisecampaign'),
            'manage_options',
            'wisecampaign_help',
        [$this, 'wisecampaign_help_redirect']
        );

        // Add Upgrade to Pro submenu linking to pricing page only if Pro is not active
        if (!$this->is_pro_active()) {
            add_submenu_page(
                'wisecampaign_getting_started',
                __('Upgrade to Pro', 'wisecampaign'),
                __('Upgrade to Pro', 'wisecampaign'),
                'manage_options',
                'wisecampaign_upgrade',
            [$this, 'wisecampaign_upgrade_redirect']
            );
        }
    }

    /**
     * Check if wiseCampaign Pro plugin is active
     *
     * @return bool True if Pro plugin is active
     */
    private function is_pro_active()
    {
        // Check if Pro constant is defined and active
        if (defined('WISECAMPAIGN_PRO_VERSION_ACTIVE') && WISECAMPAIGN_PRO_VERSION_ACTIVE) {
            return true;
        }

        // Check if Pro plugin is installed and active
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $is_pro_installed = is_plugin_active('wisecampaign-pro/wisecampaign-pro.php');
        if (!$is_pro_installed) {
            return false;
        }

        if (class_exists('\WISECAMPAIGNPRO\Classes\ProPluginLicense')) {
            return \WISECAMPAIGNPRO\Classes\ProPluginLicense::getInstance()->is_activated();
        }

        return false;
    }

    /**
     * Add action links (Docs, Help, Upgrade to Pro) on plugins.php page
     *
     * @param array $links Existing plugin action links
     * @return array Modified plugin action links
     */
    function add_plugin_action_links($links)
    {
        // Add Docs link
        $docs_link = '<a href="https://wisemattic.com/docs/wisecampaign/getting-started/" target="_blank">' . __('Docs', 'wisecampaign') . '</a>';
        array_push($links, $docs_link);

        // Add Help link
        $help_link = '<a href="https://wisemattic.com/support/" target="_blank" style="color: #dc3232; font-weight: bold;">' . __('Help', 'wisecampaign') . '</a>';
        array_push($links, $help_link);

        // Add Upgrade to Pro link only if Pro is not active
        if (!$this->is_pro_active()) {
            $upgrade_link = '<a href="https://wisemattic.com/wisecampaign/pricing" target="_blank" style="color: #0a8d48; font-weight: bold;">' . __('Upgrade to Pro', 'wisecampaign') . '</a>';
            array_push($links, $upgrade_link);
        }

        return $links;
    }

    /**
     * Add a submenu that requires WooCommerce.
     *
     * @param string       $parent_slug
     * @param string       $page_title
     * @param string       $menu_title
     * @param string       $menu_slug
     * @param callable|string $callback
     */
    private function add_wc_dependent_submenu($parent_slug, $page_title, $menu_title, $menu_slug, $callback)
    {
        $feature_label = $menu_title;

        if (defined('WISECAMPAIGN_HAS_WC') && WISECAMPAIGN_HAS_WC) {
            add_submenu_page($parent_slug, $page_title, $menu_title, 'manage_options', $menu_slug, $callback);
            return;
        }

        add_submenu_page(
            $parent_slug,
            $page_title,
            $menu_title,
            'manage_options',
            $menu_slug,
            function () use ($feature_label) {
            $this->render_wc_missing_feature_notice($feature_label);
        }
        );
    }

    /**
     * Output a helpful message for WooCommerce-dependent screens.
     *
     * @param string $feature_label
     */
    private function render_wc_missing_feature_notice($feature_label = '')
    {
        $feature_label = $feature_label ?: __('This feature', 'wisecampaign');
?>
        <div class="wrap wisecampaign-requires-woocommerce">
            <h1><?php esc_html_e('WooCommerce Required', 'wisecampaign'); ?></h1>
            <div class="notice notice-error">
                <p>
                    <?php
        printf(
            /* translators: %s: Feature label */
            esc_html__('%s can only be used when WooCommerce is installed and active.', 'wisecampaign'),
            esc_html($feature_label)
        );
?>
                </p>
            </div>
            <p>
                <a href="<?php echo esc_url(admin_url('plugin-install.php?s=woocommerce&tab=search&type=term')); ?>"
                    class="button button-primary">
                    <?php esc_html_e('Install WooCommerce', 'wisecampaign'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('plugins.php')); ?>" class="button">
                    <?php esc_html_e('Activate WooCommerce', 'wisecampaign'); ?>
                </a>
            </p>
        </div>
        <?php
    }



    function wisecampaign_notification_page()
    {
    }

    /**
     * Render the wiseCart modular React app
     */
    function wisecampaign_cart_page()
    {
?>
        <style>
            #wpbody-content {
                padding-bottom: 0 !important;
            }

            #wpcontent {
                padding-left: 0 !important;
            }

            .wrap {
                margin: 0 !important;
                max-width: none !important;
                padding: 0 !important;
            }

            #wise-cart-app {
                width: 100%;
                margin: 0;
            }

            #wpfooter {
                display: none;
            }

            .notice,
            .updated,
            .error {
                display: none !important;
            }
        </style>
        <div id="wise-cart-app" class="wisecampaign-app"></div>
        <?php
    }

    /**
     * Render the wiseRewards modular React app (modules/wise-rewards)
     */
    function wisecampaign_rewards_page()
    {
?>
        <style>
            #wpbody-content {
                padding-bottom: 0 !important;
            }

            #wpcontent {
                padding-left: 0 !important;
            }

            .wrap {
                margin: 0 !important;
                max-width: none !important;
                padding: 0 !important;
            }

            #wise-rewards-app {
                width: 100%;
                margin: 0;
            }

            #wpfooter {
                display: none;
            }

            .notice,
            .updated,
            .error {
                display: none !important;
            }
        </style>
        <div id="wise-rewards-app" class="wisecampaign-app"></div>
        <?php
    }

    function wisecampaign_menu_page()
    {
        echo '<h1>WiseCampaign Menu Page</h1>';
    }
    function wise_banner_shortcode()
    {
        return '<div id="wise-campaign-banner-show"></div>';
    }

    function wise_campaign_pro_banner_show($isFooter, $isSticky)
    {
        if ($isFooter && $isSticky)
            echo '<div id="wise-campaign-banner-show" class="bottomSticky" ></div>';
        else if ($isSticky)
            echo '<div id="wise-campaign-banner-show" class="topSticky" ></div>';
        else
            echo '<div id="wise-campaign-banner-show"></div>';
    }

    function wisecampaign_settings_page()
    {
        if (!defined('WISECAMPAIGN_PRO_VERSION_ACTIVE') || !WISECAMPAIGN_PRO_VERSION_ACTIVE) {
            echo "<div id='wisecampaign-setting-page-admin-app'>Free</div>";
        }
        else {
            echo "<div id='wisecampaign-page-app'>Pro</div>";
        }
    }

    /**
     * Redirect Help menu to support page in a new window
     */
    function wisecampaign_help_redirect()
    {
        // Immediately redirect to support page in new window
?>
        <script>
            (function () {
                var supportUrl = 'https://wisemattic.com/support/';
                window.open(supportUrl, '_blank');
                // Redirect current page back to dashboard
                if (window.history.length > 1) {
                    window.history.back();
                } else {
                    window.location.href = '<?php echo esc_js(admin_url('admin.php?page=wisecampaign_getting_started')); ?>';
                }
            })();
        </script>
        <div class="wrap">
            <h1><?php esc_html_e('Opening Support Page...', 'wisecampaign'); ?></h1>
            <p><?php esc_html_e('The support page should open in a new window. If it doesn\'t,', 'wisecampaign'); ?> <a
                    href="https://wisemattic.com/support/"
                    target="_blank"><?php esc_html_e('click here', 'wisecampaign'); ?></a>.</p>
        </div>
        <?php
    }

    /**
     * Redirect Upgrade menu to pricing page
     */
    function wisecampaign_upgrade_redirect()
    {
        // Immediately open pricing page in new window
?>
        <script>
            (function () {
                var pricingUrl = 'https://wisemattic.com/wisecampaign/pricing';
                window.open(pricingUrl, '_blank');
                // Redirect current page back to dashboard
                if (window.history.length > 1) {
                    window.history.back();
                } else {
                    window.location.href = '<?php echo esc_js(admin_url('admin.php?page=wisecampaign_getting_started')); ?>';
                }
            })();
        </script>
        <div class="wrap">
            <h1><?php esc_html_e('Opening Upgrade Page...', 'wisecampaign'); ?></h1>
            <p>
                <?php esc_html_e('The pricing page should open in a new window. If it doesn\'t,', 'wisecampaign'); ?>
                <a href="https://wisemattic.com/wisecampaign/pricing"
                    target="_blank"><?php esc_html_e('click here', 'wisecampaign'); ?></a>.
            </p>
        </div>
        <?php
    }

    /**
     * Add CSS/JS tweaks for special submenu links.
     */
    function add_menu_link_styles()
    {
?>
        <style>
            #toplevel_page_wisecampaign_getting_started .wp-submenu li a[href*="wisecampaign_help"],
            #toplevel_page_wisecampaign_getting_started .wp-submenu li a[href*="wisecampaign_help"]:hover {
                color: #dc3232 !important;
                font-weight: bold !important;
            }
 
            #toplevel_page_wisecampaign_getting_started .wp-submenu li a[href*="wisecampaign_upgrade"],
            #toplevel_page_wisecampaign_getting_started .wp-submenu li a[href*="wisecampaign_upgrade"]:hover {
                color: #0a8d48 !important;
                font-weight: bold !important;
            }
        </style>
        <script>
            (function () {
                document.addEventListener('DOMContentLoaded', function () {
                    var helpLinks = document.querySelectorAll('#toplevel_page_wisecampaign_getting_started .wp-submenu li a[href*="wisecampaign_help"]');
                    helpLinks.forEach(function (link) {
                        link.addEventListener('click', function (e) {
                            e.preventDefault();
                            window.open('https://wisemattic.com/support/', '_blank');
                            return false;
                        });
                    });
 
                    var upgradeLinks = document.querySelectorAll('#toplevel_page_wisecampaign_getting_started .wp-submenu li a[href*="wisecampaign_upgrade"]');
                    upgradeLinks.forEach(function (link) {
                        link.addEventListener('click', function (e) {
                            e.preventDefault();
                            window.open('https://wisemattic.com/wisecampaign/pricing', '_blank');
                            return false;
                        });
                    });
                });
            })();
        </script>
        <?php
    }
}