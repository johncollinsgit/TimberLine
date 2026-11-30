import assert from 'node:assert/strict';
import test from 'node:test';
import {createHomeReview} from '../../resources/js/trajectory/home-review.js';
import {billPromotionButton} from '../../resources/js/trajectory/bill-promotion.js';

const esc = str => String(str ?? '').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('"','&quot;');
const row = {id:1, version:2, merchant:'Example', date:'2026-11-10', flow:'expense', category:'utilities', amount_cents:-500, reviewed:true, editable:true, account_id:17};
const suggestion = {kind:'bill', label:'Regular bill', reason:'3 posted expenses.', confidence:'medium', evidence_ids:[8,4,1], fingerprint:'test-evidence',
  schedule:{amount_cents:-500, next_due_on:'2026-12-10', cadence:'monthly', category:'utilities', expense_type:'fixed'}};
const asTarget = data => ({dataset:data, disabled:false, isConnected:true, closest:()=>null});
function fixture(respond) {
  const reports = [3,4].map(id => ({space:{id,name:'Space '+id,currency:'USD'},records:[],category_options:['utilities'],transactions:[],home_review:{}}));
  const context = {spaces:reports.map(d=>d.space), from:'2026-11-01', through:'2026-11-30',account_id:null};
  const captures = {writes:[], edits:[], notices:[], fields:[], form:null, refresh:0};
  const ui = createHomeReview({
    getReports:()=>reports,getContext:()=>context,onRender:()=>{},onChange:()=>{captures.refresh++;},
    endpoint:(path,space)=>'/'+space+path,esc,precise:String,field:(...args)=>{captures.fields.push(args);return args[0];},
    onEdit:(...args)=>captures.edits.push(args), dialog:(...args)=>{captures.form=args;}, notice:text=>captures.notices.push(text),
    api:async(path,method,body)=>{captures.writes.push({path,method,body});if(respond)return respond(path,method,body);return {id:99,version:1,kind:'schedule'};},
  });
  return {ui,reports,context,captures};
}

test('review uses only selected dates and accounts and routes an explicit confirmation and undo to its owning space',async()=>{
  const {ui,reports,context,captures} = fixture();
  context.account_id=17;
  reports[1].transactions=[row,{...row,id:2,merchant:'Outside dates',date:'2026-10-28'},{...row,id:3,merchant:'Other account',account_id:22}];
  reports[1].home_review={1:[suggestion],2:[suggestion],3:[suggestion]};
  const html=ui.render();
  assert.match(html,/Example/);assert.match(html,/monthly · due 2026-12-10/);
  assert.match(html,/aria-haspopup="dialog"/);assert.match(html,/aria-describedby="tr-review-row-4:1:2:0"/);
  assert.equal((html.match(/<button/g) ?? []).length,2);
  assert.doesNotMatch(html,/Outside dates|Other account|medium confidence|Edit transaction|Edit schedule|#8/);
  assert.equal(captures.writes.length,0);
  await ui.handleClick('home-review-confirm',asTarget({id:1,version:2,spaceId:4,kind:'bill',fingerprint:'test-evidence'}));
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

test('a stale schedule cannot be confirmed; declining its current suggestion changes only the scoped review list',async()=>{
  const {ui,reports,context,captures}=fixture();
  reports[0].transactions=[row];
  reports[0].home_review={1:[{...suggestion,schedule:{...suggestion.schedule,amount_cents:-650}}]};
  assert.match(ui.render(),/\$6\.50 · monthly/);
  const selected={id:1,version:2,spaceId:3,kind:'bill'};
  await ui.handleClick('home-review-confirm',asTarget({...selected,fingerprint:'old-evidence'}));
  assert.equal(captures.writes.length,0);assert.match(captures.notices.at(-1),/current suggestion/);
  await ui.handleClick('home-review-decline',asTarget({...selected,fingerprint:'test-evidence'}));
  assert.doesNotMatch(ui.render(),/Confirm schedule/);
  assert.equal(captures.writes.length,0);
  context.account_id=17;
  assert.match(ui.render(),/Confirm schedule/);
});

test('internal transfers have only the detail opener and match action and hide an unauthorized account identity',()=>{
  const {ui,reports,captures}=fixture();
  reports[0].transactions=[{...row,reviewed:false,flow:'owner_wages',transfer_review:'unmatched',
    source_identity:{authorized_source:false,account_name:'Private operating account'}}];
  reports[0].accounts=[{id:17,name:'Hidden name from fallback'}];
  reports[0].home_review={1:[suggestion]};
  const html=ui.render();
  assert.match(html,/Owner wages/);assert.match(html,/data-action="transfer-match"/);
  assert.equal((html.match(/<button/g) ?? []).length,2);
  assert.doesNotMatch(html,/Private operating account|Hidden name from fallback|utilities|Choose category|Confirm schedule|home-review-promote/);
  assert.deepEqual(captures.writes,[]);
});

test('account-scoped category changes retain native custom subcategories, source versions and other allocations',async()=>{
  const lines=[{detail_id:12,space_id:4,amount_cents:-350,category:'utilities',program_record_id:18,subcategory_record_id:null},
    {detail_id:13,space_id:3,amount_cents:-150,category:'office',program_record_id:null,subcategory_record_id:null}];
  const definitions=[{id:10,key:'utilities',name:'Utilities',active:true},{id:11,key:'water',name:'Water service',active:true,parent_record_id:10}];
  const {ui,reports,context,captures}=fixture((path,method)=>{
    if(path.endsWith('/classification-suggestions'))return {space_id:4,readonly:true,rows:[{key:'1:2:12',version:2,editable:true,category:null}]};
    if(path.endsWith('/definitions'))return {category_definitions:definitions};
    if(path==='/3/transactions/1/attribution' && !method)return {version:2,lines};
    if(path==='/3/transactions/1/attribution' && method==='PUT')return {version:3,event_id:21};
    assert.fail('Unexpected request '+method+' '+path);
  });
  context.account_id=17;
  reports[1].category_options=['utilities','water'];
  reports[1].transactions=[{...row,reviewed:false,editable:false,attribution_editable:true,source_space_id:3,
    source_transaction_id:1,attribution_detail_id:12}];
  assert.match(ui.render(),/disabled aria-busy="true">Checking/);
  await new Promise(resolve=>setImmediate(resolve));
  assert.match(ui.render(),/Choose category/);
  await ui.handleClick('home-review-category-change',asTarget({spaceId:4,reviewKey:'1:2:12'}));
  assert.equal(captures.form[0],'Choose a category');
  assert.deepEqual(captures.fields.at(-1)[4], [{value:'utilities',label:'Utilities'},{value:'water',label:'Water service'}]);
  await captures.form[2](new Map([['category','water']]));
  const write=captures.writes.find(call=>call.method==='PUT');
  assert.equal(write.path,'/3/transactions/1/attribution');assert.equal(write.body.version,2);
  assert.equal(write.body.lines[0].category,'utilities');assert.equal(write.body.lines[0].subcategory_record_id,11);
  assert.equal(write.body.lines[0].program_record_id,18);assert.equal(write.body.lines[1].amount_cents,-150);
  assert.match(ui.render(),/home-review-category-undo/);
});
