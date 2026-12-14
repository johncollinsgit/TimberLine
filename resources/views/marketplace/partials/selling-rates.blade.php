@php($rates = \App\Services\Marketplace\MarketplaceRates::labels())
<dl class="selling-rates">
    <div><dt>List a product</dt><dd>Free</dd></div>
    <div><dt>Marketplace fee</dt><dd>{{ $rates['standard'] }} per sale</dd></div>
    <div><dt>Payment processing</dt><dd>{{ $rates['processing'] }} per order</dd></div>
</dl>
<p class="selling-note">No per-item fee. Tax and shipping are excluded. Verified Everbranch Retail makers pay a {{ $rates['retail'] }} marketplace fee.</p>
