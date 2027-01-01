import {transferRow, transferButton, movementLabel} from './transfer-match.js';
import {merchantIcon, categoryIcon} from './transaction-icons.js';
import {minor} from './money.js';
import {compareTransactions, transactionSortControl} from './transaction-sort.js';
import {createTransactionReview, normalizedReviewRow, reviewRowKey, saveTransactionCategory, transactionIdentityHtml} from './transaction-review.js';

import {billPromotionButton, canPromote} from './bill-promotion.js';

const pageSize = 20;
const queues = {
  all:['All',()=>true],
  suggested:['Suggestions',item=>item.actions.length>0],
  deposits:['Deposits',({row})=>row.amount_cents>0 && ['unclassified_deposit','income','owner_wages','owner_distribution'].includes(row.flow)],
  transfers:['Transfers',({row})=>transferRow(row)],
};

export function createHomeReview({getSort = () => 'newest',ledgerActions,root, api, endpoint, getContext, getReports, onRender, onChange, onEdit, dialog, field, esc, precise, notice}) {
  const sessions = new Map(), dismissed = new Set();
  let visibleItems = new Map(), detail = null;
  let contextKey = '', page = 0, saved = null, queue = 'all';
  const key = () => JSON.stringify(getContext());
  const reportFor = spaceId => getReports().find(report => Number(report.space.id) === spaceId);
  const definitionList = report => (report.records ?? []).filter(r => r.kind === 'category_definition').map(r => ({
    ...r.data, id:r.id, label:r.name, parent_key:report.records.find(p => p.id === r.data.parent_record_id)?.data.key,
  }));
  async function editingDefinitions(report) {
    if (!getContext().account_id) return definitionList(report);
    // Account reports omit whole-space records; the category catalog is still owned by the allocation's space.
    const catalog = await api(endpoint('/attribution/definitions',report.space.id));
    const definitions = catalog.category_definitions.filter(d=>d.active);
    return definitions.map(d=>({...d,label:d.name,parent_key:definitions.find(p=>p.id === d.parent_record_id)?.key}));
  }
  const money = (row, cents, report) => {
    const currency = row.currency ?? report.space.currency;
    return currency ? new Intl.NumberFormat(undefined, {style:'currency',currency}).format(cents / 100) : precise(cents);
  };
  function synchronizeContext() {
    if (contextKey !== key()) {
      for (const session of sessions.values()) session.reset();
      sessions.clear(); visibleItems.clear(); dismissed.clear(); contextKey = key(); page = 0; saved = null; queue = 'all';
    }
  }
  function categorySession(spaceId) {
    if (!sessions.has(spaceId)) sessions.set(spaceId, createTransactionReview({
      api, endpoint, esc, precise, notice, onChanged:onChange,
      onRender:() => {
        if (!root) {onRender();return;}
        for (const section of root.querySelectorAll('.tr-home-review [data-home-review-space="'+spaceId+'"], dialog.tr-review-queue-detail[data-home-review-space="'+spaceId+'"]')) {
          sessions.get(spaceId)?.patchMounted(section, namespaced);
        }
      },
      getContext:() => ({...getContext(), space_id:spaceId}),
      onChangeCategory:async row => {
        const report = reportFor(spaceId), snapshot = key(), session = sessions.get(spaceId);
        if (!report || !session) return;
        const definitions = await editingDefinitions(report);
        if (snapshot !== key() || session !== sessions.get(spaceId)) return;
        const options = (report.category_options ?? []).map(value => ({
          value, label:definitions.find(d => d.key === value)?.label ?? report.workspace_settings?.income_categories?.[value] ?? value.replaceAll('_',' '),
        }));
        closeDetail();
        dialog('Choose a category', `<p>${esc(row.merchant)} · ${esc(row.date)} · ${esc(money(row,row.amount_cents,report))}</p>`
          + field('category','Category','text',row.category,options), async values => {
          if (snapshot !== key()) throw Error('Your financial view changed. Reopen this transaction.');
          await session.saveChoice(row, values.get('category'));
          notice('Category confirmed.');
        }, 'Confirm category');
      },
      onSaved:async (row, category, isCurrent) => saveTransactionCategory({
        row, category, targetSpace:spaceId, categoryDefinitions:await editingDefinitions(reportFor(spaceId)), api, endpoint, isCurrent,
      }),
    }));
    return sessions.get(spaceId);
  }
  const namespaced = html => html.replaceAll('data-action="category-review-', 'data-action="home-review-category-');
  const button = (action, label, attrs = '') => `<button type="button" class="tr-btn" data-action="home-review-${action}" ${attrs}>${esc(label)}</button>`;
  const undoBar = () => saved?.context === key()
    ? `<aside role="status" class="tr-review-undo">${esc(saved.kind === 'schedule' ? 'Regular bill added' : 'Classification saved')} · ${esc(saved.merchant)} ${button('undo', 'Undo')}</aside>` : '';
  const itemKey = (spaceId, row) => spaceId+':'+reviewRowKey(row);
  const actionKey = (item, action) => itemKey(item.report.space.id,item.row)+':'+action.kind+':'+action.fingerprint;
  const attributes = ({row, report}) => `data-id="${esc(row.id)}" data-version="${esc(row.version)}" data-space-id="${esc(report.space.id)}"`;
  function account({row,report}) {
    if (row.source_identity && !row.source_identity.authorized_source) return row.budget_account_name;
    return row.source_identity?.account_name || report.accounts?.find(a=>a.id===row.account_id)?.name || row.budget_account_name;
  }
  function smartButton(item, action) {
    const attrs = attributes(item);
    if (action.schedule && !action.schedule.expense_type) return button('promote','Review bill terms',attrs);
    return button('confirm',action.schedule ? 'Confirm schedule' : 'Confirm '+action.label,attrs+' data-kind="'+esc(action.kind)+'" data-fingerprint="'+esc(action.fingerprint)+'"');
  }
  function renderQueueRow(item) {
    const {row, report, actions} = item, spaceId = report.space.id, movement = transferRow(row);
    const plan = actions[0]?.schedule;
    const shortStatus = movement ? movementLabel(row) : plan
      ? [plan.amount_cents !== row.amount_cents ? money(row,Math.abs(plan.amount_cents),report) : '',plan.cadence,'due '+plan.next_due_on].filter(Boolean).join(' · ')
      : actions[0]?.label;
    const accountName = account(item);
    const metadata = [row.date,accountName || report.space.name,getReports().length > 1 && accountName ? report.space.name : '',shortStatus].filter(Boolean);
    const attrs = attributes(item), description = 'tr-review-row-'+itemKey(spaceId,row);
    const describe = html => html.replace('<button ', '<button aria-describedby="'+esc(description)+'" ');
    const fallback = button('details','Review details',attrs);
    const categoryCTA = !movement && !actions.length && !row.split_categories ? namespaced(categorySession(spaceId).slot(row,'primary',description)) : '';
    const primary = categoryCTA || describe((movement ? transferButton(row,spaceId,esc) : actions.length ? smartButton(item,actions[0]) : '') || fallback);
    return `<article class="tr-review-queue-row" data-review-row="${esc(itemKey(spaceId,row))}" data-home-review-space="${esc(spaceId)}">${ledgerActions?.checkbox(row,spaceId)??''}<button type="button" class="tr-review-queue-open" id="${esc(description)}" data-action="home-review-details" ${attrs} aria-haspopup="dialog"><span class="tr-review-queue-icon">${merchantIcon(row)}</span><span class="tr-review-queue-copy"><strong>${esc(row.merchant)}</strong><small>${metadata.map(esc).join(' · ')}</small></span><strong class="tr-review-queue-amount">${esc(money(row,row.amount_cents,report))}</strong></button><div class="tr-review-queue-cta">${primary}</div></article>`;
  }
  function smartCard(item, action) {
    const {row,report} = item, plan = action.schedule, attrs = attributes(item);
    const terms = plan ? `<p>${esc(money(row,Math.abs(plan.amount_cents),report))} · ${esc(plan.cadence)} · Next due ${esc(plan.next_due_on)} · ${esc(plan.category)} · ${plan.expense_type ? esc(plan.expense_type.replaceAll('_',' ')) : 'Choose expense type'}</p>`
      : action.kind === 'refund' ? `<p>Refund category · ${esc(action.category)}</p>` : '';
    const controls = smartButton(item,action)+(plan?.expense_type ? button('promote','Edit schedule',attrs) : '')+
      button('decline','Decline',attrs+' data-kind="'+esc(action.kind)+'" data-fingerprint="'+esc(action.fingerprint)+'"');
    return `<section class="tr-category-suggestion"><strong>${esc(action.label)}</strong><p>${esc(action.reason)}</p>${terms}<p>${esc(action.confidence)} confidence · Evidence ${(action.evidence_ids ?? []).map(id => '#'+esc(id)).join(', ')}</p><div class="tr-category-suggestion-actions">${controls}</div></section>`;
  }
  function detailHtml(item) {
    const {row,report,actions} = item, attrs = attributes(item), spaceId = report.space.id, movement = transferRow(row);
    const category = row.split_categories?.length ? row.split_categories.join(' / ') : row.category_label || row.category || 'Uncategorized';
    const flags = [row.face_punched && 'Face Punched',row.bullshit_spending && 'Spending Opportunity (BS)',row.pending && 'Pending'].filter(Boolean);
    const facts = [row.date,account(item), report.space.name].filter(Boolean).map(esc).join(' · ');
    const categoryDetail = movement ? `<p>${esc(movementLabel(row))} · ${row.transfer_review === 'matched' ? 'Matched' : row.transfer_review === 'changed' ? 'Match needs review' : 'Unmatched'}</p>`
      : `<p>${categoryIcon(row)}${esc(category.replaceAll('_',' '))}</p>`;
    const categoryReview = !movement && !row.split_categories && !actions.some(a => a.kind === 'refund') ? namespaced(categorySession(spaceId).slot(row,'detail')) : '';
    const controls = movement ? transferButton(row,spaceId,esc) : button('edit','Edit transaction',attrs) + (ledgerActions?.detail(row,spaceId)??'') + (!actions.some(a => a.schedule) ? billPromotionButton(row,spaceId,esc) : '');
    return `<header><h2 id="tr-review-detail-title">Transaction details</h2>${button('close-details','Close')}</header><div class="tr-review-detail-summary"><div class="tr-review-detail-heading"><strong>${merchantIcon(row)}${esc(row.merchant)}</strong><strong>${esc(money(row,row.amount_cents,report))}</strong></div><p>${facts}</p>${categoryDetail}${flags.length ? '<p>'+flags.map(esc).join(' · ')+'</p>' : ''}${transactionIdentityHtml(row,{esc})}${row.explanation ? '<p>'+esc(row.explanation)+'</p>' : ''}</div>${actions.map(a=>smartCard(item,a)).join('')}${categoryReview}<div class="tr-review-detail-actions">${controls}</div>`;
  }
  function closeDetail(restore = true) {
    if (!detail) return;
    const {modal, observer, opener, index} = detail;
    detail = null; observer.disconnect(); modal.close(); modal.remove();
    if (restore) {
      const rows = root.querySelectorAll('.tr-review-queue-open');
      let next = opener.isConnected ? opener : rows[Math.min(index, rows.length - 1)];
      if (!next) {
        next = [...root.querySelectorAll('#tr-home-view-picker, [data-home-view][aria-selected="true"]')].find(el=>el.getClientRects().length);
        if (!next) {next = root.querySelector('#tr-content');next?.setAttribute('tabindex','-1');}
      }
      next?.focus({preventScroll:true});
    }
  }
  function openDetail(item, opener) {
    if (!root || !opener) return;
    closeDetail(false);
    const doc = root.ownerDocument, modal = doc.createElement('dialog'), itemId = itemKey(item.report.space.id,item.row), snapshot = key();
    const content = root.querySelector('#tr-content') ?? root;
    const rowOpener = opener.closest('[data-review-row]').querySelector('.tr-review-queue-open');
    const action = opener.dataset.action, fromPrimary = rowOpener !== opener;
    modal.className = 'tr-review-queue-detail';
    modal.setAttribute('aria-labelledby','tr-review-detail-title');
    modal.dataset.homeReviewSpace = item.report.space.id;
    modal.innerHTML = detailHtml(item);
    root.append(modal);
    const observer = new doc.defaultView.MutationObserver(() => {
      if (!detail || detail.modal !== modal) return;
      const article = [...content.querySelectorAll('[data-review-row]')].find(node=>node.dataset.reviewRow === itemId);
      const primary = article?.querySelector('.tr-review-queue-cta button');
      const nextOpener = fromPrimary && primary?.dataset.action === action ? primary : article?.querySelector('.tr-review-queue-open');
      if (key() !== snapshot || !nextOpener || !visibleItems.has(itemId)) {closeDetail();return;}
      if (detail.opener === nextOpener) return;
      detail.opener = nextOpener;
      const focus = modal.querySelector(':focus')?.dataset.action;
      modal.innerHTML = detailHtml(visibleItems.get(itemId));
      ([...modal.querySelectorAll('[data-action]')].find(el=>el.dataset.action===focus) ?? modal.querySelector('button'))?.focus({preventScroll:true});
    });
    detail = {modal,observer,opener,index:[...content.querySelectorAll('.tr-review-queue-open')].indexOf(rowOpener)};
    observer.observe(content,{childList:true,subtree:true});
    modal.addEventListener('cancel',event=>{event.preventDefault();closeDetail();});
    modal.addEventListener('click',event=>{
      if (event.target.closest('[data-action="transfer-match"],[data-action="ledger-history"],[data-action="ledger-delete"]')) closeDetail();
      else if (event.target === modal) {
        const rect=modal.getBoundingClientRect();
        if (event.clientX<rect.left || event.clientX>rect.right || event.clientY<rect.top || event.clientY>rect.bottom) closeDetail();
      }
    });
    modal.showModal();modal.querySelector('[data-action="home-review-close-details"]').focus({preventScroll:true});
  }
  function render() {
    synchronizeContext();
    const reports = getReports(), ctx = getContext();
    const catalogs = new Map(reports.map(report => [report.space.id, definitionList(report)]));
    const all = reports.flatMap(report => (report.transactions ?? []).flatMap(raw => {
      if ((ctx.from && raw.date < ctx.from) || (ctx.through && raw.date > ctx.through) || (ctx.account_id && raw.account_id !== Number(ctx.account_id))) return [];
      const row = normalizedReviewRow(raw, catalogs.get(report.space.id));
      const actions = transferRow(row) ? [] : (report.home_review?.[row.id] ?? []).filter(a => !dismissed.has(actionKey({row,report},a)));
      // Show each allocated ledger row once in its economic space; only owned full purchases have smart actions.
      if ((!raw.editable && !raw.attribution_editable && !raw.source_identity?.authorized_source) || (raw.reviewed && !actions.length && !['unmatched','changed'].includes(raw.transfer_review))) return [];
      return [{report,row,actions}];
    })).sort((a,b) => compareTransactions(a.row,b.row,getSort()) || a.report.space.id - b.report.space.id);
    const personal = ctx.scope==='personal';
    const items = personal ? all.filter(queues[queue][1]) : all;
    const filters = personal && (all.length || queue!=='all') ? '<div class="pa-review-filters" role="group" aria-label="Review queue">'+
      Object.entries(queues).map(([id,[label,match]])=>{
        const count = all.filter(match).length;
        return button('queue',label+' '+count,`data-queue="${id}" aria-pressed="${id===queue}" ${!count && id!=='all' && id!==queue?'disabled':''}`);
      }).join('')+'</div>' : '';
    page = Math.min(page, Math.max(0, Math.ceil(items.length / pageSize) - 1));
    const visible = items.slice(page * pageSize, (page + 1) * pageSize);
    ledgerActions?.setRows(visible.map(({row,report})=>({row,space:report.space.id})),JSON.stringify(['home-review',key(),queue,page]));
    visibleItems = new Map(visible.map(item=>[itemKey(item.report.space.id,item.row),item]));
    for (const report of reports) {
      categorySession(report.space.id).synchronize(visible.filter(item => item.report === report && !item.row.split_categories && !item.actions.some(a => a.kind === 'refund')).map(item => item.row));
    }
    const undo = reports.map(r => `<div data-home-review-space="${esc(r.space.id)}">${namespaced(categorySession(r.space.id).renderUndo())}</div>`).join('');
    const list = visible.map(renderQueueRow).join('');
    const paging = items.length > pageSize ? `<div class="tr-actions">${page ? button('previous','Previous') : ''}<span>Page ${page + 1} of ${Math.ceil(items.length / pageSize)}</span>${(page+1)*pageSize < items.length ? button('next','Next') : ''}</div>` : '';
    return `<section class="tr-panel tr-home-review"><header class="tr-panel-head"><h2>Transaction review</h2>${transactionSortControl(getSort())}</header>${filters}${ledgerActions?.bar()??''}${undoBar()}${undo}${list || (personal ? '<p class="tr-empty">No more entries to review in this group.</p>':'<p class="tr-empty">No purchases need review in this period.</p>')}${paging}</section>`;
  }

  async function handleClick(action, target) {
    if (!action?.startsWith('home-review-')) return false;
    synchronizeContext();
    const snapshot = key();
    if (action === 'home-review-queue') {
      const id = target.dataset.queue;
      if (getContext().scope==='personal' && Object.hasOwn(queues,id)) {
        queue=id; page=0; onRender();
        root.querySelector('[data-queue="'+id+'"]')?.focus({preventScroll:true});
      }
      return true;
    }
    if (action === 'home-review-close-details') {closeDetail(); return true;}
    if (action === 'home-review-details' || action === 'home-review-category-details') {
      const article = target.closest('[data-review-row]'), item = visibleItems.get(article?.dataset.reviewRow);
      if (!item || !reportFor(item.report.space.id)?.transactions?.some(row=>row.id === item.row.id && row.version === item.row.version)) {
        notice('The selected transaction changed. Refresh to review it.');return true;
      }
      openDetail(item,target);return true;
    }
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
      if (action === 'home-review-edit') {closeDetail(); onEdit({...row,space_label:report.space.name},spaceId); return true;}
      const actions = report.home_review?.[id] ?? [];
      const submit = async payload => {
        if (snapshot !== key()) throw Error('Your financial view changed. Reopen the transaction to continue.');
        const result = await api(endpoint(`/transactions/${id}/home-review`,spaceId), 'POST', {...payload,version});
        if (snapshot === key()) saved = {...result,context:snapshot,spaceId,merchant:row.merchant};
      };
      if (action === 'home-review-decline') {
        const proposal = actions.find(a => a.kind === target.dataset.kind && a.fingerprint === target.dataset.fingerprint);
        if (!proposal) throw Error('Refresh to review the current suggestion.');
        dismissed.add(actionKey({row:normalizedReviewRow(row,definitionList(report)),report},proposal));
        onRender();return true;
      }
      if (action === 'home-review-promote') {
        if (!canPromote(row)) throw Error('Choose a posted expense with its full account allocation.');
        const plan = actions.find(a => a.schedule)?.schedule;
        const description = `<p class="tr-subtle">${esc(row.merchant)} · ${esc(row.date)} · ${esc(money(row, Math.abs(row.amount_cents), report))}. Saving adds a recurring plan for this account.</p>`;
        const fields = field('name','Payee or bill name','text',row.merchant) + field('amount','Bill amount','number',Math.abs(plan?.amount_cents ?? row.amount_cents)/100) +
          field('cadence','Repeats','text',plan?.cadence ?? '',[{value:'',label:'Choose frequency'},'weekly','biweekly','monthly','quarterly','yearly']) +
          field('next_due_on','Next due date','date',plan?.next_due_on ?? '') + field('category','Category','text',row.category,report.category_options ?? [row.category]) +
          field('expense_type','Expense type','text',plan?.expense_type ?? '',[{value:'',label:'Choose expense type'},'fixed','essential_variable','discretionary']);
        closeDetail();
        dialog('Make regular bill',description+fields,async values => {
          const amount = minor(values.get('amount'));
          if (amount <= 0 || !values.get('cadence') || !values.get('next_due_on') || !values.get('expense_type')) throw Error('Choose a positive amount, frequency, due date and expense type.');
          await submit({kind:'manual_bill',...(values.get('name')?{name:values.get('name')}:{}),schedule:{amount_cents:-amount,cadence:values.get('cadence'),next_due_on:values.get('next_due_on'),category:values.get('category'),expense_type:values.get('expense_type')}});
          notice('Regular bill added. Undo is available in Transaction review.');
        },'Confirm regular bill');
      } else if (action === 'home-review-confirm') {
        const proposal = actions.find(a => a.kind === target.dataset.kind && a.fingerprint === target.dataset.fingerprint);
        if (!proposal) throw Error('Refresh to review the current suggestion.');
        await submit({kind:proposal.kind,through:ctx.through,fingerprint:proposal.fingerprint});
        if (snapshot === key()) {await onChange(); notice(proposal.schedule ? 'Regular bill added.' : 'Classification confirmed.');}
      }
    } catch (error) {
      if (key() === snapshot) notice(error.message);
    } finally {if (target.isConnected) target.disabled = false;}
    return true;
  }
  return {render,handleClick,resetPage:()=>{page=0;}};
}
