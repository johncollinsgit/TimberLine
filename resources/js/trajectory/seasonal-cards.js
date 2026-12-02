const subjects = {
  christmas: {name: 'Christmas', photo: '/trajectory-brand/photos/winter-gift.webp'},
  edisto: {name: 'Edisto', photo: '/images/rentals/coastal-dunes.jpg'},
};

export const seasonSubject = key => Object.hasOwn(subjects, key) ? subjects[key] : null;

// Budget categories use a small, reviewed photo set so every budget row has a visual anchor.
const budgetPhotos = {
  groceries:'/trajectory-brand/photos/groceries.webp',
  housing:'/trajectory-brand/photos/porch.webp',
  home:'/trajectory-brand/photos/porch.webp',
  rent:'/trajectory-brand/photos/ridgeline.webp',
  studio:'/trajectory-brand/photos/ridgeline.webp',
  payroll:'/trajectory-brand/photos/porch.webp',
  owners:'/trajectory-brand/photos/porch.webp',
  opex:'/trajectory-brand/photos/groceries.webp',
  operating_expenses:'/trajectory-brand/photos/groceries.webp',
  materials:'/trajectory-brand/photos/groceries.webp',
  supplies:'/trajectory-brand/photos/groceries.webp',
  software:'/trajectory-brand/photos/ridgeline.webp',
  debt:'/trajectory-brand/photos/ridgeline.webp',
  tax:'/trajectory-brand/photos/winter-gift.webp',
  savings:'/trajectory-brand/photos/winter-gift.webp',
  profit:'/trajectory-brand/photos/ridgeline.webp',
  events:'/images/rentals/coastal-dunes.jpg',
  fees:'/images/rentals/coastal-dunes.jpg',
  travel:'/images/rentals/coastal-dunes.jpg',
  edisto:subjects.edisto.photo, christmas:subjects.christmas.photo,
  default:'/trajectory-brand/photos/ridgeline.webp',
};
export function budgetPhoto(category, label = '') {
  const value = `${category ?? ''} ${label}`.toLowerCase().replace(/[^a-z0-9]+/g, '_');
  for (const key of Object.keys(budgetPhotos)) if (key !== 'default' && value.includes(key)) return budgetPhotos[key];
  return budgetPhotos.default;
}

const formatDay = new Intl.DateTimeFormat('en-US', {month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC'});
export function seasonDates(card) {
  const date = iso => new Date(iso + 'T12:00:00Z');
  if (!card.through) return 'Year begins ' + formatDay.format(date(card.from));
  return formatDay.formatRange(date(card.from), date(card.through));
}

export function seasonCoverage(card) {
  if (card.configured === false) return 'Category not set up';
  if (!card.through) return 'Upcoming year';
  if (card.net_spent_cents == null) return 'Account history unavailable';
  return card.range_covered ? '' : 'Partial account history';
}

export function seasonalCards(envelopes, {esc, precise, spaceId}) {
  if (!envelopes || !/-1[12]$/.test(envelopes.month)) return '';
  const tiles = (envelopes.seasonal_spending ?? []).map(card => {
    const subject = seasonSubject(card.category);
    if (!subject) return '';
    const year = envelopes.month.slice(0, 4);
    const coverage = seasonCoverage(card);
    const amount = card.net_spent_cents == null ? 'Unavailable' : precise(card.net_spent_cents);
    return `<button type="button" class="vf-season-card" data-action="season-detail" data-category="${card.category}" data-month="${esc(envelopes.month)}" data-space-id="${esc(spaceId)}" data-program-id="${esc(envelopes.program_id ?? '')}" aria-label="${subject.name} spending, ${year}, ${esc(amount)}">
      <img src="${subject.photo}" alt="" width="340" height="227" decoding="async">
      <span class="vf-season-copy"><span class="vf-season-title">${subject.name} spending</span><strong>${esc(amount)}</strong><small>${esc(seasonDates(card))}${coverage ? ' · ' + coverage : ''}</small></span>
      <span class="vf-season-open" aria-hidden="true">↗</span></button>`;
  }).join('');
  return tiles ? '<section class="vf-season-grid" aria-label="Seasonal spending">' + tiles + '</section>' : '';
}
