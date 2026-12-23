@extends('marketplace.layout')
@section('title', 'Order '.$order->number)
@push('head')
    @vite('resources/js/marketplace-buyer-orders.js')
    @if($itemReviews->isNotEmpty())<link rel="stylesheet" href="/images/marketplace/basket/reviews.css">@endif
    @if($basketPreview ?? false)
        <link rel="stylesheet" href="/images/marketplace/basket/orders.css">
    @endif
@endpush
@section('content')
@php
    $checkoutLines = collect($order->checkout?->snapshot['lines'] ?? [])->keyBy('listing_id');
    $shippingOnly = collect($order->shipping_refunds ?? [])->whereNotNull('operation_uuid');
    $booths = app(\App\Services\Marketplace\EventBooths::class)->forOrders(collect([$order]));
    $isPickup = str_starts_with($order->group_key, 'pickup:');
    $compactReceipt = ($basketPreview ?? false) && ($isPickup || $shopAgain);
    $pickup = $isPickup ? $order->pickupDetails() : [];
    $savedLocation = !empty($order->fulfillment_details['pickup']) || !empty($order->checkout?->snapshot['pickup']);
    $lines = $isPickup ? $order->lines->sortByDesc(fn ($line) => $order->canShowPickupCode($line)) : $order->lines;
@endphp
<div @class(['page-shell narrow order-detail', 'pickup-receipt' => $isPickup, 'mb-receipt' => $compactReceipt])>
<header class="receipt-heading">
    <div><h1>Order {{ $order->number }}</h1>
        @if($compactReceipt)<span>{{ $order->created_at->copy()->timezone('America/New_York')->format('M j, Y') }}{{ $order->test_mode ? ' · Test order' : '' }}</span>@endif
    </div>
    <a href="{{ route('marketplace.public.account.orders') }}">All orders</a>
</header>
@if($compactReceipt)
<div class="mb-order-layout">
<div class="mb-fulfillment">
@else
<p>{{ $order->created_at->copy()->timezone('America/New_York')->format('M j, Y') }} · ${{ number_format($order->total_cents/100,2) }} {{ $order->test_mode ? '· Test order' : '' }}</p>
@endif
@if($order->review_required)
    <div class="notice">{{ $order->heldForPickupChange() ? 'The market date, location or availability changed. Your payment is recorded and fulfillment is paused. Check your pickup arrangements below.' : 'Payment received. We’re checking your order details before fulfillment.' }}</div>
@endif
@if($shippingOnly->isNotEmpty())
    <p>Shipping refunded <strong>${{ number_format(($shippingOnly->sum('amount_cents') + $shippingOnly->sum('tax_cents')) / 100, 2) }}</strong> including ${{ number_format($shippingOnly->sum('tax_cents') / 100, 2) }} tax</p>
@endif
@foreach($lines as $line)
@php
    $leadTime = $checkoutLines->get($line->listing_id)['lead_time'] ?? null;
    $shipBy = \App\Services\Marketplace\MakerShippingSetup::shipBy($order->checkout, $checkoutLines->get($line->listing_id));
    $ready = $order->canShowPickupCode($line);
    $refunded = $line->fullyRefunded();
    $collected = $isPickup && !$refunded && $line->collectedAtPickup();
    $option = $order->itemOption($line);
    $activePickup = $isPickup && !$order->review_required && $order->status === 'paid'
        && $line->quantity > $line->refunded_quantity && !$line->fulfilled_at
        && (!$line->eventPickup || $line->eventPickup->status === 'reserved');
@endphp
<section class="panel" id="pickup-item-{{ $line->id }}">
@if($pickupItem?->id === $line->id && !$ready)
    <p class="pickup-code-ended">Pickup code no longer available.</p>
@endif
@if($ready)
    <div class="pickup-pass">
        <strong>Ready for pickup</strong>
        <div class="buyer-token" id="pickup-code-{{ $line->id }}">@include('marketplace.pickup.code', ['line' => $line])</div>
    </div>
@elseif($refunded)
    <strong class="badge receipt-refunded">Refunded</strong>
@elseif($collected)
    <strong class="badge">Collected</strong>
@endif
@if($compactReceipt)
<div class="mb-purchase">
    @include('marketplace.partials.sales-image', ['photo'=>$order->itemPhoto($line) ?: $line->maker?->avatarUrl()])
    <div>
        <h2>{{ $line->title }}</h2>
        @if($option)<span>{{ $option }}</span>@endif
        @include('marketplace.partials.order-maker', ['maker' => $line->maker])
        <span>{{ $line->quantity }} × ${{ number_format($line->unit_price_cents/100, 2) }}{{ $line->refunded_quantity && !$refunded ? ' · '.$line->refunded_quantity.' refunded' : '' }}</span>
    </div>
    <strong>${{ number_format(($line->quantity * $line->unit_price_cents - $line->discount_cents)/100, 2) }}</strong>
</div>
@else
<div class="ms-item">
@include('marketplace.partials.sales-image',['photo'=>$order->itemPhoto($line) ?: $line->maker?->avatarUrl()])
<h2>{{ $line->title }}</h2></div>
<p>@if($option){{ $option }} · @endif Made by @include('marketplace.partials.order-maker', ['maker' => $line->maker]) · Quantity {{ $line->quantity }} {{ $line->refunded_quantity && !$refunded ? '· '.$line->refunded_quantity.' refunded' : '' }}</p>
@endif
@if($line->eventPickup)
    <p id="market-pickup-{{ $line->id }}" style="scroll-margin-top:7rem">Market pickup · @include('marketplace.partials.order-market', ['market' => $line->eventPickup->market, 'name' => $line->eventPickup->terms['market'] ?? null])
        @if(isset($booths[$line->id])) · <strong>{{ $booths[$line->id] }}</strong>@endif
    </p>
@endif
@if((!$isPickup && (!$compactReceipt || filled($leadTime))) || ($activePickup && !$ready && filled($leadTime)))
    @include('marketplace.partials.order-estimate', ['leadTime' => $leadTime, 'shipBy' => $shipBy])
@endif
@if(empty($order->fulfillment_details['fedex_tracking'][$line->id]) && !$refunded && !$collected && !($isPickup && $line->fulfillment_status === 'ready'))
    <span class="badge">{{ match (true) {
        $activePickup && $line->fulfillment_status === 'unfulfilled' => 'Not ready yet',
        $line->tracking_number && $line->fulfilled_at && $order->group_key === 'shipping' => 'Handoff reported by maker',
        $shipBy && !$order->review_required && $line->fulfillment_status === 'unfulfilled' => 'Preparing to ship',
        default => ucfirst($line->fulfillment_status),
    } }}</span>
@endif
@if(!empty($order->fulfillment_details['fedex_tracking'][$line->id]))
@foreach($order->fulfillment_details['fedex_tracking'][$line->id] as $package)
    <div class="receipt-shipment">
        <div>
            <span>{{ \App\Services\Marketplace\MarketplaceLabels::trackingLabel($package['status'] ?? null) }}</span>
            @include('marketplace.partials.first-carrier-scan', ['scanAt' => $package['first_carrier_scan_at'] ?? null])
        </div>
        <a class="button secondary compact" href="{{ $package['url'] }}" rel="noreferrer">Track FedEx<span class="sr-only"> {{ $package['number'] }}</span></a>
    </div>
@endforeach
@elseif($line->tracking_number)<p>Tracking: @if($line->tracking_url && str_starts_with($line->tracking_url,'https://'))<a href="{{ $line->tracking_url }}" rel="noopener noreferrer">{{ $line->tracking_number }}</a>@else{{ $line->tracking_number }}@endif</p>@endif
@php
    $studio = $ready && $activePickup && $savedLocation ? app(\App\Services\Marketplace\StudioPickup::class)->forReadyLine($order, $line) : null;
@endphp
@if($isPickup && (filled($pickup['name'] ?? null) || filled($pickup['address'] ?? null)))
    <p class="pickup-place">
        @if($compactReceipt && $collected)<small>Picked up at</small>@endif
        @unless($activePickup || $collected)<small>Original pickup</small>@endunless
        @if(filled($pickup['name'] ?? null))<strong>{{ $pickup['name'] }}</strong>@endif
        {{ $pickup['address'] ?? '' }}
    </p>
    @if($ready && $activePickup && $savedLocation && filled($pickup['address'] ?? null))
        @if(filled($studio['hours'] ?? null) || filled($studio['closure'] ?? null))
            <p>{{ $studio['hours'] }}@if($studio['closure']){{ $studio['hours'] ? ' · ' : '' }}<strong>Closed {{ $studio['closure'] }}</strong>@endif</p>
        @endif
        <a class="button pickup-directions" rel="noreferrer" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($pickup['address']) }}">Directions</a>
    @endif
@endif
@if($activePickup && filled($pickup['instructions'] ?? null))
    @php
        $instructions = $pickup['instructions'];
        if ($ready) {
            if ($studio) {
                $instructions = preg_replace('/^Wait for your ready notice and bring your pickup code\./i', 'Bring your pickup code.', $instructions);
                // The original studio template embedded the schedule. Keep custom arrival instructions.
                $instructions = preg_replace('/ Regular pickup is (?:[^.!?\r\n]|[ap]\.m\.)+\.(?= Check [^\r\n]+ on Google Maps for holiday hours\.)/i', '', $instructions);
            }
            // Keep the maker's arrival instructions, omitting only pre-pickup reminders.
            $instructions = trim(preg_replace('/(?:^|(?<=[.!?])\s+)(?:please )?wait for (?:your )?(?:ready notice|pickup confirmation|confirmation)(?: before visiting)?(?:[.!]|$)/i', ' ', $instructions));
        }
    @endphp
    @if(filled($instructions))<p class="preserve-lines">{{ $instructions }}</p>@endif
@endif
@include('marketplace.pickup.order', ['pickupRecord' => $line->eventPickup])
@include('marketplace.partials.store-order-status', ['checkoutId' => $order->checkout_id,'makerId' => $line->maker_id])
@if($item = $itemReviews->get($line->id))
    <div @class(['review-actions', 'review-pair' => $compactReceipt && $line->returns->isEmpty() && $line->refunded_quantity < $line->quantity])>
        @php
            $reviewAction = match (true) {
                $item['review'] !== null => 'Your review',
                $item['draft'] && $item['eligible'] => 'Continue review',
                $item['draft'] => 'Manage draft',
                default => 'Review item',
            };
        @endphp
        <a href="{{ route('marketplace.public.reviews.show', [$order->id, $line->id]) }}">{{ $reviewAction }}<span class="sr-only"> · {{ $line->title }}</span></a>
        @include('marketplace.returns.buyer', ['reviewPair' => $compactReceipt && $line->returns->isEmpty()])
    </div>
    @if($item['stamp'])<small class="review-stamp">Review stamp earned · Private</small>@endif
@else
    @include('marketplace.returns.buyer')
@endif
</section>@endforeach
@if($compactReceipt)
</div>
<div class="mb-order-summary">
    <section class="mb-totals" aria-label="Payment">
        <h2>Payment</h2>
        <div><span>Subtotal</span><span>${{ number_format($order->merchandise_cents/100, 2) }}</span></div>
        @if($order->discount_cents)
            <div><span>Discount</span><span>−${{ number_format($order->discount_cents/100, 2) }}</span></div>
        @endif
        @if($order->shipping_cents)
            <div><span>Shipping</span><span>${{ number_format($order->shipping_cents/100, 2) }}</span></div>
        @endif
        <div><span>Tax</span><span>${{ number_format($order->tax_cents/100, 2) }}</span></div>
        <div><strong>{{ $order->lines->sum('refunded_quantity') || $shippingOnly->isNotEmpty() ? 'Original total' : 'Total paid' }}</strong><strong>${{ number_format($order->total_cents/100, 2) }}</strong></div>
    </section>
    @if(!empty($progress))
        @include('marketplace.partials.pickup-progress')
    @elseif($shopAgain)
        <a class="button wide" href="{{ route('marketplace.public.account.shop-again', $order->id) }}">Shop again</a>
    @endif
</div>
<div class="mb-order-care">
@elseif(!empty($progress))
    @include('marketplace.partials.pickup-progress')
@elseif($shopAgain)
    <a class="button" href="{{ route('marketplace.public.account.shop-again', $order->id) }}">Shop again</a>
@endif
@foreach($order->lines->reject->fullyRefunded()->pluck('eventPickup.market')->filter()->unique('id') as $visit)
    @if($visit->status === 'published' && !$visit->superseded_by_market_id && $visit->ends_at->isFuture())
        <p><a class="button secondary" href="{{ route('marketplace.public.markets.shop',$visit->slug) }}">Shop more makers at {{ $visit->name }}</a></p>
    @endif
@endforeach
@if($order->status === 'paid' && !$order->test_mode && !$order->review_required)
    @if($compactReceipt)<h2>Order help</h2>@endif
    <section id="order-messages" class="mm-main" aria-label="Order messages">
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
<a class="receipt-returns" href="/policies/return">Return policy</a>
@if($compactReceipt)
    </div>
    </div>
@endif
</div>
@endsection
