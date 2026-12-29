import assert from 'node:assert/strict';
import {test} from 'node:test';
import {projectMetalsBackup, projectRunway, runwayMonths} from '../../resources/js/trajectory/plan-runway-forecast.js';

const row = (month, pay, costs = 350000) => ({
  month, cost_cents:costs, expected_pay_cents:pay, paid_cents:900000,
  other_income_cents:100000, planned_support_cents:0,
});

test('runway crosses the year with separate reserve, zero, and uncovered dates', () => {
  const rows = [
    row('2026-12',100000),
    row('2027-01',100000),
    row('2027-02',100000),
    {...row('2027-03',150000),planned_support_cents:50000},
    row('2027-04',100000),
  ];
  const inputs = {available_cents:600000, monthly_cost_cents:350000, rows};
  const projection = projectRunway(inputs);
  assert.equal(projection.reserveMonth,'2027-01');
  assert.equal(projection.zeroMonth,'2027-03');
  assert.equal(projection.gapMonth,'2027-04');
  assert.equal(projection.gapCents,150000);
  assert.equal(projection.minimum,30000);
  assert.equal(projection.minimumForReserve,100000);
  assert.equal(projection.months[0].balance_cents,450000,'Posted money is already in opening cash.');
  const withExtra = projectRunway({...inputs,extra:150000});
  assert.equal(withExtra.reserveMonth,null);
  assert.equal(withExtra.zeroMonth,null);
  assert.equal(withExtra.endCash,600000);
});

test('unknown or missing month stops the timeline and leaves the income target open', () => {
  const draft = {available_cents:600000,monthly_cost_cents:350000};
  for (const next of [row('2027-02',null),row('2027-04',100000)]) {
    const result = projectRunway({...draft,rows:[row('2027-01',100000),next]});
    assert.equal(result.through,'2027-01');
    assert.equal(result.reviewMonth,'2027-02');
    assert.equal(result.minimum,null);
    assert.equal(result.months.length,1);
  }
});

test('metals bridge the first gap, then an optional reserve extends the later gap', () => {
  const rows = runwayMonths('2027-01').map(month => row(month,100000));
  const inputs = {available_cents:600000,monthly_cost_cents:350000,rows};
  const cash = projectRunway(inputs);
  const backup = projectMetalsBackup(inputs,cash,300000,150000);
  assert.equal(cash.gapMonth,'2027-05');
  assert.equal(backup.first.gapMonth,'2027-07');
  assert.equal(backup.reserve.gapMonth,'2027-08');
  assert.equal(backup.first.months[3].balance_cents,0);
  assert.equal(cash.months[4].balance_cents,-150000,'A scenario leaves the cash-only result untouched.');
  assert.equal(projectMetalsBackup(inputs,cash,null,150000).reserve,null);
});
