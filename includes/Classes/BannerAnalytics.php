<?php
namespace WISECAMPAIGN\Classes;

use WISECAMPAIGN\Traits\SingletonTrait;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Privacy-friendly analytics for wiseBanner.
 *
 * Stores daily aggregate counts per banner template, event and device type.
 * No IP addresses, user IDs or per-visitor rows are recorded. Orders bought after a
 * banner click (the "conversion" rows, with revenue) are recorded by wiseCampaign Pro
 * in this table and added to the report through wisecampaign_banner_analytics.
 */
class BannerAnalytics
{
    use SingletonTrait;

    const DB_VERSION = '1.0.0';
    const DB_VERSION_OPTION = 'wisecampaign_banner_stats_db_version';
    const SETTINGS_OPTION = 'wc-wisebanner-v2-analytics';

    // Events the storefront may report. "conversion" rows come from wiseCampaign Pro.
    const CLIENT_EVENTS = ['view', 'visitor', 'click', 'copy', 'close'];
    const DEVICES = ['desktop', 'tablet', 'mobile'];
    // Popup stats are stored under "popup-<template id>".
    const POPUP_PREFIX = 'popup-';
    const RANGES = [7, 30, 90, 365];

    public function __construct()
    {
        add_action('init', [$this, 'maybe_create_table']);
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public static function table_name()
    {
        global $wpdb;
        return $wpdb->prefix . 'wc_banner_stats';
    }

    public function maybe_create_table()
    {
        if (get_option(self::DB_VERSION_OPTION) === self::DB_VERSION) {
            return;
        }

        global $wpdb;
        $table = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            stat_date date NOT NULL,
            banner_id varchar(100) NOT NULL,
            event varchar(20) NOT NULL,
            device varchar(10) NOT NULL DEFAULT 'desktop',
            count bigint(20) unsigned NOT NULL DEFAULT 0,
            revenue decimal(19,4) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY stat_key (stat_date,banner_id,event,device),
            KEY stat_date (stat_date)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
    }

    public function get_settings()
    {
        $settings = get_option(self::SETTINGS_OPTION, []);
        return [
            'excludeAdmins' => isset($settings['excludeAdmins']) ? (bool) $settings['excludeAdmins'] : true
        ];
    }

    /**
     * Whether visits by the current user should be counted.
     */
    public function should_track_current_user()
    {
        $settings = $this->get_settings();
        return !($settings['excludeAdmins'] && current_user_can('manage_options'));
    }

    /**
     * Tracking config passed to the storefront script.
     */
    public function get_storefront_config()
    {
        /**
         * Filters the banner tracking config. wiseCampaign Pro adds `cookie` and `attributionDays`:
         * a click is kept in that first-party cookie, so the order that follows can be credited.
         *
         * @param array $config Tracking config.
         */
        return apply_filters('wisecampaign_banner_tracking_config', [
            'enabled' => $this->should_track_current_user(),
            'url' => rest_url('wisecampaign/v1/banner-v2/track'),
            'cookie' => '',
            'attributionDays' => 0
        ]);
    }

    public function register_routes()
    {
        $namespace = 'wisecampaign/v1';
        $can_manage = function () {
            return current_user_can('manage_options');
        };

        // Public: storefront visitors report impressions and interactions.
        register_rest_route($namespace, '/banner-v2/track', [
            'methods' => 'POST',
            'callback' => [$this, 'track'],
            'permission_callback' => '__return_true'
        ]);

        register_rest_route($namespace, '/banner-v2/analytics', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_analytics'],
                'permission_callback' => $can_manage,
                'args' => [
                    'days' => [
                        'default' => 30,
                        'sanitize_callback' => 'absint'
                    ]
                ]
            ],
            [
                'methods' => 'DELETE',
                'callback' => [$this, 'reset_analytics'],
                'permission_callback' => $can_manage
            ]
        ]);

        register_rest_route($namespace, '/banner-v2/analytics/settings', [
            'methods' => 'POST',
            'callback' => [$this, 'update_settings'],
            'permission_callback' => $can_manage
        ]);
    }

    public function track(WP_REST_Request $request)
    {
        // sendBeacon posts the JSON as text/plain, so fall back to the raw body.
        $data = $request->get_json_params();
        if (empty($data)) {
            $data = json_decode($request->get_body(), true);
        }
        if (!is_array($data)) {
            return new WP_REST_Response(null, 400);
        }

        $event = isset($data['event']) ? sanitize_key($data['event']) : '';
        $banner_id = isset($data['bannerId']) ? sanitize_key($data['bannerId']) : '';
        $device = isset($data['device']) ? sanitize_key($data['device']) : 'desktop';

        if (!in_array($event, self::CLIENT_EVENTS, true)) {
            return new WP_REST_Response(null, 400);
        }

        // Only count events for the bar or popup that is actually live.
        if (!in_array($banner_id, $this->live_banner_ids(), true)) {
            return new WP_REST_Response(null, 204);
        }

        if ($this->is_bot()) {
            return new WP_REST_Response(null, 204);
        }

        if (!in_array($device, self::DEVICES, true)) {
            $device = 'desktop';
        }

        $this->increment($event, $banner_id, $device);

        return new WP_REST_Response(null, 204);
    }

    /**
     * Analytics id of the live popup. The prefix keeps popup numbers apart from the bar's
     * when both use the same template.
     */
    public static function popup_banner_id($template_id)
    {
        return self::POPUP_PREFIX . sanitize_key($template_id);
    }

    private function active_bar_id()
    {
        $active = get_option('wc-wisebanner-v2-active', []);
        return !empty($active['isActive']) && !empty($active['id']) ? sanitize_key($active['id']) : '';
    }

    private function active_popup_id()
    {
        if (!class_exists(WiseBannerV2::class) || !WiseBannerV2::getInstance()->is_popup_live()) {
            return '';
        }
        $popup = get_option(WiseBannerV2::POPUP_OPTION, []);
        return self::popup_banner_id($popup['id']);
    }

    private function live_banner_ids()
    {
        return array_values(array_filter([$this->active_bar_id(), $this->active_popup_id()]));
    }

    private function is_bot()
    {
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        if ($user_agent === '') {
            return true;
        }
        return (bool) preg_match('/bot|crawl|spider|slurp|mediapartners|facebookexternalhit|embedly|quora link preview|whatsapp|headless|lighthouse|pingdom|uptime/i', $user_agent);
    }

    private function increment($event, $banner_id, $device, $count = 1)
    {
        global $wpdb;
        $this->maybe_create_table();

        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$wpdb->prefix}wc_banner_stats (stat_date, banner_id, event, device, count)
                VALUES (%s, %s, %s, %s, %d)
                ON DUPLICATE KEY UPDATE count = count + %d",
                current_time('Y-m-d'),
                $banner_id,
                $event,
                $device,
                $count,
                $count
            )
        );
    }

    /* ---------------------------------------------------------------------
     * Admin endpoints
     * ------------------------------------------------------------------- */

    public function get_analytics(WP_REST_Request $request)
    {
        global $wpdb;
        $this->maybe_create_table();

        $days = (int) $request->get_param('days');
        if (!in_array($days, self::RANGES, true)) {
            $days = 30;
        }

        $today = new \DateTimeImmutable('now', wp_timezone());
        $to = $today->format('Y-m-d');
        $from = $today->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $prev_to = $today->modify('-' . $days . ' days')->format('Y-m-d');
        $prev_from = $today->modify('-' . (2 * $days - 1) . ' days')->format('Y-m-d');

        // conversion and revenue stay 0 unless wiseCampaign Pro fills them in (see the filter below)
        $empty_counts = array_fill_keys(self::CLIENT_EVENTS, 0) + ['conversion' => 0, 'revenue' => 0.0];

        // Daily series with every date present, so charts have no gaps.
        $daily = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = $today->modify('-' . $i . ' days')->format('Y-m-d');
            $daily[$date] = ['date' => $date] + $empty_counts;
        }

        $totals = $empty_counts;
        $devices = array_fill_keys(self::DEVICES, $empty_counts);
        $templates = [];

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT stat_date, banner_id, event, device, SUM(count) AS total
                FROM {$wpdb->prefix}wc_banner_stats
                WHERE stat_date BETWEEN %s AND %s AND event <> 'conversion'
                GROUP BY stat_date, banner_id, event, device",
                $from,
                $to
            ),
            ARRAY_A
        );

        foreach ((array) $rows as $row) {
            $event = $row['event'];
            if (!in_array($event, self::CLIENT_EVENTS, true)) {
                continue;
            }
            $count = (int) $row['total'];
            $device = in_array($row['device'], self::DEVICES, true) ? $row['device'] : 'desktop';
            $banner_id = $row['banner_id'];

            $totals[$event] += $count;

            if (isset($daily[$row['stat_date']])) {
                $daily[$row['stat_date']][$event] += $count;
            }

            $devices[$device][$event] += $count;

            if (!isset($templates[$banner_id])) {
                $templates[$banner_id] = ['id' => $banner_id] + $empty_counts;
            }
            $templates[$banner_id][$event] += $count;
        }

        $previous = $empty_counts;
        $previous_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT event, SUM(count) AS total
                FROM {$wpdb->prefix}wc_banner_stats
                WHERE stat_date BETWEEN %s AND %s AND event <> 'conversion'
                GROUP BY event",
                $prev_from,
                $prev_to
            ),
            ARRAY_A
        );
        foreach ((array) $previous_rows as $row) {
            if (in_array($row['event'], self::CLIENT_EVENTS, true)) {
                $previous[$row['event']] += (int) $row['total'];
            }
        }

        $active = get_option('wc-wisebanner-v2-active', []);

        /**
         * Filters the banner analytics report. wiseCampaign Pro adds the orders bought after a banner
         * click (conversion and revenue in totals, previous, daily, devices and templates) and sets `money`.
         *
         * @param array $report   The report (daily and templates keyed by date and banner id).
         * @param array $previous from and to (Y-m-d) of the period before.
         */
        $report = apply_filters('wisecampaign_banner_analytics', [
            'range' => ['days' => $days, 'from' => $from, 'to' => $to],
            'money' => false,
            'totals' => $totals,
            'previous' => $previous,
            'daily' => $daily,
            'devices' => $devices,
            'templates' => $templates,
        ], ['from' => $prev_from, 'to' => $prev_to]);

        $templates = array_values($report['templates']);
        usort($templates, function ($a, $b) {
            return $b['view'] <=> $a['view'];
        });

        return rest_ensure_response([
            'range' => $report['range'],
            'money' => !empty($report['money']),
            'totals' => $report['totals'],
            'previous' => $report['previous'],
            'daily' => array_values($report['daily']),
            'devices' => $report['devices'],
            'templates' => $templates,
            'activeBannerId' => isset($active['id']) ? sanitize_key($active['id']) : '',
            'activePopupId' => $this->active_popup_id(),
            'popupPrefix' => self::POPUP_PREFIX,
            'trackingSince' => $wpdb->get_var("SELECT MIN(stat_date) FROM {$wpdb->prefix}wc_banner_stats"),
            'settings' => $this->get_settings(),
            'hasWooCommerce' => function_exists('get_woocommerce_currency'),
            'currency' => $this->get_currency()
        ]);
    }

    private function get_currency()
    {
        if (!function_exists('get_woocommerce_currency')) {
            return null;
        }
        return [
            'code' => get_woocommerce_currency(),
            'symbol' => html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'),
            'position' => get_option('woocommerce_currency_pos', 'left'),
            'decimals' => function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2
        ];
    }

    public function reset_analytics()
    {
        global $wpdb;
        $this->maybe_create_table();
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}wc_banner_stats");

        return rest_ensure_response(['success' => true]);
    }

    public function update_settings(WP_REST_Request $request)
    {
        $params = $request->get_json_params();
        $settings = $this->get_settings();

        if (isset($params['excludeAdmins'])) {
            $settings['excludeAdmins'] = (bool) $params['excludeAdmins'];
        }
        update_option(self::SETTINGS_OPTION, $settings);

        return rest_ensure_response($settings);
    }
}
