@extends('managed-website.store-layout')
@section('store-content')
@php
    $publishedSettings = $storeSettings ?? $site->publishedSiteVersion?->settings ?? $site->settings;
    $sawyer = data_get($publishedSettings, 'theme_key') === 'sawyer-naturals';
    $mediaUrls = app(\App\Services\ManagedWebsite\WebsiteMediaUrls::class);
    $subtotal = $cart->items->sum(fn ($item) => $item->quantity * $item->variant->price_cents);
    $money = static fn ($cents) => '$'.number_format($cents / 100, 2);
    $methods = $fulfillmentMethods ?? ['pickup', 'ship', 'local_delivery'];
    $canShip = in_array('ship', $methods, true) && $shippingEnabled && !($requiresFreight ?? false) && ($missingShippingWeights ?? collect())->isEmpty();
    $options = array_filter([
        'pickup' => in_array('pickup', $methods, true) ? 'Local pickup' : null,
        'ship' => $canShip ? 'Ship to a US address' : null,
        'local_delivery' => in_array('local_delivery', $methods, true) ? 'Local delivery' : null,
    ]);
    $fieldValue = static fn (string $key) => is_string(old($key)) ? old($key) : '';
    $selected = isset($options[$fieldValue('fulfillment_method')]) ? $fieldValue('fulfillment_method') : array_key_first($options);
    $pending = (bool) ($checkoutAttempt ?? null);
@endphp
<link rel="stylesheet" href="{{ asset('css/website-cart.css') }}?v=1">
<div @class(['eb-cart', 'eb-cart--sawyer' => $sawyer, 'eb-cart--empty' => $cart->items->isEmpty()])>
    <section aria-labelledby="cart-title">
        <header class="cart-heading">
            <h1 id="cart-title">{{ $sawyer ? 'Your bag' : 'Your cart' }}</h1>
            <a href="{{ route('managed-website.store.index') }}" data-return-link>Continue shopping</a>
        </header>
        @if(session('cart_status'))<p class="cart-status" role="status">{{ session('cart_status') }}</p>@endif
        @if($errors->any())<p class="cart-error" role="alert">{{ $errors->first() }}</p>@endif
        @forelse($cart->items as $item)
            @php
                $variant = $item->variant;
                $product = $variant->product;
                $photo = $mediaUrls->forSite($site, data_get($product->media, '0'));
                $variantName = in_array($variant->title, ['Default', 'Default Title', ''], true) ? '' : $variant->title;
            @endphp
            <article class="cart-line">
                @if($photo)<img src="{{ $photo }}" width="66" height="66" alt="">@endif
                <div class="cart-name">
                    <a href="{{ route('managed-website.store.products.show', ['handle' => $product->handle, 'variant' => $variant->id]) }}">{{ $product->title }}</a>
                    <small>{{ $variantName ? $variantName.' · ' : '' }}{{ $item->quantity }} × {{ $money($variant->price_cents) }}</small>
                </div>
                <strong>{{ $money($item->quantity * $variant->price_cents) }}</strong>
                @unless($pending)
                    <form class="cart-quantity" method="POST" action="{{ route('managed-website.store.cart.lines.update', ['item' => $item->id]) }}">
                        @csrf
                        <label>Qty <input type="number" inputmode="numeric" name="quantity" min="0" max="20" required value="{{ $item->quantity }}" aria-label="Quantity for {{ $product->title }} {{ $variantName }}"></label>
                        <button type="submit">Update</button>
                        <button class="cart-remove" type="submit" name="quantity" value="0" formnovalidate>Remove</button>
                    </form>
                @endunless
            </article>
        @empty
            <p>{{ $sawyer ? 'Your bag is empty.' : 'Your cart is empty.' }}</p>
        @endforelse
        @if($cart->items->isNotEmpty())
            <div class="cart-total"><strong>Subtotal</strong><strong>{{ $money($subtotal) }}</strong></div>
        @endif
    </section>
    @if($cart->items->isNotEmpty())
        <section class="cart-checkout" aria-label="Checkout">
            @if($pending)
                @include('managed-website.checkout-attempt')
            @elseif(!$checkoutReady)
                <p role="status">Online checkout is unavailable. Your items are saved in this browser.</p>
            @else
                <h2>Checkout</h2>
                @if($shippingEnabled)
                    @include('managed-website.shipping-readiness-notice')
                @endif
                @if(!$options)
                    <p role="status">Shipping is unavailable for this cart. Contact the store for help.</p>
                @else
                    @include('managed-website.checkout-fields')
                @endif
            @endif
        </section>
    @endif
</div>
@endsection
