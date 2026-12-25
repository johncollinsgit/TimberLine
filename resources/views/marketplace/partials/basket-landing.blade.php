<div class="home-frame mb-landing">
    <div class="mb-search-row">
        <div class="home-phone-search">
            @include('marketplace.partials.basket-landing-search', ['prompt' => 'Goods, makers, markets'])
        </div>

        @if($term === '')
            <div class="mb-explore">
                <nav aria-label="Explore {{ $marketBrand::spoken() }}">
                    @foreach(['shop' => 'Shop', 'markets' => 'Markets', 'stories' => 'Community', 'watch' => 'Watch'] as $destination => $label)
                        <a href="{{ route('marketplace.public.'.$destination) }}" data-home-path="{{ $destination }}">{{ $label }}</a>
                    @endforeach
                </nav>
                @if($identity)
                    <nav class="home-personal" aria-label="Your shortcuts">
                        <a href="{{ route('marketplace.public.account.orders') }}">My orders</a>
                        <a href="{{ route('marketplace.public.account.favorites', ['view' => 'saved']) }}">Saved finds</a>
                    </nav>
                @else
                    <a class="mb-region" href="{{ route('marketplace.public.markets') }}#map">
                        @include('marketplace.partials.icon', ['name' => 'pin'])
                        Upstate SC · Western NC · North GA
                    </a>
                @endif
            </div>
        @endif
    </div>
    @if($term === '')
        @include('marketplace.partials.basket-landing-hero')
    @else
        <div class="home-choice-heading home-results">
            <h1>Results for “{{ $term }}”</h1>
            <a href="{{ route('marketplace.public.home') }}">Clear search</a>
        </div>
    @endif

    @include('marketplace.partials.home-shelves')

    @if($term === '')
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
