/* Discount Manager: "Offer ends in" countdown on the product page */
jQuery(function ($) {
    var $timers = $('.wise-discount-countdown');
    if (!$timers.length) {
        return;
    }
    var expired = (window.wiseCountdownData && window.wiseCountdownData.expired) || 'Expired';

    function update() {
        $timers.each(function () {
            var $timer = $(this);
            var distance = parseInt($timer.data('end-time'), 10) - Date.now();
            var $display = $timer.find('.wise-timer-display');

            if (distance < 0) {
                $display.text(expired);
                return;
            }

            var days = Math.floor(distance / 86400000);
            var hours = Math.floor((distance % 86400000) / 3600000);
            var minutes = Math.floor((distance % 3600000) / 60000);
            var seconds = Math.floor((distance % 60000) / 1000);

            $display.text((days > 0 ? days + 'd ' : '') + hours + 'h ' + minutes + 'm ' + seconds + 's');
        });
    }

    update();
    setInterval(update, 1000);
});
