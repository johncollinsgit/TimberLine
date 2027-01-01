import {minor, recordedDifference} from './money.js';

const known = Number.isSafeInteger;
const inputValue = value => known(value) ? (value / 100).toFixed(2) : '';
const sum = (...amounts) => amounts.every(known) ? amounts.reduce((total, value) => total + value, 0) : null;
const shortDate = value => new Intl.DateTimeFormat('en-US', {month:'short', day:'numeric', timeZone:'UTC'}).format(new Date(value+'T12:00:00Z'));

const longDate = day => new Intl.DateTimeFormat('en-US', {month:'short', day:'numeric', year:'numeric', timeZone:'UTC'}).format(new Date(day+'T12:00:00Z'));

export function feedTiming(feeds, timezone, esc) {
  const stamp = raw => {
    if (!raw || !Number.isFinite(Date.parse(raw))) return '';
    try {
      return new Intl.DateTimeFormat('en-US',{timeZone:timezone || 'UTC',month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit',timeZoneName:'short'}).format(new Date(raw));
    } catch { return ''; }
  };
  return (feeds ?? []).filter(feed=>feed.count>0).map(feed=>{
    const updated = stamp(feed.transactions_at), checked = stamp(feed.checked_at);
    return `<div class="mp-feed"><strong>${esc(feed.name || 'Plaid')} · ${esc(String(feed.count))} ${feed.count===1?'balance':'balances'} without a bank date</strong>
      ${updated?'<span>Transactions updated '+esc(updated)+'</span>':''}
      ${checked?'<span>Feed checked '+esc(checked)+'</span>':''}
      <span>Plaid supplied no balance timestamp. The forecast keeps opening cash unverified.</span></div>`;
  }).join('');
}

export function cashEvidence(accounts) {
  const groups = {connected:[], manual:[], current:[], undated:[], stale:[], unavailable:[]};
  for (const row of accounts) {
    if (row.current_balance_excluded || (row.kind && row.kind !== 'cash')) continue;
    if (row.currency !== 'USD' || !known(row.balance_cents)) {
      groups.unavailable.push(row);
      continue;
    }
    groups[row.connected || row.connection_id ? 'connected' : 'manual'].push(row);
    if (!row.observed_on) groups.undated.push(row);
    else if (row.status === 'current') groups.current.push(row);
    else if (row.status === 'stale') groups.stale.push(row);
    else groups.unavailable.push(row);
  }
  return groups;
}

export function subtotal(rows) {
  return rows.length ? sum(...rows.map(row => row.balance_cents)) : null;
}

function amount(value) {
  if (value === undefined || value === null) throw Error('Reopen your monthly plan to load the latest figures.');
  const text = String(value).trim();
  if (!text) return null;
  const cents = minor(text.replace(/^\$?([0-9]{1,3}(?:,[0-9]{3})+|[0-9]+)(\.\d{1,2})?$/, (_, whole, fraction) => whole.replaceAll(',', '') + (fraction ?? '')));
  if (cents < 0 || cents > 100000000000) throw Error('Enter a monthly amount from $0 to $1 billion.');
  return cents;
}

export function monthlyDraft(data, values) {
  const m = data.household_trajectory.monthly;
  const sources = data.planning.sources;
  const entries = sources.map((row,index) => [row.category,amount(values.get('pay-'+index))]);
  const overrides = Object.fromEntries(entries.filter(([,value]) => known(value)));
  const flexible = amount(values.get('flexible'));
  const income = m.can_estimate_income !== false && (Object.keys(overrides).length || m.has_income_history)
    ? sum(...sources.map(row => overrides[row.category] ?? row.historical_monthly_cents)) : null;
  const fixed = sum(m.fixed_cents, m.medical_installments_cents);
  const target = sum(fixed, flexible ?? m.historical_flexible_cents);
  const optional = sum(m.goals_cents, m.debt_extra_cents);
  const net = recordedDifference(income, target);
  const limit = recordedDifference(income, sum(fixed,optional));
  return {income, target, net, after:recordedDifference(net, optional), limit,
    body:{monthly_plan_version:data.monthly_plan_version, income_expectations:overrides, flexible_monthly_cents:flexible}};
}

// Plan and Debt use the household's calendar-month basis, including its explicit overrides.
export function monthlyPlan(data, {esc, precise}) {
  const h = data.household_trajectory, m = h.monthly, actual = h.pace[0];
  const money = value => known(value) ? esc(precise(value)) : 'Needs review';
  const net = recordedDifference(m.expected_income_cents, m.sustainable_cents);
  const withGoals = recordedDifference(m.expected_income_cents, m.with_goals_cents);
  const netLabel = !known(net) ? 'Complete your estimate' : net < 0 ? 'Monthly shortfall' : 'Left after costs';
  const canEdit = data.household_runway?.can_edit === true;
  const link = (label,view) => `<button type="button" data-action="plan-nav" data-view="${view}">${esc(label)} <span aria-hidden="true">→</span></button>`;
  const row = (label,value,detail='') => `<div class="mp-row"><span>${label}${detail ? '<small>'+esc(detail)+'</small>' : ''}</span><b>${money(value)}</b></div>`;
  const income = m.expected_income_cents, costs = m.sustainable_cents;
  const bars = [income,costs].every(known) ? [income,costs].map((value,i) =>
    `<div class="mp-comparison"><span>${i?'Living costs':'Take-home'}</span><i><i style="width:${Math.max(0,value)/Math.max(1,income,costs)*100}%"></i></i><b>${money(value)}</b></div>`).join('') : '';
  const missing = data.planning.debt_strategy?.missing?.length ?? 0;
  const installments = (data.planning.fixed_records || []).filter(row=>row.scheduled_on && row.through && known(row.monthly_cents));
  const cashOnly = installments.reduce((cents,row)=>cents+row.monthly_cents,0);
  const unresolved = Math.max(0,missing-installments.length);
  const editable = canEdit ? '<button type="button" data-action="plan-monthly-edit">Edit monthly plan</button>' : '<span>Only the household owner can save changes.</span>';
  const partial = m.status !== 'estimated' || data.planning.provisional;
  const recorded = actual ? `<section class="mp-actual"><header><h2>Recorded this month</h2><span>${shortDate(actual.from)} – ${shortDate(actual.through)}</span></header>
    ${row('Reviewed income',actual.income_cents)}${row('Net spending',actual.spending_cents)}
    ${row('Loan payments',actual.debt_service_cents)}${row('Card payments',actual.card_payment_cents)}
    <p>${actual.status !== 'covered' ? 'Partial records. ' : ''}Card purchases count as spending. Payments are shown separately.</p>
    <div>${link('Transactions','home-transactions')}${link('Budget','budget')}</div></section>` : '';
  return `<div class="mp-overview">
    <section class="mp-result">
      <div class="mp-asof">Monthly estimate · ${esc(shortDate(h.as_of))}${partial ? ' · Partial' : ''}</div>
      <h2>${netLabel}</h2>${known(net) ? '<strong class="mp-figure">'+money(Math.abs(net))+'</strong>' : '<p>Check your expected income and everyday spending.</p>'}
      ${bars}
      ${known(withGoals) && withGoals !== net ? '<p>Including savings and extra debt payments, '+money(Math.abs(withGoals))+(withGoals < 0 ? ' short.' : ' left.')+'</p>' : ''}
      <div class="mp-actions">${editable}<button type="button" data-personal-jump="[data-pt-wizard]">Preview cash ↓</button></div>
    </section>
    <section class="mp-breakdown"><header><h2>Monthly plan</h2></header>
      ${row('Expected take-home',income,data.planning.sources.some(source=>source.user_entered)?'Includes your estimates':'Reviewed income history')}
      ${row('Bills & debt payments',m.fixed_cents,'Confirmed schedules')}
      ${m.medical_installments_cents ? row('Medical installments',m.medical_installments_cents) : ''}
      ${row('Everyday spending',m.flexible_cents,m.flexible_source==='owner_override'?'Your saved estimate':'Prior calendar months')}
      ${row('Savings & extra debt',sum(m.goals_cents,m.debt_extra_cents),'Optional')}
      <div>${link('Bills & goals','bills')}${link('Debt','debt')}</div>
    </section>${recorded}
  </div>
  ${installments.length ? `<details class="mp-installments"><summary>${money(cashOnly)} in monthly installments included</summary>
    ${installments.map(item=>row(esc(item.name),item.monthly_cents,'Scheduled '+longDate(item.scheduled_on)+' · regular amount through '+longDate(item.through))).join('')}
    <p>These payments count toward living costs. Payoff dates still need full terms. Check past payments against your statement.</p></details>` : ''}
  ${missing ? `<div class="mp-attention"><span>${installments.length ? (unresolved?unresolved+' '+(unresolved===1?'payment amount is':'payment amounts are')+' still missing. ':'')+'Payoff terms need review.' : 'Check '+missing+' debt '+(missing===1?'item':'items')+'. Missing terms can change the monthly estimate.'}</span>${link('Review terms','debt')}</div>` : ''}`;
}

export function openingCash(data, {esc,precise}) {
  const {cash,medical} = data.household_trajectory;
  const runway = data.household_runway;
  const g = cashEvidence(cash.accounts);
  const line = (name,value) => `<div class="mp-row"><span>${esc(name)}</span><b>${esc(precise(value))}</b></div>`;
  const status = [g.undated.length && g.undated.length+' undated',g.stale.length && g.stale.length+' older',g.unavailable.length && g.unavailable.length+' unavailable'].filter(Boolean).join(' · ');
  return `<section class="mp-cash"><header><h2>Cash for your forecast</h2><button type="button" data-action="plan-nav" data-view="accounts">Review accounts →</button></header>
    <div class="mp-cash-columns"><div>
      ${g.connected.length ? line('Connected balances ('+g.connected.length+')',subtotal(g.connected)) : ''}
      ${g.manual.length ? line('Manual & imported ('+g.manual.length+')',subtotal(g.manual)) : ''}
      <p>${esc(status || (cash.accounts.length ? 'Dated account balances' : 'No cash accounts'))}. ${status ? 'These subtotals may include old balances.' : ''}</p>
      ${feedTiming(cash.undated_feeds,data.space?.timezone,esc)}
    </div><div>
      ${line('Reserved for medical bills',cash.medical_reserved_cents)}
      ${runway?.pledged_cents ? line('Already saved for goals',runway.pledged_cents) : ''}
      ${medical.unlinked_share_cents>0 ? line('Medical deposits to match',medical.unlinked_share_cents) : ''}
      ${known(runway?.available_cents) ? line('Opening cash',runway.available_cents) : '<p>Opening cash needs confirmation. Enter usable cash after reserves in Savings runway for a preview.</p>'}
    </div></div></section>`;
}

export function editMonthlyPlan(data,{dialog,esc,precise,save}) {
  if (!data.household_runway?.can_edit) throw Error('Only the household owner can edit this plan.');
  const m = data.household_trajectory.monthly;
  const field = (key,label,value,history) => `<label><span>${esc(label)}<small>${known(history) ? 'History '+esc(precise(history)) : 'History unavailable'}</small></span>
    <input name="${key}" inputmode="decimal" type="text" value="${inputValue(value)}" placeholder="${inputValue(history)||'Enter amount'}" autocomplete="off"></label>`;
  const active = [], other = [];
  data.planning.sources.forEach((source,i)=>{
    const history = source.ids?.length || m.has_income_history ? source.historical_monthly_cents : null;
    const group = !i || source.user_entered || source.expected_monthly_cents || source.ids?.length ? active : other;
    group.push(field('pay-'+i,source.label,source.user_entered?source.expected_monthly_cents:null,history));
  });
  const html = `<div class="mp-editor"><div class="mp-live" aria-hidden="true"></div><p>Enter monthly amounts in dollars. Blank uses history. Enter 0 to exclude a source.</p>
    <h3>Monthly costs</h3>
    <div class="mp-row"><span>Scheduled payments</span><b>${esc(precise(sum(m.fixed_cents,m.medical_installments_cents)))}</b></div>
    ${field('flexible','Everyday spending',m.flexible_source==='owner_override'?m.flexible_cents:null,m.historical_flexible_cents)}
    <div class="mp-editor-actions"><button type="button" data-mp-limit hidden></button></div>
    <h3>Take-home by source</h3>${active.join('')}
    ${other.length ? '<details><summary>Other income sources ('+other.length+')</summary>'+other.join('')+'</details>' : ''}
    <div class="mp-editor-actions"><button type="button" data-mp-reset>Use history</button></div>
    <output aria-live="polite"></output><p>Saving updates the household estimate. Category budgets, bank records and dated forecasts stay separate.</p></div>`;
  dialog('Edit monthly plan',html,values=>save(monthlyDraft(data,values).body),'Save plan');
  const editor = document.querySelector('#tr-fields .mp-editor');
  const form = editor.closest('form');
  const limit = editor.querySelector('[data-mp-limit]');
  function preview() {
    const output = editor.querySelector('output');
    const live = editor.querySelector('.mp-live');
    limit.hidden = true;
    try {
      const next = monthlyDraft(data,new FormData(form));
      const label = (name,value) => '<span>'+name+'</span><b>'+esc(precise(value))+'</b>';
      live.innerHTML = label('After costs',next.net)+label('After goals',next.after);
      output.innerHTML = label('Take-home',next.income)+label('Living costs',next.target)+label('After costs',next.net)+label('After optional goals',next.after);
      if (known(next.limit) && next.limit >= 0 && next.limit <= 100000000000) {
        limit.hidden = false;
        limit.textContent = 'Try '+precise(next.limit)+' to break even after goals';
        limit.onclick = () => {form.elements.flexible.value = inputValue(next.limit); preview(); form.elements.flexible.focus();};
      }
    } catch (error) {live.textContent = output.textContent = error.message;}
  }
  editor.addEventListener('input',preview);
  editor.querySelector('[data-mp-reset]').onclick = () => {
    editor.querySelectorAll('input').forEach(input=>{input.value='';});
    preview();
    form.elements.flexible.focus();
  };
  preview();
}
