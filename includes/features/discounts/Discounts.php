<?php

namespace WISECAMPAIGN\Features\Discounts;

use WISECAMPAIGN\Traits\SingletonTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Starts Discount Manager once every plugin is loaded.
 */
class Discounts
{
    use SingletonTrait;

    public function __construct()
    {
        add_action('plugins_loaded', [$this, 'boot'], 20);
    }

    public function boot()
    {
        // wiseCampaign Pro before 2.4.0 runs a Discount Manager of its own, with every discount type.
        // Running both would discount the cart twice, so the older one keeps the job until Pro is updated.
        if (class_exists('\WISECAMPAIGNPRO\Classes\DiscountApplier', false)) {
            return;
        }

        DiscountManager::getInstance();
        DiscountApplier::getInstance();
        GlobalPromotions::getInstance();
    }
}
