import './house.css';

const loanLabels = {mortgage: 'Mortgage', heloc: 'HELOC', other_lien: 'Other secured debt', unclassified: 'Loan account'};

function percent(bps) {
  return Number.isInteger(bps) ? new Intl.NumberFormat('en-US', {style: 'percent', maximumFractionDigits: 2}).format(bps / 10000) : 'Unavailable';
}

export function renderHouse(report, esc, precise) {
  const amount = report.currency === 'USD' ? precise : cents => cents == null ? 'Unavailable' : new Intl.NumberFormat('en-US', {style:'currency', currency:report.currency}).format(cents / 100);
  const detail = (label, value) => `<div><dt>${esc(label)}</dt><dd>${esc(value)}</dd></div>`;
  const edit = (label, kind, recordId = null, accountId = null) =>
    `<button type="button" data-action="house-record" data-kind="${kind}"${Number.isInteger(recordId) ? ' data-id="'+recordId+'"' : ''}${Number.isInteger(accountId) ? ' data-account-id="'+accountId+'"' : ''}>${esc(label)}</button>`;
  const loan = (row, linked) => {
    const terms = [];
    if (row.rate_millis != null) terms.push(detail('Annual rate', (row.rate_millis / 1000).toLocaleString('en-US', {maximumFractionDigits:3}) + '%'));
    if (row.payment_cents != null) terms.push(detail('Principal and interest · ' + row.payment_cadence, amount(row.payment_cents)));
    if (row.escrow_cents > 0) terms.push(detail('Escrow per payment', amount(row.escrow_cents)));
    if (row.fees_cents > 0) terms.push(detail('Fees per payment', amount(row.fees_cents)));
    if (row.maturity_on) terms.push(detail('Maturity', row.maturity_on));
    if (row.type === 'heloc') {
      terms.push(detail('Credit limit' + (row.credit_limit_on ? ' · ' + row.credit_limit_on : ''), amount(row.credit_limit_cents)));
      terms.push(detail('Limit less recorded balance', amount(row.unused_limit_cents)));
      terms.push(detail('Limit used', percent(row.credit_utilization_bps)));
    }
    const balanceNote = ({conflict:'Conflicting records require review.', currency:'This balance uses another currency.', unavailable:'A dated balance is needed.'})[row.balance_status];
    return `<article class="tr-house-loan"><h4>${esc(row.name)}</h4>
      <p class="tr-subtle">${esc(loanLabels[row.type] || 'Loan account')} · ${esc(row.balance_source)}${row.balance_on ? ' · ' + esc(row.balance_on) : ''}</p>
      <dl class="tr-house-values">${detail('Balance owed', amount(row.balance_cents))}${linked ? detail('Share of property value', percent(row.share_of_value_bps)) : ''}</dl>
      ${balanceNote ? `<p>${esc(balanceNote)}</p>` : ''}
      ${terms.length ? `<details><summary>Loan details</summary><p class="tr-subtle">${row.terms_reviewed ? 'Reviewed terms' : 'Reported terms'}${row.terms_on ? ' · ' + esc(row.terms_on) : ''}</p><dl class="tr-house-values">${terms.join('')}</dl></details>` : ''}
      ${report.account_id === null ? '<div class="tr-actions">'+edit(linked ? 'Edit loan details' : 'Review property link', 'debt', row.record_id, row.account_id)+'</div>' : '<p class="tr-subtle">Choose All accounts to edit loan and property links.</p>'}</article>`;
  };
  const porch = '<figure class="tr-house-photo"><img src="/trajectory-brand/photos/porch.webp" width="480" height="320" alt="" decoding="async"><figcaption>Illustrative photo</figcaption></figure>';
  const homes = report.homes.map((home, index) => {
    const bps = home.equity_share_bps;
    const chart = Number.isInteger(bps) && bps >= 0 && bps <= 10000 ? `<div aria-hidden="true" class="tr-house-share"><span style="width:${bps / 100}%"></span></div>` : '';
    const context = report.account_id !== null ? 'Choose All accounts for total secured debt and equity.' : !home.inventory_current ? 'Review the complete list of secured debts to calculate equity.' : !home.secured_balance_complete ? 'The recorded liens need dated, consistent balances.' : 'Secured debts reviewed ' + home.liens_reviewed_on + '.';
    return `<section class="tr-panel tr-house-card"><header class="tr-house-intro"><div><h2>${esc(home.name)}</h2>
      <p class="tr-subtle">${esc(home.valuation_source)}${home.valuation_on ? ' · ' + esc(home.valuation_on) : ' · valuation date unavailable'}</p></div>${index === 0 ? porch : ''}</header>
      <dl class="tr-house-figures">${detail('Recorded property value', amount(home.value_cents))}${detail(home.secured_balance_complete ? 'Secured debt' : 'Known linked balances', amount(home.known_secured_cents))}${detail('Estimated equity', amount(home.equity_cents))}</dl>
      ${chart}<dl class="tr-house-values">${detail('Equity share of property value', percent(bps))}${detail('Loan-to-value', percent(home.loan_to_value_bps))}</dl>
      <p class="tr-subtle">${esc(context)}</p>${report.account_id === null ? edit('Edit valuation and secured-debt review', 'asset', home.record_id) : ''}${home.liens.map(r=>loan(r,true)).join('')}</section>`;
  });
  const noHome = report.account_id === null ? 'No household property valuation has been recorded. Add a property asset with its value, valuation date and source.' : 'No property is explicitly linked to this account.';
  const setup = report.account_id === null ? edit('Add a property valuation', 'asset') : '';
  return `<div class="tr-house">${homes.length && setup ? '<div class="tr-actions">'+setup+'</div>' : ''}${homes.join('') || `<section class="tr-panel tr-house-intro"><div><h2>Property value</h2><p>${noHome}</p>${setup}</div>${porch}</section>`}
    ${report.unassigned_loans.length ? `<section class="tr-panel"><h2>Loans awaiting a property link</h2><p>These records mention housing. Select the property securing each applicable loan in its debt terms before including it in equity.</p>${report.unassigned_loans.map(r=>loan(r,false)).join('')}</section>` : ''}
    </div>`;
}
