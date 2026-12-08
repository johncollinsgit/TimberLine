@extends('marketplace.layout')
@section('title', 'Market Feed')
@section('content')
<div class="page-shell community-page market-social-feed">
    <header class="market-feed-heading">
        <h1>Market Feed</h1>
        <p>Photos and stories shared by farmers markets and show organizers. Meet the people, see what is happening, and join the conversation.</p>
    </header>
    <form class="market-feed-search" method="get" action="{{ route('marketplace.public.market-feed') }}" role="search">
        @if(request('area') === 'all')<input type="hidden" name="area" value="all">@endif
        <label for="market-feed-query">Search market posts</label>
        <div><input id="market-feed-query" type="search" name="q" maxlength="160" value="{{ request('q') }}" placeholder="Market, maker, or story"><button class="button compact">Search</button></div>
    </form>
    <nav class="feed-tabs" aria-label="Market feed area">
        <a href="{{ route('marketplace.public.market-feed') }}" @if(empty($filters['area']) && empty($filters['q'])) aria-current="page" @endif>Upstate &amp; nearby</a>
        <a href="{{ route('marketplace.public.market-feed', ['area' => 'all']) }}" @if(($filters['area'] ?? null) === 'all') aria-current="page" @endif>All markets</a>
        <a href="{{ route('marketplace.public.markets') }}">Find markets on the map</a>
    </nav>
    @if($authors->isNotEmpty())
        <details id="share" class="community-compose" @if($errors->any()) open @endif>
            <summary>Share a market photo or update</summary>
            @include('marketplace.community.form', ['replyTo' => null, 'preferredActor' => $authors->keys()->first(), 'photoFirst' => true])
        </details>
    @endif
    <div class="market-social-posts">
        @forelse($posts as $entry)
            @include('marketplace.community.entry')
        @empty
            @if($organizerPosts->isEmpty())<div class="craft-empty"><h2>No market posts here yet</h2>
                <p>Organizers can share photos and stories from their markets. Explore upcoming dates while the feed grows.</p>
                <a class="button" href="{{ route('marketplace.public.markets') }}">Explore markets</a>
            </div>@endif
        @endforelse
    </div>
    @if($organizerPosts->isNotEmpty())
        <section class="organizer-dispatches" aria-labelledby="organizer-post-title" data-market-dispatches>
            <div class="organizer-dispatch-heading">
                <h2 id="organizer-post-title">From the organizers on Instagram</h2>
                <label class="organizer-media-switch" hidden><input type="checkbox" role="switch" data-instagram-photos checked> Show Instagram photos</label>
            </div>
            <div class="organizer-post-grid">
                @foreach($organizerPosts as ['market' => $market, 'post' => $post, 'photo' => $photo])
                    @php($permalink = 'https://www.instagram.com/'.($post['type'] ?? 'p').'/'.$post['post'].'/')
                    <article class="organizer-card" data-organizer-account="{{ $post['handle'] }}">
                        <header><span>{{ '@'.$post['handle'] }}</span><h3>{{ $post['title'] }}</h3></header>
                        @if($photo)
                            <figure>
                                <img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" width="680" height="425" loading="{{ $loop->first ? 'eager' : 'lazy' }}">
                                <figcaption>{{ $photo['scope'] === 'market' ? 'Market photo' : 'Event photo' }} · <a href="{{ $photo['source'] }}" rel="external">{{ $photo['credit'] }}</a></figcaption>
                            </figure>
                        @else
                            <div class="organizer-inline-media" data-instagram-inline="{{ $permalink }}embed/" data-embed-title="{{ $post['title'] }} from {{ '@'.$post['handle'] }}" hidden></div>
                        @endif
                        <footer>
                            <a class="organizer-event" href="{{ route('marketplace.public.markets.show', $market->slug) }}"><strong>{{ $market->name }}</strong><span>{{ $market->dateLabel() }}</span></a>
                            <a class="organizer-source" href="{{ $permalink }}" rel="external">Original post<span class="sr-only"> from {{ '@'.$post['handle'] }}</span></a>
                        </footer>
                    </article>
                @endforeach
            </div>
            @if($moreOrganizerPosts || $organizerPage > 1)
                <nav class="inline-actions" aria-label="Organizer posts">
                    @if($organizerPage > 1)<a class="button secondary compact" href="{{ request()->fullUrlWithQuery(['organizer_page' => $organizerPage - 1]) }}#organizer-post-title">Previous posts</a>@endif
                    @if($moreOrganizerPosts)<a class="button secondary compact" href="{{ request()->fullUrlWithQuery(['organizer_page' => $organizerPage + 1]) }}#organizer-post-title">More organizer posts</a>@endif
                </nav>
            @endif
        </section>
    @endif
    @if($authors->isEmpty() && !$viewer)
        <a class="button secondary" href="{{ route('marketplace.public.join', ['role' => 'market']) }}">Join as a market organizer</a>
    @endif
    @if($nearby->isNotEmpty())
        <section class="market-nearby"><h2>Explore nearby markets</h2>
            <div>@foreach($nearby as $market)
                <article>@include('marketplace.partials.event-cover', ['size' => 'card'])
                    <small>{{ $market->dateLabel() }}</small>
                    <h3><a href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a></h3>
                </article>
            @endforeach</div>
        </section>
    @endif
    {{ $posts->links('marketplace.partials.pagination') }}
</div>
@endsection
