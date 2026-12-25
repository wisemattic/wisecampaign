<?php

namespace WISECAMPAIGN\Features\Discounts;

use WISECAMPAIGN\Traits\SingletonTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Applies Discount Manager rules on the storefront: lower prices for "Simple" rules, product page notices,
 * the countdown and custom content, the "applied" cart notice, wiseCart progress steps and the order breakdown
 * that Analytics reads.
 *
 * Other discount types (see DiscountManager::get_types()) plug in through these hooks:
 * - action wisecampaign_discounts_before_apply ($cart, $applier): a new cart calculation starts
 * - action wisecampaign_discount_apply_rule ($cart, $rule, $rules_data, $applier): apply one rule to the cart;
 *   it is called for active rules whose dates, roles and minimum order are met. Use add_rule_discount().
 * - filter wisecampaign_discount_notice_html (null, $rule, $rules_data): the whole product page notice
 * - filter wisecampaign_discount_notice_text ($text, $rule, $rules_data): the product page notice message
 * - filter wisecampaign_discount_hides_default_notice ($hides, $rule, $common_rules)
 * - filter wisecampaign_discount_applied_text ($text, $rule, $rules_data): the "applied" cart notice
 * - filter wisecampaign_discount_spend_target ($target, $type, $rules_data): the cart amount a rule waits for
 * - filter wisecampaign_discount_wisecart_goal ($goal, $rule, $rules_data): its step on the wiseCart progress bar
 */
class DiscountApplier
{
    use SingletonTrait;

    /** Product page hooks a rule's custom content can show in (the rule form's "Content location"). */
    const CONTENT_LOCATIONS = [
        'woocommerce_before_single_product_summary',
        'woocommerce_single_product_summary',
        'woocommerce_before_add_to_cart_form',
        'woocommerce_after_add_to_cart_form',
        'woocommerce_after_single_product_summary',
    ];

    private $db;
    private $table_name;
    private $applied_rules_for_cart = [];
    private $active_rules = null;
    private $original_prices = [];
    private $rule_fees = [];   // rule id => discount added as a negative fee in this calculation
    private $item_rules = [];  // cart item key => the simple rule that set its price
    private $banner_rule_id = null;    // rule the cart banner shows, worked out once per calculation
    public static $notices = [];

    public function __construct()
    {
        global $wpdb;
        $this->db = $wpdb;
        $this->table_name = $this->db->prefix . 'wc_discounts';

        add_action('woocommerce_before_calculate_totals', [$this, 'apply_discounts_to_cart'], 100, 1);
        add_action('wp', [$this, 'setup_display_hooks']);
        add_filter('woocommerce_get_price_html', [$this, 'display_discounted_price'], 100, 2);

        // Spend targets become steps on the wiseCart progress bar
        add_filter('wisecart_progress_goals', [$this, 'add_wisecart_goals'], 20, 2);

        // WiseCampaign Analytics reports the discounts given and the orders they brought in
        add_action('woocommerce_checkout_create_order', [$this, 'save_order_discount']);
        add_action('woocommerce_store_api_checkout_update_order_meta', [$this, 'save_order_discount']);
    }

    /**
     * Saves the discount the order got from Discount Manager: lower item prices plus discount fees.
     *
     * @param \WC_Order $order
     */
    public function save_order_discount($order)
    {
        if (!WC()->cart || empty($this->applied_rules_for_cart)) {
            return;
        }

        // Each rule's share: its discount fees plus the price cuts on items it discounted
        $by_rule = $this->rule_fees;
        foreach (WC()->cart->get_cart() as $key => $item) {
            if (isset($this->original_prices[$key], $this->item_rules[$key]) && !empty($item['data'])) {
                $cut = max(0, (float) $this->original_prices[$key] - (float) $item['data']->get_price()) * $item['quantity'];
                $by_rule[$this->item_rules[$key]] = ($by_rule[$this->item_rules[$key]] ?? 0) + $cut;
            }
        }
        $by_rule = array_filter($by_rule);
        $discount = array_sum($by_rule);
        if ($discount <= 0) {
            return;
        }

        $decimals = wc_get_price_decimals();
        $order->update_meta_data('_wise_discount_amount', wc_format_decimal($discount, $decimals));
        $order->update_meta_data('_wise_discount_rules', array_values(array_unique(array_map('intval', $this->applied_rules_for_cart))));
        $order->update_meta_data('_wise_discount_breakdown', array_map(function ($amount) use ($decimals) {
            return wc_format_decimal($amount, $decimals);
        }, $by_rule));
        // Block checkout orders already exist at this point; classic ones are saved right after
        if ($order->get_id()) {
            $order->save_meta_data();
        }
    }

    public static function add_notice($message, $type = 'notice')
    {
        if (!isset(self::$notices[$type])) {
            self::$notices[$type] = [];
        }
        if (!in_array($message, self::$notices[$type], true)) {
            self::$notices[$type][] = $message;
        }
        if (!wc_has_notice($message, $type)) {
            wc_add_notice($message, $type);
        }
    }

    public static function get_notices_html($type = 'notice')
    {
        $html = '';
        foreach (self::$notices[$type] ?? [] as $message) {
            $html .= '<div class="woocommerce-info wise-discount-cart-notice">' . esc_html($message) . '</div>';
        }
        return $html;
    }

    /**
     * Simple rules that cover a product on the product page and in the shop. Rules with a minimum order are
     * left out: their lower price depends on the cart (the product notice mentions the minimum).
     */
    private function get_display_simple_rules($product)
    {
        $matching = [];
        foreach ($this->get_active_rules() as $rule) {
            if ($rule->type !== 'simple') {
                continue;
            }
            $rules_data = json_decode($rule->rules, true);
            if (!is_array($rules_data) || empty($rules_data['simple'])) {
                continue;
            }
            if (!empty($rules_data['common']['min_order_value']) && floatval($rules_data['common']['min_order_value']) > 0) {
                continue;
            }
            if ($this->is_rule_applicable_to_current_context($rules_data) && $this->is_product_eligible($product, $rules_data)) {
                $matching[] = $rules_data['simple'];
            }
        }
        return $matching;
    }

    /**
     * The lowest price the given simple rules make of a price, the same one the cart charges.
     */
    private function best_simple_price($price, $simple_rules)
    {
        $best = (float) $price;
        foreach ($simple_rules as $simple) {
            $best = min($best, $this->calculate_simple_discount($price, $simple));
        }
        return $best;
    }

    public function display_discounted_price($price, $product)
    {
        if (is_admin() || !$product instanceof \WC_Product) {
            return $price;
        }

        $simple_rules = $this->get_display_simple_rules($product);
        if (!$simple_rules) {
            return $price;
        }

        // Variable products show their price range, discounted at both ends
        if ($product->is_type('variable')) {
            $min = (float) $product->get_variation_price('min');
            $max = (float) $product->get_variation_price('max');
            $new_min = $this->best_simple_price($min, $simple_rules);
            $new_max = $this->best_simple_price($max, $simple_rules);
            if ($new_min < $min || $new_max < $max) {
                $show = function ($from, $to) use ($product) {
                    $from = wc_get_price_to_display($product, ['price' => $from]);
                    $to = wc_get_price_to_display($product, ['price' => $to]);
                    return $from === $to ? wc_price($from) : wc_format_price_range($from, $to);
                };
                return '<del aria-hidden="true">' . $show($min, $max) . '</del> <ins>' . $show($new_min, $new_max) . '</ins>' . $product->get_price_suffix();
            }
            return $price;
        }

        $current_price = (float) $product->get_price();
        $discounted_price = $this->best_simple_price($current_price, $simple_rules);
        if ($discounted_price < $current_price) {
            return wc_format_sale_price(wc_get_price_to_display($product, ['price' => $current_price]), wc_get_price_to_display($product, ['price' => $discounted_price])) . $product->get_price_suffix();
        }

        return $price;
    }

    private function calculate_simple_discount($price, $simple_rules)
    {
        $amount = max(0, floatval($simple_rules['amount'] ?? 0));
        if (($simple_rules['discount_mode'] ?? 'percentage') === 'percentage') {
            return max(0, $price * (1 - (min(100, $amount) / 100)));
        }
        return max(0, $price - $amount);
    }

    public function setup_display_hooks()
    {
        if (is_admin()) {
            return;
        }

        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_styles']);
        // Sale badges come from GlobalPromotions

        if (function_exists('is_product') && is_product()) {
            $rules = $this->get_active_rules();
            if (empty($rules)) {
                return;
            }

            // Default discount notices always appear in the product summary area
            add_action('woocommerce_single_product_summary', [$this, 'render_default_discount_notices'], 15);

            $product = wc_get_product(get_the_ID());
            $countdown = false;
            foreach ($rules as $rule) {
                // Types that are not cart discounts (next order coupons) show their own product page content
                if (!DiscountManager::type_setting($rule->type, 'in_cart', true)) {
                    continue;
                }

                $rules_data = json_decode($rule->rules, true);
                if (!is_array($rules_data)) {
                    continue;
                }
                $common_rules = $rules_data['common'] ?? [];

                if ($this->is_rule_applicable_to_current_context($rules_data) && $this->is_product_eligible($product, $rules_data)) {
                    // Custom content appears in the location the rule picked
                    $location = in_array($common_rules['content_location'] ?? '', self::CONTENT_LOCATIONS, true) ? $common_rules['content_location'] : 'woocommerce_before_add_to_cart_form';
                    add_action($location, function () use ($rule, $rules_data) {
                        $this->render_custom_content($rule, $rules_data);
                    }, 10);

                    if (!$countdown && $this->wants_countdown($common_rules)) {
                        add_action('woocommerce_single_product_summary', [$this, 'render_countdown_timer'], 25);
                        $countdown = true;
                    }
                }
            }
        }

        // Notices on the classic cart and checkout pages
        add_action('woocommerce_before_cart', [$this, 'display_cart_notices']);
        add_action('woocommerce_before_checkout_form', [$this, 'display_cart_notices']);
    }

    /**
     * A countdown shows for rules with dates ("scheduled", or "dates" in older rules), an end date and the box ticked.
     */
    private function wants_countdown($common_rules)
    {
        $availability = $common_rules['availability'] ?? 'always';
        return ($availability === 'dates' || $availability === 'scheduled')
            && ($common_rules['show_countdown'] ?? '') === '1'
            && !empty($common_rules['end_date']);
    }

    public function enqueue_frontend_styles()
    {
        // Only where discounts may show
        if (
            (function_exists('is_product') && is_product()) ||
            (function_exists('is_shop') && is_shop()) ||
            (function_exists('is_product_category') && is_product_category()) ||
            (function_exists('is_cart') && is_cart()) ||
            (function_exists('is_checkout') && is_checkout())
        ) {
            wp_enqueue_style('wisecampaign-discount-frontend', WISECAMPAIGN_DIR_URL . 'assets/css/discount-frontend.css', [], WISECAMPAIGN_VERSION);
        }
    }

    /**
     * Countdown to the end date of the first rule on this product that has one.
     */
    public function render_countdown_timer()
    {
        global $product;
        if (!$product) {
            return;
        }

        foreach ($this->get_active_rules() as $rule) {
            if (!DiscountManager::type_setting($rule->type, 'in_cart', true)) {
                continue;
            }
            $rules_data = json_decode($rule->rules, true);
            if (!is_array($rules_data)) {
                continue;
            }
            $common_rules = $rules_data['common'] ?? [];

            if (
                $this->wants_countdown($common_rules) &&
                $this->is_rule_applicable_to_current_context($rules_data) &&
                $this->is_product_eligible($product, $rules_data)
            ) {
                // The rule's dates are in the site's time zone; the timer counts in real time
                $end = date_create($common_rules['end_date'] . ' 23:59:59', wp_timezone());
                if (!$end || $end->getTimestamp() <= time()) {
                    continue;
                }
                $end_ms = $end->getTimestamp() * 1000;

                wp_enqueue_script('wisecampaign-discount-countdown', WISECAMPAIGN_DIR_URL . 'assets/js/discount-countdown.js', ['jquery'], WISECAMPAIGN_VERSION, true);
                wp_localize_script('wisecampaign-discount-countdown', 'wiseCountdownData', [
                    'endTime' => $end_ms,
                    'expired' => __('Expired', 'wisecampaign'),
                ]);

                echo '<div class="wise-discount-countdown" data-end-time="' . esc_attr($end_ms) . '">';
                echo '<p>' . esc_html__('Offer ends in:', 'wisecampaign') . ' <span class="wise-timer-display"></span></p>';
                echo '</div>';
                return;
            }
        }
    }

    public function display_cart_notices()
    {
        echo self::get_notices_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_notices_html()
    }

    /**
     * "Hide the default discount notice" ticked on the rule.
     */
    private function hides_default_notice($rule, $common_rules)
    {
        $hides = ($common_rules['override_default_notice'] ?? '') === '1';
        return (bool) apply_filters('wisecampaign_discount_hides_default_notice', $hides, $rule, $common_rules);
    }

    public function render_default_discount_notices()
    {
        $product = wc_get_product(get_the_ID());
        $notices_html = '';
        foreach ($this->get_active_rules() as $rule) {
            if (!DiscountManager::type_setting($rule->type, 'in_cart', true)) {
                continue;
            }

            $rules_data = json_decode($rule->rules, true);
            if (!is_array($rules_data) || !$this->is_rule_applicable_to_current_context($rules_data) || !$this->is_product_eligible($product, $rules_data)) {
                continue;
            }

            if (!$this->hides_default_notice($rule, $rules_data['common'] ?? [])) {
                $notices_html .= $this->get_generic_discount_notice_html($rule, $rules_data);
            }
        }

        if ($notices_html !== '') {
            echo '<div class="wise-discount-notice-wrapper">' . $notices_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
        }
    }

    public function render_custom_content($rule, $rules_data)
    {
        $product = wc_get_product(get_the_ID());
        if (!$this->is_rule_applicable_to_current_context($rules_data) || !$this->is_product_eligible($product, $rules_data)) {
            return;
        }

        $common_rules = $rules_data['common'] ?? [];
        if (!empty($common_rules['page_content'])) {
            echo '<div class="wise-discount-notice-wrapper">';
            echo '<div class="wise-discount-product-notice">' . DiscountManager::sanitize_rich_content($common_rules['page_content']) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized with wp_kses
            echo '</div>';
        }
    }

    /**
     * The automatic product page notice of a rule ("Special Offer: Get 10% off this product!").
     */
    public function get_generic_discount_notice_html($rule, $rules_data)
    {
        $html = apply_filters('wisecampaign_discount_notice_html', null, $rule, $rules_data);
        if ($html !== null) {
            return (string) $html;
        }

        $message = '';
        $common_rules = $rules_data['common'] ?? [];

        if ($rule->type === 'simple') {
            $simple_rules = $rules_data['simple'] ?? [];
            $amount = $simple_rules['amount'] ?? 0;
            if (($simple_rules['discount_mode'] ?? 'percentage') === 'percentage') {
                /* translators: %s: discount percentage */
                $message = sprintf(__('Special Offer: Get %s%% off this product!', 'wisecampaign'), $amount);
            } else {
                /* translators: %s: discount amount */
                $message = sprintf(__('Special Offer: Get %s off this product!', 'wisecampaign'), wc_price($amount));
            }
        }
        $message = (string) apply_filters('wisecampaign_discount_notice_text', $message, $rule, $rules_data);

        if ($message !== '' && !empty($common_rules['min_order_value']) && floatval($common_rules['min_order_value']) > 0) {
            /* translators: %s: minimum order amount */
            $message .= ' ' . sprintf(__('On orders over %s.', 'wisecampaign'), wc_price($common_rules['min_order_value']));
        }

        if ($message !== '' && !empty($common_rules['show_dates']) && !empty($common_rules['start_date']) && !empty($common_rules['end_date'])) {
            /* translators: 1: start date, 2: end date */
            $message .= ' ' . sprintf(__('Offer valid from %1$s to %2$s.', 'wisecampaign'), date_i18n(get_option('date_format'), strtotime($common_rules['start_date'])), date_i18n(get_option('date_format'), strtotime($common_rules['end_date'])));
        }

        if ($message === '') {
            return '';
        }
        return '<div class="woocommerce-info wise-discount-product-notice">' . esc_html(html_entity_decode(wp_strip_all_tags($message), ENT_QUOTES, 'UTF-8')) . '</div>';
    }

    public function apply_discounts_to_cart($cart)
    {
        if (is_admin() && !defined('DOING_AJAX')) {
            return;
        }

        self::$notices = [];
        $this->banner_rule_id = null;
        do_action('wisecampaign_discounts_before_apply', $cart, $this);

        $rules = $this->get_active_rules();
        if (empty($rules)) {
            return;
        }

        $this->applied_rules_for_cart = [];
        $this->rule_fees = [];
        $this->item_rules = [];

        // Reset prices first, so a second calculation in the same request doesn't stack discounts.
        // Reset to the price the item had before any rule ran (its sale price when on sale), not the
        // regular price: that is also the price display_discounted_price() discounts on product pages.
        foreach ($cart->get_cart() as $key => $item) {
            $product = $item['data'];
            if ($product) {
                if (!isset($this->original_prices[$key])) {
                    $this->original_prices[$key] = $product->get_price('edit');
                }
                $product->set_price($this->original_prices[$key]);
            }
        }

        // Simple rules first. When several cover an item, the lowest price wins (they do not add up).
        $simple = [];
        foreach ($rules as $rule) {
            if ($rule->type !== 'simple') {
                continue;
            }
            $rules_data = json_decode($rule->rules, true);
            if (is_array($rules_data) && !empty($rules_data['simple']) && $this->is_rule_applicable_to_current_context($rules_data) && $this->is_min_order_value_met($rules_data, $cart)) {
                $simple[] = [$rule, $rules_data];
            }
        }
        foreach ($cart->get_cart() as $key => $item) {
            if (empty($item['data'])) {
                continue;
            }
            $price = (float) $item['data']->get_price();
            $best = null;
            $best_price = $price;
            foreach ($simple as [$rule, $rules_data]) {
                if (!$this->is_product_eligible($item['data'], $rules_data)) {
                    continue;
                }
                $discounted = $this->calculate_simple_discount($price, $rules_data['simple']);
                if ($discounted < $best_price) {
                    $best = [$rule, $rules_data];
                    $best_price = $discounted;
                }
            }
            if ($best) {
                [$rule, $rules_data] = $best;
                $item['data']->set_price($best_price);
                $this->item_rules[$key] = (int) $rule->id;
                $this->mark_rule_applied($rule, $rules_data);
            }
        }

        // Other discount types, each on the prices after the simple rules
        foreach ($rules as $rule) {
            if ($rule->type === 'simple' || !DiscountManager::type_setting($rule->type, 'in_cart', true)) {
                continue;
            }
            $rules_data = json_decode($rule->rules, true);
            if (!is_array($rules_data) || !$this->is_rule_applicable_to_current_context($rules_data) || !$this->is_min_order_value_met($rules_data, $cart)) {
                continue;
            }
            do_action('wisecampaign_discount_apply_rule', $cart, $rule, $rules_data, $this);
        }
    }

    /**
     * Adds a rule's discount to the cart as a negative fee, for discount types that do not change item
     * prices. The fee id comes from the rule, not its name: WooCommerce ignores a second fee with the same
     * name. Counted once per rule and calculation.
     */
    public function add_rule_discount($cart, $rule, $rules_data, $amount)
    {
        if ($amount <= 0 || $this->is_rule_applied($rule->id)) {
            return;
        }
        $cart->fees_api()->add_fee([
            'id'      => 'wise-discount-' . (int) $rule->id,
            'name'    => sanitize_text_field($rule->name),
            'amount'  => -$amount,
            'taxable' => false,
        ]);
        $this->rule_fees[(int) $rule->id] = ($this->rule_fees[(int) $rule->id] ?? 0) + $amount;
        $this->mark_rule_applied($rule, $rules_data);
    }

    public function is_rule_applied($rule_id)
    {
        return in_array((int) $rule_id, array_map('intval', $this->applied_rules_for_cart), true);
    }

    private function mark_rule_applied($rule, $rules_data)
    {
        if (!$this->is_rule_applied($rule->id)) {
            $this->applied_rules_for_cart[] = (int) $rule->id;
            $this->add_rule_notice($rule, $rules_data);
        }
    }

    /**
     * Cart amount a rule waits for before it applies: its minimum order value, or more for types that
     * have their own target. 0 when the rule has no spend target.
     */
    public static function get_spend_target($type, $rules_data)
    {
        $common_rules = $rules_data['common'] ?? [];
        $target = !empty($common_rules['min_order_value']) ? floatval($common_rules['min_order_value']) : 0;
        return (float) apply_filters('wisecampaign_discount_spend_target', $target, $type, $rules_data);
    }

    /**
     * Adds every active rule with a spend target to the wiseCart progress bar.
     * $cart is null in the wiseCart admin preview, which only needs the targets.
     */
    public function add_wisecart_goals($goals, $cart)
    {
        foreach ($this->get_active_rules() as $rule) {
            $rules_data = json_decode($rule->rules, true);
            if (!is_array($rules_data) || !$this->is_rule_applicable_to_current_context($rules_data)) {
                continue;
            }
            $target = self::get_spend_target($rule->type, $rules_data);
            if ($target <= 0) {
                continue;
            }

            $goal = [
                'id'        => 'discount_' . $rule->id,
                'label'     => $rule->name,
                'threshold' => $target,
                'icon'      => 'tag',
                // The rule's own second line ("wiseCart line" in Discount Manager); may use {threshold} and {amount}
                'note'      => (string) ($rules_data['common']['wisecart_note'] ?? ''),
            ];
            if ($cart) {
                // Spend targets are checked against the cart subtotal, see is_min_order_value_met()
                $goal['current'] = (float) $cart->get_subtotal();
            }
            $goals[] = apply_filters('wisecampaign_discount_wisecart_goal', $goal, $rule, $rules_data);
        }
        return $goals;
    }

    /**
     * Active rules by priority, of the discount types that are available now.
     *
     * @return object[] Rows of the discounts table.
     */
    public function get_active_rules()
    {
        if ($this->active_rules === null) {
            $rows = get_option(DiscountManager::DB_OPTION) ? $this->db->get_results(
                "SELECT * FROM {$this->table_name} WHERE is_active = 1 ORDER BY priority ASC"
            ) : [];
            $this->active_rules = array_values(array_filter((array) $rows, function ($rule) {
                return DiscountManager::type_exists($rule->type);
            }));
        }
        return $this->active_rules;
    }

    /**
     * Dates and user roles of a rule.
     */
    public function is_rule_applicable_to_current_context($rules_data)
    {
        $common_rules = $rules_data['common'] ?? [];
        // Support both old 'dates' and new 'scheduled'
        $availability = $common_rules['availability'] ?? 'always';
        if ($availability === 'dates' || $availability === 'scheduled') {
            $now = current_time('timestamp');
            $start = !empty($common_rules['start_date']) ? strtotime($common_rules['start_date'] . ' 00:00:00') : false;
            $end = !empty($common_rules['end_date']) ? strtotime($common_rules['end_date'] . ' 23:59:59') : false;
            if (($start && $now < $start) || ($end && $now > $end)) {
                return false;
            }
        }
        // Support both old 'everyone'/'roles' and new 'all_users'/'specific_roles'
        $user_condition = $common_rules['user_condition'] ?? 'everyone';
        if ($user_condition === 'roles' || $user_condition === 'specific_roles') {
            if (!is_user_logged_in()) {
                return false;
            }
            $user_roles = (array) wp_get_current_user()->roles;
            $allowed_roles = (array) ($common_rules['user_roles'] ?? []);
            if (empty(array_intersect($user_roles, $allowed_roles))) {
                return false;
            }
        }
        return true;
    }

    /**
     * The cart amount compared with a rule's minimum order value. GlobalPromotions uses it too, so the
     * banner's "add X more" agrees with when the discount really starts.
     */
    public function min_order_cart_total($cart)
    {
        $total = 0;
        foreach ($cart->get_cart() as $cart_item) {
            if (!empty($cart_item['data'])) {
                $total += (float) $cart_item['data']->get_price() * $cart_item['quantity'];
            }
        }
        return $total;
    }

    public function is_min_order_value_met($rules_data, $cart = null)
    {
        $common_rules = $rules_data['common'] ?? [];
        $min_order_value = !empty($common_rules['min_order_value']) ? floatval($common_rules['min_order_value']) : 0;
        if ($min_order_value <= 0) {
            return true;
        }

        if ($cart) {
            $cart_total = $this->min_order_cart_total($cart);
        } elseif (function_exists('WC') && WC()->cart) {
            $cart_total = WC()->cart->get_subtotal();
        } else {
            return true; // Can't check, allow
        }
        return $cart_total >= $min_order_value;
    }

    /**
     * Whether a rule covers a product: all products, chosen products or chosen categories. A variation
     * counts as its variable product: rules list the parent, and categories are set on it.
     */
    public function is_product_eligible($product, $rules_data)
    {
        if (!$product) {
            return false;
        }

        $common_rules = $rules_data['common'] ?? [];
        $condition = $common_rules['product_condition'] ?? 'all_products';
        if ($condition === 'all' || $condition === 'all_products') {
            return true;
        }

        $product_id = $product->get_id();
        $parent_id = $product->get_parent_id();

        if ($condition === 'products' || $condition === 'specific_products') {
            // Support both old 'products' and new 'product_ids' field names, as arrays or comma-separated
            $product_ids = $common_rules['product_ids'] ?? $common_rules['products'] ?? [];
            if (!is_array($product_ids)) {
                $product_ids = array_map('trim', explode(',', $product_ids));
            }
            $product_ids = array_map('strval', $product_ids);
            return in_array((string) $product_id, $product_ids, true) || ($parent_id && in_array((string) $parent_id, $product_ids, true));
        }
        if ($condition === 'categories' || $condition === 'specific_categories') {
            $product_categories = wc_get_product_term_ids($parent_id ?: $product_id, 'product_cat');
            $allowed_categories = $common_rules['product_categories'] ?? [];
            if (!is_array($allowed_categories)) {
                $allowed_categories = [$allowed_categories];
            }
            return !empty(array_intersect($product_categories, array_map('intval', $allowed_categories)));
        }
        return false;
    }

    /**
     * "Rule applied" notice, for rules that turn on their cart notice. Left out for the rule
     * the GlobalPromotions cart banner already shows, so the cart does not repeat itself.
     */
    private function add_rule_notice($rule, $rules_data)
    {
        $common_rules = $rules_data['common'] ?? [];
        if (($common_rules['cart_notice'] ?? '') !== '1') {
            return;
        }
        if ($this->banner_rule_id === null) {
            $this->banner_rule_id = GlobalPromotions::getInstance()->get_banner_rule_id();
        }
        if ($this->banner_rule_id === (int) $rule->id) {
            return;
        }
        $notice_text = !empty($common_rules['cart_notice_text']) ? $common_rules['cart_notice_text'] : $this->get_default_cart_notice_text($rule, $rules_data);
        self::add_notice(esc_html($notice_text));
    }

    /**
     * Default "applied" cart notice of a rule.
     */
    private function get_default_cart_notice_text($rule, $rules_data)
    {
        $discount_name = $rule->name ?: __('Discount', 'wisecampaign');

        if ($rule->type === 'simple') {
            $simple_rules = $rules_data['simple'] ?? [];
            $amount = $simple_rules['amount'] ?? 0;
            if (($simple_rules['discount_mode'] ?? 'percentage') === 'percentage') {
                /* translators: 1: discount name, 2: percentage */
                $text = sprintf(__('%1$s: %2$s%% off applied to your cart!', 'wisecampaign'), $discount_name, $amount);
            } else {
                /* translators: 1: discount name, 2: amount */
                $text = sprintf(__('%1$s: %2$s off applied to your cart!', 'wisecampaign'), $discount_name, html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8'));
            }
        } else {
            /* translators: %s: discount name */
            $text = sprintf(__('%s applied to your cart!', 'wisecampaign'), $discount_name);
        }
        return (string) apply_filters('wisecampaign_discount_applied_text', $text, $rule, $rules_data);
    }
}
