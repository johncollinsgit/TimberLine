const orders = new Map([
  ['newest', 'Newest first'], ['oldest', 'Oldest first'],
  ['largest', 'Largest amount first'], ['smallest', 'Smallest amount first'],
  ['merchant', 'Merchant A–Z'], ['category', 'Category A–Z'],
]);
const alphabet = new Intl.Collator(undefined, {numeric:true, sensitivity:'base'});

export function transactionSortControl(order) {
  const options = Array.from(orders, ([value,label]) =>
    `<option value="${value}"${value === order ? ' selected' : ''}>${label}</option>`).join('');
  return `<label class="tr-transaction-sort"><span>Sort by</span><select data-transaction-sort>${options}</select></label>`;
}

export function compareTransactions(left, right, order = 'newest') {
  const byDate = right.date.localeCompare(left.date);
  let difference = 0;
  switch (order) {
    case 'oldest': difference = -byDate; break;
    case 'largest': difference = Math.abs(right.amount_cents) - Math.abs(left.amount_cents); break;
    case 'smallest': difference = Math.abs(left.amount_cents) - Math.abs(right.amount_cents); break;
    case 'merchant': difference = alphabet.compare(left.merchant ?? '', right.merchant ?? ''); break;
    case 'category': difference = alphabet.compare(left.category_label ?? left.category ?? '', right.category_label ?? right.category ?? ''); break;
  }
  return difference || byDate || right.id - left.id || (left.space_id ?? 0) - (right.space_id ?? 0)
    || (left.allocation_id ?? 0) - (right.allocation_id ?? 0);
}

