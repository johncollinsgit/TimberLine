@extends('managed-website.store-layout')
@section('store-content')
@include('managed-website.shipping-readiness-notice')
@include('managed-website.checkout-attempt')
@if(data_get($site->settings, 'theme_key') === 'sawyer-naturals')
@include('managed-website.sawyer.cart')
@else
<section class="store-shell">@if($errors->any())<p class="store-notice" role="alert">{{ $errors->first() }}</p>@endif<div class="store-heading"><h1>Your cart</h1><a href="{{ route('managed-website.store.index') }}">Continue shopping</a></div>@if(session('cart_status'))<p class="store-notice">{{ session('cart_status') }}</p>@endif<div class="store-cart">@forelse($cart->items as $item)<div><strong>{{ $item->variant->product->title }}</strong><span>{{ $item->quantity }} × ${{ number_format($item->variant->price_cents / 100, 2) }}</span><form method="POST" action="{{ route('managed-website.store.cart.lines.update', ['item' => $item->id]) }}" style="margin:12px 0">@csrf<label>Quantity <input type="number" name="quantity" min="0" max="20" value="{{ $item->quantity }}" aria-label="Quantity for {{ $item->variant->product->title }}" style="width:75px;padding:8px"></label><button type="submit">Update</button><small> Use 0 to remove.</small></form></div>@empty<p class="store-empty">Your cart is empty.</p>@endforelse</div>@if($cart->items->isNotEmpty() && !($checkoutAttempt ?? null))<form id="website-checkout" class="store-checkout" method="POST" action="{{ route('managed-website.store.checkout') }}">@csrf
@include('managed-website.shop-pay-option')<h2>Checkout</h2><label>Name<input required name="name"></label><label>Email<input required type="email" name="email"></label><label>Phone<input name="phone"></label>
@php
    $methods = $fulfillmentMethods ?? ['pickup', 'ship', 'local_delivery'];
    $canShip = in_array('ship', $methods, true) && $shippingEnabled && !($requiresFreight ?? false) && ($missingShippingWeights ?? collect())->isEmpty();
    $deliveryAvailable = $canShip || in_array('pickup', $methods, true) || in_array('local_delivery', $methods, true);
@endphp
@if($deliveryAvailable)
    <label>Fulfillment<select name="fulfillment_method" required>
        @if(in_array('pickup', $methods, true))<option value="pickup">Local pickup</option>@endif
        @if($canShip)<option value="ship">Ship to a US address</option>@endif
        @if(in_array('local_delivery', $methods, true))<option value="local_delivery">Manual local delivery</option>@endif
    </select></label>
    @if($canShip || in_array('local_delivery', $methods, true))@include('managed-website.shipping-fields')@endif
@else
    <p>Shipping is unavailable for this cart. Contact the store for help.</p>
@endif
<label>Preferred service time (if applicable)<input name="preferred_at" placeholder="Tuesday morning"></label><label>Order notes<textarea name="notes"></textarea></label><button class="store-button" type="submit" @disabled(!$checkoutReady || !$deliveryAvailable)>Continue to secure payment</button><p>Taxes and final totals are calculated at secure checkout.</p></form>@endif</section>
@endif
@endsection
