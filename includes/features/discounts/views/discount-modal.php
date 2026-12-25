<?php
/**
 * Type picker for a new discount. Included from DiscountManager::render_discount_manager_page() ($types).
 */
if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside DiscountManager::render_discount_manager_page(), so the variables are local.
?>
<div id="wise-discount-modal-backdrop" style="display: none;"></div>
<div id="wise-discount-modal-wrap" style="display: none;">
    <div id="wise-discount-modal-header">
        <h2><?php esc_html_e('Add new discount', 'wisecampaign'); ?></h2>
        <button type="button" class="wise-modal-close" aria-label="<?php esc_attr_e('Close', 'wisecampaign'); ?>">&times;</button>
    </div>
    <div id="wise-discount-modal-content">
        <div class="template-grid">
            <?php foreach ($types as $wise_type_id => $wise_type) : ?>
                <div class="template-item" data-type="<?php echo esc_attr($wise_type_id); ?>">
                    <span class="dashicons <?php echo esc_attr($wise_type['icon']); ?>"></span>
                    <h4><?php echo esc_html($wise_type['label']); ?></h4>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="template-preview">
            <h4><?php esc_html_e('Examples', 'wisecampaign'); ?></h4>
            <div id="template-examples">
                <p><?php esc_html_e('Select a discount type to see examples.', 'wisecampaign'); ?></p>
            </div>
        </div>
    </div>
    <div id="wise-discount-modal-footer">
        <button type="button" class="button wise-modal-close"><?php esc_html_e('Cancel', 'wisecampaign'); ?></button>
        <button type="button" id="create-discount-rule" class="button button-primary" disabled><?php esc_html_e('Create', 'wisecampaign'); ?></button>
    </div>
</div>
