const categoryPaths = {
  groceries: '<path d="m3 3 2 2 2 12h11l3-9H6M9 21h.01M18 21h.01M9 3v5M14 3v5"/>',
  food: '<path d="M5 3v7a3 3 0 0 0 6 0V3M8 3v18M20 21V3c-4 3-4 10 0 10"/>',
  fuel: '<path d="M3 21h12M5 21V4h8v17M5 8h8M13 11h3v6a2 2 0 0 0 4 0V8l-3-3"/>',
  home: '<path d="m3 10 9-7 9 7M5 9v12h14V9M9 21v-8h6v8"/>',
  repairs: '<path d="m14 6 4 4M7 17l-3 3M14 3a6 6 0 0 0-7 7L2 15l7 7 5-5a6 6 0 0 0 7-7l-5 3-5-5Z"/>',
  travel: '<path d="m3 11 7-1 6-7 3 1-3 7 5 3v2l-7-1-4 6H8l2-7-7-1Z"/>',
  gifts: '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13M12 8C5 8 5 2 8 3c3 0 4 5 4 5Zm0 0c7 0 7-6 4-5-3 0-4 5-4 5Z"/>',
  health: '<path d="M20 13 12 21 4 13C-2 6 7-1 12 6c5-7 14 0 8 7Z"/>',
  giving: '<path d="m2 16 4-3h5a2 2 0 0 1 0 4H8m4 0 7-4a2 2 0 0 1 3 2l-9 6H7l-5-2M13 8c-6-4 0-8 2-4 2-4 8 0 2 4l-2 2Z"/>',
  education: '<path d="m2 8 10-5 10 5-10 5Zm4 2v7c4 3 8 3 12 0v-7M22 8v8"/>',
  clothes: '<path d="m8 3-6 4 3 5 3-2v11h8V10l3 2 3-5-6-4a4 4 0 0 1-8 0Z"/>',
  utilities: '<path d="m13 2-9 12h7l-1 8 10-12h-7Z"/>',
  payroll: '<circle cx="9" cy="7" r="4"/><path d="M2 21v-3a7 7 0 0 1 14 0v3M17 3a4 4 0 0 1 0 8M22 21v-3a7 7 0 0 0-4-6"/>',
  debt: '<rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20M6 15h4"/>',
  shopping: '<path d="M4 7h16l1 14H3ZM8 7V6a4 4 0 0 1 8 0v1"/>',
  subscriptions: '<path d="M4 9a8 8 0 0 1 14-3l2 2M20 3v5h-5M20 15a8 8 0 0 1-14 3l-2-2M4 21v-5h5"/>',
  income: '<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>',
  tax: '<path d="M5 3h14v18l-3-2-4 2-4-2-3 2ZM9 8h6M9 12h6"/>',
  entertainment: '<path d="m9 6 10 6-10 6Z"/>',
  fees: '<path d="M5 3h14v18l-4-2-3 2-3-2-4 2ZM8 8h8m-8 4h5"/>',
  alcohol: '<path d="M7 3h10l-1 6a4 4 0 0 1-8 0Zm5 11v7m-4 0h8"/>',
  tobacco: '<path d="M2 13h15v5H2Zm15 0h4v5h-4M17 9c3-3-2-3 1-6m2 7c4-2 0-5 2-7"/>',
  gambling: '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M7 7h.01M12 12h.01M17 17h.01" stroke-width="3"/>',
  split: '<path d="M12 21v-8m0 1L5 7V3m7 11 7-7V3M2 6l3-3 3 3M16 6l3-3 3 3"/>',
  default: '<rect x="3" y="4" width="18" height="17" rx="3"/><path d="M3 8h18M16 12h5v5h-5Z"/>',
};
export function budgetIcon(row) {
  const value = `${row.category ?? ''} ${row.label}`.toLowerCase();
  const key = /subscription/.test(value) ? 'subscriptions' : /income|deposit/.test(value) ? 'income' : /tax/.test(value) ? 'tax' : /entertainment/.test(value) ? 'entertainment' : /grocer/.test(value) ? 'groceries' : /fuel|gasoline|transport/.test(value) ? 'fuel' : /repair|tools|maintenance/.test(value) ? 'repairs'
    : /travel|holiday|vacation/.test(value) ? 'travel' : /gift/.test(value) ? 'gifts' : /health|medical|insurance/.test(value) ? 'health'
    : /giving|donat|church/.test(value) ? 'giving' : /school|education|books/.test(value) ? 'education' : /clothes|clothing/.test(value) ? 'clothes'
    : /utilities|electric|phone|internet/.test(value) ? 'utilities' : /payroll|wages|staff/.test(value) ? 'payroll' : /debt|loan|credit|interest/.test(value) ? 'debt'
    : /dining|food|meal|date night|eating/.test(value) ? 'food' : /home|household|housing|rent/.test(value) ? 'home' : /shopping|supplies|materials/.test(value) ? 'shopping' : 'default';
  return `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${categoryPaths[key]}</svg>`;
}

// Keys and symbols are local allowlists. Never derive an asset URL from bank text.
const merchantAliases = new Map(Object.entries({
  amazon: ['amazon', 'amazon.com', 'amazon marketplace', 'amzn mktp us', 'amazon prime'],
  apple: ['apple', 'apple store', 'apple.com/bill'], autozone: ['autozone', 'auto zone'],
  doordash: ['doordash', 'door dash', 'doordash dashpass'], dropbox: ['dropbox', 'dropbox.com'],
  ebay: ['ebay', 'ebay.com'], etsy: ['etsy', 'etsy.com'], github: ['github', 'github.com'],
  google: ['google', 'google one', 'google workspace'], mcdonalds: ["mcdonald's", 'mcdonalds'],
  netflix: ['netflix', 'netflix.com', 'netflix.com/bill'], shell: ['shell', 'shell oil'],
  spotify: ['spotify', 'spotify usa', 'spotify premium'], starbucks: ['starbucks', 'starbucks coffee'],
  target: ['target', 'target.com'], uber: ['uber', 'uber trip', 'uber eats'],
  walmart: ['walmart', 'wal-mart', 'walmart.com', 'walmart supercenter', 'wal-mart supercenter', 'wm supercenter'],
  youtube: ['youtube', 'youtube premium', 'youtube tv'],
  paypal: ['paypal'], shopify: ['shopify', 'shopify.com'], square: ['square'], stripe: ['stripe'],
}).flatMap(([brand, names]) => names.map(name => [name, brand])));

const storeBrands = new Set(['autozone', 'mcdonalds', 'shell', 'starbucks', 'target', 'walmart']);

export function recognizedMerchant(row) {
  if (!row || row.source_identity?.authorized_source === false || typeof row.merchant !== 'string') return null;
  if (['transfer', 'card_payment', 'debt_payment', 'owner_wages', 'owner_distribution', 'duplicate'].includes(row.flow)) return null;
  const text = row.merchant.trim().toLowerCase().replace(/[’‘]/g, "'").replace(/\s+/g, ' ');
  if (!text || /\b(?:venmo|zelle|cash app|p2p|transfer|sent to|from person)\b/.test(text)) return null;
  const descriptor = text.replace(/^(?:debit card purchase|pos purchase|pos debit)\s+/, '');
  if (merchantAliases.has(descriptor)) return merchantAliases.get(descriptor);
  if (/^(?:amzn mktp us|amazon\.com|amazon marketplace|amazon prime)\s*\*[a-z\d]{4,20}$/.test(descriptor)) return 'amazon';
  // Strip a known store-number format only when preceded by the exact retailer.
  const numbered = descriptor.match(/^(.+?)\s+(?:#\s*|store\s+|t-)(\d{1,7})(?:\s+[a-z][a-z .'-]{0,26}\s+[a-z]{2})?$/);
  const brand = numbered && merchantAliases.get(numbered[1]);
  return brand && storeBrands.has(brand) ? brand : null;
}

const categorySymbols = new Map(Object.entries({
  groceries:'groceries', dining:'food', delivery_fees:'food', transport:'fuel', housing:'home', utilities:'utilities',
  materials:'shopping', shopping:'shopping', health:'health', insurance:'health', education:'education', giving:'giving',
  travel:'travel', entertainment:'entertainment', subscriptions:'subscriptions', payroll:'payroll', owner_payroll:'payroll',
  studio_payroll:'payroll', event_payroll:'payroll', income:'income', fees:'fees', interest:'debt',
  taxes:'tax', tax_penalties:'tax', tax_fees:'tax', alcohol:'alcohol', tobacco:'tobacco', gambling:'gambling',
}));

export function categoryIcon(row, colored = false) {
  const split = (row.split_categories?.length ?? 0) > 1;
  const key = split ? 'split' : categorySymbols.get(row.category) || 'default';
  const svg = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false">${categoryPaths[key]}</svg>`;
  return `<span class="tr-txn-icon tr-txn-category"${colored ? ' data-symbol="' + key + '"' : ''} aria-hidden="true">${svg}</span>`;
}

export function merchantIcon(row, colored = false) {
  const brand = recognizedMerchant(row);
  if (!brand) return categoryIcon(row,colored);
  return `<span class="tr-txn-icon tr-txn-brand" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><use href="/trajectory-brand/transaction-merchants.svg#${brand}"></use></svg></span>`;
}
