import {barChart, ringChart} from './plan-chart-ui.js';

const balancesId = 'debt-balances';
const ratesId = 'debt-rates';
const colors = ['#137064','#6267a7','#c5854b','#437a9b','#92728b','#738448','#b4665f','#638e89'];
export const debtChartColor = key => colors[Array.from(key || '').reduce((color,char) => (color*31+char.charCodeAt(0)) % colors.length,0)];
const usableBalance = row => typeof row.id === 'string' && row.id.length > 0 && row.currency === 'USD'
  && ['current','dated','recorded'].includes(row.balance_status) && Number.isSafeInteger(row.balance_cents) && row.balance_cents > 0;
const usableRate = row => ['confirmed','reported'].includes(row.rate_status)
  && Number.isSafeInteger(row.rate_millis) && row.rate_millis >= 0 && row.rate_millis <= 100000
  && (row.rate_millis > 0 || row.rate_status === 'confirmed');

export function debtChartAccount(report, chart, key) {
  if (!report || ![balancesId,ratesId].includes(chart)) return null;
  const row = report.inventory?.find(item => item.id === key && usableBalance(item));
  return row && (chart === balancesId || usableRate(row)) ? row : null;
}

export function renderDebtCharts(report, {esc, cash, rate}) {
  if (!report?.inventory?.length) return '';
  const accounts = report.inventory.filter(usableBalance).sort((a,b) => b.balance_cents - a.balance_cents || a.name.localeCompare(b.name));
  if (!accounts.length) return '';
  const rows = accounts.map(account => ({
    key:account.id, label:account.name, value:account.balance_cents, color:debtChartColor(account.id),
  }));
  const rates = accounts.flatMap((account,index) => usableRate(account) ? [{
    ...rows[index], value:account.rate_millis, display:rate(account.rate_millis) + (account.rate_status === 'reported' ? ' · reported' : ''),
  }] : []).sort((a,b) => b.value - a.value || a.label.localeCompare(b.label));
  const count = report.balance_review?.length ?? 0;
  const balanceNote = 'Balances use the latest recorded amount for each account.'
    + (count ? ' ' + count + (count === 1 ? ' additional balance needs review.' : ' additional balances need review.') : '');
  const ratesMissing = rows.length - rates.length;
  const rateNote = ratesMissing ? (ratesMissing === 1 ? 'One balance has' : ratesMissing + ' balances have') + ' no recorded APR.' : '';
  const composition = ringChart({id:balancesId, title:'Debt by balance', note:balanceNote, rows, format:cash, esc});
  const comparison = rates.length ? barChart({id:ratesId, title:'Annual interest rates', note:rateNote, rows:rates, format:rate, esc, vertical:true}) : '';
  return composition + comparison;
}

function trend(rows, {esc, cash, label, attributes, comparison = false}) {
  const points = rows.slice(-12);
  const values = points.flatMap(point => [point.balance_cents, comparison ? point.with_prior_borrowing_cents : null])
    .filter(value => Number.isSafeInteger(value) && value >= 0);
  if (!values.length) return '';
  const maximum = Math.max(0,...values);
  const bar = (value, kind) => Number.isSafeInteger(value) && value >= 0
    ? '<i class="' + kind + '" style="--pt-debt-height:' + (value / (maximum || 1) * 100).toFixed(4) + '%"></i>' : '';
  const chart = points.map((point,index) => {
    const date = label(point);
    const annotation = [date, cash(point.balance_cents),
      comparison ? 'With eligible prior borrowing: ' + cash(point.with_prior_borrowing_cents) : null].filter(Boolean).join(' · ');
    return '<li title="' + esc(annotation) + '"><div aria-hidden="true">' +
      bar(point.balance_cents,'pt-debt-trend-base') + (comparison ? bar(point.with_prior_borrowing_cents,'pt-debt-trend-add') : '') +
      '</div><span aria-hidden="true">' + (index === 0 || index === points.length-1 || points.length < 5 ? esc(date.slice(0,3)) : '') +
      '</span><span class="sr-only">' + esc(annotation) + '</span></li>';
  }).join('');
  return '<div class="pt-debt-scale">' + esc(cash(maximum)) + '</div><ol class="pt-debt-trend" ' + attributes + '>' + chart + '</ol>' +
    '<div class="pt-debt-scale">\$0</div>';
}

const monthFormat = new Intl.DateTimeFormat('en-US',{month:'short',year:'numeric',timeZone:'UTC'});
const dayFormat = new Intl.DateTimeFormat('en-US',{month:'short',day:'numeric',year:'numeric',timeZone:'UTC'});
function timelineMonth(value) {
  const when = new Date(value + (value.length === 7 ? '-01' : '') + 'T12:00:00Z');
  return Number.isNaN(when.valueOf()) ? value : (value.length === 7 ? monthFormat : dayFormat).format(when);
}

export function renderDebtTrends(report, forecast, {esc, cash}) {
  const history = (report?.balance_history ?? []).filter(row => row.points?.length > 1);
  const chart = Array.isArray(forecast) && forecast.length > 1 ? trend(forecast,{esc,cash,label:point => timelineMonth(point.month),
    attributes:'aria-label="Projected debt by month"',comparison:true}) : '';
  if (!history.length && !chart) return '';
  return '<section class="pt-panel pt-debt-trends"><header><h2>Debt over time</h2></header>' +
    history.map(row => '<details><summary>' + esc(row.name) + ' · recorded balances</summary>' +
      trend(row.points,{esc,cash,label:point => timelineMonth(point.date),attributes:'aria-label="Recorded debt balances"'}) +
      '<p class="pt-note">Each column is a recorded observation.</p></details>').join('') +
    (chart ? '<details><summary>Compare future borrowing</summary>' + chart +
      '<div class="pt-debt-trend-key"><span>Scheduled payments</span><span>With eligible prior borrowing</span></div>' +
      '<p class="pt-note">Modeled balances. A month with missing evidence has no column for that estimate.</p></details>' : '') + '</section>';
}
