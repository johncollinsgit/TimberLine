<header class="discovery-switch">
    <h1 id="feed-title">{{ $markets ? 'From the markets' : (($following ?? false) ? 'Following' : 'From the makers') }}</h1>
    <nav aria-label="Posts">
        <a href="{{ route('marketplace.public.home') }}" @if(!$markets && !($following ?? false)) aria-current="page" @endif>Maker posts</a>
        <a href="{{ route('marketplace.public.market-feed') }}" @if($markets) aria-current="page" @endif>Market updates</a>
    </nav>
</header>
