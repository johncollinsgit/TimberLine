@extends('managed-website.store-layout')
@section('store-content')
@php
    $paymentLabel = match ($order->payment_status) {
        'paid' => 'Payment received.',
        'payment_review', 'paid_review' => 'Payment under review. Please don’t pay again.',
        'pending' => 'Payment confirmation pending.',
        default => str($order->payment_status)->headline().'.',
    };
    $handoff = \App\Services\ManagedWebsite\WebsiteOrderNotificationService::handoffMessage($order);
    if (!$handoff && $order->payment_status === 'paid' && $order->fulfillment_status === 'unfulfilled' && !$order->cancelled_at && $order->order_status !== 'cancelled') {
        $handoff = match ($order->fulfillment_method) {
            'pickup' => 'Check here for pickup updates.',
            'local_delivery' => 'Check here for delivery updates.',
            default => null,
        };
    }
@endphp
@if(data_get($storeSettings ?? $site->publishedSiteVersion?->settings ?? $site->settings, 'theme_key') === 'sawyer-naturals')
@include('managed-website.sawyer.order')
@else
<section class="store-shell store-order">
    <p class="store-order__eyebrow">{{ $order->payment_status === 'paid' ? 'THANK YOU' : 'ORDER STATUS' }}</p>
    <h1>Order <span>{{ $order->number }}</span></h1>
    <p class="store-order__status"><strong>{{ $paymentLabel }}</strong> {{ $handoff }}</p>
    <section class="store-order__summary" aria-label="Order summary">
        @foreach($order->lines as $line)
            <div class="store-order__item">
                <div class="store-order__details">
                    <strong>{{ $line->title }}</strong>
                    @if(!in_array(data_get($line->snapshot, 'variant_title'), [null, '', 'Default', 'Default Title'], true))
                        <span>{{ data_get($line->snapshot, 'variant_title') }}</span>
                    @endif
                    <span>{{ $line->quantity }} × ${{ number_format($line->unit_price_cents / 100, 2) }}</span>
                </div>
                <strong class="store-order__amount">${{ number_format($line->line_total_cents / 100, 2) }}</strong>
            </div>
        @endforeach
        @if($order->discount_cents > 0)
            <div class="store-order__charge">
                <span>{{ $order->source === 'native' ? 'Reward credit' : 'Discount' }}</span>
                <span class="store-order__amount">−{{ '$'.number_format($order->discount_cents / 100, 2) }}</span>
            </div>
        @endif
        @if($order->tax_cents > 0)
            <div class="store-order__charge">
                <span>Tax</span>
                <span class="store-order__amount">${{ number_format($order->tax_cents / 100, 2) }}</span>
            </div>
        @endif
        @if($order->shipping_cents > 0)
            <div class="store-order__charge">
                <span>Shipping</span>
                <span class="store-order__amount">${{ number_format($order->shipping_cents / 100, 2) }}</span>
            </div>
        @endif
        <div class="store-order__total">
            <strong>Total</strong>
            <strong class="store-order__amount">${{ number_format($order->total_cents / 100, 2) }}</strong>
        </div>
    </section>
    <div class="store-order__actions">
        <a class="store-button" href="{{ route('managed-website.store.index') }}">Return to shop</a>
    </div>
    @include('managed-website.shipment-progress')
</section>
@endif
@endsection
