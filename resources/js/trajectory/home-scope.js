// Combined views keep each space's account identity, currency and evidence.
export function accountOptions(reports, selected, esc) {
  const combined = reports.length > 1;
  const groups = reports.map(report => {
    const options = (report.account_options || []).map(account => {
      const value = combined ? report.space.id + ':' + account.id : String(account.id);
      return '<option value="' + esc(value) + '"' + (account.id === selected ? ' selected' : '') + '>' + esc(account.name) + '</option>';
    }).join('');
    return combined ? '<optgroup label="' + esc(report.space.name) + '">' + options + '</optgroup>' : options;
  });
  return '<option value="">' + (combined ? 'All accounts · both spaces' : 'All accounts') + '</option>' + groups.join('') + '<option value="add-account">＋ Add Account</option>';
}

export function budgetPath(month, accountId) {
  const params = new URLSearchParams();
  if (month) params.set('month', month);
  params.set('comparisons', '1');
  if (accountId) params.set('account_id', String(accountId));
  return '/budget-envelopes?' + params;
}

export function sourceSections(reports, esc, render) {
  return '<div class="tr-home-sources">' + reports.map(report => '<section data-home-space="' + esc(report.space.id) + '">'
    + (reports.length > 1 ? '<h2>' + esc(report.space.name) + '</h2>' : '') + render(report) + '</section>').join('') + '</div>';
}
