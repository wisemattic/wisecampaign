<?php

namespace WISECAMPAIGN\Classes;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Fonts bundled with the plugin in assets/fonts (SIL Open Font License, Latin and Latin Extended), so no font is
 * loaded from Google or any other outside server.
 */
class Fonts
{
    /** Font family => stylesheet in assets/fonts */
    const FILES = [
        'Inter'     => 'inter',
        'Poppins'   => 'poppins',
        'Roboto'    => 'roboto',
        'Open Sans' => 'open-sans',
        'Lato'      => 'lato',
    ];

    /**
     * Registers the stylesheet of a bundled font family and returns its handle, or '' for an unknown family.
     * Pass the handle as a dependency, or enqueue it with enqueue().
     */
    public static function register($family)
    {
        if (!isset(self::FILES[$family])) {
            return '';
        }
        $handle = 'wisecampaign-font-' . self::FILES[$family];
        if (!wp_style_is($handle, 'registered')) {
            wp_register_style($handle, WISECAMPAIGN_DIR_URL . 'assets/fonts/' . self::FILES[$family] . '.css', [], WISECAMPAIGN_VERSION);
        }
        return $handle;
    }

    public static function enqueue($family)
    {
        $handle = self::register($family);
        if ($handle !== '') {
            wp_enqueue_style($handle);
        }
        return $handle;
    }
}
