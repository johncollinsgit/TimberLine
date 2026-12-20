@extends('marketplace.layout')
@section('title', 'Order '.$order->number)
@push('head')
    @vite('resources/js/marketplace-buyer-orders.js')
@endpush
@section('content')<div class="page-shell narrow order-detail"><a href="{{ route('marketplace.public.account.orders') }}" class="back-link">Your orders</a><h1>Order {{ $order->number }}</h1><p>{{ $order->created_at->format('F j, Y') }} · ${{ number_format($order->total_cents/100,2) }} {{ $order->test_mode ? '· Test order' : '' }}</p>@if($order->review_required)<div class="notice">{{ $order->heldForPickupChange() ? 'The market date, location or availability changed. Your payment is recorded and fulfillment is paused. Check your pickup arrangements below.' : 'Payment received. We’re checking your order details before fulfillment.' }}</div>@endif @php($checkoutLines = collect($order->checkout?->snapshot['lines'] ?? [])->keyBy('listing_id'))
@php($shippingOnly = collect($order->shipping_refunds ?? [])->whereNotNull('operation_uuid'))
@if($shippingOnly->isNotEmpty())
    <p>Shipping refunded <strong>${{ number_format(($shippingOnly->sum('amount_cents') + $shippingOnly->sum('tax_cents')) / 100, 2) }}</strong> including ${{ number_format($shippingOnly->sum('tax_cents') / 100, 2) }} tax</p>
@endif
@php($booths = app(\App\Services\Marketplace\EventBooths::class)->forOrders(collect([$order])))
@foreach($order->lines as $line)<section class="panel"><div class="ms-item">
@include('marketplace.partials.sales-image',['photo'=>$order->itemPhoto($line) ?: $line->maker?->avatarUrl()])
<h2>{{ $line->title }}</h2></div><p>Made by @include('marketplace.partials.order-maker', ['maker' => $line->maker]) · Quantity {{ $line->quantity }} {{ $line->refunded_quantity ? '· '.$line->refunded_quantity.' refunded' : '' }}</p>@php($leadTime = $checkoutLines->get($line->listing_id)['lead_time'] ?? null)
@if($line->eventPickup)
    <p id="market-pickup-{{ $line->id }}" style="scroll-margin-top:7rem">Market pickup · @include('marketplace.partials.order-market', ['market' => $line->eventPickup->market, 'name' => $line->eventPickup->terms['market'] ?? null])
        @if(isset($booths[$line->id])) · <strong>{{ $booths[$line->id] }}</strong>@endif
    </p>
@endif
@include('marketplace.partials.order-estimate', ['leadTime' => $leadTime])
@if(empty($order->fulfillment_details['fedex_tracking'][$line->id]))
    <span class="badge">{{ $line->tracking_number && $line->fulfilled_at && $order->group_key === 'shipping' ? 'Handoff reported by maker' : ucfirst($line->fulfillment_status) }}</span>
@endif
@if(!empty($order->fulfillment_details['fedex_tracking'][$line->id]))
@foreach($order->fulfillment_details['fedex_tracking'][$line->id] as $package)
    <p><span>{{ \App\Services\Marketplace\MarketplaceLabels::trackingLabel($package['status'] ?? null) }}</span>
                            <a class="text-link" href="{{ $package['url'] }}" rel="noreferrer">Track FedEx {{ $package['number'] }}</a></p>
@endforeach
@elseif($line->tracking_number)<p>Tracking: @if($line->tracking_url && str_starts_with($line->tracking_url,'https://'))<a href="{{ $line->tracking_url }}" rel="noopener noreferrer">{{ $line->tracking_number }}</a>@else{{ $line->tracking_number }}@endif</p>@endif @if($order->group_key !== 'shipping')@php($pickup=$order->pickupDetails())<p>{{ $pickup['name'] }}<br>{{ $pickup['address'] ?? '' }}</p><p>{{ $pickup['instructions'] }}</p>@if($order->canShowPickupCode($line))<div class="buyer-token" id="pickup-code-{{ $line->id }}">@include('marketplace.pickup.code', ['line' => $line])</div>@endif @endif @include('marketplace.pickup.order', ['pickupRecord' => $line->eventPickup])
@include('marketplace.partials.store-order-status', ['checkoutId' => $order->checkout_id,'makerId' => $line->maker_id])
@include('marketplace.returns.buyer')</section>@endforeach
@foreach($order->lines->pluck('eventPickup.market')->filter()->unique('id') as $visit)
    @if($visit->status === 'published' && !$visit->superseded_by_market_id && $visit->ends_at->isFuture())
        <p><a class="button secondary" href="{{ route('marketplace.public.markets.shop',$visit->slug) }}">Shop more makers at {{ $visit->name }}</a></p>
    @endif
@endforeach
@if($order->status === 'paid' && !$order->test_mode && !$order->review_required)
    <section id="order-messages" class="panel mm-main">
        <h2>Order messages</h2>
        @foreach($order->lines->unique('maker_id') as $item)
            @if($item->maker?->status === 'approved')
                <div class="od-card">
                    @include('marketplace.partials.buyer-chat', ['seller'=>$item->maker, 'purchaseId'=>$order->id])
                </div>
            @endif
        @endforeach
    </section>
@endif
@include('marketplace.partials.order-feedback')
<p><a href="/policies/return">Marketplace return policy</a></p></div>@endsection
