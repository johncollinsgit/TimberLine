@extends('marketplace.layout')
@section('title', 'Market Feed')
@section('content')
<div class="page-shell community-page market-social-feed">
    <header class="market-feed-heading">
        <span class="eyebrow">FROM THE PEOPLE WHO BRING US TOGETHER</span>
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
            <div class="craft-empty"><h2>No market posts here yet</h2>
                <p>Organizers can share photos and stories from their markets. Explore upcoming dates while the feed grows.</p>
                <a class="button" href="{{ route('marketplace.public.markets') }}">Explore markets</a>
            </div>
        @endforelse
    </div>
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
