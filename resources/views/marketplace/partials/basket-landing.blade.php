@if($term === '')
    @if($identity)
        <div class="mb-meadow">@include('marketplace.partials.basket-landing-search')</div>
        @include('marketplace.partials.home-community', ['viewer' => $identity])
    @else
        @include('marketplace.partials.basket-landing-hero')
    @endif
@endif
<div class="home-frame mb-landing">
    @if($term === '')
        @php($crafts = app(\App\Services\Marketplace\MarketplaceShopCategories::class)->menu($identity))
        @if($crafts->isNotEmpty())
        <section class="mb-crafts" aria-labelledby="craft-title">
            <div>
                <h2 id="craft-title">Shop by craft</h2>
                <a href="{{ route('marketplace.public.shop') }}">Shop all</a>
            </div>
            <nav aria-label="Shop by craft" style="--craft-count:{{ min(4,$crafts->count()) }}">
                @foreach($crafts->take(8) as $slug => $craft)
                    <a href="{{ route('marketplace.public.shop.category', $slug) }}">
                        <img src="{{ $craft['photo'] ?: '/images/marketplace/welcome/market.webp' }}" alt="" loading="lazy">
                        <span>{{ $craft['name'] }}</span>
                    </a>
                @endforeach
            </nav>
        </section>
        @push('head')
        <style>
            .mb-landing .mb-crafts nav{grid-template-columns:repeat(var(--craft-count),minmax(0,1fr))}
            .mb-landing .mb-crafts img{max-height:210px}
            .mb-landing .mb-crafts span{overflow-wrap:anywhere}
            @media(max-width:760px){.mb-landing .mb-crafts nav{grid-template-columns:repeat(min(2,var(--craft-count)),minmax(0,1fr))}}
        </style>
        @endpush
        @endif
    @endif
    @if($term === '' && !$identity)
        <section class="mb-start">
            <div>
                <h2>Make something?</h2>
                <p>Bring your shop or your market to the community.</p>
            </div>
            <nav aria-label="Sell or host a market">
                <a href="{{ route('marketplace.public.join.path', 'maker') }}" data-home-path="sell">Sell with us</a>
                <a href="{{ route('marketplace.public.organizer.setup') }}" data-home-path="organizer.setup">List a market</a>
            </nav>
        </section>
    @endif
    @if($term === '')
        <div class="mb-explore">
            @if($identity)
                <nav aria-label="Explore {{ $marketBrand::spoken() }}">
                    @foreach(['shop' => 'Shop', 'markets' => 'Markets', 'stories' => 'Community', 'watch' => 'Watch'] as $destination => $label)
                        <a href="{{ route('marketplace.public.'.$destination) }}" data-home-path="{{ $destination }}">{{ $label }}</a>
                    @endforeach
                </nav>
            @endif
            <a class="mb-region" href="{{ route('marketplace.public.markets') }}#map">
                @include('marketplace.partials.icon', ['name' => 'pin'])
                Upstate SC · Western NC · North GA
            </a>
        </div>
    @else
        @include('marketplace.partials.basket-landing-search')
        <div class="home-choice-heading home-results">
            <h1>Results for “{{ $term }}”</h1>
            <a href="{{ route('marketplace.public.home') }}">Clear search</a>
        </div>
    @endif

    @include('marketplace.partials.home-shelves')

    @if($term === '' && $identity)
        <nav class="mb-participate" aria-label="Sell or host a market">
            <a href="{{ route('marketplace.public.sell') }}" data-home-path="sell">
                <img src="/images/marketplace/retail.jpg" width="1122" height="1402" alt="" loading="lazy">
                <span>Sell as a maker</span>
            </a>
            <a href="{{ route('marketplace.public.organizer.setup') }}" data-home-path="organizer.setup">
                <img src="/images/marketplace/welcome/market.webp" alt="" loading="lazy">
                <span>Add your market</span>
            </a>
        </nav>
    @endif
</div>
