/**
 * WiseCart Frontend JavaScript
 *
 * @package WISECAMPAIGN
 */

jQuery(document).ready(function($) {
    'use strict';

    // State management
    let isCartOpen = false;
    let checkoutForm = null;     // the drawer's checkout form, once WooCommerce's checkout script runs on it
    let checkoutScript = null;   // promise: WooCommerce's checkout script has loaded and started
    let checkoutLoading = false;

    // Check if success message should be displayed on page load
    if (sessionStorage.getItem('wisecart_order_success') === 'true') {
        sessionStorage.removeItem('wisecart_order_success');
        setTimeout(() => {
            if (wiseCartData?.successSettings?.enabled) {
                showSuccessMessage();
            }
        }, 500);
    }

    /**
     * Reports to WiseCampaign Analytics (includes/js/wise-track.js)
     */
    function trackEvent(event) {
        (window.wiseTrackQueue = window.wiseTrackQueue || []).push(['wisecart', event]);
    }

    /**
     * Initialize cart trigger functionality
     */
    function initCartTrigger() {
        $(document).on('click', '.wisecart-trigger', function(e) {
            e.preventDefault();
            openCart();
        });
    }

    /**
     * Open cart function. With view "checkout" the drawer goes straight to its checkout form.
     */
    function openCart(view) {
        if (isCartOpen) {
            return;
        }

        isCartOpen = true;
        $('body').addClass('wisecart-open');
        trackEvent('open');

        // Bind close events
        bindCloseEvents();

        // Load cart content fresh every time
        loadCartContent(view === 'checkout' && wiseCartData.replaceCheckout ? loadCheckoutContent : null);
    }

    /**
     * Close cart function
     */
    function closeCart() {
        isCartOpen = false;
        $('body').removeClass('wisecart-open');
        showCartView(); // the drawer opens on the cart next time
    }

    /**
     * Cart or checkout in the drawer. A class on the drawer decides (wisecart.css), so it holds
     * while the cart is drawn again.
     */
    function showCartView() {
        $('#wisecart-container').removeClass('wisecart-view-checkout');
    }

    function showCheckoutView() {
        $('#wisecart-container').addClass('wisecart-view-checkout');
    }

    /**
     * Draws the cart in the drawer. The checkout form stays as it is: WooCommerce's checkout script
     * is bound to it, so that form is loaded once and then refreshed.
     */
    function renderCart(html) {
        const $container = $('#wisecart-container');
        $container.children().not('#wisecart-checkout-content').remove();
        $container.prepend(html);
    }

    /**
     * Back to cart: the checkout may have changed it (a coupon, the shipping), so it is drawn again.
     */
    function backToCart() {
        showCartView();
        $(document.body).trigger('wc_fragment_refresh');
    }

    /**
     * The checkout page, for when the drawer can't show the checkout.
     */
    function goToCheckoutPage() {
        window.location.href = wiseCartData.checkoutPageUrl || wiseCartData.checkoutUrl;
    }

    /**
     * Bind close events
     */
    function bindCloseEvents() {
        $(document).off('click.wisecart', '.wisecart-overlay').on('click.wisecart', '.wisecart-overlay', closeCart);
        $(document).off('click.wisecart', '.wisecart-close, .wisecart-close-btn').on('click.wisecart', '.wisecart-close, .wisecart-close-btn', closeCart);
        $(document).off('keydown.wisecart').on('keydown.wisecart', function(e) {
            if (e.keyCode === 27 && isCartOpen) {
                closeCart();
            }
        });
    }

    /**
     * Load cart content via AJAX, then run onLoaded if given
     */
    function loadCartContent(onLoaded) {
        renderCart('<div class="wisecart-loading">Loading cart...</div>');

        $.ajax({
            url: wiseCartData.ajax_url,
            type: 'POST',
            data: {
                action: 'get_wisecart_content',
                nonce: wiseCartData.nonce
            },
            success: function(response) {
                if (response.success && response.data.data) {
                    renderCart(response.data.data);
                    bindCartEvents();
                    if (onLoaded) {
                        onLoaded();
                    }
                } else {
                    renderCart('<div class="wisecart-error">Failed to load cart content</div>');
                }
            },
            error: function() {
                renderCart('<div class="wisecart-error">Network error. Please try again.</div>');
            }
        });
    }

    /**
     * Runs WooCommerce's checkout script, once per page (wiseCart.php prints it without running it).
     * It binds to the checkout form it finds, so the drawer's form must be in the page first.
     */
    function loadCheckoutScript() {
        if (checkoutScript) {
            return checkoutScript;
        }
        const deferred = $.Deferred();
        checkoutScript = deferred.promise();
        const tag = document.getElementById('wc-checkout-js');
        const src = tag && tag.getAttribute('data-wisecart-src');
        if (!src || typeof wc_checkout_params === 'undefined') {
            deferred.reject();
            return checkoutScript;
        }
        const script = document.createElement('script');
        script.src = src;
        // The script starts on jQuery's ready queue; this runs after it
        script.onload = () => $(() => deferred.resolve());
        script.onerror = () => deferred.reject();
        document.body.appendChild(script);
        return checkoutScript;
    }

    /**
     * Shows the checkout in the drawer. WooCommerce's own checkout script runs it, so totals follow
     * the shipping and address and payment methods work as on the checkout page.
     */
    function loadCheckoutContent() {
        if (!wiseCartData.replaceCheckout) {
            window.location.href = wiseCartData.checkoutUrl;
            return;
        }

        let $checkoutContainer = $('#wisecart-checkout-content');
        if (!$checkoutContainer.length) {
            $checkoutContainer = $('<div id="wisecart-checkout-content"></div>').appendTo('#wisecart-container');
        }
        showCheckoutView();

        if (checkoutForm) {
            if ($.contains(document, checkoutForm)) {
                // Loaded before: WooCommerce brings totals, shipping and payment up to date with the cart
                $(document.body).trigger('update_checkout');
            } else {
                // WooCommerce replaced the form (it does when the session ends); its script can't bind again
                goToCheckoutPage();
            }
            return;
        }

        if (checkoutLoading) {
            return;
        }
        checkoutLoading = true;
        $checkoutContainer.html('<div class="wisecart-loading">Loading checkout...</div>');

        $.ajax({
            url: wiseCartData.ajax_url,
            type: 'POST',
            data: {
                action: 'wisecart_load_checkout',
                nonce: wiseCartData.loadCheckoutNonce
            },
            timeout: 15000,
            success: function(response) {
                const html = response && response.data && response.data.html;
                if (!html) {
                    goToCheckoutPage();
                    return;
                }
                const backButton = '<div class="wisecart-checkout-header"><button class="wisecart-back-btn" type="button">← Back to Cart</button></div>';
                $checkoutContainer.html(backButton + html);

                // No form: a message instead, such as an empty cart
                const form = $checkoutContainer.find('form.checkout')[0];
                if (!form) {
                    checkoutLoading = false;
                    return;
                }
                loadCheckoutScript().then(function() {
                    checkoutForm = form;
                    checkoutLoading = false;
                    bindCheckoutEvents($(form));
                    // Country, state and address labels as on the checkout page, then totals for this cart
                    $(document.body).trigger('wc_address_i18n_ready').trigger('update_checkout');
                }, goToCheckoutPage);
            },
            error: goToCheckoutPage
        });
    }

    /**
     * Bind cart events
     */
    function bindCartEvents() {
        $(document).off('click.wisecart', '.wisecart-checkout-button').on('click.wisecart', '.wisecart-checkout-button', function(e) {
            trackEvent('checkout');
            if (wiseCartData.replaceCheckout) {
                e.preventDefault();
                loadCheckoutContent();
            }
        });

        $(document).off('change.wisecart', '.wisecart-body input.qty').on('change.wisecart', '.wisecart-body input.qty', function() {
            updateCartItem($(this));
        });

        $(document).off('click.wisecart', '.wisecart-body a.remove').on('click.wisecart', '.wisecart-body a.remove', function(e) {
            e.preventDefault();
            removeCartItem($(this));
        });

        // The coupon field sits inside the cart form, so its button and Enter key apply it
        $(document).off('click.wisecart', '.wisecart-apply-coupon-btn').on('click.wisecart', '.wisecart-apply-coupon-btn', function(e) {
            e.preventDefault();
            applyCoupon($(this).closest('.wisecart-coupon-form'));
        });

        $(document).off('keydown.wisecart', '.wisecart-coupon-form input').on('keydown.wisecart', '.wisecart-coupon-form input', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                applyCoupon($(this).closest('.wisecart-coupon-form'));
            }
        });

        // The − and + next to each quantity; a short pause lets several taps become one update
        $(document).off('click.wisecart', '.wisecart-qty-btn').on('click.wisecart', '.wisecart-qty-btn', function(e) {
            e.preventDefault();
            const $input = $(this).siblings('input.qty');
            const max = parseInt($input.attr('max'), 10);
            let qty = (parseInt($input.val(), 10) || 0) + parseInt($(this).data('step'), 10);
            qty = Math.max(0, isNaN(max) ? qty : Math.min(max, qty));
            $input.val(qty);
            clearTimeout($input.data('wisecartTimer'));
            $input.data('wisecartTimer', setTimeout(() => $input.trigger('change'), 400));
        });

        $(document).off('click.wisecart', '.wisecart-suggestion-add').on('click.wisecart', '.wisecart-suggestion-add', function(e) {
            e.preventDefault();
            addSuggestion($(this));
        });

        $(document).off('click.wisecart', '.wisecart-continue-button').on('click.wisecart', '.wisecart-continue-button', closeCart);
        $(document).off('click.wisecart', '.wisecart-back-btn').on('click.wisecart', '.wisecart-back-btn', backToCart);
    }

    /**
     * WooCommerce's checkout script places the order. wiseCart adds its thank-you message: it shows
     * for the set delay, then the shopper goes on to the order received page.
     */
    function bindCheckoutEvents($form) {
        $form.on('checkout_place_order_success', function(e, result) {
            if (!wiseCartData.successSettings.enabled || !result || typeof result.redirect !== 'string') {
                return;
            }
            const target = new URL(result.redirect, window.location.href);
            // Payment pages elsewhere and in-page steps (such as "#confirm-…") are left to WooCommerce
            if (target.origin !== window.location.origin || result.redirect.charAt(0) === '#') {
                return;
            }
            sessionStorage.setItem('wisecart_order_success', 'true');
            showSuccessMessage();
            // WooCommerce goes to result.redirect next: an anchor keeps the shopper here meanwhile
            result.redirect = '#wisecart-order-placed';
            setTimeout(() => window.history.replaceState(null, '', window.location.pathname + window.location.search), 0);
            setTimeout(() => {
                window.location.href = target.href;
            }, (wiseCartData.successSettings.redirectDelay || 5) * 1000);
        });

        // WooCommerce scrolls the page to its errors; in the drawer the checkout scrolls on its own
        $(document.body).off('checkout_error.wisecart').on('checkout_error.wisecart', function() {
            $('#wisecart-checkout-content .wisecart-checkout-wrapper').animate({ scrollTop: 0 }, 300);
        });
    }

    /**
     * Show success message
     */
    function showSuccessMessage() {
        if (!wiseCartData.successSettings.enabled) {
            return;
        }

        const title = wiseCartData.successSettings.title || 'Order Placed Successfully!';
        const message = wiseCartData.successSettings.message || 'Thank you for your order!';

        const successHtml = `
            <div class="wisecart-success-message">
                <div class="wisecart-success-icon">✓</div>
                <div class="wisecart-success-content">
                    <h3 class="wisecart-success-title">${title}</h3>
                    <p class="wisecart-success-text">${message}</p>
                </div>
            </div>
        `;
        
        let $container = $('#wisecart-checkout-content');
        if (!$container.is(':visible')) {
            $container = $('#wisecart-container');
        }
        $container.html(successHtml);
    }

    /**
     * Update cart item quantity
     */
    function updateCartItem($input) {
        const cartKey = $input.attr('name').match(/cart\[(.*?)\]/)[1];
        const quantity = parseInt($input.val(), 10);

        if (isNaN(quantity)) {
            return;
        }
        
        // Show loader
        const $item = $input.closest('.wisecart-item');
        $item.addClass('loading');

        $.ajax({
            url: wiseCartData.ajax_url,
            type: 'POST',
            data: {
                action: 'wisecart_update_quantity',
                cart_key: cartKey,
                quantity: quantity,
                nonce: wiseCartData.update_cart_nonce
            },
            success: function(response) {
                if (response.success) {
                    renderCart(response.data.html);
                    bindCartEvents();
                     // Trigger update of other cart fragments
                    $(document.body).trigger('wc_fragment_refresh');
                }
            },
            complete: function() {
                $item.removeClass('loading');
            }
        });
    }

    /**
     * Remove cart item
     */
    function removeCartItem($link) {
        const cartKey = $link.data('cart_item_key');
        
        const $item = $link.closest('.wisecart-item');
        $item.addClass('loading');

        $.ajax({
            url: wiseCartData.ajax_url,
            type: 'POST',
            data: {
                action: 'wisecart_update_quantity',
                cart_key: cartKey,
                quantity: 0,
                nonce: wiseCartData.update_cart_nonce
            },
            success: function(response) {
                if (response.success) {
                    renderCart(response.data.html);
                    bindCartEvents();
                    $(document.body).trigger('wc_fragment_refresh');
                }
            }
        });
    }

    /**
     * Adds a suggested product with WooCommerce's own add-to-cart request, then shows the new cart
     * from the fragments it returns (wiseCart.php update_cart_fragments).
     */
    function addSuggestion($button) {
        const $card = $button.closest('.wisecart-suggestion');
        $card.addClass('loading');

        $.ajax({
            url: wiseCartData.addToCartUrl,
            type: 'POST',
            data: {
                product_id: $button.data('product_id'),
                quantity: 1
            },
            success: function(response) {
                if (!response || response.error) {
                    if (response && response.product_url) {
                        window.location.href = response.product_url;
                    }
                    $card.removeClass('loading');
                    return;
                }
                $.each(response.fragments || {}, function(selector, html) {
                    $(selector).replaceWith(html);
                });
                bindCartEvents();
                // Lets themes and mini carts update; wiseCart is already open, so it stays as it is
                $(document.body).trigger('added_to_cart', [response.fragments, response.cart_hash, $button]);
            },
            error: function() {
                $card.removeClass('loading');
            }
        });
    }

    /**
     * Apply coupon
     */
    function applyCoupon($form) {
        const $couponField = $form.find('input[name="coupon_code"]');
        const couponCode = $couponField.val();

        if (!couponCode) {
            return;
        }

        const $button = $form.find('.button');
        $button.prop('disabled', true).text('Applying...');

        $.ajax({
            url: wiseCartData.ajax_url,
            type: 'POST',
            data: {
                action: 'wisecart_apply_coupon',
                coupon_code: couponCode,
                nonce: wiseCartData.apply_coupon_nonce
            },
            success: function(response) {
                if (response.success) {
                    renderCart(response.data.html);
                    bindCartEvents();
                    $(document.body).trigger('wc_fragment_refresh');
                } else {
                    const $notices = $('.wisecart-coupon-notices');
                    $notices.html(response.data.message).show();
                }
            },
            complete: function() {
                $button.prop('disabled', false).text('Apply');
            }
        });
    }

    /**
     * The cart button knows whether the cart has items: its idle animation only runs then.
     */
    function syncTrigger() {
        const count = parseInt($('.wisecart-trigger-count').first().text(), 10) || 0;
        $('.wisecart-trigger').toggleClass('has-items', count > 0);
    }

    /**
     * A short pop of the cart button (and its count) when a product is added.
     */
    function popTrigger() {
        const $trigger = $('.wisecart-trigger');
        if (!$trigger.length) {
            return;
        }
        $trigger.removeClass('is-popping');
        void $trigger[0].offsetWidth; // restarts the animation when products are added quickly
        $trigger.addClass('is-popping');
        clearTimeout($trigger.data('wisecartPop'));
        $trigger.data('wisecartPop', setTimeout(() => $trigger.removeClass('is-popping'), 700));
    }

    $(document.body).on('wc_fragments_refreshed wc_fragments_loaded removed_from_cart updated_wc_div', syncTrigger);
    // WooCommerce may have swapped in a stored count before this script ran (a page from the browser cache)
    syncTrigger();

    // Auto-open cart after a product is added
    $(document.body).on('added_to_cart', function() {
        // WooCommerce swaps in the new count first
        setTimeout(syncTrigger, 50);
        popTrigger();
        if (wiseCartData.autoOpen) {
            setTimeout(openCart, 250);
        }
    });

    // Initialize cart trigger
    initCartTrigger();

    // The cart and checkout pages send shoppers here when wiseCart replaces them (wiseCart.php replace_default_pages)
    const pageUrl = new URL(window.location.href);
    const openView = pageUrl.searchParams.get('open-wisecart');
    if (openView) {
        openCart(openView);
        pageUrl.searchParams.delete('open-wisecart');
        window.history.replaceState({}, document.title, pageUrl.pathname + pageUrl.search + pageUrl.hash);
    }

    // Make functions globally accessible
    window.wiseCartOpenCart = openCart;
    window.wiseCartCloseCart = closeCart;
});