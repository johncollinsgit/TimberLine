<style>
#shipping>details[open] + form {display:none}
#shipping,#shipping form.stack{gap:8px;margin:0}
#shipping details,#shipping p {margin:0;padding:0;border:0}
#shipping details>form {padding-bottom:6px}
#shipping .address-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px }
#shipping .address-grid label { grid-column:1/-1; min-width:0; gap:4px; font-size:14px }
#shipping .address-grid label:has([name=state]), #shipping .address-grid label:has([name=zip]) { grid-column:auto }
#shipping .amount.total { display:none; margin:0; padding-top:8px }
#shipping form:has(input[value=ground]:checked) .amount.ground,
#shipping form:has(input[value=express]:checked) .amount.express { display:flex }
#shipping .parcel-info{font-size:14px;line-height:1.4;color:#43544a}
#shipping .parcel-info small{display:block;font-size:14px}
#shipping .delivery-rate>span{font-weight:650}
#shipping .delivery-rate>span small{font-weight:400}
#shipping .button{min-height:46px;padding:7px 10px;font-size:16px}
#shipping summary {list-style:none;cursor:pointer;display:flex;align-items:center;min-height:44px;color:#244735;text-decoration:underline;text-underline-offset:3px}
#shipping summary::-webkit-details-marker,#shipping summary:after {display:none}
#shipping summary.address { text-decoration:none; justify-content:space-between; gap:12px }
#shipping summary.address span:last-child { flex:none; text-decoration:underline }
#shipping fieldset{min-width:0;margin:0;padding:0;border:0;gap:6px}
#shipping legend{font-size:17px;font-weight:650;padding:0 0 8px}
#shipping .delivery-rate{display:grid;grid-template-columns:20px minmax(0,1fr) auto;gap:10px;align-items:center;cursor:pointer;line-height:1.4;font-size:15px;padding:8px 10px;border:1px solid #cbd6ca;border-radius:12px}
#shipping .delivery-rate:has(:checked){background:#f1f5ee;border-color:#254a38}
#shipping .delivery-rate input{min-height:0;margin:0;accent-color:#254a38}
#shipping .delivery-rate small{display:block;font-size:13px;color:#4a5c52}
</style>
<div id="shipping" class="stack" style="scroll-margin-top:6rem">
    <details @if(!$quote || $errors->any()) open @endif>
        @if($quote)
            <summary class="address">
                <span class="parcel-info"><strong>{{ $quote['destination']['name'] }}</strong><br>{{ implode(', ', array_filter(array_intersect_key($quote['destination'], array_flip(['street1','street2','city','state','zip'])))) }}</span>
                <span>Edit<span class="sr-only"> delivery address</span></span>
            </summary>
        @else
            <summary>Where should we deliver?</summary>
        @endif
        <form action="/cart/shipping" method="post" class="stack">@csrf
            <div class="address-grid">
                @include('marketplace.partials.fedex-address')
            </div>
            <button class="button wide">{{ config('marketplace.usps.enabled') ? 'Check shipping rates' : 'Check FedEx rates' }}</button>
        </form>
    </details>
    @if($quote)
        @php
            $carriers = collect($quote['choices']['ground'])->map(fn ($box) => \App\Services\Marketplace\MarketplaceCarrier::forBox($box)->value)->unique();
            $postal = $carriers->all() === ['USPS'];
        @endphp
        <form action="/checkout" method="post" class="stack">@csrf
            <input type="hidden" name="group" value="shipping">
            <input type="hidden" name="uuid" value="{{ $quote['uuid'] }}">
            <fieldset class="stack">
                <legend>{{ $carriers->implode(' & ') }} delivery · {{ count($quote['choices']['ground']) }} {{ Str::plural('box', count($quote['choices']['ground'])) }}</legend>
                @foreach($quote['choices'] as $speed => $boxes)
                    <label class="delivery-rate">
                        <input type="radio" name="speed" value="{{ $speed }}" @checked($speed==='ground') required style="width:1.2rem;height:1.2rem">
                        <span style="flex:1">{{ $speed==='ground' ? ($postal ? 'Ground Advantage' : 'Ground') : ($postal ? 'Priority Mail' : 'Faster delivery') }}
                            @if(min(array_column($boxes,'days')) > 0)<small>Up to {{ max(array_column($boxes,'days')) }} business days</small>@endif
                        </span>
                        <strong>{{ $freeShipping ? 'Free' : '$'.number_format(array_sum(array_column($boxes,'cents'))/100,2) }}</strong>
                    </label>
                @endforeach
            </fieldset>
            @if(count($quote['choices']['ground'])>1)
                <details class="parcel-info"><summary>Shipping by maker</summary>
                    @foreach(collect($quote['choices']['ground'])->groupBy('maker_id') as $makerId=>$parcels)
                        <strong>{{ collect($group['lines'])->firstWhere('listing.maker_id',$makerId)['listing']->maker->name }}</strong> · {{ \App\Services\Marketplace\MarketplaceCarrier::forBox($parcels->first())->value }} · {{ $parcels->count() }} {{ Str::plural('box', $parcels->count()) }}
                        @unless($freeShipping)
                            <small>@foreach($quote['choices'] as $speed=>$shipment){{ $loop->first ? '' : ' · ' }}{{ $speed==='ground' ? 'Ground' : 'Faster' }} {{ '$'.number_format(collect($shipment)->where('maker_id',$makerId)->sum('cents')/100,2) }}@endforeach</small>
                        @else<br>
                        @endunless
                    @endforeach
                </details>
            @endif
            @foreach($quote['choices'] as $speed => $boxes)
                @php($shippingCost = $freeShipping ? 0 : array_sum(array_column($boxes, 'cents')))
                <div class="amount total {{ $speed }}"><span>Before tax</span><strong>{{ '$'.number_format(($group['subtotal_cents'] - $price['discount'] + $shippingCost) / 100, 2) }}</strong></div>
            @endforeach
            <button class="button wide">Continue to secure checkout</button>
            <p class="fine-print">Rates held for 15 minutes. @if(config('marketplace.stripe_platform.enabled') && config('marketplace.stripe_platform.manual_cards'))Cancel items for 30 minutes after card approval.@else Transit starts at shipment.@endif</p>
        </form>
    @endif
</div>
