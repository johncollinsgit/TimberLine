<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Annual cash planner · {{ $space->name }}</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f6f7f3;color:#183d34;font:16px/1.5 system-ui,sans-serif}
main{max-width:1140px;margin:auto;padding:clamp(16px,4vw,48px)}a{color:#245942}header{margin:24px 0}
h1{font-size:clamp(32px,5vw,52px);letter-spacing:-.045em;line-height:1.1;margin:12px 0}h2{font-size:21px;margin:0}.cards{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.card,section,details{background:#fff;border:1px solid #d6ddd5;border-radius:12px;padding:18px}.card:first-child{background:#184f40;color:white}.card strong{display:block;font-size:clamp(23px,3vw,34px)}
section,details{margin:16px 0}summary{font-weight:700;cursor:pointer}.controls,footer{display:flex;align-items:center;gap:14px;flex-wrap:wrap}.controls{justify-content:space-between;margin:12px 0}
select,input,button{font:inherit;border:1px solid #81988b;border-radius:6px;padding:6px 9px;background:white;color:inherit}input{width:85px;text-align:right}input::placeholder{color:#446055}button{cursor:pointer}button.primary{background:#19523e;color:white;font-weight:650}
table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}th,td{text-align:right;padding:10px 6px;border-bottom:1px solid #e3e9e2}th:first-child{text-align:left}thead th{font-size:.84rem;color:#51665a}th{font-weight:600}.scroll{overflow-x:auto}.short{color:#9d3529;font-weight:700}.muted,small{color:#4c6356}#status{display:block;margin-top:8px}output{font-weight:600}button:disabled{opacity:.55}
tfoot th,tfoot td,.year-total,#matrix td:last-child{background:#eef4ef;font-weight:700}tfoot th,tfoot td{border-top:2px solid #a8bdad}
#matrix-total td:last-child{background:#184f40;color:white;white-space:nowrap}#matrix-total td:last-child::before{content:"Grand total";display:block;font-size:.75rem}
@media(max-width:680px){.cards{grid-template-columns:1fr 1fr}.card:first-child{grid-column:1/-1}.card,section,details{padding:12px}.category thead{display:none}.category tbody tr,.category tfoot tr{display:grid;grid-template-columns:1fr 1fr;gap:5px;padding:12px 0;border-bottom:1px solid #ccd8cc}.category td,.category th{border:0;text-align:left;padding:2px}.category th{grid-column:1/-1}.category td:before{display:block;content:attr(data-label);font-size:12px;color:#506759}.controls{align-items:flex-start}.card{min-width:0}}
</style></head><body><main>
<nav><a href="{{ route('trajectory.index',['space'=>$space->id,'tab'=>'budget']) }}">← Budget</a> · {{ $space->name }}</nav>
<header><h1>Annual cash planner</h1><p>Plan the next twelve months by spending category.</p></header>
<div class="cards"><div class="card">Cash in the bank<strong id="opening"></strong></div><div class="card">Expected monthly income<strong id="income"></strong></div><div class="card">Expected monthly spending<strong id="spending"></strong></div></div>
@if($history['interest_forecast'])
<p><a href="#debt-activity">Expected interest expense over 12 months</a> <strong>{{ $history['currency'] }} {{ number_format(array_sum($history['interest_forecast'])/100,2) }}</strong>. Gross loan payments can already cover these charges.</p>
@endif
@if($cardYears)
<section id="credit-card-year"><h2>Credit cards this year and last year</h2>
<p>Posted activity on personal cards. Purchases include assets bought on credit. Payments are net of returned payments.</p>
<div class="scroll"><table><thead><tr><th>Period ending</th><th>Put on cards</th><th>Purchase refunds</th><th>Paid to cards</th><th>Interest and fees</th><th>Net debt change*</th></tr></thead><tbody>
@foreach($cardYears as $year => $cardYear)
<tr><th scope="row">{{ $cardYear['through'] }}</th>
@foreach(['charged','refunded','paid','interest_fees','balance_change'] as $metric)
<td>{{ $cardYear['totals'] === null ? '—' : \Illuminate\Support\Number::currency($cardYear['totals'][$metric] / 100, in: $cardYear['currency']) }}</td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
@foreach($cardYears as $year => $cardYear)
<small>{{ $year }} · {{ $cardYear['cards_with_activity'] }} of {{ $cardYear['card_count'] }} cards with posted activity.
@if(($cardYear['totals']['unclassified_debits'] ?? 0) || ($cardYear['totals']['unclassified_credits'] ?? 0))
Other or unclassified activity: {{ \Illuminate\Support\Number::currency($cardYear['totals']['unclassified_debits'] / 100, in: $cardYear['currency']) }} in debits and {{ \Illuminate\Support\Number::currency($cardYear['totals']['unclassified_credits'] / 100, in: $cardYear['currency']) }} in credits.
@endif
</small>
@endforeach
<p><small>*Posted charges less all card credits. A negative amount means recorded debt fell. Missing statement periods can affect the result.</small></p>
<p><a href="{{ route('trajectory.index',['space'=>$space->id,'tab'=>'planning']) }}">See annual personal income and borrowed cash →</a></p>
</section>
@endif
@if($history['categories'])
<section><div class="controls"><h2>Spending by category</h2><label>Show <select id="period"><option value="">Monthly average</option>@foreach($history['months'] as $month)<option value="{{ $month }}">{{ \Carbon\CarbonImmutable::parse($month.'-01')->format('M Y') }}</option>@endforeach</select></label></div>
<p class="muted">Your plan starts with suggested shares. Change a share to see how many dollars it provides. The other suggested shares adjust to fit the remaining income. Clear your entry to restore its suggestion.</p>
<label>Change expected income by <input id="growth" type="number" step=".01" min="-100" max="1000" value="{{ ($draft['growth'] ?? 0)/100 }}" @readonly(!$canEdit)> %</label>
<div class="scroll"><table class="category"><thead><tr><th>Category</th><th>Historical monthly average</th><th>Expected spending</th><th>Income share</th><th>From income</th><th>Surplus / shortfall</th><th>12-month spending</th></tr></thead>
<tbody>@foreach($plan['rows'] as $key => $row)
<tr data-key="{{ $key }}"><th scope="row">{{ $row['label'] }}</th><td data-label="Historical monthly average" data-output="average"></td><td data-label="Expected spending" data-output="expected"></td><td data-label="Income share"><input aria-label="{{ $row['label'] }} share of income" data-share type="number" min="0" max="100" step=".01" placeholder="{{ $row['share']/100 }}" value="{{ isset($draft['shares'][$key]) ? $draft['shares'][$key]/100 : '' }}" @readonly(!$canEdit)> %<br><small data-output="needed"></small></td><td data-label="From income" data-output="funding"></td><td data-label="Surplus / shortfall" data-output="difference"></td><td data-label="12-month spending" data-output="year" class="year-total"></td></tr>
@endforeach</tbody><tfoot><tr><th scope="row">All categories</th><td data-label="Historical monthly average" id="total-average"></td><td data-label="Expected spending" id="total-expected"></td><td data-label="Income share" id="total-share"></td><td data-label="From income" id="total-funding"></td><td data-label="Surplus / shortfall" id="total-difference"></td><td data-label="12-month spending" id="total-year"></td></tr></tfoot></table></div><p><output id="allocation"></output></p>
@if($canEdit)<footer><button id="save">Save plan</button><button id="publish" class="primary">Publish budget</button></footer>@endif<output id="status" role="status"></output></section>
<details><summary>View all 12 months</summary><div class="scroll"><table><thead><tr><th>Month</th><th>Income</th><th>Expected spending</th><th>Category funding</th><th>Closing bank cash</th></tr></thead><tbody id="annual"></tbody><tfoot id="annual-total"></tfoot></table></div></details>
<details><summary>Category forecast for all 12 months</summary>
<label>Show <select id="measure"><option value="spend">Expected spending</option><option value="funded">From income</option><option value="gap">Surplus / shortfall</option></select></label>
<div class="scroll"><table><thead><tr><th>Category</th>@foreach($history['months'] as $month)<th>{{ \Carbon\CarbonImmutable::parse($month.'-01')->format('M y') }}</th>@endforeach<th scope="col">12-month total</th></tr></thead><tbody id="matrix"></tbody><tfoot id="matrix-total"></tfoot></table></div></details>
<details><summary>Suggested funding by account</summary><p>Each category’s planned funding is divided among the accounts used for its spending, in proportion to recorded net purchases. Card amounts are money to set aside for payment.</p><table><thead><tr><th>Account</th><th id="account-period"></th></tr></thead><tbody id="accounts"></tbody></table></details>
@else<section><h2>No spending categories yet</h2><p>Categories appear automatically when posted spending is available in this workspace.</p></section>@endif
@if($history['debt_activity'] || $lenderRows->isNotEmpty())
<section id="debt-activity"><h2>Recorded debt payments and interest</h2>
<p>A draw can fund a payment on another credit line. Compare lender credits with new draws to trace a balance move. Cash and lender columns can show two sides of the same transfer.</p>
@php($debtLabels = \App\Services\Trajectory\DebtActivityService::LABELS + ($history['booked_interest'] ? ['booked' => 'QuickBooks interest expense'] : []))
@php($debtMetrics = array_filter($debtLabels, fn ($label,$key) => collect($history['debt_activity'])->contains(fn ($month) => array_key_exists($key, $month)), ARRAY_FILTER_USE_BOTH))
<div class="scroll"><table><thead><tr><th>Recorded month</th>@foreach($debtMetrics as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
@foreach($history['debt_activity'] as $month => $figures)
<tr><th scope="row">{{ $month }}{{ $month === $history['months'][0] ? ' to date' : '' }}</th>@foreach($debtMetrics as $key => $label)<td>{{ isset($figures[$key]) ? number_format($figures[$key]/100,2) : '—' }}</td>@endforeach</tr>
@endforeach</tbody><tfoot><tr><th scope="row">Prior 12 months · {{ $history['currency'] }}</th>
@foreach($debtMetrics as $key => $label)
@php($recorded = collect($history['debt_activity'])->except($history['months'][0])->pluck($key)->filter(fn ($v) => $v !== null))
<td>{{ $recorded->isEmpty() ? '—' : number_format($recorded->sum()/100,2) }}</td>
@endforeach</tr></tfoot></table></div>
@if($history['booked_interest'])<p>The interest outlook uses QuickBooks accrual expenses for matched months and recorded charges elsewhere. The spending budget funds gross loan payments and separately recorded cash or card interest. Adding the entire interest outlook to those payments could count interest twice.</p>@endif
@if($lenderRows->isNotEmpty())
<h3>Interest reported by card issuers this year</h3><table><thead><tr><th>Account</th><th>Statement through</th><th>Interest charged</th></tr></thead><tbody>
@foreach($lenderRows as $row)<tr><th scope="row">{{ $row['account'] }}</th><td>{{ $row['reported_through'] }}</td><td>{{ number_format($row['interest_charged_cents']/100,2) }}</td></tr>@endforeach
</tbody></table><p>Issuer totals cover January 1 through each statement date and may include charges missing from the transaction feed.</p>@endif
</section>@endif
<p class="muted">@if($history['count'])Estimates use {{ $history['count'] }} historical {{ Str::plural('month',$history['count']) }}. Each forecast month uses the same month last year when available, then the monthly average.@elseif($history['evidence'])The first estimates use activity recorded so far this month.@endif
@if($history['applied']) Applied business budgets supply expected income for {{ count($history['applied']) }} months.@endif
Category spending includes card purchases. Closing bank cash uses expected cash outflows, including card payments. Changing percentages changes the budget available to each category.</p>
<a href="{{ route('trajectory.annual-plan.accounts', $space) }}">Account worksheet</a>
</main><script>
let model = @js($plan), context = @js($context);
const months = @js($history['months']), currency = new Intl.NumberFormat(undefined,{style:'currency',currency:@js($history['currency'])});
const money = value => value == null ? 'Unavailable' : currency.format(value / 100);
const el = id => document.getElementById(id);
const rows = [...document.querySelectorAll('[data-key]')];
const sum = series => Object.values(series).reduce((a,b)=>a+b,0);
const monthly = (series,period) => period ? series[period] : sum(series)/months.length;
function tableRow(body,values){
 const row = body.insertRow();
 values.forEach((value,i)=>{const cell=document.createElement(i?'td':'th');cell.textContent=value;row.appendChild(cell)});
}
function render(){
 el('opening').textContent=money(@js($history['opening']));
 el('income').textContent=money(model.annual/months.length);
 el('spending').textContent=money(model.totalCost/months.length);
 if(!rows.length)return;
 const period=el('period').value;
 let shares=0, historical=0, spending=0, fromIncome=0;
 for(const tr of rows){
   const item=model.rows[tr.dataset.key], expected=monthly(item.spend,period), funding=monthly(item.funded,period);
   shares+=item.share;
   historical+=item.average;
   spending+=expected;
   fromIncome+=funding;
   const values={year:money(sum(item.spend)),average:money(item.average),expected:money(expected),funding:money(funding),difference:money(funding-expected),needed:item.needed===null?'':(item.needed/100).toFixed(2)+'% covers annual spending'};
   for(const out of tr.querySelectorAll('[data-output]'))out.textContent=values[out.dataset.output];
   tr.querySelector('[data-output="difference"]').classList.toggle('short',funding<expected);
   tr.querySelector('input').placeholder=(item.share/100).toFixed(2);
 }
 el('total-average').textContent=money(historical);
 el('total-expected').textContent=money(spending);
 el('total-share').textContent=(shares/100).toFixed(2)+'%';
 el('total-funding').textContent=money(fromIncome);
 el('total-difference').textContent=money(fromIncome-spending);
 el('total-difference').classList.toggle('short',fromIncome<spending);
 el('total-year').textContent=money(model.totalCost);
 el('allocation').textContent=(shares/100).toFixed(2)+'% allocated · '+(shares>10000?'Over allocated by ':'Income left to allocate ')+money(Math.abs(monthly(model.income,period)-monthly(Object.fromEntries(months.map(m=>[m,sum(model.targets[m])])),period)));
 el('annual').replaceChildren();
 for(const month of months)tableRow(el('annual'),[month,money(model.income[month]),money(Object.values(model.rows).reduce((s,r)=>s+r.spend[month],0)),money(sum(model.targets[month])),money(model.closing[month])]);
 el('annual-total').replaceChildren();
 tableRow(el('annual-total'),['Full year',money(model.annual),money(model.totalCost),money(sum(months.map(m=>sum(model.targets[m])))),money(model.closing[months.at(-1)])]);
 el('matrix').replaceChildren();
 const measure=el('measure').value;
 const monthTotals=months.map(()=>0);
 for(const item of Object.values(model.rows)){
   const amounts=months.map(month=>measure==='gap'?item.funded[month]-item.spend[month]:item[measure][month]);
   amounts.forEach((amount,index)=>monthTotals[index]+=amount);
   tableRow(el('matrix'),[item.label,...amounts.map(money),money(sum(amounts))]);
 }
 el('matrix-total').replaceChildren();
 tableRow(el('matrix-total'),['All categories',...monthTotals.map(money),money(sum(monthTotals))]);
 el('accounts').replaceChildren();
 el('account-period').textContent=el('period').selectedOptions[0].text;
 for(const [name,series] of Object.entries(model.accountFunding))tableRow(el('accounts'),[name,money(monthly(series,period))]);
}
render();
for(const control of ['period','measure'])el(control)?.addEventListener('change',render);
let timer, revision=0, dirty=false, writing=false;
async function submit(action){
 const ticket=++revision;
 const controls=[el('growth'),...rows.map(tr=>tr.querySelector('input'))];
 if(controls.some(input=>!input.reportValidity()))return;
 if(action==='publish'&&!confirm('Publish these category amounts to the next twelve monthly budgets?'))return;
 const shares=Object.fromEntries(rows.filter(tr=>tr.querySelector('input').value!=='').map(tr=>[tr.dataset.key,Math.round(tr.querySelector('input').valueAsNumber*100)]));
 if(action!=='preview'){writing=true;controls.forEach(x=>x.disabled=true);el('save').disabled=el('publish').disabled=true;}
 try{
 const response=await fetch(@js(route('trajectory.annual-plan.categories',$space)),{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@js(csrf_token())},body:JSON.stringify({action,context,growth:Math.round(Number(el('growth').value)*100),shares})});
 const data=await response.json();
 if(ticket!==revision)return;
 if(!response.ok)throw Error(data.message||'Could not update this plan.');
 if(action==='preview'){model=data;render();el('status').textContent='Preview updated.';}
 else{context=data.context;dirty=false;location.replace(location.pathname+'?'+action+'=1');}
 }catch(error){if(ticket===revision)el('status').textContent=error.message;}
 finally{if(action!=='preview'){writing=false;controls.forEach(x=>x.disabled=false);el('save').disabled=el('publish').disabled=false;}}
}
function change(){dirty=true;revision++;clearTimeout(timer);timer=setTimeout(()=>submit('preview'),350);}
if(el('save')){
 document.querySelectorAll('[data-share],#growth').forEach(input=>input.addEventListener('input',change));
 for(const action of ['save','publish'])el(action).onclick=()=>{clearTimeout(timer);submit(action)};
 if(location.search==='?publish=1')el('status').textContent='Budget published for the next twelve months.';
 if(location.search==='?save=1')el('status').textContent='Plan saved.';
}
async function refresh(){
 if(document.hidden||dirty||writing)return;
 try{const response=await fetch(location.pathname,{headers:{Accept:'application/json'},cache:'no-store'});if(response.ok&&(await response.json()).context!==context&&!dirty&&!writing)location.reload();}catch{}
}
setInterval(refresh,60000);
</script></body></html>
