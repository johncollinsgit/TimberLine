<section class="mb-feature" aria-label="Shop and discover" aria-roledescription="carousel" data-basket-feature>
    @include('marketplace.partials.basket-landing-search')
    <div class="mb-slide" role="group" aria-roledescription="slide" aria-label="1 of 2" data-slide="discover">
        <div class="mb-feature-copy">
            <h1>Social media,<br><em>made neighborly.</em></h1>
            <p>Share a find. Cheer on a maker.<br>Meet up at the next market.</p>
            <div class="mb-feature-actions">
                <a href="{{ route('marketplace.public.stories') }}">Explore Community</a>
                <a href="{{ route('marketplace.public.shop') }}">Shop handmade</a>
            </div>
        </div>
    </div>
    <div class="mb-slide" role="group" aria-roledescription="slide" aria-label="2 of 2" data-slide="saturdays" hidden>
        <div class="mb-feature-copy">
            <h1>Find us between<br><em>Saturdays.</em></h1>
            <p>Step inside a maker’s studio.<br>See how your favorite finds take shape.</p>
            <div class="mb-feature-actions">
                <a href="{{ route('marketplace.public.makers') }}">Meet the makers</a>
                <a href="{{ route('marketplace.public.shop') }}">Shop online</a>
            </div>
        </div>
    </div>
    <button type="button" class="mb-next-slide" aria-label="Show Find us between Saturdays" hidden>
        <span aria-hidden="true">1 / 2</span>
        <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3.5 12h16M13 5l7 7-7 7"/>
        </svg>
    </button>
    <span class="sr-only" role="status"></span>
</section>
