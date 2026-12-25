<?php

namespace WISECAMPAIGN\Features\Discounts;

use WISECAMPAIGN\Traits\SingletonTrait;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Discount Manager: the admin page, its REST routes and the {prefix}wc_discounts table.
 *
 * The free plugin has the "Simple" discount type (a percentage or fixed amount off chosen products).
 * Add-ons add more types through these hooks:
 * - filter wisecampaign_discount_types: more types, see get_types()
 * - action wisecampaign_discount_type_fields ($help_tip): the rule form fields of those types
 * - action wisecampaign_discount_manager_assets: admin styles and scripts on the Discount Manager page
 * - action wisecampaign_discount_manager_header: more items next to the page title
 * DiscountApplier and GlobalPromotions list the storefront hooks.
 */
class DiscountManager
{
    use SingletonTrait;

    /**
     * Version of the hooks above. Add-ons check it before they build on these classes.
     */
    const API = 1;

    const DB_VERSION = '1';
    const DB_OPTION = 'wisecampaign_discounts_db';

    private static $types = null;

    public function __construct()
    {
        self::maybe_create_table();

        add_action('admin_menu', [$this, 'add_discount_manager_submenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('wp_ajax_wise_campaign_search_products', [$this, 'ajax_search_products']);
    }

    /**
     * Discount types (id => settings). "simple" is always first.
     * - label:      name in the type picker and the rules list
     * - select:     name in the rule form's type dropdown (defaults to label)
     * - icon:       dashicons class for the type picker
     * - example:    example offers shown in the type picker (simple HTML)
     * - emoji:      icon of the cart banner
     * - in_cart:    false for types that are not cart discounts (they get no product page notice or cart price)
     * - item_offer: true for item offers that wiseCart shows under the items instead of in its banner
     */
    public static function get_types()
    {
        if (self::$types !== null) {
            return self::$types;
        }

        $simple = [
            'label' => __('Simple', 'wisecampaign'),
            'icon' => 'dashicons-tag',
            'example' => __('10% off everything<br>$5 off all t-shirts<br>20% off "selected products"', 'wisecampaign'),
            'emoji' => '🏷️',
        ];
        $more = apply_filters('wisecampaign_discount_types', []);
        $types = array_merge(['simple' => $simple], is_array($more) ? $more : []);
        $types['simple'] = $simple;

        foreach ($types as $id => $type) {
            $type = is_array($type) ? $type : [];
            $label = isset($type['label']) ? (string) $type['label'] : ucwords(str_replace('_', ' ', $id));
            $types[$id] = array_merge([
                'select' => $label,
                'icon' => 'dashicons-tag',
                'example' => '',
                'emoji' => '💡',
                'in_cart' => true,
                'item_offer' => false,
            ], $type, ['label' => $label]);
        }

        // Add-ons register their types while plugins load; keep the list once WordPress is set up
        if (did_action('init')) {
            self::$types = $types;
        }
        return $types;
    }

    public static function type_exists($type)
    {
        return isset(self::get_types()[$type]);
    }

    /**
     * One setting of a type (see get_types()), or $default for unknown types.
     */
    public static function type_setting($type, $key, $default = null)
    {
        $types = self::get_types();
        return isset($types[$type][$key]) ? $types[$type][$key] : $default;
    }

    /**
     * Creates or updates the discounts table. Sites that had wiseCampaign Pro before 2.4.0 already have it.
     */
    public static function maybe_create_table()
    {
        if (get_option(self::DB_OPTION) === self::DB_VERSION) {
            return;
        }
        self::create_table();
        update_option(self::DB_OPTION, self::DB_VERSION);
    }

    public static function create_table()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'wc_discounts';
        $charset_collate = $wpdb->get_charset_collate();

        // dbDelta needs one column per line and two spaces after PRIMARY KEY
        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            type varchar(50) NOT NULL,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            rules longtext NOT NULL,
            priority int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * WooCommerce-style help tooltip for the rule form.
     */
    public static function help_tip($tip, $allow_html = false)
    {
        $tip = $allow_html ? htmlspecialchars($tip, ENT_QUOTES, 'UTF-8') : esc_attr($tip);
        return '<span class="wise-tooltip-container"><span class="woocommerce-help-tip"></span><span class="wise-tooltip-text">' . $tip . '</span></span>';
    }

    /**
     * Prints a help tooltip (the rule form's version of help_tip()).
     */
    public static function print_help_tip($tip)
    {
        echo '<span class="wise-tooltip-container"><span class="woocommerce-help-tip"></span><span class="wise-tooltip-text">' . esc_html($tip) . '</span></span>';
    }

    public function ajax_search_products()
    {
        if (
            !isset($_REQUEST['security']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['security'])), 'search-products-nonce') ||
            !current_user_can('manage_options')
        ) {
            wp_send_json_error(__('Permission denied', 'wisecampaign'), 403);
            return;
        }

        $term = isset($_GET['term']) ? sanitize_text_field(wp_unslash($_GET['term'])) : '';
        if ($term === '') {
            wp_die();
        }

        $products = wc_get_products([
            's' => $term,
            'limit' => 50,
            'status' => 'publish',
            'return' => 'objects',
        ]);

        $found_products = [];
        foreach ($products ?: [] as $product_object) {
            $found_products[] = [
                'id' => $product_object->get_id(),
                'text' => $product_object->get_formatted_name(),
            ];
        }

        wp_send_json(['results' => $found_products]);
    }

    public function enqueue_assets($hook)
    {
        if (strpos($hook, 'wisecampaign_discount_manager') === false) {
            return;
        }

        wp_enqueue_script('wc-enhanced-select');
        wp_enqueue_style('woocommerce_admin_styles');
        wp_enqueue_style('select2');

        // Editor for the product page content
        wp_enqueue_editor();
        wp_enqueue_media();

        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');

        wp_enqueue_style('wisecampaign-discount-admin', WISECAMPAIGN_DIR_URL . 'assets/css/discount-admin.css', [], WISECAMPAIGN_VERSION);
        wp_enqueue_script('wisecampaign-discount-admin', WISECAMPAIGN_DIR_URL . 'assets/js/discount-admin.js', ['jquery', 'jquery-ui-sortable', 'wp-color-picker'], WISECAMPAIGN_VERSION, true);

        $types = [];
        foreach (self::get_types() as $id => $type) {
            $types[$id] = ['label' => $type['label'], 'example' => $type['example']];
        }

        wp_localize_script('wisecampaign-discount-admin', 'wiseDiscountManager', [
            'nonce' => wp_create_nonce('wp_rest'),
            'ajax_url' => admin_url('admin-ajax.php'),
            'search_products_nonce' => wp_create_nonce('search-products-nonce'),
            'rest_url' => rest_url('wise-campaign-plugin/v1/'),
            'currency_symbol' => function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '$',
            'types' => $types,
        ]);

        do_action('wisecampaign_discount_manager_assets');
    }

    public function add_discount_manager_submenu()
    {
        add_submenu_page('wisecampaign_getting_started', __('Discount Manager', 'wisecampaign'), __('Discount Manager', 'wisecampaign'), 'manage_options', 'wisecampaign_discount_manager', [$this, 'render_discount_manager_page']);
    }

    public function render_discount_manager_page()
    {
        $logo = WISECAMPAIGN_DIR_URL . 'images/fe/wisecampaign-icon.png';
        echo '<div class="wise-dm-header">
                <div class="wise-dm-header__brand">
                    <img src="' . esc_url($logo) . '" alt="" width="36" height="36">
                    <span class="wise-dm-header__name">WiseCampaign</span>
                    <span class="wise-dm-header__divider" aria-hidden="true"></span>
                    <span class="wise-dm-header__chip"><span class="dashicons dashicons-tag" aria-hidden="true"></span>' . esc_html__('Discount Manager', 'wisecampaign') . '</span>';
        do_action('wisecampaign_discount_manager_header');
        echo '  </div>
                <a href="#" id="wise-add-new-discount" class="wise-dm-header__add"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>' . esc_html__('Add New Discount', 'wisecampaign') . '</a>
            </div>';

        echo '<div class="wrap" id="wise-discount-manager-page">
                <h1 class="wp-heading-inline">' . esc_html__('WooCommerce Discount Manager', 'wisecampaign') . '</h1>
                <hr class="wp-header-end">';

        echo '<div id="wise-new-form-container"></div>';

        $list_table = new DiscountListTable();
        $list_table->prepare_items();
        $list_table->display();

        $types = self::get_types();
        $help_tip = [self::class, 'help_tip'];
        include __DIR__ . '/views/discount-modal.php';
        include __DIR__ . '/views/discount-form.php';

        echo '</div>';
    }

    public function register_rest_routes()
    {
        $permission = function () {
            return current_user_can('manage_options');
        };
        register_rest_route('wise-campaign-plugin/v1', '/discounts', ['methods' => 'POST', 'callback' => [$this, 'save_discount_rule'], 'permission_callback' => $permission]);
        register_rest_route('wise-campaign-plugin/v1', '/discounts/(?P<id>\d+)', ['methods' => 'GET', 'callback' => [$this, 'get_discount_rule'], 'permission_callback' => $permission]);
        register_rest_route('wise-campaign-plugin/v1', '/discounts/(?P<id>\d+)', ['methods' => 'DELETE', 'callback' => [$this, 'delete_discount_rule'], 'permission_callback' => $permission]);
        register_rest_route('wise-campaign-plugin/v1', '/discounts/(?P<id>\d+)/duplicate', ['methods' => 'POST', 'callback' => [$this, 'duplicate_discount_rule'], 'permission_callback' => $permission]);
        register_rest_route('wise-campaign-plugin/v1', '/discounts/update-priority', ['methods' => 'POST', 'callback' => [$this, 'update_priority'], 'permission_callback' => $permission]);
        register_rest_route('wise-campaign-plugin/v1', '/discounts/(?P<id>\d+)/toggle-active', ['methods' => 'POST', 'callback' => [$this, 'toggle_active_status'], 'permission_callback' => $permission]);
    }

    public function save_discount_rule(WP_REST_Request $request)
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'wc_discounts';

        $params = $request->get_json_params();
        $params = is_array($params) ? $params : [];
        $discount_id = isset($params['discount_id']) ? intval($params['discount_id']) : 0;
        $discount_type = sanitize_key($params['discount_type'] ?? '');

        if (!self::type_exists($discount_type)) {
            return new WP_REST_Response(['success' => false, 'message' => __('Unknown discount type.', 'wisecampaign')], 400);
        }

        $all_rules = is_array($params['rules'] ?? null) ? $params['rules'] : [];

        // A rule for "selected" products or categories with none chosen would never apply
        $common = is_array($all_rules['common'] ?? null) ? $all_rules['common'] : [];
        $condition = $common['product_condition'] ?? 'all_products';
        if (in_array($condition, ['specific_products', 'products'], true) && empty($common['product_ids']) && empty($common['products'])) {
            return new WP_REST_Response(['success' => false, 'message' => __('Choose at least one product, or pick All products.', 'wisecampaign')], 400);
        }
        if (in_array($condition, ['specific_categories', 'categories'], true) && empty($common['product_categories'])) {
            return new WP_REST_Response(['success' => false, 'message' => __('Choose at least one category, or pick All products.', 'wisecampaign')], 400);
        }

        $existing_rules = [];
        $old_type = '';
        if ($discount_id > 0) {
            $existing_discount = $wpdb->get_row($wpdb->prepare("SELECT type, rules FROM {$wpdb->prefix}wc_discounts WHERE id = %d", $discount_id));
            if ($existing_discount) {
                $old_type = $existing_discount->type;
                $existing_rules = json_decode($existing_discount->rules, true);
                if (!is_array($existing_rules)) {
                    $existing_rules = [];
                }
            }
        }

        $final_rules = array_merge($existing_rules, $all_rules);

        // A percentage above 100 would make the product free and then some
        $simple = is_array($final_rules['simple'] ?? null) ? $final_rules['simple'] : [];
        if ($discount_type === 'simple' && ($simple['discount_mode'] ?? 'percentage') === 'percentage' && floatval($simple['amount'] ?? 0) > 100) {
            return new WP_REST_Response(['success' => false, 'message' => __('A percentage discount can be 100% at most.', 'wisecampaign')], 400);
        }

        if ($old_type && $old_type !== $discount_type && isset($final_rules[$old_type])) {
            unset($final_rules[$old_type]);
        }

        $data = [
            'name' => sanitize_text_field($params['discount_name'] ?? ''),
            'type' => $discount_type,
            'rules' => wp_json_encode(self::sanitize_rules($final_rules)),
            'updated_at' => current_time('mysql'),
        ];

        if ($discount_id > 0) {
            $result = $wpdb->update($table_name, $data, ['id' => $discount_id]);
        } else {
            $data['created_at'] = current_time('mysql');
            $data['is_active'] = 1;
            $max_priority = $wpdb->get_var("SELECT MAX(priority) FROM {$wpdb->prefix}wc_discounts");
            $data['priority'] = $max_priority ? $max_priority + 1 : 1;
            $result = $wpdb->insert($table_name, $data);
            $discount_id = $wpdb->insert_id;
        }

        if ($result === false) {
            return new WP_REST_Response(['success' => false, 'message' => $wpdb->last_error], 500);
        }
        return new WP_REST_Response(['success' => true, 'discount_id' => $discount_id], 200);
    }

    /**
     * Sanitizes a rule's settings: text fields everywhere, safe HTML in page_content.
     */
    public static function sanitize_rules($rules)
    {
        $sanitized = [];
        if (!is_array($rules)) {
            return $sanitized;
        }
        foreach ($rules as $key => $value) {
            $key = sanitize_key($key);
            if (is_array($value)) {
                if ($key === 'products' || $key === 'product_categories' || $key === 'user_roles') {
                    $sanitized[$key] = array_map('sanitize_text_field', $value);
                } else {
                    $sanitized[$key] = self::sanitize_rules($value);
                }
            } elseif ($key === 'page_content') {
                $sanitized[$key] = self::sanitize_rich_content($value);
            } else {
                $sanitized[$key] = sanitize_text_field((string) $value);
            }
        }
        return $sanitized;
    }

    /**
     * Product page content: post HTML plus the layout and media tags a promotion needs.
     */
    public static function sanitize_rich_content($content)
    {
        $allowed_tags = wp_kses_allowed_html('post');

        $layout = ['class' => true, 'id' => true, 'style' => true, 'data-*' => true];
        $additional_tags = [
            'div' => $layout,
            'span' => $layout,
            'img' => ['src' => true, 'alt' => true, 'class' => true, 'id' => true, 'style' => true, 'width' => true, 'height' => true, 'loading' => true, 'data-*' => true],
            'picture' => ['class' => true, 'id' => true, 'style' => true],
            'source' => ['src' => true, 'srcset' => true, 'media' => true, 'type' => true],
            'video' => ['src' => true, 'poster' => true, 'controls' => true, 'autoplay' => true, 'loop' => true, 'muted' => true, 'width' => true, 'height' => true, 'class' => true, 'id' => true, 'style' => true],
            'audio' => ['src' => true, 'controls' => true, 'autoplay' => true, 'loop' => true, 'muted' => true, 'class' => true, 'id' => true, 'style' => true],
            'iframe' => ['src' => true, 'width' => true, 'height' => true, 'frameborder' => true, 'allowfullscreen' => true, 'class' => true, 'id' => true, 'style' => true],
            'button' => ['type' => true, 'class' => true, 'id' => true, 'style' => true, 'data-*' => true],
        ];

        $allowed_tags = array_merge($allowed_tags, $additional_tags);

        foreach (['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'ul', 'ol', 'li', 'strong', 'em', 'br'] as $tag) {
            if (isset($allowed_tags[$tag])) {
                $allowed_tags[$tag]['style'] = true;
                $allowed_tags[$tag]['class'] = true;
                $allowed_tags[$tag]['id'] = true;
            }
        }

        return wp_kses((string) $content, $allowed_tags);
    }

    public function get_discount_rule(WP_REST_Request $request)
    {
        global $wpdb;
        $id = (int) $request['id'];
        $discount = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wc_discounts WHERE id = %d", $id), ARRAY_A);
        if (!$discount) {
            return new WP_REST_Response(['success' => false, 'message' => 'Not Found'], 404);
        }

        $discount['rules'] = json_decode($discount['rules'], true);

        // Support both old 'products' field and new 'product_ids' field
        $product_ids = $discount['rules']['common']['product_ids'] ?? $discount['rules']['common']['products'] ?? [];
        if (!empty($product_ids) && is_array($product_ids)) {
            $products_data = [];
            foreach ($product_ids as $product_id) {
                $product = wc_get_product($product_id);
                if ($product) {
                    $products_data[] = ['id' => $product_id, 'text' => $product->get_formatted_name()];
                }
            }
            $discount['rules']['common']['products_data'] = $products_data;
        }

        return new WP_REST_Response($discount, 200);
    }

    public function delete_discount_rule(WP_REST_Request $request)
    {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}wc_discounts", ['id' => (int) $request['id']], ['%d']);
        return new WP_REST_Response(['success' => true], 200);
    }

    public function duplicate_discount_rule(WP_REST_Request $request)
    {
        global $wpdb;
        $table = "{$wpdb->prefix}wc_discounts";
        $original = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wc_discounts WHERE id = %d", (int) $request['id']), ARRAY_A);
        if (!$original) {
            return new WP_REST_Response(['success' => false], 404);
        }
        unset($original['id']);
        $original['name'] .= ' (Copy)';
        $original['is_active'] = 0;
        $max_priority = $wpdb->get_var("SELECT MAX(priority) FROM {$wpdb->prefix}wc_discounts");
        $original['priority'] = $max_priority ? $max_priority + 1 : 1;
        $wpdb->insert($table, $original);
        return new WP_REST_Response(['success' => true, 'new_id' => $wpdb->insert_id], 200);
    }

    /**
     * New order of the rules in the list. Rules of types that are not available now (their add-on is off)
     * are not listed and keep their numbers.
     */
    public function update_priority(WP_REST_Request $request)
    {
        global $wpdb;
        $order = (array) $request->get_param('order');
        foreach (array_values($order) as $index => $id) {
            $wpdb->update("{$wpdb->prefix}wc_discounts", ['priority' => $index + 1], ['id' => intval($id)]);
        }
        return new WP_REST_Response(['success' => true], 200);
    }

    public function toggle_active_status(WP_REST_Request $request)
    {
        global $wpdb;
        $status = $request->get_param('is_active');
        $wpdb->update("{$wpdb->prefix}wc_discounts", ['is_active' => $status ? 1 : 0], ['id' => (int) $request['id']]);
        return new WP_REST_Response(['success' => true], 200);
    }
}
