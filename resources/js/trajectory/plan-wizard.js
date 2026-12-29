import {minor} from './money.js';
import {projectMetalsBackup, projectRunway, runwayMonths} from './plan-runway-forecast.js';
import './plan-wizard.css';

const choices = {
  runway: {title:'Savings runway', detail:'How long will my money last?', icon:'M3 4v16h18M6 8l5 4 4-2 6 6m-4 0h4v-4'},
  bills: {title:'Upcoming bills', detail:'What’s due before I get paid?', icon:'M7 3v4m10-4v4M3 10h18M3 5h18v16H3zM8 15l3 3 5-5', view:'home-bills'},
  debt: {title:'Debt payoff', detail:'What could I pay off sooner?', icon:'M2 6h20v12H2zM2 10h20M6 15h4', view:'debt'},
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
    draft = {extra:'', opening:'', cost:'', income:'', withMetals:false};
    status = '';
    saving = false;
  }
  function whatIf(report) {
    let extra = 0;
    try {
      extra = draft.extra.trim() === '' ? 0 : nonnegative(draft.extra);
      const manual = [draft.opening,draft.cost,draft.income].some(value => value.trim() !== '');
      const recordedMonths = [...(report.bridge ?? []),...(report.months ?? [])];
      if (!manual) return {available_cents:report.available_cents, monthly_cost_cents:report.monthly_cost_cents,
        rows:recordedMonths, reserveMonths:report.config?.reserve_months ?? 1, extra};
      const available = draft.opening.trim() ? minor(draft.opening) : report.available_cents;
      const cost = draft.cost.trim() ? nonnegative(draft.cost) : report.monthly_cost_cents;
      const income = draft.income.trim() ? nonnegative(draft.income) : null;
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
    if (!projection.months.length) return '';
    const inYear = projection.months.filter(row => row.month.startsWith(String(year) + '-'));
    const months = inYear.length ? inYear : projection.months.slice(-12);
    const marks = months.map(row => {
      const phase = row.balance_cents <= 0 ? 'short' : numberValue(projection.reserve) && row.balance_cents <= projection.reserve ? 'reserve' : 'covered';
      return '<li class="pt-runway-' + phase + '" title="' + esc(monthName(row.month) + ' · ' + cash(row.balance_cents)) +
        '"><span aria-hidden="true">' + esc(dateFormat.format(monthDate(row.month))) + '</span><span class="sr-only">' +
        esc(monthName(row.month) + ', cash balance ' + cash(row.balance_cents)) + '</span></li>';
    }).join('');
    return '<ol class="pt-runway-timeline" aria-label="Closing cash by month" style="--pt-runway-columns:' +
      months.length + '">' + marks + '</ol>';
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
    return '<div class="pt-runway-backup"><h3>Metals backup</h3>' +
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
        '</small></li>').join('') + '</ul><p class="pt-runway-note">Estimated proceeds can change. This scenario assumes a sale before the first uncovered month.</p></details></div>';
  }
  function rowsDetail(projection) {
    if (!projection.months.length) return '';
    const rows = projection.months.map(row => '<tr><th scope="row">' + esc(monthName(row.month)) +
      (row.actual_through ? '<small>Through ' + esc(row.actual_through) + '</small>' : '') +
      '</th><td>' + esc(cash(row.expected_pay_cents + row.other_income_cents)) +
      (row.paid_cents > 0 ? '<small>Plus ' + esc(cash(row.paid_cents)) + ' already received</small>' : '') + '</td><td>' +
      esc(cash(row.cost_cents + row.planned_support_cents)) + '</td><td>' + esc(cash(row.balance_cents)) + '</td></tr>').join('');
    return '<details class="pt-runway-months"><summary>Month by month</summary><table class="pt-table"><caption>Forecast income and costs still to come</caption>' +
      '<thead><tr><th scope="col">Month</th><th scope="col">Income</th><th scope="col">Costs</th><th scope="col">Cash</th></tr></thead><tbody>' +
      rows + '</tbody></table></details>';
  }
  function result(report) {
    const input = whatIf(report);
    if (input.error) return '<p class="pt-runway-note" role="alert">' + esc(input.error) + '</p>';
    const projected = projectRunway(input);
    const issues = report.issues ?? [];
    const note = projected.gapMonth ? cash(projected.gapCents) + ' short in ' + monthName(projected.gapMonth)
      : projected.reviewMonth ? 'Check inputs for ' + monthName(projected.reviewMonth)
      : projected.through ? cash(projected.endCash) + ' after ' + monthName(projected.through)
      : 'Add opening cash, spending or income below.';
    const needed = numberValue(projected.minimum) ? cash(Math.max(projected.minimum - input.extra,0)) + ' per month' : 'Needs review';
    const reserveTarget = numberValue(projected.minimumForReserve) && projected.minimumForReserve !== projected.minimum
      ? '<div class="pt-runway-fact"><span>To keep one month in cash</span><strong>' +
        esc(cash(Math.max(projected.minimumForReserve - input.extra,0))) + ' per month</strong></div>' : '';
    const config = report.config;
    const business = config?.business_name ?? report.businesses?.find(row => Number(row.id) === Number(config?.business_space_id))?.name;
    const reserve = numberValue(projected.reserve)
      ? '<div class="pt-runway-fact"><span>One month of living expenses</span><strong>' + esc(cash(projected.reserve)) + '</strong></div>' : '';
    const opening = numberValue(input.available_cents)
      ? '<div class="pt-runway-fact"><span>Opening cash available</span><strong>' + esc(cash(input.available_cents)) + '</strong></div>' : '';
    const businessName = !input.manual && business && numberValue(config?.share_bps)
      ? '<div class="pt-runway-fact"><span>' + esc(business) + '</span><strong>' + esc(dollars(config.share_bps)) + '% of gross sales</strong></div>' : '';
    const evidence = reserve || opening || businessName ? '<div class="pt-runway-basis">' + opening + reserve + businessName + '</div>' : '';
    return '<div class="pt-runway-hero"><div class="pt-runway-top"><span>' +
      esc(input.manual ? 'Your estimate' : 'Cash forecast') + '</span><span>' + esc(String(report.year ?? '')) +
      '</span></div><div class="pt-runway-dates"><div><strong>' + esc(milestoneDate(projected,'reserveMonth')) +
      '</strong><span>One month of costs left</span></div><div><strong>' + esc(milestoneDate(projected,'zeroMonth')) +
      '</strong><span>Available cash reaches zero</span></div></div>' + timeline(projected, report.year) + '<p>' + esc(note) + '</p></div>' +
      '<div class="pt-runway-income"><div class="pt-runway-fact"><span>' + (input.extra > 0 ? 'Income still needed to cover costs' : 'Extra income to cover costs') +
      '</span><strong>' + esc(needed) + '</strong></div>' + reserveTarget + '</div>' +
      evidence + metals(report,input,projected) + rowsDetail(projected) +
      (issues.length && !input.manual ? '<details class="pt-runway-issues"><summary>What to review</summary><ul>' +
        issues.map(issue => '<li>' + esc(typeof issue === 'string' ? issue : issue.message ?? issue.label ?? 'Check the source data') + '</li>').join('') +
        '</ul></details>' : '');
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
    return '<section class="pt-plan-runway" aria-label="Savings runway"><div data-pt-runway-results aria-live="polite">' + result(report) +
      '</div><label class="pt-field pt-runway-extra">Try extra monthly take-home ($)<input type="text" inputmode="decimal" name="pt-runway-extra" ' +
      'placeholder="0" value="' + esc(draft.extra) + '"></label>' +
      '<details class="pt-runway-manual"><summary>Try your own numbers</summary><div class="pt-fields">' +
      [['opening','Opening cash'],['cost','Monthly costs'],['income','Monthly take-home']].map(([name,label]) =>
        '<label class="pt-field">' + label + ' ($)<input type="text" name="pt-runway-' + name + '" inputmode="decimal" value="' +
        esc(draft[name]) + '"></label>').join('') + '</div><p class="pt-runway-note">Entered amounts replace forecast inputs in this preview.</p></details>' +
      setup(report) + '</section>';
  }
  function content() {
    if (goal === 'runway') return '<header class="pt-wizard-return"><h2>Savings runway</h2>' + btn('Change goal','pt-wizard-reset') + '</header>' + runway();
    const card = (key, choice) => '<button type="button" class="pt-wizard-choice' + (goal === key ? ' pt-wizard-recent' : '') + '" data-action="' +
      (choice.view ? 'plan-nav' : 'pt-wizard-goal') + '" data-goal="' + key + '"' +
      (choice.view ? ' data-view="' + choice.view + '"' : '') + '><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + choice.icon +
      '"/></svg><span><strong>' + choice.title + '</strong><small>' + choice.detail + '</small></span><span aria-hidden="true">›</span></button>';
    return '<h2 class="pt-wizard-title">What would you like to plan?</h2><div class="pt-wizard-choices">' +
      Object.entries(choices).map(([key,choice]) => card(key,choice)).join('') + '</div>';
  }
  function render() {
    reset();
    return '<section class="pt-wizard" data-pt-wizard aria-label="Planning goals">' + content() + '</section>';
  }
  function input(target) {
    const node = target.closest('[data-pt-wizard]');
    if (!node || !target.name?.startsWith('pt-runway-')) return false;
    const field = target.name.slice('pt-runway-'.length);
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
    results.innerHTML = result(getData().household_runway ?? {year:null,months:[]});
    if (field === 'metals') results.querySelector('[name="pt-runway-metals"]')?.focus({preventScroll:true});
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
    return true;
  }
  function rememberGoal(value) {
    if (Object.hasOwn(choices,value)) choose(value);
  }
  return {render,input,handle,rememberGoal};
}
