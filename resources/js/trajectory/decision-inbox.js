import {transferRow} from './transfer-match.js';

const sections = {open:'Needs review',optional:'Optional corrections',completed:'History & undo'};
const perPage = 12;
const canGroup = row => row.editable && !row.reviewed && !row.pending && !row.tax_purpose && !transferRow(row)
  && !row.allocation_details?.length && row.statement_amount_cents == null && !row.face_punched && !row.bullshit_spending
  && ['expense','unclassified_deposit','refund'].includes(row.flow);

export function decisionGroups(rows) {
  const groups = new Map();
  for (const row of rows) {
    const key = canGroup(row) || (!row.reviewed && row.editable && transferRow(row))
      ? JSON.stringify([row.merchant.trim().toLowerCase(),row.account_id,row.flow,Math.sign(row.amount_cents)])
      : 'row-'+row.id;
    if (!groups.has(key)) groups.set(key,[]);
    const parts = groups.get(key);
    if (!parts.length || parts.at(-1).length === 100) parts.push([]);
    parts.at(-1).push(row);
  }
  return [...groups.values()].flat();
}

export function createDecisionInbox({esc,precise,title,btn,dialog,field,api,endpoint,render,load,edit,match,context}) {
  let section='open', page=0, query='', groups=[], current, scope;
  const label = (row) => current.account_options?.find(a=>a.id===row.account_id)?.name ?? 'Shared allocation';
  const action = (name,text,id) => btn(text,'decision-'+name,`data-id="${id}"`);
  function item(row) {
    const done=section==='completed', pair=row.decision_kind==='pair';
    const category = row.category==='uncategorized'?row.flow:row.category;
    const detail = done ? title(category) : row.suggested_category ? 'Suggested · '+title(row.suggested_category) : '';
    const reason = row.review_reason;
    return `<div class="di-row"><div class="di-main">
      <strong>${esc(row.merchant)}</strong><small>${esc(row.date)} · ${esc(label(row))}</small>
      <p>${detail?`<b>${esc(detail)}</b> · `:''}${esc(reason)}</p></div>
      <span class="di-value ${row.amount_cents>0?'tr-positive':''}">${row.amount_cents>0?'+':''}${precise(row.amount_cents)}</span>
      <div class="di-actions">${pair ? action('edit','View pair',row.id) :
        (row.editable || row.attribution_editable ? action('edit',done?'Edit':transferRow(row)?'Review match':row.suggested_category?'Review suggestion':'Decide',row.id):'Shared')}
        ${done&&!pair?action('undo','Undo',row.id):''}</div></div>`;
  }
  function group(rows,index) {
    if(rows.length===1)return item(rows[0]);
    const row=rows[0], total=rows.reduce((sum,t)=>sum+t.amount_cents,0);
    return `<details class="di-group"><summary><span>${esc(row.merchant)}<small>${rows.length} entries · ${esc(label(row))}</small></span>
      <strong>${precise(total)}</strong></summary>
      ${canGroup(row)?`<div class="di-together">${action('group','Choose entries to review together',index)}</div>`:''}${rows.map(item).join('')}</details>`;
  }
  function html(data) {
    if(scope!==data.space.id) {scope=data.space.id;section='open';page=0;query='';}
    current=data;
    const lists=data.decision_inbox, rows=lists[section].filter(r=>
      [r.merchant,r.date,label(r),r.review_reason,Math.abs(r.amount_cents/100).toFixed(2),title(r.category)]
        .join(' ').toLowerCase().includes(query.toLowerCase()));
    groups=decisionGroups(rows);
    const pages=Math.max(1,Math.ceil(groups.length/perPage));
    page=Math.min(Math.max(0,page),pages-1);
    const start=page*perPage;
    return `<section class="di-inbox" aria-label="Needs Your Decision">
      <div class="di-header"><div><small>PERSONAL &nbsp; / &nbsp; ALL DATES</small>
      <h2>Needs Your Decision</h2><p>Review similar entries together. Two separate choices teach a recurring category.</p></div>
      ${btn('All transactions','clear')}</div>
      <div class="di-controls"><div role="group" aria-label="Review lists">${Object.entries(sections).map(([key,text])=>
        `<button type="button" data-action="decision-section" data-section="${key}" aria-pressed="${section===key}">${text} <b>${lists[key].length}</b></button>`).join('')}</div>
      <form id="decision-search"><input type="search" name="query" aria-label="Search all review dates" value="${esc(query)}" placeholder="Payee, date or amount"><button class="tr-btn">Search</button></form></div>
      ${section==='optional'?'<p class="di-message">These entries were already reviewed. Nothing changes until you approve a category.</p>':''}
      <div class="di-count" aria-live="polite">${rows.length} transaction${rows.length===1?'':'s'} · ${groups.length} review group${groups.length===1?'':'s'}
      ${query?btn('Reset search','decision-reset'):''}</div>
      ${groups.slice(start,start+perPage).map((list,i)=>group(list,i+start)).join('')||`<p class="di-message">${query?'No matches. Try a different search.':section==='open'?'You’re caught up. There are no open transactions.':'No entries in this list.'}</p>`}
      ${pages>1?`<div class="di-pages">${btn('Previous','decision-prev',page===0?'disabled':'')} Page ${page+1} of ${pages} ${btn('Next','decision-next',page+1===pages?'disabled':'')}</div>`:''}
    </section>`;
  }
  function bulk(rows) {
    const first=rows[0], base=context(), space=scope;
    const flows=first.amount_cents>0?['income','reimbursement','refund','transfer','asset_sale','loan_draw']:['expense'];
    const options=[{label:'Choose a purpose',value:''},...flows];
    dialog(`Review ${first.merchant}`,`<div class="di-choice tr-block"><p>Check only entries with the same purpose. This counts as one decision.</p>
      ${rows.map(row=>`<label><input type="checkbox" name="selected" value="${row.id}"><span>${esc(row.date)} · ${precise(row.amount_cents)}<small>${esc(row.review_reason)}</small></span></label>`).join('')}</div>`+
      (flows.length>1?field('flow','Money movement','text','',options,true):'')+
      field('category','Category','text','',[{label:'Choose a category',value:''},...current.category_options],true)+
      field('once','Just this time','checkbox',false,null,true),async form=>{
        if(context()!==base)throw Error('The financial view changed. Open this group again.');
        const selected=rows.filter(r=>form.getAll('selected').includes(String(r.id)));
        const flow=form.get('flow')|| (flows.length===1?'expense':''), category=form.get('category');
        if(!selected.length||!flow||!category)throw Error('Choose entries, purpose and category before saving.');
        if(category==='uncategorized' && ['expense','income','refund'].includes(flow))throw Error('Choose the category for these purchases or deposits.');
        const body={flow,category,once:form.has('once'),face_punched:false,bullshit_spending:false};
        if(selected.length===1) {
          await api(endpoint('/transactions/'+selected[0].id,space),'PATCH',{...body,version:selected[0].version,learn:false});
        } else {
          await api(endpoint('/transactions/bulk-classify',space),'POST',{...body,transactions:selected.map(({id,version})=>({id,version}))});
        }
      },'Save selected');
  }
  async function handle(name,target) {
    const id=Number(target.dataset.id);
    if (name==='decision-group') {bulk(groups[id]);return;}
    if (name==='decision-edit'||name==='decision-undo') {
      const row=current.decision_inbox[section].find(r=>r.id===id);
      if(!row || current.space.id!==scope)throw Error('Refresh to review the current transaction.');
      if(name==='decision-undo') {
        target.disabled=true;
        try {await api(endpoint('/transactions/'+id+'/undo',scope),'POST',{version:row.version});await load();}
        finally {target.disabled=false;}
      } else if (row.decision_kind==='pair'||(transferRow(row)&&section!=='completed')) {
        await match(scope,id,row.version);
      } else edit(row,true);
      return;
    }
    if(name==='decision-section'){section=target.dataset.section;query='';page=0;}
    if(name==='decision-prev')page--;
    if(name==='decision-next')page++;
    if(name==='decision-reset'){query='';page=0;}
    render();
    document.querySelector('.di-inbox')?.scrollIntoView({block:'start'});
  }
  return {html,handle, search(value){query=value.trim();page=0;render();}};
}
