<aside class="stories-neighbors" aria-label="Meet the makers">
    @if(!$starting && $makers->isNotEmpty())
    <div class="board-heading">
        <h2>{{ $following ? 'Your makers' : 'Meet your makers' }}</h2>
        @if($following)
            <a class="button secondary compact" href="{{ route('marketplace.public.account') }}#following">Manage</a>
        @else
            <a href="{{ route('marketplace.public.makers') }}">All makers</a>
        @endif
    </div>
    @foreach($makers as $maker)
        <a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong>@if($maker->city)<small>{{ $maker->city }}</small>@endif</span></a>
    @endforeach
    @endif
    <a class="stories-market-link" href="{{ route('marketplace.public.markets') }}"><img src="/images/marketplace/welcome/market.webp" width="500" height="300" alt="" loading="lazy"><strong>See you at the market.</strong><span>Find your next local stop</span></a>
</aside>
