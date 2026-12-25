/**
 * wiseCampaign Discount Manager: places the cart banner above the WooCommerce Blocks cart
 * and checkout, which render in the browser. The banner HTML comes from
 * GlobalPromotions::enqueue_blocks_banner() (wiseDiscountCartNotice.html).
 */
(function () {
    'use strict';

    var data = window.wiseDiscountCartNotice;
    if (!data || !data.html) {
        return;
    }

    // Where the banner goes, first visible match wins
    var TARGETS = [
        '.wp-block-woocommerce-cart',
        '.wp-block-woocommerce-checkout',
        '.wc-block-cart',
        '.wc-block-checkout',
        '.wc-block-components-main',
        '.woocommerce-cart-form',
        '.woocommerce-checkout',
        '.page-content',
        'main .entry-content',
        '.entry-content > *:first-child',
        '.entry-content',
        'article',
        'main'
    ];

    // A theme that hides the banner would make it come back forever, so stop after a while
    var MAX_TRIES = 30;
    var tries = 0;

    function isShown() {
        var existing = document.querySelector('.wise-promo-banner-container');
        return !!(existing && existing.offsetParent !== null);
    }

    function inject() {
        if (isShown() || tries >= MAX_TRIES) {
            return;
        }
        tries++;

        // Hidden or orphaned copies
        document.querySelectorAll('.wise-promo-banner-container').forEach(function (banner) {
            banner.remove();
        });

        for (var i = 0; i < TARGETS.length; i++) {
            var target = document.querySelector(TARGETS[i]);
            if (target && target.offsetParent !== null) {
                target.insertAdjacentHTML('beforebegin', data.html);
                return;
            }
        }

        document.body.insertAdjacentHTML('afterbegin', data.html);
    }

    // The blocks render a moment after load and may re-render later
    var queued = false;
    function schedule() {
        if (queued) {
            return;
        }
        queued = true;
        setTimeout(function () {
            queued = false;
            inject();
        }, 100);
    }

    function start() {
        schedule();
        setTimeout(schedule, 1000);
        setTimeout(schedule, 2000);
        if (window.MutationObserver) {
            new MutationObserver(function () {
                if (!isShown()) {
                    schedule();
                }
            }).observe(document.body, { childList: true, subtree: true });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
