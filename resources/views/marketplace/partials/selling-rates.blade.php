@php($policy = \App\Services\Marketplace\PilotPolicy::current())
@php($rates = \App\Services\Marketplace\MarketplaceRates::labels($policy))
<dl class="selling-rates">
    <div><dt>List a product</dt><dd>Free</dd></div>
    <div><dt>Marketplace fee</dt><dd>{{ $rates['standard'] }} per sale</dd></div>
    <div><dt>Payment processing</dt><dd>{{ $rates['processing'] }} per order</dd></div>
</dl>
<p class="selling-note">Card processing is separate from commission. Shopify stores pay their own processor. No per-item fee. Tax and shipping are excluded. Verified Everbranch Retail makers pay a {{ $rates['retail'] }} marketplace fee.</p>
<aside class="mp-selling">
    <img src="/images/marketplace/welcome/market.webp" width="136" height="120" alt="" loading="lazy">
    <div>
        <h3>Maker Plus</h3>
        <p>{{ '$'.number_format($policy['plus_cents'] / 100, $policy['plus_cents'] % 100 ? 2 : 0) }} per shop per month, plus applicable tax</p>
        @if(config('marketplace.applications', false))
            <p>Find markets, get deadline alerts and track applications privately.
                @if(app(\App\Services\Marketplace\ApplicationQuestionMapper::class)->enabled())
                    Draft answers with the AI application assistant.
                @else
                    Reuse answers on links and PDFs.
                @endif
            </p>
        @endif
        <p>Optional, even during shop review. No trial. Cancel anytime.</p>
    </div>
    <a class="button secondary" href="{{ route('marketplace.public.plus.entry') }}">Explore Maker Plus</a>
</aside>
<p class="selling-note">Verified Maker and Organizer badges are free.</p>
<style>
    .mp-selling {display:flex;align-items:center;gap:1rem;flex-wrap:wrap;border:1px solid #d9ddd2;background:#fffdf7;
        padding:1rem;margin:1rem 0;border-radius:1rem;text-align:left}
    .mp-selling img {object-fit:cover;border-radius:.8rem;width:104px;height:105px}
    .mp-selling div {flex:1;min-width:min(14rem,100%)}
    .mp-selling h3 {font-size:1.2rem;margin:0}
    .mp-selling div p {font-size:.91rem;line-height:1.4;margin:.25rem 0;text-wrap:pretty}
    .mp-selling div span {white-space:nowrap}
    .mp-selling .button {min-height:44px;border-radius:2rem}
    @media(max-width:550px){
        .mp-selling {gap:.6rem}
        .mp-selling img {width:100%;height:90px}
        .mp-selling .button {width:100%;text-align:center}
    }
</style>
