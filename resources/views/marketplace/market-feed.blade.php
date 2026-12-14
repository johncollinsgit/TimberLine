@extends('marketplace.layout')
@section('title', 'Market Feed')
@section('content')
<div class="page-shell community-page market-social-feed discovery-updates">
    @include('marketplace.partials.feed-switch', ['markets' => true])
    <form class="market-feed-search" method="get" action="{{ route('marketplace.public.market-feed') }}" role="search">
        @if(request('area') === 'all')<input type="hidden" name="area" value="all">@endif
        <label class="sr-only" for="market-feed-query">Search market posts</label>
        <div><input id="market-feed-query" type="search" name="q" maxlength="160" value="{{ request('q') }}" placeholder="Market, maker, or story"><button class="button compact">Search</button></div>
    </form>
    <nav class="feed-tabs" aria-label="Market feed area">
        <a href="{{ route('marketplace.public.market-feed') }}" @if(empty($filters['area']) && empty($filters['q'])) aria-current="page" @endif>Upstate &amp; nearby</a>
        <a href="{{ route('marketplace.public.market-feed', ['area' => 'all']) }}" @if(($filters['area'] ?? null) === 'all') aria-current="page" @endif>All markets</a>
        <a href="{{ route('marketplace.public.markets') }}#map">Find markets on the map</a>
    </nav>
    @if($authors->isNotEmpty())
        <details id="share" class="community-compose" @if($errors->any() || request('compose') === 'market') open @endif>
            <summary>Share a market photo or update</summary>
            @include('marketplace.community.form', ['replyTo' => null, 'preferredActor' => $authors->keys()->first(), 'photoFirst' => true])
        </details>
    @endif
    <div class="market-social-posts">
        @forelse($posts as $entry)
            @include('marketplace.community.entry')
        @empty
            @if($organizerPosts->isEmpty() && $bulletins->isEmpty())<div class="craft-empty"><h2>No market posts here yet</h2>
                <p>Organizers can share photos and stories from their markets. Explore upcoming dates while the feed grows.</p>
                <a class="button" href="{{ route('marketplace.public.markets') }}">Explore markets</a>
            </div>@endif
        @endforelse
    </div>
    @if($bulletins->isNotEmpty())
        <section class="organizer-dispatches" aria-labelledby="calendar-note-title">
            <div class="organizer-dispatch-heading"><h2 id="calendar-note-title">From the Markets &amp; Makers calendar</h2></div>
            <p>We collected these dates from public announcements. Organizers can claim a date to manage it and post updates.</p>
            <div class="organizer-post-grid discovery-grid">
                @foreach($bulletins as $market)
                    <article class="organizer-card">
                        <header><span>{{ $market->dateLabel() }}</span>
                            <h3><a href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a></h3>
                        </header>
                        @include('marketplace.partials.event-cover', ['size' => 'card', 'discovery' => true])
                        <p>{{ $market->description }}</p>
                        <p><small>{{ $market->address }} · <a class="text-link" href="{{ $market->source->source_url }}" rel="external">Source</a></small></p>
                        <footer>
                            <a class="organizer-event" href="{{ route('marketplace.public.markets.show', $market->slug) }}">See details and save</a>
                            <a class="organizer-source" href="{{ route('marketplace.public.organizer.setup', ['claim_market' => $market->id]) }}">Claim this date</a>
                        </footer>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
    @if($organizerPosts->isNotEmpty())
        <section class="organizer-dispatches" aria-labelledby="organizer-post-title">
            <div class="organizer-dispatch-heading">
                <h2 id="organizer-post-title">From the organizers</h2>
            </div>
            <div class="organizer-post-grid discovery-grid">
                @foreach($organizerPosts as ['market' => $market, 'post' => $post, 'photo' => $photo])
                    @php($permalink = 'https://www.instagram.com/'.($post['type'] ?? 'p').'/'.$post['post'].'/')
                    <article class="organizer-card" data-organizer-account="{{ $post['handle'] }}">
                        <header><span>{{ '@'.$post['handle'] }}</span><h3>{{ $post['title'] }}</h3></header>
                        @if($photo)
                            <figure>
                                <img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" width="680" height="425" loading="{{ $loop->first ? 'eager' : 'lazy' }}">
                                <figcaption>@include('marketplace.partials.event-credit', ['cover' => $photo])</figcaption>
                            </figure>
                        @else
                            @include('marketplace.partials.event-cover', ['size' => 'card', 'discovery' => true, 'hidePost' => true])
                        @endif
                        @if($market->description)
                            <p>{{ Str::limit($market->description, 175) }}</p>
                        @endif
                        <footer>
                            <a class="organizer-event" href="{{ route('marketplace.public.markets.show', $market->slug) }}"><strong>{{ $market->name }}</strong><span>{{ $market->dateLabel() }}</span></a>
                            <a class="organizer-source" href="{{ $permalink }}" rel="external">Original post from {{ '@'.$post['handle'] }}</a>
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
                <article>@include('marketplace.partials.event-cover', ['size' => 'card', 'discovery' => true])
                    <small>{{ $market->dateLabel() }}</small>
                    <h3><a href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a></h3>
                </article>
            @endforeach</div>
        </section>
    @endif
    {{ $posts->links('marketplace.partials.pagination') }}
</div>
@endsection
