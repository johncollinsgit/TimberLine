<style>
#shipping details[open] + form {display:none}
#shipping fieldset{min-width:0;margin:0;padding:0;border:0;gap:10px}
#shipping legend{font-size:17px;font-weight:650;padding:0 0 8px}
#shipping .delivery-rate{display:grid;grid-template-columns:20px minmax(0,1fr) auto;gap:10px;align-items:center;cursor:pointer;line-height:1.4;font-size:15px;padding:11px;border:1px solid #cbd6ca;border-radius:12px}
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
    <details @if(!$quote || $errors->any()) open @endif>
        <summary>{{ $quote ? 'Change delivery address' : 'Where should we deliver?' }}</summary>
        <form action="/cart/shipping" method="post" class="stack">@csrf
            @include('marketplace.partials.fedex-address')
            <button class="button wide">Check FedEx rates</button>
        </form>
    </details>
    @if($quote)
        <form action="/checkout" method="post" class="stack">@csrf
            <input type="hidden" name="group" value="shipping">
            <input type="hidden" name="uuid" value="{{ $quote['uuid'] }}">
            <p><strong>{{ $quote['destination']['name'] }}</strong><br>{{ implode(', ', array_filter(array_intersect_key($quote['destination'], array_flip(['street1','street2','city','state','zip'])))) }}</p>
            <fieldset class="stack">
                <legend>FedEx delivery</legend>
                @foreach($quote['choices'] as $speed => $boxes)
                    <label class="delivery-rate">
                        <input type="radio" name="speed" value="{{ $speed }}" @checked($speed==='ground') required style="width:1.2rem;height:1.2rem">
                        <span style="flex:1">{{ $speed==='ground' ? 'Ground' : 'Faster delivery' }}
                            @if(min(array_column($boxes,'days')) > 0)<small>Up to {{ max(array_column($boxes,'days')) }} business days in transit</small>@endif
                            @foreach(collect($boxes)->groupBy('maker_id') as $makerId=>$parcels)
                                <small style="display:block">{{ collect($group['lines'])->firstWhere('listing.maker_id',$makerId)['listing']->maker->name }} · {{ $parcels->count() }} {{ Str::plural('box', $parcels->count()) }} @unless($freeShipping) · {{ '$'.number_format($parcels->sum('cents')/100,2) }}@endunless</small>
                            @endforeach
                        </span>
                        <strong>{{ $freeShipping ? 'Free' : '$'.number_format(array_sum(array_column($boxes,'cents'))/100,2) }}</strong>
                    </label>
                @endforeach
            </fieldset>
            <p class="fine-print">Transit estimates start when your maker ships. Rates are held for 15 minutes. Tax is calculated at checkout.</p>
            <button class="button wide">Continue to secure checkout</button>
        </form>
    @endif
    @endif
</div>
