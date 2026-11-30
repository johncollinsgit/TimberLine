import {transferRow} from './transfer-match.js';

export function canAssignOwnership(row) {
  return Boolean(row && (row.editable || row.attribution_editable) && !row.pending && !row.removed && row.amount_cents !== 0
    && !row.tax_purpose && ['expense','refund','income','owner_wages','reimbursement'].includes(row.flow));
}

export function selectable(row) {
  return Boolean(row.editable && !row.pending && !row.removed && !transferRow(row) &&
    ['income','expense','refund'].includes(row.flow) && !row.tax_purpose && !row.split_categories?.length &&
    (row.allocation_details?.length ?? 0) <= 1 && row.attribution_status !== 'needs_review' &&
    (row.bank_amount_cents == null || row.bank_amount_cents === row.amount_cents));
}

export function createLedgerActions({root,api,endpoint,dialog,field,esc,title,getReports,getSpace,getAccount,getView,refresh,notice}) {
  let items = new Map(), selected = new Set(), context = '', last = null, busy = false;
  const key = (row,space) => [space,row.id,row.version].join(':');
  const available = () => [...items].filter(([,item])=>selectable(item.row));
  function setRows(rows, next) {
    if (next !== context) selected.clear();
    context = next;
    items = new Map(rows.map(({row,space})=>[key(row,space),{row,space}]));
    selected = new Set([...selected].filter(id=>items.has(id) && selectable(items.get(id).row)));
  }
  function checkbox(row,space) {
    const id=key(row,space);
    return `<input type="checkbox" class="tr-ledger-check" data-ledger-row="${esc(id)}" aria-label="Select ${esc(row.merchant)} on ${esc(row.date)}" ${selected.has(id)?'checked':''} ${selectable(row)?'':'disabled title="Review this movement or split individually"'}>`;
  }
  function sync() {
    const count = selected.size, total = available().length;
    root.querySelectorAll('[data-ledger-row]').forEach(box=>{box.checked=selected.has(box.dataset.ledgerRow);});
    root.querySelectorAll('[data-ledger-all]').forEach(box=>{box.checked=total>0 && count===total;box.indeterminate=count>0 && count<total;box.disabled=!total;});
    root.querySelectorAll('[data-ledger-count]').forEach(el=>{el.textContent=count+' selected';});
    root.querySelectorAll('[data-action="ledger-category"]').forEach(el=>{el.hidden=!count;});
  }
  root.addEventListener('change',event=>{
    const box=event.target;
    if (box.matches('[data-ledger-all]')) selected=box.checked?new Set(available().map(([id])=>id)):new Set();
    else if (box.matches('[data-ledger-row]') && items.has(box.dataset.ledgerRow) && selectable(items.get(box.dataset.ledgerRow).row)) {
      if (box.checked) selected.add(box.dataset.ledgerRow); else selected.delete(box.dataset.ledgerRow);
    } else return;
    sync();
  });
  const attr = (row,space) => `data-ledger-id="${esc(key(row,space))}"`;
  const record = (space,path,payload,message) => {last={space,path,payload,message};};
  function bar() {
    const count=available().length;
    return `<div class="tr-ledger-bar">${count?`<label><input type="checkbox" data-ledger-all ${selected.size===count?'checked':''}>Select visible</label><span data-ledger-count aria-live="polite">${selected.size} selected</span><button type="button" data-action="ledger-category" ${selected.size?'':'hidden'}>Categorize selected</button>`:''}${last && getReports().some(r=>r.space.id===last.space)?`<div class="tr-ledger-undo" role="status">${esc(last.message)} <button type="button" data-action="ledger-undo">Undo</button></div>`:''}</div>`;
  }
  function detail(row,space) {
    const ownership=canAssignOwnership(row)?`<button type="button" data-action="split" data-id="${esc(row.id)}" data-space-id="${esc(space)}">Assign or split</button>`:'';
    if (!row.editable) return ownership;
    return `<div class="tr-ledger-detail-actions">${ownership}${transferRow(row)?'':`<button type="button" data-action="ledger-history" ${attr(row,space)}>Review similar payments</button>`}<button type="button" data-action="ledger-delete" ${attr(row,space)}>Delete transaction</button></div>`;
  }
  function choices(spaces) {
    const lists=getReports().filter(r=>spaces.includes(r.space.id)).map(r=>r.category_options??[]);
    return [{value:'',label:'Choose a category'},...(lists[0]??[]).filter(c=>c!=='uncategorized' && lists.every(list=>list.includes(c))).map(c=>({value:c,label:title(c)}))];
  }
  function categoryEditor(row,space) {
    if (!selectable(row) || row.category_editable === false) return '';
    // Populate on interaction so a long statement doesn't mount every option on every row.
    return `<select class="tr-cell-category" data-cell-category="${esc(key(row,space))}" aria-label="Category for ${esc(row.merchant)} on ${esc(row.date)}"><option value="${esc(row.category)}">${esc(row.category_label || title(row.category))}</option></select>`;
  }
  function prepareCategory(event) {
    const select=event.target.closest('[data-cell-category]');
    if (!select || select.options.length>1) return;
    const item=items.get(select.dataset.cellCategory);
    if (!item) return;
    for (const {value,label} of choices([item.space])) {
      if (value && value!==item.row.category) select.add(new Option(label,value));
    }
  }
  root.addEventListener('focusin',prepareCategory);
  root.addEventListener('pointerdown',prepareCategory);
  root.addEventListener('change',async event=>{
    const select=event.target;
    if (!select.matches('[data-cell-category]')) return;
    const item=items.get(select.dataset.cellCategory);
    if (!item) return;
    const {row,space}=item, category=select.value;
    if (busy || !selectable(row) || row.category_editable===false || category===row.category) {select.value=row.category;return;}
    busy=true;
    select.disabled=true;
    try {
      await apply('category',[payload(row,space)],category,space);
      await refresh();
    } catch(error) {
      select.value=row.category;
      notice(error.message);
    } finally {
      busy=false;
      if(select.isConnected) select.disabled=false;
    }
  });
  function payload(row,space) {return {id:row.id,space_id:space,version:row.version};}
  async function apply(operation,transactions,category,space,pattern=null) {
    const result=await api(endpoint('/ledger-changes',space),'POST',{operation,transactions,...(pattern?{pattern}:{}),...(category?{category}:{})});
    record(space,'/ledger-changes/'+result.undo_id+'/undo',{},operation==='delete'?'Transaction deleted.':result.count+' transaction'+(result.count===1?'':'s')+' categorized.');
    selected.clear();
  }
  async function history(item,view) {
    const {row,space}=item;
    const result=await api(endpoint('/transactions/'+row.id+'/pattern'+(getAccount()?'?account_id='+encodeURIComponent(getAccount()):''),space));
    if (view!==getView()) return;
    const lines=result.matches??[], nearby=result.nearby??[], similar=result.similar_descriptions??[];
    const categories=choices([space]);
    if(result.loan_category)categories.splice(1,0,{value:'@loan',label:'Loan payment · '+title(result.loan_category)+' ('+result.plan+')'});
    const line=(m,allow)=>`<label class="tr-pattern-payment">${allow?`<input type="checkbox" name="payment" value="${m.id}">`:''}<span>${esc(m.date)} · ${esc(m.merchant)}<small>${esc(m.account)} · ${esc(title(m.category))} · ${esc(title(m.flow))}</small></span><strong>${esc(m.amount)}</strong></label>`;
    dialog('Review similar payments',`<div class="tr-pattern-preview"><p>${esc(result.reason)}</p>${result.plan?`<p><strong>Existing plan</strong> · ${esc(result.plan)}</p>`:''}${lines.length?`<h3>Exact matches across dates</h3>${lines.map(m=>line(m,m.eligible)).join('')}`:''}${similar.length?`<h3>Similar bank descriptions</h3>${similar.map(m=>line(m,false)).join('')}`:''}${nearby.length?`<h3>Different amounts · individual review</h3>${nearby.map(m=>line(m,false)).join('')}`:''}</div>${lines.some(m=>m.eligible)?field('category','Category for checked payments','text',result.loan_category?'@loan':result.suggested_category??'',categories,true):''}`,lines.some(m=>m.eligible)?async v=>{
      if(view!==getView()) throw Error('Reopen the payments in the original view.');
      const ids=new Set(v.getAll('payment').map(Number)), category=v.get('category');
      if (!ids.size || !category) throw Error('Check the payments and choose a category to confirm.');
      await apply('category',lines.filter(m=>m.eligible && ids.has(m.id)).map(m=>payload(m,space)),category==='@loan'?result.loan_category:category,space,{id:row.id,account_id:getAccount(),proof:result.proof,loan_payment:category==='@loan'});
    }:null,'Confirm checked payments');
  }
  function planFor(row,space) {
    const r=getReports().find(report=>report.space.id===space);
    return (r?.home_review?.[row.id]??[]).find(a=>a.kind==='plan_payment');
  }
  function primary(row,space) {
    const plan=planFor(row,space);
    return plan?`<button type="button" data-action="ledger-plan" ${attr(row,space)} title="${esc(plan.reason)}">Confirm ${esc(plan.label)}</button>`:'';
  }
  async function handle(action,target) {
    if (busy) return;
    const view=getView(), space=getSpace();
    if (action==='ledger-undo' && last) {
      const receipt=last;busy=true;target.disabled=true;
      try {await api(endpoint(receipt.path,receipt.space),'POST',receipt.payload);if(last===receipt)last=null;await refresh();notice('Change undone.');}
      finally {busy=false;if(target.isConnected)target.disabled=false;}
      return;
    }
    if (action==='ledger-category') {
      const snapshot=context, records=[...selected].map(id=>items.get(id)).filter(Boolean);
      if(!records.length)return;
      const list=records.map(({row,space:s})=>payload(row,s));
      dialog('Categorize '+list.length+' selected transaction'+(list.length===1?'':'s'),field('category','Category','text','',choices([...new Set(list.map(i=>i.space_id))]),true),async v=>{
        if(getView()!==view||context!==snapshot)throw Error('The selection changed. Review the visible transactions again.');
        if(!v.get('category'))throw Error('Choose a category to confirm.');
        await apply('category',list,v.get('category'),space);
      },'Confirm category');
      return;
    }
    const item=items.get(target.dataset.ledgerId);
    if (!item) {notice('Refresh to review this transaction.');return;}
    if (action==='ledger-plan') {
      const plan=planFor(item.row,item.space), report=getReports().find(r=>r.space.id===item.space);
      if(!plan||!report)return;
      busy=true;target.disabled=true;
      try{
        const saved=await api(endpoint('/transactions/'+item.row.id+'/home-review',item.space),'POST',{version:item.row.version,kind:plan.kind,through:report.range.end,fingerprint:plan.fingerprint});
        record(item.space,'/transactions/'+item.row.id+'/undo',{version:saved.version},'Payment confirmed.');
        await refresh();
      }finally{busy=false;if(target.isConnected)target.disabled=false;}
      return;
    }
    if (action==='ledger-history') {await history(item,view);return;}
    if (action==='ledger-delete') dialog('Delete transaction',`<p>${esc(item.row.merchant)} · ${esc(item.row.date)}. This removes the entry from your ledger and reports. You can undo this on the transaction sheet.</p>`,async()=>{
      if(getView()!==view)throw Error('Reopen this transaction in its original view.');
      await apply('delete',[payload(item.row,item.space)],null,item.space);
    },'Delete transaction');
  }
  return {setRows,checkbox,bar,sync,detail,primary,handle,record,categoryEditor};
}
