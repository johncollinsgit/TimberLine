@if($hold->identity_id && $hold->identity_id !== $delivery['viewer']?->id)
    <p>Sign in with the account that started checkout to continue.</p>
    <a class="link" href="{{ route('marketplace.public.account') }}">Sign in</a>
@elseif($hold->snapshot['manual_card'] ?? false)
    <p>{{ $hold->status === 'card_held' ? 'Your card is on hold.' : 'Checkout in progress' }}</p>
    <a class="button wide" href="{{ route('marketplace.public.checkout.status', $hold->uuid) }}">{{ $hold->status === 'card_held' ? 'Review or cancel items' : 'View checkout' }}</a>
@elseif($hold->status === 'ready')
    @php
        $shipment = $hold->snapshot['carrier']['destination'] ?? null;
        $items = collect($hold->snapshot['lines']);
        $total = $items->sum(fn ($line) => $line['quantity'] * $line['net_unit_cents']) + $hold->snapshot['shipping_cents'];
    @endphp
    <p><strong>Checkout in progress</strong></p>
    @if($shipment)<p>Delivery to {{ $shipment['city'] }}, {{ $shipment['zip'] }}</p>@endif
    @if($shipping)<div class="amount"><span>Shipping</span><span>{{ '$'.number_format($hold->snapshot['shipping_cents'] / 100, 2) }}</span></div>@endif
    <div class="amount total"><span>Before tax</span><strong>{{ '$'.number_format($total / 100, 2) }}</strong></div>
    @if($checkoutReady && config('marketplace.checkout_provider') === 'everbranch' && app(\App\Services\Marketplace\MarketplaceNativeCheckout::class)->canResume($hold))
        <a class="button wide" referrerpolicy="no-referrer" href="{{ $hold->provider_cart['url'] }}">Resume secure checkout</a>
    @else
        <a class="link" href="{{ route('marketplace.public.checkout.status', $hold->uuid) }}">Check payment status</a>
    @endif
    <form method="post" action="{{ route('marketplace.public.checkout.close', $hold->uuid) }}">
        @csrf
        <button class="text-button">Close checkout and edit bag</button>
    </form>
@else
    <p>Your items are reserved while we check the payment.</p>
    <a class="link" href="{{ route('marketplace.public.checkout.status', $hold->uuid) }}">Check payment status</a>
@endif
