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


test('changes compare complete actuals, preserve zero and withhold undefined percentages', () => {
  const measured = cents => ({cents, status:'recorded'});
  const row = {label:'Food', plan_cents:10000, actual:measured(4500), remaining_cents:5500,
    previous:measured(3000), year:measured(0)};
  const report = {month:'2026-11', as_of:'2026-12-01', comparison:{previous_month:'2026-10',year_month:'2025-11',rows:[row]}};
  const render = () => renderBudgetComparisons(report,{esc:String,precise:cents=>'$'+(cents/100).toFixed(2)});
  const html=render();
  for (const expected of ['Nov 2026 actual','Budget remaining','$55.00','Change +$15.00 (50.0%)','Change +$45.00</small>']) {
    assert.ok(html.includes(expected), expected);
  }
  row.actual.status='partial';
  assert.ok(!render().includes('Change +'));
  report.future=true;report.month='2027-02';report.comparison.previous_month='2027-01';
  assert.ok(render().includes('Jan 2027 <small>Future month'));
  assert.ok(!render().includes('Jan 2027 actual'));
});
