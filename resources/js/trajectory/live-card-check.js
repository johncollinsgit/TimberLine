export function createLiveCardCheck({root,api,endpoint,esc,precise,context}) {
  let latest=null, pending=null, sequence=0, error=null;
  const key=ctx=>JSON.stringify(ctx);
  const amount=c=>Number.isSafeInteger(c)?precise(c):'Unavailable';
  const stamp=iso=>iso?new Date(iso).toLocaleString(undefined,{year:'numeric',month:'short',day:'numeric',hour:'numeric',minute:'2-digit'}):'Unavailable';
  function report(result) {
    const groups=result.accounts, cash=groups.filter(a=>a.kind==='cash'), credit=groups.filter(a=>a.kind==='credit');
    const checkedAt=Date.parse(result.checked_at);
    const stale=iso=>!Number.isFinite(Date.parse(iso)) || checkedAt-Date.parse(iso)>2*24*60*60*1000;
    const issues=groups.flatMap(account=>{
      if (account.status!=='Bank checked') return [`${account.name}: ${account.status}`];
      if (stale(account.history_updated) || account.kind==='credit'&&stale(account.balance_as_of)) return [`${account.name}: update date needs review`];
      return [];
    });
    function figure(accounts,metric,label) {
      const known=accounts.filter(a=>Number.isSafeInteger(a[metric]));
      const sum=known.reduce((n,a)=>n+a[metric],0);
      return `<div><small>${label}</small><strong>${known.length?amount(sum):'Unavailable'}</strong><small>${known.length} of ${accounts.length} reported</small></div>`;
    }
    return `<p class="tr-subtle">${esc(result.space)} · Check ran ${esc(stamp(result.checked_at))}</p>${issues.length?`<ul class="tr-live-card-issues">${issues.map(issue=>'<li>'+esc(issue)+'</li>').join('')}</ul>`:''}<div class="tr-live-card-figures">${figure(credit,'balance_cents','Card balances')}${figure(cash,'payment_cents','Payments from cash')}${credit.length?figure(credit,'payment_cents','Payments received by cards'):''}</div>
      <p class="tr-subtle">Payments · ${esc(result.from)} to ${esc(result.through)}</p>
      <details><summary>Account evidence</summary><p class="tr-subtle">A payment can appear on both sides. Each column counts its own side once. Only posted payments identified by the provider or matched to a reviewed bank entry count.</p>${groups.map(a=>`<p><strong>${esc(a.name)}</strong> · ${esc(a.status)}<br>${a.kind==='credit'?'Balance '+amount(a.balance_cents)+(a.balance_as_of?' · Balance updated '+esc(stamp(a.balance_as_of)):' · Balance date unavailable')+'<br>':''}Payments ${amount(a.payment_cents)}${a.count!=null?' · '+a.count+' posted':''} · Last bank activity update ${esc(stamp(a.history_updated))}</p>`).join('')||'<p>No cash or credit accounts in this view.</p>'}</details>`;
  }
  function updatePanel() {
    const current=root.querySelector('.tr-live-cards');
    if(!current)return;
    const focus=current.contains(root.ownerDocument.activeElement);
    current.outerHTML=html(false);
    if(focus)root.querySelector('[data-action="card-check"]:not([disabled])')?.focus({preventScroll:true});
  }
  async function check(force=false) {
    const ctx=context(), k=key(ctx);
    if(!ctx.spaces.length||pending===k||(!force && latest?.key===k && Date.now()-latest.time<300000))return;
    const seq=++sequence;pending=k;error=null;
    updatePanel();
    try {
      const params=new URLSearchParams({from:ctx.from,through:ctx.through});
      if(ctx.account)params.set('account_id',ctx.account);
      const reports=await Promise.all(ctx.spaces.map(async s=>({...await api(endpoint('/card-check?'+params,s.id)),space:s.name})));
      if(seq===sequence&&key(context())===k)latest={key:k,reports,time:Date.now()};
    } catch(e) {if(seq===sequence&&key(context())===k){error={key:k,message:e.message};latest=null;}}
    finally {if(seq===sequence){pending=null;if(key(context())===k)updatePanel();}}
  }
  function html(auto=false) {
    const ctx=context(), k=key(ctx);
    if(!ctx.from||!ctx.through||ctx.from>ctx.through)return '';
    if(auto&&pending!==k&&error?.key!==k&&(!latest||latest.key!==k||Date.now()-latest.time>=300000))queueMicrotask(()=>void check());
    const reports=latest?.key===k?latest.reports:null;
    return `<section class="tr-panel tr-live-cards"><header class="tr-panel-head"><h2>Live card check</h2><button type="button" data-action="card-check" ${pending===k?'disabled':''}>${pending===k?'Checking…':reports?'Check again':'Check with bank'}</button></header>${reports?reports.map(report).join(''):error?.key===k?`<p role="status">${esc(error.message)}</p>`:'<p class="tr-subtle">Check current card balances and posted payments with your connected banks.</p>'}</section>`;
  }
  return {check,html};
}
