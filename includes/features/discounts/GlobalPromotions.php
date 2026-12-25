<?php

namespace WISECAMPAIGN\Features\Discounts;

use WISECAMPAIGN\Traits\SingletonTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Promotions for every discount type:
 * - Cart banner: one eligibility message on the cart, checkout and wiseCart
 * - Sale badges: a badge on qualifying products
 *
 * Other discount types (see DiscountManager::get_types()) adjust the defaults through these filters:
 * - wisecampaign_discount_banner_text ($text, $discount, $min_order_met): default banner message
 * - wisecampaign_discount_badge_text ($text, $discount): default badge text
 * - wisecampaign_discount_placeholder_value (['value' => 0, 'mode' => 'percentage'], $discount):
 *   the value behind {discount_percent} and {discount_amount}
 * $discount is ['id', 'title', 'type', 'discount_sub_type', 'rules', 'common_rules'].
 */
class GlobalPromotions
{
    use SingletonTrait;

    public function __construct()
    {
        // Register hooks directly - woocommerce_init may have already fired
        if (did_action('woocommerce_init')) {
            $this->register_hooks();
        } else {
            add_action('woocommerce_init', [$this, 'register_hooks']);
        }
    }
    
    /**
     * Register WooCommerce hooks
     */
    public function register_hooks()
    {
        // Classic WooCommerce cart/checkout hooks
        add_action('woocommerce_before_cart', [$this, 'render_cart_banner'], 5);
        add_action('woocommerce_before_checkout_form', [$this, 'render_cart_banner'], 5);
        add_action('woocommerce_before_cart_table', [$this, 'render_cart_banner'], 5);
        
        // WooCommerce Blocks support: a script places the banner above the cart / checkout block
        add_action('wp_enqueue_scripts', [$this, 'enqueue_blocks_banner'], 20);
        
        // Add banner to WooCommerce cart fragments for AJAX updates (classic cart)
        add_filter('woocommerce_add_to_cart_fragments', [$this, 'add_banner_to_fragments']);
        add_filter('woocommerce_update_order_review_fragments', [$this, 'add_banner_to_checkout_fragments']);

        // Banner inside the wiseCart drawer, below wiseCart's progress bar
        add_action('wisecart_before_items', [$this, 'render_wisecart_banner'], 20);
        
        // Sale badges on product pages
        add_action('woocommerce_before_shop_loop_item_title', [$this, 'display_sale_badge'], 5);
        add_action('woocommerce_before_single_product_summary', [$this, 'display_sale_badge'], 5);
        
        // Hide WooCommerce default sale flash when our discount badge is shown
        add_filter('woocommerce_sale_flash', [$this, 'maybe_hide_default_sale_flash'], 10, 3);
    }
    
    /**
     * Banner for the WooCommerce Blocks cart and checkout. The blocks render in the browser,
     * so assets/js/discount-cart-notice.js places the banner above them.
     */
    public function enqueue_blocks_banner()
    {
        if (!function_exists('is_cart') || !function_exists('is_checkout')) {
            return;
        }

        if (!is_cart() && !is_checkout()) {
            return;
        }

        if (!$this->is_using_cart_block() && !$this->is_using_checkout_block()) {
            return;
        }

        $banner_html = $this->get_cart_notice_html();
        if (trim($banner_html) === '') {
            return;
        }

        wp_enqueue_style('wisecampaign-discount-frontend', WISECAMPAIGN_DIR_URL . 'assets/css/discount-frontend.css', [], WISECAMPAIGN_VERSION);
        wp_enqueue_script('wisecampaign-discount-cart-notice', WISECAMPAIGN_DIR_URL . 'assets/js/discount-cart-notice.js', [], WISECAMPAIGN_VERSION, true);
        wp_localize_script('wisecampaign-discount-cart-notice', 'wiseDiscountCartNotice', [
            'html' => '<div class="wise-promo-banner-container wise-promo-banner-container--blocks">' . $banner_html . '</div>',
        ]);
    }

    /**
     * The cart banner's HTML, or '' when no discount has a banner for this cart.
     */
    private function get_cart_notice_html($skip_spend_targets = false)
    {
        $found = $this->find_banner_discount($skip_spend_targets);
        if (!$found) {
            return '';
        }

        ob_start();
        $this->render_found_notice($found);
        return ob_get_clean();
    }

    /**
     * Prints the banner for a discount from find_banner_discount().
     */
    private function render_found_notice($found)
    {
        $discount = $found['discount'];
        $common_rules = $discount['common_rules'];

        // Replace placeholders
        $notice_text = $this->replace_placeholders($found['notice_text'], $discount, $found['cart_total'], $found['min_order_value']);

        // Get banner style settings
        $banner_style = !empty($common_rules['cart_notice_style']) ? $common_rules['cart_notice_style'] : 'info';
        $banner_bg_color = !empty($common_rules['cart_notice_bg_color']) ? $common_rules['cart_notice_bg_color'] : '';
        $banner_text_color = !empty($common_rules['cart_notice_text_color']) ? $common_rules['cart_notice_text_color'] : '';

        $this->render_promotional_banner($notice_text, $banner_style, $banner_bg_color, $banner_text_color, $discount['discount_sub_type']);
    }

    /**
     * Id of the rule the cart banner shows, or 0. DiscountApplier leaves out its own
     * "applied" notice for this rule, so the cart does not say the same thing twice.
     */
    public function get_banner_rule_id()
    {
        $found = $this->find_banner_discount();
        return $found ? (int) $found['discount']['id'] : 0;
    }

    /**
     * The one discount the cart banner shows (the first by priority that meets its conditions),
     * with its notice text, or null.
     */
    private function find_banner_discount($skip_spend_targets = false)
    {
        if (!function_exists('WC') || !WC()->cart || WC()->cart->is_empty()) {
            return null;
        }

        foreach ($this->get_active_discounts_with_cart_notice() as $discount) {
            $common_rules = isset($discount['common_rules']) ? $discount['common_rules'] : [];

            // wiseCart already shows spend targets as steps on its progress bar, and item offers
            // (types with item_offer) as a line under each item
            if ($skip_spend_targets && (DiscountApplier::get_spend_target($discount['type'], $discount['rules']) > 0
                || DiscountManager::type_setting($discount['type'], 'item_offer', false))) {
                continue;
            }
            
            // Check if user is eligible
            if (!$this->check_user_eligibility($common_rules)) {
                continue;
            }
            
            // Check availability dates
            if (!$this->check_availability($common_rules)) {
                continue;
            }
            
            // Check if cart has qualifying products
            if (!$this->cart_has_qualifying_products($common_rules)) {
                continue;
            }
            
            // Check minimum order value - but still show banner with "add more" message.
            // Same cart amount the discount itself is checked against.
            $cart_total = DiscountApplier::getInstance()->min_order_cart_total(WC()->cart);
            $min_order_value = !empty($common_rules['min_order_value']) ? floatval($common_rules['min_order_value']) : 0;
            $min_order_met = ($min_order_value <= 0 || $cart_total >= $min_order_value);
            
            // Get notice text
            $notice_text = !empty($common_rules['cart_notice_text']) ? $common_rules['cart_notice_text'] : $this->get_default_cart_notice($discount, $min_order_met);
            
            // Nothing to say (for example a bulk pricing cart past its last tier)
            if ($notice_text === '') {
                continue;
            }

            return [
                'discount' => $discount,
                'notice_text' => $notice_text,
                'cart_total' => $cart_total,
                'min_order_value' => $min_order_value,
            ];
        }

        return null;
    }

    /**
     * Banner for the wiseCart drawer. Rules with a spend target are left out: the drawer
     * shows them on its progress bar. Item offers are left out too: they show under the items.
     */
    public function render_wisecart_banner()
    {
        $found = $this->find_banner_discount(true);
        if (!$found) {
            return;
        }
        echo '<div class="wisecart-promo">';
        $this->render_found_notice($found);
        echo '</div>';
    }

    /**
     * Check if cart page is using WooCommerce Blocks
     */
    private function is_using_cart_block()
    {
        if (!function_exists('has_block')) {
            return false;
        }
        
        $cart_page_id = wc_get_page_id('cart');
        if (!$cart_page_id) {
            return false;
        }
        
        $cart_page = get_post($cart_page_id);
        if (!$cart_page) {
            return false;
        }
        
        return has_block('woocommerce/cart', $cart_page) || has_block('woocommerce/classic-cart', $cart_page);
    }
    
    /**
     * Check if checkout page is using WooCommerce Blocks
     */
    private function is_using_checkout_block()
    {
        if (!function_exists('has_block')) {
            return false;
        }
        
        $checkout_page_id = wc_get_page_id('checkout');
        if (!$checkout_page_id) {
            return false;
        }
        
        $checkout_page = get_post($checkout_page_id);
        if (!$checkout_page) {
            return false;
        }
        
        return has_block('woocommerce/checkout', $checkout_page) || has_block('woocommerce/classic-checkout', $checkout_page);
    }
    
    /**
     * Render the banner with its container wrapper (for classic cart)
     */
    public function render_cart_banner()
    {
        // The cart page runs two of the hooks above: show the banner once
        static $shown = false;
        if ($shown) {
            return;
        }
        $shown = true;

        echo '<div class="wise-promo-banner-container">';
        $this->display_cart_notice();
        echo '</div>';
    }
    
    /**
     * Add banner HTML to cart fragments for AJAX cart updates
     */
    public function add_banner_to_fragments($fragments)
    {
        ob_start();
        echo '<div class="wise-promo-banner-container">';
        $this->display_cart_notice();
        echo '</div>';
        $fragments['.wise-promo-banner-container'] = ob_get_clean();
        
        return $fragments;
    }
    
    /**
     * Add banner HTML to checkout fragments for AJAX updates
     */
    public function add_banner_to_checkout_fragments($fragments)
    {
        ob_start();
        echo '<div class="wise-promo-banner-container">';
        $this->display_cart_notice();
        echo '</div>';
        $fragments['.wise-promo-banner-container'] = ob_get_clean();
        
        return $fragments;
    }

    /**
     * Display cart notice for discount eligibility
     */
    public function display_cart_notice()
    {
        // Same banner as the blocks cart and wiseCart: one notice, persistent, not dismissable
        $found = $this->find_banner_discount();
        if ($found) {
            $this->render_found_notice($found);
        }
    }

    /**
     * Render promotional banner (persistent, non-dismissable)
     * 
     * @param string $message Banner message text
     * @param string $style Banner style (info, success, warning, promo)
     * @param string $bg_color Custom background color
     * @param string $text_color Custom text color
     * @param string $discount_type Type of discount for icon selection
     */
    private function render_promotional_banner($message, $style = 'info', $bg_color = '', $text_color = '', $discount_type = '')
    {
        // Define style presets
        $styles = [
            'info' => [
                'bg' => '#e0f2fe',
                'border' => '#0284c7',
                'text' => '#0c4a6e',
                'icon' => '💡'
            ],
            'success' => [
                'bg' => '#dcfce7',
                'border' => '#16a34a',
                'text' => '#14532d',
                'icon' => '✅'
            ],
            'warning' => [
                'bg' => '#fef3c7',
                'border' => '#d97706',
                'text' => '#78350f',
                'icon' => '⚡'
            ],
            'promo' => [
                'bg' => 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
                'border' => '#764ba2',
                'text' => '#ffffff',
                'icon' => '🎉'
            ],
            'gift' => [
                'bg' => '#fdf2f8',
                'border' => '#db2777',
                'text' => '#831843',
                'icon' => '🎁'
            ]
        ];
        
        // Select icon based on discount type
        $icon = $this->get_discount_icon($discount_type);

        // A message that starts with an emoji brings its own icon, so it isn't shown twice
        if (preg_match('/^([\p{So}\p{Sk}\x{FE0F}\x{200D}]+)\s*/u', $message, $m)) {
            $icon = $m[1];
            $message = substr($message, strlen($m[0]));
        }

        // Get style settings
        $current_style = isset($styles[$style]) ? $styles[$style] : $styles['info'];
        
        // Apply custom colors if provided
        $background = $this->banner_color($bg_color, $current_style['bg']);
        $text_col = $this->banner_color($text_color, $current_style['text']);
        $border_col = $current_style['border'];
        
        // Check if background is gradient
        $is_gradient = strpos($background, 'gradient') !== false;
        $bg_style = $is_gradient ? "background: {$background};" : "background-color: {$background};";
        
        ?>
        <div class="wise-promo-banner wise-promo-banner--<?php echo esc_attr($style); ?>" 
             style="<?php echo esc_attr($bg_style); ?> 
                    border-left: 5px solid <?php echo esc_attr($border_col); ?>; 
                    color: <?php echo esc_attr($text_col); ?>;
                    padding: 16px 20px;
                    margin-bottom: 20px;
                    border-radius: 8px;
                    display: flex;
                    align-items: center;
                    gap: 12px;
                    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
                    font-size: 15px;
                    line-height: 1.5;">
            <span class="wise-promo-banner__icon" style="font-size: 24px; flex-shrink: 0;"><?php echo esc_html($icon); ?></span>
            <span class="wise-promo-banner__message" style="flex: 1;"><?php echo wp_kses_post($message); ?></span>
        </div>
        <?php
    }
    
    /**
     * Get appropriate icon for discount type
     * 
     * @param string $discount_type
     * @return string Emoji icon
     */
    private function get_discount_icon($discount_type)
    {
        return (string) DiscountManager::type_setting($discount_type, 'emoji', '💡');
    }

    /**
     * A banner color from a rule: a hex, rgb() / rgba() or gradient value, otherwise the preset.
     */
    private function banner_color($color, $fallback)
    {
        $color = trim((string) $color);
        if ($color === '') {
            return $fallback;
        }
        if (sanitize_hex_color($color)
            || preg_match('/^rgba?\([\d\s.,%]+\)$/', $color)
            || preg_match('/^(linear|radial)-gradient\([#%.,\s\w()-]+\)$/', $color)) {
            return $color;
        }
        return $fallback;
    }

    /**
     * Display sale badge on products
     */
    public function display_sale_badge()
    {
        global $product;
        
        if (!$product) {
            return;
        }
        
        // Get all active discounts with sale badge enabled
        $active_discounts = $this->get_active_discounts_with_sale_badge();
        if (empty($active_discounts)) {
            return;
        }
        
        $product_id = $product->get_id();
        
        // Find the first matching discount
        foreach ($active_discounts as $discount) {
            $common_rules = isset($discount['common_rules']) ? $discount['common_rules'] : [];
            
            // Check if this product qualifies
            if (!$this->is_qualifying_product($product_id, $common_rules)) {
                continue;
            }
            
            // Check availability dates
            if (!$this->check_availability($common_rules)) {
                continue;
            }
            
            // Get badge text
            $badge_text = !empty($common_rules['sale_badge_text']) ? $common_rules['sale_badge_text'] : $this->get_default_badge_text($discount);
            
            // Display the badge with inline styles to ensure gray color
            echo '<span class="onsale wise-discount-badge" style="background-color: #6b7280 !important; color: #fff !important;">';
            echo esc_html($badge_text);
            echo '</span>';
            
            // Only show one badge
            break;
        }
    }

    /**
     * Maybe hide WooCommerce default sale flash when our discount badge is shown
     * 
     * @param string $html The sale flash HTML
     * @param WP_Post $post The post object
     * @param WC_Product $product The product object
     * @return string Modified HTML or empty string
     */
    public function maybe_hide_default_sale_flash($html, $post, $product)
    {
        if (!$product) {
            return $html;
        }
        
        $product_id = $product->get_id();
        
        // Get all active discounts with sale badge enabled
        $active_discounts = $this->get_active_discounts_with_sale_badge();
        if (empty($active_discounts)) {
            return $html;
        }
        
        // Check if any discount badge applies to this product
        foreach ($active_discounts as $discount) {
            $common_rules = isset($discount['common_rules']) ? $discount['common_rules'] : [];
            
            // Check if this product qualifies
            if (!$this->is_qualifying_product($product_id, $common_rules)) {
                continue;
            }
            
            // Check availability dates
            if (!$this->check_availability($common_rules)) {
                continue;
            }
            
            // Our badge will be shown, hide WooCommerce default
            return '';
        }
        
        return $html;
    }

    /**
     * Active rules with the cart notice turned on.
     */
    private function get_active_discounts_with_cart_notice()
    {
        return $this->get_active_discounts_with('cart_notice');
    }

    /**
     * Active rules with the sale badge turned on.
     */
    private function get_active_discounts_with_sale_badge()
    {
        return $this->get_active_discounts_with('sale_badge');
    }

    /**
     * Active rules (by priority, of available types) with a common setting ticked. The rules come from
     * DiscountApplier, which reads them once per request.
     */
    private function get_active_discounts_with($setting)
    {
        $active_discounts = [];
        foreach (DiscountApplier::getInstance()->get_active_rules() as $row) {
            $rules = json_decode($row->rules, true);
            if (!is_array($rules)) {
                continue;
            }
            $common_rules = isset($rules['common']) && is_array($rules['common']) ? $rules['common'] : [];
            if (!in_array($common_rules[$setting] ?? '', ['1', 1, true], true)) {
                continue;
            }
            $active_discounts[] = [
                'id' => $row->id,
                'title' => $row->name,
                'type' => $row->type,
                'discount_sub_type' => $row->type,
                'rules' => $rules,
                'common_rules' => $common_rules,
            ];
        }
        return $active_discounts;
    }

    /**
     * Check if user is eligible for the discount
     */
    private function check_user_eligibility($common_rules)
    {
        // Older rules saved "everyone" and "roles"
        if (($common_rules['user_condition'] ?? '') === 'everyone') {
            return true;
        }
        if (($common_rules['user_condition'] ?? '') === 'roles') {
            $common_rules['user_condition'] = 'specific_roles';
        }

        if (!is_user_logged_in() && !empty($common_rules['user_condition']) && $common_rules['user_condition'] !== 'all_users') {
            return false;
        }
        
        // If no user condition set, allow all users
        if (empty($common_rules['user_condition'])) {
            return true;
        }
        
        $user = wp_get_current_user();
        
        switch ($common_rules['user_condition']) {
            case 'all_users':
                return true;
                
            case 'specific_roles':
                if (!empty($common_rules['user_roles']) && $user) {
                    $allowed_roles = $common_rules['user_roles'];
                    $user_roles = $user->roles;
                    return !empty(array_intersect($user_roles, $allowed_roles));
                }
                return false;
                
            case 'specific_users':
                if (!empty($common_rules['user_ids']) && $user) {
                    // Handle both array and comma-separated string
                    if (is_array($common_rules['user_ids'])) {
                        $allowed_users = array_map('intval', $common_rules['user_ids']);
                    } else {
                        $allowed_users = array_map('intval', array_map('trim', explode(',', $common_rules['user_ids'])));
                    }
                    return in_array($user->ID, $allowed_users);
                }
                return false;
                
            default:
                return true;
        }
    }

    /**
     * Check if product qualifies for the discount
     */
    public function is_qualifying_product($product_id, $common_rules)
    {
        // If no product condition set, allow all products
        if (empty($common_rules['product_condition'])) {
            return true;
        }
        
        switch ($common_rules['product_condition']) {
            case 'all_products':
            case 'all':
                return true;
                
            case 'specific_products':
            case 'products':
                // Support both old 'products' and new 'product_ids' field names
                $product_ids = $common_rules['product_ids'] ?? $common_rules['products'] ?? [];
                if (!empty($product_ids)) {
                    // Handle both array (from Select2) and comma-separated string
                    if (is_array($product_ids)) {
                        $allowed_products = array_map('intval', $product_ids);
                    } else {
                        $allowed_products = array_map('intval', array_map('trim', explode(',', $product_ids)));
                    }
                    return in_array($product_id, $allowed_products);
                }
                return false;
                
            case 'specific_categories':
            case 'categories':
                if (!empty($common_rules['product_categories'])) {
                    // Ensure it's an array
                    $allowed_categories = is_array($common_rules['product_categories']) 
                        ? $common_rules['product_categories'] 
                        : [$common_rules['product_categories']];
                    $allowed_categories = array_map('intval', $allowed_categories);
                    $product_categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
                    return !empty(array_intersect($product_categories, $allowed_categories));
                }
                return false;
                
            default:
                return true;
        }
    }

    /**
     * Check if cart has qualifying products
     */
    private function cart_has_qualifying_products($common_rules)
    {
        // If no product condition set, allow
        if (empty($common_rules['product_condition'])) {
            return true;
        }
        
        foreach (WC()->cart->get_cart() as $cart_item) {
            $product_id = $cart_item['product_id'];
            if ($this->is_qualifying_product($product_id, $common_rules)) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Check availability dates
     */
    private function check_availability($common_rules)
    {
        if (empty($common_rules['availability'])) {
            return true; // Always available if not set
        }
        
        $now = current_time('timestamp');
        
        switch ($common_rules['availability']) {
            case 'always':
                return true;
                
            case 'scheduled':
            case 'dates': // older rules
                $start_date = !empty($common_rules['start_date']) ? strtotime($common_rules['start_date']) : 0;
                $end_date = !empty($common_rules['end_date']) ? strtotime($common_rules['end_date'] . ' 23:59:59') : PHP_INT_MAX;
                
                return ($now >= $start_date && $now <= $end_date);
                
            default:
                return true;
        }
    }

    /**
     * Default banner message of a rule: "add X more" while its minimum order is not met, otherwise that the
     * cart qualifies.
     *
     * @param array $discount      Discount data
     * @param bool  $min_order_met Whether the minimum order value is met
     */
    private function get_default_cart_notice($discount, $min_order_met = true)
    {
        $discount_type = isset($discount['discount_sub_type']) ? $discount['discount_sub_type'] : '';
        $title = isset($discount['title']) ? $discount['title'] : 'discount';
        $common_rules = isset($discount['common_rules']) ? $discount['common_rules'] : [];
        $min_order_value = !empty($common_rules['min_order_value']) ? floatval($common_rules['min_order_value']) : 0;

        if (!$min_order_met && $min_order_value > 0) {
            $cart_total = WC()->cart ? WC()->cart->get_subtotal() : 0;
            /* translators: 1: amount still needed, 2: discount name */
            $text = sprintf(__('🛒 Add %1$s more to qualify for "%2$s" discount!', 'wisecampaign'), wc_price($min_order_value - $cart_total), $title);
        } elseif ($discount_type === 'simple') {
            /* translators: %s: discount name */
            $text = sprintf(__("✅ You're eligible for the '%s' discount!", 'wisecampaign'), $title);
        } else {
            $text = __('🎉 Special discount available for this order!', 'wisecampaign');
        }

        return (string) apply_filters('wisecampaign_discount_banner_text', $text, $discount, $min_order_met);
    }

    /**
     * Default badge text of a rule.
     */
    private function get_default_badge_text($discount)
    {
        $discount_type = isset($discount['discount_sub_type']) ? $discount['discount_sub_type'] : '';
        $text = $discount_type === 'simple' ? __('On Sale', 'wisecampaign') : __('Special Offer', 'wisecampaign');
        return (string) apply_filters('wisecampaign_discount_badge_text', $text, $discount);
    }

    /**
     * Replace placeholders in notice text
     */
    private function replace_placeholders($text, $discount, $cart_total, $min_order_value)
    {
        $discount_type = isset($discount['discount_sub_type']) ? $discount['discount_sub_type'] : '';
        
        // The value behind {discount_percent} and {discount_amount}
        $value = ['value' => 0, 'mode' => 'percentage'];
        if ($discount_type === 'simple') {
            $rules = isset($discount['rules']['simple']) ? $discount['rules']['simple'] : [];
            $value = ['value' => $rules['amount'] ?? 0, 'mode' => $rules['discount_mode'] ?? 'percentage'];
        }
        $value = apply_filters('wisecampaign_discount_placeholder_value', $value, $discount);
        $discount_value = is_array($value) && isset($value['value']) ? $value['value'] : 0;

        // Replace placeholders
        $text = str_replace('{discount_percent}', $discount_value, $text);
        $text = str_replace('{discount_amount}', wc_price($discount_value), $text);
        $text = str_replace('{min_order_value}', wc_price($min_order_value), $text);
        $text = str_replace('{discount_title}', isset($discount['title']) ? $discount['title'] : '', $text);
        
        // Calculate amount needed if minimum order value not met
        if ($min_order_value > 0 && $cart_total < $min_order_value) {
            $amount_needed = $min_order_value - $cart_total;
            $text = str_replace('{amount_needed}', wc_price($amount_needed), $text);
        } else {
            $text = str_replace('{amount_needed}', wc_price(0), $text);
        }
        
        return $text;
    }
}
