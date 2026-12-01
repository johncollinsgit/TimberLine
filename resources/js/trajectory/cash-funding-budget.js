export function cashForecastLink(spaceId) {
    return Number.isSafeInteger(Number(spaceId)) && Number(spaceId) > 0
        ? '/trajectory/spaces/' + Number(spaceId) + '/cash-forecast' : null;
}

export function cashFundingBudget(report, context, {esc, precise}) {
    const path = cashForecastLink(context.space_id);
    if (!path || context.scope !== 'business' || context.account_id || context.program) return '';
    const link = '<a class="vf-forecast-link" href="' + path + '">Open cash forecast <span aria-hidden="true">→</span></a>';
    const plan = report?.month === context.month ? report.cash_funding : null;
    const heading = '<div class="vf-section-heading"><h2>Monthly cash plan</h2>' + link + '</div>';
    if (report?.error) return '<section class="vf-account-funding">' + heading + '<p>The monthly cash plan could not load.</p></section>';
    if (!plan?.accounts?.length) {
        return '<section class="vf-account-funding">' + heading
            + '<p>Adjust the percentages in the editable cash forecast, then apply it to this budget.</p></section>';
    }
    const formatter = plan.currency && plan.currency !== 'USD'
        ? new Intl.NumberFormat(undefined, {style:'currency', currency:plan.currency}) : null;
    const money = cents => Number.isSafeInteger(cents) ? esc(formatter ? formatter.format(cents / 100) : precise(cents)) : '—';
    const rows = plan.accounts.map(row => '<tr><th scope="row">' + esc(row.name) + '</th><td>'
        + esc((row.rate_bps / 100).toLocaleString(undefined, {maximumFractionDigits: 2})) + '%</td><td>'
        + money(row.allocation_cents) + '</td><td>' + money(row.planned_spending_cents + (row.role === 'opex' ? plan.cogs_cents : 0)) + '</td></tr>').join('');
    return '<section class="vf-account-funding">' + heading + '<p>' + esc(plan.scenario_name)
        + ' · ' + money(plan.monthly_cents) + ' planned in ' + esc(context.month) + '.</p><div class="vf-funding-scroll"><table><thead>'
        + '<tr><th scope="col">Account</th><th scope="col">Share</th><th scope="col">Funding target</th>'
        + '<th scope="col">Planned costs¹</th></tr></thead><tbody>' + rows + '</tbody></table></div><p>¹ Operating costs include materials. Scheduled loan payments from the debt planner are shown in the forecast.</p></section>';
}
