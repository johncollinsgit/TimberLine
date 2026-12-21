@php($studio = $makers->firstWhere('slug', 'modern-forestry-nmeiji'))
<section class="mb-feature" aria-label="Shop and discover" aria-roledescription="carousel" data-basket-feature>
    <div class="mb-slide" role="group" aria-roledescription="slide" aria-label="1 of 2" data-slide="discover">
        <div class="mb-feature-copy">
            <h1>Find markets.<br>Discover makers.<br><em>Shop small.</em></h1>
            <div class="mb-feature-actions">
                <a href="{{ route('marketplace.public.shop') }}">Shop handmade</a>
                <a href="{{ route('marketplace.public.markets') }}">
                    @include('marketplace.partials.icon', ['name' => 'pin']) Find a market
                </a>
            </div>
        </div>
        <a class="mb-feature-photo" href="{{ $studio ? route('marketplace.public.maker', $studio->slug) : route('marketplace.public.stories') }}"
            aria-label="{{ $studio ? 'Meet Modern Forestry in Easley, South Carolina' : 'Read stories from local makers' }}">
            <img src="/images/marketplace/modern-forestry-story-cover.webp" width="1440" height="810" alt="Pouring wax into a glass candle jar" fetchpriority="high">
            <span>Modern Forestry · Easley, SC</span>
        </a>
    </div>
    <div class="mb-slide" role="group" aria-roledescription="slide" aria-label="2 of 2" data-slide="saturdays" hidden>
        <div class="mb-feature-copy">
            <h1>Find us<br>between<br><em>Saturdays.</em></h1>
            <div class="mb-feature-actions">
                <a href="{{ route('marketplace.public.stories') }}">Meet the makers</a>
                <a href="{{ route('marketplace.public.shop') }}">
                    @include('marketplace.partials.icon', ['name' => 'bag']) Shop online
                </a>
            </div>
        </div>
        <a class="mb-feature-photo" href="{{ route('marketplace.public.stories') }}" aria-label="Read stories from inside the makers’ studios">
            <img src="/images/marketplace/studio.jpg" width="1920" height="1080" alt="Two makers packing orders together at a studio table" fetchpriority="low">
            <span>Inside the studio</span>
        </a>
    </div>
    <button type="button" class="mb-next-slide" aria-label="Show Find us between Saturdays" hidden>
        <span aria-hidden="true">1 / 2</span>
        <svg aria-hidden="true" viewBox="0 0 24 24" width="23" height="23" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3.5 12h16M13 5l7 7-7 7"/>
        </svg>
    </button>
    <span class="sr-only" role="status"></span>
</section>
