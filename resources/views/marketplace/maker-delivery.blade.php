@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTitle'=>'Pickup & shipping', 'consoleTab'=>'delivery'])
@section('title','Pickup & shipping · '.$maker->name)
@push('head')
<style>
.mm-main:has(.delivery){padding-top:12px}
.mm-main:has(.delivery)>.notice{width:min(100%,40rem);margin:0 auto .4rem;padding:.55rem .8rem}
.delivery{width:min(100%,40rem);margin:auto;display:grid;gap:.5rem;overflow-wrap:anywhere}
.delivery :is(form,section,fieldset,details[open]){display:grid;gap:.65rem;min-width:0}
.delivery :is(fieldset,h2,h3,p,details,legend,summary){margin:0;padding:0;border:0;background:transparent}
.delivery :is(legend,summary){font-weight:600;font-size:1rem;line-height:1.25}
.delivery legend{padding-bottom:.35rem}
.delivery summary{cursor:pointer;list-style:none;display:flex;align-items:center;justify-content:space-between;gap:.45rem;min-height:2.75rem}
.delivery summary::-webkit-details-marker{display:none}
.delivery summary::after{content:'+';font-size:1.25rem;font-weight:500;color:#55645e}
.delivery details[open]>summary::after{content:'−'}
.delivery .sheet{background:white;border:1px solid #dae0d8;border-radius:.85rem;padding:clamp(.7rem,2.6vw,1.2rem);min-width:0}
.delivery .row,.delivery .steps{display:flex;align-items:center;justify-content:space-between;gap:.55rem;flex-wrap:wrap}
.delivery .steps{gap:.2rem;border-bottom:1px solid #d9dfd8;margin-bottom:.25rem}
.delivery .steps a{display:inline-flex;align-items:center;justify-content:center;min-height:2.75rem;padding:.5rem .12rem;border-bottom:3px solid transparent;margin-bottom:-1px;flex:auto;text-align:center;font-size:clamp(.82rem,3.85vw,.95rem);color:#59645e;text-decoration:none;font-weight:600}
.delivery .steps a[aria-current],.delivery .steps a:hover{border-color:#1d4838;color:#16352b}
.delivery .pair,.delivery [data-address]{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.55rem}
.delivery .pair{grid-template-columns:repeat(4,minmax(0,1fr));gap:.4rem}
.delivery .pair label{font-size:.86rem}
.delivery [data-address] .wide{grid-column:1/-1}
.delivery label{display:grid;gap:.22rem;font-size:.94rem;min-width:0;line-height:1.24}
.delivery :is(input,select):not([type=checkbox],[type=radio]){display:block;width:100%;min-width:0;height:2.75rem;padding:.35rem .48rem;font-size:1rem}
.delivery .pair input[type=number]{appearance:textfield;padding:.3rem}
.delivery .pair input::-webkit-inner-spin-button{appearance:none}
.delivery .inline{grid-template-columns:minmax(0,1fr) 6.8rem;align-items:center}
.delivery .inline input{text-align:center}
.delivery .text-link,.delivery .remove,.delivery .box-link{display:inline-flex;align-items:center;justify-content:center;color:#45524c;font-weight:600;font-size:.92rem;min-height:2.75rem;text-decoration:underline;text-underline-offset:3px;background:none;padding:0;border:0;cursor:pointer}
.delivery .text-link:hover,.delivery .box-link:hover{color:#122d22}
.delivery .remove{color:#843d2f}
.delivery .sheet h2,.delivery .methods legend{font-size:1.26rem;line-height:1.15;font-weight:700}
.delivery .sheet h3{font-size:1.04rem}
.delivery :is(.button,.secondary-action){display:inline-flex;width:100%;align-items:center;justify-content:center;min-height:2.75rem;padding:.5rem .75rem;font-size:1rem;font-weight:600;border-radius:.55rem;cursor:pointer}
.delivery .secondary-action{background:white;color:#35413b;border:1px solid #b2bbb5}
.delivery .methods{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.32rem}
.delivery .methods legend{padding-bottom:.65rem}
.delivery .methods label.method{position:relative;display:flex;align-items:center;justify-content:center;min-height:2.75rem;border:1px solid #ced7cf;border-radius:.6rem;color:#45524c;font-size:clamp(.86rem,3.8vw,1rem);font-weight:600;text-align:center;line-height:1.15}
.delivery .method input[type=radio]{opacity:0;position:absolute;margin:0;inset:0;width:100%;height:100%;cursor:pointer}
.delivery .methods label.method:has(input:checked){background:#eaf4ec;border-color:#2a6448;box-shadow:inset 0 0 0 1px #2a6448;color:#133c28}
.delivery .method:has(input:focus-visible){outline:3px solid #93632e;outline-offset:2px}
.delivery .choice{display:flex;flex-direction:row;align-items:center;gap:.55rem;cursor:pointer;min-height:2.75rem}
.delivery input[type=checkbox]{margin:0;width:1.14rem;height:1.14rem;flex:none;accent-color:#27503a}
.delivery :is(small,p){color:#536158;font-weight:400;line-height:1.32}
.delivery small{display:block;font-size:.87rem}
.delivery .compact-group{display:grid}
.delivery .rule{border-top:1px solid #e1e6de;padding-top:.35rem}
.delivery :is([data-pickup],[data-shipment],.compact-group){gap:.28rem}
.delivery [hidden]{display:none!important}
.delivery .line{border-bottom:1px solid #e0e6dc;padding:0 0 .38rem}
.delivery .product{display:flex;align-items:center;gap:.65rem;text-decoration:none;color:#183e2b;min-height:3rem}
.delivery .product:hover strong{text-decoration:underline}
.delivery .product img{height:2.8rem;width:2.8rem;object-fit:cover;border-radius:.5rem}
.delivery .box-link{display:block;padding:.2rem 0;text-decoration:none}
.delivery .box-link strong{text-decoration:underline}
.delivery .tight{gap:.26rem}
.delivery .line form{gap:.4rem}
.delivery :is(.bulk,.box-editor)[open]~.continue{display:none}
.delivery :is(.sheet,form,fieldset){scroll-margin-top:5rem}
@media(max-width:600px){
    .mm-main:has(.delivery){padding:5px 10px 20px}
    .delivery{gap:.35rem}
    .delivery :is(form,section,fieldset,details[open]){gap:.53rem}
    .delivery :is([data-pickup],[data-shipment],.compact-group,.tight){gap:.2rem}
    .delivery .pair label{font-size:clamp(.79rem,3.55vw,.88rem)}
}
@media(max-width:400px){
    .delivery .methods{grid-template-columns:1.25fr 1.1fr .75fr}
    .delivery .inline{grid-template-columns:minmax(0,1fr) 6rem}
}
@media(max-width:315px){.delivery .pair{grid-template-columns:repeat(2,minmax(0,1fr))}}
.delivery .bulk[open]~.product,.delivery .bulk[open]~.text-link{display:none}

.delivery .dl-pair { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(137px,100%),1fr)); gap:8px; }
.delivery .dl-plan { padding:14px; border:1px solid #cbd9cc; background:#f4f8f1; border-radius:14px; }
.delivery .dl-plan button:disabled { opacity:.6; }
.delivery .dl-filter { display:flex; flex-wrap:wrap; gap:6px; margin:10px 0; }
.delivery .dl-filter button { background:white; border:1px solid #c8d1c9; color:#254737; border-radius:22px; padding:8px 13px; font-size:14px; font-weight:600; min-height:44px; cursor:pointer; }
.delivery .dl-filter button[aria-pressed=true] { background:#1e4634; color:white; }
.delivery .dl-row { display:flex; align-items:center; gap:6px; padding-top:4px; }
.delivery .dl-row:has(input:checked) { background:#edf5ea; }
.delivery .dl-row label { display:grid; width:44px; min-height:48px; place-items:center; cursor:pointer; flex:none; }
.delivery .dl-row .product { flex:1; min-width:0; }
.delivery .dl-row .product:hover { background:#f3f6ed; }
.delivery .dl-row .product span { min-width:0; }
.delivery .dl-row img { flex:none; }
.delivery :is(.dl-plan,[data-delivery-filter]) :is(select,input[type=search]) { font-size:16px; min-height:44px; }
.delivery .postage-next{display:grid;gap:9px;background:#eff6ef;border:1px solid #cbd9cc;padding:12px;border-radius:12px}
.delivery .postage-next small{margin:0}
.delivery .box-fit{font-size:14px;color:#475d4f;font-weight:600;line-height:1.35}
.delivery .box-fit[data-error]{color:#90391e}
.delivery .dl-tag { color:#225438; font-weight:650; }
.delivery .dl-row .product small { margin:3px 0; }
</style>
@endpush
@section('content')
@php
    $base = '/maker/'.$maker->id;
    $url = $base.'/delivery';
    $initial = $setup['shipping'] ? ($setup['pickup'] ? 'both' : 'shipping') : ($setup['pickup'] ? 'pickup' : '');
    $field = static fn($key, $fallback = '') => is_scalar(old($key, $fallback)) ? old($key, $fallback) : '';
    $native = config('marketplace.checkout_provider') === 'everbranch';
    $pickupLabel = $studio ? 'Studio pickup' : 'Market pickup';
@endphp
<div class="delivery">
    @if($step!=='review')
        <div class="row"><strong>Pickup &amp; shipping</strong><a href="{{ $base }}/launch" class="text-link">Shop setup</a></div>
    @endif
    @if($initial)
    <nav class="steps" aria-label="Delivery steps">
        @foreach($steps as $key => $label)
            <a href="{{ $url }}?step={{ $key }}" @if($step===$key) aria-current="step" @endif>{{ ['methods'=>'Method','origin'=>'Address'][$key] ?? $label }}</a>
        @endforeach
    </nav>
    @endif
    @if($step === 'methods')
        @if(!empty($setup['plans']))
            <section class="sheet">
                <h2>Delivery by product</h2>
                <p>Review your private plans, then confirm packaging for shipping or an approved location for pickup.</p>
                <a class="button" href="{{ $url }}?step=items">Review product plans</a>
            </section>
        @endif
        <form method="post" action="{{ $url }}" class="sheet">
            @include('marketplace.partials.delivery-token',['action'=>'methods'])
            <fieldset class="methods">
                <legend>How do you deliver?</legend>
                @foreach(['pickup'=>$pickupLabel, 'shipping'=>'US shipping', 'both'=>'Both'] as $key => $label)
                    <label class="choice method"><input type="radio" name="method" value="{{ $key }}" required @checked(old('method',$initial)===$key)>{{ $label }}</label>
                @endforeach
            </fieldset>
            @if($native)
                <div class="postage-next" data-postage>
                    <div class="row"><strong>{{ $carrier->value }}</strong><small>US shipping</small></div>
                    <small>Set your ship-from address and box sizes. Print labels in Orders after payment.</small>
                </div>
            @endif
            <label class="inline">Prep (business days)<input name="processing_days" type="number" inputmode="numeric" min="0" max="90" required placeholder="Days" value="{{ $field('processing_days',$setup['processing_days'] ?? '') }}"></label>
            <input type="hidden" name="version" value="{{ $policy['version'] }}">
            <div data-pickup class="rule compact-group" role="group" aria-label="{{ $pickupLabel }}">
                @if($studio)
                    <strong>{{ $studio->name }}</strong>
                    <small>{{ $studio->instructions }}</small>
                    <details @if($errors->hasAny(['hours','alternative','missed_shipping','order_days_before','order_time','version'])) open @endif>
                        <summary>Market event settings</summary>
                @endif
                @include('marketplace.pickup.order-cutoff')
                <h3 class="rule">Missed pickups</h3>
                <label class="inline">Time after closing
                    <select name="hours">
                    @foreach(\App\Services\Marketplace\EventPickupPolicy::HOURS as $hours)
                        <option value="{{ $hours }}" @selected($field('hours',$policy['hours'])==$hours)>{{ $hours }} hours</option>
                    @endforeach
                    </select>
                </label>
                <label class="choice"><input type="checkbox" name="alternative" value="1" @checked(old('action')==='methods' ? old('alternative') : $policy['alternative'])>Arrange another pickup</label>
                <label class="choice"><input type="checkbox" name="missed_shipping" value="1" @checked(old('action')==='methods' ? old('missed_shipping') : $policy['shipping'])>Offer paid shipping</label>
                <small>Unclaimed, resellable items are refunded to the original payment method.</small>
                @if($studio)</details>@endif
            </div>
            <button class="button">Save and continue</button>
        </form>
    @elseif($step==='origin')
        <form method="post" action="{{ $url }}" class="sheet">
            @include('marketplace.partials.delivery-token',['action'=>'origin'])
            @foreach(['origin'=>'Ship from (US)', 'return'=>'Return address'] as $prefix => $heading)
                @if($prefix==='return')
                    <label class="choice"><input type="checkbox" name="use_return" value="1" @checked(old('action')==='origin' ? old('use_return') : $setup['return']!==$setup['origin'])>Use a different return address</label>
                @endif
                <fieldset data-address="{{ $prefix }}">
                    <legend>{{ $heading }}</legend>
                    @foreach(['name'=>['Contact name','name'], 'phone'=>['Phone','tel'], 'company'=>['Company (optional)','organization'], 'street1'=>['Street address','address-line1'], 'street2'=>['Unit (optional)','address-line2'], 'city'=>['City','address-level2'], 'state'=>['State (2 letters)','address-level1'], 'zip'=>['ZIP code','postal-code']] as $key => [$caption,$auto])
                        <label @class(['wide'=>in_array($key,['company','street1'])])>{{ $caption }}
                            <input type="{{ $key==='phone'?'tel':'text' }}" name="{{ $prefix }}[{{ $key }}]" value="{{ $field($prefix.'.'.$key,$setup[$prefix][$key] ?? '') }}" autocomplete="section-{{ $prefix }} {{ $auto }}"
                                @if($key==='state') maxlength="2" @endif
                                @if(!in_array($key,['company','street2'])) data-required @required($prefix==='origin') @endif>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
            <small>The return address may appear on your shipping label.</small>
            <button class="button">Save addresses</button>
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
                        <a class="box-link" href="{{ $url }}?step=boxes&amp;package={{ $key }}#box"><strong>{{ $preset['name'] }}</strong>
                            <small>{{ $preset['length'] }} × {{ $preset['width'] }} × {{ $preset['height'] }} in · {{ $preset['weight'] }} oz · Fits {{ $preset['capacity'] }}</small>
                        </a>
                        <form method="post" action="{{ $url }}">
                            @include('marketplace.partials.delivery-token',['action'=>'remove'])
                            <input type="hidden" name="package" value="{{ $key }}">
                            <button class="remove" aria-label="Remove {{ $preset['name'] }}">Remove</button>
                        </form>
                    </div>
                @endforeach
                <details class="box-editor" @if($edit || old('action')==='box') open @endif>
                    <summary>{{ $edit ? 'Edit box' : 'Add a box' }}</summary>
        @endif
        <form id="box" method="post" action="{{ $url }}" @class(['sheet'=>!$setup['packages']])>
            @include('marketplace.partials.delivery-token',['action'=>'box'])
            <input type="hidden" name="package" value="{{ $edit }}">
            @if(!$setup['packages'])<h2>Add a box</h2>@endif
            <small>Use outside dimensions and empty weight including packing material.</small>
            <label>Box name<input name="name" maxlength="60" value="{{ $field('name',$box['name'] ?? '') }}" placeholder="Small mailer" required></label>
            @include('marketplace.partials.delivery-measures',['sizes'=>$box,'container'=>true])
            <output class="box-fit" aria-live="polite" data-box-fit data-limit="{{ $carrier->maxGirth() }}"></output>
            <label class="inline">Units per box<input type="number" name="capacity" min="1" max="100" required inputmode="numeric" value="{{ $field('capacity',$box['capacity'] ?? 1) }}"></label>
            <div class="row"><button class="button">Save box</button>@if($edit)<a href="{{ $url }}?step=boxes">Cancel</a>@endif</div>
        </form>
        @if($setup['packages'])
                </details>
                <a href="{{ $url }}?step=items" class="button continue">Choose products</a>
            </section>
        @endif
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
    const picker = root.querySelector('[data-delivery-filter]');
    if (picker) {
        picker.hidden = false;
        const rows = Array.from(root.querySelectorAll('[data-delivery-row]'), row => ({
            row, box: row.querySelector('input'), text: row.querySelector('a').textContent.toLowerCase(),
            groups: JSON.parse(row.dataset.collections), method: row.dataset.deliveryRow
        }));
        const all = root.querySelector('[data-all]');
        const submit = root.querySelector('[data-apply]');
        const search = picker.querySelector('[data-find]');
        const group = picker.querySelector('[data-group]');
        const methods = Array.from(picker.querySelectorAll('[data-method]'));
        const refresh = () => {
            const method = methods.find(button => button.getAttribute('aria-pressed') === 'true').dataset.method;
            const query = search.value.trim().toLowerCase();
            const visible = [];
            let total = 0, checked = 0;
            for (const r of rows) {
                const show = (!method || (method === 'planned' ? !!r.method : r.method === method)) &&
                    (!group?.value || r.groups.includes(group.value)) && r.text.includes(query);
                r.row.hidden = !show;
                if (show) total++;
                if (r.box?.checked) checked++;
                if (show && r.box) visible.push(r.box);
            }
            const count = visible.filter(input => input.checked).length;
            const hidden = checked - count;
            picker.querySelector('[data-results]').textContent = (total ? total + ' shown' : 'No matches. Try another filter.') +
                (checked ? ' · ' + checked + ' checked' : '') + (hidden ? ' · Clear filters to review ' + hidden + ' hidden choices.' : '');
            if (!all) return;
            all.parentElement.hidden = !visible.length;
            all.checked = !!count && count === visible.length;
            all.indeterminate = !!count && count < visible.length;
            all.onchange = () => { visible.forEach(input => input.checked = all.checked); refresh(); };
            submit.disabled = !checked || hidden > 0 || checked > 800;
            submit.textContent = checked > 800 ? 'Choose up to 800' : 'Save plan' + (checked ? ' (' + checked + ')' : '');
        };
        methods.forEach(button => button.onclick = () => {
            methods.forEach(option => option.setAttribute('aria-pressed', String(option === button)));
            refresh();
        });
        search.oninput = refresh;
        root.addEventListener('change', refresh);
        window.addEventListener('pageshow', refresh);
        refresh();
    }
    const box = root.querySelector('form#box');
    if (box) {
        const output = box.querySelector('[data-box-fit]');
        const limit = Number(output.dataset.limit);
        const checkBox = () => {
            const [length, width, height] = ['length', 'width', 'height'].map(key => Math.ceil(box.elements.namedItem(key).valueAsNumber)).sort((a,b)=>b-a);
            const combined = length + 2 * (width + height);
            const invalid = combined > limit;
            output.toggleAttribute('data-error', invalid);
            output.textContent = !Number.isFinite(combined) ? '' : (invalid ? 'Choose a smaller box · ' : '') + combined + ' of ' + limit + ' in · Length + girth';
            box.querySelector('[name=length]').setCustomValidity(invalid ? 'Length plus girth is limited to ' + limit + ' inches.' : '');
        };
        box.addEventListener('input', checkBox);
        checkBox();
    }
    const update = () => {
        const hide = (selector, hidden) => {
            const section = root.querySelector(selector);
            if (!section) return;
            section.hidden = hidden;
            if (section.matches('[data-shipment],[data-address]')) section.disabled = hidden;
            section.querySelectorAll('.event-order-cutoff').forEach(group => group.disabled = hidden);
            section.querySelectorAll('[data-required]').forEach(input => input.required = !hidden);
        };
        hide('[data-postage]', !['shipping','both'].includes(root.querySelector('[name=method]:checked')?.value));
        hide('[data-pickup]', !['pickup','both'].includes(root.querySelector('[name=method]:checked')?.value));
        hide('[data-address=return]', !root.querySelector('[name=use_return]')?.checked);
        hide('[data-shipment]', !root.querySelector('[name=ship]')?.checked);
    };
    root.querySelectorAll('[data-reuse]').forEach(button => button.addEventListener('click', () => {
        const data = JSON.parse(button.dataset.reuse);
        ['length','width','height','package'].forEach(key => button.form.elements[key].value = data[key]);
        button.form.elements.weight.focus();
    }));
    const fragile = root.querySelector('[name=fragile]');
    const separate = root.querySelector('[name=separate]');
    if (fragile && separate) {
        fragile.addEventListener('change', () => { if (fragile.checked) separate.checked = true; });
        separate.addEventListener('change', () => { if (!separate.checked) fragile.checked = false; });
    }
    root.addEventListener('change', update);
    update();
})();
</script>
@endpush
@include('marketplace.partials.setup-progress')
