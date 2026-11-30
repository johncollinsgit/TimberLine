import assert from 'node:assert/strict';
import test from 'node:test';
import {createHomeReview} from '../../resources/js/trajectory/home-review.js';
import {billPromotionButton} from '../../resources/js/trajectory/bill-promotion.js';

const esc = str => String(str ?? '').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('"','&quot;');
const row = {id:1, version:2, merchant:'Example', date:'2026-11-10', flow:'expense', category:'utilities', amount_cents:-500, reviewed:true, editable:true, account_id:17};
const suggestion = {kind:'bill', label:'Regular bill', reason:'3 posted expenses.', confidence:'medium', evidence_ids:[8,4,1], fingerprint:'test-evidence',
  schedule:{amount_cents:-500, next_due_on:'2026-12-10', cadence:'monthly', category:'utilities', expense_type:'fixed'}};
const asTarget = data => ({dataset:data, disabled:false, isConnected:true, closest:()=>null});
function fixture() {
  const reports = [3,4].map(id => ({space:{id,name:'Space '+id,currency:'USD'},records:[],category_options:['utilities'],transactions:[],home_review:{}}));
  const context = {spaces:reports.map(d=>d.space), from:'2026-11-01', through:'2026-11-30',account_id:null};
  const captures = {writes:[], edits:[], notices:[], form:null, refresh:0};
  const ui = createHomeReview({
    getReports:()=>reports,getContext:()=>context,onRender:()=>{},onChange:()=>{captures.refresh++;},
    endpoint:(path,space)=>'/'+space+path,esc,precise:String,field:name=>name,
    onEdit:(...args)=>captures.edits.push(args), dialog:(...args)=>{captures.form=args;}, notice:text=>captures.notices.push(text),
    api:async(path,method,body)=>{captures.writes.push({path,method,body});return {id:99,version:1,kind:'schedule'};},
  });
  return {ui,reports,context,captures};
}

test('review uses only selected dates and accounts and routes an explicit confirmation and undo to its owning space',async()=>{
  const {ui,reports,context,captures} = fixture();
  context.account_id=17;
  reports[1].transactions=[row,{...row,id:2,merchant:'Outside dates',date:'2026-10-28'},{...row,id:3,merchant:'Other account',account_id:22}];
  reports[1].home_review={1:[suggestion],2:[suggestion],3:[suggestion]};
  const html=ui.render();
  assert.match(html,/Example/);assert.match(html,/medium confidence/);assert.match(html,/monthly/);assert.doesNotMatch(html,/Outside dates|Other account/);
  assert.equal(captures.writes.length,0);
  await ui.handleClick('home-review-confirm',asTarget({id:1,version:2,spaceId:4,kind:'bill'}));
  assert.deepEqual(captures.writes[0],{path:'/4/transactions/1/home-review',method:'POST',body:{kind:'bill',version:2,through:'2026-11-30',fingerprint:'test-evidence'}});
  assert.match(ui.render(),/Regular bill added/);
  await ui.handleClick('home-review-undo',asTarget({}));
  assert.deepEqual(captures.writes[1],{path:'/4/records/99',method:'DELETE',body:{version:1}});
  assert.equal(captures.refresh,2);
});

test('promotion requires explicit reviewed terms, protects stale contexts and excludes pending or split sources',async()=>{
  const {ui,reports,captures,context}=fixture();reports[0].transactions=[row];
  assert.match(billPromotionButton(row,3,esc),/Make regular bill/);
  for (const change of [{pending:true},{allocation_details:[{id:1}]},{editable:false},{flow:'transfer'}]) assert.equal(billPromotionButton({...row,...change},3,esc),'');
  await ui.handleClick('home-review-promote',asTarget({id:1,version:2,spaceId:3}));
  assert.equal(captures.writes.length,0);
  const terms = new Map(Object.entries({amount:'5.12', cadence:'monthly',next_due_on:'2026-12-01',category:'utilities',expense_type:'fixed'}));
  const submit=captures.form[2];
  await assert.rejects(submit(new Map([...terms,['amount','-5.12']])),/positive amount/);
  context.account_id=22;await assert.rejects(submit(terms),/financial view changed/);
  context.account_id=null;await submit(terms);
  assert.deepEqual(captures.writes[0].body,{kind:'manual_bill',version:2,schedule:{amount_cents:-512,cadence:'monthly',next_due_on:'2026-12-01',category:'utilities',expense_type:'fixed'}});
});
