<?php
// Exit if accessed directly
// Ensure that this code runs only when the plugin is uninstalled
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    die;
}

function wisecampaign_uninstall() {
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
}

// Execute the uninstall logic
wisecampaign_uninstall();
