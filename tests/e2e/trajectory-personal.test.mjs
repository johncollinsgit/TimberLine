import test from 'node:test';
import assert from 'node:assert/strict';
import {monthlyDraft, cashEvidence, subtotal} from '../../resources/js/trajectory/monthly-plan.js';
import {balanceState, accountTags, transactionTypes} from '../../resources/js/trajectory/personal-tools.js';

const data = {
  monthly_plan_version:7,
  household_trajectory:{monthly:{
    has_income_history:true, fixed_cents:15000, medical_installments_cents:2200,
    historical_flexible_cents:45000, goals_cents:1000, debt_extra_cents:300,
  }},
  planning:{sources:[{category:'pay',historical_monthly_cents:120000},{category:'jobs',historical_monthly_cents:8250}]},
};
const fields = (pay='',jobs='',flexible='')=>new Map([['pay-0',pay],['pay-1',jobs],['flexible',flexible]]);

test('the live draft, optional goals and the saved request use identical cents and distinguish zero from blank',()=>{
  const plan=monthlyDraft(data,fields('$1,100.51','0','521.21'));
  assert.deepEqual(plan,{income:110051,target:69321,net:40730,after:39430,limit:91551,
    body:{monthly_plan_version:7, income_expectations:{pay:110051,jobs:0},flexible_monthly_cents:52121}});
  const restored=monthlyDraft(data,fields());
  assert.equal(restored.income,128250);
  assert.equal(restored.target,62200);
  assert.deepEqual(restored.body,{monthly_plan_version:7,income_expectations:{},flexible_monthly_cents:null});
  assert.throws(()=>monthlyDraft(data,fields('1,00.0')));
  assert.throws(()=>monthlyDraft(data,fields('0.001')));
  assert.throws(()=>monthlyDraft(data,fields('','','-1')));
  assert.throws(()=>monthlyDraft(data,new Map()));
});

test('incomplete history, unsupported income and missing costs stay unknown in a monthly preview',()=>{
  const partial=structuredClone(data);
  const monthly=partial.household_trajectory.monthly;
  monthly.has_income_history=false;
  assert.equal(monthlyDraft(partial,fields()).income,null);
  assert.equal(monthlyDraft(partial,fields('0','0')).income,0);
  monthly.fixed_cents=null;
  assert.equal(monthlyDraft(partial,fields('1200')).after,null);
  monthly.can_estimate_income=false;
  assert.equal(monthlyDraft(partial,fields('1200')).net,null);
});

test('cash subtotals keep provenance, stale and undated evidence without mixing debt, foreign or duplicate snapshots',()=>{
  const today='2026-07-10';
  const cash={kind:'cash',balance_cents:20000,currency:'USD',observed_on:'2026-07-08',status:'current'};
  const old={...cash,observed_on:'2026-07-07',status:'stale'};
  const undated={...cash,observed_on:null,connection_id:4};
  const ignored={...cash,current_balance_excluded:true};
  const rows=[cash,old,undated,ignored,{...cash,kind:'credit'},{...cash,currency:'EUR'}];
  const groups=cashEvidence(rows);
  assert.equal(subtotal(groups.current),20000);
  assert.equal(subtotal(groups.manual),40000);
  assert.equal(subtotal(groups.connected),20000);
  assert.equal(subtotal([]),null);
  assert.equal(groups.unavailable.length,1);
  assert.equal(balanceState(cash,today),'current');
  assert.equal(balanceState(old,today),'stale');
  assert.match(accountTags(undated,today),/check connected/);
  assert.doesNotMatch(accountTags(ignored,today),/check/);
});

test('review deposits includes unclassified receipts, excludes transfers, refunds and reviewed wages',()=>{
  const matches=transactionTypes.unknown[1];
  const raw={amount_cents:100,flow:'unclassified_deposit',reviewed:true};
  assert.ok(matches(raw));
  assert.ok(matches({...raw,flow:'owner_wages',reviewed:false}));
  assert.ok(!matches({...raw,amount_cents:-100}));
  for (const flow of ['transfer','refund','owner_wages','card_payment']) assert.ok(!matches({...raw,flow}));
});

test('the plan separates cash dates from unresolved payments and shows the location-specific feed clocks safely',async()=>{
  const {monthlyPlan,feedTiming}=await import('../../resources/js/trajectory/monthly-plan.js');
  const esc=value=>String(value).replaceAll('<','&lt;');
  const html=monthlyPlan({...data,household_trajectory:{...data.household_trajectory,pace:[],as_of:'2028-01-02'},
    planning:{...data.planning,debt_strategy:{missing:['A','B']},fixed_records:[{name:'<fixture>',monthly_cents:2500,scheduled_on:'2028-01-18',through:'2028-05-18'}]}},{esc,precise:cents=>(cents/100).toFixed(2)});
  assert.match(html,/25.00 in monthly installments included/);
  assert.match(html,/1 payment amount is still missing/);
  assert.match(html,/May 18, 2028/);
  assert.doesNotMatch(html,/<fixture>/);
  const timing=feedTiming([{count:1,name:'<Bank>',checked_at:'2028-01-02T03:00:00Z',transactions_at:'2028-01-01T19:59:00Z'}],'America/New_York',esc);
  assert.match(timing,/1 balance without a bank date/);
  assert.match(timing,/Feed checked Jan 1, 2028/);
  assert.match(timing,/Transactions updated/);
  assert.doesNotMatch(timing,/<Bank>/);
  assert.equal(feedTiming([],null,esc),'');
});
