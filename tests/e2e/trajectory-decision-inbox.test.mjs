import test from 'node:test';
import assert from 'node:assert/strict';
import {decisionGroups} from '../../resources/js/trajectory/decision-inbox.js';

const purchase = {merchant:'Example grocery',account_id:4,flow:'expense',amount_cents:-235,reviewed:false,editable:true};
test('group decisions keep opposite signs, separate accounts, optional corrections and splits apart', () => {
  const rows = [purchase,purchase,{...purchase,amount_cents:100},{...purchase,account_id:5},{...purchase,reviewed:true},{...purchase,allocation_details:[{}]}];
  assert.deepEqual(decisionGroups(rows.map((r,id)=>({...r,id}))).map(group=>group.length),[2,1,1,1,1]);
});
test('every open entry remains reachable beyond the dashboard limit and each approval fits the API', () => {
  const rows=Array.from({length:287},(_,id)=>({...purchase,id}));
  const groups=decisionGroups(rows);
  assert.deepEqual(groups.map(g=>g.length), [100,100,87]);
  assert.deepEqual(groups.flat(), rows);
});
