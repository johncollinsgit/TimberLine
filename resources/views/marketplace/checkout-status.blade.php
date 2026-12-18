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
</style>
@endpush
@section('content')
<div class="page-shell mm-receipt">
    <section class="panel">
        @if($attempt->status === 'paid' && $attempt->order)
            @php($order = $attempt->order)
            <h1>{{ $order->review_required ? 'Payment received' : 'Order confirmed' }}</h1>
            <p>{{ $order->number }} · {{ $order->group_key === 'shipping' ? 'Shipping' : 'Pickup' }} @if($order->test_mode) · Test order @endif</p>
            @if($order->review_required)
                <p role="status">We’re checking this order before your makers can fulfill it.</p>
            @endif
            <div class="summary">
                <div class="charge">
                    <span>{{ $order->lines->sum('quantity') }} {{ Str::plural('item', $order->lines->sum('quantity')) }} · {{ $order->lines->unique('maker_id')->count() }} {{ Str::plural('maker', $order->lines->unique('maker_id')->count()) }}</span>
                    <span>{{ '$'.number_format($order->merchandise_cents / 100, 2) }}</span>
                </div>
                @if($order->discount_cents)
                    <div class="charge"><span>Savings</span><span>{{ '−$'.number_format($order->discount_cents / 100, 2) }}</span></div>
                @endif
                @if($order->shipping_cents)
                    <div class="charge"><span>Shipping</span><span>{{ '$'.number_format($order->shipping_cents / 100, 2) }}</span></div>
                @endif
                <div class="charge"><span>Tax</span><span>{{ '$'.number_format($order->tax_cents / 100, 2) }}</span></div>
                <div class="charge"><span>Total paid</span><span>{{ '$'.number_format($order->total_cents / 100, 2) }}</span></div>
            </div>
            @if($remaining)
                <a class="button" href="/cart">Continue with {{ $remaining }} more {{ Str::plural('checkout', $remaining) }}</a>
            @endif
            @if($canViewOrder)
                <a @class(['button', 'secondary' => $remaining]) href="{{ route('marketplace.public.account.order', $order->id) }}">View order details</a>
            @else
                <p>Sign in with your checkout email for {{ $order->group_key === 'shipping' ? 'tracking' : 'pickup details' }} and returns.</p>
            @endif
            <div class="inline-actions">
                <a @class(['button' => !$canViewOrder && !$remaining]) href="{{ route('marketplace.public.account.orders') }}">Your orders</a>
                <a href="{{ route('marketplace.public.market-life') }}">My Markets</a>
            </div>
            <p class="fine-print">Payment collected by Markets &amp; Makers by Evergrove Software LLC.</p>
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
            <div class="inline-actions">
                <a href="/cart">Back to your bag</a>
                <a href="{{ route('marketplace.public.account.orders') }}">Your orders</a>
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
    </section>
    @if(isset($choices))
        @include('marketplace.partials.market-connections')
    @endif
</div>
@endsection
