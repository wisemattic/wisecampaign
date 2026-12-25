<?php
/**
 * wiseCart Content Template
 *
 * The header, the progress toward the next reward and the footer stay in place; only the items
 * (and the suggestions under them) scroll, so a full cart stays calm.
 *
 * @package WISECAMPAIGN
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Included inside wiseCart::render_cart_content(), so the variables are local. woocommerce_* are WooCommerce's own cart hooks; the wisecart_* hooks are used by wiseCampaign Pro.
$wiseCart = \WISECAMPAIGN\Features\WiseCart::getInstance();
$cart = WC()->cart;
$count = $cart ? $cart->get_cart_contents_count() : 0;
$show_prices = $wiseCart->get_option('wc_show_product_prices') === 'yes';
?>
<div class="wisecart-inner">
    <div class="wisecart-header">
        <h3 class="wisecart-title">
            <?php esc_html_e('Your cart', 'wisecampaign'); ?>
            <?php if ($count > 0) : ?>
                <span class="wisecart-title-count">
                    <?php
                    /* translators: %s: number of items in the cart */
                    echo esc_html(sprintf(_n('%s item', '%s items', $count, 'wisecampaign'), number_format_i18n($count)));
                    ?>
                </span>
            <?php endif; ?>
        </h3>
        <button type="button" class="wisecart-close-btn" aria-label="<?php esc_attr_e('Close cart', 'wisecampaign'); ?>">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="6" x2="6" y2="18" />
                <line x1="6" y1="6" x2="18" y2="18" />
            </svg>
        </button>
    </div>

    <?php if ($cart && !$cart->is_empty()): ?>
        <?php
        /**
         * Above the cart items: wiseCart's progress bar, then promotions from other plugins.
         *
         * @param WC_Cart $cart
         */
        do_action('wisecart_before_items', $cart);
        ?>
        <form class="wisecart-form" onsubmit="return false;">
            <div class="wisecart-body">
                <?php
                foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
                    $_product = apply_filters('woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key);
                    if (!$_product || !$_product->exists() || $cart_item['quantity'] <= 0)
                        continue;
                    $product_permalink = apply_filters('woocommerce_cart_item_permalink', $_product->is_visible() ? $_product->get_permalink($cart_item) : '', $cart_item, $cart_item_key);
                    $qty = (int) $cart_item['quantity'];
                    // The price before a sale or a price rule lowered it, crossed out next to the line price
                    $regular = (float) $_product->get_regular_price();
                    $was = $regular > (float) $_product->get_price() ? wc_get_price_to_display($_product, ['price' => $regular, 'qty' => $qty]) : 0;
                    ?>
                    <div class="wisecart-item">
                        <?php if ($wiseCart->get_option('wc_show_product_images') === 'yes'): ?>
                            <div class="wisecart-item-image">
                                <a href="<?php echo esc_url($product_permalink); ?>" tabindex="-1"><?php echo wp_kses($_product->get_image('thumbnail'), \WISECAMPAIGN\Classes\Kses::markup()); ?></a>
                            </div>
                        <?php endif; ?>

                        <div class="wisecart-item-details">
                            <a href="<?php echo esc_url($product_permalink); ?>"
                                class="wisecart-item-name"><?php echo wp_kses_post($_product->get_name()); ?></a>
                            <?php echo wp_kses_post(wc_get_formatted_cart_item_data($cart_item)); ?>
                            <div class="wisecart-item-meta">
                                <?php if ($wiseCart->get_option('wc_show_quantity_pickers') === 'yes'): ?>
                                    <div class="wisecart-qty">
                                        <button type="button" class="wisecart-qty-btn" data-step="-1" aria-label="<?php esc_attr_e('One less', 'wisecampaign'); ?>">&minus;</button>
                                        <input type="number" class="qty wisecart-qty-input" name="<?php echo esc_attr("cart[{$cart_item_key}][qty]"); ?>"
                                            value="<?php echo esc_attr($qty); ?>" min="0" step="1" inputmode="numeric"
                                            <?php $max = $_product->get_max_purchase_quantity(); echo $max > 0 ? 'max="' . esc_attr($max) . '"' : ''; ?>
                                            aria-label="<?php echo esc_attr(sprintf(/* translators: %s: product name */ __('Quantity of %s', 'wisecampaign'), wp_strip_all_tags($_product->get_name()))); ?>" />
                                        <button type="button" class="wisecart-qty-btn" data-step="1" aria-label="<?php esc_attr_e('One more', 'wisecampaign'); ?>">+</button>
                                    </div>
                                <?php elseif ($qty > 1): ?>
                                    <span class="wisecart-item-qty">&times;<?php echo esc_html($qty); ?></span>
                                <?php endif; ?>
                                <?php if ($show_prices && $qty > 1): ?>
                                    <span class="wisecart-item-each">
                                        <?php
                                        /* translators: %s: price of one item */
                                        printf(esc_html__('%s each', 'wisecampaign'), wp_kses_post($cart->get_product_price($_product)));
                                        ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <?php
                            /**
                             * Under an item: offers on it, such as "2 more for 10% off" (wiseCampaign Pro).
                             * Print a <div class="wisecart-item-hint"> (add "is-on" once the offer applies).
                             */
                            do_action('wisecart_after_item_details', $cart_item, $cart_item_key);
                            ?>
                        </div>

                        <div class="wisecart-item-side">
                            <?php if ($show_prices): ?>
                                <span class="wisecart-item-price">
                                    <?php if ($was > 0): ?>
                                        <del><?php echo wp_kses_post(wc_price($was)); ?></del>
                                    <?php endif; ?>
                                    <?php echo wp_kses_post($cart->get_product_subtotal($_product, $qty)); ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($wiseCart->get_option('wc_show_delete_buttons') === 'yes'): ?>
                                <?php
                                echo wp_kses_post(apply_filters('woocommerce_cart_item_remove_link', sprintf(
                                    '<a href="%s" class="remove wisecart-item-remove" aria-label="%s" data-product_id="%s" data-cart_item_key="%s">%s</a>',
                                    esc_url(wc_get_cart_remove_url($cart_item_key)),
                                    esc_attr(sprintf(/* translators: %s: product name */ __('Remove %s from your cart', 'wisecampaign'), wp_strip_all_tags($_product->get_name()))),
                                    esc_attr($_product->get_id()),
                                    esc_attr($cart_item_key),
                                    esc_html__('Remove', 'wisecampaign')
                                ), $cart_item_key));
                                ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php } ?>
                <?php $wiseCart->render_suggestions($cart); ?>
            </div>
            <div class="wisecart-footer">
                <?php if (wc_coupons_enabled() && $wiseCart->get_option('wc_show_coupons') === 'yes'): ?>
                    <details class="wisecart-coupon-container">
                        <summary><?php esc_html_e('Have a coupon?', 'wisecampaign'); ?></summary>
                        <div class="wisecart-coupon-form">
                            <input type="text" name="coupon_code" class="input-text"
                                placeholder="<?php esc_attr_e('Coupon code', 'wisecampaign'); ?>" />
                            <button type="button"
                                class="button wisecart-apply-coupon-btn"><?php esc_html_e('Apply', 'wisecampaign'); ?></button>
                        </div>
                        <div class="wisecart-coupon-notices"></div>
                    </details>
                <?php endif; ?>

                <?php do_action('wisecart_before_totals', $cart); ?>

                <?php $wiseCart->render_totals($cart); ?>

                <div class="wisecart-actions">
                    <a href="<?php echo esc_url(wc_get_checkout_url()); ?>"
                        class="button wisecart-checkout-button"><?php esc_html_e('Checkout', 'wisecampaign'); ?></a>
                    <?php $wiseCart->render_savings($cart); ?>
                    <?php if ($wiseCart->get_option('wc_show_keep_shopping') === 'yes'): ?>
                        <button type="button"
                            class="wisecart-continue-button"><?php esc_html_e('Continue shopping', 'wisecampaign'); ?></button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    <?php else: ?>
        <div class="wisecart-body wisecart-empty">
            <svg class="wisecart-empty-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="1">
                <circle cx="9" cy="21" r="1" />
                <circle cx="20" cy="21" r="1" />
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" />
            </svg>
            <h3><?php esc_html_e('Your cart is empty', 'wisecampaign'); ?></h3>
            <a href="<?php echo esc_url(get_permalink(wc_get_page_id('shop'))); ?>"
                class="button wisecart-shop-button"><?php esc_html_e('Return to Shop', 'wisecampaign'); ?></a>
        </div>
    <?php endif; ?>
</div>
