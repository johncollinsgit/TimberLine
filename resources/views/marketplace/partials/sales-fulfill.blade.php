@php
    $sale = $line->order;
    $delivery = $sale->group_key === 'shipping';
    $collected = !$delivery && $line->eventPickup?->status !== 'shipping_paid'
        && $line->fulfillment_status === 'fulfilled' && $line->fulfilled_at;
    $quantity = $line->quantity - $line->refunded_quantity;
    $held = $sale->review_required || $sale->heldForPickupChange();
    $customer = $sale->customer;
    $address = trim($customer['email'] ?? '');
    $contactable = !$held && $sale->status === 'paid' && !$sale->test_mode && $maker->status === 'approved'
        && !request()->attributes->has('studio_maker') && filter_var($address, FILTER_VALIDATE_EMAIL)
        && hash_equals((string)$sale->email_hash, hash('sha256', strtolower($address)));
    $item = collect($sale->checkout?->snapshot['lines'] ?? [])->firstWhere('listing_id', $line->listing_id);
    $shipBy = \App\Services\Marketplace\MakerShippingSetup::shipBy($sale->checkout, $item);
@endphp
<div class="mm-record-body od-card" @if($contactable) data-with-contact @endif>
    <div class="od-work">
        <header class="od-product">
            @include('marketplace.partials.sales-image', ['photo'=>$sale->itemPhoto($line)])
            <div>
                <span class="od-label">{{ $delivery ? 'Shipping' : 'Pickup' }} · {{ $sale->created_at->copy()->timezone('America/New_York')->format('M j, g:i a T') }}</span>
                <h3>{{ $line->title }}</h3>
                <span class="od-units">{{ $quantity }} {{ Str::plural('item', $quantity) }} · {{ '$'.number_format($line->netMerchandiseCents()/100,2) }}
                @if($line->refunded_quantity) · {{ $line->refunded_quantity }} refunded @endif</span>
            </div>
            <span class="ms-pill" role="status">{{ match (true) {
                $held => 'On hold',
                !$quantity => 'Refunded',
                $collected => 'Collected',
                default => ucfirst($line->fulfillment_status),
            } }}</span>
        </header>
        @if($sale->heldForPickupChange() && $line->eventPickup)
            <p class="od-place">The market changed. <a class="text-link" href="{{ route('marketplace.public.pickup.maker', $maker->id) }}#arrangements">Review pickup arrangements</a></p>
        @elseif($held)
            <p class="od-place">Markets and Makers is reviewing this order. Please wait before fulfillment.</p>
        @else
            @if($delivery)
                @php($destination = implode(', ',array_filter(\Illuminate\Support\Arr::only($customer['shipping_address'] ?? [],['name','address1','address2','city','provinceCode','zip']))))
                @if($destination)
                    <div class="od-place">@include('marketplace.partials.maker-glyph',['glyph'=>'orders'])<div><span class="od-label">Ship to</span><strong>{{ $destination }}</strong></div></div>
                @endif
            @elseif($line->eventPickup?->status === 'shipping_paid')
                <a class="text-link" href="{{ route('marketplace.public.pickup.maker', $maker->id) }}#arrangements">View shipping arrangement</a>
            @else
                @php($pickup = $sale->pickupDetails())
                <div class="od-place">
                    @include('marketplace.partials.maker-glyph',['glyph'=>'pin'])
                    <div><strong>{{ $pickup['name'] ?? 'Pickup' }}</strong>@if(filled($pickup['address'] ?? null))<span>{{ $pickup['address'] }}</span>@endif</div>
                </div>
            @endif
            @if(filled($item['lead_time'] ?? null) && ($delivery || $line->fulfillment_status === 'unfulfilled'))
                <div data-prep-estimate>@include('marketplace.partials.order-estimate', ['leadTime'=>$item['lead_time'], 'shipBy'=>$shipBy])</div>
            @endif
            @if($line->fulfillment_status !== 'fulfilled' && $quantity > 0 && !app(\App\Services\Marketplace\MarketplaceLabels::class)->active($line))
                @if($delivery)
                    <form action="/maker/{{ $maker->id }}/orders/{{ $line->id }}" method="post" class="od-action">
                        @csrf
                        <input type="hidden" name="uuid" value="{{ Str::uuid() }}">
                        <input type="hidden" name="action" value="shipped">
                        <label>Tracking number<input name="tracking_number" required maxlength="160"></label>
                        <label>Tracking URL<input type="url" name="tracking_url" placeholder="https://…"></label>
                        <button class="button">Confirm shipped</button>
                    </form>
                @elseif($line->eventPickup?->status !== 'shipping_paid')
                    <div data-pickup-handoff>
                        @fragment('pickup-handoff')
                            <form action="/maker/{{ $maker->id }}/orders/{{ $line->id }}" method="post" class="od-action">
                                @csrf
                                <input type="hidden" name="uuid" value="{{ Str::uuid() }}">
                                @if($line->fulfillment_status !== 'ready')
                                    <input type="hidden" name="action" value="ready">
                                    <button class="button">Mark ready for pickup</button>
                                @else
                                    <input type="hidden" name="action" value="collected">
                                    @if($line->eventPickup)
                                        <label>Collected by<input name="collector_name" maxlength="120" required autocomplete="off"></label>
                                    @endif
                                    <div class="od-verify">
                                        <input name="pickup_code" aria-label="Customer’s pickup code" placeholder="Pickup code" required maxlength="8" autocomplete="off" autocapitalize="characters" spellcheck="false">
                                        <button class="button">Confirm collected</button>
                                    </div>
                                @endif
                            </form>
                            @if($contactable && isset($namePickups[$line->id]))
                                @include('marketplace.partials.confirmed-pickup', ['item'=>$line])
                            @endif
                            <p class="od-handoff-error" role="alert" hidden></p>
                        @endfragment
                    </div>
                @endif
            @endif
            @if(!$contactable && $address)<p>{{ $address }}</p>@endif
        @endif
        @include('marketplace.partials.maker-order-earnings', ['line'=>$line])
    </div>
    @if($contactable)
        <aside class="od-contact">
            <header>
                <span class="od-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($address,0,1)) }}</span>
                <div><span class="od-label">Customer</span><strong>{{ $address }}</strong></div>
                <a class="od-email" href="mailto:{{ str_replace('%40','@',rawurlencode($address)) }}?subject={{ rawurlencode('Order '.$sale->number) }}" aria-label="Email customer">
                    @include('marketplace.partials.maker-glyph',['glyph'=>'email']) Email
                </a>
            </header>
            <a class="od-chat" data-order-chat href="{{ route('marketplace.public.maker.order-contact',[$sale->id,$maker->id]) }}" aria-label="Contact &amp; order messages">
                @include('marketplace.partials.maker-glyph',['glyph'=>'audience']) Messages &amp; notes
                @include('marketplace.partials.maker-glyph',['glyph'=>'next'])
            </a>
            <div class="od-conversation" hidden></div>
        </aside>
    @endif
</div>
