@extends('marketplace.layout')
@section('title', 'Your bag')
@push('head')
<style>
.page-shell.bag{width:100%;max-width:1050px;padding:16px clamp(12px,3vw,32px) 24px;min-height:0;overflow-wrap:anywhere}
.market-public-site:has(.bag.page-shell) .notice:not(.error){margin:6px auto 0;padding:6px 12px;font-size:14px;max-width:min(986px,calc(100% - 24px));line-height:1.3}
.bag h1{font-size:clamp(28px,4vw,36px);margin:0}
.bag .panel{padding:clamp(14px,2vw,22px);margin:12px 0;border-radius:14px}
.bag .cart-line{display:flex;gap:12px;padding:12px 0 8px;margin-top:6px;border-top:1px solid var(--line);border-bottom:0;align-items:flex-start}
.bag .cart-line+.cart-line{margin-top:0}
.bag .cart-line>img{width:clamp(52px,8vw,80px);height:auto;aspect-ratio:1;flex:none;border-radius:8px}
.bag .cart-line>div{min-width:0;flex:1}
.bag .cart-line>strong,.bag .cart-line>div>a{font-size:15px;line-height:1.4}
.bag .cart-line>strong{white-space:nowrap}
.bag .cart-line p,.bag .subline,.bag .option p{margin:2px 0;line-height:1.35;font-size:14px}
.bag .text-button,.bag .link,.bag .change summary,.bag .together summary{min-height:44px;display:inline-flex;align-items:center;justify-content:center;text-decoration:underline;text-underline-offset:3px;list-style:none;font-size:14px;color:#24533e}
.bag .text-button{padding:0 1px}
.bag .change,.bag .together{padding:0;border:0;flex:1}
.bag summary::-webkit-details-marker,.bag .change summary:after,.bag .together summary:after{display:none}
.bag .line-controls{display:flex;align-items:center;gap:0 14px;justify-content:flex-start;flex-wrap:wrap;margin-top:5px}
.bag .line-controls>form {flex:none}
.bag .line-controls .quantity {display:inline-flex;align-items:center;justify-content:center;gap:0;border:1px solid var(--line);border-radius:12px}
.bag .quantity button{display:grid;place-items:center;width:44px;min-height:44px;background:transparent;border:0;color:var(--leaf);cursor:pointer}
.bag .quantity button:disabled{color:#a3b1aa;cursor:default}
.bag .quantity output{min-width:22px;font-size:16px;text-align:center;font-weight:600;font-variant-numeric:tabular-nums}
.bag .change{flex-basis:100%;order:2}
.bag .line-controls .link{order:2}
@media (max-width:360px) {
    .bag .cart-line>div:has(+strong) .line-controls { margin-inline-end:-34px; column-gap:10px }
}
.bag .cart-line:has(.change[open]){flex-wrap:wrap}
.bag .cart-line:has(.change[open])>div{order:2;flex-basis:100%}
.bag .cart-line:has(.change[open])>strong{margin-left:auto}
.bag .line-controls:has([open]){flex-wrap:wrap;gap:0}
.bag .line-controls:has([open]) details {min-width:100%}
.bag .option{padding:8px 10px;border:1px solid #d8e1d7;border-radius:10px;margin:0 0 6px;font-size:15px;background:#f7f9f5}
.bag .option label{font-size:14px;min-height:44px;align-items:center}
.bag .option input{flex:none}
.bag .button{min-height:48px;padding:10px 14px;font-size:16px;font-weight:600;border-radius:10px}
.bag .change .option p{font-size:14px;line-height:1.35;margin:4px 0}
.bag .fine-print{margin:6px 0;line-height:1.4;font-size:13px}

.bag .bag-heading, .bag .amount, .bag .group-heading { display:flex; justify-content:space-between; align-items:center; gap:12px }
.bag .panel h2 { font-size:22px; margin:0; line-height:1.2 }
.bag .group-heading { justify-content:flex-start; gap:8px; margin-bottom:6px }
.bag .group-heading svg { flex:none }
.bag .amount { margin:0 0 6px; font-variant-numeric:tabular-nums; align-items:baseline; font-size:15px }
.bag .amount span:last-child, .bag .amount>strong { white-space:nowrap }
.bag .amount.total { font-size:18px; border-top:1px solid var(--line); padding-top:10px; margin-top:10px }
.bag .amount.discount { color:var(--leaf) }
.bag p { margin:3px 0; line-height:1.4; font-size:14px }
.bag .checkout-actions { display:grid; gap:8px; margin-top:12px }
.bag .summary { min-width:0; padding-top:12px; border-top:1px solid var(--line) }
.bag .summary input { font-size:16px }
.bag .summary input:not([type=radio]) { padding:10px 12px; min-height:44px }
.bag .legal { padding:0 4px }
.bag .legal a { text-decoration:underline }
.bag .hosted .button, .bag .hosted .hosted-pay-options { width:100%; margin-top:8px }
@media (min-width:830px) {
    .bag .group { display:grid; grid-template-columns:minmax(0,1fr) minmax(320px,40%); gap:26px; align-items:start }
    .bag .summary { padding:0 0 0 24px; border-top:0; border-left:1px solid var(--line) }
    .bag .hosted .button, .bag .hosted .hosted-pay-options { width:min(100%,360px) }
}
</style>
@endpush
@section('content')
<div class="page-shell bag">
    @php
        $checkoutCount = count($groups) + count($shopGroups);
    @endphp
    <div class="bag-heading">
        <h1>Your bag</h1>
        @if($checkoutCount)<a class="link" href="/shop">Keep shopping</a>@endif
    </div>
    @if($checkoutCount > 1)
        <p>{{ $checkoutCount }} checkout groups · Pay for each separately. The rest stays in your bag.</p>
    @endif
    @if(!empty($delivery['together']))
        <details class="together">
            <summary>{{ empty($shopGroups) ? 'Pick up everything at one market' : 'Combine marketplace pickups' }}</summary>
            @foreach($delivery['together'] as $choice)
                @include('marketplace.partials.bag-choice')
            @endforeach
        </details>
    @endif
    @foreach($groups as $key => $group)
        @php
            $shipping = $key === 'shipping';
            $units = array_sum(array_column($group['lines'], 'quantity'));
            $makers = collect($group['lines'])->pluck('listing.maker_id')->unique()->count();
            $first = $delivery['items'][$group['lines'][0]['key']]['current'] ?? null;
            $blocked = isset($delivery['blocked'][$key]);
            $price = $prices[$key] ?? null;
            $hold = $holds->get($key);
        @endphp
        <section class="panel group" aria-labelledby="delivery-{{ $loop->index }}">
            <div>
                <div class="group-heading">
                    @include('marketplace.partials.maker-glyph', ['glyph' => $shipping ? 'orders' : 'pin'])
                    <h2 id="delivery-{{ $loop->index }}">{{ $shipping ? 'Ship to you' : 'Pickup · '.($first['title'] ?? $group['label']) }}</h2>
                </div>
                @unless($hold)
                    <p>{{ $units }} {{ Str::plural('item', $units) }} @if($makers > 1) · {{ $makers }} makers @if($price) · One payment @endif @endif</p>
                @endunless
                @if(isset($first['window']))<p class="subline">{{ $first['window'] }}</p>@endif
                @if(isset($first['address']))<p class="subline">{{ $first['address'] }}</p>@endif
                @if(!$shipping && !empty($first['market_slug']) && !$blocked)
                    <p><a class="link" href="{{ route('marketplace.public.markets.shop', $first['market_slug']) }}">Shop more makers at {{ $first['title'] }}</a></p>
                @endif
                @foreach($group['lines'] as $entry)
                    @php
                        $item = $entry['listing'];
                        $row = $delivery['items'][$entry['key']];
                        $quantity = $entry['quantity'];
                        $adjustable = !$hold && $row['maximum'] > 0 && (!$row['review'] || $row['maximum'] < $quantity);
                    @endphp
                    <div class="cart-line">
                        @if($item->images)<img src="{{ $item->images[0] }}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">@endif
                        <div>
                            <a href="/products/{{ $item->slug }}"><strong>{{ $item->title }}{{ $item->variant_label ? ' · '.$item->variant_label : '' }}</strong></a>
                            <p>{{ $item->maker->name }}@if($row['current']['booth'] ?? null) · {{ $row['current']['booth'] }}@endif @unless($adjustable) · Qty {{ $quantity }} @endunless</p>
                            @if($estimate=\App\Services\Marketplace\MakerShippingSetup::prepEstimate($item))<p>Prep · {{ $estimate }}</p>@endif
                            @if(!$hold && isset($row['current']['cutoff_at']))
                                @include('marketplace.pickup.deadline', ['until' => \Illuminate\Support\Carbon::parse($row['current']['cutoff_at']), 'formatted' => $row['current']['cutoff']])
                            @endif
                            @if($row['review'])
                                <p role="alert">{{ $adjustable ? 'Only '.$row['maximum'].' available.' : 'Review delivery. This selection changed or sold out.' }}</p>
                            @endif
                            @unless($hold)
                                <div class="line-controls">
                                    @if($adjustable)
                                        <form class="quantity" method="post" action="{{ route('marketplace.public.cart.quantity') }}">
                                            @csrf
                                            <input type="hidden" name="key" value="{{ $entry['key'] }}">
                                            <input type="hidden" name="previous" value="{{ $quantity }}">
                                            <button name="quantity" value="{{ min($quantity - 1, $row['maximum']) }}" @disabled($quantity === 1) aria-label="Decrease quantity of {{ $item->title }}">
                                                <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10h12" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
                                            </button>
                                            <output aria-label="Quantity of {{ $item->title }}">{{ $quantity }}</output>
                                            <button name="quantity" value="{{ $quantity + 1 }}" @disabled($quantity >= $row['maximum']) aria-label="Increase quantity of {{ $item->title }}">
                                                <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10h12M10 4v12" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
                                            </button>
                                        </form>
                                    @endif
                                    @if($row['options'] || isset($row['current']['terms']))
                                        <details class="change">
                                            <summary>{{ $row['options'] ? ($shipping ? 'Pickup options' : 'Change delivery') : 'Pickup terms' }}</summary>
                                            @if(isset($row['current']['terms']) && !$row['review'])<p>{{ $row['current']['terms'] }}</p>@endif
                                            @foreach($row['options'] as $choice)
                                                @include('marketplace.partials.bag-choice')
                                            @endforeach
                                        </details>
                                    @elseif($shipping && !$delivery['viewer'] && $item->pickup_location_ids)
                                        <a class="link" href="/products/{{ $item->slug }}">Sign in for market pickup</a>
                                    @endif
                                    <form action="/cart/remove" method="post">@csrf<input type="hidden" name="key" value="{{ $entry['key'] }}"><button class="text-button" aria-label="Remove {{ $item->title }}">Remove</button></form>
                                </div>
                            @endunless
                        </div>
                        @unless($hold)<strong>${{ number_format($item->price_cents*$entry['quantity']/100,2) }}</strong>@endunless
                    </div>
                @endforeach
            </div>
            <div class="summary">
                @if($hold)
                    @include('marketplace.partials.bag-resume')
                @else
                    <div class="amount"><span>Items subtotal</span><span>${{ number_format($group['subtotal_cents'] / 100, 2) }}</span></div>
                    @if(!empty($price['discount']))
                        <div class="amount discount"><span>Market savings</span><span>−${{ number_format($price['discount'] / 100, 2) }}</span></div>
                    @endif
                    @if(isset($delivery['pilot_issue'][$key]))
                        <p>{{ $delivery['pilot_issue'][$key] }}</p>
                        @unless($delivery['viewer'])
                            <a class="button wide" href="{{ route('marketplace.public.account') }}">Sign in</a>
                        @endunless
                    @elseif($blocked)
                        <p class="fine-print">Choose another delivery option or remove the unavailable item.</p>
                    @elseif($rated && $shipping && $checkoutReady)
                        @include('marketplace.partials.fedex-quote')
                    @else
                        @if($price)
                            @if($shipping)
                                <div class="amount"><span>Shipping</span><span>{{ $price['shipping'] ? '$'.number_format($price['shipping'] / 100, 2) : 'Free' }}</span></div>
                            @endif
                            <div class="amount total"><span>Before tax</span><strong>${{ number_format(($group['subtotal_cents'] - $price['discount'] + $price['shipping']) / 100, 2) }}</strong></div>
                        @endif
                        <form class="checkout-actions" action="/checkout" method="post">
                            @csrf
                            <input type="hidden" name="group" value="{{ $key }}">
                            <input type="hidden" name="uuid" value="{{ Str::uuid() }}">
                            <button class="button wide" @disabled(!$checkoutReady)>{{ $checkoutReady ? 'Continue to secure checkout' : 'Checkout opens soon' }}</button>
                            @if($checkoutReady && $shopPayReady)
                                <button class="button wide secondary" name="payment_method" value="shop_pay">Continue with Shop Pay</button>
                            @endif
                            @if($paypalReady)
                                <button class="button wide secondary" name="payment_method" value="paypal">Continue with PayPal</button>
                            @endif
                        </form>
                    @endif
                @endif
            </div>
        </section>
    @endforeach
    @if($groups)
        <p class="fine-print legal">Markets &amp; Makers by Evergrove Software LLC collects payment. Each maker fulfills their items and handles <a href="/policies/return">returns</a>.</p>
    @endif
    @include('marketplace.partials.hosted-shop-bag')
    @unless($checkoutCount)
        <div class="empty-state">
            <img src="/images/marketplace/markets-makers-mark.png?v=tent" width="56" height="56" alt="">
            <h2>Your bag is empty.</h2>
            <a class="button" href="/shop">Explore the goods</a>
        </div>
    @endunless
</div>
@endsection
