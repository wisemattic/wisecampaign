<?php

namespace WISECAMPAIGN\Features;

use WISECAMPAIGN\Traits\SingletonTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Wise Product Table
 *
 * Saved product tables shown with [product_table id="N"]: image, name, price and an Add to cart button with a
 * quantity box, products from the whole store or chosen categories, search and sorting. The admin editor is
 * the React module modules/wise-product-table; the storefront table is that module's storefront.jsx bundle.
 *
 * Add-ons extend it through these hooks (and their admin and storefront parts through
 * window.wiseCampaignExtensions, module 'wise-product-table'):
 * - filter wisecampaign_product_table_columns / _sources: more column and product source ids
 * - filter wisecampaign_product_table_table_defaults / _label_defaults: more table options and texts
 * - filter wisecampaign_product_table_sanitize_table ($clean, $input, $saved): sanitize their table options
 * - filter wisecampaign_product_table_sanitize ($settings, $input): sanitize their settings (design, template)
 * - filter wisecampaign_product_table_settings ($settings, $saved): settings as the editor and tables get them
 * - filter wisecampaign_product_table_source_args (null, $args, $table): product query of their sources
 * - filter wisecampaign_product_table_empty_reason (null, $table, $name): why a table of theirs is empty
 * - filter wisecampaign_product_table_store: more store data for the editor (tags, products)
 * - action wisecampaign_product_table_styles / _frontend_assets: their styles and storefront script
 */
class WiseProductTable {
    use SingletonTrait;

    /**
     * Version of the hooks above. Add-ons check it before they build on this class.
     */
    const API = 1;

    private $option_name = 'wisecampaign_product_table_settings';

    public function __construct() {
        add_action('rest_api_init', [$this, 'register_api_routes']);
        // The admin page and its React app are registered by Menu and ModuleManager (wisecampaign.php)
        add_shortcode('product_table', [$this, 'render_product_table_shortcode']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_styles']);
        // Storefront add to cart: ?wc-ajax=wise_product_table_add
        add_action('wc_ajax_wise_product_table_add', [$this, 'ajax_add_to_cart']);
    }

    /**
     * =================================================================
     * SETTINGS
     * =================================================================
     */

    /**
     * Look of every table (the Slate look). Keep in sync with DESIGN_DEFAULTS in modules/wise-product-table/src/options.js.
     */
    public function get_design_defaults() {
        return [
            'headerBg'        => '#f8fafc',
            'headerText'      => '#1e293b',
            'rowBg'           => '#ffffff',
            'rowAltBg'        => '#f8fafc',
            'striped'         => true,
            'text'            => '#475569',
            'link'            => '#2563eb',
            'border'          => '#e2e8f0',
            'verticalBorders' => false,
            'accent'          => '#0f172a',
            'accentText'      => '#ffffff',
            'radius'          => 'rounded',
            'density'         => 'comfortable',
            'fontSize'        => 14,
            'headerFontSize'  => 12,
            'uppercaseHeader' => true,
        ];
    }

    private function get_label_defaults() {
        $labels = [
            'addToCart'         => __('Add to cart', 'wisecampaign'),
            'added'             => __('Added', 'wisecampaign'),
            'selectOptions'     => __('Select options', 'wisecampaign'),
            'viewProduct'       => __('View product', 'wisecampaign'),
            'searchPlaceholder' => __('Search products…', 'wisecampaign'),
            'noProducts'        => __('No products found.', 'wisecampaign'),
            'noResults'         => __('No products match your search.', 'wisecampaign'),
        ];
        return array_merge((array) apply_filters('wisecampaign_product_table_label_defaults', $labels), $labels);
    }

    /**
     * A new table. Keep in sync with newTable() in modules/wise-product-table/src/options.js.
     */
    private function get_table_defaults() {
        $defaults = [
            'id'          => 1,
            'name'        => 'All Products',
            'source'      => 'all',
            'categories'  => [],
            'inStockOnly' => false,
            'columns'     => ['image', 'name', 'price', 'buy'],
            'showQty'     => true,
            'showSearch'  => true,
            'sortBy'      => 'menu_order',
            'perPage'     => 10,
            'limit'       => 100,
        ];
        // Add-ons add their options and may change the columns of a new table
        return array_merge($defaults, (array) apply_filters('wisecampaign_product_table_table_defaults', $defaults));
    }

    private function get_columns() {
        return array_values(array_unique(array_merge(['image', 'name', 'price', 'buy'], (array) apply_filters('wisecampaign_product_table_columns', []))));
    }

    private function get_sources() {
        return array_values(array_unique(array_merge(['all', 'categories'], (array) apply_filters('wisecampaign_product_table_sources', []))));
    }

    private function get_default_settings() {
        return [
            'isActive'  => false,
            'template'  => 'default',
            'design'    => $this->get_design_defaults(),
            'labels'    => $this->get_label_defaults(),
            'customCss' => '',
            'tables'    => [$this->get_table_defaults()],
        ];
    }

    private function get_saved() {
        $saved = get_option($this->option_name, []);
        $saved = is_array($saved) ? $saved : [];
        if (!isset($saved['tables']) && (isset($saved['savedTablesList']) || isset($saved['designState']))) {
            $saved = $this->migrate_legacy_settings($saved);
        }
        return $saved;
    }

    /**
     * Saved settings over the defaults. Every table has the Slate look unless an add-on changes it.
     */
    public function get_settings() {
        $saved = $this->get_saved();

        $defaults = $this->get_default_settings();
        $settings = array_merge($defaults, $saved);
        $settings['template'] = 'default';
        $settings['design'] = $defaults['design'];
        $settings['labels'] = array_merge($defaults['labels'], is_array($saved['labels'] ?? null) ? $saved['labels'] : []);
        $settings['tables'] = array_values(array_map(function ($table) {
            return array_merge($this->get_table_defaults(), is_array($table) ? $table : []);
        }, is_array($settings['tables']) && $settings['tables'] ? $settings['tables'] : $defaults['tables']));


        /**
         * Filters the settings the editor and the tables get.
         *
         * @param array $settings
         * @param array $saved    Saved settings
         */
        return (array) apply_filters('wisecampaign_product_table_settings', $settings, $saved);
    }

    /**
     * Settings saved by the first version of the editor (designState, advSettings, savedTablesList).
     */
    private function migrate_legacy_settings($old) {
        $design = $old['designState'] ?? [];
        $adv = $old['advSettings'] ?? [];
        $map = [
            'headerBgColor' => 'headerBg', 'fontHeaderColor' => 'headerText', 'cellBgColor' => 'rowBg',
            'fontCellColor' => 'text', 'fontHyperlinkColor' => 'link', 'borderHorizontalColor' => 'border',
            'btnMainBgColor' => 'accent', 'fontMainBtnColor' => 'accentText',
        ];
        $new_design = [];
        foreach ($map as $from => $to) {
            if (!empty($design[$from])) {
                $new_design[$to] = $design[$from];
            }
        }
        if (isset($design['cellBgStyle'])) {
            $new_design['striped'] = $design['cellBgStyle'] !== 'no-alternate';
        }
        if (isset($design['cornerStyle'])) {
            $new_design['radius'] = ['square' => 'square', 'fully-rounded' => 'pill'][$design['cornerStyle']] ?? 'rounded';
        }

        $locations = ['Above table' => 'above', 'Below table' => 'below', 'Both' => 'both', 'None' => 'none'];
        $tables = [];
        foreach ((array) ($old['savedTablesList'] ?? []) as $index => $old_table) {
            preg_match('/id="(\d+)"/', (string) ($old_table['shortcode'] ?? ''), $m);
            $tables[] = [
                'id'          => isset($m[1]) ? (int) $m[1] : $index + 1,
                'name'        => (string) ($old_table['name'] ?? 'Product Table'),
                'showQty'     => ($old_table['showQty'] ?? true) !== false,
                'showSearch'  => ($old_table['showSearch'] ?? true) !== false,
                'showFilters' => ($old_table['showFilters'] ?? true) !== false,
                'bulkCart'    => $locations[$adv['advMultiCartLocation'] ?? ''] ?? 'above',
                'perPage'     => (int) ($adv['advProductsPerPage'] ?? 10),
            ];
        }

        return [
            'isActive'  => !empty($old['isActive']),
            'design'    => $new_design,
            'labels'    => array_filter([
                'addToCart'    => $adv['advAddToCartBtn'] ?? '',
                'bulkSingular' => $adv['advSingularText'] ?? '',
                'bulkPlural'   => $adv['advPluralText'] ?? '',
                'noProducts'   => $adv['advNoProductsMsg'] ?? '',
                'noResults'    => $adv['advNoProductsFilteredMsg'] ?? '',
            ]),
            'customCss' => (string) ($adv['advCustomCss'] ?? ''),
            'tables'    => $tables,
        ];
    }

    private function sanitize_color($value, $default) {
        $value = is_string($value) ? trim($value) : '';
        return $value === 'transparent' ? $value : (sanitize_hex_color($value) ?: $default);
    }

    private function sanitize_ids($value) {
        return is_array($value) ? array_values(array_unique(array_filter(array_map('absint', array_filter($value, 'is_scalar'))))) : [];
    }

    /**
     * Cleans what the editor sends. Saved settings of an add-on that is not running are kept.
     */
    private function sanitize_settings($input) {
        $input = is_array($input) ? $input : [];
        $defaults = $this->get_default_settings();
        $saved = $this->get_saved();

        $settings = [
            // The look belongs to add-ons (filter wisecampaign_product_table_sanitize): keep what is saved
            'template'  => is_string($saved['template'] ?? null) ? $saved['template'] : 'default',
            'design'    => is_array($saved['design'] ?? null) ? $saved['design'] : [],
            'customCss' => isset($input['customCss']) && is_string($input['customCss']) ? wp_strip_all_tags($input['customCss']) : '',
        ];

        $labels = is_array($saved['labels'] ?? null) ? $saved['labels'] : [];
        $in = is_array($input['labels'] ?? null) ? $input['labels'] : [];
        foreach ($defaults['labels'] as $key => $default) {
            $text = isset($in[$key]) && is_scalar($in[$key]) ? sanitize_text_field((string) $in[$key]) : '';
            $labels[$key] = $text !== '' ? $text : $default;
        }
        $settings['labels'] = $labels;

        $saved_tables = [];
        foreach ((array) ($saved['tables'] ?? []) as $old) {
            if (is_array($old) && isset($old['id'])) {
                $saved_tables[(int) $old['id']] = $old;
            }
        }
        $columns = $this->get_columns();
        $sources = $this->get_sources();

        $tables = [];
        $used_ids = [];
        foreach ((array) ($input['tables'] ?? []) as $in) {
            if (!is_array($in)) {
                continue;
            }
            $t = $this->get_table_defaults();
            $id = absint($in['id'] ?? 0);
            if (!$id || in_array($id, $used_ids, true)) {
                $id = $used_ids ? max($used_ids) + 1 : 1;
            }
            $used_ids[] = $id;
            $old = $saved_tables[$id] ?? [];

            // Columns and the source of an add-on that is not running stay as saved
            $allowed_columns = array_merge($columns, array_map('strval', array_filter((array) ($old['columns'] ?? []), 'is_scalar')));
            $picked = array_values(array_unique(array_intersect(array_map('strval', array_filter((array) ($in['columns'] ?? []), 'is_scalar')), $allowed_columns)));
            $source = is_scalar($in['source'] ?? null) ? (string) $in['source'] : '';
            $source_ok = in_array($source, $sources, true) || ($source !== '' && $source === ($old['source'] ?? null));

            $clean = [
                'id'          => $id,
                /* translators: %d: table id */
                'name'        => sanitize_text_field((string) ($in['name'] ?? '')) ?: sprintf(__('Product Table %d', 'wisecampaign'), $id),
                'source'      => $source_ok ? $source : 'all',
                'categories'  => $this->sanitize_ids($in['categories'] ?? []),
                'inStockOnly' => filter_var($in['inStockOnly'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'columns'     => $picked ?: $t['columns'],
                'showQty'     => filter_var($in['showQty'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'showSearch'  => filter_var($in['showSearch'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'sortBy'      => in_array($in['sortBy'] ?? '', ['menu_order', 'name', 'date', 'price-asc', 'price-desc', 'popularity'], true) ? $in['sortBy'] : 'menu_order',
                'perPage'     => max(5, min(100, (int) ($in['perPage'] ?? 10))),
                'limit'       => max(1, min(500, (int) ($in['limit'] ?? 100))),
            ];

            /**
             * Filters a cleaned table. Add-ons sanitize their own options from $input here.
             *
             * @param array $clean
             * @param array $input The table as sent
             * @param array $old   The table as saved ([] for a new one)
             */
            $clean = (array) apply_filters('wisecampaign_product_table_sanitize_table', $clean, $in, $old);
            // Options of add-ons that are not running stay as saved
            $tables[] = array_merge($old, $clean);
        }
        $settings['tables'] = $tables ?: $defaults['tables'];

        /**
         * Filters the cleaned settings before they are saved. Add-ons sanitize their settings from $input here.
         *
         * @param array $settings
         * @param array $input    The settings as sent
         */
        return (array) apply_filters('wisecampaign_product_table_sanitize', $settings, $input);
    }

    /**
     * =================================================================
     * REST API (admin only)
     * =================================================================
     */

    public function register_api_routes() {
        $permission = function () {
            return current_user_can('manage_options');
        };

        register_rest_route('wisecampaign/v1', '/product-table/settings', [
            ['methods' => 'GET', 'callback' => [$this, 'get_settings_callback'], 'permission_callback' => $permission],
            ['methods' => 'POST', 'callback' => [$this, 'update_settings_callback'], 'permission_callback' => $permission],
        ]);
        register_rest_route('wisecampaign/v1', '/product-table/status', [
            'methods'             => 'POST',
            'callback'            => [$this, 'update_status_callback'],
            'permission_callback' => $permission,
        ]);
        register_rest_route('wisecampaign/v1', '/product-table/preview', [
            'methods'             => 'POST',
            'callback'            => [$this, 'preview_products_callback'],
            'permission_callback' => $permission,
        ]);
    }

    /**
     * Settings plus the store's categories (and what add-ons add) for the table editor.
     */
    public function get_settings_callback() {
        $terms = function ($taxonomy) {
            $found = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
            return is_wp_error($found) ? [] : array_map(function ($t) {
                return ['id' => $t->term_id, 'name' => html_entity_decode($t->name), 'count' => $t->count];
            }, $found);
        };

        $response = new \WP_REST_Response([
            'settings' => $this->get_settings(),
            'hasWc'    => function_exists('WC'),
            /**
             * Filters the store data the table editor gets.
             *
             * @param array $store
             */
            'store'    => (array) apply_filters('wisecampaign_product_table_store', [
                'categories' => $terms('product_cat'),
            ]),
            'currency' => $this->get_currency(),
        ], 200);
        // Some hosts cache REST responses; settings must always be fresh.
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    public function update_settings_callback($request) {
        $settings = $this->sanitize_settings($request->get_json_params());
        // On/off has its own endpoint, so saving the editor never flips it.
        $settings['isActive'] = $this->get_settings()['isActive'];
        update_option($this->option_name, $settings);

        return new \WP_REST_Response(['success' => true, 'settings' => $this->get_settings()], 200);
    }

    public function update_status_callback($request) {
        $enable = filter_var($request->get_param('enabled'), FILTER_VALIDATE_BOOLEAN);
        $saved = get_option($this->option_name, []);
        $saved = is_array($saved) ? $saved : [];
        $saved['isActive'] = $enable;
        update_option($this->option_name, $saved);

        return new \WP_REST_Response(['success' => true, 'isActive' => $enable], 200);
    }

    /**
     * Products for a table that is still being edited, so the preview shows the real result.
     */
    public function preview_products_callback($request) {
        $table = $this->sanitize_settings(['tables' => [$request->get_json_params()]])['tables'][0];
        return new \WP_REST_Response(['products' => $this->get_table_products($table)], 200);
    }

    /**
     * =================================================================
     * PRODUCTS
     * =================================================================
     */

    public function term_slugs($ids, $taxonomy) {
        $slugs = [];
        foreach ($ids as $id) {
            $term = get_term($id, $taxonomy);
            if ($term && !is_wp_error($term)) {
                $slugs[] = $term->slug;
            }
        }
        return $slugs;
    }

    /**
     * Why a table has no products, in words for the admin note on the storefront.
     */
    private function empty_table_reason($table) {
        /* translators: %d: table id */
        $name = $table['name'] !== '' ? $table['name'] : sprintf(__('Table %d', 'wisecampaign'), $table['id']);
        if ($table['source'] === 'categories' && !$this->term_slugs($table['categories'], 'product_cat')) {
            /* translators: %s: table name */
            return sprintf(__('Product table "%s" shows no products: its products come from Categories, but none are picked.', 'wisecampaign'), $name);
        }
        /**
         * Filters why a table shows no products, for tables whose products come from an add-on's source.
         *
         * @param string|null $reason
         * @param array       $table
         * @param string      $name   The table's name
         */
        $reason = apply_filters('wisecampaign_product_table_empty_reason', null, $table, $name);
        if (is_string($reason) && $reason !== '') {
            return $reason;
        }
        if ($table['inStockOnly'] && $this->get_table_products(['inStockOnly' => false] + $table)) {
            /* translators: %s: table name */
            return sprintf(__('Product table "%s" shows no products: none of its products are in stock, and "Only products in stock" is on.', 'wisecampaign'), $name);
        }
        /* translators: %s: table name */
        return sprintf(__('Product table "%s" shows no products: no published products match its settings.', 'wisecampaign'), $name);
    }

    /**
     * The published products a table shows, in its default order.
     */
    public function get_table_products($table) {
        if (!function_exists('wc_get_products')) {
            return [];
        }

        $args = [
            'status'     => 'publish',
            'limit'      => $table['limit'],
            'visibility' => 'catalog',
            'orderby'    => ['menu_order' => 'ASC', 'title' => 'ASC'],
        ];
        if ($table['sortBy'] === 'name') {
            $args['orderby'] = 'title';
            $args['order'] = 'ASC';
        } elseif ($table['sortBy'] === 'date') {
            $args['orderby'] = 'date';
            $args['order'] = 'DESC';
        }
        if ($table['inStockOnly']) {
            $args['stock_status'] = 'instock';
        }

        if ($table['source'] === 'categories') {
            $args['category'] = $this->term_slugs($table['categories'], 'product_cat');
            if (!$args['category']) {
                return [];
            }
        } elseif ($table['source'] !== 'all') {
            /**
             * Filters the product query of a table whose products come from an add-on's source.
             * Return null (the default) for no products.
             *
             * @param array|null $result
             * @param array      $args   wc_get_products() arguments so far
             * @param array      $table
             */
            $args = apply_filters('wisecampaign_product_table_source_args', null, $args, $table);
            if (!is_array($args)) {
                return [];
            }
        }

        $products = array_map([$this, 'format_product'], wc_get_products($args));

        // Orders WooCommerce can't sort by in the query
        if ($table['sortBy'] === 'price-asc' || $table['sortBy'] === 'price-desc') {
            usort($products, function ($a, $b) use ($table) {
                return $table['sortBy'] === 'price-asc' ? $a['price'] <=> $b['price'] : $b['price'] <=> $a['price'];
            });
        } elseif ($table['sortBy'] === 'popularity') {
            usort($products, function ($a, $b) {
                return $b['sales'] <=> $a['sales'];
            });
        }

        return $products;
    }

    /**
     * Everything one table row needs, including the variations of variable products.
     */
    private function format_product($p) {
        $image_id = $p->get_image_id();
        $summary = $p->get_short_description() ?: $p->get_description();

        $attributes = [];
        foreach ($p->get_attributes() as $attribute) {
            if (!$attribute->get_visible() && !$attribute->get_variation()) {
                continue;
            }
            $values = $attribute->is_taxonomy()
                ? wp_list_pluck($attribute->get_terms() ?: [], 'name')
                : $attribute->get_options();
            if ($values) {
                $attributes[wc_attribute_label($attribute->get_name())] = array_values(array_map('html_entity_decode', $values));
            }
        }

        $data = [
            'id'         => $p->get_id(),
            // Titles can hold entities (&amp;); React escapes the plain text
            'name'       => html_entity_decode($p->get_name(), ENT_QUOTES, 'UTF-8'),
            'url'        => $p->get_permalink(),
            'image'      => $image_id ? wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : wc_placeholder_img_src('woocommerce_thumbnail'),
            'sku'        => $p->get_sku(),
            'summary'    => wp_trim_words(wp_strip_all_tags(strip_shortcodes($summary)), 18),
            'priceHtml'  => $p->get_price_html(),
            'price'      => (float) wc_get_price_to_display($p),
            'type'       => $p->get_type(),
            'inStock'    => $p->is_in_stock(),
            'stockText'  => wp_strip_all_tags(wc_get_stock_html($p)) ?: ($p->is_in_stock() ? __('In stock', 'wisecampaign') : __('Out of stock', 'wisecampaign')),
            'categories' => array_values(array_map('html_entity_decode', wp_list_pluck(get_the_terms($p->get_id(), 'product_cat') ?: [], 'name'))),
            'tags'       => array_values(array_map('html_entity_decode', wp_list_pluck(get_the_terms($p->get_id(), 'product_tag') ?: [], 'name'))),
            'attributes' => $attributes,
            'canAdd'     => $p->is_type('simple') && $p->is_purchasable() && $p->is_in_stock(),
            'maxQty'     => $p->get_max_purchase_quantity(),
            'sales'      => (int) $p->get_total_sales(),
            'buttonText' => $p->add_to_cart_text(),
            'buttonUrl'  => $p->is_type('external') ? $p->add_to_cart_url() : $p->get_permalink(),
        ];

        if ($p->is_type('variable')) {
            $data['variationAttributes'] = [];
            foreach ($p->get_variation_attributes() as $name => $options) {
                $terms = taxonomy_exists($name) ? wc_get_product_terms($p->get_id(), $name, ['fields' => 'all']) : [];
                $labels = [];
                foreach ($options as $option) {
                    $term = null;
                    foreach ($terms as $t) {
                        if ($t->slug === $option) {
                            $term = $t;
                            break;
                        }
                    }
                    $labels[] = ['value' => $option, 'label' => html_entity_decode($term ? $term->name : $option)];
                }
                $data['variationAttributes'][] = [
                    'key'     => 'attribute_' . sanitize_title($name),
                    'label'   => wc_attribute_label($name, $p),
                    'options' => $labels,
                ];
            }
            $data['variations'] = array_values(array_map(function ($v) {
                return [
                    'id'         => $v['variation_id'],
                    'attributes' => $v['attributes'],
                    'price'      => (float) $v['display_price'],
                    'priceHtml'  => $v['price_html'],
                    'inStock'    => (bool) $v['is_in_stock'],
                    'canAdd'     => (bool) $v['is_purchasable'] && (bool) $v['is_in_stock'],
                    'maxQty'     => $v['max_qty'] === '' ? -1 : (int) $v['max_qty'],
                ];
            }, $p->get_available_variations()));
            $data['canAdd'] = (bool) array_filter($data['variations'], function ($v) {
                return $v['canAdd'];
            });
        }

        return $data;
    }

    /**
     * =================================================================
     * STOREFRONT
     * =================================================================
     */

    /**
     * Shortcode renderer: [product_table id="5"]
     */
    public function render_product_table_shortcode($atts) {
        $atts = shortcode_atts(['id' => ''], $atts, 'product_table');
        $settings = $this->get_settings();

        if (!$settings['isActive']) {
            // Only admins see why the table is missing
            return current_user_can('manage_options')
                ? '<p class="wpt-admin-note">' . esc_html__('Product Table is turned off. Turn it on in WiseCampaign → Product Table.', 'wisecampaign') . '</p>'
                : '';
        }

        $table = null;
        foreach ($settings['tables'] as $candidate) {
            if ((string) $candidate['id'] === (string) $atts['id'] || ($atts['id'] === '' && $table === null)) {
                $table = $candidate;
                if ($atts['id'] !== '') {
                    break;
                }
            }
        }
        if (!$table) {
            return current_user_can('manage_options')
                /* translators: %s: the id in the shortcode */
                ? '<p class="wpt-admin-note">' . esc_html(sprintf(__('No product table with id %s.', 'wisecampaign'), $atts['id'])) . '</p>'
                : '';
        }

        if (!$this->enqueue_frontend_assets()) {
            return '';
        }

        $data = [
            'table'    => $table,
            'products' => $this->get_table_products($table),
            'design'   => $settings['design'],
            'labels'   => $settings['labels'],
        ];
        static $instance = 0;
        $instance++;

        // An empty table on the storefront is easy to miss; tell admins why
        $note = !$data['products'] && current_user_can('manage_options')
            ? '<p class="wpt-admin-note">' . esc_html($this->empty_table_reason($table)) . ' <a href="' . esc_url(admin_url('admin.php?page=wise_product_table')) . '">' . esc_html__('Edit the table', 'wisecampaign') . '</a> ' . esc_html__('(Only admins see this note.)', 'wisecampaign') . '</p>'
            : '';

        // JSON_HEX_TAG keeps "</script>" in product data from closing the script tag
        return $note . '<div class="wpt-root" data-wpt-instance="' . esc_attr($instance) . '"></div>'
            . '<script type="application/json" class="wpt-data" data-wpt-instance="' . esc_attr($instance) . '">'
            . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
            . '</script>';
    }

    private function get_currency() {
        return function_exists('get_woocommerce_currency_symbol') ? [
            'symbol'      => html_entity_decode(get_woocommerce_currency_symbol()),
            'position'    => get_option('woocommerce_currency_pos', 'left'),
            'decimals'    => wc_get_price_decimals(),
            'decimalSep'  => wc_get_price_decimal_separator(),
            'thousandSep' => wc_get_price_thousand_separator(),
        ] : ['symbol' => '$', 'position' => 'left', 'decimals' => 2, 'decimalSep' => '.', 'thousandSep' => ','];
    }

    /**
     * Adds one product or variation to the cart. Unlike WooCommerce's own add_to_cart AJAX it takes the
     * chosen attributes, so variations set to "Any ..." work too. Replies with the cart fragments.
     */
    public function ajax_add_to_cart() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Like WooCommerce's own add_to_cart AJAX there is no nonce, so cached product pages keep working. It only changes the visitor's own cart.
        $product_id = absint($_POST['product_id'] ?? 0);
        $quantity = wc_stock_amount(sanitize_text_field(wp_unslash($_POST['quantity'] ?? '1'))) ?: 1;
        $variation_id = absint($_POST['variation_id'] ?? 0);
        $posted_variation = isset($_POST['variation']) && is_array($_POST['variation']) ? map_deep(wp_unslash($_POST['variation']), 'sanitize_text_field') : [];
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $variation = [];
        foreach ($posted_variation as $key => $value) {
            if (is_string($key) && strpos($key, 'attribute_') === 0 && is_scalar($value)) {
                $variation[sanitize_title(wp_unslash($key))] = wc_clean($value);
            }
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own add to cart hooks.
        $passed = $product_id && apply_filters('woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation);
        if ($passed && WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation) !== false) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own add to cart hook.
            do_action('woocommerce_ajax_added_to_cart', $product_id);
            \WC_AJAX::get_refreshed_fragments(); // Sends { fragments, cart_hash } and exits
        }

        $messages = wp_list_pluck(wc_get_notices('error'), 'notice');
        wc_clear_notices();
        wp_send_json([
            'error'       => true,
            // Notices are HTML (&quot; and links); the table shows plain text
            'message'     => $messages ? html_entity_decode(wp_strip_all_tags(implode(' ', $messages)), ENT_QUOTES, 'UTF-8') : __('Could not add this product to the cart.', 'wisecampaign'),
            'product_url' => get_permalink($product_id),
        ]);
    }

    /**
     * Product table styles, used by the storefront and the admin preview.
     */
    private function enqueue_styles() {
        wp_enqueue_style('wise-product-table', WISECAMPAIGN_DIR_URL . 'assets/css/product-table.css', [], WISECAMPAIGN_VERSION);
        /**
         * Fires after the table styles (handle wise-product-table) are enqueued, on the storefront and the editor.
         */
        do_action('wisecampaign_product_table_styles');
        $css = $this->get_settings()['customCss'];
        if ($css !== '') {
            wp_add_inline_style('wise-product-table', $css);
        }
    }

    public function enqueue_admin_styles($hook) {
        if (strpos($hook, 'wise_product_table') !== false) {
            $this->enqueue_styles();
        }
    }

    /**
     * The storefront bundle (modules/wise-product-table/src/storefront.jsx) from the Vite manifest.
     */
    public function enqueue_frontend_assets() {
        static $done = null;
        if ($done !== null) {
            return $done;
        }

        $dist = WISECAMPAIGN_DIR_PATH . 'modules/wise-product-table/dist/';
        $manifest_path = file_exists($dist . '.vite/manifest.json') ? $dist . '.vite/manifest.json' : $dist . 'manifest.json';
        $manifest = file_exists($manifest_path) ? json_decode(file_get_contents($manifest_path), true) : null;
        if (!isset($manifest['src/storefront.jsx']['file'])) {
            return $done = false;
        }

        $this->enqueue_styles();
        wp_enqueue_script('wise-product-table-frontend', WISECAMPAIGN_DIR_URL . 'modules/wise-product-table/dist/' . $manifest['src/storefront.jsx']['file'], array_merge(['jquery'], \WISECAMPAIGN\Classes\Modular\ModuleManager::react_deps()), WISECAMPAIGN_VERSION, true);
        wp_localize_script('wise-product-table-frontend', 'wiseProductTable', [
            'addToCartUrl' => class_exists('WC_AJAX') ? \WC_AJAX::get_endpoint('wise_product_table_add') : '',
            'cartUrl'      => function_exists('wc_get_cart_url') ? wc_get_cart_url() : '',
            'currency'     => $this->get_currency(),
        ]);
        add_filter('script_loader_tag', function ($tag, $handle, $src) {
            if ($handle === 'wise-product-table-frontend') {
                return \WISECAMPAIGN\Classes\Modular\ModuleManager::module_script_tag($tag);
            }
            return $tag;
        }, 10, 3);

        /**
         * Fires after the storefront script (handle wise-product-table-frontend, a module) is enqueued.
         * Add-on scripts that depend on it load after it and can render inside the tables.
         */
        do_action('wisecampaign_product_table_frontend_assets');

        return $done = true;
    }
}
