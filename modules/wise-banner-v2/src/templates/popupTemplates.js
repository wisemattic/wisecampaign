/*
 * Exit-intent popup versions of the banner templates. Each popup keeps its
 * banner's colors, scene and badge; only the sizing and the "before you go"
 * copy below change. The coupon code and button link are never replaced, so
 * switching templates keeps the merchant's own code and URL.
 */

const inDays = (days) => {
    const date = new Date();
    date.setDate(date.getDate() + days);
    const pad = (n) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
};

/** Popup-only settings, on top of the banner defaults. */
export const POPUP_DEFAULTS = {
    isActive: false,
    showSubHeadline: true,
    showCouponCode: true,
    couponCode: 'SAVE10',
    showTimer: true,
    endDate: inDays(7),
    endTime: '23:59',
    // An empty link copies the code and closes the popup, so the visitor stays on the page.
    ctaUrl: '',
    showDecline: true,
    declineText: "No thanks, I'll pay full price",
    showClose: true,
    // Behavior
    showOnMobile: true,
    mobileTrigger: 'scroll-up',
    mobileDelay: 10,
    frequencyDays: 1
};

// Sizes that suit a popup card rather than a thin bar.
const CLASSIC_POPUP_STYLE = {
    headlineSize: '30px',
    subHeadlineSize: '15px',
    timerLabel: 'Offer ends in',
    daysLabel: 'Days',
    hoursLabel: 'Hrs',
    minutesLabel: 'Min',
    secondsLabel: 'Sec'
};

// "Before you go" copy per template.
export const POPUP_TEMPLATE_COPY = {
    'holiday-gradient': {
        headline: "Wait! Don't Leave Yet",
        headlineHighlight: '',
        subHeadline: "Here's 10% off your order, just for you.",
        ctaText: 'Claim My Discount'
    },
    'midnight-solid': {
        headline: 'Before You Go…',
        headlineHighlight: 'Take 15% Off',
        subHeadline: 'Use your code at checkout before the timer runs out.',
        ctaText: 'Unlock My Offer'
    },
    'sunset-glow': {
        headline: 'Leaving So Soon?',
        headlineHighlight: 'Shipping Is on Us',
        subHeadline: 'Finish your order now and we cover the delivery.',
        ctaText: 'Get Free Shipping',
        // The default yellow highlight disappears on this orange background.
        highlightColor: '#7C2D12'
    },
    'bogo-special': {
        headline: 'Hold On!',
        headlineHighlight: 'Buy 1, Get 1 Free',
        subHeadline: 'Your favorites qualify for our BOGO deal, today only.',
        ctaText: 'Shop BOGO Deals',
        bogoText: 'BOGO'
    },
    'hosting-promo': {
        headline: 'Wait! Get 10% Off Hosting',
        headlineHighlight: '',
        subHeadline: 'On 12-month plans and longer. Your code is below.',
        ctaText: 'Claim Offer'
    }
};

/**
 * Popup sizing and copy for a template, applied over its banner design. Templates from
 * wiseCampaign Pro bring their own (`template.popup`).
 */
export const getPopupTemplateOverrides = (template) => template.popup || {
    ...CLASSIC_POPUP_STYLE,
    ...(POPUP_TEMPLATE_COPY[template.id] || {})
};
