/**
 * WiseVideo Commerce storefront: gallery thumbnails and the product card's Buy Now button.
 * Before it scrolls to the product form, Buy Now fires "wcvc:showform" on document, so add-ons
 * can close whatever covers the page.
 */
(function () {
    'use strict';

    // WiseCampaign Analytics (includes/js/wise-track.js)
    function track(event) {
        (window.wiseTrackQueue = window.wiseTrackQueue || []).push(['wisevideo', event]);
    }

    // Credits what the shopper adds to the cart from here to WiseVideo in WiseCampaign Analytics
    function tagForm(form) {
        var input = form.querySelector('input[name="wisecampaign_source"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'wisecampaign_source';
            form.appendChild(input);
        }
        input.value = 'wisevideo';
        return input;
    }

    // -----------------------------------------------------------------
    // Gallery: clicking a thumbnail shows that video or image on the stage
    // -----------------------------------------------------------------
    document.querySelectorAll('.wcvc-gallery').forEach(function (gallery) {
        var stage = gallery.querySelector('.wcvc-stage');
        var video = stage.querySelector('.wcvc-stage__video');
        var image = stage.querySelector('.wcvc-stage__image');

        gallery.querySelectorAll('.wcvc-thumb').forEach(function (thumb) {
            thumb.addEventListener('click', function () {
                gallery.querySelectorAll('.wcvc-thumb').forEach(function (t) {
                    t.classList.toggle('is-active', t === thumb);
                });

                var isVideo = thumb.dataset.type === 'video';
                stage.classList.toggle('is-video', isVideo);
                if (isVideo) {
                    image.hidden = true;
                    video.hidden = false;
                    if (video.getAttribute('src') !== thumb.dataset.src) {
                        video.src = thumb.dataset.src;
                    }
                    track('play');
                    // The click lets the video play with sound
                    var playing = video.play();
                    if (playing && playing.catch) {
                        playing.catch(function () {});
                    }
                } else {
                    video.pause();
                    video.hidden = true;
                    image.hidden = false;
                    image.src = thumb.dataset.src;
                    image.alt = thumb.querySelector('img') ? thumb.querySelector('img').alt : '';
                }
            });
        });
    });

    // -----------------------------------------------------------------
    // Buy Now on the product card
    // -----------------------------------------------------------------
    document.addEventListener('click', function (e) {
        var button = e.target.closest('[data-wcvc-buy]');
        if (!button) {
            return;
        }
        e.preventDefault();

        var form = document.querySelector('form.cart');
        if (!form) {
            return;
        }
        track('click');
        var source = tagForm(form);

        // Variable and other products need options picked first: show the form
        if (button.dataset.wcvcBuy !== 'add') {
            document.dispatchEvent(new CustomEvent('wcvc:showform'));
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            var firstField = form.querySelector('select, input[type="number"]');
            if (firstField) {
                firstField.focus({ preventScroll: true });
            }
            return;
        }

        var addButton = form.querySelector('.single_add_to_cart_button');
        if (addButton) {
            button.disabled = true;
            button.dataset.label = button.textContent;
            button.textContent = '…';
            addButton.click();
            setTimeout(function () {
                button.disabled = false;
                button.textContent = button.dataset.label;
                // Themes that add to the cart without leaving the page: later adds are the shopper's own
                source.remove();
            }, 2500);
        }
    });
})();
