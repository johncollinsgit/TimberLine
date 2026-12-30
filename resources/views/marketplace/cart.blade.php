@extends('marketplace.layout')
@section('title', 'Your bag')
@push('head')
<style>
.bag-collections{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(42%,175px),1fr));gap:14px;margin-block:18px}
.bag-collections a{display:grid;gap:8px;font-weight:600;color:var(--leaf);text-decoration:none}
.bag-collections img{width:100%;height:auto;aspect-ratio:1.45;object-fit:cover;border-radius:14px}
.bag-collections a:is(:hover,:focus-visible){text-decoration:underline}
.page-shell.bag{width:100%;max-width:1050px;padding:16px clamp(12px,3vw,32px) 24px;min-height:0;overflow-wrap:anywhere}
.market-public-site:has(.bag.page-shell) .notice:not(.error){margin:6px auto 0;padding:6px 12px;font-size:14px;max-width:min(986px,calc(100% - 24px));line-height:1.3}
.bag h1{font-size:clamp(24px,3vw,30px);margin:0}
.bag .panel{padding:clamp(14px,2vw,22px);margin:12px 0;border-radius:14px}
.bag .cart-line{display:flex;gap:12px;padding:12px 0 8px;margin-top:6px;border-top:1px solid var(--line);border-bottom:0;align-items:flex-start}
.bag .cart-line+.cart-line{margin-top:0}
.bag .cart-line>img{width:clamp(52px,8vw,80px);height:auto;aspect-ratio:1;flex:none;border-radius:8px}
.bag .cart-line>div{min-width:0;flex:1}
.bag .cart-line>strong,.bag .cart-line>div>a{font-size:15px;line-height:1.4}
.bag .cart-line>strong{white-space:nowrap;text-align:right;font-variant-numeric:tabular-nums}
.bag .cart-line>strong del{display:block;font-size:13px;font-weight:400;color:var(--muted)}
.bag .cart-line p,.bag .subline,.bag .option p{margin:2px 0;line-height:1.35;font-size:14px}
.bag .text-button,.bag .link,.bag .change summary,.bag .together summary{min-height:44px;display:inline-flex;align-items:center;justify-content:center;gap:6px;text-decoration:none;list-style:none;font-size:14px;font-weight:600;color:#24533e;background:#f7faf6;border:1px solid #ccdaca;border-radius:10px;padding:7px 12px;line-height:1.2;cursor:pointer}
.bag .text-button:hover,.bag .link:hover,.bag .change summary:hover,.bag .together summary:hover{background:#e8f0e6}
.bag .line-controls .text-button{padding-inline:9px;background:white}
.bag .line-controls .text-button:hover{background:#fff6f0;color:#7e3421}
.bag .summary :is(.link,.text-button){width:100%;margin-top:8px}
.bag .line-controls .fixed-quantity{font-size:14px;font-weight:600}
.bag .change,.bag .together{padding:0;border:0;flex:1}
.bag summary::-webkit-details-marker,.bag .change summary:after,.bag .together summary:after{display:none}
.bag .line-controls{display:flex;align-items:center;gap:6px 8px;justify-content:flex-start;flex-wrap:wrap;margin-top:6px}
.bag .line-controls>form {flex:none}
.bag .line-controls .quantity {display:inline-flex;align-items:center;justify-content:center;gap:0;border:1px solid var(--line);border-radius:12px}
.bag .quantity button{display:grid;place-items:center;width:44px;min-height:44px;background:transparent;border:0;color:var(--leaf);cursor:pointer}
.bag .quantity button:disabled{color:#a3b1aa;cursor:default}
.bag .quantity output{min-width:22px;font-size:16px;text-align:center;font-weight:600;font-variant-numeric:tabular-nums}
.bag .change{flex-basis:100%;order:2}
.bag .line-controls .link{order:2}
@media (max-width:430px) {
    .bag .cart-line:not(:has(.change[open]))>div:has(+strong) .line-controls { margin-inline-end:-34px }
    .bag .line-controls:has(.quantity) .text-button { min-width:44px }
    .bag .line-controls:has(.quantity) .text-button span { display:none }
}
.bag .cart-line:has(.change[open]){flex-wrap:wrap}
.bag .cart-line:has(.change[open])>div{order:2;flex-basis:100%}
.bag .cart-line:has(.change[open])>strong{margin-left:auto}
.bag .line-controls:has([open]){flex-wrap:wrap;gap:0}
.bag .line-controls:has([open]) details {min-width:100%}
.bag .option{padding:8px 10px;border:1px solid #d8e1d7;border-radius:10px;margin:0 0 6px;font-size:15px;background:#f7f9f5}
.bag .option label{font-size:14px;min-height:44px;align-items:center}
.bag .option input{flex:none}
.bag .cart-line:has(>.bag-recovery){display:grid;grid-template-columns:minmax(0,1fr)}
.bag .cart-line:has(>img):has(>.bag-recovery){grid-template-columns:auto minmax(0,1fr)}
.bag .cart-line>.bag-recovery{display:grid;grid-column:1/-1;gap:6px;max-width:600px}
.bag .bag-recovery .option{margin:0}
.bag .option .button{margin-top:4px}
.bag .bag-recovery .recovery-terms{margin:4px 0 0;padding:0}
.bag .bag-recovery .recovery-terms>summary{display:flex;align-items:center;gap:10px;min-height:44px;margin:0;padding:0;font-weight:600}
.bag .recovery-terms>summary::after{content:"";width:9px;height:9px;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-2px) rotate(45deg)}
.bag .recovery-terms[open]>summary::after{transform:translateY(2px) rotate(225deg)}
.bag .button{min-height:48px;padding:10px 14px;font-size:16px;font-weight:600;border-radius:10px}
.bag .change .option p{font-size:14px;line-height:1.35;margin:4px 0}
.bag .fine-print{margin:6px 0;line-height:1.4;font-size:13px}

.bag .bag-heading, .bag .amount, .bag .group-heading { display:flex; justify-content:space-between; align-items:center; gap:12px }
.bag .bag-heading .mm-repeat-return { margin:0 }
.bag .bag-heading .mm-repeat-return[hidden] { display:none }
.bag-heading .mm-repeat-return:not([hidden]) + .bag-keep-shopping { display:none }
.bag .panel h2 { font-size:20px; margin:0; line-height:1.2 }
.bag .group-heading { justify-content:flex-start; gap:8px; margin-bottom:6px }
.bag .group-heading svg { flex:none }
.bag .amount { margin:0 0 6px; font-variant-numeric:tabular-nums; align-items:baseline; font-size:15px }
.bag .amount span:last-child, .bag .amount>strong { white-space:nowrap }
.bag .amount.total { font-size:18px; border-top:1px solid var(--line); padding-top:10px; margin-top:10px }
.bag .summary>.amount.total:first-child { border-top:0; padding-top:0; margin-top:0 }
.bag .amount.discount { color:var(--leaf) }
.bag p { margin:3px 0; line-height:1.4; font-size:14px }
.bag .checkout-actions { display:grid; gap:8px; margin-top:12px }
.bag .summary { min-width:0; padding-top:12px; border-top:1px solid var(--line) }
.bag .summary input { font-size:16px }
.bag .summary input:not([type=radio]) { padding:10px 12px; min-height:44px }
.bag .legal { padding:0 4px }
.bag .legal a { text-decoration:underline }
.bag .hosted .button, .bag .hosted .hosted-pay-options { width:100%; margin-top:8px }
.market-public-site .page-shell.bag:has(.bag-return) { width:min(calc(100% - 24px), 870px); margin-inline:auto; padding-inline:0 }
.bag .bag-return-header { display:flex; gap:12px; flex-wrap:wrap; align-items:center; justify-content:space-between; margin:0 0 10px }
.bag .bag-return-header:last-child { margin:0 }
.bag .bag-return-empty { background:var(--mb-white,#fffdf9) }
.bag .bag-return-actions { display:flex; flex-wrap:wrap; align-items:center; gap:8px }
.bag .bag-return .button { min-height:44px; padding:8px 12px; font-size:14px }
.bag .bag-saved-list { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,235px),1fr)); gap:8px }
.bag .bag-saved-card {
    display:flex; align-items:center; gap:10px; min-height:74px; min-width:0; padding:8px;
    color:var(--leaf); background:var(--mb-white,#fffdf9); border:1px solid var(--line);
    border-radius:11px; text-decoration:none;
}
.bag .bag-saved-card:hover { background:#eef2e9 }
.bag .bag-saved-card img { width:56px; height:56px; flex:none; object-fit:cover; border-radius:7px }
.bag .bag-saved-card strong,.bag .bag-saved-card span { display:block; font-size:.9rem; line-height:1.35 }
.bag .bag-saved-card small { display:block; color:var(--muted); font-size:.82rem; line-height:1.35 }
@media (min-width:830px) {
    .page-shell.bag:has([data-delivery-review]):not(:has(.group:not([data-delivery-review]),.hosted)){max-width:850px}
    .bag .group { display:grid; grid-template-columns:minmax(0,1fr) minmax(320px,40%); gap:26px; align-items:start }
    .bag .group[data-delivery-review]{display:block}
    .bag .cart-line:has(>img)>.bag-recovery{grid-column:2}
    .bag .summary { padding:0 0 0 24px; border-top:0; border-left:1px solid var(--line) }
    .bag .hosted .button, .bag .hosted .hosted-pay-options { width:min(100%,360px) }
}
</style>
@endpush
@section('content')
@if(session('repeat_finished'))
    <span hidden data-repeat-finished="{{ session('repeat_finished') }}"></span>
@endif
<div class="page-shell bag">
    @php
        $checkoutCount = count($groups) + count($shopGroups);
    @endphp
    <div class="bag-heading">
        <h1>Your bag</h1>
        @if($checkoutCount)
            @if($repeatOwner ?? null)
                <a class="link mm-repeat-return" href="{{ route('marketplace.public.account.orders') }}"
                    data-repeat-return="{{ $repeatOwner }}" data-repeat-bag hidden>Resume Shop again</a>
            @endif
            <a class="link bag-keep-shopping" href="{{ route('marketplace.public.shop') }}">Keep shopping</a>
        @endif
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
            // The bag keeps its original quantities until payment settles. Only confirmed changes update the checkout snapshot.
            $ownCard = ($hold?->snapshot['manual_card'] ?? false) && (!$hold->identity_id || $hold->identity_id === $delivery['viewer']?->id);
            $retained = $ownCard ? array_column($hold->snapshot['lines'], null, 'cart_key') : [];
            if ($ownCard && !$shipping) {
                $first = $hold->snapshot['pickup'] ?? $first;
            }
        @endphp
        <section class="panel group" aria-labelledby="delivery-{{ $loop->index }}" @if($blocked) data-delivery-review @endif>
            <div>
                <div class="group-heading">
                    @include('marketplace.partials.maker-glyph', ['glyph' => $shipping ? 'orders' : 'pin'])
                    <h2 id="delivery-{{ $loop->index }}">{{ $shipping ? 'Ship to you' : 'Pickup · '.($first['title'] ?? $first['name'] ?? $group['label']) }}</h2>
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
                    @continue($ownCard && !isset($retained[$entry['key']]))
                    @php
                        $item = $entry['listing'];
                        $row = $delivery['items'][$entry['key']];
                        $saved = $retained[$entry['key']] ?? null;
                        $quantity = $saved['quantity'] ?? $entry['quantity'];
                        $lineTotal = ($saved['net_unit_cents'] ?? $item->price_cents) * $quantity;
                        $lineSaving = $hold ? 0 : ($price['line_savings'][$entry['key']] ?? 0);
                        $makerSaving = $hold ? (($saved['maker_sale']['discount_unit_cents'] ?? 0) * $quantity) : ($price['maker_savings'][$item->id] ?? 0);
                        $photo = $saved['images'][0] ?? $item->images[0] ?? null;
                        $offerId = $row['review'] ? null : ($row['current']['offer_id'] ?? null);
                        $adjustable = !$hold && !$row['review'] && $row['maximum'] > 0;
                    @endphp
                    <div class="cart-line">
                        @if($photo)<img src="{{ $photo }}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">@endif
                        <div>
                            <a href="/products/{{ $item->slug }}{{ $offerId ? '#event-pickup-'.$offerId : '' }}"><strong>{{ $saved['title'] ?? $item->title }}{{ filled($item->variant_label) ? ' · '.$item->variant_label : '' }}</strong></a>
                            <p>{{ $item->maker->name }}@if($row['current']['booth'] ?? null) · {{ $row['current']['booth'] }}@endif @unless($adjustable) · Qty {{ $quantity }} @endunless</p>
                            @if($estimate = $saved ? ($saved['lead_time'] ?? null) : \App\Services\Marketplace\MakerShippingSetup::prepEstimate($item))<p>Prep · {{ $estimate }}</p>@endif
                            @if($makerSaving)
                                <p class="maker-saving">Save {{ '$'.number_format($makerSaving / 100, 2) }} from {{ $item->maker->name }}</p>
                            @endif
                            @if(!$hold && isset($row['current']['cutoff_at']))
                                @include('marketplace.pickup.deadline', ['until' => \Illuminate\Support\Carbon::parse($row['current']['cutoff_at']), 'formatted' => $row['current']['cutoff']])
                            @endif
                            @if($row['review'])
                                <p role="alert">{{ $row['maximum'] > 0 && $row['maximum'] < $quantity ? 'Only '.$row['maximum'].' available.' : ($row['current'] ? 'Pickup details changed.' : ($shipping ? 'Your shipping option is unavailable.' : 'Your pickup option is unavailable.')) }}</p>
                            @endif
                            @unless($hold)
                                <div class="line-controls">
                                    @if($adjustable && $quantity === 1 && $row['maximum'] === 1)
                                        <span class="fixed-quantity">Qty 1</span>
                                    @elseif($adjustable)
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
                                    @if(!$row['review'] && ($row['options'] || isset($row['current']['terms'])))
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
                                    <form action="/cart/remove" method="post">
                                        @csrf
                                        <input type="hidden" name="key" value="{{ $entry['key'] }}">
                                        <button class="text-button" aria-label="Remove {{ $item->title }}">
                                            <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16m-11 0V3h6v3M6 6l1 15h10l1-15m-8 4v7m4-7v7"/></svg>
                                            <span>Remove</span>
                                        </button>
                                    </form>
                                </div>
                            @endunless
                        </div>
                        @if(!$row['review'] && (!$hold || $saved))
                            <strong>
                                @if($lineSaving)<del><span class="sr-only">Before savings </span>${{ number_format($lineTotal / 100, 2) }}</del><span class="sr-only">After savings </span>@endif
                                ${{ number_format(($lineTotal - $lineSaving) / 100, 2) }}
                            </strong>
                        @endif
                        @if($row['review'] && $row['options'])
                            <div class="bag-recovery">
                                @foreach($row['options'] as $choice)
                                    @include('marketplace.partials.bag-choice', ['recovery' => true])
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            @unless($blocked)
            <div class="summary">
                @if($hold)
                    @include('marketplace.partials.bag-resume')
                @else
                    @if(!$price || $shipping || !empty($price['shipping']) || !empty($price['discount']) || isset($delivery['pilot_issue'][$key]))
                        <div class="amount"><span>{{ !empty($price['discount']) ? 'Items before savings' : 'Items subtotal' }}</span><span>${{ number_format($group['subtotal_cents'] / 100, 2) }}</span></div>
                    @endif
                    @if(!empty($price['discount']))
                        <div class="amount discount"><span>Market savings</span><span>−${{ number_format($price['discount'] / 100, 2) }}</span></div>
                    @endif
                    @if(isset($delivery['pilot_issue'][$key]))
                        <p>{{ $delivery['pilot_issue'][$key] }}</p>
                        @unless($delivery['viewer'])
                            <a class="button wide" href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'bag']) }}">Sign in</a>
                        @endunless
                    @elseif($rated && $shipping && $checkoutReady)
                        @include('marketplace.partials.fedex-quote')
                    @else
                        @if($price)
                            @if($shipping)
                                <div class="amount"><span>Shipping</span><span>{{ $price['shipping'] ? '$'.number_format($price['shipping'] / 100, 2) : 'Free' }}</span></div>
                            @endif
                            <div class="amount total"><span>Before tax</span><strong>${{ number_format(($group['subtotal_cents'] - $price['discount'] + $price['shipping']) / 100, 2) }}</strong></div>
                        @endif
                        @if(!$shipping && !empty($first['agreement']) && !empty($first['market_slug']))
                            @include('marketplace.pickup.attendance', ['eventSelected' => true])
                        @endif
                        <form class="checkout-actions" action="/checkout" method="post">
                            @csrf
                            <input type="hidden" name="group" value="{{ $key }}">
                            <input type="hidden" name="uuid" value="{{ Str::uuid() }}">
                            <button class="button wide" @disabled(!$checkoutReady)>{{ $checkoutReady ? 'Secure checkout' : 'Checkout opens soon' }}</button>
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
            @endunless
        </section>
    @endforeach
    @if($groups)
        <p class="fine-print legal">{{ $marketBrand::name() }} by Evergrove Software LLC collects payment. Each maker fulfills their items and handles <a href="/policies/return">returns</a>.</p>
    @endif
    @include('marketplace.partials.hosted-shop-bag')
    @unless($checkoutCount)
        @include('marketplace.partials.bag-return')
    @endunless
</div>
@endsection
