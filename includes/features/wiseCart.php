<?php

namespace WISECAMPAIGN\Features;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WISECAMPAIGN\Traits\SingletonTrait;

class WiseCart
{
    use SingletonTrait;

    private $settings_group = 'wisecart_settings_group';
    private $options_key = 'wisecart_options';
    private $options = [];
    private $goal_state = null; // see get_goal_state()
    private $drawer_checkout = null; // see is_drawer_checkout()

    public function __construct()
    {
        add_action('rest_api_init', [$this, 'register_rest_routes']);

        // Progress bar goals: other plugins (such as wiseCampaign Pro's Discount Manager) add theirs to this filter.
        add_filter('wisecart_progress_goals', [$this, 'add_free_shipping_goal'], 10, 2);
        add_action('wisecart_before_items', [$this, 'render_progress_bar'], 10);

        // Options load on init, before the storefront hooks below are registered.
        add_action('init', [$this, 'init_hooks']);
    }

    public function init_hooks()
    {
        $this->load_options();

        if ($this->get_option('wc_enable_wisecart') === 'yes') {
            add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
            add_action('wp_footer', [$this, 'render_cart_components']);
            add_filter('woocommerce_add_to_cart_fragments', [$this, 'update_cart_fragments']);
            add_filter('woocommerce_add_to_cart_redirect', [$this, 'direct_checkout_redirect'], 99);
            add_action('template_redirect', [$this, 'replace_default_pages']);
            add_action('wp_ajax_wisecart_apply_coupon', [$this, 'ajax_apply_coupon']);
            add_action('wp_ajax_nopriv_wisecart_apply_coupon', [$this, 'ajax_apply_coupon']);
            add_action('wp_ajax_wisecart_update_quantity', [$this, 'ajax_update_quantity']);
            add_action('wp_ajax_nopriv_wisecart_update_quantity', [$this, 'ajax_update_quantity']);

            add_action('wp_ajax_get_wisecart_content', [$this, 'ajax_get_cart_content']);
            add_action('wp_ajax_nopriv_get_wisecart_content', [$this, 'ajax_get_cart_content']);
            
            add_action('wp_ajax_wisecart_load_checkout', [$this, 'ajax_load_checkout_content']);
            add_action('wp_ajax_nopriv_wisecart_load_checkout', [$this, 'ajax_load_checkout_content']);
            
            add_action('woocommerce_thankyou', [$this, 'track_wisecart_order_success']);
            add_action('wp_ajax_wisecart_mark_success_viewed', [$this, 'ajax_mark_success_viewed']);
            add_action('wp_ajax_nopriv_wisecart_mark_success_viewed', [$this, 'ajax_mark_success_viewed']);
        }
    }

    private function load_options()
    {
        $defaults = $this->get_defaults();
        $saved_options = get_option($this->options_key, []);
        $this->options = wp_parse_args($saved_options, $defaults);
    }

    public function get_option($key)
    {
        return $this->options[$key] ?? null;
    }

    /**
     * Payment methods that work in the drawer's checkout: they need no script of their own. Card and
     * wallet gateways (Stripe, PayPal, bKash...) load their scripts on the checkout page only.
     */
    private function get_drawer_checkout_gateways()
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- wiseCart's own hook, used by wiseCampaign Pro.
        return (array) apply_filters('wisecart_drawer_checkout_gateways', ['cod', 'bacs', 'cheque']);
    }

    /**
     * Whether the checkout opens in the drawer: "Checkout page" is on and the store takes only payment
     * methods that work there. Otherwise shoppers check out on the checkout page as usual.
     */
    public function is_drawer_checkout()
    {
        if ($this->drawer_checkout !== null) {
            return $this->drawer_checkout;
        }
        $this->drawer_checkout = false;
        if ($this->get_option('wc_replace_checkout_page') !== 'yes' || !function_exists('WC') || !WC()->payment_gateways()) {
            return false;
        }
        $allowed = $this->get_drawer_checkout_gateways();
        foreach (array_keys(WC()->payment_gateways()->get_available_payment_gateways()) as $id) {
            if (!in_array($id, $allowed, true)) {
                return false;
            }
        }
        return $this->drawer_checkout = true;
    }

    /**
     * Titles of the enabled payment methods that keep the checkout on its own page (for the admin app).
     */
    private function get_checkout_page_gateways()
    {
        if (!function_exists('WC') || !WC()->payment_gateways()) {
            return [];
        }
        $allowed = $this->get_drawer_checkout_gateways();
        $titles = [];
        foreach (WC()->payment_gateways()->payment_gateways() as $id => $gateway) {
            if ($gateway->enabled === 'yes' && !in_array($id, $allowed, true)) {
                $titles[] = wp_strip_all_tags($gateway->get_method_title() ?: $gateway->get_title());
            }
        }
        return $titles;
    }

    /**
     * Default value of every wiseCart setting. Toggles are stored as "yes" / "no".
     */
    private function get_defaults()
    {
        return [
            'wc_enable_wisecart'         => 'no',
            'wc_auto_open_cart'          => 'yes',
            'wc_direct_checkout'         => 'no',
            'wc_show_product_images'     => 'yes',
            'wc_show_product_prices'     => 'yes',
            'wc_show_quantity_pickers'   => 'yes',
            'wc_show_delete_buttons'     => 'yes',
            'wc_show_coupons'            => 'yes',
            'wc_show_order_subtotal'     => 'yes',
            'wc_show_keep_shopping'      => 'yes',
            'wc_show_progress_bar'       => 'yes',
            'wc_show_suggestions'        => 'yes',
            'wc_show_discounts'          => 'yes',
            // Second line under the progress message; {threshold} and {amount} become prices. Empty hides it.
            'wc_free_shipping_note'      => 'Free delivery on every order over {threshold}',
            'wc_goals_done_note'         => 'Enjoy your savings on this order',
            'wc_icon_position'           => 'bottom_right',
            'wc_button_style'            => 'icon_only',
            'wc_button_design'           => 'classic',
            'wc_button_animation'        => 'none',
            'wc_button_text'             => 'Cart',
            'wc_replace_cart_page'       => 'yes',
            'wc_replace_checkout_page'   => 'yes',
            'wc_button_background'       => '#1d1d1d',
            'wc_icon_color'              => '#ffffff',
            'wc_count_background'        => '#d63638',
            'wc_count_text_color'        => '#ffffff',
            'wc_border_radius'           => '50',
            'wc_checkout_btn_background' => '#28a745',
            'wc_checkout_text_color'     => '#ffffff',
            'wc_continue_btn_background' => '#e9ecef',
            'wc_continue_btn_text_color' => '#343a40',
            'wc_success_message_enable'  => 'yes',
            'wc_success_message_title'   => 'Order Placed Successfully!',
            'wc_success_message_text'    => 'Thank you for your order! We have received it and will process it shortly.',
            'wc_success_redirect_delay'  => '10',
        ];
    }

    /**
     * =================================================================
     * ADMIN APP (React module: modules/wise-cart)
     * =================================================================
     */

    public function register_rest_routes()
    {
        $permission = function () {
            return current_user_can('manage_options');
        };

        register_rest_route('wisecampaign/v1', '/wisecart', [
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

        register_rest_route('wisecampaign/v1', '/wisecart/status', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rest_set_status'],
            'permission_callback' => $permission,
        ]);
    }

    /**
     * Settings plus a sample cart for the live preview.
     */
    public function rest_get_settings()
    {
        $css_path = WISECAMPAIGN_DIR_PATH . 'includes/css/wisecart.css';

        $response = rest_ensure_response([
            'settings'       => $this->get_saved_settings(),
            'defaults'       => $this->get_defaults(),
            'sample'         => $this->get_preview_cart(),
            'goals'          => $this->get_progress_goals(null),
            'currency'       => [
                'symbol'      => html_entity_decode(get_woocommerce_currency_symbol()),
                'position'    => get_option('woocommerce_currency_pos', 'left'),
                'decimals'    => wc_get_price_decimals(),
                'decimalSep'  => wc_get_price_decimal_separator(),
                'thousandSep' => wc_get_price_thousand_separator(),
            ],
            'couponsEnabled' => function_exists('wc_coupons_enabled') && wc_coupons_enabled(),
            // With any of these on, shoppers check out on the checkout page (see is_drawer_checkout())
            'checkoutPageGateways' => $this->get_checkout_page_gateways(),
            // The preview loads the storefront stylesheet, so it always matches the live cart.
            'cssUrl'         => WISECAMPAIGN_DIR_URL . 'includes/css/wisecart.css?ver=' . (file_exists($css_path) ? filemtime($css_path) : '1'),
        ]);
        // Some hosts cache REST responses; settings must always be fresh.
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    public function rest_save_settings(\WP_REST_Request $request)
    {
        $settings = $this->sanitize_settings($request->get_json_params());
        // On/off has its own endpoint, so saving the form never flips it.
        $settings['wc_enable_wisecart'] = $this->get_saved_settings()['wc_enable_wisecart'];
        update_option($this->options_key, $settings);

        return rest_ensure_response(['success' => true, 'settings' => $this->get_saved_settings()]);
    }

    public function rest_set_status(\WP_REST_Request $request)
    {
        $settings = $this->get_saved_settings();
        $settings['wc_enable_wisecart'] = filter_var($request->get_param('enabled'), FILTER_VALIDATE_BOOLEAN) ? 'yes' : 'no';
        update_option($this->options_key, $settings);

        return rest_ensure_response(['success' => true, 'enabled' => $settings['wc_enable_wisecart']]);
    }

    private function get_saved_settings()
    {
        $saved = get_option($this->options_key, []);
        return wp_parse_args(is_array($saved) ? $saved : [], $this->get_defaults());
    }

    /**
     * Sanitizes a full settings payload; unknown or invalid values fall back to the defaults.
     */
    private function sanitize_settings($input)
    {
        $input = is_array($input) ? $input : [];
        $defaults = $this->get_defaults();

        // Reads a scalar field as a string; anything else (arrays, objects) counts as missing.
        $str = function ($key) use ($input, $defaults) {
            return isset($input[$key]) && is_scalar($input[$key]) ? (string) $input[$key] : (string) $defaults[$key];
        };
        $toggle = function ($key) use ($str) {
            $value = $str($key);
            return ($value === 'yes' || filter_var($value, FILTER_VALIDATE_BOOLEAN)) ? 'yes' : 'no';
        };
        $enum = function ($key, $allowed) use ($str, $defaults) {
            $value = $str($key);
            return in_array($value, $allowed, true) ? $value : $defaults[$key];
        };
        $color = function ($key) use ($str, $defaults) {
            return sanitize_hex_color($str($key)) ?: $defaults[$key];
        };
        $int = function ($key, $min, $max) use ($str) {
            return (string) max($min, min($max, absint($str($key))));
        };
        $text = function ($key) use ($str, $defaults) {
            $value = sanitize_text_field($str($key));
            return $value !== '' ? $value : $defaults[$key];
        };

        $settings = [];
        foreach ($defaults as $key => $default) {
            if ($default === 'yes' || $default === 'no') {
                $settings[$key] = $toggle($key);
            }
        }

        return array_merge($settings, [
            'wc_icon_position'           => $enum('wc_icon_position', ['bottom_right', 'bottom_left', 'middle_right', 'middle_left', 'top_right', 'top_left', 'hidden']),
            'wc_button_style'            => $enum('wc_button_style', ['icon_only', 'text_only', 'icon_and_text']),
            'wc_button_design'           => $enum('wc_button_design', ['classic', 'soft', 'gradient', 'glass', 'outline', 'ring']),
            'wc_button_animation'        => $enum('wc_button_animation', ['none', 'pop', 'pulse', 'wiggle', 'float', 'glow']),
            'wc_button_text'             => $text('wc_button_text'),
            'wc_button_background'       => $color('wc_button_background'),
            'wc_icon_color'              => $color('wc_icon_color'),
            'wc_count_background'        => $color('wc_count_background'),
            'wc_count_text_color'        => $color('wc_count_text_color'),
            'wc_border_radius'           => $int('wc_border_radius', 0, 100),
            'wc_checkout_btn_background' => $color('wc_checkout_btn_background'),
            'wc_checkout_text_color'     => $color('wc_checkout_text_color'),
            'wc_continue_btn_background' => $color('wc_continue_btn_background'),
            'wc_continue_btn_text_color' => $color('wc_continue_btn_text_color'),
            'wc_free_shipping_note'      => sanitize_text_field($str('wc_free_shipping_note')),
            'wc_goals_done_note'         => sanitize_text_field($str('wc_goals_done_note')),
            'wc_success_message_title'   => $text('wc_success_message_title'),
            'wc_success_message_text'    => sanitize_textarea_field($str('wc_success_message_text')),
            'wc_success_redirect_delay'  => $int('wc_success_redirect_delay', 1, 120),
        ]);
    }

    /**
     * A few of the store's products as cart lines, so the preview looks like the real cart.
     */
    private function get_preview_cart()
    {
        $placeholder = function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src('thumbnail') : '';
        $quantities = [1, 2, 1];
        $lines = [];
        $suggestions = [];

        // The newest three products fill the cart; the next three are the suggestions under it
        foreach (wc_get_products(['limit' => 6, 'status' => 'publish', 'orderby' => 'date', 'order' => 'DESC']) as $index => $product) {
            $row = [
                'name'  => $product->get_name(),
                'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: $placeholder,
                'price' => (float) $product->get_price(),
            ];
            if ($index < 3) {
                $lines[] = $row + ['qty' => $quantities[$index]];
            } else {
                $suggestions[] = ['name' => $row['name'], 'image' => $row['image'], 'priceHtml' => wc_price($row['price'])];
            }
        }

        // Demo lines until the store has products
        if (empty($lines)) {
            foreach ([['Wireless Headphones', 79], ['Leather Wallet', 25], ['Water Bottle', 15]] as $index => $demo) {
                $lines[] = ['name' => $demo[0], 'image' => $placeholder, 'price' => (float) $demo[1], 'qty' => $quantities[$index]];
            }
        }
        if (empty($suggestions)) {
            foreach ([['Travel Mug', 22], ['Phone Stand', 18], ['Canvas Tote', 30]] as $demo) {
                $suggestions[] = ['name' => $demo[0], 'image' => $placeholder, 'priceHtml' => wc_price($demo[1])];
            }
        }

        $subtotal = 0;
        $count = 0;
        foreach ($lines as &$line) {
            $subtotal += $line['price'] * $line['qty'];
            $count += $line['qty'];
            $line['priceHtml'] = wc_price($line['price']);
            $line['lineHtml'] = wc_price($line['price'] * $line['qty']);
            unset($line['price']);
        }
        unset($line);

        return [
            'items'        => $lines,
            'suggestions'  => $suggestions,
            'subtotal'     => $subtotal,
            'subtotalHtml' => wc_price($subtotal),
            'count'        => $count,
        ];
    }

    /**
     * =================================================================
     * PROGRESS BAR & SAVINGS
     * =================================================================
     */

    /**
     * The free shipping method that applies to this cart, when it unlocks at a minimum amount.
     * Without a cart (admin preview) the store's own address decides the shipping zone.
     */
    private function get_free_shipping_method($cart)
    {
        if (!class_exists('WC_Shipping_Zones') || !wc_shipping_enabled()) {
            return null;
        }

        if ($cart && $cart->needs_shipping()) {
            $packages = $cart->get_shipping_packages();
            $package = reset($packages);
        } else {
            $package = ['destination' => [
                'country'  => WC()->countries->get_base_country(),
                'state'    => WC()->countries->get_base_state(),
                'postcode' => WC()->countries->get_base_postcode(),
            ]];
        }
        if (empty($package)) {
            return null;
        }

        $zone = \WC_Shipping_Zones::get_zone_matching_package($package);
        foreach ($zone->get_shipping_methods(true) as $method) {
            if ($method->id === 'free_shipping' && in_array($method->requires, ['min_amount', 'either'], true) && (float) $method->min_amount > 0) {
                return $method;
            }
        }
        return null;
    }

    public function add_free_shipping_goal($goals, $cart)
    {
        $method = $this->get_free_shipping_method($cart);
        if (!$method) {
            return $goals;
        }

        $goal = [
            'id'        => 'free_shipping',
            'label'     => __('free delivery', 'wisecampaign'),
            'threshold' => (float) $method->min_amount,
            'icon'      => 'truck',
            'note'      => (string) $this->get_option('wc_free_shipping_note'),
        ];
        // Same amount WooCommerce compares with the minimum: subtotal, after coupons unless the method ignores them.
        if ($cart) {
            $current = (float) $cart->get_displayed_subtotal();
            if ($method->ignore_discounts !== 'yes') {
                $current -= (float) $cart->get_discount_total();
                if ($cart->display_prices_including_tax()) {
                    $current -= (float) $cart->get_discount_tax();
                }
            }
            $goal['current'] = $current;
        }
        $goals[] = $goal;
        return $goals;
    }

    /**
     * All progress bar goals, cheapest first. Each goal: id, label (lowercase, it is read inside a
     * sentence: "Add $20 for free delivery"), threshold, icon (truck|gift|tag) and optionally
     * current, the cart amount that goal is measured against, and note, a second line that may use
     * {threshold} and {amount}.
     */
    private function get_progress_goals($cart)
    {
        $goals = [];
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- wiseCart's own hook, used by wiseCampaign Pro.
        foreach ((array) apply_filters('wisecart_progress_goals', [], $cart) as $goal) {
            if (!is_array($goal) || empty($goal['id']) || empty($goal['label']) || (float) ($goal['threshold'] ?? 0) <= 0) {
                continue;
            }
            $goals[$goal['id']] = [
                'id'        => (string) $goal['id'],
                'label'     => wp_strip_all_tags((string) $goal['label']),
                'threshold' => (float) $goal['threshold'],
                'icon'      => in_array($goal['icon'] ?? '', ['truck', 'gift', 'tag'], true) ? $goal['icon'] : 'gift',
                'current'   => isset($goal['current']) ? (float) $goal['current'] : null,
                'note'      => isset($goal['note']) ? sanitize_text_field((string) $goal['note']) : '',
            ];
        }
        $goals = array_values($goals);
        usort($goals, function ($a, $b) {
            return $a['threshold'] <=> $b['threshold'];
        });
        return $goals;
    }

    /**
     * The goals of this cart with what each still needs, worked out once per drawer render:
     * the progress bar, the suggestions and the delivery line all read it.
     *
     * @return array{goals: array, next: ?array, subtotal: float, max: float}
     */
    private function get_goal_state($cart)
    {
        if ($this->goal_state !== null) {
            return $this->goal_state;
        }

        $goals = $this->get_progress_goals($cart);
        $subtotal = (float) $cart->get_displayed_subtotal();
        $next = null;
        foreach ($goals as $i => $goal) {
            $current = $goal['current'] ?? $subtotal;
            $goals[$i]['current'] = $current;
            $goals[$i]['reached'] = $current >= $goal['threshold'];
            if (!$goals[$i]['reached'] && !$next) {
                $next = $goals[$i] + ['remaining' => $goal['threshold'] - $current];
            }
        }

        return $this->goal_state = [
            'goals'    => $goals,
            'next'     => $next,
            'subtotal' => $subtotal,
            'max'      => $goals ? end($goals)['threshold'] : 0,
        ];
    }

    /**
     * A price as plain text, for places that are not HTML (notes, titles, labels).
     */
    private static function plain_price($amount)
    {
        return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Small line icons for the progress message, from the Lucide set.
     */
    private static function goal_icon($name)
    {
        $paths = [
            'truck' => '<path d="M10 17h4V5H2v12h3"/><path d="M14 8h4l4 4v5h-2"/><circle cx="7.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
            'tag'   => '<path d="M19 5 5 19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
            'gift'  => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
            'check' => '<path d="M20 6 9 17l-5-5"/>',
        ];
        return '<svg class="wisecart-goal-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['gift']) . '</svg>';
    }

    /**
     * One line saying what the next reward needs, an optional second line, a thin bar with a dot per
     * reward and one quiet line listing the others.
     */
    public function render_progress_bar($cart)
    {
        if ($this->get_option('wc_show_progress_bar') !== 'yes' || !$cart) {
            return;
        }
        $state = $this->get_goal_state($cart);
        $goals = $state['goals'];
        if (empty($goals)) {
            return;
        }
        $next = $state['next'];
        $max = $state['max'];

        if ($next) {
            $icon = $next['icon'];
            /* translators: 1: amount still needed, 2: reward, for example "free delivery" */
            $message = sprintf(esc_html__('Add %1$s for %2$s', 'wisecampaign'), wc_price($next['remaining']), esc_html($next['label']));
            $amount = wc_price($next['current']) . ' / ' . wc_price($next['threshold']);
            $note = strtr($next['note'], ['{threshold}' => self::plain_price($next['threshold']), '{amount}' => self::plain_price($next['remaining'])]);
        } else {
            $icon = 'check';
            $message = count($goals) > 1
                ? esc_html__('All rewards unlocked', 'wisecampaign')
                /* translators: %s: reward, for example "Free delivery" */
                : esc_html(sprintf(__('%s unlocked', 'wisecampaign'), ucfirst($goals[0]['label'])));
            $amount = '';
            $note = (string) $this->get_option('wc_goals_done_note');
        }

        // The other rewards: those reached with a tick, the ones after the next with their amount
        $steps = [];
        if (count($goals) > 1) {
            $then = true;
            foreach ($goals as $goal) {
                if ($goal['reached']) {
                    $steps[] = '<span class="is-reached">✓ ' . esc_html(ucfirst($goal['label'])) . '</span>';
                } elseif ($next && $goal['id'] !== $next['id']) {
                    $text = $then
                        /* translators: 1: reward, 2: cart amount that unlocks it */
                        ? sprintf(__('Then %1$s at %2$s', 'wisecampaign'), $goal['label'], self::plain_price($goal['threshold']))
                        /* translators: 1: reward, 2: cart amount that unlocks it */
                        : sprintf(__('%1$s at %2$s', 'wisecampaign'), ucfirst($goal['label']), self::plain_price($goal['threshold']));
                    $steps[] = '<span>' . esc_html($text) . '</span>';
                    $then = false;
                }
            }
        }
        ?>
        <div class="wisecart-goal<?php echo $next ? '' : ' is-complete'; ?>">
            <div class="wisecart-goal-head">
                <?php echo self::goal_icon($icon); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG markup ?>
                <span class="wisecart-goal-text"><?php echo wp_kses_post($message); ?></span>
                <?php if ($amount !== '') : ?>
                    <span class="wisecart-goal-amount"><?php echo wp_kses_post($amount); ?></span>
                <?php endif; ?>
            </div>
            <?php if ($note !== '') : ?>
                <p class="wisecart-goal-note"><?php echo esc_html($note); ?></p>
            <?php endif; ?>
            <div class="wisecart-goal-track" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo esc_attr($max); ?>" aria-valuenow="<?php echo esc_attr(min($max, $state['subtotal'])); ?>">
                <span class="wisecart-goal-fill" style="width: <?php echo esc_attr(min(100, round($state['subtotal'] / $max * 100, 2))); ?>%;"></span>
                <?php foreach ($goals as $goal) : ?>
                    <span class="wisecart-goal-dot<?php echo $goal['reached'] ? ' is-reached' : ''; ?>" style="left: <?php echo esc_attr(round($goal['threshold'] / $max * 100, 2)); ?>%;" title="<?php echo esc_attr(ucfirst($goal['label'])); ?>"></span>
                <?php endforeach; ?>
            </div>
            <?php if ($steps) : ?>
                <div class="wisecart-goal-steps"><?php echo implode('', $steps); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above ?></div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Products that unlock the next reward in one add: the cheapest in-stock simple products that
     * cost at least what is still missing, and are not in the cart yet.
     *
     * @return \WC_Product[]
     */
    private function get_suggestions($cart, $min_price, $limit = 6)
    {
        global $wpdb;

        $in_cart = [];
        foreach ($cart->get_cart() as $item) {
            $in_cart[(int) $item['product_id']] = true;
        }

        // The lookup table holds prices as entered; displayed prices may add tax, so the exact check runs below
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT l.product_id FROM {$wpdb->wc_product_meta_lookup} l
             INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
             WHERE p.post_type = 'product' AND p.post_status = 'publish' AND l.stock_status = 'instock' AND l.max_price >= %f
             ORDER BY l.min_price ASC LIMIT 60",
            $min_price / 1.5
        ));

        $products = [];
        foreach ($ids as $id) {
            if (isset($in_cart[(int) $id])) {
                continue;
            }
            $product = wc_get_product($id);
            if (!$product || !$product->is_type('simple') || !$product->is_purchasable() || !$product->is_in_stock() || !$product->is_visible()) {
                continue;
            }
            if ((float) wc_get_price_to_display($product) < $min_price) {
                continue;
            }
            $products[] = $product;
            if (count($products) >= $limit) {
                break;
            }
        }
        return $products;
    }

    /**
     * A short row of products under the items, each enough on its own to unlock the next reward.
     */
    public function render_suggestions($cart)
    {
        if ($this->get_option('wc_show_suggestions') !== 'yes' || $this->get_option('wc_show_progress_bar') !== 'yes') {
            return;
        }
        $next = $this->get_goal_state($cart)['next'];
        if (!$next) {
            return;
        }
        $products = $this->get_suggestions($cart, $next['remaining']);
        if (!$products) {
            return;
        }
        ?>
        <div class="wisecart-suggestions">
            <p class="wisecart-suggestions-title">
                <?php
                /* translators: %s: reward, for example "free delivery" */
                echo esc_html(sprintf(__('Add one for %s', 'wisecampaign'), $next['label']));
                ?>
            </p>
            <div class="wisecart-suggestions-row">
                <?php foreach ($products as $product) : ?>
                    <div class="wisecart-suggestion">
                        <a class="wisecart-suggestion-image" href="<?php echo esc_url($product->get_permalink()); ?>"><?php echo $product->get_image('thumbnail'); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
                        <div class="wisecart-suggestion-info">
                            <a class="wisecart-suggestion-name" href="<?php echo esc_url($product->get_permalink()); ?>"><?php echo esc_html($product->get_name()); ?></a>
                            <span class="wisecart-suggestion-price"><?php echo wp_kses_post(wc_price(wc_get_price_to_display($product))); ?></span>
                        </div>
                        <button type="button" class="wisecart-suggestion-add" data-product_id="<?php echo esc_attr($product->get_id()); ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: product name */ __('Add %s to your cart', 'wisecampaign'), $product->get_name())); ?>">+</button>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * True when this order already ships free: WooCommerce's free shipping minimum is reached, or
     * another plugin (such as a wiseCampaign Pro bulk tier) gives free delivery.
     */
    private function has_free_delivery($cart)
    {
        if (!$cart->needs_shipping()) {
            return false;
        }
        $free = false;
        foreach ($this->get_goal_state($cart)['goals'] as $goal) {
            if ($goal['id'] === 'free_shipping' && $goal['reached']) {
                $free = true;
            }
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- wiseCart's own hook, used by wiseCampaign Pro.
        return (bool) apply_filters('wisecart_free_delivery', $free, $cart);
    }

    /**
     * What the cart saves: lower item prices (sales and price rules), coupons and discount fees.
     */
    private function get_savings($cart)
    {
        $incl_tax = $cart->display_prices_including_tax();
        $savings = 0;

        foreach ($cart->get_cart() as $item) {
            $product = $item['data'] ?? null;
            if (!$product || $item['quantity'] <= 0) {
                continue;
            }
            $regular = (float) $product->get_regular_price();
            if ($regular > (float) $product->get_price()) {
                $savings += wc_get_price_to_display($product, ['price' => $regular, 'qty' => $item['quantity']])
                    - wc_get_price_to_display($product, ['qty' => $item['quantity']]);
            }
        }
        foreach (array_keys($cart->get_coupons()) as $code) {
            $savings += (float) $cart->get_coupon_discount_amount($code, !$incl_tax);
        }
        foreach ($cart->get_fees() as $fee) {
            $amount = $incl_tax ? (float) $fee->total + (float) $fee->tax : (float) $fee->total;
            if ($amount < 0) {
                $savings -= $amount;
            }
        }
        return max(0, $savings);
    }

    /**
     * Subtotal, then coupon and fee lines (Discount Manager adds its discounts as negative fees),
     * free delivery when the order has it, and the total when it differs from the subtotal.
     */
    public function render_totals($cart)
    {
        $show_subtotal = $this->get_option('wc_show_order_subtotal') === 'yes';
        $show_discounts = $this->get_option('wc_show_discounts') === 'yes';
        $adjusted = $show_discounts && (!empty($cart->get_coupons()) || !empty($cart->get_fees()));
        $free_delivery = $this->has_free_delivery($cart);
        $incl_tax = $cart->display_prices_including_tax();

        if (!$show_subtotal && !$adjusted && !$free_delivery) {
            return;
        }
        ?>
        <div class="wisecart-totals-list">
            <?php if ($show_subtotal) : ?>
                <div class="wisecart-line<?php echo $adjusted ? '' : ' is-total'; ?>">
                    <span><?php esc_html_e('Subtotal', 'wisecampaign'); ?></span>
                    <span><?php wc_cart_totals_subtotal_html(); ?></span>
                </div>
            <?php endif; ?>
            <?php if ($adjusted) : ?>
                <?php foreach ($cart->get_coupons() as $coupon) : ?>
                    <div class="wisecart-line is-saving">
                        <span><?php wc_cart_totals_coupon_label($coupon); ?></span>
                        <span><?php wc_cart_totals_coupon_html($coupon); ?></span>
                    </div>
                <?php endforeach; ?>
                <?php foreach ($cart->get_fees() as $fee) :
                    $amount = $incl_tax ? (float) $fee->total + (float) $fee->tax : (float) $fee->total;
                    ?>
                    <div class="wisecart-line<?php echo $amount < 0 ? ' is-saving' : ''; ?>">
                        <span><?php echo esc_html($fee->name); ?></span>
                        <span><?php wc_cart_totals_fee_html($fee); ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($free_delivery) : ?>
                <div class="wisecart-line is-saving">
                    <span><?php esc_html_e('Delivery', 'wisecampaign'); ?></span>
                    <span><?php esc_html_e('Free', 'wisecampaign'); ?></span>
                </div>
            <?php endif; ?>
            <?php if ($adjusted) :
                // Total before shipping: items after coupons, plus fees.
                $total = (float) $cart->get_cart_contents_total() + (float) $cart->get_fee_total();
                if ($incl_tax) {
                    $total += (float) $cart->get_cart_contents_tax() + (float) $cart->get_fee_tax();
                }
                ?>
                <div class="wisecart-line is-total">
                    <span><?php esc_html_e('Total', 'wisecampaign'); ?></span>
                    <span><?php echo wp_kses_post(wc_price(max(0, $total))); ?></span>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * One quiet line under the checkout button: what the order saves, or that shipping comes later.
     */
    public function render_savings($cart)
    {
        $savings = $this->get_option('wc_show_discounts') === 'yes' ? $this->get_savings($cart) : 0;
        if ($savings > 0) {
            /* translators: %s: amount saved */
            echo '<p class="wisecart-savings">' . sprintf(esc_html__('You save %s on this order', 'wisecampaign'), wp_kses_post(wc_price($savings))) . '</p>';
        } elseif ($cart->needs_shipping() && !$this->has_free_delivery($cart)) {
            echo '<p class="wisecart-shipping-note">' . esc_html__('Shipping is calculated at checkout.', 'wisecampaign') . '</p>';
        }
    }

    /**
     * The button and drawer colors from the settings, as CSS variables for includes/css/wisecart.css.
     */
    private function get_dynamic_styles()
    {
        // A color (hex, rgb(), hsl(), a name), or nothing
        $color = function ($key) {
            $value = trim((string) $this->get_option($key));
            return preg_match('/^[#a-zA-Z0-9(),.%\s-]{1,64}$/', $value) ? $value : 'initial';
        };

        return ':root {'
            . '--wc-button-bg: ' . $color('wc_button_background') . ';'
            . '--wc-icon-color: ' . $color('wc_icon_color') . ';'
            . '--wc-button-radius: ' . absint($this->get_option('wc_border_radius')) . 'px;'
            . '--wc-count-bg: ' . $color('wc_count_background') . ';'
            . '--wc-count-text: ' . $color('wc_count_text_color') . ';'
            . '--wc-checkout-bg: ' . $color('wc_checkout_btn_background') . ';'
            . '--wc-checkout-text: ' . $color('wc_checkout_text_color') . ';'
            . '--wc-continue-bg: ' . $color('wc_continue_btn_background') . ';'
            . '--wc-continue-text: ' . $color('wc_continue_btn_text_color') . ';'
            . '}';
    }

    public function enqueue_frontend_assets()
    {
        if ( ! function_exists( 'WC' ) || is_admin() ) {
            return;
        }

        $version = '3.7.0';
        wp_enqueue_style( 'wisecampaign-wisecart', WISECAMPAIGN_DIR_URL . 'includes/css/wisecart.css', [], $version );
        wp_add_inline_style( 'wisecampaign-wisecart', $this->get_dynamic_styles() );
        wp_enqueue_script( 'wisecampaign-wisecart', WISECAMPAIGN_DIR_URL . 'includes/js/wisecart.js', [ 'jquery', 'wc-cart-fragments' ], $version, true );

        // On the checkout page itself the drawer links to that page
        $drawer_checkout = $this->is_drawer_checkout() && ! is_checkout();
        if ( $drawer_checkout ) {
            // WooCommerce's checkout script, its settings and the scripts it needs. The script binds to the
            // checkout form it finds when it runs, so wisecart.js runs it once its form is in the drawer.
            wp_enqueue_script( 'wc-checkout' );
            add_filter( 'script_loader_tag', [ $this, 'defer_checkout_script' ], 10, 2 );
        }

        $script_data = [
            'ajax_url'           => admin_url( 'admin-ajax.php' ),
            'nonce'              => wp_create_nonce( 'wisecart_nonce' ),
            'apply_coupon_nonce' => wp_create_nonce( 'wisecart-apply-coupon' ),
            'update_cart_nonce'  => wp_create_nonce( 'wisecart-update-cart' ),
            'autoOpen'           => ( 'yes' === $this->get_option( 'wc_auto_open_cart' ) ),
            'replaceCheckout'    => $drawer_checkout,
            'loadCheckoutNonce'  => wp_create_nonce( 'wisecart-load-checkout' ),
            'successViewedNonce' => wp_create_nonce( 'wisecart-success-viewed' ),
            'checkoutUrl'        => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '/checkout',
            // The checkout page without the redirect to the drawer, for when the drawer can't show the checkout
            'checkoutPageUrl'    => add_query_arg( 'wisecart-page', '1', function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '/checkout' ),
            'addToCartUrl'       => class_exists( 'WC_AJAX' ) ? \WC_AJAX::get_endpoint( 'add_to_cart' ) : '',
            'successSettings'    => [
                'enabled'       => ( 'yes' === $this->get_option( 'wc_success_message_enable' ) ),
                'title'         => $this->get_option( 'wc_success_message_title' ),
                'message'       => $this->get_option( 'wc_success_message_text' ),
                'redirectDelay' => max( 1, (int) $this->get_option( 'wc_success_redirect_delay' ) ),
            ],
        ];
        wp_localize_script( 'wisecampaign-wisecart', 'wiseCartData', $script_data );
    }

    /**
     * Prints WooCommerce's checkout script so it does not run on page load: its address stays in
     * data-wisecart-src and wisecart.js loads it when the drawer shows the checkout form.
     */
    public function defer_checkout_script( $tag, $handle )
    {
        if ( 'wc-checkout' !== $handle ) {
            return $tag;
        }
        return preg_replace_callback(
            '#<script\b([^>]*\bid=["\']wc-checkout-js["\'][^>]*)>#',
            function ( $m ) {
                $attrs = preg_replace( '#\stype=("[^"]*"|\'[^\']*\')#', '', $m[1] );
                $attrs = preg_replace( '#\ssrc=#', ' data-wisecart-src=', $attrs, 1 );
                return '<script type="text/plain"' . $attrs . '>';
            },
            $tag,
            1
        );
    }

    public function render_cart_components()
    {
        // "hidden" hides only the floating button: the drawer still opens after Add to Cart and from
        // the theme's cart links (wisecart.js), so it is always printed
        if ($this->get_option('wc_icon_position') !== 'hidden') {
            $this->render_cart_trigger();
        }
        echo '<div id="wisecart-container" class="wisecart-container">';
        $this->render_cart_content();
        echo '</div>';
        echo '<div class="wisecart-overlay"></div>';
    }

    private function render_cart_trigger()
    {
        $item_count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
        $count_visibility_class = $item_count > 0 ? '' : ' wisecart-count-hidden';
        $position_class = 'wisecart-trigger--' . str_replace('_', '-', $this->get_option('wc_icon_position'));
        $style = $this->get_option('wc_button_style');
        $style_class = 'wisecart-trigger--' . $style;
        // Look and motion of the button; idle animations run only while the cart has items (has-items)
        $look_class = 'wisecart-trigger--design-' . $this->get_option('wc_button_design') . ' wisecart-trigger--anim-' . $this->get_option('wc_button_animation') . ($item_count > 0 ? ' has-items' : '');
        echo '<button class="wisecart-trigger ' . esc_attr($position_class) . ' ' . esc_attr($style_class) . ' ' . esc_attr($look_class) . '" aria-label="' . esc_attr__('Open Cart', 'wisecampaign') . '">';
        // "icon_and_text" shows both, "text_only" the text, anything else the icon
        if ($style !== 'text_only') {
            echo '<svg class="wisecart-trigger-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>';
        }
        if ($style === 'icon_and_text' || $style === 'text_only') {
            echo '<span class="wisecart-trigger-text">' . esc_html($this->get_option('wc_button_text')) . '</span>';
        }
        echo '<span class="wisecart-trigger-count' . esc_attr($count_visibility_class) . '">' . esc_html($item_count) . '</span></button>';
    }

    public function get_cart_content_html()
    {
        ob_start();
        $this->render_cart_content();
        return ob_get_clean();
    }

    /**
     * Prints the drawer content (includes/features/templates/wise-cart-content.php).
     */
    public function render_cart_content()
    {
        // Discounts added as fees (for example by Discount Manager) only exist after the totals are calculated.
        if (WC()->cart && !WC()->cart->is_empty() && !did_action('woocommerce_after_calculate_totals')) {
            WC()->cart->calculate_totals();
        }
        // Goals are worked out again for every render: the cart may have changed since the last one
        $this->goal_state = null;

        $template_path = WISECAMPAIGN_DIR_PATH . 'includes/features/templates/wise-cart-content.php';
        if (file_exists($template_path)) {
            include($template_path);
        }
    }

    public function update_cart_fragments($fragments)
    {
        $item_count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
        $count_visibility_class = $item_count > 0 ? '' : ' wisecart-count-hidden';
        // Only the cart: the drawer's checkout form stays, WooCommerce's checkout script is bound to it
        $fragments['div#wisecart-container > div.wisecart-inner'] = $this->get_cart_content_html();
        $fragments['span.wisecart-trigger-count'] = '<span class="wisecart-trigger-count' . esc_attr($count_visibility_class) . '">' . esc_html($item_count) . '</span>';
        return $fragments;
    }

    public function direct_checkout_redirect($url)
    {
        if ($this->get_option('wc_direct_checkout') === 'yes' && !is_cart() && !is_checkout())
            return wc_get_checkout_url();
        return $url;
    }

    public function replace_default_pages()
    {
        // Order received, Pay for order and other checkout endpoints stay pages; so does the checkout
        // page when the drawer sends shoppers there (?wisecart-page=1)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks that the flag is present; nothing is saved.
        if ((function_exists('is_wc_endpoint_url') && is_wc_endpoint_url()) || isset($_GET['wisecart-page'])) {
            return;
        }

        if (($this->get_option('wc_replace_cart_page') === 'yes' && is_cart()) || (is_checkout() && $this->is_drawer_checkout())) {
            // wisecart.js opens the drawer on the shop page, on its checkout form when the shopper was headed to checkout
            wp_safe_redirect(add_query_arg('open-wisecart', is_checkout() ? 'checkout' : 'cart', wc_get_page_permalink('shop')));
            exit();
        }
    }
    
    public function ajax_load_checkout_content()
    {
        check_ajax_referer( 'wisecart-load-checkout', 'nonce' );

        if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
            wp_send_json_error( [ 'html' => '<div class="woocommerce-error" style="margin:1.5rem;">' . esc_html__( 'WooCommerce is not available.', 'wisecampaign' ) . '</div>' ] );
        }

        if ( WC()->cart->is_empty() ) {
            $error_html  = '<div class="wisecart-empty" style="padding:1.5rem;">';
            $error_html .= '<svg class="wisecart-empty-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1">';
            $error_html .= '<circle cx="9" cy="21" r="1" /><circle cx="20" cy="21" r="1" />';
            $error_html .= '<path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" />';
            $error_html .= '</svg>';
            $error_html .= '<h3>' . esc_html__( 'Your cart is empty', 'wisecampaign' ) . '</h3>';
            $error_html .= '<p>' . esc_html__( 'Please add some products to your cart before checking out.', 'wisecampaign' ) . '</p>';
            $error_html .= '</div>';
            wp_send_json_error( [ 'html' => $error_html ] );
        }

        try {
            if ( ! did_action( 'wp_loaded' ) ) {
                wp_send_json_error( [ 'html' => '<div class="woocommerce-error" style="margin:1.5rem;">' . esc_html__( 'WordPress not fully loaded. Please refresh and try again.', 'wisecampaign' ) . '</div>' ] );
            }

            if ( ! WC()->session ) {
                WC()->session = new \WC_Session_Handler();
                WC()->session->init();
            }

            WC()->cart->calculate_totals();
            ob_start();
            $checkout_content = do_shortcode( '[woocommerce_checkout]' );
            if ( empty( $checkout_content ) || strlen( trim( $checkout_content ) ) < 50 ) {
                ob_end_clean();
                if ( function_exists( 'woocommerce_checkout' ) ) {
                    ob_start();
                    woocommerce_checkout();
                    $checkout_content = ob_get_clean();
                } else {
                    $checkout_content = $this->get_simple_checkout_form();
                }
            } else {
                ob_end_clean();
            }

            $wrapped_content = '<div class="wisecart-checkout-wrapper">' . $checkout_content . '</div>';
            wp_send_json_success( [ 'html' => $wrapped_content ] );

        } catch ( \Exception $e ) {
            wp_send_json_error(
                [
                    'html' => '<div class="woocommerce-error" style="margin:1.5rem;">' . esc_html__( 'Checkout temporarily unavailable.', 'wisecampaign' ) . ' <a href="' . esc_url( wc_get_checkout_url() ) . '">' . esc_html__( 'Click here to checkout normally', 'wisecampaign' ) . '</a></div>',
                ]
            );
        }
    }

    private function get_simple_checkout_form()
    {
        $html  = '<div class="wisecart-simple-checkout" style="padding:1.5rem;">';
        $html .= '<h3>' . esc_html__( 'Checkout Issue', 'wisecampaign' ) . '</h3>';
        $html .= '<p>' . esc_html__( 'There seems to be an issue loading the checkout form. Please use the link below to complete your order:', 'wisecampaign' ) . '</p>';
        $html .= '<a href="' . esc_url( wc_get_checkout_url() ) . '" class="button wc-forward" style="display:inline-block; padding:10px 20px; background:#0073aa; color:white; text-decoration:none; margin:10px 0;">';
        $html .= esc_html__( 'Continue to Checkout', 'wisecampaign' );
        $html .= '</a></div>';
        return $html;
    }

    public function ajax_get_cart_content()
    {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'wisecart_nonce' ) && ! wp_verify_nonce( $nonce, 'wisecart-update-cart' ) ) {
            wp_send_json_error( [ 'message' => esc_html__( 'Security check failed.', 'wisecampaign' ) ] );
        }
        
        if ( ! class_exists( 'WooCommerce' ) || ! WC()->cart ) {
            wp_send_json_error( [ 'message' => esc_html__( 'WooCommerce not available.', 'wisecampaign' ) ] );
        }
        
        $cart_html  = $this->get_cart_content_html();
        $item_count = WC()->cart->get_cart_contents_count();
        
        wp_send_json_success(
            [
                'data'       => $cart_html,
                'item_count' => $item_count,
            ]
        );
    }

    public function ajax_update_quantity()
    {
        check_ajax_referer('wisecart-update-cart', 'nonce');

        if ( ! isset( $_POST['cart_key'] ) || ! isset( $_POST['quantity'] ) ) {
            wp_send_json_error( [ 'message' => 'Invalid data provided.' ] );
        }
    
        $cart_item_key = sanitize_text_field( wp_unslash( $_POST['cart_key'] ) );
        $quantity      = absint( $_POST['quantity'] );
    
        // Use WooCommerce to update the quantity
        if ( WC()->cart->set_quantity( $cart_item_key, $quantity ) ) {
            // Recalculate totals to ensure session is updated
            WC()->cart->calculate_totals();
            
            // Send back a success response with the new cart HTML
            wp_send_json_success( [
                'html'       => $this->get_cart_content_html(),
                'item_count' => WC()->cart->get_cart_contents_count(),
            ] );
        } else {
            // Send an error if updating failed
            wp_send_json_error( [ 'message' => 'Could not update cart item.' ] );
        }
    }

    public function ajax_apply_coupon()
    {
        check_ajax_referer('wisecart-apply-coupon', 'nonce');
        $coupon_code = sanitize_text_field(wp_unslash($_POST['coupon_code'] ?? ''));
        if (empty($coupon_code)) {
            wp_send_json_error(['message' => '<div class="woocommerce-error">Please enter a coupon code.</div>']);
        }
        if (WC()->cart->apply_coupon($coupon_code)) {
            wp_send_json_success(['html' => $this->get_cart_content_html(), 'item_count' => WC()->cart->get_cart_contents_count()]);
        } else {
            $notices = wc_get_notices('error');
            $messages = '';
            if (!empty($notices)) {
                foreach ($notices as $notice) {
                    $messages .= '<div class="woocommerce-error">' . esc_html($notice['notice']) . '</div>';
                }
                wc_clear_notices();
            } else {
                $messages = '<div class="woocommerce-error">The coupon "' . esc_html($coupon_code) . '" is not valid.</div>';
            }
            wp_send_json_error(['message' => $messages]);
        }
    }

    public function track_wisecart_order_success( $order_id )
    {
        if ( ! $order_id ) {
            return;
        }

        if ( isset( $_COOKIE['wisecart_checkout'] ) || ( isset( $_SESSION['wisecart_checkout'] ) && true === $_SESSION['wisecart_checkout'] ) ) {
            
            update_post_meta( $order_id, '_wisecart_order', 'yes' );
            
            if ( isset( $_COOKIE['wisecart_checkout'] ) ) {
                setcookie( 'wisecart_checkout', '', time() - 3600, '/' );
            }
            if ( isset( $_SESSION['wisecart_checkout'] ) ) {
                unset( $_SESSION['wisecart_checkout'] );
            }
        }
    }

    public function ajax_mark_success_viewed()
    {
        check_ajax_referer( 'wisecart-success-viewed', 'nonce' );
        
        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        
        if ( $order_id ) {
            update_post_meta( $order_id, '_wisecart_success_viewed', current_time( 'timestamp' ) );
            wp_send_json_success( [ 'message' => esc_html__( 'Success message viewed', 'wisecampaign' ) ] );
        }
        
        wp_send_json_error( [ 'message' => esc_html__( 'Invalid order ID', 'wisecampaign' ) ] );
    }
}