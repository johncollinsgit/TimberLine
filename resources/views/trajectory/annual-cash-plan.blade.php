<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Annual cash planner · {{ $space->name }}</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f6f8f4;color:#163a34;font:16px/1.45 system-ui,sans-serif}main{max-width:1500px;margin:auto;padding:clamp(16px,3vw,44px)}header,section{margin-bottom:24px}a{color:#17654e}h1{font-size:clamp(30px,5vw,52px);line-height:1.1;margin:.4em 0}h2{font-size:21px;margin:0}p{max-width:85ch}nav,.actions{display:flex;flex-wrap:wrap;gap:12px;align-items:center}select,button,input{font:inherit}button,select{padding:8px 12px;border:1px solid #759388;border-radius:6px;background:white;color:inherit}button{cursor:pointer}button.primary{background:#175640;color:white}button:disabled{opacity:.55}section{background:white;border:1px solid #cddbd5;border-radius:10px;padding:16px}.scroll{overflow-x:auto}table{border-collapse:separate;border-spacing:0;font-size:14px;font-variant-numeric:tabular-nums}th,td{text-align:right;border-bottom:1px solid #dce5de;padding:7px;min-width:114px}th:first-child{position:sticky;left:0;background:white;text-align:left;min-width:150px;max-width:210px;z-index:1}thead th,tfoot th,tfoot td{background:#eef4ef}input{width:98px;text-align:right;border:1px solid #9fb4aa;border-radius:4px;padding:4px}.gap{color:#9c3324;font-weight:700}input.edited{background:#fff3ce}small{color:#4d625a}output{display:block;margin:10px 0;font-weight:600}.scroll:focus{outline:2px solid #175640}[hidden]{display:none!important}
</style></head><body><main>
<header><nav><a href="{{ route('trajectory.index',['space'=>$space->id,'tab'=>'budget']) }}">← Budget</a><strong>{{ $space->name }}</strong></nav>
<h1>Annual cash planner</h1><p>{{ $sheet['months'][0] }} through {{ end($sheet['months']) }} · {{ $sheet['currency'] }}. Starts with each account’s latest synced balance. The window moves forward on the first of each month.</p></header>
<div class="actions"><label>Show <select id="mode"><option value="expected">Expected income and spending</option><option value="history">Same month last year</option><option value="budget">Recommended spending budget</option><option value="gap">Category shortfalls</option></select></label>
@if($canEdit)<button id="zero">Set blank estimates to zero</button><button id="save">Save adjustments and recalculate</button><button id="publish" class="primary">Publish 12-month budget</button>@endif</div>
<p id="guide">Edit a monthly estimate or clear it to use history. Yellow cells are saved adjustments. The current month deducts reviewed activity already recorded.</p>
<output id="status" role="status"></output>
@if($sheet['excluded_currency'])<p>Accounts in another currency are excluded. Publication requires a single planning currency.</p>@endif
@php($format = fn ($n) => $n === null ? '—' : number_format($n/100,2))
@if($sheet['accounts'])
<section><h2>Across your cash accounts</h2><div class="scroll" tabindex="0"><table><thead><tr><th>Monthly projection</th>@foreach($sheet['months'] as $month)<th>{{ $month }}</th>@endforeach</tr></thead><tbody>
@foreach(['income'=>'Expected income','costs'=>'Expected outflows','closing'=>'Closing cash','gap'=>'Unfunded costs'] as $key=>$label)<tr><th scope="row">{{ $label }}</th>@foreach($sheet['summary'][$key] as $amount)<td @class(['gap'=>($key==='gap' && $amount>0)||($key==='closing' && $amount<0)])>{{ $format($amount) }}</td>@endforeach</tr>@endforeach
</tbody></table></div></section>
@endif
@forelse($sheet['accounts'] as $account)
<section><h2>{{ $account['name'] }} · {{ $format($account['balance']) }} {{ $sheet['currency'] }}</h2>
<small>Balance observed {{ $account['observed'] ?? 'date unavailable' }}. * Partial historical coverage. Blank estimates need review.</small>
<div class="scroll" tabindex="0" aria-label="{{ $account['name'] }} monthly worksheet"><table><thead><tr><th>Category</th>@foreach($sheet['months'] as $month)<th>{{ $month }}{{ $account['partial'][$month] ? '*' : '' }}</th>@endforeach</tr></thead>
<tbody>@foreach($account['rows'] as $key => $cells)
@php($label = match ($key) {'income'=>'Expected income','movement'=>'Other net cash movement',default=>ucfirst(str_replace('_',' ',substr($key,5)))})
<tr data-cost="{{ str_starts_with($key,'cost/') ? '1' : '0' }}"><th scope="row">{{ $label }}</th>@foreach($cells as $month => $cell)<td>
<input data-mode="expected" type="number" step=".01" aria-label="{{ $account['name'].' '.$label.' '.$month }}" data-month="{{ $month }}" data-field="{{ $account['id'].'|'.$key }}" value="{{ $cell['expected'] === null ? '' : number_format($cell['expected']/100,2,'.','') }}" @class(['edited'=>$cell['edited']]) @readonly(!$canEdit)>
@foreach(['history','budget','gap'] as $mode)<span hidden data-mode="{{ $mode }}" @class(['gap'=>$mode==='gap' && ($cell['gap']??0)>0])>{{ $format($cell[$mode] ?? null) }}</span>@endforeach
</td>@endforeach</tr>@endforeach</tbody><tfoot><tr><th>Projected closing cash</th>@foreach($account['closing'] as $n)<td @class(['gap'=>$n!==null && $n<0])>{{ $format($n) }}</td>@endforeach</tr></tfoot></table></div></section>
@empty<p>Connect a cash account or add its balance in Accounts to start planning.</p>@endforelse
<details><summary>How the budget is calculated</summary><p>Estimates use reviewed, posted bank activity from the same month last year. Card and loan payments appear when cash leaves the bank. Other net cash movement includes transfers and other receipts or withdrawals. Positive amounts add cash. Review one-time transfers before publishing.</p>
<p>Each account funds its own costs. When cash falls short, its recommended budget divides available cash among its remaining costs in proportion to their size. A category’s shortfall is the portion it cannot fund. Negative closing balances show the cumulative cash needed to meet the full forecast. Publishing puts the reviewed cash budget on each month’s Budget page.</p></details>
</main><script>
const mode=document.querySelector('#mode'), statusLine=document.querySelector('#status'), changes=new Map();
const guides={expected:'Edit a monthly estimate or clear it to use history. Yellow cells are saved adjustments. The current month deducts reviewed activity already recorded.',history:'Reviewed activity for the same calendar month one year earlier.',budget:'Spending the account can fund, including spending already recorded this month.',gap:'Expected spending above the recommended budget. Amounts in red need more funding or lower spending.'};
mode.onchange=()=>{document.querySelector('#guide').textContent=guides[mode.value];document.querySelectorAll('[data-mode]').forEach(el=>el.hidden=el.dataset.mode!==mode.value);document.querySelectorAll('[data-cost="0"]').forEach(el=>el.hidden=['budget','gap'].includes(mode.value))};
const publish=document.querySelector('#publish'),save=document.querySelector('#save');
document.querySelectorAll('input[data-field]').forEach(input=>input.addEventListener('input',()=>{changes.set(input.dataset.month+'|'+input.dataset.field,input);publish.disabled=true;statusLine.textContent='Unsaved changes. Save to update the projections.'}));
async function submit(action){
 const inputs=[...changes.values()];if(inputs.some(el=>!el.reportValidity()))return;
 if(action==='publish'&&!window.confirm('Publish these recommended cash budgets for all 12 months? This replaces the previously published annual cash plan for these months.'))return;
 save.disabled=publish.disabled=true;
 try{const res=await fetch(location.pathname,{method:'POST',headers:{'X-CSRF-TOKEN':@js(csrf_token()),'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify({version:@js($version),context:@js($context),action,changes:inputs.map(el=>({month:el.dataset.month,field:el.dataset.field,value:el.value===''?null:Math.round(Number(el.value)*100)}))})});
 if(!res.ok)throw new Error((await res.json()).message || 'Could not save the plan.');
 location.replace(location.pathname+(action==='publish'?'?published=1':'?saved=1'));
 }catch(error){statusLine.textContent=error.message;save.disabled=false;publish.disabled=changes.size>0}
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
 if(refreshing||document.hidden||changes.size||document.activeElement.matches('input,select')||(save&&save.disabled))return;
 refreshing=true;
 try{const response=await fetch(location.pathname,{headers:{Accept:'application/json'},cache:'no-store'});
 if(!response.ok)throw new Error();
 const latest=await response.json();
 if(!changes.size&&(latest.context!==@js($context)||latest.version!==@js($version)))location.reload();
 }catch{statusLine.textContent='Could not check for newer bank data. Showing the last loaded figures.'}
 finally{refreshing=false}
}
setInterval(refresh,60000);document.addEventListener('visibilitychange',refresh);
</script></body></html>
