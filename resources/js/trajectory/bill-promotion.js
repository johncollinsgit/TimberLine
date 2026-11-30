import {transferRow} from './transfer-match.js';
export const canPromote = row => row.editable && !transferRow(row) && !row.pending && row.flow === 'expense' && row.amount_cents < 0
  && !row.allocation_details?.length && !row.attribution_detail_id && row.attribution_status !== 'needs_review' && !row.tax_purpose;

export function billPromotionButton(row, spaceId, esc) {
  if (!canPromote(row) || !spaceId) return '';
  return `<button type="button" class="tr-btn tr-promote-bill" data-action="home-review-promote" data-id="${esc(row.id)}" data-space-id="${esc(spaceId)}" data-version="${esc(row.version)}">Make regular bill</button>`;
}
