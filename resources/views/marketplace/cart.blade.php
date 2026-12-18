@extends('marketplace.layout')
@section('title', 'Your bag')
@push('head')
<style>
.page-shell.bag{max-width:730px;padding:12px 12px 24px;min-height:0;overflow-wrap:anywhere}
.market-public-site:has(.bag.page-shell) .notice:not(.error){margin:6px auto 0;padding:6px 12px;font-size:14px;max-width:min(706px,calc(100% - 24px));line-height:1.3}
.bag h1{font-size:26px;margin:0 0 8px}
.bag .panel{padding:12px 14px;margin:10px 0}
.bag .heading-row{flex-wrap:wrap;gap:4px}
.bag .heading-row h2{font-size:21px;margin:0}
.bag .heading-row>span{display:block;font-size:14px}
.bag .cart-line{display:flex;gap:10px;padding:10px 0 0;align-items:flex-start}
.bag .cart-line>img{height:56px;width:52px;border-radius:8px}
.bag .cart-line>div{min-width:0}
.bag .cart-line>strong,.bag .cart-line>div>a{font-size:15px}
.bag .cart-line p,.bag .subline,.bag .option p{margin:2px 0;line-height:1.35;font-size:14px}
.bag .cart-total{margin:10px 0 4px}
.bag .text-button,.bag .change summary,.bag .together summary{min-height:44px;display:inline-flex;align-items:center;justify-content:center;text-decoration:underline;text-underline-offset:3px;list-style:none;font-size:14px;color:#24533e}
.bag .text-button{padding:0 1px}
.bag .change,.bag .together{padding:0;border:0;flex:1}
.bag summary::-webkit-details-marker,.bag .change summary:after,.bag .together summary:after{display:none}
.bag .line-controls{display:flex;align-items:start;gap:12px;justify-content:space-between}
.bag .cart-line:has(.change[open]){flex-wrap:wrap}
.bag .cart-line:has(.change[open])>div{order:2;flex-basis:100%}
.bag .cart-line:has(.change[open])>strong{margin-left:auto}
.bag .line-controls:has([open]){flex-wrap:wrap;gap:0}
.bag .line-controls:has([open]) details {min-width:100%}
.bag .option{padding:8px 10px;border:1px solid #d8e1d7;border-radius:10px;margin:0 0 6px;font-size:15px;background:#f7f9f5}
.bag .option label{font-size:14px;min-height:44px;align-items:center}
.bag .option input{flex:none}
.bag .option .button,.bag .panel>.button,.bag .panel>form .button{min-height:44px;padding:8px 12px;font-size:15px}
.bag .change .option p{font-size:14px;line-height:1.35;margin:4px 0}
.bag .fine-print{margin:6px 0;line-height:1.4;font-size:13px}
.bag .panel>.section-box{margin:5px 0 0;padding:0;border:0}
</style>
@endpush
@section('content')
<div class="page-shell bag">
<h1>Your bag</h1>
@php $checkoutCount = count($groups) + count($shopGroups ?? []); @endphp
@if($checkoutCount > 1)
    <p class="subline">{{ $checkoutCount }} checkout groups · Pay separately for shipping, each pickup and each connected shop.</p>
@endif
@if(!empty($delivery['together']))
    <details class="together">
        <summary>{{ empty($shopGroups) ? 'Pick up everything at one market' : 'Combine marketplace pickups' }}</summary>
        @foreach($delivery['together'] as $choice)
            @include('marketplace.partials.bag-choice')
        @endforeach
    </details>
@endif
@include('marketplace.partials.hosted-shop-bag', ['shopGroups' => $shopGroups ?? []])
@foreach($groups as $group)
    @php
        $shipping = $group['key']==='shipping';
        $units = array_sum(array_column($group['lines'],'quantity'));
        $first = $delivery['items'][$group['lines'][0]['key']]['current'] ?? null;
        $blocked = isset($delivery['blocked'][$group['key']]);
    @endphp
    <section class="panel">
        <div class="heading-row">
            <h2>{{ $shipping ? 'Ship to you' : 'Pickup · '.($first['title'] ?? $group['label']) }}</h2>
            <span>{{ $units }} {{ Str::plural('item',$units) }}</span>
        </div>
        @if(isset($first['window']))<p class="subline">{{ $first['window'] }}</p>@endif
        @if(isset($first['address']))<p class="subline">{{ $first['address'] }}</p>@endif
        @if(!$shipping && !empty($first['market_slug']) && !$blocked)
            <p><a class="text-link" href="{{ route('marketplace.public.markets.shop', $first['market_slug']) }}">Shop more makers at {{ $first['title'] }}</a></p>
        @endif
        @foreach($group['lines'] as $entry)
            @php($item=$entry['listing'])
            @php($row=$delivery['items'][$entry['key']])
            <div class="cart-line">
                @if($item->images)<img src="{{ $item->images[0] }}" alt="" onerror="this.remove()">@endif
                <div>
                    <a href="/products/{{ $item->slug }}"><strong>{{ $item->title }}{{ $item->variant_label ? ' · '.$item->variant_label : '' }}</strong></a>
                    <p>{{ $item->maker->name }} · Qty {{ $entry['quantity'] }}</p>
                    @if($estimate=\App\Services\Marketplace\MakerShippingSetup::prepEstimate($item))<p>Prep · {{ $estimate }}</p>@endif
                    @if(isset($row['current']['cutoff']))<p>Reserve by {{ $row['current']['cutoff'] }}</p>@endif
                    @if($row['review'])<p role="alert">Review delivery. This selection changed or sold out.</p>@endif
                    <div class="line-controls">
                        @if($row['options'] || isset($row['current']['terms']))
                            <details class="change">
                                <summary>{{ $row['options'] ? ($shipping ? 'Pickup options' : 'Change delivery') : 'Pickup terms' }}</summary>
                                @if(isset($row['current']['terms']) && !$row['review'])<p>{{ $row['current']['terms'] }}</p>@endif
                                @foreach($row['options'] as $choice)
                                    @include('marketplace.partials.bag-choice')
                                @endforeach
                            </details>
                        @elseif(!$delivery['viewer'] && $item->pickup_location_ids)
                            <a class="text-link" href="/products/{{ $item->slug }}">Sign in for market pickup</a>
                        @endif
                        <form action="/cart/remove" method="post">@csrf<input type="hidden" name="key" value="{{ $entry['key'] }}"><button class="text-button">Remove</button></form>
                    </div>
                </div>
                <strong>${{ number_format($item->price_cents*$entry['quantity']/100,2) }}</strong>
            </div>
        @endforeach
        <div class="cart-total"><span>Items subtotal</span><strong>${{ number_format($group['subtotal_cents']/100,2) }}</strong></div>
        @if($blocked)
            <p class="fine-print">Choose an available option or remove the affected item to continue.</p>
        @elseif(($rated ?? false) && $shipping && $checkoutReady)
            @include('marketplace.partials.shipping-quote')
        @else
            <form action="/checkout" method="post">@csrf<input type="hidden" name="group" value="{{ $group['key'] }}"><input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}"><button class="button wide" @disabled(!$checkoutReady)>{{ $checkoutReady ? 'Continue to secure checkout' : 'Checkout opens soon' }}</button></form>@if($checkoutReady && ($shopPayReady ?? false))<form action="/checkout" method="post" class="section-box">@csrf<input type="hidden" name="group" value="{{ $group['key'] }}"><input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="payment_method" value="shop_pay"><button class="button wide secondary">Continue with Shop Pay</button></form>@endif
        @if($checkoutReady && config('marketplace.checkout_provider')==='everbranch' && app(\App\Services\Marketplace\MarketplacePayPal::class)->ready())<form action="/checkout" method="post" class="section-box">@csrf<input type="hidden" name="group" value="{{ $group['key'] }}"><input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="payment_method" value="paypal"><button class="button wide secondary">Continue with PayPal</button></form>@endif
        @endif
    </section>
@endforeach
@if(empty($groups) && empty($shopGroups))<div class="empty-state"><img src="/images/marketplace/markets-makers-mark.png?v=tent" width="56" height="56" alt=""><h2>A little room for something good.</h2><p>Your bag is empty. Let’s find something made for you.</p><a class="button" href="/shop">Explore the goods</a></div>@endif</div>
@if(count($groups))
    <p class="fine-print">Markets &amp; Makers by Evergrove Software LLC collects your payment. Each maker fulfills their items and handles returns. <a href="/policies/return">Return policy</a></p>
@endif
@endsection
