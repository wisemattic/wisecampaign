<?php
use WISECAMPAIGN\Features\Discounts\DiscountManager;

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside DiscountManager::render_discount_manager_page(), so the variables are local.

/**
 * Rule form, cloned by discount-admin.js for new and edited rules.
 * Included from DiscountManager::render_discount_manager_page() ($types, $help_tip).
 */
$user_roles = wp_roles()->get_names();
$product_categories = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
$content_locations = [
    'woocommerce_before_single_product_summary' => 'Before Product Summary',
    'woocommerce_single_product_summary' => 'In Product Summary',
    'woocommerce_before_add_to_cart_form' => 'Before Add to Cart Form',
    'woocommerce_after_add_to_cart_form' => 'After Add to Cart Form',
    'woocommerce_after_single_product_summary' => 'After Product Summary',
];

?>
<div id="wise-discount-form-template" style="display: none;">
    <div class="wise-discount-form-wrap postbox">
        <div class="postbox-header">
            <h2 class="hndle ui-sortable-handle"><span
                    style="padding-left: 10px;"><?php esc_html_e('Discount Details', 'wisecampaign'); ?></span></h2>
            <div class="handle-actions">
                <button type="button" class="handlediv" aria-expanded="true">
                    <span class="screen-reader-text"><?php esc_html_e('Toggle panel', 'wisecampaign'); ?></span>
                    <span class="toggle-indicator" aria-hidden="true"></span>
                </button>
            </div>
        </div>
        <div class="inside">
            <form class="wise-discount-form">
                <input type="hidden" name="discount_id" value="0">
                <div class="wise-form-section">
                    <table class="form-table">
                        <tbody>
                            <tr>
                                <th scope="row"><label
                                        for="discount_name_new"><?php esc_html_e('Discount name', 'wisecampaign'); ?></label>
                                </th>
                                <td><input type="text" name="discount_name" class="regular-text" value="" required></td>
                            </tr>
                            <?php // With one type there is nothing to choose ?>
                            <tr<?php echo count($types) < 2 ? ' style="display:none;"' : ''; ?>>
                                <th scope="row"><label
                                        for="discount_type_new"><?php esc_html_e('Discount type', 'wisecampaign'); ?></label>
                                </th>
                                <td>
                                    <select name="discount_type" class="discount-type-selector">
                                        <?php foreach ($types as $wise_type_id => $wise_type) : ?>
                                            <option value="<?php echo esc_attr($wise_type_id); ?>"><?php echo esc_html($wise_type['select']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="discount-rules-container wise-form-section">
                    <h4><?php esc_html_e('Discount Rules', 'wisecampaign'); ?></h4>
                    <div class="discount-type-fields simple-fields">
                        <p class="description" style="margin-bottom: 20px;">
                            <?php esc_html_e('Apply a standard percentage or fixed amount discount to eligible products.', 'wisecampaign'); ?>
                        </p>
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e('Discount', 'wisecampaign'); ?><?php DiscountManager::print_help_tip('Choose between percentage or fixed amount discount.'); ?></th>
                                <td>
                                    <label><input type="radio" name="rules[simple][discount_mode]" value="percentage"
                                            checked> <?php esc_html_e('Percentage discount', 'wisecampaign'); ?></label>
                                    <label><input type="radio" name="rules[simple][discount_mode]" value="fixed">
                                        <?php esc_html_e('Fixed discount', 'wisecampaign'); ?></label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label><?php esc_html_e('Discount Amount', 'wisecampaign'); ?></label><?php DiscountManager::print_help_tip('The value of the discount (percentage or fixed amount).'); ?></th>
                                <td>
                                    <input type="number" name="rules[simple][amount]" class="small-text" value=""
                                        step="0.01">
                                    <span class="wise-amount-indicator">%</span>
                                </td>
                            </tr>
                        </table>
                    </div>

                    <?php
                    // Add-ons add the fields of their discount types here
                    do_action('wisecampaign_discount_type_fields', $help_tip);
                    ?>
                </div>

                <!-- Global Conditions & Display Rules Section -->
                <div class="wise-form-section wise-global-conditions">
                    <h4><?php esc_html_e('Conditions & Display Rules', 'wisecampaign'); ?></h4>
                    <table class="form-table">
                        <tr class="wise-default-notice-row">
                            <th scope="row"><?php esc_html_e('Default Notice', 'wisecampaign'); ?><?php DiscountManager::print_help_tip('Hide the automatically generated discount message (e.g., "Special Offer: Get 10% off...") and show only your custom content.'); ?></th>
                            <td>
                                <label><input type="checkbox" name="rules[common][override_default_notice]" value="1">
                                    <?php esc_html_e('Hide the default discount notice', 'wisecampaign'); ?></label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Applies To Which Products?', 'wisecampaign'); ?><?php DiscountManager::print_help_tip('Select which products this discount applies to: all products, specific categories, or individual products.'); ?></th>
                            <td>
                                <fieldset>
                                    <label><input type="radio" name="rules[common][product_condition]" value="all_products"
                                            checked> <?php esc_html_e('All products', 'wisecampaign'); ?></label>
                                    <label><input type="radio" name="rules[common][product_condition]"
                                            value="specific_categories">
                                        <?php esc_html_e('Selected categories', 'wisecampaign'); ?></label>
                                    <div class="wise-child-field" data-parent="rules[common][product_condition]"
                                        data-value="specific_categories">
                                        <select name="rules[common][product_categories][]" multiple class="wise-select2"
                                            data-placeholder="<?php esc_attr_e('Search for categories...', 'wisecampaign'); ?>">
                                            <?php if (!empty($product_categories) && !is_wp_error($product_categories)):
                                                foreach ($product_categories as $category): ?>
                                                    <option value="<?php echo esc_attr($category->term_id); ?>">
                                                        <?php echo esc_html($category->name); ?>
                                                    </option>
                                                <?php endforeach; endif; ?>
                                        </select>
                                    </div>
                                    <label><input type="radio" name="rules[common][product_condition]" value="specific_products">
                                        <?php esc_html_e('Selected products', 'wisecampaign'); ?></label>
                                    <div class="wise-child-field" data-parent="rules[common][product_condition]"
                                        data-value="specific_products">
                                        <select name="rules[common][product_ids][]" class="wise-product-search"
                                            multiple="multiple"
                                            data-placeholder="<?php esc_attr_e('Search for products...', 'wisecampaign'); ?>"></select>
                                    </div>
                                </fieldset>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('For Which Users?', 'wisecampaign'); ?><?php DiscountManager::print_help_tip('Choose if this discount is available to everyone or only users with specific roles (e.g., Subscriber, Customer).'); ?></th>
                            <td>
                                <fieldset>
                                    <label><input type="radio" name="rules[common][user_condition]" value="all_users"
                                            checked> <?php esc_html_e('Everyone', 'wisecampaign'); ?></label>
                                    <label><input type="radio" name="rules[common][user_condition]" value="specific_roles">
                                        <?php esc_html_e('Selected roles', 'wisecampaign'); ?></label>
                                    <div class="wise-child-field" data-parent="rules[common][user_condition]"
                                        data-value="specific_roles">
                                        <select name="rules[common][user_roles][]" multiple class="wise-select2"
                                            data-placeholder="<?php esc_attr_e('Search for roles...', 'wisecampaign'); ?>">
                                            <?php foreach ($user_roles as $key => $name): ?>
                                                <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($name); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </fieldset>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label><?php esc_html_e('Minimum Order Value', 'wisecampaign'); ?></label><?php DiscountManager::print_help_tip('Minimum cart total required for this discount to be valid. The discount will not apply if cart total is below this amount. Set to 0 to disable.'); ?></th>
                            <td>
                                <?php echo esc_html(function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '$'); ?>
                                <input type="number" name="rules[common][min_order_value]" class="small-text" value="0" step="0.01" min="0">
                            </td>
                        </tr>
                        <tr class="wise-wisecart-note-row">
                            <th scope="row"><label><?php esc_html_e('wiseCart line', 'wisecampaign'); ?></label><?php DiscountManager::print_help_tip(__('A second line under the wiseCart progress bar while this reward is the next one, for example "10% off the whole order over {threshold}". {threshold} shows the amount that unlocks it, {amount} what is still missing. Leave empty to show only the progress line.', 'wisecampaign')); ?></th>
                            <td>
                                <input type="text" name="rules[common][wisecart_note]" class="large-text" maxlength="120" placeholder="<?php esc_attr_e('10% off the whole order over {threshold}', 'wisecampaign'); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Availability', 'wisecampaign'); ?><?php DiscountManager::print_help_tip('Set if this discount is always active or only available during specific dates.'); ?></th>
                            <td>
                                <fieldset>
                                    <label><input type="radio" name="rules[common][availability]" value="always"
                                            checked> <?php esc_html_e('Always available', 'wisecampaign'); ?></label>
                                    <label><input type="radio" name="rules[common][availability]" value="scheduled">
                                        <?php esc_html_e('Specific dates', 'wisecampaign'); ?></label>
                                    <div class="wise-child-field" data-parent="rules[common][availability]"
                                        data-value="scheduled">
                                        <input type="date" name="rules[common][start_date]"> to
                                        <input type="date" name="rules[common][end_date]">
                                        <br>
                                        <label><input type="checkbox" name="rules[common][show_dates]" value="1">
                                            <?php esc_html_e('Show promotion dates on product page', 'wisecampaign'); ?></label>
                                        <br><label style="margin-top: 10px;"><input type="checkbox" name="rules[common][show_countdown]" value="1">
                                            <?php esc_html_e('Show countdown timer on single product page', 'wisecampaign'); ?></label>
                                    </div>
                                </fieldset>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label><?php esc_html_e('Sale badge', 'wisecampaign'); ?></label><?php DiscountManager::print_help_tip('Show a badge on qualifying products to promote this discount offer.'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="rules[common][sale_badge]" value="1">
                                    <?php esc_html_e('Show sale badge on products', 'wisecampaign'); ?>
                                </label>
                                <div class="wise-sale-badge-text" style="margin-top: 10px; display: none;">
                                    <input type="text" name="rules[common][sale_badge_text]" class="large-text" placeholder="Special Offer">
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label><?php esc_html_e('Product page content', 'wisecampaign'); ?></label><?php DiscountManager::print_help_tip('Custom content to display on product pages for eligible products. Supports HTML, images, and styling.'); ?></th>
                            <td>
                                <div class="wise-rich-editor-container">
                                    <textarea name="rules[common][page_content]" rows="6" class="large-text wise-rich-editor" id="wise-page-content-editor"></textarea>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label><?php esc_html_e('Content location', 'wisecampaign'); ?></label><?php DiscountManager::print_help_tip('Choose where the custom content appears on the product page.'); ?></th>
                            <td>
                                <select name="rules[common][content_location]">
                                    <?php foreach ($content_locations as $key => $label): ?>
                                        <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label><?php esc_html_e('Cart notice', 'wisecampaign'); ?></label><?php DiscountManager::print_help_tip('Show a notice on cart/checkout pages when conditions are met. Available placeholders: {discount_percent}, {discount_amount}, {discount_title}, {min_order_value}, {amount_needed}'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="rules[common][cart_notice]" value="1">
                                    <?php esc_html_e('Enable cart notice', 'wisecampaign'); ?>
                                </label>
                                <div class="wise-cart-notice-text" style="margin-top: 10px; display: none;">
                                    <input type="text" name="rules[common][cart_notice_text]" class="large-text" placeholder="Add {amount_needed} more to get {discount_percent}% discount!">
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="wise-form-footer">
                    <button type="button"
                        class="button button-primary save-discount-rule"><?php esc_html_e('Save Discount', 'wisecampaign'); ?></button>
                    <button type="button"
                        class="button close-discount-form"><?php esc_html_e('Close', 'wisecampaign'); ?></button>
                </div>
            </form>
        </div>
    </div>
</div>