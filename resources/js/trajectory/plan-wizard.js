import {minor} from './money.js';
import {projectMetalsBackup, projectRunway, runwayMonths} from './plan-runway-forecast.js';
import './plan-wizard.css';

const arrow = '<svg class="pt-goal-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>';
const dateShort = new Intl.DateTimeFormat('en-US', {month:'short',day:'numeric',timeZone:'UTC'});
const choices = {
  runway: {title:'Savings runway', icon:'M3 18l6-7 4 3 8-9M14 5h7v7'},
  bills: {title:'Upcoming bills', icon:'M7 3v4m10-4v4M3 10h18M5 5h14q2 0 2 2v12q0 2-2 2H5q-2 0-2-2V7q0-2 2-2zM8 15l3 3 5-5', view:'home-bills'},
  debt: {title:'Debt payoff', icon:'M5 5h14q3 0 3 3v8q0 3-3 3H5q-3 0-3-3V8q0-3 3-3zM2 10h20M6 15h4', view:'debt'},
};
const dateFormat = new Intl.DateTimeFormat('en-US', {month:'short',timeZone:'UTC'});
const fullMonth = new Intl.DateTimeFormat('en-US', {month:'long',year:'numeric',timeZone:'UTC'});
const monthDate = value => new Date((value ?? '') + '-01T12:00:00Z');
const monthName = value => {
  const date = monthDate(value);
  return Number.isNaN(date.valueOf()) ? 'Unknown' : fullMonth.format(date);
};
const dollars = value => Number.isSafeInteger(value) ? String(value/100) : '';
const nonnegative = value => {
  const amount = minor(value);
  if (amount < 0) throw new Error('Enter an amount of zero or more.');
  return amount;
};
const numberValue = Number.isSafeInteger;
const ounces = value => Number(value).toLocaleString('en-US', {maximumFractionDigits:3});

export function createPlanWizard({getData, esc, precise, btn, api, endpoint, load}) {
  let space, goal, draft, status, saving;
  const cash = value => numberValue(value) ? precise(value) : 'Unknown';
  function key() {
    const viewer = document.querySelector('#trajectory')?.dataset.viewerId;
    return viewer && space ? 'trajectory:plan-goal:' + viewer + ':' + space : null;
  }
  function readGoal() {
    const storageKey = key();
    try {
      const value = storageKey && window.localStorage.getItem(storageKey);
      return Object.hasOwn(choices,value) ? value : null;
    } catch { return null; }
  }
  function choose(value) {
    goal = value;
    const storageKey = key();
    if (!storageKey) return;
    try {
      if (value) window.localStorage.setItem(storageKey,value);
      else window.localStorage.removeItem(storageKey);
    } catch { /* Planning remains available without browser storage. */ }
  }
  function reset() {
    const data = getData();
    if (space === data.space.id) return;
    space = data.space.id;
    goal = readGoal() || (data.household_runway?.config?.business_space_id ? 'runway' : null);
    draft = {extra:'', opening:'', cost:'', income:'', withMetals:false, flat:false};
    status = '';
    saving = false;
  }
  function whatIf(report) {
    let extra = 0;
    try {
      extra = draft.extra.trim() === '' ? 0 : nonnegative(draft.extra);
      const manual = [draft.opening,draft.cost,draft.income].some(value => value.trim() !== '');
      const recordedMonths = [...(report.bridge ?? []),...(report.months ?? [])];
      if (!manual && !draft.flat) return {available_cents:report.available_cents, monthly_cost_cents:report.monthly_cost_cents,
        rows:recordedMonths, reserveMonths:report.config?.reserve_months ?? 1, extra};
      const available = draft.opening.trim() ? minor(draft.opening) : report.available_cents;
      const cost = draft.cost.trim() ? nonnegative(draft.cost) : report.monthly_cost_cents;
      const income = draft.income.trim() ? nonnegative(draft.income) : null;
      if (draft.flat) {
        const monthly = getData().household_trajectory.monthly;
        const next = runwayMonths(report.as_of.slice(0,7),13).slice(1);
        const spending = draft.cost.trim() ? cost : monthly.sustainable_cents;
        return {available_cents: draft.opening.trim() ? available : null, monthly_cost_cents:spending, extra, manual:true,
          rows:next.map(month => ({month,cost_cents:spending, expected_pay_cents:income ?? monthly.expected_income_cents,
            other_income_cents:0, planned_support_cents:0, status:'manual'}))};
      }
      const months = recordedMonths.map(row => ({...row,
        ...(draft.cost.trim() ? {cost_cents:cost} : {}),
        ...(income !== null ? {expected_pay_cents:income,other_income_cents:0} : {})}));
      const now = new Date();
      const start = report.as_of?.slice(0,7) ?? (report.year > now.getFullYear() ? report.year + '-01' : now.toISOString().slice(0,7));
      const fallback = runwayMonths(start).filter(month => !report.year || month.startsWith(String(report.year))).map(month => ({
        month, cost_cents:cost, expected_pay_cents:income, other_income_cents:0, planned_support_cents:0, status:'manual',
      }));
      return {available_cents:available, monthly_cost_cents:cost, rows:months.length ? months : fallback,
        reserveMonths:report.config?.reserve_months ?? 1, extra, manual:true};
    } catch (error) { return {error:error.message}; }
  }
  function milestoneDate(projection, field) {
    if (field === 'reserveMonth' && !numberValue(projection.reserve)) return 'Needs spending';
    if (field === 'reserveMonth' ? projection.openingReserve : projection.openingZero) return 'At opening';
    if (projection[field]) return monthName(projection[field]);
    return projection.reviewMonth || !projection.through ? 'Needs review' : 'After ' + monthName(projection.through);
  }
  function timeline(projection, year) {
    const inYear = projection.months.filter(row => row.month.startsWith(String(year) + '-'));
    const months = inYear.length ? inYear : projection.months.slice(-12);
    if (!months.length) return '';
    const balances = months.map(row => row.balance_cents);
    const upper = Math.max(0,...balances), lower = Math.min(0,...balances);
    const y = value => 9 + 92 * (upper - value) / (upper - lower || 1);
    const x = index => (index + .5) * 320 / months.length;
    const point = index => x(index) + ',' + y(balances[index]);
    const path = 'M' + months.map((_,i) => point(i)).join(' L');
    const zero = y(0);
    const selected = Math.max(0,months.findIndex(row => row.month === projection.gapMonth));
    const markers = months.map((row,i) => {
      const color = row.month === projection.zeroMonth ? '#ffab95'
        : row.month === projection.reserveMonth ? '#ffd07f' : '';
      if (!color && i && i !== months.length - 1) return '';
      return '<circle cx="' + x(i) + '" cy="' + y(row.balance_cents) + '" r="' + (color ? 5 : 3.3) +
        '" fill="' + (color || (row.balance_cents < 0 ? '#ffab95' : '#bbf0d7')) + '" stroke="#12473f" stroke-width="1.7"/>';
    }).join('');
    const describe = row => monthName(row.month) + ' · ' + cash(row.balance_cents);
    const marks = months.map((row,index) => {
      const description = describe(row);
      return '<li data-x="' + x(index) + '" data-y="' + y(row.balance_cents) + '" title="' + esc(description) + '"><span aria-hidden="true">' + esc(dateFormat.format(monthDate(row.month))) +
        '</span><span class="sr-only">' + esc(description) + '</span></li>';
    }).join('');
    // The zero line and fill use the same linear scale as the closing balances.
    return `<div class="pt-cash-path">
      <svg viewBox="0 0 320 110" aria-hidden="true">
        <defs>
          <linearGradient id="pt-cash-shade" x2="0" y2="1"><stop stop-color="#86e7b9" stop-opacity=".4"/><stop offset="1" stop-color="#86e7b9" stop-opacity=".02"/></linearGradient>
          <clipPath id="pt-short-zone"><rect x="0" y="${zero}" width="320" height="${110-zero}"/></clipPath>
        </defs>
        <path d="${path} L${x(months.length-1)},${zero} L${x(0)},${zero} Z" fill="url(#pt-cash-shade)"/>
        <path d="M0 ${zero}H320" stroke="#ffffff70" stroke-dasharray="3 4"/>
        <path d="${path}" stroke="#abf3ce" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
        <path d="${path}" stroke="#ffb9a7" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" fill="none" clip-path="url(#pt-short-zone)"/>
        ${markers}
        <circle class="pt-cash-point" r="5" fill="#143f35" stroke="#fff" stroke-width="2" visibility="hidden"/>
      </svg>
      ${months.length > 1 ? `<input type="range" name="pt-runway-month" min="0" max="${months.length-1}" value="${selected}"
        aria-label="Closing cash by month" aria-valuetext="${esc(describe(months[selected]))}">` : ''}
      <span class="pt-zero" style="top:${zero / 110 * 100}%">$0</span>
      </div><ol class="pt-runway-timeline" aria-label="Closing cash by month" style="--pt-runway-columns:${months.length}">${marks}</ol>`;
  }
  function metalValues(report) {
    let remainingReserve = Number(report.config?.silver_reserve_ounces ?? 0);
    let first = 0, reserve = 0, missingFirst = false, missingReserve = false;
    const byMetal = {};
    for (const lot of report.metals ?? []) {
      const fine = Number(lot.fine_ounces);
      if (!Number.isFinite(fine) || fine <= 0) {
        missingFirst = true;
        if (lot.metal === 'silver' && remainingReserve > 0) missingReserve = true;
        continue;
      }
      const protectedOunces = lot.metal === 'silver' ? Math.min(remainingReserve,fine) : 0;
      remainingReserve -= protectedOunces;
      const estimated = lot.estimated_net_cents;
      const valid = numberValue(estimated) && estimated >= 0 && !['unavailable','stale','stale_or_market_closed'].includes(lot.status);
      if (!valid) {
        if (fine > protectedOunces) missingFirst = true;
        if (protectedOunces) missingReserve = true;
        continue;
      }
      const held = Math.round(estimated * protectedOunces / fine);
      first += estimated - held;
      reserve += held;
      const group = byMetal[lot.metal] ?? {fine:0,net:0};
      group.fine += fine - protectedOunces;
      group.net += estimated - held;
      byMetal[lot.metal] = group;
    }
    return {first:missingFirst ? null : first, reserve:missingReserve || remainingReserve > 0 ? null : reserve, byMetal};
  }
  function laterShortfall(model) {
    if (model?.gapMonth) return 'Next gap in ' + monthName(model.gapMonth);
    if (model?.reviewMonth) return 'Needs review from ' + monthName(model.reviewMonth);
    return model?.through ? 'Covered through ' + monthName(model.through) : 'No estimate';
  }
  function metals(report, inputs, projected) {
    if (!(report.metals ?? []).length) return '';
    const values = metalValues(report);
    const backup = draft.withMetals ? projectMetalsBackup(inputs,projected,values.first,values.reserve) : {};
    const totalReserve = report.config?.silver_reserve_ounces ?? 0;
    const portions = projected.gapCents > 0 && values.first > 0 ? ['gold','silver'].flatMap(metal => {
      const tier = values.byMetal[metal];
      if (!tier || tier.net < projected.gapCents || tier.fine <= 0) return [];
      return [ounces(Math.min(tier.fine, Math.ceil(projected.gapCents * tier.fine / tier.net * 1000) / 1000)) + ' oz ' + metal];
    }) : [];
    return '<details class="pt-runway-backup"' + (draft.withMetals ? ' open' : '') + '><summary>Metals backup' +
      (numberValue(values.first) ? '<span>Est. ' + esc(cash(values.first)) + '</span>' : '') + '</summary>' +
      '<div class="pt-runway-fact"><span>First sale estimate</span><strong>' + esc(cash(values.first)) + '</strong></div>' +
      (totalReserve ? '<div class="pt-runway-fact"><span>Last resort · ' + esc(ounces(totalReserve)) +
        ' oz silver</span><strong>' + esc(cash(values.reserve)) + '</strong></div>' : '') +
      (projected.gapMonth && values.first > 0 ? '<label class="pt-runway-check"><input type="checkbox" name="pt-runway-metals" ' +
        (draft.withMetals ? 'checked' : '') + '> Show what a sale could cover</label>' : '') +
      (backup.first ? '<p class="pt-runway-note">First sale · ' + esc(laterShortfall(backup.first)) + '</p>' : '') +
      (backup.reserve ? '<p class="pt-runway-note">With last-resort silver · ' + esc(laterShortfall(backup.reserve)) + '</p>' : '') +
      '<details><summary>Holdings and prices</summary>' +
      (portions.length ? '<p class="pt-runway-note">Estimated to cover the first gap · ' + esc(portions.join(' or ')) + '</p>' : '') +
      '<ul class="pt-runway-prices">' + report.metals.map(lot =>
        '<li><strong>' + esc(lot.name) + '</strong><span>' + esc(Number(lot.fine_ounces) > 0 ? ounces(lot.fine_ounces) + ' oz fine' : 'Weight unknown') +
        ' · ' + esc(cash(lot.estimated_net_cents)) + '</span><small>' + esc([lot.status?.replaceAll('_',' '),lot.quote_at].filter(Boolean).join(' · ')) +
        '</small></li>').join('') + '</ul><p class="pt-runway-note">Estimated proceeds can change. This scenario assumes a sale before the first uncovered month.</p></details></details>';
  }
  function rowsDetail(projection,extra) {
    if (!projection.months.length) return '';
    const rows = projection.months.map(row => '<tr><th scope="row">' + esc(monthName(row.month)) +
      (row.actual_through ? '<small>Through ' + esc(row.actual_through) + '</small>' : '') +
      '</th><td>' + esc(cash(row.expected_pay_cents + row.other_income_cents + extra)) +
      (row.paid_cents > 0 ? '<small>Plus ' + esc(cash(row.paid_cents)) + ' already received</small>' : '') + '</td><td>' +
      esc(cash(row.cost_cents + row.planned_support_cents)) + '</td><td>' + esc(cash(row.balance_cents)) + '</td></tr>').join('');
    return '<details class="pt-runway-months"><summary>Month by month</summary><table class="pt-table"><caption>Forecast income and costs still to come</caption>' +
      '<thead><tr><th scope="col">Month</th><th scope="col">Income</th><th scope="col">Costs</th><th scope="col">Cash</th></tr></thead><tbody>' +
      rows + '</tbody></table></details>';
  }
  function result(report) {
    const input = whatIf(report);
    if (input.error) return {summary:'<p class="pt-runway-note" role="alert">' + esc(input.error) + '</p>',details:''};
    const projected = projectRunway(input);
    const issues = report.issues ?? [];
    if (!numberValue(input.available_cents)) {
      return {summary:'<div class="mp-no-cash"><h3>What cash can you use?</h3><p>Enter a balance after medical reserves and savings commitments. This preview leaves account balances untouched.</p></div>',details:''};
    }
    const note = projected.gapMonth ? cash(projected.gapCents) + ' short in ' + monthName(projected.gapMonth)
      : projected.reviewMonth ? 'Check inputs for ' + monthName(projected.reviewMonth)
      : projected.through ? cash(projected.endCash) + ' after ' + monthName(projected.through)
      : 'Add opening cash, spending or income below.';
    const reserveKnown = numberValue(projected.minimumForReserve);
    const target = reserveKnown ? projected.minimumForReserve : projected.minimum;
    const extraNeeded = numberValue(target) ? Math.max(target - input.extra,0) : null;
    const incomeLabel = (input.extra ? 'Still needed' : 'Extra income') +
      (reserveKnown ? ' to keep a month in reserve' : ' to cover costs');
    const coverOnly = reserveKnown && projected.minimum !== target && extraNeeded > 0
      ? '<div class="pt-runway-cover">To cover costs only <strong>' +
        esc(cash(Math.max(projected.minimum - input.extra,0))) + '/mo</strong></div>' : '';
    const preview = input.extra || extraNeeded > 0
      ? '<button type="button" data-action="pt-runway-preview" data-cents="' + (input.extra ? 0 : target) +
        '">' + (input.extra ? 'Reset' : 'Try it') + '</button>' : '';
    const config = report.config;
    const business = config?.business_name ?? report.businesses?.find(row => Number(row.id) === Number(config?.business_space_id))?.name;
    const reserve = numberValue(projected.reserve)
      ? '<div class="pt-runway-fact"><span>One month of living expenses</span><strong>' + esc(cash(projected.reserve)) + '</strong></div>' : '';
    const opening = numberValue(input.available_cents)
      ? '<div class="pt-runway-fact"><span>Opening cash available</span><strong>' + esc(cash(input.available_cents)) + '</strong></div>' : '';
    const businessName = !input.manual && business && numberValue(config?.share_bps)
      ? '<div class="pt-runway-fact"><span>' + esc(business) + '</span><strong>' + esc(dollars(config.share_bps)) + '% of gross sales</strong></div>' : '';
    const evidence = reserve || opening || businessName ? '<details class="pt-runway-basis"><summary>Forecast inputs</summary>' +
      opening + reserve + businessName + '</details>' : '';
    const protectedThrough = numberValue(projected.reserve) && projected.through && !projected.reviewMonth &&
      !projected.reserveMonth && !projected.openingReserve;
    const milestones = protectedThrough
      ? '<div class="pt-runway-covered"><span>One month in reserve through</span><strong>' + esc(monthName(projected.through)) + '</strong></div>'
      : `<div class="pt-runway-dates">
        <div><span>One month left</span><strong>${esc(milestoneDate(projected,'reserveMonth'))}</strong></div>
        <div><span>Cash runs out</span><strong>${esc(milestoneDate(projected,'zeroMonth'))}</strong></div>
      </div>`;
    const summary = `<div class="pt-runway-hero">
      <div class="pt-runway-top"><span>${input.manual || input.extra ? 'Cash preview' : 'Projected cash'}</span><span>${draft.flat ? '12 full months' : esc(String(report.year ?? ''))}</span></div>
      ${milestones}
      ${timeline(projected,draft.flat ? null : report.year)}
      <p>${esc(note)}</p>
    </div>
    <div class="pt-runway-income">
      <span>${esc(incomeLabel)}</span>
      <div class="pt-runway-amount"><strong>${numberValue(extraNeeded) ? esc(cash(extraNeeded)) + '<small>/mo</small>' : 'Needs review'}</strong>${preview}</div>
      ${coverOnly}
    </div>`;
    const details =
      (issues.length ? '<details class="pt-runway-issues"><summary>What to review</summary><ul>' +
        issues.map(issue => '<li>' + esc(typeof issue === 'string' ? issue : issue.message ?? issue.label ?? 'Check the source data') + '</li>').join('') +
        '</ul></details>' : '') + metals(report,input,projected) + evidence + rowsDetail(projected,input.extra);
    return {summary,details};
  }
  function loanOptions(report) {
    const candidates = report.excluded_loan_candidates ?? [];
    if (!candidates.length) return '';
    const ids = (report.config?.excluded_loan_ids ?? []).map(Number);
    return '<details><summary>One-time loans</summary><p class="pt-runway-note">Exclude selected draws from repeat borrowing. Their balances and payments stay in your records.</p>' +
      candidates.map(row => '<label class="pt-runway-check"><input type="checkbox" name="pt-runway-loan" value="' + Number(row.id) + '" ' +
        (ids.includes(Number(row.id)) ? 'checked' : '') + '>' + esc(row.label + ' · ' + row.date + ' · ' + cash(row.amount_cents)) + '</label>').join('') + '</details>';
  }
  function contributionRow(report, value = {}) {
    const businesses = (report.businesses ?? []).map(business => '<option value="' + Number(business.id) + '"' +
      (Number(business.id) === Number(value.business_space_id) ? ' selected' : '') + '>' + esc(business.name) + '</option>').join('');
    return '<fieldset class="pt-fields pt-runway-contribution" data-pt-runway-contribution><label class="pt-field">Business<select name="company"><option value="">Choose business</option>' +
      businesses + '</select></label><label class="pt-field">Date<input type="date" name="date" value="' + esc(value.date ?? '') +
      '"></label><label class="pt-field">Amount ($)<input name="amount" inputmode="decimal" value="' + esc(dollars(value.amount_cents)) +
      '"></label><button type="button" data-action="pt-runway-remove-contribution">Remove contribution</button></fieldset>';
  }
  function setup(report) {
    if (!report.config || report.can_edit === false) return '';
    const config = report.config;
    const year = numberValue(report.year) ? report.year : new Date().getFullYear();
    const currentYear = Number(report.as_of?.slice(0,4)) || new Date().getFullYear();
    const businessOptions = (report.businesses ?? []).map(business => '<option value="' + Number(business.id) + '" ' +
      (Number(config.business_space_id) === Number(business.id) ? 'selected' : '') + '>' + esc(business.name) + '</option>').join('');
    return '<details class="pt-runway-setup" ' + (status ? 'open' : '') + '><summary>Set up the forecast</summary><fieldset class="pt-fields" data-pt-runway-settings>' +
      '<label class="pt-field">Forecast year<input name="pt-runway-year" type="number" min="2000" max="2100" value="' + year + '" inputmode="numeric"></label>' +
      '<label class="pt-field">Business income source<select name="pt-runway-business"><option value="">None</option>' + businessOptions + '</select></label>' +
      '<label class="pt-field">Share of gross sales (%)<input name="pt-runway-share" inputmode="decimal" value="' + esc(dollars(config.share_bps)) + '"></label>' +
      '<label class="pt-field">Payment arrives<select name="pt-runway-lag">' + ['Same month','Next month','Two months later'].map((label,index) =>
        '<option value="' + index + '" ' + ((config.pay_lag_months ?? 0) === index ? 'selected' : '') + '>' + label + '</option>').join('') + '</select></label>' +
      '<label class="pt-field">Other take-home per month ($)<input name="pt-runway-override" inputmode="decimal" value="' + esc(dollars(config.income_override_cents)) + '"></label>' +
      '<label class="pt-field">Last-resort silver (oz)<input name="pt-runway-reserve" type="number" min="0" step="1" inputmode="numeric" value="' +
      esc(String(config.silver_reserve_ounces ?? 0)) + '"></label></fieldset>' +
      (businessOptions ? '<label class="pt-runway-check"><input name="pt-runway-confirm-sales" type="checkbox" ' +
        (config.use_report_income ? 'checked' : '') + '> QuickBooks Income matches our gross-sales agreement</label>' : '') +
      (config.business_space_id && config.use_report_income ? '<details><summary>Sales history</summary><div class="pt-fields">' +
        '<label class="pt-field">Year to refresh<input name="pt-runway-history-year" type="number" min="' + (currentYear - 4) + '" max="' +
        (currentYear - 1) + '" placeholder="Latest 12 months" inputmode="numeric"></label></div><div class="pt-actions">' +
        '<button type="button" data-action="pt-runway-refresh-sales" ' + (saving ? 'disabled' : '') + '>Refresh sales history</button></div></details>' : '') +
      loanOptions(report) + (businessOptions ? '<details><summary>Planned help for a business</summary><div data-pt-runway-contributions>' +
        (config.contributions ?? []).map(value => contributionRow(report,value)).join('') +
        '</div><button type="button" data-action="pt-runway-add-contribution">Add contribution</button></details>' : '') +
      '<div class="pt-actions"><button type="button" data-action="pt-runway-save" ' +
      (saving ? 'disabled' : '') + '>Save changes</button><span class="pt-quiet" role="status" data-pt-runway-status>' + esc(status) + '</span></div></details>';
  }
  function runway() {
    const report = getData().household_runway ?? {year:null,months:[]};
    const {summary,details} = result(report);
    const first = report.bridge?.[0]?.month ?? report.months?.[0]?.month;
    const start = draft.flat ? '<small>Starting next month</small>' : first ? '<small>Starting ' + esc(monthName(first)) + '</small>' : '';
    const monthly = getData().household_trajectory.monthly;
    const next = runwayMonths(report.as_of?.slice(0,7),2)[1];
    const method = `<div class="mp-method">
      <label>Forecast method<select name="pt-runway-method">
        <option value="dated" ${!draft.flat?'selected':''}>Dated cash forecast</option>
        <option value="monthly" ${draft.flat?'selected':''}>Repeat my monthly plan</option>
      </select></label>
      <label>Usable opening cash ($)<input type="text" inputmode="decimal" name="pt-runway-opening" value="${esc(draft.opening)}" placeholder="${draft.flat?'Enter amount':esc(dollars(report.available_cents)||'Enter amount')}"></label>
      <p>${draft.flat ? 'Enter cash for '+esc(monthName(next))+'. Repeats '+esc(cash(monthly.expected_income_cents))+' of income and '+esc(cash(monthly.sustainable_cents))+' of living costs for 12 months before optional goals. Excludes dated events.' : 'Uses remaining scheduled payments, spending patterns and projected deposits. These can differ from the monthly plan.'} Preview only.</p>
      <button type="button" data-action="pt-runway-clear">Reset preview</button></div>`;
    return method + '<section class="pt-plan-runway" aria-label="Savings runway"><div data-pt-runway-results aria-live="polite">' + summary +
      '</div><label class="pt-runway-extra"><span>Extra monthly take-home' + start + '</span><input type="text" inputmode="decimal" name="pt-runway-extra" ' +
      'placeholder="$0" value="' + esc(draft.extra) + '"></label>' +
      '<div class="pt-runway-more">' + details + '</div>' +
      '<details class="pt-runway-manual"><summary>Try your own numbers</summary><div class="pt-fields">' +
      [['cost','Monthly costs'],['income','Monthly take-home']].map(([name,label]) =>
        '<label class="pt-field">' + label + ' ($)<input type="text" name="pt-runway-' + name + '" inputmode="decimal" value="' +
        esc(draft[name]) + '"></label>').join('') + '</div><p class="pt-runway-note">These amounts replace each row, including the remaining portion of this month in the dated forecast.</p></details>' +
      setup(report) + '</section>';
  }
  function goals() {
    const data = getData(), report = data.household_runway;
    const projection = report && projectRunway({...report,rows:[...(report.bridge ?? []),...(report.months ?? [])]});
    const through = projection?.through;
    const depleted = projection?.openingZero || projection?.zeroMonth;
    const headline = projection?.openingZero ? 'No cash cushion' : depleted ? milestoneDate(projection,'zeroMonth')
      : through && !projection.reviewMonth ? monthName(through) : !numberValue(report?.available_cents) ? 'Enter opening cash' : 'Check forecast';
    const caption = projection?.openingZero ? 'At the start of this plan' : depleted ? 'Cash runs out around' : through && !projection.reviewMonth ? 'Cash lasts through' : 'Preview how long savings last';
    const bills = data.monthly_bills;
    const due = bills?.rows?.slice().sort((a,b)=>String(a.due_on).localeCompare(String(b.due_on))).find(row => !row.reference_only && row.status === 'due' && !row.estimated &&
      row.due_on >= bills.as_of && numberValue(row.amount_cents) && (row.currency ?? bills.currency) === 'USD');
    const strategy = data.planning?.debt_strategy;
    const payment = strategy?.status === 'estimated' && strategy.minimum_monthly_cents > 0 ? strategy.minimum_monthly_cents : null;
    const topUp = projection?.minimumForReserve;
    const target = numberValue(topUp) && topUp > 0
      ? '<span class="pt-goal-target"><span>Keep a month in reserve</span><strong>+' + esc(cash(topUp)) + '/mo</strong></span>' : '';
    const preview = {
      runway:[headline, caption],
      bills:due ? [cash(due.amount_cents),'Due ' + dateShort.format(new Date(due.due_on + 'T12:00:00Z'))] : ['Calendar','See due dates'],
      debt:payment ? [cash(payment),'Monthly minimum'] : ['Strategies','Compare payments'],
    };
    return '<div class="pt-wizard-choices">' + Object.entries(choices).map(([key, choice]) => {
      const [value,label] = preview[key];
      return `<button type="button" class="pt-wizard-choice${goal === key ? ' pt-wizard-recent' : ''}" data-action="${choice.view ? 'plan-nav' : 'pt-wizard-goal'}" data-goal="${key}"${key==='bills' ? ' data-month="'+esc((due?.due_on ?? bills?.as_of ?? '').slice(0,7))+'"' : ''}${choice.view ? ' data-view="' + choice.view + '"' : ''}>
        <svg class="pt-goal-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="${choice.icon}"/></svg>
        <span class="pt-goal-title">${choice.title}</span>${arrow}
        <span class="pt-goal-copy"><small>${esc(label)}</small><strong>${esc(value)}</strong></span>
        ${key === 'runway' ? target : ''}
      </button>`;
    }).join('') + '</div>';
  }
  function content() {
    if (goal !== 'runway') return goals();
    return '<header class="pt-wizard-return"><button type="button" data-action="pt-wizard-reset" aria-label="Change goal">' +
      arrow + '</button><h2>Savings runway</h2></header>' + runway();
  }
  function render() {
    reset();
    return '<section class="pt-wizard" data-pt-wizard aria-label="Planning goals">' + content() + '</section>';
  }
  function refreshPreview(node, focus) {
    // Keep any unsaved forecast settings while changing a local scenario.
    const setup = node.querySelector('.pt-runway-setup');
    node.innerHTML = content();
    if (setup) node.querySelector('.pt-runway-setup')?.replaceWith(setup);
    node.querySelector('[name="pt-runway-'+focus+'"]').focus({preventScroll:true});
  }
  function input(target) {
    const node = target.closest('[data-pt-wizard]');
    if (!node || !target.name?.startsWith('pt-runway-')) return false;
    const field = target.name.slice('pt-runway-'.length);
    if (field === 'method') {
      draft = {extra:'',opening:'',cost:'',income:'',withMetals:false,flat:target.value==='monthly'};
      refreshPreview(node,'method');
      return true;
    }
    if (field === 'month') {
      const mark = node.querySelectorAll('.pt-runway-timeline li')[target.valueAsNumber];
      if (!mark) return true;
      const point = node.querySelector('.pt-cash-point');
      point.setAttribute('cx',mark.dataset.x);
      point.setAttribute('cy',mark.dataset.y);
      point.setAttribute('visibility','visible');
      target.setAttribute('aria-valuetext',mark.title);
      node.querySelector('.pt-runway-hero p').textContent = mark.title;
      return true;
    }
    if (field === 'business') {
      const confirmation = node.querySelector('[name="pt-runway-confirm-sales"]');
      if (confirmation) confirmation.checked = false;
      return true;
    }
    if (field === 'metals') draft.withMetals = target.checked;
    else if (['extra','opening','cost','income'].includes(field)) {
      if (target.value === draft[field]) return true;
      draft[field] = target.value;
    } else return true;
    const results = node.querySelector('[data-pt-runway-results]');
    const more = node.querySelector('.pt-runway-more');
    const open = Array.from(more.querySelectorAll('details[open]'), item => item.className);
    const next = result(getData().household_runway ?? {year:null,months:[]});
    results.innerHTML = next.summary;
    more.innerHTML = next.details;
    more.querySelectorAll('details').forEach(item => { if (open.includes(item.className)) item.open = true; });
    if (field === 'metals') more.querySelector('[name="pt-runway-metals"]')?.focus({preventScroll:true});
    return true;
  }
  function feedback(node, spaceId) {
    const statusNode = node.querySelector('[data-pt-runway-status]');
    return value => {
      if (getData()?.space.id !== spaceId) return;
      status = value;
      if (statusNode.isConnected) statusNode.textContent = value;
    };
  }
  async function save(button, node) {
    if (saving) return;
    const data = getData();
    const config = data.household_runway?.config;
    if (!config) return;
    const field = name => node.querySelector('[name="pt-runway-' + name + '"]');
    const setStatus = feedback(node,data.space.id);
    try {
      const year = Number(field('year').value);
      const share = field('share').value.trim() ? nonnegative(field('share').value) : 0;
      const reserve = Number(field('reserve').value);
      if (!numberValue(year) || year < 2000 || year > 2100) throw new Error('Enter a year between 2000 and 2100.');
      if (share > 10000) throw new Error('The sales share must be between 0 and 100%.');
      if (!numberValue(reserve) || reserve < 0) throw new Error('Enter a whole number of reserve ounces.');
      const loanFields = Array.from(node.querySelectorAll('[name="pt-runway-loan"]'));
      const shownIds = new Set(loanFields.map(input => Number(input.value)));
      const excluded = (config.excluded_loan_ids ?? []).filter(id => !shownIds.has(Number(id)));
      const body = {
        version:config.version ?? 0, year,
        business_space_id:Number(field('business').value) || null, share_bps:share,
        pay_lag_months:Number(field('lag').value),
        use_report_income:Boolean(field('confirm-sales')?.checked),
        income_override_cents:field('override').value.trim() ? nonnegative(field('override').value) : null,
        silver_reserve_ounces:reserve,
        excluded_loan_ids:[...excluded,...loanFields.filter(input => input.checked).map(input => Number(input.value))],
      };
      const contributions = node.querySelector('[data-pt-runway-contributions]');
      if (contributions) body.contributions = Array.from(contributions.children).map(row => {
        const date = row.querySelector('[name="date"]').value;
        const business = Number(row.querySelector('[name="company"]').value);
        const amount = row.querySelector('[name="amount"]').value;
        if (!date || !business || !amount.trim()) throw new Error('Enter a business, date and amount for each contribution.');
        const amountCents = nonnegative(amount);
        if (!amountCents) throw new Error('A contribution needs an amount above zero.');
        return {date, amount_cents:amountCents,business_space_id:business};
      });
      saving = button.disabled = true;
      setStatus('Saving…');
      await api(endpoint('/household-runway',data.space.id),'PATCH',body);
      if (getData()?.space.id !== data.space.id) return;
      saving = false;
      setStatus('Saved.');
      if (await load() === false) setStatus('Saved. Refresh to see the updated forecast.');
    } catch (error) {
      setStatus(error.status === 409 ? 'The forecast changed. Reload the plan before saving.' : error.message);
    } finally {
      if (getData()?.space.id === data.space.id) saving = false;
      if (button.isConnected) button.disabled = false;
    }
  }
  async function refreshSales(button, node) {
    if (saving) return;
    const data = getData(), yearField = node.querySelector('[name="pt-runway-history-year"]');
    const year = yearField?.value === '' ? null : Number(yearField?.value);
    const setStatus = feedback(node,data.space.id);
    if (!yearField?.checkValidity() || year !== null && !numberValue(year)) {
      setStatus('Choose one of the last four completed years.');
      return;
    }
    saving = button.disabled = true;
    setStatus('Refreshing sales history…');
    try {
      const refreshed = await api(endpoint('/household-runway/sales-history',data.space.id),'POST',year === null ? {} : {year});
      if (getData()?.space.id !== data.space.id) return;
      saving = false;
      setStatus(refreshed.months_loaded > 0 ? String(refreshed.months_loaded) + ' sales months loaded.' : 'No sales months found.');
      if (await load() === false) setStatus('History checked. Refresh to see the latest forecast.');
    } catch (error) {
      setStatus(error.message);
    } finally {
      if (getData()?.space.id === data.space.id) saving = false;
      if (button.isConnected) button.disabled = false;
    }
  }
  async function handle(action, button) {
    const node = button.closest('[data-pt-wizard]');
    if (!node) return false;
    if (action === 'pt-runway-clear') {
      draft = {extra:'',opening:'',cost:'',income:'',withMetals:false,flat:false};
      refreshPreview(node,'opening');
      return true;
    }
    if (action === 'pt-runway-preview') {
      const field = node.querySelector('[name="pt-runway-extra"]');
      field.value = Number(button.dataset.cents) ? dollars(Number(button.dataset.cents)) : '';
      input(field);
      node.querySelector('[data-action="pt-runway-preview"]')?.focus({preventScroll:true});
      return true;
    }
    if (action === 'pt-runway-save') {
      await save(button,node);
      return true;
    }
    if (action === 'pt-runway-refresh-sales') {
      await refreshSales(button,node);
      return true;
    }
    if (action === 'pt-runway-add-contribution') {
      const wrapper = node.querySelector('[data-pt-runway-contributions]');
      wrapper.insertAdjacentHTML('beforeend',contributionRow(getData().household_runway));
      wrapper.lastElementChild.querySelector('select')?.focus();
      return true;
    }
    if (action === 'pt-runway-remove-contribution') {
      button.closest('[data-pt-runway-contribution]')?.remove();
      node.querySelector('[data-action="pt-runway-add-contribution"]')?.focus();
      return true;
    }
    if (action === 'pt-wizard-goal') {
      const value = button.dataset.goal;
      if (!Object.hasOwn(choices,value)) return false;
      choose(value);
    } else if (action === 'pt-wizard-reset') choose(null);
    else return false;
    node.innerHTML = content();
    node.querySelector('button')?.focus({preventScroll:true});
    node.scrollIntoView({block:'start'});
    return true;
  }
  function rememberGoal(value) {
    if (Object.hasOwn(choices,value)) choose(value);
  }
  return {render,input,handle,rememberGoal};
}
