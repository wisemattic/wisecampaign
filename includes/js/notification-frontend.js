(function () {
    const data = window.wiseCampaignFrontend;
    if (!data || !data.notifications || data.notifications.length === 0) {
        return;
    }

    const { settings, notifications } = data;
    const container = document.getElementById('wisecampaign-notification-container');
    if (!container) {
        return;
    }

    // A shopper who closes a popup sees no more for close_hide_hours, on every page, in this browser.
    // The time of closing is kept in localStorage, so it also works on cached pages. 0 hours: this page only.
    // An admin's preview link (?wisecampaign_preview=notification, StorefrontPreview.php) always shows the popups.
    const CLOSED_KEY = 'wisecampaign_notification_closed_at';
    const hideMs = Math.max(0, parseInt(settings.close_hide_hours, 10) || 0) * 3600 * 1000;
    const isPreview = /[?&]wisecampaign_preview=notification(&|$)/.test(window.location.search);

    function closedRecently() {
        if (isPreview || !hideMs) {
            return false;
        }
        try {
            const closedAt = parseInt(window.localStorage.getItem(CLOSED_KEY), 10);
            return closedAt > 0 && Date.now() - closedAt < hideMs;
        } catch (e) {
            return false; // storage blocked: nothing was saved either
        }
    }

    if (closedRecently()) {
        return;
    }

    // Items marked is_virtual (wiseCampaign Pro's simulated orders) follow the admin's Buyer Names list
    // in order, and pick up on the next page where this one stopped (they arrive in that order).
    const NEXT_KEY = 'wisecampaign_notification_next';
    const isSerial = notifications.some((n) => n.is_virtual);
    const shuffle = settings.random_show === '1' && !isSerial;

    function storedNext() {
        try {
            const next = parseInt(window.localStorage.getItem(NEXT_KEY), 10);
            return next > 0 ? next % notifications.length : 0;
        } catch (e) {
            return 0;
        }
    }

    function rememberNext(next) {
        try {
            window.localStorage.setItem(NEXT_KEY, String(next % notifications.length));
        } catch (e) {
            // storage blocked: the next page starts from the first buyer again
        }
    }

    let currentIndex = 0;
    const startAt = isSerial && !isPreview ? storedNext() : 0;
    let notificationQueue = [...notifications.slice(startAt), ...notifications.slice(0, startAt)];
    let closed = false;
    let timer = null;

    function closeNotifications(event) {
        event.preventDefault();
        event.stopPropagation(); // the popup itself links to the product
        closed = true;
        clearTimeout(timer);
        container.classList.remove('show');
        if (hideMs && !isPreview) {
            try {
                window.localStorage.setItem(CLOSED_KEY, String(Date.now()));
            } catch (e) {
                // storage blocked: the popups stay closed on this page only
            }
        }
    }

    // Buyer names come from checkout forms and product names from admins, so escape before using innerHTML.
    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    if (settings.position) {
        const positionClass = 'position-' + settings.position; // e.g., "position-bottom-left"
        container.classList.add(positionClass);
    }

    if (shuffle) {
        notificationQueue.sort(() => Math.random() - 0.5);
    }

    function showNextNotification() {
        // Closed here, or in another tab since this page loaded
        if (closed || closedRecently()) {
            return;
        }

        // Check if we need to loop or stop
        if (currentIndex >= notificationQueue.length) {
            if (settings.loop === '1') {
                currentIndex = 0;
                // Re-randomize if the option is enabled
                if (shuffle) {
                    notificationQueue.sort(() => Math.random() - 0.5);
                }
            } else {
                return; // End of queue, no loop
            }
        }

        const notification = notificationQueue[currentIndex];

        const productUrl = notification.product_url && notification.product_url !== '#' ? notification.product_url : '';

        const randomTimes = [
            '3 minutes ago',
            '7 minutes ago',
            '15 minutes ago',
            '28 minutes ago',
            '45 minutes ago',
            '1 hour ago',
            '2 hours ago',
            '5 hours ago',
            '8 hours ago',
            '14 hours ago',
            '19 hours ago',
            '22 hours ago',
            '1 day ago',
            '2 days ago'
        ];

        let timeText = notification.time;
        if (!timeText || timeText === 'Just now') {
            timeText = randomTimes[Math.floor(Math.random() * randomTimes.length)];
        }

        // Construct the notification HTML with inline styles from settings
        const popupHTML = `
      <div 
        class="wisecampaign-notification-popup ${productUrl ? 'wisecampaign-clickable' : ''}" 
        data-template="${settings.template || 'template_1'}" 
        style="
          background-color: ${settings.background_color}; 
          border-color: ${settings.border_color}; 
          border-width: ${settings.border_width}px;
          border-style: solid;
          border-radius: ${settings.border_radius}px;
          font-family: '${settings.font_family}', sans-serif;
          cursor: ${productUrl ? 'pointer' : 'default'};
        "
      >
        <img
          src="${esc(notification.product_image)}"
          alt="${esc(notification.image_type === 'avatar' ? notification.buyer : notification.product_name)}"
          class="${notification.image_type ? 'is-' + esc(notification.image_type) : ''}"
          style="border-radius: ${settings.image_radius}px;"
        >
        <div class="notification-content">
          <div class="notification-body">
            <p class="buyer-info">
              <span class="buyer-name">${esc(notification.buyer)}</span> just purchased
            </p>
            <p class="product-name">${esc(notification.product_name)}</p>
            <p class="location-info">From: <span class="location">${esc(notification.location)}</span></p>
          </div>
          <div class="notification-footer">
            <p class="timestamp">${esc(timeText)}</p>

            ${settings.show_credit !== '1' ? '' : `
            <p class="brand-credit">
              <a 
                href="https://wisemattic.com/wisecampaign/" 
                target="_blank" 
                rel="noopener noreferrer"
                style="text-decoration: none; color: inherit;"
                onclick="event.stopPropagation();"
              >
                by <b>wiseCampaign</b>
              </a>
            </p>`}
          </div>

        </div>
        ${settings.close_button === '0' ? '' : '<button type="button" class="wisecampaign-notification-close" aria-label="Close">&times;</button>'}
      </div>`;


        container.innerHTML = popupHTML;
        // WiseCampaign Analytics (includes/js/wise-track.js)
        const trackQueue = (window.wiseTrackQueue = window.wiseTrackQueue || []);
        if (productUrl) {
            container.firstElementChild.addEventListener('click', function () {
                trackQueue.push(['socialproof', 'click']);
                window.location.href = productUrl;
            });
        }
        const closeButton = container.querySelector('.wisecampaign-notification-close');
        if (closeButton) {
            closeButton.addEventListener('click', closeNotifications);
        }
        container.classList.add('show');
        trackQueue.push(['socialproof', 'view']);
        if (isSerial && !isPreview) {
            rememberNext(startAt + currentIndex + 1);
        }

        const displayTime = (parseInt(settings.display_time, 10) || 5) * 1000;
        const delayTime = (parseInt(settings.delay_time, 10) || 5) * 1000;

        // Hide the notification after displayTime, then wait delayTime to show the next one
        timer = setTimeout(() => {
            container.classList.remove('show');
            timer = setTimeout(showNextNotification, delayTime);
        }, displayTime);

        currentIndex++;
    }

    // Initial delay before showing the first notification
    timer = setTimeout(showNextNotification, 3000);

})();