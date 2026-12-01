import assert from 'node:assert/strict';
import test from 'node:test';
import {cashFundingBudget} from '../../resources/js/trajectory/cash-funding-budget.js';

test('budget shows the applied business account plan for the selected month and scope', () => {
    const report = {month:'2027-03',cash_funding:{scenario_name:'Spring plan',monthly_cents:100000,cogs_cents:15000,
        accounts:[{name:'Operating',role:'opex',rate_bps:2500,allocation_cents:25000,planned_spending_cents:8000}]}};
    const ctx = {scope:'business',space_id:21,month:'2027-03'};
    const render = overrides => cashFundingBudget(report,{...ctx,...overrides},{esc:String,precise:c=>'$'+(c/100).toFixed(2)});
    assert.match(render({}), /Spring plan/);
    assert.match(render({}), /25%/);
    assert.match(render({}), /\$250.00/);
    assert.match(render({}), /\$230.00/);
    assert.match(render({}), /spaces\/21\/cash-forecast/);
    assert.doesNotMatch(render({month:'2027-04'}), /Spring plan/);
    for (const ctx of [{scope:'personal'},{scope:'both'},{account_id:8},{program:1}]) assert.equal(render(ctx),'');
});
