@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTitle'=>'Pickup & shipping', 'consoleTab'=>'delivery'])
@section('title','Pickup & shipping · '.$maker->name)
@push('head')
<style>
.delivery{width:min(100%,48rem);margin:auto;display:grid;gap:1rem;overflow-wrap:anywhere}
.delivery :is(form,section,fieldset,details[open]){display:grid;gap:1rem;min-width:0}
.delivery :is(fieldset,h2,h3,p){margin:0}
.delivery fieldset{padding:0;border:0}
.delivery :is(legend,summary){font-weight:700;padding:0;margin-bottom:.5rem}
.delivery .sheet{background:white;border:1px solid #d9e1d6;border-radius:1rem;padding:clamp(.85rem,3vw,1.55rem);min-width:0}
.delivery .row,.delivery .steps{display:flex;align-items:center;justify-content:space-between;gap:.55rem;flex-wrap:wrap}
.delivery .steps{gap:.3rem;justify-content:flex-start}
.delivery .steps a{padding:.55rem .65rem;font-size:.91rem;border-radius:.6rem;background:#f0f4ec;color:#31553d;text-decoration:none;font-weight:600}
.delivery .steps a[aria-current],.delivery .steps a:hover{background:#204532;color:#fff}
.delivery .pair{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.8rem}
.delivery :is(input,select):not([type=checkbox],[type=radio]){display:block;width:100%;min-width:0;height:2.8rem;padding:.5rem;font-size:1rem}
.delivery label{display:grid;gap:.35rem;font-size:.94rem;min-width:0;line-height:1.3}
.delivery .text-link{font-size:.92rem;min-height:2.15rem}
.delivery .sheet h2{font-size:1.35rem;line-height:1.15}
.delivery .sheet h3{font-size:1.15rem}
.delivery .sheet .button{font-size:.98rem}
.delivery .choice{display:flex;flex-direction:row;align-items:center;gap:.7rem;cursor:pointer;min-height:2.65rem}
.delivery input:is([type=checkbox],[type=radio]){margin:0;width:1.2rem;height:1.2rem;flex:none;accent-color:#27503a}
.delivery .method{border:1px solid #d9dfd6;padding:.75rem;border-radius:.7rem}
.delivery .method:has(input:checked){background:#edf6ed;border-color:#56805b}
.delivery :is(small,p){color:#516252;font-weight:400;line-height:1.45}
.delivery small{display:block;font-size:.89rem}
.delivery [hidden]{display:none!important}
.delivery .line{border-bottom:1px solid #e0e6dc;padding:.3rem 0 .85rem}
.delivery .product{display:flex;align-items:center;gap:.8rem;text-decoration:none;color:#183e2b;min-height:3.6rem}
.delivery .product:hover strong{text-decoration:underline}
.delivery .product img{height:3rem;width:3rem;object-fit:cover;border-radius:.55rem}
.delivery .product span:last-child{margin-left:auto}
.delivery .button{justify-self:start}
.delivery .remove{color:#843d2f;text-decoration:underline;background:none;border:0;min-height:2.6rem}
.delivery .line form{gap:.5rem}
.delivery .box-link{display:block;padding:.4rem 0}
.delivery .method{font-weight:600}
.delivery .methods{gap:.6rem}
.delivery :is(.method,.choice) input{min-height:0;max-height:1.2rem}
.delivery .stock-link{padding-block:.5rem}
.delivery :is(.sheet,form,fieldset){scroll-margin-top:5rem}
@media(min-width:680px){.delivery .methods{grid-template-columns:repeat(3,minmax(0,1fr))}.delivery fieldset[data-address]{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.delivery{gap:.65rem}.delivery .sheet .button{width:100%}.delivery .row .button{width:auto}.delivery .sheet .row .button{flex:1}.delivery .sheet :is(.row .button,.row a){font-size:.88rem}.delivery .steps a{flex:auto;text-align:center}.delivery :is(form,section,fieldset,details[open]){gap:.8rem}}
@media(max-width:430px){.delivery .steps a{padding:.55rem .4rem;font-size:.84rem}.delivery .sheet{padding:.85rem}}
</style>
@endpush
@section('content')
@php
    $base = '/maker/'.$maker->id;
    $url = $base.'/delivery';
    $initial = $setup['shipping'] ? ($setup['pickup'] ? 'both' : 'shipping') : ($setup['pickup'] ? 'pickup' : '');
    $field = static fn($key, $fallback = '') => is_scalar(old($key, $fallback)) ? old($key, $fallback) : '';
    $native = config('marketplace.checkout_provider') === 'everbranch';
@endphp
<div class="delivery">
    <div class="row"><a href="{{ $base }}/launch" class="text-link">← Shop setup</a><strong>{{ $maker->name }}</strong></div>
    <nav class="steps" aria-label="Delivery steps">
        @foreach($steps as $key => $label)
            <a href="{{ $url }}?step={{ $key }}" @if($step===$key) aria-current="step" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if($step === 'methods')
        <form method="post" action="{{ $url }}" class="sheet">
            @include('marketplace.partials.delivery-token',['action'=>'methods'])
            <h2>How will customers get their orders?</h2>
            <p>Set your shop defaults here. Choose delivery for each product option next.</p>
            <fieldset class="methods">
                <legend>Delivery options</legend>
                @foreach(['pickup'=>'Market pickup', 'shipping'=>'US shipping', 'both'=>'Pickup and shipping'] as $key => $label)
                    <label class="choice method"><input type="radio" name="method" value="{{ $key }}" required @checked(old('method',$initial)===$key)>{{ $label }}</label>
                @endforeach
            </fieldset>
            <label>Preparation time in business days<input name="processing_days" type="number" inputmode="numeric" min="0" max="90" required value="{{ $field('processing_days',$setup['processing_days']) }}"></label>
            <input type="hidden" name="version" value="{{ $policy['version'] }}">
            <fieldset data-pickup>
                <legend>Missed market pickups</legend>
                <label>Time after closing to resolve the order
                    <select name="hours">
                    @foreach(\App\Services\Marketplace\EventPickupPolicy::HOURS as $hours)
                        <option value="{{ $hours }}" @selected($field('hours',$policy['hours'])==$hours)>{{ $hours }} hours</option>
                    @endforeach
                    </select>
                </label>
                <label class="choice"><input type="checkbox" name="alternative" value="1" @checked(old('action')==='methods' ? old('alternative') : $policy['alternative'])>Allow another pickup by agreement</label>
                <label class="choice"><input type="checkbox" name="missed_shipping" value="1" @checked(old('action')==='methods' ? old('missed_shipping') : $policy['shipping'])>Offer shipping for a separate payment</label>
                <small>Uncollected resellable goods are refunded to the original payment method. Existing orders keep their agreed terms.</small>
            </fieldset>
            <button class="button">Save and continue →</button>
        </form>
    @elseif($step==='origin')
        <form method="post" action="{{ $url }}" class="sheet">
            @include('marketplace.partials.delivery-token',['action'=>'origin'])
            <h2>Where do you ship from?</h2>
            <p>Use a US street address for carrier rates and labels. Your return address may appear on the package.</p>
            @foreach(['origin'=>'Ship from', 'return'=>'Returns'] as $prefix => $heading)
                @if($prefix==='return')
                    <label class="choice"><input type="checkbox" name="use_return" value="1" @checked(old('action')==='origin' ? old('use_return') : $setup['return']!==$setup['origin'])>Use a different return address</label>
                @endif
                <fieldset data-address="{{ $prefix }}">
                    <legend>{{ $heading }}</legend>
                    @foreach(['name'=>['Contact name','name'], 'company'=>['Company (optional)','organization'], 'street1'=>['Street address','address-line1'], 'street2'=>['Suite or unit (optional)','address-line2'], 'city'=>['City','address-level2'], 'state'=>['State (2 letters)','address-level1'], 'zip'=>['ZIP code','postal-code'], 'phone'=>['Phone','tel']] as $key => [$caption,$auto])
                        <label>{{ $caption }}
                            <input type="{{ $key==='phone'?'tel':'text' }}" name="{{ $prefix }}[{{ $key }}]" value="{{ $field($prefix.'.'.$key,$setup[$prefix][$key] ?? '') }}" autocomplete="section-{{ $prefix }} {{ $auto }}"
                                @if($key==='state') maxlength="2" @endif
                                @if(!in_array($key,['company','street2'])) data-required @required($prefix==='origin') @endif>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
            <button class="button">Save addresses →</button>
        </form>
    @elseif($step==='boxes')
        @php
            $edit = is_string(request('package')) && isset($setup['packages'][request('package')]) ? request('package') : '';
            $box = $setup['packages'][$edit] ?? [];
        @endphp
        @if($setup['packages'])
            <section class="sheet">
                <h2>Your boxes</h2>
                @foreach($setup['packages'] as $key => $preset)
                    <div class="row line">
                        <a class="box-link" href="{{ $url }}?step=boxes&amp;package={{ $key }}#box">{{ $preset['name'] }}
                            <small>{{ $preset['length'] }} × {{ $preset['width'] }} × {{ $preset['height'] }} in · {{ $preset['weight'] }} oz · Fits {{ $preset['capacity'] }}</small>
                        </a>
                        <form method="post" action="{{ $url }}">
                            @include('marketplace.partials.delivery-token',['action'=>'remove'])
                            <input type="hidden" name="package" value="{{ $key }}">
                            <button class="remove" aria-label="Remove {{ $preset['name'] }}">Remove</button>
                        </form>
                    </div>
                @endforeach
                <a href="{{ $url }}?step=items" class="button">Choose products →</a>
            </section>
        @endif
        <form id="box" method="post" action="{{ $url }}" class="sheet">
            @include('marketplace.partials.delivery-token',['action'=>'box'])
            <input type="hidden" name="package" value="{{ $edit }}">
            <h2>{{ $edit ? 'Edit box' : 'Add a box' }}</h2>
            <p>Measure the outside of your box. Weigh it with tape and packing material before adding the product.</p>
            <label>Box name<input name="name" maxlength="60" value="{{ $field('name',$box['name'] ?? '') }}" placeholder="Small mailer" required></label>
            @include('marketplace.partials.delivery-measures',['sizes'=>$box,'container'=>true])
            <label>Maximum units per box<input type="number" name="capacity" min="1" max="100" required inputmode="numeric" value="{{ $field('capacity',$box['capacity'] ?? 1) }}"></label>
            <div class="row"><button class="button">Save box</button>@if($edit)<a href="{{ $url }}?step=boxes">Cancel</a>@endif</div>
        </form>
    @elseif(!$initial)
        <a class="button" href="{{ $url }}">Choose pickup or shipping first</a>
    @elseif($item)
        @include('marketplace.partials.delivery-item')
    @else
        @include('marketplace.partials.delivery-products')
    @endif
</div>
@endsection
@push('scripts')
<script>
(() => {
    const root = document.querySelector('.delivery');
    const update = () => {
        const hide = (selector, hidden) => {
            const section = root.querySelector(selector);
            if (!section) return;
            section.hidden = hidden;
            section.querySelectorAll('[data-required]').forEach(input => input.required = !hidden);
        };
        hide('[data-pickup]', !['pickup','both'].includes(root.querySelector('[name=method]:checked')?.value));
        hide('[data-address=return]', !root.querySelector('[name=use_return]')?.checked);
        hide('[data-shipment]', !root.querySelector('[name=ship]')?.checked);
    };
    root.querySelectorAll('[data-reuse]').forEach(button => button.addEventListener('click', () => {
        const data = JSON.parse(button.dataset.reuse);
        ['length','width','height','package'].forEach(key => button.form.elements[key].value = data[key]);
        button.form.elements.weight.focus();
    }));
    root.addEventListener('change', update);
    update();
})();
</script>
@endpush
@include('marketplace.partials.setup-progress')
