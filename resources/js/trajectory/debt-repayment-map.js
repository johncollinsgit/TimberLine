export function repaymentMap(scenario, baseline, selectedYear, {cash, date, esc}) {
  if (!scenario?.rows?.length) return '';
  const [opening, ...points] = scenario.rows;
  const years = [...new Set(points.map(point => point.date.slice(0,4)))];
  const year = years.includes(selectedYear) ? selectedYear : years[0];
  const monthName = new Intl.DateTimeFormat('en-US',{month:'short',timeZone:'UTC'});
  const monthly = points.map((point,index) => {
    if (point.date.slice(0,4) !== year) return '';
    const previous = index ? points[index-1] : opening;
    const month = monthName.format(new Date(point.date+'T12:00:00Z'));
    return `<tr><th scope="row">${month}</th><td>${cash(point.payment_cents-previous.payment_cents)}</td><td>${cash(point.interest_cents-previous.interest_cents)}</td><td>${cash(point.balance_cents)}</td></tr>`;
  }).join('');
  const payments = scenario.upcoming_payments ?? [];
  const difference = baseline?.interest_cents != null && scenario.interest_cents != null
    ? baseline.interest_cents-scenario.interest_cents : null;
  return `<section class="pt-repayment-map"><h3>Repayment map</h3>
    ${scenario.method!=='minimum' && difference!==null ? `<p>${difference===0?'Same projected interest as required payments alone.':cash(Math.abs(difference))+(difference<0?' more':' less')+' projected interest than required payments alone.'}</p>` : ''}
    <details class="pt-detail"><summary>Payment schedule · next 90 days</summary>
    ${payments.length ? `<p class="pt-note">Extra includes payments redirected after a debt is paid off. Amounts cover principal and interest.</p>
    <table class="pt-table"><thead><tr><th>Date and debt</th><th>Scheduled</th><th>Extra</th></tr></thead><tbody>${payments.map(row=>`<tr><th scope="row">${esc(date(row.date))}<small>${esc(row.name)}</small></th><td>${cash(row.scheduled_cents)}</td><td>${cash(row.accelerated_cents)}</td></tr>`).join('')}</tbody></table>` : '<p>No projected payments in this window.</p>'}</details>
    ${years.length ? `<label class="pt-field">Projection year<select name="pt-debt-year">${years.map(y=>`<option${y===year?' selected':''}>${esc(y)}</option>`).join('')}</select></label>
    <table class="pt-table"><thead><tr><th>Month</th><th>Payments</th><th>Interest added</th><th>Balance left</th></tr></thead><tbody>${monthly}</tbody></table>` : ''}
    ${scenario.payoff_order?.length ? `<details class="pt-detail"><summary>Projected payoff dates by debt</summary><ol>${scenario.payoff_order.map(row=>`<li>${esc(row.name)} · ${esc(date(row.date))}</li>`).join('')}</ol></details>` : ''}
    </section>`;
}
