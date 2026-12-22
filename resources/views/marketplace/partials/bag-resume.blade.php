@if($hold->identity_id && $hold->identity_id !== $delivery['viewer']?->id)
    <p>Sign in with the account that started checkout.</p>
    <div class="checkout-actions">
        @if($delivery['viewer'])
            <form method="post" action="{{ route('marketplace.public.account.logout') }}">
                @csrf
                <input type="hidden" name="return_to" value="bag">
                <button class="button wide">Switch account</button>
            </form>
        @else
            @php
                $resumeLink = app(\App\Services\Marketplace\MarketplaceCheckoutResume::class)->canResume($hold)
                    ? route('marketplace.public.checkout.status', $hold->uuid)
                    : route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'bag']);
            @endphp
            <a class="button wide" href="{{ $resumeLink }}">Sign in to continue</a>
        @endif
    </div>
@elseif($hold->snapshot['manual_card'] ?? false)
    @php
        $quote = $hold->provider_cart['quote'] ?? null;
        $window = app(\App\Services\Marketplace\MarketplaceCardWindow::class);
        $checking = $window::checking($hold);
        $unpaid = !$checking && in_array($hold->status, ['card_setup', 'card_ready'], true);
        $expired = $unpaid && !$hold->expires_at->isFuture();
        $available = $unpaid && !$expired && $checkoutReady && config('marketplace.checkout_provider') === 'everbranch'
            && app(\App\Services\Marketplace\MarketplacePilotAccess::class)->canOffer($hold);
        $resume = $available && $hold->status === 'card_ready';
        $retryStock = $available && $hold->status === 'card_setup' && !$quote && ($hold->snapshot['shopify_stock'] ?? false);
        $canChange = $window->canChange($hold);
        $deadline = $hold->expires_at->copy()->timezone('America/New_York');
    @endphp
    @if($quote)
        @if($shipping)<div class="amount"><span>Shipping</span><span>${{ number_format($hold->snapshot['shipping_cents'] / 100, 2) }}</span></div>@endif
        @if($quote['tax'])<div class="amount"><span>Sales tax</span><span>${{ number_format($quote['tax'] / 100, 2) }}</span></div>@endif
        <div class="amount total"><span>Order total</span><strong>${{ number_format($quote['total'] / 100, 2) }}</strong></div>
    @endif
    @if($available)
        @include('marketplace.pickup.attendance', ['attendanceOrder' => $hold])
    @endif
    @if($retryStock)
        <p>Stock check incomplete. No payment taken.</p>
    @elseif($canChange)
        <p>Your card is on hold.</p>
    @elseif(!$resume)
        <p>{{ match (true) {
            $checking => 'Confirming payment.',
            $expired => 'Reservation ended. Check payment before trying again.',
            $unpaid && !$available => 'Checkout paused.',
            $hold->status === 'card_setup' => 'Finishing checkout setup.',
            $hold->status === 'card_cancel' => 'Canceling your order.',
            $hold->status === 'card_pricing' => 'Checking your new total.',
            default => 'Finalizing payment.',
        } }}</p>
    @endif
    @if($canChange || $available)
        <p>{{ $canChange ? 'Cancel by' : 'Pay by' }} <strong><time datetime="{{ $deadline->toIso8601String() }}">{{ $deadline->format('g:i:s a T') }}</time></strong></p>
    @endif
    <div class="checkout-actions">
        @if($retryStock)
            <form method="post" action="{{ route('marketplace.public.checkout') }}">
                @csrf
                <input type="hidden" name="group" value="{{ $hold->group_key }}">
                <input type="hidden" name="uuid" value="{{ $hold->uuid }}">
                <button class="button wide">Retry stock check</button>
            </form>
        @elseif($resume || $canChange)
            <a class="button wide" href="{{ route('marketplace.public.checkout.status', $hold->uuid) }}">{{ $resume ? 'Resume checkout' : (isset($hold->provider_cart['preview']) ? 'Review changes' : 'Review or cancel items') }}</a>
        @else
            <form method="post" action="{{ route('marketplace.public.checkout.refresh', $hold->uuid) }}">
                @csrf
                <button class="button wide">{{ $available ? 'Resume checkout' : 'Check payment status' }}</button>
            </form>
        @endif
    </div>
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
