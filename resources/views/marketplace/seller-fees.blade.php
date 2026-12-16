@extends('marketplace.layout')
@section('title', 'Selling fees')
@section('content')
@php($rates = \App\Services\Marketplace\MarketplaceRates::labels())
<div class="page-shell fee-guide">
    <a class="guide-back" href="{{ route('marketplace.public.sell') }}">Become a Maker</a>
    <h1>Selling fees</h1>
    @include('marketplace.partials.selling-rates')
    <details>
        <summary>How fees apply to an order</summary>
        <p>We use the merchandise total before marketplace-funded discounts. Markets &amp; Makers checkout applies processing once per paid order, split by merchandise value.</p>
        @php($policy = \App\Services\Marketplace\PilotPolicy::current())
        @if($policy['standard_bps'] + $policy['processing_bps'] + 2 * $policy['processing_cents'] <= 9998)
            <h3>A $50 Markets &amp; Makers order</h3>
            @foreach(['standard' => 'Standard', 'retail' => 'Verified Retail'] as $plan => $label)
                @php($fees = \App\Services\Marketplace\MarketplaceRates::saleFees(5000, 1, $plan === 'retail', $policy))
                <p><strong>{{ $label }} · You receive {{ '$'.number_format($fees['maker_cents']/100, 2) }}</strong><br>
                {{ '$'.number_format($fees['marketplace_cents']/100, 2) }} commission and {{ '$'.number_format($fees['processing_cents']/100, 2) }} payment processing.</p>
            @endforeach
        @endif
        <p>Your accepted maker or listing agreement governs any negotiated rates.</p>
    </details>
    <details>
        <summary>When shoppers pay your Shopify store</summary>
        <p>Your store receives payment and handles fulfillment and returns. When Shopify confirms a connected checkout sale, we charge {{ $rates['standard'] }} of eligible merchandise, or {{ $rates['retail'] }} for verified Everbranch Retail makers. We reduce commission for refunds. Your own payment processor charges its usual rate.</p>
    </details>
    <details>
        <summary>Referrals and advertising</summary>
        <p>An ordinary shop referral carries no marketplace sale fee. Custom quotes with affiliate agreements follow their own terms. <a class="text-link" href="{{ route('marketplace.public.advertising') }}">Advertising</a> is optional and priced separately.</p>
    </details>
</div>
@endsection
