<?php

namespace WISECAMPAIGN\Classes;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Removes the plugin's data when it is deleted.
 *
 * There is no uninstall.php on purpose: WordPress would run only that file, and Freemius would never
 * learn that the plugin was deleted.
 */
class Uninstaller
{
    public static function run()
    {
        global $wpdb;

        // Banner templates
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wc_banners" );

        // wiseBanner analytics
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wc_banner_stats" );
        delete_option( 'wisecampaign_banner_stats_db_version' );
        delete_option( 'wc-wisebanner-v2-analytics' );

        // The banner table is only created when this version flag is missing, so a reinstall needs it gone
        delete_option( 'wisecampaign_banner_table_version' );

        // Store-wide analytics
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wisecampaign_stats" );
        // wiseCampaign Pro also uses the orders per module (kept by Pro since 2.4.0, by this plugin
        // before) and the discount rules, so they stay while Pro is installed. Pro recreates the
        // orders table when its flag is gone.
        if ( ! file_exists( WP_PLUGIN_DIR . '/wisecampaign-pro/wisecampaign-pro.php' ) ) {
            $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wisecampaign_orders" );
            delete_option( 'wisecampaign_pro_orders_db_version' );

            // Discount Manager rules
            $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wc_discounts" );
            delete_option( 'wisecampaign_discounts_db' );
        }
        delete_option( 'wisecampaign_analytics_db_version' );
        delete_option( 'wisecampaign_analytics_since' );
        delete_option( 'wisecampaign_analytics_settings' );

        // Module on/off switches
        delete_option( 'wisecampaign_modules' );
        delete_option( 'wisecampaign_live_defaults' );

        self::remove_appsero_data();
        delete_option('wisecampaign_appsero_removed');
        delete_option(OptIn::EXISTING_OPTION);
    }

    /**
     * Clears what the Appsero SDK (up to 2.4.0) left behind: its weekly event and its answers.
     * A "yes" to Appsero is not carried over; Freemius asks again.
     */
    public static function remove_appsero_data()
    {
        if (get_option('wisecampaign_appsero_removed')) {
            return;
        }

        wp_clear_scheduled_hook('wisecampaign_tracker_send_event');
        foreach (['allow_tracking', 'tracking_notice', 'tracking_last_send', 'tracking_skipped'] as $name) {
            delete_option('wisecampaign_' . $name);
        }

        update_option('wisecampaign_appsero_removed', 1);
    }
}
