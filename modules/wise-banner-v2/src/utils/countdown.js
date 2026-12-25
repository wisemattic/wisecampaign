const pad = (value) => value.toString().padStart(2, '0');

export const EMPTY_TIME = { days: '00', hrs: '00', min: '00', sec: '00' };

/**
 * Time remaining until endDate/endTime. With recursion enabled the target
 * keeps rolling forward by the recurrence interval once the fixed end passes.
 */
export const getTimeLeft = ({ endDate, endTime, enableRecursion = false, recurrenceAmount = 24, recurrenceUnit = 'hours' }) => {
    let target = new Date(`${endDate}T${endTime || '23:59'}:00`);
    const now = new Date();
    let diff = target.getTime() - now.getTime();

    if (Number.isNaN(diff)) {
        return EMPTY_TIME;
    }

    // Handle Recurring Mode (Evergreen Loop after fixed end)
    if (enableRecursion && diff <= 0) {
        const amount = parseInt(recurrenceAmount) || 24;
        const msPerUnit = recurrenceUnit === 'days' ? 86400000 : (recurrenceUnit === 'hours' ? 3600000 : 60000);
        const intervalMs = amount * msPerUnit;

        // Add intervals until target is in the future
        const intervalsPassed = Math.floor(Math.abs(diff) / intervalMs) + 1;
        target = new Date(target.getTime() + (intervalsPassed * intervalMs));
        diff = target.getTime() - now.getTime();
    }

    if (diff <= 0) {
        return EMPTY_TIME;
    }

    return {
        days: pad(Math.floor(diff / (1000 * 60 * 60 * 24))),
        hrs: pad(Math.floor((diff / (1000 * 60 * 60)) % 24)),
        min: pad(Math.floor((diff / (1000 * 60)) % 60)),
        sec: pad(Math.floor((diff / 1000) % 60))
    };
};

// The seasonal date helpers (next Halloween, Black Friday, Eid...) moved to wiseCampaign Pro with the seasonal templates.
