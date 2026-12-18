<style>
#shipping>details[open] + form {display:none}
#shipping,#shipping form.stack{gap:8px;margin:0}
#shipping details,#shipping p {margin:0;padding:0;border:0}
#shipping details>form {padding-bottom:6px}
#shipping .parcel-info{font-size:14px;line-height:1.4;color:#43544a}
#shipping .parcel-info small{display:block;font-size:14px}
#shipping .delivery-rate>span{font-weight:650}
#shipping .delivery-rate>span small{font-weight:400}
#shipping .button{min-height:46px;padding:7px 10px;font-size:16px}
#shipping summary {list-style:none;cursor:pointer;display:flex;align-items:center;min-height:44px;color:#244735;text-decoration:underline;text-underline-offset:3px}
#shipping summary::-webkit-details-marker,#shipping summary:after {display:none}
#shipping fieldset{min-width:0;margin:0;padding:0;border:0;gap:6px}
#shipping legend{font-size:17px;font-weight:650;padding:0 0 8px}
#shipping .delivery-rate{display:grid;grid-template-columns:20px minmax(0,1fr) auto;gap:10px;align-items:center;cursor:pointer;line-height:1.4;font-size:15px;padding:8px 10px;border:1px solid #cbd6ca;border-radius:12px}
#shipping .delivery-rate:has(:checked){background:#f1f5ee;border-color:#254a38}
#shipping .delivery-rate input{min-height:0;margin:0;accent-color:#254a38}
#shipping .delivery-rate small{display:block;font-size:13px;color:#4a5c52}
</style>
<div id="shipping" class="stack" style="scroll-margin-top:6rem">
    @if(isset($pendingDelivery->snapshot['carrier']))
        <p>You already started checkout for these items. Finish that order or wait for the payment hold to expire before changing delivery.</p>
        <ul>@foreach($pendingDelivery->snapshot['lines'] as $line)<li>{{ $line['quantity'] }} × {{ $line['title'] }}</li>@endforeach</ul>
        <p>Delivery to {{ $pendingDelivery->snapshot['carrier']['destination']['city'] }}, {{ $pendingDelivery->snapshot['carrier']['destination']['zip'] }} · {{ '$'.number_format($pendingDelivery->snapshot['shipping_cents']/100,2) }}</p>
        <a class="button wide" href="{{ $pendingDelivery->provider_cart['url'] }}">Resume secure checkout</a>
    @else
    @php
        $carriers = collect($group['lines'])->pluck('listing.maker')->unique('id')
            ->map(fn($maker) => \App\Services\Marketplace\MarketplaceCarrier::forMaker($maker)->value)->unique();
        $carrierName = $carriers->count() === 1 ? $carriers->first() : 'shipping';
        $speedLabels = ['ground' => $carrierName === 'USPS' ? 'Ground Advantage' : 'Ground', 'priority' => 'Priority Mail', 'express' => 'Faster delivery'];
    @endphp
    <details @if(!$quote || $errors->any()) open @endif>
        <summary>{{ $quote ? 'Change delivery address' : 'Where should we deliver?' }}</summary>
        <form action="/cart/shipping" method="post" class="stack">@csrf
            @include('marketplace.partials.shipping-address')
            <button class="button wide">Check {{ $carrierName }} rates</button>
        </form>
    </details>
    @if($quote)
        <form action="/checkout" method="post" class="stack">@csrf
            <input type="hidden" name="group" value="shipping">
            <input type="hidden" name="uuid" value="{{ $quote['uuid'] }}">
            <p class="parcel-info"><strong>{{ $quote['destination']['name'] }}</strong> · {{ implode(', ', array_filter(array_intersect_key($quote['destination'], array_flip(['street1','street2','city','state','zip'])))) }}</p>
            <fieldset class="stack">
                <legend>{{ $carrierName === 'shipping' ? 'Delivery' : $carrierName.' delivery' }} · {{ count($quote['choices']['ground']) }} {{ Str::plural('box', count($quote['choices']['ground'])) }}</legend>
                @foreach($quote['choices'] as $speed => $boxes)
                    <label class="delivery-rate">
                        <input type="radio" name="speed" value="{{ $speed }}" @checked($speed==='ground') required style="width:1.2rem;height:1.2rem">
                        <span style="flex:1">{{ $speedLabels[$speed] }}
                            @if(min(array_column($boxes,'days')) > 0)<small>Estimated {{ max(array_column($boxes,'days')) }} business days</small>@endif
                        </span>
                        <strong>{{ $freeShipping ? 'Free' : '$'.number_format(array_sum(array_column($boxes,'cents'))/100,2) }}</strong>
                    </label>
                @endforeach
            </fieldset>
            @if(count($quote['choices']['ground'])>1)
                <details class="parcel-info"><summary>By maker</summary>
                    @foreach(collect($quote['choices']['ground'])->groupBy('maker_id') as $makerId=>$parcels)
                        <strong>{{ collect($group['lines'])->firstWhere('listing.maker_id',$makerId)['listing']->maker->name }}</strong> · {{ $parcels->first()['carrier'] }} · {{ $parcels->count() }} {{ Str::plural('box', $parcels->count()) }}
                        @unless($freeShipping)
                            <small>@foreach($quote['choices'] as $speed=>$shipment){{ $loop->first ? '' : ' · ' }}{{ $speedLabels[$speed] }} {{ '$'.number_format(collect($shipment)->where('maker_id',$makerId)->sum('cents')/100,2) }}@endforeach</small>
                        @else<br>
                        @endunless
                    @endforeach
                </details>
            @endif
            <p class="fine-print">Transit starts at shipment. Rates held 15 min. Tax at checkout.</p>
            <button class="button wide">Continue to secure checkout</button>
        </form>
    @endif
    @endif
</div>
