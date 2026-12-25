// Keep defaults and ids in sync with includes/features/WiseProductTable.php. Add-ons (wiseCampaign Pro)
// add more columns, product sources, designs and table options through window.wiseCampaignExtensions.

export const DESIGN_DEFAULTS = {
    headerBg: '#f8fafc',
    headerText: '#1e293b',
    rowBg: '#ffffff',
    rowAltBg: '#f8fafc',
    striped: true,
    text: '#475569',
    link: '#2563eb',
    border: '#e2e8f0',
    verticalBorders: false,
    accent: '#0f172a',
    accentText: '#ffffff',
    radius: 'rounded',
    density: 'comfortable',
    fontSize: 14,
    headerFontSize: 12,
    uppercaseHeader: true,
};

export const LABEL_DEFAULTS = {
    addToCart: 'Add to cart',
    added: 'Added',
    selectOptions: 'Select options',
    viewProduct: 'View product',
    searchPlaceholder: 'Search products…',
    noProducts: 'No products found.',
    noResults: 'No products match your search.',
};

export const COLUMNS = [
    { id: 'image', label: 'Image' },
    { id: 'name', label: 'Name' },
    { id: 'price', label: 'Price' },
    { id: 'buy', label: 'Buy' },
];

export const SOURCES = [
    { id: 'all', label: 'All products' },
    { id: 'categories', label: 'Categories' },
];

export const SORT_OPTIONS = [
    { id: 'menu_order', label: 'Default (menu order)' },
    { id: 'name', label: 'Name A–Z' },
    { id: 'date', label: 'Newest first' },
    { id: 'price-asc', label: 'Price: low to high' },
    { id: 'price-desc', label: 'Price: high to low' },
    { id: 'popularity', label: 'Best selling' },
];

export const newTable = (id) => ({
    id,
    name: `Product Table ${id}`,
    source: 'all',
    categories: [],
    inStockOnly: false,
    columns: ['image', 'name', 'price', 'buy'],
    showQty: true,
    showSearch: true,
    sortBy: 'menu_order',
    perPage: 10,
    limit: 100,
});
