import './bills-home.css';

const statuses = {due:'Due',paid:'Paid',processing:'Processing',estimated:'Estimate',needs_review:'Check payment',unknown:'Needs review'};
const icons = {giving:'♡',health:'✚',subscriptions:'↻',debt_payment:'▤',housing:'⌂',rent:'⌂',utilities:'⌁',internet:'⌁',insurance:'◇',bills:'▧'};

/** Read-only Home summary; edits and bank evidence use the existing native flows. */
export function createBillsHome({getReport,esc,precise,onEdit,onEvidence,onManage,isCurrent=()=>true}) {
  let dialog=null,snapshot=null,returnFocus=null,nextId=0;
  const valid=()=>snapshot!==null&&snapshot===getReport()&&isCurrent(snapshot);
  const monthLabel=value=>new Intl.DateTimeFormat('en-US',{month:'long',year:'numeric',timeZone:'UTC'}).format(new Date(value+'-01T12:00:00Z'));
  const dateLabel=value=>value?new Intl.DateTimeFormat('en-US',{month:'short',day:'numeric',timeZone:'UTC'}).format(new Date(value+'T12:00:00Z')):null;
  const money=(value,currency=getReport()?.currency)=>{if(!Number.isSafeInteger(value))return 'Amount to confirm';if(!currency||currency==='USD')return precise(value);try{return new Intl.NumberFormat('en-US',{style:'currency',currency}).format(value/100);}catch{return currency+' '+(value/100).toFixed(2);}};
  function close(focus=true){if(!dialog)return;const node=dialog;dialog=null;snapshot=null;if(node.open)node.close();node.remove();if(focus&&returnFocus?.isConnected)returnFocus.focus({preventScroll:true});}
  const pop=()=>close(false);window.addEventListener('popstate',pop);
  const rowHtml=row=>`<button type="button" class="tr-home-bill" data-action="bill-home-row" data-status="${esc(row.status)}" data-reference="${!!row.reference_only}" data-price-review="${!!row.price_review}" data-key="${esc(row.key)}"><span class="tr-home-bill-icon" aria-hidden="true">${icons[row.kind]||icons.bills}</span><span class="tr-home-bill-copy"><strong>${esc(row.name)}</strong><small>${esc(row.due_on?'Due '+dateLabel(row.due_on):row.paid_on?'Paid '+dateLabel(row.paid_on):'Due date to confirm')}${row.carried_over?' · Earlier-month bill':''}</small><span class="tr-home-bill-status tr-home-bill-status-${esc(row.status)}">${esc(row.price_review?'Possible price increase':statuses[row.status]||'Needs review')}${row.card_funded?' · Card funded':''}${row.reference_only?' · Reference only':''}${row.kind==='giving'?' · Within Giving budget':''}</span></span><span class="tr-home-bill-amount">${esc(money(row.amount_cents,row.currency))}<span aria-hidden="true"> ›</span></span></button>`;
  function calendar(report, rows) {
    if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(report.month)) return '';
    const first = new Date(`${report.month}-01T12:00:00Z`);
    const days = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth()+1, 0)).getUTCDate();
    const offset = first.getUTCDay();
    const cells = Array.from({length: Math.ceil((days+offset)/7)*7}, (_,i) => {
      const day = i-offset+1;
      if (day<1 || day>days) return '<td></td>';
      const date = report.month+'-'+String(day).padStart(2,'0');
      const dayBills = rows.filter(row=>row.due_on===date);
      const status = dayBills.some(row=>row.status!=='paid') ? 'upcoming' : 'paid';
      return `<td>${dayBills.length ? `<button type="button" class="tr-bill-day ${status}" data-action="bill-home-date" data-date="${date}" aria-label="${esc(dateLabel(date))}, ${dayBills.length} bill${dayBills.length===1?'':'s'} due">${day}<i aria-hidden="true"></i></button>` : `<span>${day}</span>`}</td>`;
    });
    const weeks = Array.from({length:cells.length/7}, (_,i)=>'<tr>'+cells.slice(i*7,i*7+7).join('')+'</tr>').join('');
    return `<table class="tr-bills-calendar"><caption>${esc(monthLabel(report.month))}</caption><thead><tr>${['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'].map(name=>`<th scope="col" abbr="${name}">${name.slice(0,2)}</th>`).join('')}</tr></thead><tbody>${weeks}</tbody></table>`;
  }
  function render({calendarFirst=true}={}){
    if(dialog&&!valid())close(false);
    const report=getReport();
    if(!report||!isCurrent(report))return '<section class="tr-home-bills" aria-label="Upcoming bills"><h2>Upcoming bills &amp; payments</h2><p class="tr-home-bills-note">Bill details are loading in the background. Your charts are ready to explore.</p></section>';
    const rows=report.rows||[],summary=report.summary||{},month=monthLabel(report.month);
    const active=rows.filter(row=>row.status!=='paid'),paid=rows.filter(row=>row.status==='paid');
    const lastDate = rows.map(row=>row.due_on).filter(Boolean).sort().at(-1);
    const horizon = lastDate && lastDate.slice(0,7)>report.month ? '<p class="pa-bill-period">The list includes bills through '+esc(monthLabel(lastDate.slice(0,7)))+'. Totals cover '+esc(month)+' and any indicated carryover.</p>' : '';
    const choices = [['all','All'],['review','Check'],['due','Due'],['paid','Paid']];
    const filters = calendarFirst && rows.length && report.space_kind === 'household' ?
      '<div class="pa-bill-filters" role="group" aria-label="Filter bills">'+choices.map(([key,label])=>{
        const count = rows.filter(row=>matchesStatus(row.status,key,row.reference_only,row.price_review)).length;
        return `<button type="button" data-action="bill-home-filter" data-status="${key}" aria-pressed="${key==='all'}" ${count?'':'disabled'}>${label} ${count}</button>`;
      }).join('')+'</div>'+horizon : '';
    const amount=(value,fallback)=>Number.isSafeInteger(value)?money(value):fallback;
    const stat=(label,value,note)=>`<div class="tr-home-bill-stat"><span>${esc(label)}</span><strong>${esc(value)}</strong><small>${esc(note)}</small></div>`;
    return `<section class="tr-home-bills" aria-label="Upcoming bills"><div class="tr-home-bills-heading"><div><p>${esc(month)} · Calendar-month obligations</p><h2>Upcoming bills &amp; payments</h2></div>${onManage?'<button type="button" data-action="bill-home-manage">Manage bills</button>':''}</div>${filters}${calendarFirst?calendar(report,rows):''}<div class="tr-home-bill-stats">${stat('Monthly cash total · known bills',amount(summary.known_total_cents,'Amounts need review'),'Partial · recorded obligations only')}${stat('Still due · known',amount(summary.still_due_cents,'None verified'),summary.unknown_amount_count?'Other amounts need review':'Current-month and earlier unpaid bills')}${stat('Processing',amount(summary.processing_cents,'None recorded'),summary.carryover_processing_cents?'Includes '+precise(summary.carryover_processing_cents)+' from earlier months':'Initiated or bank-pending; not yet paid')}${stat('Paid monthly obligations',amount(summary.paid_cents,'No payment linked'),'Includes this month’s bills paid in advance')}</div>${summary.card_funded_cents!=null?`<p class="tr-home-bills-note">${esc(precise(summary.card_funded_cents))} in card-funded bills is listed separately; the card’s cash payment is counted once.</p>`:''}${summary.bank_cash_paid_cents!=null?`<p class="tr-home-bills-note">${esc(precise(summary.bank_cash_paid_cents))} in tracked bill payments actually posted during ${esc(month)}. Paid-in-advance bills are not a second cash payment.</p>`:''}${summary.estimated_cents!=null?`<p class="tr-home-bills-note">${esc(precise(summary.estimated_cents))} in variable estimates is shown separately from the known monthly total.</p>`:''}${summary.payment_review_cents!=null?`<p class="tr-home-bills-note">${esc(precise(summary.payment_review_cents))} of the known total needs a payment-status check; it is not assumed unpaid.</p>`:''}${active.length?`<div class="tr-home-bill-list">${active.slice(0,6).map(rowHtml).join('')}</div>${active.length>6?`<details class="tr-home-bills-more"><summary>All ${active.length} upcoming or unverified bills</summary>${active.slice(6).map(rowHtml).join('')}</details>`:''}`:rows.length?'<p class="tr-home-bills-note">No other verified unpaid bills are listed. Check the partial-total notes for missing information.</p>':`<p class="tr-home-bills-note">No bills have been recorded for ${esc(month)} yet. Review your schedules to establish a monthly total.</p>`}${paid.length?`<details class="tr-home-bills-more"><summary>Paid obligations (${paid.length})</summary>${paid.map(rowHtml).join('')}</details>`:''}<details class="tr-home-bills-more"><summary>Why this total is partial</summary><ul>${(report.coverage?.reasons||[]).map(reason=>`<li>${esc(reason)}</li>`).join('')}</ul><p>Upcoming dates after ${esc(month)} do not increase this month’s total. A bill’s payment date can differ from its billing month.</p></details>${(report.notes||[]).map(note=>`<p class="tr-home-bills-note">${esc(note)}</p>`).join('')}</section>`;
  }
  function open(row,target){
    close(false);snapshot=getReport();returnFocus=target;
    const node=document.createElement('dialog');dialog=node;node.className='tr-bill-explanation';
    const heading='tr-bill-explanation-'+ ++nextId;node.setAttribute('aria-labelledby',heading);
    const priceReview = row.price_review;
    const priceDetail = priceReview ? `<p>A ${esc(money(priceReview.amount_cents,row.currency))} charge posted on ${esc(priceReview.posted_on)} at this merchant. Your fixed bill is ${esc(money(row.amount_cents,row.currency))}. Check the invoice before updating your schedule.</p>` : '';
    node.innerHTML=`<header><h2 id="${heading}">${esc(row.name)}</h2><button type="button" data-bill-close aria-label="Close bill details">×</button></header><p class="tr-bill-explanation-amount">${esc(money(row.amount_cents,row.currency))}</p><p>${esc(row.price_review?'Possible price increase':statuses[row.status]||'Needs review')}${row.estimated?' · Variable estimate':''}</p>${priceDetail}<dl>${[['Obligation month',row.obligation_month?monthLabel(row.obligation_month):'To confirm'],['Service period',row.service_month&&row.service_month!==row.obligation_month?monthLabel(row.service_month):null],['Due date',row.due_on||'Exact due date not recorded'],['Paid on',row.paid_on],['Initiated on',row.initiated_on],['Bank pending on',row.pending_on],['Source',row.source]].filter(([,value])=>value).map(([label,value])=>`<div><dt>${esc(label)}</dt><dd>${esc(value)}</dd></div>`).join('')}</dl>${row.carried_over?'<p>This is an earlier-month obligation. It does not increase the current calendar month’s bill total.</p>':''}${row.reference_only?'<p>This lender requirement is reference only. The reviewed weekly or biweekly cash schedule is counted separately in the monthly cash total.</p>':''}${row.card_funded?'<p>This bill was funded by a credit card. It does not increase the monthly cash total as well as the card payment.</p>':''}${row.kind==='giving'?'<p>This payment sits inside the Giving budget; it is not added on top of that allowance.</p>':''}${row.reasons?.length?`<ul>${row.reasons.map(reason=>`<li>${esc(reason)}</li>`).join('')}</ul>`:''}<footer>${priceReview&&onEvidence?'<button type="button" data-bill-charge>View posted charge</button>':''}${row.status!=='processing'&&row.evidence_ids?.length&&onEvidence?'<button type="button" data-bill-evidence>View recorded payment</button>':''}${row.record_id&&onEdit?'<button type="button" data-bill-edit>Review saved details</button>':''}<button type="button" data-bill-close>Back to bills</button></footer>`;
    node.querySelectorAll('[data-bill-close]').forEach(button=>button.onclick=()=>close());
    const handoff=callback=>{if(!valid()){close(false);return;}close(false);callback(row);};
    node.querySelector('[data-bill-evidence]')?.addEventListener('click',()=>handoff(onEvidence));
    node.querySelector('[data-bill-charge]')?.addEventListener('click',()=>handoff(current=>onEvidence({...current,evidence_ids:[priceReview.transaction_id]})));
    node.querySelector('[data-bill-edit]')?.addEventListener('click',()=>handoff(onEdit));
    node.addEventListener('cancel',event=>{event.preventDefault();close();});node.addEventListener('close',()=>close());
    document.body.append(node);node.showModal();node.querySelector('[data-bill-close]').focus({preventScroll:true});
  }
  function matchesStatus(status,filter,reference,priceReview) {
    if (filter==='all') return true;
    if (filter==='review') return priceReview || ['needs_review','unknown'].includes(status);
    return !reference && status===filter;
  }
  function filterList(target,filter) {
    const section = target.closest('.tr-home-bills');
    if (!section?.querySelector('.pa-bill-filters')) return;
    for (const button of section.querySelectorAll('[data-action="bill-home-filter"]')) {
      button.setAttribute('aria-pressed', String(button.dataset.status===filter));
    }
    for (const row of section.querySelectorAll('[data-action="bill-home-row"]')) {
      row.hidden = !matchesStatus(row.dataset.status,filter,row.dataset.reference==='true',row.dataset.priceReview==='true');
    }
    for (const group of section.querySelectorAll('.tr-home-bill-list,.tr-home-bills-more')) {
      if (!group.querySelector('[data-action="bill-home-row"]')) continue;
      group.hidden = !group.querySelector('[data-action="bill-home-row"]:not([hidden])');
      if (group.tagName==='DETAILS') group.open = filter!=='all' && !group.hidden;
    }
    section.classList.toggle('pa-bills-filtered',filter!=='all');
  }
  async function handleClick(action,target){
    if(action==='bill-home-filter'){filterList(target,target.dataset.status);return true;}
    if(action==='bill-home-manage'){onManage?.();return true;}
    if (action==='bill-home-date') {
      const report=getReport();
      if (!report || !isCurrent(report)) return true;
      filterList(target,'all');
      const matches=(report.rows ?? []).filter(row=>row.due_on===target.dataset.date);
      const row=matches.find(item=>item.status!=='paid') ?? matches[0];
      const next=[...(target.closest('.tr-home-bills')?.querySelectorAll('[data-action="bill-home-row"]') ?? [])].find(node=>node.dataset.key===row?.key);
      if (next) {
        const group=next.closest('details');
        if(group)group.open=true;
        next.scrollIntoView({block:'nearest'});
        next.focus({preventScroll:true});
      }
      return true;
    }
    if(action!=='bill-home-row')return false;
    const report=getReport();if(!report||!isCurrent(report)){close(false);return true;}
    const row=report.rows?.find(row=>row.key===target.dataset.key);if(row)open(row,target);return true;
  }
  return {render,handleClick,destroy(){close(false);window.removeEventListener('popstate',pop);}};
}
