<?php

namespace WISECAMPAIGN\Classes;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Storefront features start switched off on new installs: the store owner designs them first
 * and turns each one on when it is ready.
 *
 * Before 2.2.1 the stock bar and sales notifications counted as on when their on/off setting
 * had never been saved. Stores that already ran wiseCampaign keep what their visitors see:
 * once, after the update, that "on" is saved for them before the new default applies.
 */
class LiveDefaults
{
    const OPTION = 'wisecampaign_live_defaults';
    const VERSION = 1;

    public static function maybe_upgrade()
    {
        if ((int) get_option(self::OPTION, 0) >= self::VERSION) {
            return;
        }

        if (self::is_existing_install()) {
            if (get_option('wc-stockbar-status') === false) {
                update_option('wc-stockbar-status', ['stockBarEnabled' => true]);
            }

            $notifications = get_option('wisecampaign_sales_notification_settings', false);
            if ($notifications === false) {
                update_option('wisecampaign_sales_notification_settings', ['enabled' => '1']);
            } elseif (is_array($notifications) && !isset($notifications['enabled'])) {
                $notifications['enabled'] = '1';
                update_option('wisecampaign_sales_notification_settings', $notifications);
            }
        }

        update_option(self::OPTION, self::VERSION);
    }

    /**
     * Whether wiseCampaign was installed here before (each of these is written on activation
     * or when a module is first used).
     */
    private static function is_existing_install()
    {
        foreach (['wisecampaign_banner_table_version', 'wc-wisebanner-v2-active', 'wc-stockbar-1', 'wisecampaign_sales_notification_settings', 'wisecampaign_modules'] as $option) {
            if (get_option($option) !== false) {
                return true;
            }
        }
        return false;
    }
}
