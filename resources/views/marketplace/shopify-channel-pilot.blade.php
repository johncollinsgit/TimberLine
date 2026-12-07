@extends('marketplace.layout')
@section('title', 'Private Shopify channel')
@section('content')
<div class="page-shell narrow">
    <a class="text-link" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">← Maker workspace</a>
    <h1>Private Shopify channel</h1>
    <p>{{ $maker->name }} · {{ $store->shop_domain }}</p>
    <section class="panel">
        <h2>Imported product</h2>
        @if($variant)
            <h3>{{ $variant['title'] }}</h3>
            <p>{{ $variant['variant'] }} · {{ $variant['sku'] }} · USD {{ number_format($variant['price_cents']/100, 2) }}</p>
            <p>Private draft. The title and price refresh from Shopify each time you open this page.</p>
        @elseif($catalogUnavailable)
            <p>Shopify could not confirm the selected private draft SKU. Its current product details are unavailable.</p>
        @else
            <p>Import the selected private draft SKU from your retail store. It will be visible here to authorized maker owners.</p>
            <form method="post" action="{{ route('marketplace.public.channel-pilot.import', $maker->id) }}">@csrf<button class="button">Import private variant</button></form>
        @endif
    </section>
    <section class="panel">
        <h2>Test order</h2>
        @if($receipt?->status === 'completed')
            <p>Shopify confirmed {{ $receipt->result['name'] }} for $0.00.</p>
            <p>{{ $shipping ? 'Everbranch Shipping received the retail order.' : 'Waiting for the retail order import into Everbranch Shipping.' }}</p>
        @elseif($receipt || ($variant && $variant['price_cents'] === 0 && config('marketplace.shopify_channel_pilot.order_enabled')))
            <p>The pilot creates one unfulfilled $0 Shopify test order. It has no customer, shipment or payment transaction.</p>
            <form method="post" action="{{ route('marketplace.public.channel-pilot.handoff', $maker->id) }}">@csrf<button class="button">{{ $receipt ? 'Reconcile original order' : 'Create $0 test order' }}</button></form>
        @else
            <p>Order handoff is available after the private SKU is imported and the Shopify sales channel is enabled for testing.</p>
        @endif
    </section>
</div>
@endsection
