import test from 'node:test';
import assert from 'node:assert/strict';
import {renderBudgetComparisons} from '../../resources/js/trajectory/budget-comparisons.js';

test('future category comparison labels the account scope, partial period, unavailable history and recorded zero', () => {
  const report = {
    future: true, account_id: 4, month: '2027-01',
    comparison: {previous_month: '2026-12', previous_through: '2026-12-12', year_month: '2026-01', year_through: '2026-01-31',
      rows: [{category: 'utilities', label: 'Utilities', plan_cents: 12000, plan_status: 'draft',
        previous: {cents: null, status: 'unavailable'}, year: {cents: 0, status: 'recorded'}}]},
  };
  const html = renderBudgetComparisons(report, {esc:String, precise:cents => '$' + (cents / 100).toFixed(2)});
  for (const expected of [' open', 'Jan 2027 plan', 'Dec 2026 actual', 'Through 2026-12-12', 'Jan 2026 actual', '$120.00', 'Draft', 'Unavailable', '$0.00', 'only the selected account']) {
    assert.ok(html.includes(expected), expected);
  }
  assert.equal(renderBudgetComparisons({}, {esc:String, precise:String}), '');
});
