<?php

namespace WISECAMPAIGN\Classes;

if (!defined('ABSPATH')) {
    exit;
}

use WISECAMPAIGN\Traits\SingletonTrait;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Store-wide analytics for every WiseCampaign module (admin page: modules/wise-analytics).
 *
 * wisecampaign_stats holds daily counts of storefront events per module (views, clicks, adds to cart),
 * without IP addresses, user ids or per-visitor rows. wiseBanner keeps its own table (BannerAnalytics);
 * its clicks and views are read from there.
 *
 * Orders and revenue per module come with wiseCampaign Pro, through the wisecampaign_analytics_*
 * filters below (tracker config, summary, report).
 */
class Analytics
{
    use SingletonTrait;

    const DB_VERSION = '1.0.0';
    const DB_VERSION_OPTION = 'wisecampaign_analytics_db_version';
    const SINCE_OPTION = 'wisecampaign_analytics_since';
    const SETTINGS_OPTION = 'wisecampaign_analytics_settings';

    // Events the storefront may report, per module. Adds to cart are counted on the server.
    const CLIENT_EVENTS = [
        'checkout'     => ['view', 'click'],
        'socialproof'  => ['view', 'click'],
        'wisecart'     => ['open', 'checkout'],
        'stockbar'     => ['view'],
        'wisevideo'    => ['play', 'click'],
        'producttable' => ['view'],
    ];
    // Modules that add to the cart themselves (sent as wisecampaign_source)
    const SOURCES = ['checkout', 'producttable', 'wisevideo'];
    // Modules whose numbers are also kept per object (sent as wisecampaign_object): the product table id
    const OBJECT_MODULES = ['producttable'];
    const RANGES = [7, 30, 90];

    public function __construct()
    {
        add_action('init', [$this, 'maybe_create_tables']);
        add_action('rest_api_init', [$this, 'register_routes']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_tracker']);

        // Adds to cart by the modules that add products themselves (never fires without WooCommerce)
        add_action('woocommerce_add_to_cart', [$this, 'count_add_to_cart'], 10, 4);
    }

    public static function stats_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'wisecampaign_stats';
    }

    public function maybe_create_tables()
    {
        if (get_option(self::DB_VERSION_OPTION) === self::DB_VERSION) {
            return;
        }

        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $stats = self::stats_table();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        // object_id: the part of a module a row belongs to (a product table, a discount rule), else 0
        dbDelta("CREATE TABLE {$stats} (
            stat_date date NOT NULL,
            module varchar(32) NOT NULL,
            event varchar(32) NOT NULL,
            object_id bigint(20) unsigned NOT NULL DEFAULT 0,
            count bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (stat_date,module,event,object_id)
        ) {$charset_collate};");
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
        if (!get_option(self::SINCE_OPTION)) {
            update_option(self::SINCE_OPTION, current_time('Y-m-d'));
        }
    }

    public function get_settings()
    {
        $saved = get_option(self::SETTINGS_OPTION, []);
        $saved = is_array($saved) ? $saved : [];
        return [
            'enabled'       => isset($saved['enabled']) ? (bool) $saved['enabled'] : true,
            'excludeAdmins' => isset($saved['excludeAdmins']) ? (bool) $saved['excludeAdmins'] : true,
        ];
    }

    private function should_track_current_user()
    {
        $settings = $this->get_settings();
        return $settings['enabled'] && !($settings['excludeAdmins'] && current_user_can('manage_options'));
    }

    private function is_bot()
    {
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        return $user_agent === ''
            || (bool) preg_match('/bot|crawl|spider|slurp|mediapartners|facebookexternalhit|embedly|quora link preview|whatsapp|headless|lighthouse|pingdom|uptime/i', $user_agent);
    }

    private function increment($module, $event, $count = 1, $object_id = 0)
    {
        global $wpdb;
        $this->maybe_create_tables();
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}wisecampaign_stats (stat_date, module, event, object_id, count) VALUES (%s, %s, %s, %d, %d)
            ON DUPLICATE KEY UPDATE count = count + %d",
            current_time('Y-m-d'),
            $module,
            $event,
            $object_id,
            $count,
            $count
        ));
    }

    /**
     * =================================================================
     * STOREFRONT
     * =================================================================
     */

    /**
     * The small tracker every module reports to (includes/js/wise-track.js).
     */
    public function enqueue_tracker()
    {
        if (!$this->should_track_current_user()) {
            return;
        }
        wp_enqueue_script('wisecampaign-track', WISECAMPAIGN_DIR_URL . 'includes/js/wise-track.js', [], WISECAMPAIGN_VERSION, true);
        /**
         * Filters the storefront tracker's config. wiseCampaign Pro adds `touch` (module => event): those
         * events are kept in the `cookie` first-party cookie for `days`, so a later order can credit them.
         *
         * @param array $config Tracker config.
         */
        wp_localize_script('wisecampaign-track', 'wiseTrackConfig', apply_filters('wisecampaign_analytics_tracker_config', [
            'url'    => rest_url('wisecampaign/v1/analytics/track'),
            'cookie' => '',
            'days'   => 0,
            'touch'  => (object) [],
        ]));
    }

    /**
     * Public: the storefront reports a batch of [module, event, object id?] events. sendBeacon posts JSON as text/plain.
     */
    public function track(WP_REST_Request $request)
    {
        $data = $request->get_json_params();
        if (empty($data)) {
            $data = json_decode($request->get_body(), true);
        }
        if (!is_array($data) || !is_array($data['events'] ?? null) || $this->is_bot() || !$this->get_settings()['enabled']) {
            return new WP_REST_Response(null, 204);
        }

        $counts = [];
        foreach (array_slice($data['events'], 0, 30) as $item) {
            $module = is_array($item) ? sanitize_key($item[0] ?? '') : '';
            $event = is_array($item) ? sanitize_key($item[1] ?? '') : '';
            // Only modules with objects may send one, so the table can't be filled with made-up ids
            $object_id = in_array($module, self::OBJECT_MODULES, true) ? absint($item[2] ?? 0) : 0;
            if (in_array($event, self::CLIENT_EVENTS[$module] ?? [], true) && Modules::is_enabled($module)) {
                $counts["{$module}|{$event}|{$object_id}"] = ($counts["{$module}|{$event}|{$object_id}"] ?? 0) + 1;
            }
        }
        foreach ($counts as $key => $count) {
            [$module, $event, $object_id] = explode('|', $key);
            $this->increment($module, $event, $count, (int) $object_id);
        }

        return new WP_REST_Response(null, 204);
    }

    /**
     * Counts an add to cart by a module that adds products itself. It sends wisecampaign_source (and,
     * for the product table, wisecampaign_object) with the add to cart request.
     */
    public function count_add_to_cart($cart_item_key, $product_id, $quantity, $variation_id = 0)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only flags on WooCommerce's add to cart request, which has no nonce; used only to count the event.
        $source = sanitize_key(wp_unslash($_REQUEST['wisecampaign_source'] ?? ''));
        if (!in_array($source, self::SOURCES, true) || !Modules::is_enabled($source) || $this->is_bot() || !$this->should_track_current_user()) {
            return;
        }
        $object_id = in_array($source, self::OBJECT_MODULES, true) ? absint($_REQUEST['wisecampaign_object'] ?? 0) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $this->increment($source, 'add_to_cart', max(1, (int) $quantity), $object_id);
    }

    /**
     * =================================================================
     * ADMIN
     * =================================================================
     */

    public function register_routes()
    {
        $can_manage = function () {
            return current_user_can('manage_options');
        };

        register_rest_route('wisecampaign/v1', '/analytics/track', [
            'methods'             => 'POST',
            'callback'            => [$this, 'track'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route('wisecampaign/v1', '/analytics/report', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_report'],
            'permission_callback' => $can_manage,
            'args'                => ['days' => ['default' => 30, 'sanitize_callback' => 'absint']],
        ]);
        // One module's numbers, for the card in that module's dashboard
        register_rest_route('wisecampaign/v1', '/analytics/module', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_module'],
            'permission_callback' => $can_manage,
            'args'                => ['module' => ['required' => true, 'type' => 'string', 'enum' => array_keys(Modules::PAGES)]],
        ]);
        register_rest_route('wisecampaign/v1', '/analytics/settings', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rest_save_settings'],
            'permission_callback' => $can_manage,
        ]);
    }

    public function rest_save_settings(WP_REST_Request $request)
    {
        $params = (array) $request->get_json_params();
        $settings = $this->get_settings();
        foreach (['enabled', 'excludeAdmins'] as $key) {
            if (isset($params[$key])) {
                $settings[$key] = (bool) $params[$key];
            }
        }
        update_option(self::SETTINGS_OPTION, $settings);

        // wiseBanner keeps its own copy of this switch
        $banner = get_option(BannerAnalytics::SETTINGS_OPTION, []);
        $banner = is_array($banner) ? $banner : [];
        $banner['excludeAdmins'] = $settings['excludeAdmins'];
        update_option(BannerAnalytics::SETTINGS_OPTION, $banner);

        return rest_ensure_response(['success' => true, 'settings' => $settings]);
    }

    /**
     * The last $days days up to today, and the same number of days before that.
     */
    private function ranges($days)
    {
        $today = new \DateTimeImmutable('now', wp_timezone());
        return [
            [
                'from' => $today->modify('-' . ($days - 1) . ' days')->format('Y-m-d'),
                'to'   => $today->format('Y-m-d'),
            ],
            [
                'from' => $today->modify('-' . (2 * $days - 1) . ' days')->format('Y-m-d'),
                'to'   => $today->modify('-' . $days . ' days')->format('Y-m-d'),
            ],
        ];
    }

    public function rest_report(WP_REST_Request $request)
    {
        $this->maybe_create_tables();
        $days = (int) $request->get_param('days');
        $days = in_array($days, self::RANGES, true) ? $days : 30;
        [$range, $previous] = $this->ranges($days);

        $current = $this->summarize($range['from'], $range['to']);
        $before = $this->summarize($previous['from'], $previous['to']);
        foreach ($current['modules'] as &$module) {
            $module['breakdown'] = null;
        }
        unset($module);

        /**
         * Filters the Analytics page report. wiseCampaign Pro adds numbers per discount rule and product
         * table (each module's `breakdown`).
         *
         * @param array $report The report.
         * @param array $range  from and to (Y-m-d) of the report's date range.
         */
        $report = apply_filters('wisecampaign_analytics_report', [
            'days'          => $days,
            'range'         => $range,
            'isPro'         => $this->pro_active(),
            // Orders and revenue are in the report (wiseCampaign Pro)
            'money'         => !empty($current['money']),
            'hasWc'         => function_exists('WC'),
            'since'         => get_option(self::SINCE_OPTION) ?: $range['to'],
            'modules'       => $current['modules'],
            'enabled'       => Modules::get_states(),
            'totals'        => $current['totals'],
            'previous'      => $before['totals'],
            'interactions'  => $current['interactions'],
            'previousInteractions' => $before['interactions'],
            'daily'         => $current['daily'],
            'settings'      => $this->get_settings(),
            'currency'      => $this->get_currency(),
        ], $range);

        $response = rest_ensure_response($report);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    /**
     * Whether wiseCampaign Pro is active, for the page header only.
     */
    private function pro_active()
    {
        return class_exists('\WISECAMPAIGNPRO\Classes\ProPluginLicense')
            && \WISECAMPAIGNPRO\Classes\ProPluginLicense::getInstance()->is_activated();
    }

    /**
     * One module's last 30 days and the period before, for its dashboard card.
     */
    public function rest_module(WP_REST_Request $request)
    {
        $this->maybe_create_tables();
        $id = $request->get_param('module');
        $days = 30;
        [$range, $previous] = $this->ranges($days);
        $since = get_option(self::SINCE_OPTION) ?: $range['to'];
        $current = $this->summarize($range['from'], $range['to']);

        $pick = function ($summary) use ($id) {
            foreach ($summary['modules'] as $module) {
                if ($module['id'] === $id) {
                    return $module;
                }
            }
            return null;
        };

        $response = rest_ensure_response([
            'module'     => $id,
            'days'       => $days,
            'isPro'      => $this->pro_active(),
            'money'      => !empty($current['money']),
            'enabled'    => Modules::is_enabled($id),
            'tracking'   => $this->get_settings()['enabled'],
            // The previous period only compares fairly when it was tracked too
            'comparable' => $previous['from'] >= $since,
            'current'    => $pick($current),
            'previous'   => $pick($this->summarize($previous['from'], $previous['to'])),
            'currency'   => $this->get_currency(),
            'url'        => admin_url('admin.php?page=wisecampaign_analytics'),
        ]);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    /**
     * Events per module, per day and in total for one date range. wiseCampaign Pro adds orders and
     * revenue (wisecampaign_analytics_summary).
     */
    private function summarize($from, $to)
    {
        global $wpdb;

        // Events per module (wiseBanner's come from its own table)
        $events = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare(
            "SELECT module, event, SUM(count) AS total FROM {$wpdb->prefix}wisecampaign_stats WHERE stat_date BETWEEN %s AND %s GROUP BY module, event",
            $from,
            $to
        ), ARRAY_A) as $row) {
            $events[$row['module']][$row['event']] = (int) $row['total'];
        }
        $banner_table = BannerAnalytics::table_name();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $banner_table)) === $banner_table) {
            foreach ((array) $wpdb->get_results($wpdb->prepare(
                "SELECT event, SUM(count) AS total FROM {$wpdb->prefix}wc_banner_stats WHERE stat_date BETWEEN %s AND %s AND event IN ('view', 'click') GROUP BY event",
                $from,
                $to
            ), ARRAY_A) as $row) {
                $events['banner'][$row['event']] = (int) $row['total'];
            }
        }

        $modules = [];
        foreach (array_keys(Modules::PAGES) as $id) {
            $e = $events[$id] ?? [];
            $modules[] = [
                'id'        => $id,
                'events'    => (object) $e,
                'addToCart' => $e['add_to_cart'] ?? 0,
            ];
        }

        // Daily series with every date present, so the chart has no gaps
        $daily = [];
        $cursor = new \DateTimeImmutable($from, wp_timezone());
        $end = new \DateTimeImmutable($to, wp_timezone());
        while ($cursor <= $end) {
            $daily[$cursor->format('Y-m-d')] = ['date' => $cursor->format('Y-m-d'), 'interactions' => 0];
            $cursor = $cursor->modify('+1 day');
        }
        foreach ((array) $wpdb->get_results($wpdb->prepare(
            "SELECT stat_date, SUM(count) AS total FROM {$wpdb->prefix}wisecampaign_stats WHERE stat_date BETWEEN %s AND %s GROUP BY stat_date",
            $from,
            $to
        ), ARRAY_A) as $row) {
            if (isset($daily[$row['stat_date']])) {
                $daily[$row['stat_date']]['interactions'] = (int) $row['total'];
            }
        }

        $interactions = 0;
        foreach ($events as $module_events) {
            $interactions += array_sum($module_events);
        }

        /**
         * Filters one date range's summary. wiseCampaign Pro adds orders and revenue per module, store
         * totals and revenue per day, and sets `money`.
         *
         * @param array  $summary modules, totals (null without orders), interactions, daily, money.
         * @param string $from    First day (Y-m-d).
         * @param string $to      Last day (Y-m-d).
         */
        return apply_filters('wisecampaign_analytics_summary', [
            'modules'      => $modules,
            'totals'       => null,
            'interactions' => $interactions,
            'daily'        => array_values($daily),
            'money'        => false,
        ], $from, $to);
    }

    private function get_currency()
    {
        return function_exists('get_woocommerce_currency_symbol') ? [
            // Some symbols come with a non-breaking space (৳&nbsp;); the position setting adds spacing
            'symbol'      => trim(html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'), " \u{00A0}"),
            'position'    => get_option('woocommerce_currency_pos', 'left'),
            'decimals'    => wc_get_price_decimals(),
            'decimalSep'  => wc_get_price_decimal_separator(),
            'thousandSep' => wc_get_price_thousand_separator(),
        ] : ['symbol' => '$', 'position' => 'left', 'decimals' => 2, 'decimalSep' => '.', 'thousandSep' => ','];
    }
}
