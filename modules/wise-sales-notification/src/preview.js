// Builds the notifications the storefront would show for the current (unsaved) settings.
// Mirrors SalesNotification::get_notification_data(); keep the two in sync. Sources an add-on
// registers (wiseCampaign Pro's simulated orders) build their own items.

const ORDER_SOURCES = ['recent_orders', 'selected_orders'];

/**
 * The source the storefront really uses (SalesNotification::get_source()): without WooCommerce an
 * add-on's source takes over from the order sources.
 */
export function effectiveSource(settings, hasWc, extSources = {}) {
    if (!hasWc && ORDER_SOURCES.includes(settings.source)) {
        const other = Object.keys(extSources)[0];
        if (other) return other;
    }
    if (!ORDER_SOURCES.includes(settings.source) && !extSources[settings.source]) {
        return 'recent_orders';
    }
    return settings.source;
}

function orderItems(orders) {
    return orders.flatMap((order) => order.items.map((item) => ({
        product_name: item.name,
        product_image: item.image,
        image_type: '',
        product_url: item.url,
        buyer: order.buyer,
        time: order.time,
        location: order.location,
    })));
}

/**
 * Returns { items, reason }: the notifications to preview, or why the storefront would show none.
 */
export function buildPreviewItems(settings, data, extSources = {}) {
    const source = effectiveSource(settings, data.hasWc, extSources);

    if (extSources[source]) {
        return extSources[source].buildItems(settings, data);
    }

    if (!data.hasWc) {
        return { items: [], reason: 'Recent and Selected Orders need WooCommerce.' };
    }

    const completed = data.orders.filter((o) => o.status === 'completed');

    if (source === 'selected_orders') {
        if (!settings.selected_orders.length) {
            return { items: [], reason: 'Pick at least one order under Selected Orders in the Content tab.' };
        }
        const items = orderItems(completed.filter((o) => settings.selected_orders.includes(o.id)));
        return { items, reason: items.length ? '' : 'None of the selected orders is completed yet. Only completed orders are shown.' };
    }

    const items = orderItems(completed.slice(0, 10));
    return { items, reason: items.length ? '' : 'No completed orders yet. Notifications start after your first completed order.' };
}
