<div class="mb-search-row">
    <form class="home-search" action="{{ route('marketplace.public.home') }}" role="search">
        <input type="search" name="find" maxlength="100" value="{{ $term }}" aria-label="Search products, makers, markets and videos" placeholder="Search markets, makers &amp; goods">
        <button type="submit" aria-label="Search">@include('marketplace.partials.icon', ['name' => 'search'])</button>
    </form>
    @if($identity)
    <nav class="home-personal" aria-label="Your shortcuts">
        <a href="{{ route('marketplace.public.account.orders') }}">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m12 2 9 5v10l-9 5-9-5V7zm0 20V12l9-5M3 7l9 5M7.5 4.5l9 5"/></svg>
            My orders
        </a>
        <a href="{{ route('marketplace.public.account.favorites', ['view' => 'saved']) }}">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 3h14v18l-7-4-7 4z"/></svg>
            Saved finds
        </a>
    </nav>
    @endif
</div>
