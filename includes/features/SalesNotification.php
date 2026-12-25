<?php

namespace WISECAMPAIGN\Classes;

use WISECAMPAIGN\Traits\SingletonTrait;

if (!defined('ABSPATH')) {
    exit;
}

class SalesNotification
{
    use SingletonTrait;
    private $option_name = 'wisecampaign_sales_notification_settings';

    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'admin_enqueue']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);

        add_action('wp_enqueue_scripts', [$this, 'frontend_enqueue']);
        add_action('wp_footer', [$this, 'render_frontend_container']);
    }

    /**
     * =================================================================
     * ADMIN APP (React module: modules/wise-sales-notification)
     * =================================================================
     */

    /**
     * The live preview draws the real storefront popup, so it needs the storefront stylesheet and every font.
     */
    public function admin_enqueue($hook)
    {
        if (strpos($hook, 'wisecampaign_notification') === false) {
            return;
        }
        wp_enqueue_style('wisecampaign-notification-frontend-css', WISECAMPAIGN_DIR_URL . 'includes/css/notification-frontend.css', [], WISECAMPAIGN_VERSION);
        /** Fires after the live preview's storefront styles are enqueued on the admin page (see wisecampaign_sales_notification_enqueued). */
        do_action('wisecampaign_sales_notification_admin_enqueued');
        // The font picker shows every font in its own typeface (bundled with the plugin, nothing from Google)
        foreach ($this->get_fonts() as $font) {
            \WISECAMPAIGN\Classes\Fonts::enqueue($font);
        }
    }

    private function get_fonts()
    {
        return ['Poppins', 'Roboto', 'Open Sans', 'Lato'];
    }

    public function register_rest_routes()
    {
        $permission = function () {
            return current_user_can('manage_options');
        };

        register_rest_route('wisecampaign/v1', '/sales-notification', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'rest_get_settings'],
                'permission_callback' => $permission,
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'rest_save_settings'],
                'permission_callback' => $permission,
            ],
        ]);

        register_rest_route('wisecampaign/v1', '/sales-notification/status', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rest_set_status'],
            'permission_callback' => $permission,
        ]);

        register_rest_route('wisecampaign/v1', '/sales-notification/reset', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rest_reset_settings'],
            'permission_callback' => $permission,
        ]);
    }

    /**
     * Settings plus everything the admin app needs to build the live preview.
     */
    public function rest_get_settings()
    {
        $has_wc = $this->has_wc();
        $settings = $this->get_settings_for_admin();
        $placeholder = function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src() : WISECAMPAIGN_DIR_URL . 'images/fe/wc_logo.png';

        $pages = array_map(function ($page) {
            return ['id' => $page->ID, 'title' => $page->post_title];
        }, get_pages(['post_status' => 'publish']));

        /**
         * Filters what the admin app gets. Add-ons (wiseCampaign Pro) add the data their own options need.
         *
         * @param array $data     Admin app data.
         * @param array $settings Settings as get_settings_for_admin() returns them.
         */
        $data = apply_filters('wisecampaign_sales_notification_admin_data', [
            'settings'         => $settings,
            'defaults'         => $this->get_default_settings(),
            'isPro'            => $this->is_pro_active(),
            'hasWc'            => $has_wc,
            'placeholderImage' => $placeholder,
            'pages'            => $pages,
            'orders'           => $has_wc ? $this->get_admin_orders($placeholder) : [],
        ], $settings);

        $response = rest_ensure_response($data);
        // Some hosts cache REST responses; settings and license status must always be fresh.
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    public function rest_save_settings(\WP_REST_Request $request)
    {
        $current = get_option($this->option_name, []);
        $settings = $this->sanitize_settings($request->get_json_params());
        // On/off has its own endpoint, so saving the form never flips it.
        $settings['enabled'] = isset($current['enabled']) ? $current['enabled'] : '0';
        // Keep what an add-on saved while it is switched off (its settings come back with it)
        if (is_array($current)) {
            $settings += $current;
        }
        update_option($this->option_name, $settings);

        return rest_ensure_response(['success' => true, 'settings' => $this->get_settings_for_admin()]);
    }

    public function rest_set_status(\WP_REST_Request $request)
    {
        $options = get_option($this->option_name, []);
        $options['enabled'] = filter_var($request->get_param('enabled'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        update_option($this->option_name, $options);

        return rest_ensure_response(['success' => true, 'enabled' => $options['enabled']]);
    }

    public function rest_reset_settings()
    {
        update_option($this->option_name, $this->get_default_settings());
        return $this->rest_get_settings();
    }

    /**
     * Saved settings merged over the defaults, with the source the storefront will really use.
     */
    private function get_settings_for_admin()
    {
        $saved = get_option($this->option_name, []);
        $settings = array_merge($this->get_default_settings(), is_array($saved) ? $saved : []);
        $settings['source'] = $this->get_source($settings);
        foreach (['selected_orders', 'specific_pages'] as $key) {
            $settings[$key] = array_values(array_map('intval', (array) $settings[$key]));
        }
        /**
         * Filters the settings the admin app edits. Add-ons tidy up their own settings here.
         *
         * @param array $settings Saved settings merged over the defaults.
         */
        return apply_filters('wisecampaign_sales_notification_admin_settings', $settings);
    }

    /**
     * Latest orders with the same fields get_notification_data() shows, so the preview matches the storefront.
     */
    private function get_admin_orders($placeholder)
    {
        // Orders only: refunds are order objects too, without billing details
        $query = new \WC_Order_Query(['type' => 'shop_order', 'limit' => 100, 'orderby' => 'date', 'order' => 'DESC']);
        $orders = [];
        foreach ($query->get_orders() as $order) {
            $items = [];
            foreach ($order->get_items() as $item) {
                $product = $item->get_product();
                if (!$product) {
                    continue;
                }
                $items[] = [
                    'name'  => $this->plain_text($item->get_name()),
                    'image' => wp_get_attachment_url($product->get_image_id()) ?: $placeholder,
                    'url'   => get_permalink($product->get_id()),
                ];
            }
            $created = $order->get_date_created();
            $orders[] = [
                'id'       => $order->get_id(),
                'label'    => '#' . $order->get_id() . ' – ' . trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
                'status'   => $order->get_status(),
                'buyer'    => $this->plain_text($order->get_billing_first_name()),
                'location' => $this->plain_text($order->get_billing_city() . ', ' . (WC()->countries->countries[$order->get_billing_country()] ?? $order->get_billing_country())),
                'time'     => $created ? human_time_diff(strtotime($created->date('Y-m-d H:i:s')), current_time('timestamp')) . ' ago' : '',
                'items'    => $items,
            ];
        }
        return $orders;
    }

    /**
     * Sanitizes a full settings payload. Templates and sources an add-on provides are allowed only
     * while it is active; add-ons sanitize their own settings (wisecampaign_sales_notification_sanitize).
     */
    private function sanitize_settings($input)
    {
        $input = is_array($input) ? $input : [];
        $defaults = $this->get_default_settings();

        // Reads a scalar field as a string; anything else (arrays, objects) counts as missing.
        $str = function ($key) use ($input, $defaults) {
            return isset($input[$key]) && is_scalar($input[$key]) ? (string) $input[$key] : (string) $defaults[$key];
        };
        $enum = function ($key, $allowed) use ($str, $defaults) {
            $value = $str($key);
            return in_array($value, $allowed, true) ? $value : $defaults[$key];
        };
        $int = function ($key, $min, $max) use ($str) {
            return max($min, min($max, intval($str($key))));
        };
        $bool = function ($key) use ($input) {
            return filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        };
        $ids = function ($key) use ($input) {
            return isset($input[$key]) && is_array($input[$key]) ? array_values(array_filter(array_map('intval', array_filter($input[$key], 'is_scalar')))) : [];
        };
        $color = function ($key) use ($str, $defaults) {
            return sanitize_hex_color($str($key)) ?: $defaults[$key];
        };

        $settings = [
            'template'                  => $enum('template', $this->get_templates()),
            'position'                  => $enum('position', ['bottom-left', 'bottom-right', 'top-left', 'top-right']),
            'background_color'          => $color('background_color'),
            'border_color'              => $color('border_color'),
            'border_width'              => $int('border_width', 0, 20),
            'border_radius'             => $int('border_radius', 0, 100),
            'image_radius'              => $int('image_radius', 0, 50),
            'font_family'               => $enum('font_family', $this->get_fonts()),
            // The credit link on the storefront is opt-in (WordPress.org guideline 10)
            'show_credit'               => $bool('show_credit'),
            'random_show'               => $bool('random_show'),
            'source'                    => $enum('source', $this->get_sources()),
            'selected_orders'           => $ids('selected_orders'),
            'visibility'                => $enum('visibility', ['all_pages', 'specific_pages']),
            'specific_pages'            => $ids('specific_pages'),
            'loop'                      => $bool('loop'),
            'display_time'              => $int('display_time', 1, 300),
            'delay_time'                => $int('delay_time', 1, 300),
            'close_button'              => $bool('close_button'),
            'close_hide_hours'          => $int('close_hide_hours', 0, 720),
        ];

        $settings['source'] = $this->get_source($settings);

        /**
         * Filters the sanitized settings. Add-ons sanitize and add their own settings from $input.
         *
         * @param array $settings Sanitized settings.
         * @param array $input    The raw payload from the admin app.
         */
        return apply_filters('wisecampaign_sales_notification_sanitize', $settings, $input);
    }

    /**
     * Popup templates. Add-ons (wiseCampaign Pro) add their own; each needs its styles on the page.
     */
    private function get_templates()
    {
        return array_values(array_unique(array_merge(
            ['template_1', 'template_2'],
            (array) apply_filters('wisecampaign_sales_notification_templates', [])
        )));
    }

    /**
     * Where notifications come from. Add-ons add their own sources and build their items in
     * wisecampaign_sales_notification_items.
     */
    private function get_sources()
    {
        return array_values(array_unique(array_merge(
            ['recent_orders', 'selected_orders'],
            (array) apply_filters('wisecampaign_sales_notification_sources', [])
        )));
    }

    public function is_pro_active()
    {
        if (class_exists('\\WISECAMPAIGNPRO\\Classes\\ProPluginLicense')) {
            return \WISECAMPAIGNPRO\Classes\ProPluginLicense::getInstance()->is_activated();
        }
        return false;
    }

    private function has_wc()
    {
        return defined('WISECAMPAIGN_HAS_WC') && WISECAMPAIGN_HAS_WC;
    }

    /**
     * The source the storefront really uses: a source whose add-on is gone falls back to recent
     * orders. Without WooCommerce there are no real orders, so an add-on's source (wiseCampaign
     * Pro's simulated orders) takes over when there is one.
     */
    private function get_source($settings)
    {
        $order_sources = ['recent_orders', 'selected_orders'];
        $sources = $this->get_sources();
        $source = $settings['source'] ?? 'recent_orders';
        if (!in_array($source, $sources, true)) {
            $source = 'recent_orders';
        }
        if (!$this->has_wc() && in_array($source, $order_sources, true)) {
            $other = array_values(array_diff($sources, $order_sources));
            if ($other) {
                $source = $other[0];
            }
        }
        return $source;
    }

    /**
     * Plain text for a popup. WordPress saves "&" in product titles as "&amp;" (and sanitizing turns a
     * lone "<" into "&lt;"), while the popup script and the React preview escape the text themselves.
     * Without decoding, shoppers see "&amp;".
     */
    private function plain_text($text)
    {
        return html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }


    private function get_option($key, $default = '')
    {
        $options = get_option($this->option_name);
        return isset($options[$key]) ? $options[$key] : $default;
    }

    /**
     * Whether notifications are switched on. New installs start off; stores that had them on
     * before 2.2.1 got "on" saved for them (LiveDefaults).
     */
    private function is_live($settings)
    {
        return is_array($settings) && isset($settings['enabled']) && '1' === (string) $settings['enabled'];
    }

    /**
     * Whether this page shows notifications: when they are on, or to an admin previewing them.
     */
    private function shows_here($settings)
    {
        return $this->is_live($settings) || StorefrontPreview::is('notification');
    }

    public function frontend_enqueue()
    {
        $settings = get_option($this->option_name, []);
        if (!$this->shows_here($settings)) {
            return;
        }
        $preview = StorefrontPreview::is('notification');

        $visibility = $settings['visibility'] ?? 'all_pages';
        if (!$preview && $visibility === 'specific_pages') {
            $specific_pages = $settings['specific_pages'] ?? [];
            if (empty($specific_pages) || !is_page($specific_pages)) {
                return;
            }
        }

        $notifications = $this->get_notification_data();
        if (empty($notifications) && $preview) {
            $notifications = $this->get_preview_sample();
        }
        if (empty($notifications)) {
            return;
        }
        foreach ($notifications as &$notification) {
            foreach (['product_name', 'buyer', 'location'] as $field) {
                $notification[$field] = $this->plain_text($notification[$field] ?? '');
            }
        }
        unset($notification);

        $this->enqueue_font();
        wp_enqueue_style('wisecampaign-notification-frontend-css', WISECAMPAIGN_DIR_URL . 'includes/css/notification-frontend.css', [], WISECAMPAIGN_VERSION);

        $position_css = '';
        $position = $settings['position'] ?? 'bottom-left';
        if ($position === 'bottom-left')
            $position_css = 'bottom: 20px; left: 20px;';
        if ($position === 'bottom-right')
            $position_css = 'bottom: 20px; right: 20px;';
        if ($position === 'top-left')
            $position_css = 'top: 20px; left: 20px;';
        if ($position === 'top-right')
            $position_css = 'top: 20px; right: 20px;';
        wp_add_inline_style('wisecampaign-notification-frontend-css', "#wisecampaign-notification-container { $position_css }");

        wp_enqueue_script('wisecampaign-notification-frontend-js', WISECAMPAIGN_DIR_URL . 'includes/js/notification-frontend.js', [], WISECAMPAIGN_VERSION, true);
        // Settings saved before the close button existed do not have its keys yet
        $settings = (array) $settings + array_intersect_key($this->get_default_settings(), array_flip(['close_button', 'close_hide_hours', 'show_credit']));
        // A template whose add-on is switched off has no styles here
        if (!in_array($settings['template'] ?? '', $this->get_templates(), true)) {
            $settings['template'] = 'template_1';
        }
        wp_localize_script('wisecampaign-notification-frontend-js', 'wiseCampaignFrontend', [
            'settings' => $settings,
            'notifications' => $notifications
        ]);

        /**
         * Fires after the notification assets are enqueued on a storefront page. Add-ons enqueue the
         * styles for their templates here.
         *
         * @param array $settings Saved settings.
         */
        do_action('wisecampaign_sales_notification_enqueued', $settings);
    }

    public function render_frontend_container()
    {
        $settings = get_option($this->option_name, []);
        if (!$this->shows_here($settings)) {
            return;
        }
        echo '<div id="wisecampaign-notification-container"></div>';
    }

    /**
     * One example notification for an admin's preview when the store has nothing to show yet
     * (no completed orders). Visitors never see it.
     */
    private function get_preview_sample()
    {
        $name = __('Your product', 'wisecampaign');
        $url = home_url('/');
        $image = WISECAMPAIGN_DIR_URL . 'images/fe/wc_logo.png';
        if (function_exists('wc_get_products')) {
            $ids = wc_get_products(['status' => 'publish', 'limit' => 1, 'return' => 'ids']);
            $product = $ids ? wc_get_product($ids[0]) : null;
            if ($product) {
                $name = $product->get_name();
                $url = get_permalink($product->get_id());
                $image = wp_get_attachment_url($product->get_image_id()) ?: wc_placeholder_img_src();
            }
        }
        return [[
            'product_name'  => $name,
            'product_image' => $image,
            'product_url'   => $url,
            'buyer'         => __('A customer', 'wisecampaign'),
            'time'          => __('just now', 'wisecampaign'),
            'location'      => __('Example', 'wisecampaign'),
        ]];
    }

    private function get_notification_data()
    {
        $settings = get_option($this->option_name, []);
        $source = $this->get_source($settings);
        $items = [];

        if (!in_array($source, ['recent_orders', 'selected_orders'], true)) {
            /**
             * Builds the notifications for an add-on's source (see wisecampaign_sales_notification_sources).
             * Each item: product_name, product_image, product_url, buyer, time, location; optional
             * image_type ('product', 'custom' or 'avatar') and is_virtual (shown in order, never shuffled).
             *
             * @param array  $items    Notifications to show.
             * @param string $source   The source id.
             * @param array  $settings Saved settings.
             */
            return (array) apply_filters('wisecampaign_sales_notification_items', [], $source, is_array($settings) ? $settings : []);
        }

        if (!class_exists('WooCommerce') || !function_exists('wc_placeholder_img_src')) {
            return [];
        }

        $order_args = [];
        if ($source === 'selected_orders') {
            $selected_ids = $settings['selected_orders'] ?? [];
            if (empty($selected_ids)) {
                return [];
            }
            $order_args = [
                'include' => $selected_ids,
                'limit'   => count($selected_ids),
                'status'  => 'completed',
            ];
        } else {
            $order_args = [
                'limit'   => 10,
                'orderby' => 'date',
                'order'   => 'DESC',
                'status'  => 'completed',
            ];
        }

        // Orders only: refunds are saved as "completed" too, and have no billing details
        $order_args['type'] = 'shop_order';
        $query = new \WC_Order_Query($order_args);
        $orders = $query->get_orders();

        foreach ($orders as $order) {
            foreach ($order->get_items() as $item) {
                $product = $item->get_product();
                if (!$product) {
                    continue;
                }
                $image_url = wp_get_attachment_url($product->get_image_id()) ?: wc_placeholder_img_src();
                $items[] = [
                    'product_name'  => $item->get_name(),
                    'product_image' => $image_url,
                    'product_url'   => get_permalink($product->get_id()),
                    'buyer'         => $order->get_billing_first_name(),
                    'time'          => human_time_diff(strtotime($order->get_date_created()->date('Y-m-d H:i:s')), current_time('timestamp')) . ' ago',
                    'location'      => $order->get_billing_city() . ', ' . (WC()->countries->countries[$order->get_billing_country()] ?? $order->get_billing_country()),
                ];
            }
        }
        return $items;
    }

    private function get_default_settings()
    {
        /**
         * Filters the default settings. Add-ons add defaults for their own settings.
         *
         * @param array $defaults Default settings.
         */
        return apply_filters('wisecampaign_sales_notification_defaults', [
            // Off until the store owner designs it and switches it on
            'enabled' => '0',
            'template' => 'template_1',
            'position' => 'bottom-left',
            'background_color' => '#FFFFFF',
            'border_color' => '#FFFFFF',
            'border_width' => 0,
            'border_radius' => 10,
            'image_radius' => 10,
            'font_family' => 'Poppins',
            'show_credit' => '0',
            'random_show' => '0',

            'source' => 'recent_orders',
            'selected_orders' => [],
            'visibility' => 'all_pages',
            'specific_pages' => [],
            'loop' => '1',
            'display_time' => 5,
            'delay_time' => 5,
            // A close button on each popup; after closing, the shopper sees none for this many hours (0: that page only)
            'close_button' => '1',
            'close_hide_hours' => 24
        ]);
    }

    /** The popup's font, bundled with the plugin: visitors' browsers do not contact Google */
    private function enqueue_font()
    {
        $font_family = $this->get_option('font_family', 'Poppins');
        if (in_array($font_family, $this->get_fonts(), true)) {
            \WISECAMPAIGN\Classes\Fonts::enqueue($font_family);
        }
    }
}
