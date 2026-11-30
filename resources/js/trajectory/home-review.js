import {transferRow, transferButton, movementLabel} from './transfer-match.js';
import {merchantIcon, categoryIcon} from './transaction-icons.js';
import {minor} from './money.js';
import {createTransactionReview, normalizedReviewRow, saveTransactionCategory} from './transaction-review.js';

import {canPromote} from './bill-promotion.js';

const pageSize = 20;

export function createHomeReview({root, api, endpoint, getContext, getReports, onRender, onChange, onEdit, dialog, field, esc, precise, notice}) {
  const sessions = new Map();
  let contextKey = '', page = 0, saved = null;
  const key = () => JSON.stringify(getContext());
  const reportFor = spaceId => getReports().find(report => Number(report.space.id) === spaceId);
  const definitionList = report => (report.records ?? []).filter(r => r.kind === 'category_definition').map(r => ({
    ...r.data, id:r.id, label:r.name, parent_key:report.records.find(p => p.id === r.data.parent_record_id)?.data.key,
  }));
  const money = (row, cents, report) => {
    const currency = row.currency ?? report.space.currency;
    return currency ? new Intl.NumberFormat(undefined, {style:'currency',currency}).format(cents / 100) : precise(cents);
  };
  function synchronizeContext() {
    if (contextKey !== key()) {
      for (const session of sessions.values()) session.reset();
      sessions.clear(); contextKey = key(); page = 0; saved = null;
    }
  }
  function categorySession(spaceId) {
    if (!sessions.has(spaceId)) sessions.set(spaceId, createTransactionReview({
      api, endpoint, esc, precise, notice, onChanged:onChange,
      onRender:() => {
        if (!root) {onRender();return;}
        for (const section of root.querySelectorAll('.tr-home-review [data-home-review-space="'+spaceId+'"]')) sessions.get(spaceId)?.patchMounted(section, namespaced);
      },
      getContext:() => ({...getContext(), space_id:spaceId}),
      onChangeCategory:row => onEdit(row, spaceId),
      onSaved:(row, category, isCurrent) => saveTransactionCategory({
        row, category, targetSpace:spaceId, categoryDefinitions:definitionList(reportFor(spaceId)), api, endpoint, isCurrent,
      }),
    }));
    return sessions.get(spaceId);
  }
  const namespaced = html => html.replaceAll('data-action="category-review-', 'data-action="home-review-category-');
  const button = (action, label, attrs = '') => `<button type="button" class="tr-btn" data-action="home-review-${action}" ${attrs}>${esc(label)}</button>`;
  const undoBar = () => saved?.context === key()
    ? `<aside role="status" class="tr-review-undo">${esc(saved.kind === 'schedule' ? 'Regular bill added' : 'Classification saved')} · ${esc(saved.merchant)} ${button('undo', 'Undo')}</aside>` : '';
  function render() {
    synchronizeContext();
    const reports = getReports(), ctx = getContext();
    const catalogs = new Map(reports.map(report => [report.space.id, definitionList(report)]));
    const items = reports.flatMap(report => (report.transactions ?? []).flatMap(raw => {
      if ((ctx.from && raw.date < ctx.from) || (ctx.through && raw.date > ctx.through) || (ctx.account_id && raw.account_id !== Number(ctx.account_id))) return [];
      const actions = transferRow(raw) ? [] : report.home_review?.[raw.id] ?? [];
      // Show each allocated ledger row once in its economic space; only owned full purchases have smart actions.
      if ((!raw.editable && !raw.attribution_editable && !raw.source_identity?.authorized_source) || (raw.reviewed && !actions.length && !['unmatched','changed'].includes(raw.transfer_review))) return [];
      return [{report, row:normalizedReviewRow(raw, catalogs.get(report.space.id)), actions}];
    })).sort((a,b) => b.row.date.localeCompare(a.row.date) || b.row.id - a.row.id || a.report.space.id - b.report.space.id);
    page = Math.min(page, Math.max(0, Math.ceil(items.length / pageSize) - 1));
    const visible = items.slice(page * pageSize, (page + 1) * pageSize);
    for (const report of reports) {
      categorySession(report.space.id).synchronize(visible.filter(item => item.report === report && !item.row.split_categories && !item.actions.some(a => a.kind === 'refund')).map(item => item.row));
    }
    const undo = reports.map(r => `<div data-home-review-space="${esc(r.space.id)}">${namespaced(categorySession(r.space.id).renderUndo())}</div>`).join('');
    const list = visible.map(({report,row,actions}) => {
      const spaceId = report.space.id, attrs = `data-id="${esc(row.id)}" data-version="${esc(row.version)}" data-space-id="${esc(spaceId)}"`;
      const cards = actions.map(action => {
        const plan = action.schedule;
        const details = plan ? `<p>${esc(money(row, Math.abs(plan.amount_cents), report))} · ${esc(plan.cadence)} · Next due ${esc(plan.next_due_on)} · ${esc(plan.category)} · ${plan.expense_type ? esc(plan.expense_type.replaceAll('_',' ')) : 'Choose expense type'}</p>`
          : action.kind === 'refund' ? `<p>Refund category · ${esc(action.category)}</p>` : '';
        const editAction = plan ? 'promote' : 'edit';
        const evidence = action.evidence_ids.map(id => '#'+esc(id)).join(', ');
        return `<div class="tr-category-suggestion"><strong>${esc(action.label)}</strong><p>${esc(action.reason)}</p>${details}<details><summary>${esc(action.confidence)} confidence · Evidence</summary>${evidence}</details><div class="tr-category-suggestion-actions">${!plan || plan.expense_type ? button('confirm', plan ? 'Confirm schedule' : 'Confirm '+action.label, attrs+' data-kind="'+esc(action.kind)+'"') : ''}${button(editAction, 'Edit', attrs)}</div></div>`;
      }).join('');
      const movement = transferRow(row);
      const category = movement ? `<p>${esc(movementLabel(row))} · ${row.transfer_review === 'changed' ? 'Match needs review' : 'Unmatched'}</p>${transferButton(row,spaceId,esc)}` : actions.some(a => a.kind === 'refund') ? '' : namespaced(categorySession(spaceId).slot(row));
      return `<article class="tr-row" data-home-review-space="${esc(spaceId)}"><div><strong>${merchantIcon(row)}${esc(row.merchant)}</strong><p class="tr-subtle">${esc(row.date)} · ${esc(row.source_identity?.account_name || report.space.name)}${reports.length > 1 ? ' · '+esc(report.space.name) : ''} · ${esc(money(row, row.amount_cents, report))}</p><p class="tr-subtle">${categoryIcon(row)}${esc(row.split_categories?.length ? 'Split categories' : (row.category_label || row.category || 'Uncategorized').replaceAll('_', ' '))}</p>${cards}${category}${!cards && !movement ? button('edit','Edit transaction',attrs) : ''}</div></article>`;
    }).join('');
    const paging = items.length > pageSize ? `<div class="tr-actions">${page ? button('previous','Previous') : ''}<span>Page ${page + 1} of ${Math.ceil(items.length / pageSize)}</span>${(page+1)*pageSize < items.length ? button('next','Next') : ''}</div>` : '';
    return `<section class="tr-panel tr-home-review"><h2>Transaction review</h2>${undoBar()}${undo}${list || '<p class="tr-empty">No purchases need review in this period.</p>'}${paging}</section>`;
  }

  async function handleClick(action, target) {
    if (!action?.startsWith('home-review-')) return false;
    synchronizeContext();
    const snapshot = key();
    if (action === 'home-review-next' || action === 'home-review-previous') {
      page += action === 'home-review-next' ? 1 : -1; onRender(); return true;
    }
    const spaceId = Number(target.dataset.spaceId ?? target.closest('[data-home-review-space]')?.dataset.homeReviewSpace);
    if (action.startsWith('home-review-category-')) {
      const session = sessions.get(spaceId);
      if (session) await session.handleClick(action.replace('home-review-category-', 'category-review-'), target);
      return true;
    }
    target.disabled = true;
    try {
      if (action === 'home-review-undo') {
        if (!saved || saved.context !== snapshot) return true;
        const current = saved, schedule = current.kind === 'schedule';
        await api(endpoint(schedule ? `/records/${current.id}` : `/transactions/${current.id}/undo`, current.spaceId), schedule ? 'DELETE' : 'POST', {version:current.version});
        if (key() === snapshot) {saved = null; await onChange(); notice('Change undone.');}
        return true;
      }
      const report = reportFor(spaceId);
      if (!report) throw Error('Open this transaction in its original financial space.');
      const id = Number(target.dataset.id), version = Number(target.dataset.version);
      let row = (report.transactions ?? []).find(r => r.id === id);
      if (!row && action === 'home-review-promote') [row] = await api(endpoint('/evidence',spaceId),'POST',{ids:[id]});
      if (snapshot !== key()) return true;
      const ctx = getContext();
      if (!row || row.version !== version || (ctx.from && row.date < ctx.from) || (ctx.through && row.date > ctx.through) || (ctx.account_id && row.account_id !== Number(ctx.account_id))) throw Error('The selected transaction changed. Refresh to review it.');
      if (action === 'home-review-edit') {onEdit(row,spaceId); return true;}
      const actions = report.home_review?.[id] ?? [];
      const submit = async payload => {
        if (snapshot !== key()) throw Error('Your financial view changed. Reopen the transaction to continue.');
        const result = await api(endpoint(`/transactions/${id}/home-review`,spaceId), 'POST', {...payload,version});
        if (snapshot === key()) saved = {...result,context:snapshot,spaceId,merchant:row.merchant};
      };
      if (action === 'home-review-promote') {
        if (!canPromote(row)) throw Error('Choose a posted expense with its full account allocation.');
        const plan = actions.find(a => a.schedule)?.schedule;
        const description = `<p class="tr-subtle">${esc(row.merchant)} · ${esc(row.date)} · ${esc(money(row, Math.abs(row.amount_cents), report))}. Saving adds a recurring plan for this account.</p>`;
        const fields = field('amount','Bill amount','number',Math.abs(plan?.amount_cents ?? row.amount_cents)/100) +
          field('cadence','Repeats','text',plan?.cadence ?? '',[{value:'',label:'Choose frequency'},'weekly','biweekly','monthly','quarterly','yearly']) +
          field('next_due_on','Next due date','date',plan?.next_due_on ?? '') + field('category','Category','text',row.category,report.category_options ?? [row.category]) +
          field('expense_type','Expense type','text',plan?.expense_type ?? '',[{value:'',label:'Choose expense type'},'fixed','essential_variable','discretionary']);
        dialog('Make regular bill',description+fields,async values => {
          const amount = minor(values.get('amount'));
          if (amount <= 0 || !values.get('cadence') || !values.get('next_due_on') || !values.get('expense_type')) throw Error('Choose a positive amount, frequency, due date and expense type.');
          await submit({kind:'manual_bill',schedule:{amount_cents:-amount,cadence:values.get('cadence'),next_due_on:values.get('next_due_on'),category:values.get('category'),expense_type:values.get('expense_type')}});
          notice('Regular bill added. Undo is available in Transaction review.');
        },'Confirm regular bill');
      } else if (action === 'home-review-confirm') {
        const proposal = actions.find(a => a.kind === target.dataset.kind);
        if (!proposal) throw Error('Refresh to review the current suggestion.');
        await submit({kind:proposal.kind,through:ctx.through,fingerprint:proposal.fingerprint});
        if (snapshot === key()) {await onChange(); notice(proposal.schedule ? 'Regular bill added.' : 'Classification confirmed.');}
      }
    } catch (error) {
      if (key() === snapshot) notice(error.message);
    } finally {if (target.isConnected) target.disabled = false;}
    return true;
  }
  return {render,handleClick};
}
