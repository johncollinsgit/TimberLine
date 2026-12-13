@extends('marketplace.layout')
@section('title', 'Your bag')
@section('content')
<div class="page-shell narrow"><span class="eyebrow">GOOD FINDS, ALL TOGETHER.</span><h1>Your bag.</h1>@php($checkoutCount = count($groups) + count($shopGroups ?? []))
@if($checkoutCount > 1)
    <div class="notice">
        Your bag has {{ $checkoutCount }} checkout groups.
        @if(!empty($shopGroups))Pay each connected shop directly.@endif
        @if(!empty($groups))Shipping and each pickup location are paid separately.@endif
        Your other items stay here after each purchase.
    </div>
@endif
@include('marketplace.partials.hosted-shop-bag', ['shopGroups' => $shopGroups ?? []])
@foreach($groups as $group)<section class="panel"><div class="heading-row"><h2>{{ $group['label'] }}</h2><span>{{ count($group['lines']) }} {{ \Illuminate\Support\Str::plural('item',count($group['lines'])) }}</span></div>@foreach($group['lines'] as $entry)<div class="cart-line">@if($entry['listing']->images)<img src="{{ $entry['listing']->images[0] }}" alt="">@endif<div><a href="/products/{{ $entry['listing']->slug }}"><strong>{{ $entry['listing']->title }}</strong></a><p>{{ $entry['listing']->maker->name }} · Qty {{ $entry['quantity'] }}</p><form action="/cart/remove" method="post">@csrf<input type="hidden" name="key" value="{{ $entry['key'] }}"><button class="text-button">Remove</button></form></div><strong>${{ number_format($entry['listing']->price_cents*$entry['quantity']/100,2) }}</strong></div>@endforeach<div class="cart-total"><span>Items subtotal</span><strong>${{ number_format($group['subtotal_cents']/100,2) }}</strong></div>@if(($rated ?? false) && $group['key'] === 'shipping' && $checkoutReady)
@include('marketplace.partials.fedex-quote')
@else
<p class="fine-print">Shipping and taxes calculated at checkout. No account needed.</p><form action="/checkout" method="post">@csrf<input type="hidden" name="group" value="{{ $group['key'] }}"><input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}"><button class="button wide" @disabled(!$checkoutReady)>{{ $checkoutReady ? 'Continue to secure checkout' : 'Checkout opens soon' }}</button></form>@if($checkoutReady && ($shopPayReady ?? false))<form action="/checkout" method="post" class="section-box">@csrf<input type="hidden" name="group" value="{{ $group['key'] }}"><input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="payment_method" value="shop_pay"><button class="button wide secondary">Continue with Shop Pay</button></form>@endif@if($checkoutReady && config('marketplace.checkout_provider')==='everbranch' && app(\App\Services\Marketplace\MarketplacePayPal::class)->ready())<form action="/checkout" method="post" class="section-box">@csrf<input type="hidden" name="group" value="{{ $group['key'] }}"><input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="payment_method" value="paypal"><button class="button wide secondary">Continue with PayPal</button></form>@endif<p class="payment-note">Choose from the payment methods available to you at checkout, including supported express wallets and cards.</p>@endif</section>@endforeach @if(empty($groups) && empty($shopGroups))<div class="empty-state"><img src="/images/marketplace/markets-makers-mark.png?v=tent" width="56" height="56" alt=""><h2>A little room for something good.</h2><p>Your bag is empty. Let’s find something made for you.</p><a class="button" href="/shop">Explore the goods</a></div>@endif</div>
@if(count($groups))
    <p class="page-shell narrow fine-print">Markets &amp; Makers by Evergrove Software LLC collects your payment. Each maker fulfills their items and handles returns. <a href="/policies/return">Return policy</a></p>
@endif
@endsection
