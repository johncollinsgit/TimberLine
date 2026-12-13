<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Annual cash planner · {{ $space->name }}</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f6f8f4;color:#163a34;font:16px/1.45 system-ui,sans-serif}main{max-width:1500px;margin:auto;padding:clamp(16px,3vw,44px)}header,section{margin-bottom:24px}a{color:#17654e}h1{font-size:clamp(30px,5vw,52px);line-height:1.1;margin:.4em 0}h2{font-size:21px;margin:0}p{max-width:85ch}nav,.actions{display:flex;flex-wrap:wrap;gap:12px;align-items:center}select,button,input{font:inherit}button,select{padding:8px 12px;border:1px solid #759388;border-radius:6px;background:white;color:inherit}button{cursor:pointer}button.primary{background:#175640;color:white}button:disabled{opacity:.55}section{background:white;border:1px solid #cddbd5;border-radius:10px;padding:16px}.scroll{overflow-x:auto}table{border-collapse:separate;border-spacing:0;font-size:14px;font-variant-numeric:tabular-nums}th,td{text-align:right;border-bottom:1px solid #dce5de;padding:7px;min-width:114px}th:first-child{position:sticky;left:0;background:white;text-align:left;min-width:150px;max-width:210px;z-index:1}thead th,tfoot th,tfoot td{background:#eef4ef}input{width:98px;text-align:right;border:1px solid #9fb4aa;border-radius:4px;padding:4px}.gap{color:#9c3324;font-weight:700}input.edited{background:#fff3ce}small{color:#4d625a}output{display:block;margin:10px 0;font-weight:600}.scroll:focus{outline:2px solid #175640}[hidden]{display:none!important}
main{max-width:1600px}.overview{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:20px 0}.metric{padding:18px;border:1px solid #cbdbd2;border-radius:12px;background:#fff}.metric:first-child{background:#194e42;color:#fff}.metric strong,.metric span{display:block}.metric strong{font-size:clamp(20px,2.2vw,34px);letter-spacing:-.035em;margin:.24em 0}.metric span{font-size:14px}.metric a{color:inherit}.metric.short{background:#fff2e8;border-color:#e8c7ad}.toolbar{display:flex;gap:12px;align-items:end;flex-wrap:wrap;margin:14px 0}.toolbar label{display:grid;gap:3px;font-size:14px;font-weight:600}.account-title{display:flex;justify-content:space-between;align-items:center;gap:12px}.amount{font-variant-numeric:tabular-nums}.sheet-table{width:100%}input:focus,select:focus,button:focus-visible,a:focus-visible{outline:3px solid #3a8a74;outline-offset:2px}h2{margin:0 0 8px}.scenario{border-top:4px solid #27634e}.jump{display:flex;gap:18px;flex-wrap:wrap}button.primary{font-weight:700}.scroll table{width:100%}.scenario th{font-size:13px}.scope-title{margin-top:28px}.controls{padding:12px 0}.month-note{font-size:14px;color:#50675c}.alloc-sum{display:inline-block;margin:8px 0;color:#315647}
@media(max-width:740px){main{padding:16px 12px}.overview{grid-template-columns:1fr 1fr;gap:8px}.metric{padding:12px}.metric:first-child{grid-column:1/-1}.metric:first-child strong{font-size:30px}.toolbar>*{flex:1}.toolbar select{width:100%;min-width:0}.scenario table,.scenario tbody,.scenario tr{display:block}.scenario thead{display:none}.scenario tr{border:1px solid #d6dfda;border-radius:8px;padding:9px;margin:8px 0}.scenario tr th,.scenario tr td{position:static;min-width:0;max-width:none;padding:4px}.scenario tr th{display:block;background:transparent}.scenario tr td{display:flex;align-items:center;justify-content:space-between;border:0}.scenario td::before{content:attr(data-label);font-size:13px;color:#506459}.scenario td input{margin-left:auto}.account-title{display:block}.actions{gap:8px}.sheet-table th:first-child{min-width:140px}.overview a{font-size:14px}}
</style></head><body><main>
<header><nav><a href="{{ route('trajectory.index',['space'=>$space->id,'tab'=>'budget']) }}">← Budget</a><strong>{{ $space->name }}</strong></nav>
<h1>Annual cash planner</h1><p>{{ $sheet['months'][0] }} through {{ end($sheet['months']) }} · {{ $sheet['currency'] }}. Rolling 12 months, updated from synced bank balances.</p></header>
@php($recommendations=$sheet['recommendation'])
@php($unknown=collect($recommendations)->contains(fn($r)=>$r['incomplete']))
@php($noIncome=collect($recommendations)->contains(fn($r)=>$r['no_receipts']))
@php($requiredTotal=array_sum(array_column($recommendations,'required')))
@php($scenario=$sheet['scenario'])
@php($money=fn ($n)=>$n===null?'—':($sheet['currency']==='USD'?'$':$sheet['currency'].' ').number_format($n/100,2))
@php($monthLabel=fn($m)=>\Carbon\CarbonImmutable::parse($m.'-01')->format('M Y'))
@if($sheet['accounts'])
@php($balances=collect($sheet['accounts'])->pluck('balance'))
@php($firstAtRisk=collect($sheet['accounts'])->filter(fn($a)=>$recommendations[$a['id']]['first_gap']!==null)->sortBy(fn($a)=>$recommendations[$a['id']]['first_gap'])->first())
@php($lastMonth=$sheet['months'][11])
<div class="overview" data-preview>
<div class="metric"><span>In the bank now</span><strong class="amount">{{ $money($balances->containsStrict(null)?null:$balances->sum()) }}</strong><span>{{ count($sheet['accounts']) }} cash accounts in {{ $sheet['currency'] }}</span></div>
<div class="metric {{ $firstAtRisk ? 'short' : '' }}"><span>First projected shortfall</span>
@if($firstAtRisk)
@php($riskMonth=$recommendations[$firstAtRisk['id']]['first_gap'])
<strong>{{ $monthLabel($riskMonth) }}</strong><a href="#worksheet" data-gap-account="{{ $firstAtRisk['id'] }}" data-gap-month="{{ $riskMonth }}">{{ $firstAtRisk['name'] }} · {{ $money(-$firstAtRisk['closing'][$riskMonth]) }} short →</a>
@else<strong>{{ $unknown ? 'Needs inputs' : 'Covered' }}</strong><span>{{ $unknown ? 'Review the blank estimates below.' : 'Every account stays above or at zero.' }}</span>@endif</div>
<div class="metric"><span>Projected cash in {{ $monthLabel($lastMonth) }}</span><strong class="amount">{{ $money($sheet['summary']['closing'][$lastMonth]) }}</strong><span>After expected spending</span></div>
</div>
<nav class="jump"><a href="#allocation">Adjust percentages</a><a href="#worksheet">Monthly worksheet</a></nav>
<section class="scenario scope-title" id="allocation"><h2>Income and account shares</h2>
<p><label>Change future income by <input id="growth" type="number" min="-100" max="1000" step=".01" value="{{ $scenario['growth']/100 }}" @readonly(!$canEdit)> %</label></p>
<p><label><input style="width:auto" id="split" type="checkbox" @checked($scenario['split']) @disabled(!$canEdit)> Allocate incoming cash by the percentages below</label></p>
<small>With allocation on, these shares replace projected bank transfers. Any unassigned income stays in the account that receives it. The income change applies only to expected receipts still to come.</small>
<div class="scroll"><table><thead><tr><th>Account</th><th>Your share</th><th>Suggested minimum</th><th>Month setting minimum</th><th>First shortfall</th><th>Largest shortfall</th><th>Change at 12 months¹</th></tr></thead><tbody>
@foreach($sheet['accounts'] as $a)
@php($r=$recommendations[$a['id']])
<tr><th>{{ $a['name'] }}</th><td><input type="number" aria-label="{{ $a['name'] }} allocation percent" data-share="{{ $a['id'] }}" data-required="{{ $r['required'] }}" min="0" max="100" step=".01" value="{{ ($scenario['shares'][$a['id']]??0)/100 }}" @readonly(!$canEdit)>%</td>
<td data-preview>{{ $r['incomplete'] ? 'Needs inputs' : ($r['no_receipts'] ? 'Cash needed first' : number_format($r['required']/100,2).'%') }}</td>
<td data-preview>{{ $r['binding'] ?? '—' }}</td><td data-preview>{{ $r['first_gap'] ?? ($r['incomplete'] ? 'Unknown' : 'Covered') }}</td><td data-preview>{{ $r['cash']===null ? '—' : number_format($r['peak_gap']/100,2) }}</td><td data-preview>{{ end($a['delta'])===null ? '—' : number_format(end($a['delta'])/100,2) }}</td></tr>
@endforeach</tbody></table></div>
<p>The suggested share uses each account’s opening cash and the tightest month in the next year. It aims to pay expected costs while keeping month-end cash at or above zero. You can set a higher share to build reserves.</p>
<div id="guidance">@if($unknown)<strong>Complete the blank estimates to calculate all suggested percentages.</strong>
@elseif($noIncome)<strong>At least one account needs cash before the first projected receipt.</strong>
@elseif($requiredTotal>10000)<strong class="gap">Covering every month would require {{ number_format($requiredTotal/100,2) }}% of income. A fixed split cannot cover the full plan.</strong>
@else<strong>Suggested shares use {{ number_format($requiredTotal/100,2) }}% of expected income.</strong>
@if($canEdit)<button id="suggest">Use suggested shares</button>@endif
@endif</div>
<p><small>¹ Compared with your monthly estimates at 0% income change and historical transfers.</small></p>
</section>@endif
<h2 id="worksheet" class="scope-title">Monthly worksheet</h2>
<div class="toolbar"><label>Account <select id="account-filter"><option value="">All accounts</option>@foreach($sheet['accounts'] as $a)<option value="{{ $a['id'] }}">{{ $a['name'] }}</option>@endforeach</select></label>
<label>Period <select id="month-filter"><option value="">Full year</option>@foreach($sheet['months'] as $month)<option value="{{ $month }}">{{ $monthLabel($month) }}</option>@endforeach</select></label>
<label>Show <select id="mode"><option value="expected">Expected income and spending</option><option value="history">Same month last year</option><option value="budget">Recommended spending budget</option><option value="gap">Category shortfalls</option></select></label></div>
<div class="actions controls">@if($canEdit)<button id="zero">Set blank estimates to zero</button><button id="save">Save adjustments and recalculate</button><button id="publish" class="primary">Publish 12-month budget</button>@endif</div>
<p id="guide">Edit a monthly estimate or clear it to use history. Yellow cells are saved adjustments. The current month deducts reviewed activity already recorded.</p>
<output id="status" role="status"></output>
@if($sheet['excluded_currency'])<p>Accounts in another currency are excluded. Publication requires a single planning currency.</p>@endif
@php($format = fn ($n) => $n === null ? '—' : number_format($n/100,2))
@if($sheet['accounts'])
<section data-preview><h2>Across your cash accounts</h2><div class="scroll" tabindex="0"><table class="sheet-table"><thead><tr><th>Monthly projection</th>@foreach($sheet['months'] as $month)<th>{{ $monthLabel($month) }}</th>@endforeach</tr></thead><tbody>
@foreach(['income'=>'Expected income','costs'=>'Expected outflows','closing'=>'Closing cash','gap'=>'Unfunded costs'] as $key=>$label)<tr><th scope="row">{{ $label }}</th>@foreach($sheet['summary'][$key] as $amount)<td @class(['gap'=>($key==='gap' && $amount>0)||($key==='closing' && $amount<0)])>{{ $format($amount) }}</td>@endforeach</tr>@endforeach
</tbody></table></div></section>
@endif
@forelse($sheet['accounts'] as $account)
<section data-account="{{ $account['id'] }}"><h2>{{ $account['name'] }} · {{ $format($account['balance']) }} {{ $sheet['currency'] }}</h2>
<small>Balance observed {{ $account['observed'] ?? 'date unavailable' }}. * Partial historical coverage. Blank estimates need review.</small>
<div class="scroll" tabindex="0" aria-label="{{ $account['name'] }} monthly worksheet"><table class="sheet-table"><thead><tr><th>Category</th>@foreach($sheet['months'] as $month)<th>{{ $monthLabel($month) }}{{ $account['partial'][$month] ? '*' : '' }}</th>@endforeach</tr></thead>
<tbody>@foreach($account['rows'] as $key => $cells)
@php($label = match ($key) {'income'=>'Base income estimate','movement'=>'Other net cash movement','transfer'=>'Historical transfer plan',default=>ucfirst(str_replace('_',' ',substr($key,5)))})
<tr data-cost="{{ str_starts_with($key,'cost/') ? '1' : '0' }}"><th scope="row">{{ $label }}</th>@foreach($cells as $month => $cell)<td>
<input data-mode="expected" type="number" step=".01" aria-label="{{ $account['name'].' '.$label.' '.$month }}" data-month="{{ $month }}" data-field="{{ $account['id'].'|'.$key }}" value="{{ $cell['expected'] === null ? '' : number_format($cell['expected']/100,2,'.','') }}" @class(['edited'=>$cell['edited']]) @readonly(!$canEdit)>
@foreach(['history','budget','gap'] as $mode)<span data-preview hidden data-mode="{{ $mode }}" @class(['gap'=>$mode==='gap' && ($cell['gap']??0)>0])>{{ $format($cell[$mode] ?? null) }}</span>@endforeach
</td>@endforeach</tr>@endforeach</tbody><tfoot data-preview><tr><th>From future income</th>@foreach($account['funding'] as $n)<td>{{ $format($n) }}</td>@endforeach</tr><tr><th>Projected closing cash</th>@foreach($account['closing'] as $n)<td @class(['gap'=>$n!==null && $n<0])>{{ $format($n) }}</td>@endforeach</tr><tr><th>Change from base plan</th>@foreach($account['delta'] as $n)<td>{{ $format($n) }}</td>@endforeach</tr></tfoot></table></div></section>
@empty<p>Connect a cash account or add its balance in Accounts to start planning.</p>@endforelse
<details><summary>How the budget is calculated</summary><p>Estimates use reviewed, posted bank activity from the same month last year. Card and loan payments appear when cash leaves the bank. Other net cash movement includes transfers and other receipts or withdrawals. Positive amounts add cash. Review one-time transfers before publishing.</p>
<p>Each account funds its own costs. When cash falls short, its recommended budget divides available cash among its remaining costs in proportion to their size. A category’s shortfall is the portion it cannot fund. Negative closing balances show the cumulative cash needed to meet the full forecast. Publishing puts the reviewed cash budget on each month’s Budget page.</p></details>
</main><script>
const mode=document.querySelector('#mode'), statusLine=document.querySelector('#status'), changes=new Map();
const guides={expected:'Edit a monthly estimate or clear it to use history. Yellow cells are saved adjustments. The current month deducts reviewed activity already recorded.',history:'Reviewed activity for the same calendar month one year earlier.',budget:'Spending the account can fund, including spending already recorded this month.',gap:'Expected spending above the recommended budget. Amounts in red need more funding or lower spending.'};
mode.onchange=()=>{document.querySelector('#guide').textContent=guides[mode.value];document.querySelectorAll('[data-mode]').forEach(el=>el.hidden=el.dataset.mode!==mode.value);document.querySelectorAll('[data-cost="0"]').forEach(el=>el.hidden=['budget','gap'].includes(mode.value))};
const monthFilter=document.querySelector('#month-filter');
const accountFilter=document.querySelector('#account-filter');
function filterWorksheet(){
 const monthColumn=monthFilter.selectedIndex;
 document.querySelectorAll('.sheet-table tr').forEach(row=>{
   Array.from(row.cells).forEach((cell,i)=>cell.hidden=monthColumn>0 && i>0 && i!==monthColumn);
 });
 document.querySelectorAll('[data-account]').forEach(section=>{
   section.hidden=!!accountFilter.value && section.dataset.account!==accountFilter.value;
 });
}
if(matchMedia('(max-width:740px)').matches)monthFilter.selectedIndex=1;
monthFilter.onchange=accountFilter.onchange=filterWorksheet;
document.addEventListener('click',event=>{
 const link=event.target.closest('[data-gap-account]');
 if(!link)return;
 monthFilter.value=link.dataset.gapMonth;
 accountFilter.value=link.dataset.gapAccount;
 mode.value='gap';mode.onchange();filterWorksheet();
});
function labelShareTable(){
 const headings=[...document.querySelectorAll('.scenario thead th')];
 document.querySelectorAll('.scenario tbody td').forEach(cell=>cell.dataset.label=headings[cell.cellIndex].textContent);
}
labelShareTable();filterWorksheet();
const publish=document.querySelector('#publish'),save=document.querySelector('#save');
let dirty=false,revision=0,timer;
const shareInputs=[...document.querySelectorAll('[data-share]')];
function change(){
 dirty=true;publish.disabled=true;revision++;clearTimeout(timer);
 statusLine.textContent='Updating your projection…';timer=setTimeout(()=>submit('preview'),650)
}
if(save){
 document.querySelectorAll('input[data-field]').forEach(input=>input.addEventListener('input',()=>{changes.set(input.dataset.month+'|'+input.dataset.field,input);change()}));
 document.querySelector('#growth')?.addEventListener('input',change);
 document.querySelector('#split')?.addEventListener('change',change);
 shareInputs.forEach(el=>el.addEventListener('input',()=>{document.querySelector('#split').checked=true;change()}));
 document.addEventListener('click',e=>{if(e.target.id==='suggest'){
   shareInputs.forEach(el=>el.value=Number(el.dataset.required)/100);
   document.querySelector('#split').checked=true;change();
 }})
}
async function submit(action){
 const inputs=[...changes.values()],ticket=revision;
 const growth=document.querySelector('#growth'),split=document.querySelector('#split');
 const controls=[...inputs,...shareInputs,...(growth?[growth]:[])];
 if(controls.some(el=>!el.checkValidity())){statusLine.textContent='Review the highlighted amount or percentage.';return}
 const shares=Object.fromEntries(shareInputs.filter(el=>Number(el.value)>0).map(el=>[el.dataset.share,Math.round(Number(el.value)*100)]));
 if(Object.values(shares).reduce((a,b)=>a+b,0)>10000){statusLine.textContent='Shares exceed 100%. Reduce one or more accounts to see the projection.';return}
 const scenario={growth:Math.round(Number(growth?.value||0)*100),split:!!split?.checked,shares};
 if(action!=='preview'){clearTimeout(timer);revision++}
 if(action==='publish'&&!window.confirm('Publish these recommended cash budgets for all 12 months? This replaces the previously published annual cash plan for these months.'))return;
 if(action!=='preview')save.disabled=publish.disabled=true;
 try{const res=await fetch(location.pathname,{method:'POST',headers:{'X-CSRF-TOKEN':@js(csrf_token()),'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify({version:@js($version),context:@js($context),action,scenario,changes:inputs.map(el=>({month:el.dataset.month,field:el.dataset.field,value:el.value===''?null:Math.round(Number(el.value)*100)}))})});
 if(!res.ok)throw new Error((await res.json()).message || 'Could not save the plan.');
 if(action==='preview'){
   const next=new DOMParser().parseFromString(await res.text(),'text/html');
   if(ticket!==revision)return;
   const incoming=[...next.querySelectorAll('[data-preview]')];
   const current=[...document.querySelectorAll('[data-preview]')];
   if(current.length!==incoming.length)throw new Error('The account list changed. Reload the planner.');
   current.forEach((el,i)=>el.replaceWith(incoming[i]));
   const guidance=document.querySelector('#guidance');
   if(guidance)guidance.replaceWith(next.querySelector('#guidance'));
   shareInputs.forEach((el,i)=>el.dataset.required=next.querySelectorAll('[data-share]')[i].dataset.required);
   mode.onchange();labelShareTable();filterWorksheet();statusLine.textContent='Preview updated. Save to keep these assumptions.';return
 }
 location.replace(location.pathname+(action==='publish'?'?published=1':'?saved=1'));
 }catch(error){if(action==='preview' && ticket!==revision)return;statusLine.textContent=error.message;save.disabled=false;publish.disabled=dirty}
}
if(save){save.onclick=()=>submit('save');publish.onclick=()=>submit('publish')}
if(save)document.querySelector('#zero').onclick=()=>{
 const blank=[...document.querySelectorAll('input[data-field]')].filter(el=>el.value==='');
 if(!blank.length||!confirm('Use zero as your estimate for '+blank.length+' blank cells? Review and save the adjustments to recalculate.'))return;
 blank.forEach(el=>{el.value='0';el.dispatchEvent(new Event('input'))});
 mode.value='expected';mode.onchange()
};
if(location.search==='?published=1')statusLine.textContent='Published to Budget for the displayed months.';
if(location.search==='?saved=1')statusLine.textContent='Adjustments saved and projections recalculated.';
const viewKey='annual-plan-view:'+location.pathname;
if([...mode.options].some(option=>option.value===sessionStorage.getItem(viewKey)))mode.value=sessionStorage.getItem(viewKey);
mode.onchange();mode.addEventListener('change',()=>sessionStorage.setItem(viewKey,mode.value));
let refreshing=false;
async function refresh(){
 if(refreshing||document.hidden||dirty||document.activeElement.matches('input,select')||(save&&save.disabled))return;
 refreshing=true;
 try{const response=await fetch(location.pathname,{headers:{Accept:'application/json'},cache:'no-store'});
 if(!response.ok)throw new Error();
 const latest=await response.json();
 if(!dirty&&(latest.context!==@js($context)||latest.version!==@js($version)))location.reload();
 }catch{statusLine.textContent='Could not check for newer bank data. Showing the last loaded figures.'}
 finally{refreshing=false}
}
setInterval(refresh,60000);document.addEventListener('visibilitychange',refresh);
</script></body></html>
