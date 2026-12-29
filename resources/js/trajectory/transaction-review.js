import {transferRow, transferButton, movementLabel} from './transfer-match.js';
import {merchantIcon, categoryIcon} from './transaction-icons.js';
const int = value => Number.isSafeInteger(value) ? value : null;
const label = value => String(value ?? '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());

async function celebrateCategory(target) {
  const view = target.ownerDocument.defaultView;
  if (!target.isConnected || typeof target.animate !== 'function' || view.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const row = target.closest('tr, .tr-review-queue-row');
  const origin = target.getBoundingClientRect();
  // Keep the celebration in the active top layer when the transaction sheet is open.
  const host = target.closest('dialog') ?? target.ownerDocument.body;
  const burst = target.ownerDocument.createElement('div');
  burst.className = 'tr-category-burst';
  burst.setAttribute('aria-hidden', 'true');
  burst.style.left = (origin.left + origin.width / 2) + 'px';
  burst.style.top = (origin.top + origin.height / 2) + 'px';
  host.append(burst);
  const colors = ['#28785d', '#5a94a2', '#c48835', '#aa6e96'];
  const animations = [];
  try {
    for (let i = 0; i < 8; i++) {
      const particle = target.ownerDocument.createElement('i');
      const angle = i * Math.PI / 4;
      particle.style.background = colors[i % colors.length];
      burst.append(particle);
      animations.push(particle.animate([
        {transform:'translate(-50%, -50%) scale(.5)',opacity:1},
        {transform:`translate(${Math.cos(angle) * 39}px, ${Math.sin(angle) * 32}px) rotate(${i * 65}deg)`,opacity:0},
      ], {duration:240,easing:'cubic-bezier(.2,.65,.35,1)'}));
    }
    if (row?.closest('.tr-needs-review, .tr-filtered-category')) {
      animations.push(row.animate([{opacity:1},{opacity:.35}], {duration:210,fill:'forwards'}));
    }
    await Promise.allSettled(animations.map(animation => animation.finished));
  } finally {
    burst.remove();
    animations.forEach(animation => animation.cancel());
  }
}
export const reviewRowKey = row => `${row.source_transaction_id ?? row.id}:${row.version}:${row.attribution_detail_id ?? 0}`;
export const transactionCategoryLabel = (row, title) => row.reviewed && row.flow === 'debt_payment' && row.category === 'uncategorized'
  ? 'Debt payments' : row.category_label ?? title(row.category);

export function refundMatchLabel(row, esc) {
  const match = row.refund_match;
  if (match?.status !== 'matched') return '';
  const label = match.bank_level
    ? (match.role === 'purchase' ? 'Bank refund matched' : 'Bank purchase matched')
    : (match.role === 'purchase' ? 'Returned' : 'Refund of purchase');
  const allocation = match.role === 'refund' && match.allocation_review_required ? ' · Review refund split' : '';
  return `<span class="tr-refund-label">${label} · ${esc(match.counterpart_date)}${allocation}</span>`;
}

export function transactionIdentityHtml(row, {esc}) {
  const source = row.source_identity;
  const budgetAccount = row.budget_account_name ? `<span>Budget account: ${esc(row.budget_account_name)}</span>` : '';
  if (!source) return budgetAccount ? `<div class="tr-transaction-source">${budgetAccount}</div>` : '';
  const paidBy = source.paid_by_label ? `<span>${esc(source.paid_by_label)}</span>` : '';
  if (!source.authorized_source) return `<div class="tr-transaction-source">${paidBy}${budgetAccount}</div>`;
  const account = source.account_name ? `<span>${source.account_kind === 'credit' ? 'Credit account' : 'Account'}: ${esc(source.account_name)}</span>` : '<span>Account not recorded</span>';
  const card = source.card_evidence_status === 'verified' && /^\d{4}$/.test(source.card_last4 ?? '')
    ? `${source.card_type === 'debit' ? 'Debit card' : source.card_type === 'credit' ? 'Credit card' : 'Physical card'} ••••${esc(source.card_last4)}${source.card_label ? ` · ${esc(source.card_label)}` : ''}`
    : '';
  return `<div class="tr-transaction-source">${paidBy}${account}${card ? `<span>${card}</span>` : ''}${budgetAccount}</div>`;
}

/** Reuses the existing native row controls in a phone detail dialog; no new write path. */
export function initCompactTransactionList({root, getContext}) {
  const doc = root.ownerDocument, content = root.querySelector('#tr-content, #content');
  if (!content) return {destroy() {}};
  const modal = doc.createElement('dialog');
  modal.className = 'tr-transaction-detail-dialog';
  modal.setAttribute('aria-label', 'Transaction details');
  modal.innerHTML = '<header><div><h2>Transaction details</h2><p data-transaction-detail-date></p></div><button type="button" data-close-transaction-detail aria-label="Close transaction details">×</button></header><div data-transaction-detail-body></div>';
  root.append(modal);
  const body = modal.querySelector('[data-transaction-detail-body]');
  let selected = null, entry = null, index = -1, context = null, sourceHtml = null, opener = null;
  const key = () => JSON.stringify(getContext());
  function close(restore = true) {
    selected = entry = context = sourceHtml = null;
    modal.close();body.replaceChildren();
    if (restore && opener?.isConnected) opener.focus({preventScroll: true});
  }
  function sync() {
    if (selected === null) return;
    const rows = [...content.querySelectorAll('tr[data-list-key]')];
    if (context !== key()) {close(false);return;}
    const row = rows.find(tr => tr.dataset.listKey === selected || (entry && tr.dataset.entryKey === entry));
    if (!row) {
      close(false);
      const nearby = rows[Math.min(index, rows.length - 1)]?.querySelector('[data-action="transaction-list-detail"]');
      (nearby ?? content.querySelector('[data-vf-input="query"]'))?.focus({preventScroll: true});
      return;
    }
    const newVersion = row.dataset.listKey !== selected;
    selected = row.dataset.listKey;
    opener = row.querySelector('[data-action="transaction-list-detail"]');
    index = rows.indexOf(row);
    if (sourceHtml === row.innerHTML || (!newVersion && modal.contains(doc.activeElement) && doc.activeElement.matches('input,select,textarea'))) return;
    sourceHtml = row.innerHTML;
    const focused = modal.contains(doc.activeElement) ? doc.activeElement.dataset.action : null;
    const editingCategory = modal.contains(doc.activeElement) && doc.activeElement.hasAttribute('data-vf-category');
    const merchant = row.querySelector('.tr-list-merchant-mobile');
    const date = row.querySelector('.tr-review-date');
    const amount = row.querySelector('.tr-review-amount');
    const heading = modal.querySelector('h2');
    const headingAmount = amount?.cloneNode(true);
    if (headingAmount) [...headingAmount.children].forEach(node => node.remove());
    heading.textContent = merchant?.textContent.trim() || 'Transaction details';
    const dateText = date?.querySelector('span')?.textContent.trim() ?? date?.textContent.trim();
    const amountText = headingAmount?.textContent.trim();
    const caption = modal.querySelector('[data-transaction-detail-date]');
    caption.textContent = [dateText, amountText].filter(Boolean).join(' · ');
    const ledger = root.classList.contains('tr-phone-ledger');
    if (ledger && amountText) {
      const price = doc.createElement('strong');
      price.textContent = amountText;
      caption.replaceChildren(price, dateText || '');
    }
    body.replaceChildren();
    for (const cell of row.cells) {
      if (cell.hasAttribute('data-ledger-selection') || cell === date || !cell.textContent.trim() && !cell.children.length) continue;
      const section = doc.createElement('section');
      const name = cell.dataset.label;
      section.dataset.detailGroup = name?.toLowerCase() ?? 'space';
      const details = doc.createElement('div');
      if (cell === amount) details.append(...[...cell.children].map(node => node.cloneNode(true)));
      else details.innerHTML = cell.innerHTML;
      details.querySelectorAll('.tr-ledger-primary').forEach(node=>{if(!node.querySelector('[data-action="ledger-plan"]'))node.remove();});
      details.querySelectorAll('[data-action="transaction-list-detail"], .tr-list-merchant-desktop').forEach(button => button.remove());
      if (cell.classList.contains('tr-review-category')) {
        details.querySelectorAll('.tr-category-suggestion details').forEach(disclosure => disclosure.open = false);
      }
      if (!details.textContent.trim() && !details.children.length) continue;
      if (['Category', 'Flags'].includes(name)) {
        const label = doc.createElement('h3');label.textContent = name;section.append(label);
      }
      section.append(details);body.append(section);
    }
    const quickActions = [...body.querySelectorAll('.tr-ledger-detail-actions :is([data-action="quick-category"],[data-action="split-ledger"]), [data-detail-group="actions"] > div > [data-action="vf-attribution"]')];
    if (quickActions.length) {
      const controls = doc.createElement('div');
      controls.className = 'tr-ledger-detail-actions';
      controls.append(...quickActions);
      const category = body.querySelector('[data-detail-group="category"]');
      if (category) category.after(controls);
      else body.prepend(controls);
    }
    if (ledger) {
      // Keep the primary confirmation and one way to choose another category.
      if (body.querySelector('[data-action="category-review-change"]')) body.querySelector('[data-action="quick-category"]')?.remove();
      const actions = body.querySelector('[data-detail-group="actions"]');
      const more = actions?.querySelectorAll('[data-action="ledger-history"],[data-action="ledger-delete"],.tr-promote-bill') ?? [];
      if (more.length) {
        const options = doc.createElement('details');
        options.className = 'tr-detail-more';
        options.innerHTML = '<summary>More actions</summary>';
        options.append(...more);
        actions.append(options);
      }
    }
    if (editingCategory) body.querySelector('[data-vf-category]')?.focus({preventScroll:true});
    else if (focused) [...body.querySelectorAll('[data-action]')].find(node => node.dataset.action === focused)?.focus({preventScroll: true});
  }
  const click = event => {
    const button = event.target.closest('[data-action="transaction-list-detail"],:is(.tr-ledger-sheet,.tr-filtered-category) [data-action="category-review-details"]');
    if (button) {
      event.preventDefault();event.stopImmediatePropagation();
      const row = button.closest('tr[data-list-key]');if (!row) return;
      opener = button;selected = row.dataset.listKey;entry = row.dataset.entryKey;context = key();sourceHtml = null;sync();
      modal.showModal();
      const focus = root.classList.contains('tr-phone-ledger') ? modal.querySelector('h2') : modal.querySelector('[data-close-transaction-detail]');
      focus.tabIndex = focus.matches('h2') ? -1 : 0;
      focus.focus({preventScroll:true});return;
    }
    if (event.target.closest('[data-close-transaction-detail]')) {close();return;}
    // The original native editor takes over for deeper details or a split.
    if (modal.contains(event.target) && event.target.closest('[data-action="classify"],[data-action="vf-review-row"],[data-action="vf-attribution"],[data-action="vf-select-row"],[data-action="category-review-change"],[data-action="home-review-promote"],[data-action="transfer-match"],[data-action="ledger-history"],[data-action="ledger-delete"],[data-action="split"],[data-action="split-ledger"],[data-action="quick-category"]')) close(false);
  };
  const cancel = () => {selected = entry = context = sourceHtml = null;opener?.isConnected && opener.focus({preventScroll: true});};
  const observer = new doc.defaultView.MutationObserver(sync);
  observer.observe(content, {childList: true, subtree: true});
  root.addEventListener('click', click, true);modal.addEventListener('cancel', cancel);
  return {destroy() {observer.disconnect();root.removeEventListener('click', click, true);modal.remove();}};
}

/** The legacy bank row can contain one or several native economic detail lines. */
export function normalizedReviewRow(row, definitions = []) {
  const details = row.allocation_details ?? [];
  const current = {...row, source_space_id: row.source_space_id ?? row.source_identity?.source_space_id,
    attribution_editable: row.attribution_editable ?? row.source_identity?.authorized_source === true};
  if (row.attribution_detail_id || !details.length) return current;
  const categoryFor = detail => (detail.subcategory_record_id != null
    ? definitions.find(d => (d.record_id ?? d.id) === detail.subcategory_record_id)?.key : null) ?? detail.category;
  if (details.length > 1) return {...current, split_categories: [...new Set(details.map(categoryFor))]};
  const detail = details[0];
  return {...current, source_transaction_id: row.id,
    attribution_detail_id: detail.id ?? detail.detail_id, program_record_id: detail.program_record_id,
    subcategory_record_id: detail.subcategory_record_id, category: categoryFor(detail)};
}

/** Explicit owner choice only; the proposal itself never writes or learns a rule. */
export async function saveTransactionCategory({row, category, targetSpace, categoryDefinitions = [], api, endpoint, isCurrent = () => true}) {
  if (!isCurrent()) throw Error('Your financial view changed. Review this purchase again.');
  const sourceSpace = row.source_space_id ?? targetSpace, id = row.source_transaction_id ?? row.id;
  const definition = categoryDefinitions.find(d => d.key === category);
  const detailId = row.attribution_detail_id ?? row.detail_id;
  if (detailId != null || row.allocation_details?.length || definition?.parent_key || !row.editable) {
    const path = `/transactions/${id}/attribution`, description = await api(endpoint(path, sourceSpace));
    if (description.version !== row.version) throw Error('This transaction changed. Refresh before confirming.');
    const eligible = description.lines.filter(line => line.space_id === targetSpace);
    const detail = detailId != null ? eligible.find(line => line.detail_id === detailId) : (eligible.length === 1 ? eligible[0] : null);
    if (!detail) throw Error('Choose the current allocation detail before changing its category.');
    const catalog = await api(endpoint('/attribution/definitions', detail.space_id));
    const chosen = catalog.category_definitions.find(d => d.key === category && d.active);
    const parent = chosen?.parent_record_id ? catalog.category_definitions.find(d => d.id === chosen.parent_record_id) : null;
    const lines = description.lines.map(line => {const {detail_id, ...values} = line;return line === detail ? {...values, category: parent?.key ?? category, subcategory_record_id: parent ? chosen.id : null} : values;});
    if (!isCurrent()) throw Error('Your financial view changed. Review this purchase again.');
    const result = await api(endpoint(path, sourceSpace), 'PUT', {version: description.version, lines});
    return {kind: 'attribution', id, space_id: sourceSpace, version: result.version, event_id: result.event_id};
  }
  const result = await api(endpoint(`/transactions/${id}`, sourceSpace), 'PATCH', {version: row.version, category, flow: row.flow,
    face_punched: row.face_punched === true, bullshit_spending: row.bullshit_spending === true, learn: false});
  if (!Number.isSafeInteger(result.version)) throw Error('The save response did not include its new version. Refresh to verify the result.');
  return {kind: 'classification', id, space_id: sourceSpace, version: result.version};
}

export function createTransactionReview({getContext, canRefine = () => false, api, endpoint, esc, precise, onRender, onChanged, onChangeCategory, onSaved, notice}) {
  let generation = 0, cohort = null, rows = new Map(), proposals = new Map(), pending = new Set(), errors = new Map(), declined = new Set(), undo = null;
  const saving = new Set();
  const scopeKey = () => JSON.stringify(getContext());
  function clear() {generation++;cohort = null;rows.clear();proposals.clear();pending.clear();errors.clear();declined.clear();undo = null;}
  const candidate = row => !transferRow(row) && (!row.reviewed || row.category === 'uncategorized' || canRefine(row)) && ['expense', 'refund'].includes(row.flow)
    && (row.editable || row.attribution_editable || row.source_identity?.authorized_source) && !row.tax_purpose && row.category_editable !== false;
  const displayed = new WeakMap();
  function primary(row, description = '') {
    const key = reviewRowKey(row), proposal = proposals.get(key);
    const attributes = `class="tr-btn" data-review-key="${esc(key)}"${description ? ' aria-describedby="'+esc(description)+'"' : ''}`;
    if (saving.has(key)) return `<button type="button" ${attributes} disabled aria-busy="true">Saving…</button>`;
    if (proposal?.editable && proposal.category && !declined.has(key) && !errors.has(key)) {
      const category = proposal.category_label ?? label(proposal.category);
      return `<button type="button" ${attributes} data-action="category-review-confirm" title="${esc('Confirm '+category+' · '+proposal.reason)}"><span class="tr-review-primary-label">Confirm ${esc(category)}</span></button>`;
    }
    if (['home-transactions','category-transactions'].includes(getContext().view) && canChooseCategory(row)) return `<button type="button" ${attributes} data-action="category-review-change">Choose category</button>`;
    if (pending.has(key)) return `<button type="button" ${attributes} disabled aria-busy="true">Checking…</button>`;
    if (errors.has(key) || !proposal || !proposal.editable) {
      return `<button type="button" ${attributes} data-action="category-review-details">Review details</button>`;
    }
    return `<button type="button" ${attributes} data-action="category-review-change">Choose category</button>`;
  }
  function slot(row, presentation = 'full', description = '') {
    if (!candidate(row)) return '';
    return `<div class="tr-review-slot" data-review-slot="${esc(reviewRowKey(row))}" data-review-presentation="${esc(presentation)}"${description ? ' data-review-description="'+esc(description)+'"' : ''}>${presentation === 'primary' ? primary(row,description) : render(row, presentation === 'detail')}</div>`;
  }
  function patchMounted(root, transform = value => value) {
    for (const node of root.querySelectorAll('[data-review-slot]')) {
      const row = rows.get(node.dataset.reviewSlot);
      if (!row) continue;
      const html = transform(node.dataset.reviewPresentation === 'primary' ? primary(row,node.dataset.reviewDescription) : render(row, node.dataset.reviewPresentation === 'detail'));
      if (displayed.get(node) === html) continue;
      displayed.set(node, html);
      const template = node.ownerDocument.createElement('template');
      template.innerHTML = html;
      const currentDetails = node.querySelector('details[open]');
      const nextDetails = template.content.querySelector('details');
      if (currentDetails && nextDetails) nextDetails.open = true;
      if (node.childNodes.length === template.content.childNodes.length && [...node.childNodes].every((child,i) => child.isEqualNode(template.content.childNodes[i]))) continue;
      const focused = node.contains(node.ownerDocument.activeElement) ? node.ownerDocument.activeElement : null;
      node.replaceChildren(template.content);
      if (focused) {
        const controls = [...node.querySelectorAll('button, summary')];
        const sameAction = controls.find(control => control.dataset.action === focused.dataset.action);
        const fallback = node.dataset.reviewPresentation === 'primary' ? node.closest('[data-review-row]')?.querySelector('.tr-review-queue-open') : controls[0];
        (sameAction ?? fallback)?.focus({preventScroll:true});
      }
    }
  }
  function synchronize(visibleRows) {
    const context = scopeKey();
    if (cohort !== context) {clear();cohort = context;}
    rows = new Map(visibleRows.map(row => [reviewRowKey(row), row]));
    const candidates = [...rows].filter(([key, row]) => candidate(row)
      && !proposals.has(key) && !pending.has(key) && !errors.has(key) && !declined.has(key));
    if (!candidates.length) return;
    const currentGeneration = generation, target = getContext().space_id, snapshot = cohort;
    for (let offset = 0; offset < candidates.length; offset += 50) {
      const batch = candidates.slice(offset, offset + 50);batch.forEach(([key]) => pending.add(key));
      const payload = {rows: batch.map(([, row]) => ({id: row.source_transaction_id ?? row.id, version: row.version, attribution_detail_id: row.attribution_detail_id ?? null}))};
      const ctx = getContext();if (ctx.account_id) payload.account_id = ctx.account_id;if (ctx.program_id) payload.program_id = ctx.program_id;
      void api(endpoint('/classification-suggestions', target), 'POST', payload).then(response => {
        if (generation !== currentGeneration || cohort !== snapshot || scopeKey() !== snapshot) return;
        if (response.space_id !== target || response.readonly !== true) throw Error('The suggestion belongs to another financial view.');
        for (const proposal of response.rows ?? []) {const row = rows.get(proposal.key);if (row && row.version === proposal.version) proposals.set(proposal.key, proposal);}
        for (const [key, row] of batch) if (!proposals.has(key)) proposals.set(key, {key, version: row.version, category: null, editable: false, confidence: 'none', reason: 'No consistent suggestion is available. Choose the category yourself.'});
      }).catch(error => {if (generation === currentGeneration && cohort === snapshot && scopeKey() === snapshot) batch.forEach(([key]) => errors.set(key, error.message));})
        .finally(() => {if (generation === currentGeneration && cohort === snapshot && scopeKey() === snapshot) {batch.forEach(([key]) => pending.delete(key));onRender();}});
    }
  }
  function render(row, expanded = false) {
    if (cohort !== scopeKey()) return '';
    const key = reviewRowKey(row), proposal = proposals.get(key);
    if (declined.has(key)) return `<div class="tr-category-suggestion"><span>Suggestion dismissed. Your category is unchanged.</span><button type="button" data-action="category-review-change" data-review-key="${esc(key)}">Choose category</button></div>`;
    if (pending.has(key)) return row.reviewed ? '' : '<small class="tr-review-pending" role="status">Checking category…</small>';
    if (errors.has(key)) return `<div class="tr-category-suggestion"><span>${esc(errors.get(key))}</span><button type="button" data-action="category-review-retry" data-review-key="${esc(key)}">Try suggestion again</button><button type="button" data-action="category-review-refresh" data-review-key="${esc(key)}">Refresh purchases</button></div>`;
    if (!proposal) return '';
    const guessed = proposal.category !== null && proposal.category !== undefined;
    if (!guessed && proposal.editable && row.reviewed && row.category !== 'uncategorized') return '';
    const summary = guessed ? `Suggested: ${esc(proposal.category_label ?? label(proposal.category))}` : proposal.editable ? 'Needs category' : 'Review this financial purpose';
    const evidence = expanded && proposal.evidence_ids?.length
      ? `<small>Evidence · ${proposal.evidence_ids.map(id => '#'+esc(id)).join(', ')}</small>` : '';
    const reason = `<details${expanded ? ' open' : ''}><summary>${summary}</summary><span>${esc(proposal.reason)}</span>${proposal.confidence && proposal.confidence !== 'none' ? `<small>${esc(label(proposal.confidence))} confidence</small>` : ''}${proposal.has_conflicts ? '<small>Mixed-use history</small>' : ''}${row.pending ? '<small>Pending purchase</small>' : ''}${evidence}</details>`;
    const action = (name, text) => `<button type="button" data-action="category-review-${name}" data-review-key="${esc(key)}">${text}</button>`;
    return `<div class="tr-category-suggestion">${reason}<div class="tr-category-suggestion-actions">${guessed && proposal.editable ? action('confirm', `Confirm ${esc(proposal.category_label ?? label(proposal.category))}`) : ''}${proposal.editable ? action('change', guessed ? 'Change' : 'Choose category') : ''}${action('decline', 'Decline')}</div></div>`;
  }
  function renderUndo() {return undo && undo.context === scopeKey() ? `<aside class="tr-review-undo" role="status"><span>Category saved for ${esc(undo.merchant)}.</span><button type="button" data-action="category-review-undo">Undo</button></aside>` : '';}
  async function saveChoice(row, category) {
    const snapshot = scopeKey(), key = reviewRowKey(row);
    if (cohort !== snapshot || rows.get(key)?.version !== row.version) throw Error('This purchase changed. Refresh its review.');
    const result = await onSaved(row, category, () => scopeKey() === snapshot && rows.get(key)?.version === row.version);
    if (scopeKey() === snapshot) {proposals.delete(key);declined.delete(key);undo = {...result, merchant: row.merchant, context: snapshot};}
    return result;
  }
  async function reportSavedChange(message, snapshot) {
    if (scopeKey() !== snapshot) return;
    let refreshed = false;
    try {refreshed = await onChanged() !== false;} catch {}
    if (scopeKey() === snapshot) notice(refreshed ? message : message + ' Refresh to update this list and its totals.');
  }
  async function handleClick(action, target) {
    if (!action.startsWith('category-review-')) return false;
    const snapshot = scopeKey(), key = target.dataset.reviewKey, row = rows.get(key);
    if (action === 'category-review-undo') {
      const saved = undo;if (!saved || saved.context !== snapshot) return true;
      target.disabled = true;
      try {
        const path = `/transactions/${saved.id}/${saved.kind === 'attribution' ? 'attribution/undo' : 'undo'}`;
        await api(endpoint(path, saved.space_id), 'POST', {version: saved.version, ...(saved.kind === 'attribution' ? {event_id: saved.event_id} : {})});
        if (scopeKey() === snapshot) {undo = null;await reportSavedChange('Undid this category change.', snapshot);}
      } catch (error) {if (scopeKey() === snapshot) notice(error.message);}finally {if (target.isConnected) target.disabled = false;}
      return true;
    }
    if (!row || cohort !== snapshot) {notice('This purchase changed. Refresh its review.');return true;}
    if (action === 'category-review-change') {
      try {await onChangeCategory(row);} catch (error) {if (scopeKey() === snapshot) notice(error.message);}
      return true;
    }
    if (action === 'category-review-refresh') {errors.clear();proposals.clear();await onChanged();return true;}
    if (action === 'category-review-decline') {declined.add(key);onRender();return true;}
    if (action === 'category-review-retry') {errors.delete(key);synchronize([...rows.values()]);onRender();return true;}
    if (action === 'category-review-confirm') {
      const proposal = proposals.get(key);if (!proposal?.category || !proposal.editable || proposal.version !== row.version) return true;
      if (saving.has(key)) return true;
      saving.add(key);
      const document = target.ownerDocument;
      const wasFocused = document?.activeElement === target;
      target.disabled = true;
      try {
        await saveChoice(row, proposal.category);
        if (scopeKey() !== snapshot) return true;
        await celebrateCategory(target).catch(() => {});
        await reportSavedChange('Category confirmed.', snapshot);
        if (wasFocused && scopeKey() === snapshot && !target.isConnected && document.activeElement === document.body) {
          document.querySelector('.tr-review-undo [data-action="category-review-undo"]')?.focus({preventScroll:true});
        }
      } catch (error) {saving.delete(key);if (scopeKey() === snapshot) {errors.set(key, error.message);proposals.delete(key);notice(error.message);onRender();}}
      finally {saving.delete(key);if (target.isConnected) target.disabled = false;}
      return true;
    }
    return true;
  }
  return {synchronize, render, slot, patchMounted, renderUndo, handleClick, saveChoice, reset: clear};
}


export function canChooseCategory(row) {
  return !transferRow(row) && (row.editable || row.attribution_editable) && row.category_editable !== false
    && !row.tax_purpose && !row.split_categories?.length && ['expense','refund'].includes(row.flow);
}

export function canSplitTransaction(row) {
  return (row.editable || row.attribution_editable) && !row.tax_purpose
    && ['expense','refund','income','owner_wages','reimbursement'].includes(row.flow);
}

export function renderLegacyTransactionLedger({ledgerActions,rows,scope,active,filter,quickActions=false,transactionReview,esc,title,date,evidenceMoney,btn,empty,billPromotionButton=()=>''}) {

  function phoneMeta(row) {
    if (!quickActions) return '';
    const review = !row.reviewed || ['unmatched','changed'].includes(row.transfer_review);
    const label = review ? 'Needs review' : transferRow(row) ? movementLabel(row)
      : row.split_categories?.length ? 'Split' : transactionCategoryLabel(row,title);
    return `<span class="tr-phone-category${review ? ' is-review' : ''}">${esc(label)}</span>`;
  }
  function primary(row) {
    const space=row.space_id||active;
    if(transferRow(row))return transferButton(row,space,esc);
    const actions = `data-id="${row.id}" data-space-id="${space}"`;
    if (quickActions && row.split_categories?.length && canSplitTransaction(row)) return btn('Edit split','split-ledger',actions);
    return ledgerActions?.primary(row,space) || (scope!=='both' && transactionReview.slot?.(row,'primary')) ||
      (quickActions&&scope!=='both'&&canChooseCategory(row)?btn(row.reviewed?'Edit category':'Choose category','quick-category',actions):'') || (row.editable||row.attribution_editable?btn(row.reviewed?'Edit category':'Categorize','classify',`data-id="${row.id}" data-space-id="${space}"`):'Allocated');
  }
  return rows.length?`${transactionReview.renderUndo()}<div class="tr-table-wrap tr-review-table-wrap"><table class="tr-table tr-review-table ${ledgerActions?'tr-ledger-sheet':''} ${filter.review?'tr-needs-review':''}"><caption>${rows.length} transactions</caption><thead><tr>${ledgerActions?'<th scope="col" data-ledger-selection aria-label="Select transactions"></th>':''}<th>Date</th>${scope==='both'?'<th>Space</th>':''}<th>Merchant</th><th>Category</th><th>Classification</th><th>Amount</th><th>Review</th></tr></thead><tbody>${rows.map(t=>`<tr data-list-key="${esc((t.space_id||active)+':'+reviewRowKey(t))}">${ledgerActions?`<td data-ledger-selection>${ledgerActions.checkbox(t,t.space_id||active)}</td>`:''}<td data-label="Date" class="tr-review-date"><span>${date(t.date)}</span>${phoneMeta(t)}</td>${scope==='both'?`<td><span class="tr-pill">${esc(t.space_label)}</span></td>`:''}<td data-label="Merchant" class="tr-review-merchant"><button type="button" class="tr-list-merchant-mobile" data-action="transaction-list-detail">${merchantIcon(t,quickActions && !transferRow(t) && t.source_identity?.authorized_source !== false)}${esc(t.merchant)}</button><span class="tr-list-merchant-desktop">${merchantIcon(t)}${esc(t.merchant)}</span>${transactionIdentityHtml(t,{esc})}<div class="tr-subtle">${esc(title(t.flow))}</div></td><td data-label="Category" class="tr-review-category">${transferRow(t) ? esc(movementLabel(t)) : categoryIcon(t)}${transferRow(t) ? '' : t.split_categories?.length ? `Split · ${t.split_categories.map(category => esc(title(category))).join(' / ')}` : esc(transactionCategoryLabel(t,title))}${scope === 'both' ? '' : transactionReview.slot(t)}</td><td data-label="Flags">${t.face_punched?'<span class="tr-pill">Face Punched</span> ':''}${t.bullshit_spending?'<span class="tr-pill">Bullshit Spending</span>':''}</td><td data-label="Amount" class="tr-money tr-review-amount ${t.amount_cents>0?'tr-positive':''}">${evidenceMoney(t,t.amount_cents)}${t.statement_amount_cents!=null && !t.amount_basis?`<small class="tr-subtle tr-statement-amount">Statement ${evidenceMoney(t,t.statement_amount_cents)}</small>`:''}${refundMatchLabel(t, esc)}${t.tax_purpose?`<div class="tr-subtle">${!['tax_economic_cost','sales_tax_principal','owned_bank_cash'].includes(t.amount_basis)?'Full bank amount; components below<br>':''}${['tax_economic_cost','sales_tax_principal'].includes(t.amount_basis)?`Bank amount ${evidenceMoney(t,t.bank_amount_cents)}<br>Shown: ${t.economic_category?esc(title(t.economic_category)):t.economic_categories?.length?t.economic_categories.map(c=>esc(title(c))).join(', '):'known economic costs'}<br>`:''}${t.tax_purpose.valid&&t.tax_purpose.components?`Sales-tax principal ${evidenceMoney(t,t.tax_purpose.components.tax_principal_cents)}<br>Interest ${evidenceMoney(t,t.tax_purpose.components.interest_cents)} · Penalty ${evidenceMoney(t,t.tax_purpose.components.penalty_cents)} · Fees ${evidenceMoney(t,t.tax_purpose.components.other_fees_cents)}`:esc(t.tax_purpose.issue||'Tax purpose / economic split needs review')}</div>`:''}${t.amount_basis==='owned_bank_cash'?`<div class="tr-subtle">Full bank cash<br>Economic allocation ${evidenceMoney(t,t.allocated_amount_cents)}</div>`:''}${t.amount_basis==='owned_credit_activity'?`<div class="tr-subtle">Full card amount<br>Economic allocation ${evidenceMoney(t,t.allocated_amount_cents)}<br>${esc(t.currency||'Currency unavailable')}</div>`:''}</td><td data-label="Actions" class="tr-review-actions">${ledgerActions&&!transferRow(t)?`<div class="tr-ledger-primary">${primary(t)}${quickActions&&canSplitTransaction(t)&&!t.split_categories?.length?btn('Split','split-ledger',`data-id="${t.id}" data-space-id="${t.space_id||active}"`):''}</div>`:''}<div class="${ledgerActions&&!transferRow(t)?'tr-ledger-detail-actions':''}">${transferRow(t) ? transferButton(t,t.space_id||active,esc) : t.editable||t.attribution_editable?btn(quickActions?'Edit details':t.reviewed?'Edit category':'Categorize','classify',`data-id="${t.id}" data-space-id="${t.space_id||active}"`):'Allocated'}${quickActions&&scope!=='both'&&canChooseCategory(t)?btn('Choose category','quick-category',`data-id="${t.id}" data-space-id="${t.space_id||active}"`):''}${quickActions&&canSplitTransaction(t)?btn(t.split_categories?.length?'Edit split':'Split','split-ledger',`data-id="${t.id}" data-space-id="${t.space_id||active}"`):''}${billPromotionButton(t,t.space_id||active,esc)}${ledgerActions?.detail(t,t.space_id||active)??''}</div></td></tr>`).join('')}</tbody></table></div>`:transactionReview.renderUndo()+empty(filter.review?'Everything in this space is reviewed.':'No transactions match this view.');
}
