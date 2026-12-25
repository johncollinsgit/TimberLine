export function debtActivityHtml(activity, precise) {
    if (!activity || !Object.keys(activity).length) return '';
    const measures = [
        ['loan_cash', 'Loan payments from cash accounts'],
        ['card_cash', 'Card payments from cash accounts'],
        ['lender_payments', 'Payments credited by loan accounts'],
        ['line_out', 'Draws and transfers increasing loan debt'],
        ['borrowed_cash', 'Loan proceeds deposited in cash accounts'],
        ['interest', 'Interest charges on transactions'],
        ['booked', 'Interest expense on the QuickBooks P&L'],
    ];
    const rows = measures.filter(([key]) => Number.isSafeInteger(activity[key]))
        .map(([key, label]) => '<tr><th scope="row">'+label+'</th><td>'+precise(activity[key])+'</td></tr>').join('');
    if (!rows) return '';
    return '<section class="vf-period-panel"><h2>Debt payments and interest</h2><table class="tr-table"><tbody>'+rows+'</tbody></table><small>Net posted amounts for the selected period. Loan credits can match bank payments. Payments can include interest.</small></section>';
}
