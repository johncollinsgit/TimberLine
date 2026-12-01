const measures = [
  ['Expected cash income', 'income_cents'],
  ['Recurring bills paid from cash', 'recurring_bills_cents'],
  ['Debt payments from cash', 'debt_payments_cents'],
  ['Other estimated expenses after refunds', 'other_expenses_cents'],
  ['Projected net cash flow', 'net_cash_flow_cents'],
  ['Projected ending cash balance', 'ending_cash_cents'],
];

export function futureCashHtml(forecast, esc) {
  const heading = '<h2>Projected cash flow</h2>';
  const notes = (forecast.notes ?? []).map(note => '<li>'+esc(note)+'</li>').join('');
  if (!forecast.selected) return '<section class="tr-panel">'+heading+'<ul>'+notes+'</ul></section>';
  const money = new Intl.NumberFormat(undefined, {style:'currency',currency:forecast.currency});
  const amount = value => Number.isSafeInteger(value) ? esc(money.format(value / 100)) : 'Unavailable';
  const periods = [{month:forecast.month, ...forecast.selected}, forecast.previous, forecast.prior_year].filter(Boolean);
  const headers = periods.map(period => '<th scope="col">'+esc(period.month)+' projection</th>').join('');
  const rows = measures.map(([label, key]) => '<tr><th scope="row">'+label+'</th>'+
    periods.map(period => '<td>'+amount(period[key])+'</td>').join('')+'</tr>').join('');
  const basis = forecast.scenario_name ? 'Scenario · '+esc(forecast.scenario_name) : 'Baseline';
  return '<section class="tr-panel">'+heading+'<p>'+basis+' · Based on schedules and activity available on '+
    esc(forecast.as_of)+(forecast.seasonal?' · Seasonal spending':'')+'</p><div class="tr-budget-comparison-scroll" tabindex="0" role="region" aria-label="Projected cash by month">'+
    '<table class="tr-table"><thead><tr><th scope="col">Cash measure</th>'+headers+'</tr></thead><tbody>'+rows+'</tbody></table></div>'+
    (notes?'<details><summary>Projection coverage</summary><ul>'+notes+'</ul></details>':'')+'</section>';
}
