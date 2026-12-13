@extends('marketplace.layout')
@section('title', 'Selling fees')
@section('content')
<div class="page-shell fee-guide">
    <a class="guide-back" href="{{ route('marketplace.public.sell') }}">← Become a Maker</a>
    <h1>Selling fees</h1>
    @include('marketplace.partials.selling-rates')
    <details>
        <summary>How fees apply to an order</summary>
        <p>We use the merchandise total before marketplace-funded discounts. The 25¢ processing charge applies once per order. The 20¢ fee applies to each item sold.</p>
        <p>Your accepted maker or listing agreement governs any negotiated rates.</p>
    </details>
    <details>
        <summary>When shoppers pay your Shopify store</summary>
        <p>Your store receives payment and handles fulfillment and returns. When Shopify confirms a connected checkout sale, we charge 6.5% of eligible merchandise, or 5% for verified Everbranch Retail makers, plus 20¢ per unit sold. Your own payment processor charges its usual rate.</p>
    </details>
    <details>
        <summary>Referrals and advertising</summary>
        <p>An ordinary shop referral carries no marketplace sale fee. Custom quotes with affiliate agreements follow their own terms. <a class="text-link" href="{{ route('marketplace.public.advertising') }}">Advertising</a> is optional and priced separately.</p>
    </details>
</div>
@endsection
