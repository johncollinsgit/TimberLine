@extends('marketplace.layout')
@section('title', 'Your checkout')
@push('head')
<style>
    #main .page-shell.mm-receipt { width:min(100%,580px); max-width:580px; margin-inline:auto; padding:clamp(12px,3vw,26px); min-height:0; overflow-wrap:anywhere }
    .mm-receipt .panel { border-radius:16px; padding:clamp(16px,4vw,28px); margin:0 0 12px }
    .mm-receipt h1 { font-size:clamp(26px,4vw,36px); margin:0 }
    .mm-receipt h2 { font-size:22px }
    .mm-receipt p { font-size:15px; line-height:1.45; margin:8px 0 }
    .mm-receipt .summary { border-block:1px solid var(--line); padding:10px 0; margin:16px 0 }
    .mm-receipt .charge { display:flex; justify-content:space-between; gap:12px; line-height:1.7; font-variant-numeric:tabular-nums }
    .mm-receipt .charge:last-child { font-weight:700; font-size:19px; margin-top:5px }
    .mm-receipt .button { width:100%; margin-top:10px; min-height:48px; padding:10px; border-radius:10px; font-size:16px }
    .mm-receipt .inline-actions { margin:0; gap:0 18px; justify-content:center }
    .mm-receipt .inline-actions a:not(.button) { display:inline-flex; align-items:center; min-height:44px; text-decoration:underline; text-underline-offset:3px; font-size:14px }
    .mm-receipt .fine-print { font-size:13px; margin-bottom:0 }
    .mm-receipt .paid-title { display:flex; gap:9px; align-items:center }
    .mm-receipt .paid-title>svg { flex:none; border-radius:50%; padding:5px; background:#e6f1e4; color:#205943 }
    .mm-receipt .paid-title h1 { font-size:clamp(23px,4vw,28px); line-height:1.1 }
    .mm-receipt .paid-title p { margin:3px 0 0; font-size:14px }
    .mm-receipt .paid-note { color:var(--leaf); font-weight:600; font-size:14px; margin:10px 0 }
    .mm-receipt .paid-items { list-style:none; margin:12px 0 0; padding:0; border-top:1px solid var(--line) }
    .mm-receipt .paid-items li { display:flex; align-items:center; gap:10px; margin:10px 0; font-size:15px; font-weight:600; line-height:1.3 }
    .mm-receipt .paid-items img { width:56px; height:56px; object-fit:cover; border-radius:8px; flex:none }
    .mm-receipt .paid-items small { display:block; margin-top:3px; font-weight:400; font-size:14px }
    .mm-receipt .paid-items strong { white-space:nowrap; margin-left:auto; font-variant-numeric:tabular-nums }
    .mm-receipt .paid-items+.summary { margin:10px 0 12px; padding:8px 0 0; border-bottom:0; font-size:15px }
    .mm-receipt .paid-items+.summary .charge:last-child { font-size:18px; margin-top:0 }
    .mm-receipt .receipt-actions { display:flex; gap:8px; flex-wrap:wrap }
    .mm-receipt .receipt-actions .button { width:auto; flex:1 1 auto; min-height:46px; margin:0; font-size:15px; padding:9px 12px }
    .mm-receipt .receipt-actions .continue-bag { flex-basis:100% }
    .mm-receipt .button+.receipt-actions { margin-top:8px }
    .mm-receipt .receipt-extras { margin:12px 0 0; padding-top:8px; border-top:1px solid var(--line) }
    .mm-receipt .receipt-extras .inline-actions { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:8px; align-items:center }
    .mm-receipt .receipt-extras .inline-actions a { font-weight:600; font-size:15px; text-decoration:none; color:var(--leaf); line-height:1.3 }
    .mm-receipt .receipt-extras .button { font-size:14px; padding:7px 11px; min-height:44px; margin:0 }
    .mm-receipt .receipt-extras .fine-print { margin:4px 0 0 }
</style>
@endpush
@section('content')
<div class="page-shell mm-receipt">
    <section class="panel">
        @if($attempt->status === 'paid' && $attempt->order)
            @php
                $order = $attempt->order;
                $isPickup = str_starts_with($order->group_key, 'pickup:');
                $waiting = false;
                if ($isPickup && $order->status === 'paid' && !$order->review_required) {
                    $order->lines->loadMissing('eventPickup');
                    $waiting = $order->lines->contains(fn ($line) => $line->fulfillment_status === 'unfulfilled'
                        && $line->quantity > $line->refunded_quantity && (!$line->eventPickup || $line->eventPickup->status === 'reserved'));
                }
            @endphp
            <div class="paid-title">
                <svg width="34" height="34" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                <div>
                    <h1>{{ $order->review_required ? 'Payment received' : 'Order confirmed' }}</h1>
                    <p>{{ $order->number }} · {{ $isPickup ? 'Pickup' : 'Shipping' }} @if($order->test_mode) · Test order @endif</p>
                </div>
            </div>
            @if($order->review_required)
                <p class="paid-note" role="status">We’re checking this order before fulfillment.</p>
            @elseif($waiting)
                <p class="paid-note" role="status">Wait for your pickup notice before visiting.</p>
            @endif
            <ul class="paid-items" aria-label="Purchased items">
                @foreach($order->lines as $line)
                    <li>
                        @if($photo = $order->itemPhoto($line))<img src="{{ $photo }}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">@endif
                        <span>{{ $line->title }}<small>Qty {{ $line->quantity }}</small></span>
                        <strong>${{ number_format($line->unit_price_cents * $line->quantity / 100, 2) }}</strong>
                    </li>
                @endforeach
            </ul>
            <div class="summary">
                @if($order->lines->count() !== 1)
                    <div class="charge"><span>Items subtotal</span><span>${{ number_format($order->merchandise_cents / 100, 2) }}</span></div>
                @endif
                @if($order->discount_cents)
                    <div class="charge"><span>Savings</span><span>{{ '−$'.number_format($order->discount_cents / 100, 2) }}</span></div>
                @endif
                @if($order->shipping_cents)
                    <div class="charge"><span>Shipping</span><span>{{ '$'.number_format($order->shipping_cents / 100, 2) }}</span></div>
                @endif
                <div class="charge"><span>Tax</span><span>{{ '$'.number_format($order->tax_cents / 100, 2) }}</span></div>
                <div class="charge"><span>Total paid</span><span>{{ '$'.number_format($order->total_cents / 100, 2) }}</span></div>
            </div>
            @unless($canViewOrder)
                <p>Use your checkout email for {{ $isPickup ? 'pickup details' : 'tracking' }} and returns.</p>
            @endunless
            <div class="receipt-actions">
                @if($remaining)
                    <a class="button continue-bag" href="/cart">Continue with {{ $remaining }} more {{ Str::plural('checkout', $remaining) }}</a>
                @endif
                @if($canViewOrder)
                    <a @class(['button', 'secondary' => $remaining]) href="{{ route('marketplace.public.account.order', $order->id) }}">View order details</a>
                @else
                    <a @class(['button', 'secondary' => $remaining]) href="{{ route('marketplace.public.account.orders') }}">Sign in for orders</a>
                @endif
                <a class="button secondary" href="{{ route('marketplace.public.market-life') }}">My Markets</a>
            </div>
            @if(isset($choices))
                @include('marketplace.partials.market-connections', ['receiptMode' => true])
            @endif
            <p class="fine-print">{{ \App\Services\Marketplace\MarketplaceBrand::name() }} by Evergrove Software LLC collected payment.</p>
        @elseif(in_array($attempt->status, ['expired', 'cancelled'], true))
            <h1>Checkout closed</h1>
            @if($attempt->snapshot['manual_card'] ?? false)
                <p>We didn’t collect a payment. Your bank may take a few days to remove a pending hold.</p>
            @endif
            <p>Review availability in your bag before checking out again.</p>
            <a class="button" href="/cart">Back to your bag</a>
        @elseif($attempt->snapshot['manual_card'] ?? false)
            @include('marketplace.partials.card-window')
        @else
            <h1>Checking your order.</h1>
            <p role="status">We’re waiting for payment confirmation. This page will update when it arrives.</p>
            <a class="button" href="{{ route('marketplace.public.checkout.status', $attempt->uuid) }}">Check again</a>
            <div class="receipt-actions">
                <a class="button secondary" href="/cart">Back to your bag</a>
                <a class="button secondary" href="{{ route('marketplace.public.account.orders') }}">Your orders</a>
            </div>
            @push('scripts')
                <script>
                    (() => {
                        const message = document.querySelector('.mm-receipt [role="status"]');
                        let retries = 6;
                        async function checkOrder() {
                            try {
                                const response = await fetch(location.pathname, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                                if (response.ok && (await response.json()).finished) {
                                    location.reload();
                                    return;
                                }
                            } catch {
                                // Keep the manual refresh action available if the connection drops.
                            }
                            if (--retries > 0) {
                                setTimeout(checkOrder, 4000);
                            } else {
                                message.textContent = 'Payment is still unconfirmed. Check again here or open Your orders before paying again.';
                            }
                        }
                        setTimeout(checkOrder, 2000);
                    })();
                </script>
            @endpush
        @endif
        @include('marketplace.partials.repeat-return', ['identity' => $viewer])
    </section>
</div>
@endsection
