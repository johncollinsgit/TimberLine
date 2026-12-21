<aside class="market-intro" data-market-intro aria-label="About {{ \App\Services\Marketplace\MarketplaceBrand::name() }}">
    <div class="welcome-scene">
        <div class="welcome-copy">
            <img class="welcome-tagline" src="/images/marketplace/between-saturdays.svg" width="1349" height="78" alt="Find us between Saturdays">
            <h1>Your local market, <br><em>all week long.</em></h1>
            <p>Shop handmade goods from small businesses, watch the makers at work, and meet them at local markets.</p>
            <div class="welcome-actions">
                <a href="{{ route('marketplace.public.shop') }}">@include('marketplace.partials.icon', ['name' => 'bag']) Shop local</a>
                <a href="{{ route('marketplace.public.markets') }}">@include('marketplace.partials.icon', ['name' => 'pin']) Find a market</a>
            </div>
        </div>
        <button class="market-intro-dismiss" type="button" aria-label="Hide introduction" hidden>
            <svg aria-hidden="true" viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" stroke-linecap="round" stroke-width="2.1"><path d="m6 6 12 12M6 18 18 6"/></svg>
        </button>
    </div>
    <div class="welcome-region">
        <h2>Around you</h2>
        <a href="{{ route('marketplace.public.markets') }}#map">@include('marketplace.partials.icon', ['name' => 'pin']) Upstate SC</a>
    </div>
</aside>
