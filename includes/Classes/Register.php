<?php

namespace WISECAMPAIGN\Classes;

if (!defined('ABSPATH')) {
    exit;
}

use WISECAMPAIGN\Traits\SingletonTrait;


class Register
{
    use SingletonTrait;

    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'wisecampaign_pages_enqueue_scripts']);
    }

    function wisecampaign_pages_enqueue_scripts($hook)
    {
        // Load dashboard CSS for the main dashboard page
        if (strpos($hook, 'wisecampaign_menu') !== false || strpos($hook, 'wisecampaign_banner') !== false) {
            wp_enqueue_style('wisecampaign-dashboard-style', WISECAMPAIGN_DIR_URL . 'includes/css/wisecart-admin-settings.css', [], WISECAMPAIGN_VERSION);
        }
    }

    public function get_pro_status()
    {
        // For demonstration, we'll assume the pro version is always active.
        // In a real scenario, you would check the actual license status.
        $is_pro_active = false;
        $has_pro_installed = is_plugin_active('wisecampaign-pro/wisecampaign-pro.php'); // Replace with actual check

        if ($has_pro_installed && class_exists('WISECAMPAIGNPRO\Classes\ProPluginLicense')) {
            $is_pro_active = \WISECAMPAIGNPRO\Classes\ProPluginLicense::getInstance()->is_activated();
        }


        return $is_pro_active;
    }
}
