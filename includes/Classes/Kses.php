<?php

namespace WISECAMPAIGN\Classes;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Allowed HTML for wp_kses() on markup the plugin builds itself: post HTML, product images with
 * their srcset, and the inline SVG icons.
 */
class Kses
{
    /**
     * SVG elements and attributes the plugin's icons use.
     */
    public static function svg()
    {
        $common = [
            'class' => true, 'style' => true, 'id' => true, 'role' => true, 'aria-hidden' => true, 'aria-label' => true,
            'fill' => true, 'fill-rule' => true, 'clip-rule' => true, 'opacity' => true, 'transform' => true,
            'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true,
            'stroke-dasharray' => true, 'stroke-dashoffset' => true,
        ];
        return [
            'svg'      => $common + ['xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'focusable' => true, 'preserveaspectratio' => true],
            'g'        => $common,
            'path'     => $common + ['d' => true],
            'line'     => $common + ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true],
            'circle'   => $common + ['cx' => true, 'cy' => true, 'r' => true],
            'ellipse'  => $common + ['cx' => true, 'cy' => true, 'rx' => true, 'ry' => true],
            'rect'     => $common + ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true],
            'polyline' => $common + ['points' => true],
            'polygon'  => $common + ['points' => true],
            'title'    => [],
        ];
    }

    /**
     * Post HTML plus responsive image attributes and SVG icons.
     */
    public static function markup()
    {
        static $tags = null;
        if ($tags === null) {
            $tags = wp_kses_allowed_html('post');
            $tags['img'] = array_merge($tags['img'] ?? [], [
                'srcset' => true, 'sizes' => true, 'decoding' => true, 'fetchpriority' => true,
            ]);
            $tags = array_merge($tags, self::svg());
        }
        return $tags;
    }
}
