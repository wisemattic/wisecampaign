<?php
namespace WISECAMPAIGN\Features\Discounts;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WP_List_Table')) {
    require_once(ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
}

class DiscountListTable extends \WP_List_Table
{
    public function __construct()
    {
        parent::__construct([
            'singular' => 'discount',
            'plural'   => 'discounts',
            'ajax'     => false,
        ]);
    }

    public function get_columns()
    {
        return [
            'priority'   => '<span class="dashicons dashicons-move" title="Priority"></span>',
            'name'       => __('Name', 'wisecampaign'),
            'type'       => __('Type', 'wisecampaign'),
            'applies_to' => __('Applies to', 'wisecampaign'),
            'is_active'  => __('Enabled', 'wisecampaign'),
        ];
    }

    public function column_name($item)
    {
        $name = !empty($item['name']) ? esc_html($item['name']) : '<em>(' . __('no name', 'wisecampaign') . ')</em>';

        $actions = [
            'edit'      => '<a href="#" class="wise-edit-discount" data-id="' . (int) $item['id'] . '">' . __('Edit', 'wisecampaign') . '</a>',
            'duplicate' => '<a href="#" class="wise-duplicate-discount" data-id="' . (int) $item['id'] . '">' . __('Duplicate', 'wisecampaign') . '</a>',
            'delete'    => '<a href="#" class="wise-delete-discount" data-id="' . (int) $item['id'] . '">' . __('Delete', 'wisecampaign') . '</a>',
        ];

        return $name . $this->row_actions($actions);
    }
    
    public function column_is_active($item)
    {
        return sprintf(
            '<label class="wise-switch"><input type="checkbox" class="wise-toggle-active" data-id="%s" %s /><span class="wise-slider wise-round"></span></label>',
            (int) $item['id'],
            checked(1, $item['is_active'], false)
        );
    }

    public function single_row($item)
    {
        echo '<tr id="discount-' . (int) $item['id'] . '" data-id="' . (int) $item['id'] . '">';
        $this->single_row_columns($item);
        echo '</tr>';
        // Add an extra row for the edit form, initially hidden
        echo '<tr id="edit-discount-' . (int) $item['id'] . '" class="wise-edit-form-row" style="display:none;"><td colspan="' . count($this->get_columns()) . '"></td></tr>';
    }


    protected function get_sortable_columns()
    {
        return [
            'name' => ['name', true],
            'type' => ['type', false],
        ];
    }

    public function prepare_items()
    {
        global $wpdb;

        $this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns()];
        
        // Rules of types that are not available now (their add-on is off) stay saved but are not listed
        $rows = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wc_discounts ORDER BY priority ASC", ARRAY_A) ?: [];
        $this->items = array_values(array_filter($rows, function ($row) {
            return DiscountManager::type_exists($row['type']);
        }));
    }
    
    public function column_applies_to($item)
    {
        $rules = json_decode($item['rules'], true);
        $condition = $rules['common']['product_condition'] ?? 'all_products';
        $tooltip_text = '';
        $display_text = '';

        switch ($condition) {
            case 'products':
            case 'specific_products':
                $display_text = __('Selected products', 'wisecampaign');
                // Support both old 'products' and new 'product_ids' field names
                $product_ids = $rules['common']['product_ids'] ?? $rules['common']['products'] ?? [];
                if (!empty($product_ids)) {
                    $product_names = [];
                    foreach ($product_ids as $product_id) {
                        $product = wc_get_product($product_id);
                        if ($product) {
                            $product_names[] = $product->get_name();
                        }
                    }
                    $tooltip_text = implode(', ', $product_names);
                }
                break;
            case 'categories':
            case 'specific_categories':
                $display_text = __('Selected categories', 'wisecampaign');
                $category_ids = $rules['common']['product_categories'] ?? [];
                if (!empty($category_ids)) {
                    $category_names = [];
                    foreach ($category_ids as $category_id) {
                        $term = get_term($category_id, 'product_cat');
                        if ($term && !is_wp_error($term)) {
                            $category_names[] = $term->name;
                        }
                    }
                    $tooltip_text = implode(', ', $category_names);
                }
                break;
            case 'all':
            case 'all_products':
            default:
                $display_text = __('All products', 'wisecampaign');
                break;
        }

        if (!empty($tooltip_text)) {
            return '<span title="' . esc_attr($tooltip_text) . '">' . esc_html($display_text) . '</span>';
        }

        return esc_html($display_text);
    }

    public function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'priority':
                return '<span class="dashicons dashicons-move wise-priority-handle"></span><span class="wise-priority-value">' . (int) $item['priority'] . '</span>';
            case 'type':
                return esc_html(DiscountManager::type_setting($item['type'], 'label', ucwords(str_replace('_', ' ', $item['type']))));
            default:
                 return '—';
        }
    }
}