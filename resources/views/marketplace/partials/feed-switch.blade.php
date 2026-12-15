<header class="discovery-switch">
    <h1 id="feed-title">{{ $markets ? 'From the markets' : (($following ?? false) ? 'Following' : 'From the makers') }}</h1>
    <nav aria-label="Posts">
        <a href="{{ route('marketplace.public.stories') }}" @if(!$markets && !($following ?? false)) aria-current="page" @endif>Real Local Stories</a>
        <a href="{{ route('marketplace.public.market-feed') }}" @if($markets) aria-current="page" @endif>Market updates</a>
    </nav>
</header>
