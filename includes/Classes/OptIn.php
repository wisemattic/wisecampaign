<?php

namespace WISECAMPAIGN\Classes;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Name, icon and text of the Freemius opt-in screen.
 */
class OptIn
{
    const EXISTING_OPTION = 'wisecampaign_existing_install';

    private static $instance;

    public static function getInstance()
    {
        if (!isset(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $this->note_existing_install();

        // Not started while wiseCampaign Pro is active
        if (!function_exists('wisecampaign_fs')) {
            return;
        }

        $fs = wisecampaign_fs();
        // The full name from the plugin header does not fit on the screen
        $fs->add_filter('plugin_title', [$this, 'title']);
        $fs->add_filter('plugin_icon', [$this, 'icon']);
        $fs->add_filter('connect-header', [$this, 'header']);
        $fs->add_filter('connect-header_on-update', [$this, 'header']);
        $fs->add_filter('connect_message', [$this, 'message']);
        $fs->add_filter('connect_message_on_update', [$this, 'message']);

        if (get_option(self::EXISTING_OPTION)) {
            $fs->skip_connection();
            delete_option(self::EXISTING_OPTION);
        }
    }

    /**
     * Until the opt-in is answered, the SDK hides the plugin's menu behind it. Stores that already ran
     * wiseCampaign (up to 2.4.0, with Appsero) keep their menu: the opt-in counts as skipped for them,
     * and they can still opt in from the Plugins page. Nothing is sent. The note waits in the database
     * while wiseCampaign Pro is active.
     */
    private function note_existing_install()
    {
        if (get_option('wisecampaign_appsero_removed')) {
            return;
        }

        // Written when 2.4.0 or older ran; a new install does not have it yet at this point
        if (get_option('wisecampaign_banner_table_version') !== false) {
            update_option(self::EXISTING_OPTION, 1);
        }
        Uninstaller::remove_appsero_data();
    }

    /**
     * Whether the opt-in screen takes the place of the Getting Started page in this request.
     */
    public static function is_showing()
    {
        return function_exists('wisecampaign_fs') && wisecampaign_fs()->is_activation_mode() && wisecampaign_fs()->is_activation_page();
    }

    public function title()
    {
        return 'wiseCampaign';
    }

    public function icon()
    {
        return plugin_dir_path(dirname(__DIR__)) . 'images/fe/wisecampaign-icon.png';
    }

    public function header()
    {
        return '<h2>' . esc_html__('Help us improve wiseCampaign', 'wisecampaign') . '</h2>';
    }

    public function message()
    {
        return esc_html__('Share your name, email address and basic details about your site to help us fix problems sooner. We may email you about updates, tips and offers.', 'wisecampaign')
            . '<br><br>' . esc_html__('You can skip this. Every feature works the same.', 'wisecampaign');
    }
}
