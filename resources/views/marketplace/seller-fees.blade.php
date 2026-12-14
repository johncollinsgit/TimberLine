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
