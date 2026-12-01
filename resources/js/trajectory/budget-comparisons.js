const monthLabel = value => new Intl.DateTimeFormat('en-US', {month:'short', year:'numeric', timeZone:'UTC'}).format(new Date(value + '-01T12:00:00Z'));

export function renderBudgetComparisons(report, {esc, precise, expanded = false}) {
  const comparison = report?.comparison;
  if (!comparison) return '';
  const amount = value => Number.isSafeInteger(value) ? esc(precise(value)) : 'Unavailable';
  const actual = value => amount(value?.cents) + (value?.status === 'partial' ? '<small>Partial history</small>' : '');
  const plan = row => {
    if (row.shared) return 'Shared with ' + esc(row.shared);
    if (row.plan_cents === null) return 'No recorded plan';
    const label = row.plan_status === 'draft' ? 'Draft' : row.plan_status === 'income_percentage' ? 'Income-based estimate' :
      row.plan_status === 'overlapping_targets' ? 'Overlapping plans' : row.dated ? 'Dated plan' : '';
    return amount(row.plan_cents) + (label ? '<small>' + label + '</small>' : '');
  };
  const heading = report.future ? 'Planned budget and past spending' : 'Budget and past spending';
  const dates = month => esc(monthLabel(month));
  const headers = (month, through) => {
    const end = new Date(month + '-01T12:00:00Z');
    end.setUTCMonth(end.getUTCMonth() + 1, 0);
    const cutoff = through && through < end.toISOString().slice(0, 10)
      ? '<small>Through ' + esc(through) + '</small>' : '';
    return dates(month) + ' actual' + cutoff;
  };
  const historicalHeader = (month, through) => month > (report.as_of || report.month).slice(0, 7)
    ? dates(month) + ' <small>Future month</small>' : headers(month, through);
  const change = (current, reference) => {
    if (current?.status !== 'recorded' || reference?.status !== 'recorded'
        || !Number.isSafeInteger(current.cents) || !Number.isSafeInteger(reference.cents)) return '';
    const delta = current.cents - reference.cents;
    const percent = reference.cents > 0 ? ' (' + (delta / reference.cents * 100).toFixed(1) + '%)' : '';
    return '<small>Change ' + (delta > 0 ? '+' : '') + amount(delta) + percent + '</small>';
  };
  const columns = '<thead><tr><th scope="col">Category</th><th scope="col">' + dates(report.month) + ' plan</th>' +
    (report.future ? '' : '<th scope="col">' + headers(report.month, report.actual_through) + '</th><th scope="col">Budget remaining</th>') +
    '<th scope="col">' + historicalHeader(comparison.previous_month, comparison.previous_through) + '</th><th scope="col">' +
    historicalHeader(comparison.year_month, comparison.year_through) + '</th></tr></thead>';
  const rows = comparison.rows.map(row => '<tr><th scope="row">' + esc(row.label) + (row.program_label ? '<small>' + esc(row.program_label) + '</small>' : '') +
    '</th><td>' + plan(row) + '</td>' + (report.future ? '' : '<td>' + actual(row.actual) + '</td><td>' + amount(row.remaining_cents) + '</td>') +
    '<td>' + actual(row.previous) + change(row.actual, row.previous) + '</td><td>' + actual(row.year) + change(row.actual, row.year) + '</td></tr>').join('');
  const knownPlan = Number.isSafeInteger(report.summary?.target_cents) ? '<p>Planned category spending <strong>' + amount(report.summary.target_cents) + '</strong></p>' : '';
  const scope = report.account_id != null ? '<p>Plans cover all accounts in this space. Actuals show only the selected account.</p>' : '';
  return '<details class="tr-budget-comparisons"' + (report.future || expanded ? ' open' : '') + '><summary>' + heading + '</summary>' + knownPlan + scope +
    (report.future ? '' : '<p>Change compares selected spending with each earlier full month where both totals have complete history. Budget remaining includes pending purchases and any applicable carryover.</p>') +
    (rows ? '<div class="tr-budget-comparison-scroll" tabindex="0" role="region" aria-label="Category budget comparisons"><table><caption class="sr-only">' + heading + '</caption>' + columns + '<tbody>' + rows + '</tbody></table></div>'
      : '<p>No category plans or spending history are available for these months.</p>') + '</details>';
}
