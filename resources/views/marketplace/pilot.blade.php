@extends('marketplace.management-layout',['consoleRole'=>'operator','consoleContext'=>'Everbranch','consoleTitle'=>'Rates & program settings','consoleTab'=>'hq','consoleBase'=>route('marketplace.operator.index')])
@section('title','Rates & program settings')
@push('head')
<style>
.mm-terms{margin:auto;max-width:930px;color:#153d32}
.mm-terms h1{font:normal clamp(1.6rem,4vw,2.35rem) Georgia,serif;margin:8px 0}
.mm-terms details,.mm-quote{border:1px solid #d6e1d9;padding:14px 18px;border-radius:14px;background:white;margin:10px 0}
.mm-terms summary{cursor:pointer;font-size:1.08rem;font-weight:700}
.mm-terms .term-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:12px 18px;margin-top:14px}
.mm-terms label{display:block;font-size:.93rem}
.mm-terms input:not([type=checkbox]),.mm-terms select{width:100%;border:1px solid #afbeb7;padding:10px;border-radius:8px;background:#fcfcfa;color:#183b32;min-height:44px;box-sizing:border-box;font:inherit}
.mm-terms .mm-quote{background:#123d32;color:white;display:flex;flex-wrap:wrap;gap:6px 32px}
.mm-quote output{display:block;color:#ffcf80;font-size:1.35rem;font-variant-numeric:tabular-nums}
.mm-terms p{margin:6px 0}.mm-terms .button{margin-top:12px}
</style>
@endpush
@section('content')
<div class="mm-terms">
<a href="{{ route('marketplace.operator.hq') }}">Markets &amp; Makers HQ</a>
<h1>Rates &amp; program settings</h1>
<p>Current version {{ $current['version'] }} · Prices in USD. Publishing takes effect immediately for new terms.</p>
@if($current['version'] !== $values['version'])<p role="status">Reviewing version {{ $values['version'] }}. Publishing restores these values as a new version.</p>@endif
<form method="post" action="{{ route('marketplace.operator.pilot.update') }}" id="pilot-rates">@csrf
<input type="hidden" name="version" value="{{ $current['version'] }}">
<div class="mm-quote" aria-live="polite">
<div>Standard · $100 sale<output id="standard-fee"></output></div>
<div>Retail · $100 sale<output id="retail-fee"></output></div>
<div>50 × $50 booths<output id="booth-fee"></output></div>
</div>
<p>Examples show the platform fee before processing. Publishing rates does not enable payments.</p>
@foreach($groups as $title=>$fields)
<details @if($loop->first || $errors->any()) open @endif><summary>{{ $title }}</summary>
<div class="term-grid">
@foreach($fields as $key=>$field)
<label>{{ $field[0] }}
@if(is_bool($field[1]) || is_string($field[1]))
<select name="{{ $key }}">
@foreach(is_bool($field[1]) ? [1=>'Yes',0=>'No'] : array_combine($field[2],array_map('ucfirst',$field[2])) as $value=>$label)
<option value="{{ $value }}" @selected((string)old($key,(string)(is_bool($values[$key])?(int)$values[$key]:$values[$key]))===(string)$value)>{{ $label }}</option>
@endforeach
</select>
@else
@php($scale = str_ends_with($key,'_days') ? 1 : 100)
{{ str_ends_with($key,'_bps') ? '(%)' : ($scale===100 ? '($)' : '') }}
<input type="number" required inputmode="decimal" name="{{ $key }}" min="{{ $field[2]/$scale }}" max="{{ $field[3]/$scale }}" step="{{ 1/$scale }}" value="{{ old($key,$values[$key]/$scale) }}">
@endif
</label>
@endforeach
</div></details>
@endforeach
<label><input required type="checkbox" name="confirm" value="1"> Apply these terms going forward. Keep existing bookings and orders unchanged.</label>
<button class="button primary">Publish changes</button>
</form>
<details><summary>Version history</summary>
@foreach($history as $rev)
<p>Version {{ $rev->subject_id }} · {{ $rev->created_at->timezone('America/New_York')->format('M j Y g:i A T') }} · <a href="{{ route('marketplace.operator.pilot',['restore'=>$rev->subject_id]) }}">Review</a></p>
@endforeach
<a href="{{ route('marketplace.operator.pilot',['restore'=>1]) }}">Review original defaults</a>
</details>
</div>
<script>
(() => {
const f=document.getElementById('pilot-rates');
const money=new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'});
function preview(){
const value=k=>f.elements.namedItem(k).valueAsNumber;
for (const name of ['standard','retail','booth']) {
const fee=name==='booth'?Math.min(value('booth_cap_cents'),value('booth_bps')*25):value(name+'_bps');
document.getElementById(name+'-fee').value=Number.isFinite(fee)?money.format(fee):'—';
}
}
f.addEventListener('input',preview);preview();
})();
</script>
@endsection
