import {cashEvidence,subtotal,feedTiming} from './monthly-plan.js';

const amount = Number.isSafeInteger;
const day = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}/.test(value) ? value.slice(0,10) : null;
export function balanceState(account,today) {
  if (account.current_balance_excluded) return 'history';
  if (!amount(account.balance_cents) || account.currency !== 'USD') return 'unavailable';
  if (!day(account.observed_on ?? account.observed_at)) return 'undated';
  const age = Date.parse(today) - Date.parse(day(account.observed_on ?? account.observed_at));
  if (!Number.isFinite(age) || age < 0) return 'unavailable';
  return age > 2*86400000 ? 'stale' : 'current';
}

export function accountsOverview(data,esc,precise) {
  const rows = data.accounts.map(a=>({...a,observed_on:day(a.observed_on ?? a.observed_at),status:balanceState(a,data.today ?? data.decision_support?.as_of)}));
  const groups = cashEvidence(rows);
  const feeds = (data.connections || []).filter(c=>c.provider==='plaid' && c.status==='connected').map(c=>({
    name:c.institution_name, count:groups.undated.filter(a=>a.connection_id===c.id).length,
    transactions_at:c.provider_transactions_updated_at, checked_at:c.synced_at
  }));
  const review = groups.undated.length + groups.stale.length + groups.unavailable.length;
  const card = (name,items,key,description) => `<button type="button" data-account-list="${key}"><span>${name}<i aria-hidden="true">↗</i></span>
    <strong>${esc(precise(subtotal(items)))}</strong><small>${esc(description)}</small></button>`;
  if (!rows.length) return '';
  return `<section class="pa-cash" aria-label="Cash balances">
    ${groups.connected.length ? card('Connected cash',groups.connected,'connected',groups.connected.length+' reported balances') : ''}
    ${groups.manual.length ? card('Manual & imported',groups.manual,'manual',groups.manual.length+' recorded balances') : ''}
    ${review ? `<button type="button" class="pa-check" data-account-list="check"><span>Check cash balances<i aria-hidden="true">↗</i></span><strong>${review} to check</strong>
    <small>${[groups.undated.length+' undated',groups.stale.length+' older',groups.unavailable.length+' unavailable'].join(' · ')}</small></button>` : ''}
    ${groups.current.length && !review ? card('Dated cash total',groups.current,'cash','Before reserves') : ''}
    ${feedTiming(feeds,data.space?.timezone,esc)}
    ${review ? '<p>Only dated, current balances can establish opening cash. A sync time is different from the date of a balance.</p>':''}
  </section>`;
}

export function accountTags(a,today) {
  const status = balanceState(a,today);
  const check = a.kind === 'cash' && !['current','history'].includes(status);
  return [a.kind, status, check ? 'check' : '', a.kind === 'cash' && !['history','unavailable'].includes(status) ? (a.connection_id?'connected':'manual') : ''].join(' ');
}

export const transactionTypes = {
  deposits:['Deposits',row=>row.amount_cents>0 && ['income','owner_distribution','owner_wages','unclassified_deposit'].includes(row.flow)],
  unknown:['Check deposits',row=>row.amount_cents>0 && (row.flow==='unclassified_deposit' || !row.reviewed && ['income','owner_distribution','owner_wages'].includes(row.flow))],
  purchases:['Purchases & refunds',row=>['expense','refund'].includes(row.flow)],
  payments:['Loan & card payments',row=>['card_payment','debt_payment'].includes(row.flow)],
  transfers:['Transfers',row=>row.flow==='transfer'],
};

export function filterTools(title,placeholder,options) {
  return `<div class="pa-filter"><input type="search" data-list-search aria-label="${title}" placeholder="${placeholder}" autocomplete="off">
    <select aria-label="Filter ${title.toLowerCase()}" data-list-type>${options.map(([key,label])=>`<option value="${key}">${label}</option>`).join('')}</select>
    <span aria-live="polite" data-list-result></span></div>`;
}

export function filterRows(group, type) {
  if (!group) return;
  const search = group.querySelector('[data-list-search]'), picker = group.querySelector('[data-list-type]');
  if (!picker || !search) return;
  if (type !== undefined) {search.value='';picker.value=type;}
  const rows = [...group.querySelectorAll('[data-list-item]')];
  const query = search.value.trim().toLocaleLowerCase();
  const kind = picker.value;
  let count = 0;
  for (const row of rows) {
    const matches = !kind || row.dataset.listItem.split(' ').includes(kind);
    row.hidden = !(matches && (!query || row.dataset.listName.toLocaleLowerCase().includes(query)));
    if (!row.hidden) count++;
  }
  for (const section of group.querySelectorAll('[data-list-section]')) {
    section.hidden = !section.querySelector('[data-list-item]:not([hidden])');
    const total = section.querySelector('[data-account-group-total]');
    if (total) total.hidden = !!(kind || query);
  }
  group.querySelector('[data-list-result]').textContent = count ? count+' of '+rows.length : 'No matches';
}

const relatedViews = {
  house:[['assets','View net worth'],['debt','Review mortgage and debt']],
  assets:[['house','House details'],['debt','Plan repayments'],['accounts','Check balances']],
  medical:[['home-bills','Payment calendar'],['planning','Review cash reserves']],
  bills:[['home-bills','Open calendar'],['budget','Review budgets'],['planning','See monthly costs']],
  history:[['money-flow','Trace money flow'],['analysis','Explore spending']],
  'money-flow':[['history','Compare months'],['home-transactions','Find a transaction']],
  'home-pies':[['analysis','Explore spending'],['budget','Compare with budget']],
  anomalies:[['home-review','Review entries'],['analysis','Explore categories']],
  'legacy-overview':[['planning','Monthly plan'],['history','Recorded history']],
  'budget-targets':[['budget','Return to budget'],['planning','Check monthly costs']],
};

export function personalRoutes(view) {
  const links = relatedViews[view];
  if (!links) return '';
  return '<nav class="pa-related" aria-label="Related household tools">'+links.map(([key,label]) =>
    `<button type="button" data-action="vf-navigate" data-view="${key}">${label} <span aria-hidden="true">→</span></button>`).join('')+'</nav>';
}

export function installPersonalTools(root) {
  const update = event => {
    if (event.target.matches('[data-list-search],[data-list-type]')) filterRows(event.target.closest('[data-filter-list]'));
  };
  root.addEventListener('input',update);
  root.addEventListener('change',update);
  root.addEventListener('click',event=>{
    const accounts = event.target.closest('[data-account-list]');
    if (accounts) {
      const menu = root.querySelector('.tr-account-list-menu');
      if (!menu) return;
      menu.open = true;
      filterRows(menu, accounts.dataset.accountList);
      menu.querySelector('[data-list-type]')?.focus({preventScroll:true});
      menu.scrollIntoView({block:'start'});
      menu.querySelector('.tr-account-list-popover')?.scrollTo(0,0);
    }
    const jump = event.target.closest('[data-personal-jump]');
    if (jump) {
      const node = root.querySelector(jump.dataset.personalJump);
      if (!node) return;
      if (node.matches('[data-pt-wizard]')) {
        const goal = node.querySelector('[data-goal="runway"]');
        if (goal) {goal.click();return;}
        node.scrollIntoView({block:'start'});
        node.querySelector('[name="pt-runway-method"]')?.focus({preventScroll:true});
        return;
      }
      if (node.matches('details')) node.open = true;
      node.scrollIntoView({block:'start'});
      if (!node.matches('details')) node.tabIndex=-1;
      (node.matches('details') ? node.querySelector('summary') : node)?.focus({preventScroll:true});
    }
  });
}
