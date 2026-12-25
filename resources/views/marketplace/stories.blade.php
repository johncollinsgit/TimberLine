@extends('marketplace.layout')
@section('title', ($basketPreview ?? false) ? 'Community' : 'Real Local Stories')
@section('page-class', 'stories-page')
@section('masthead-title', 'feed-title')
@section('hide-footer', true)
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="stories-layout">
    <aside class="stories-shortcuts" aria-label="Explore">
        <a href="{{ route('marketplace.public.home') }}">Home</a>
        <a href="{{ route('marketplace.public.shop') }}">Shop Online</a>
        <a href="{{ route('marketplace.public.markets') }}">Shop Local</a>
        <a href="{{ route('marketplace.public.watch') }}">Watch Videos</a>
        @if($basketPreview ?? false)
            <a href="{{ route('marketplace.public.market-feed') }}">Market updates</a>
        @else
            <a href="{{ route('marketplace.public.social.hub') }}">Circles & friends</a>
        @endif
        @if($identity)
            <a href="{{ route('marketplace.public.account.orders') }}">My Orders</a>
            <a href="{{ route('marketplace.public.account.favorites', ['view' => 'saved']) }}">Saved Finds</a>
        @endif
    </aside>
    <div class="stories-main">
        <header class="stories-heading"><div><h1 id="feed-title">{{ ($basketPreview ?? false) ? 'Community' : 'Real Local Stories' }}</h1>@unless($basketPreview ?? false)<p>Only good news.</p>@endunless</div>
            @if($basketPreview ?? false)
                <a class="mb-friends" href="{{ route('marketplace.public.social.hub') }}">Friends &amp; circles</a>
            @else
            <details class="stories-options"><summary>Explore</summary><nav aria-label="More stories">
                <a href="{{ route('marketplace.public.market-feed') }}">Market updates</a>
                <a href="{{ route('marketplace.public.social.hub') }}">Circles & friends</a>
                @if($identity)<a href="{{ route('marketplace.public.community.mine') }}">My posts</a>@endif
            </nav></details>
            @endif
        </header>
        <nav class="stories-filter" aria-label="Story selection">
            <a href="{{ route('marketplace.public.stories') }}" @unless($following) aria-current="page" @endunless>{{ ($basketPreview ?? false) ? 'Stories' : 'Discover' }}</a>
            <a href="{{ route('marketplace.public.stories', ['feed' => 'following']) }}" @if($following) aria-current="page" @endif>Following</a>
            @if($basketPreview ?? false)
                <a href="{{ route('marketplace.public.market-feed') }}">Markets</a>
                @if($identity)<a href="{{ route('marketplace.public.community.mine') }}">My posts</a>@endif
            @endif
        </nav>
        @if(!$starting && $authors->isNotEmpty())
            @php($composePersonal = request('compose') === 'personal' && $authors->has('customer'))
            <details class="community-compose stories-compose" @if($errors->any() || $composePersonal) open @endif>
                <summary>{{ ($basketPreview ?? false) ? 'Share a post or photo' : 'Share something good' }}</summary>
                @include('marketplace.community.story-authors', ['viewer' => $identity])
            </details>
        @endif
        <section id="feed" class="craft-feed stories-stream" aria-labelledby="feed-title" data-feed-page="{{ $feedPage }}" data-feed-scope="{{ $feedScope }}" @if($feedCursor) data-feed-cursor="{{ $feedCursor }}" @endif>
            @if($previousPage)<a class="feed-page-link" rel="prev" href="{{ $previousPage }}">Newer stories</a>@endif
            @if($starting)
                @include('marketplace.partials.first-follows')
            @else
                @if($following && $identity && $firstPage && $posts->isNotEmpty())
                    @if($newNearby)
                        <aside class="following-local" aria-label="New nearby" data-new-nearby>
                            <a href="{{ route('marketplace.public.maker', $newNearby->slug) }}">
                                @include('marketplace.partials.craft-avatar', ['maker' => $newNearby])
                                <span><small>New nearby</small><strong>{{ $newNearby->name }}</strong></span>
                            </a>
                            <form data-clip-choice method="post" action="{{ route('marketplace.public.maker.follow', $newNearby->slug) }}"
                                  data-choice-login="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'following']) }}">
                                @csrf
                                <input type="hidden" name="following" value="1">
                                <input type="hidden" name="feed" value="following">
                                <button class="button compact" aria-label="Follow {{ $newNearby->name }}" aria-pressed="false"
                                    data-on="Following" data-off="Follow" data-label-on="Following {{ $newNearby->name }}" data-label-off="Follow {{ $newNearby->name }}">
                                    <span data-choice-label>Follow</span>
                                </button>
                                <small role="status"></small>
                            </form>
                        </aside>
                    @endif
                    <div class="following-tools">
                        <h2>Latest posts</h2>
                        <a class="button secondary compact" href="{{ route('marketplace.public.stories', ['feed' => 'following', 'find' => 1]) }}">
                            @include('marketplace.partials.icon', ['name' => 'search']) Find makers &amp; markets
                        </a>
                    </div>
                @endif
                @include('marketplace.partials.feed-entries')
            @endif
            @if(!$starting && $posts->isEmpty())
                @if($following && !$identity)
                    <div class="following-welcome">
                        <img src="/images/marketplace/welcome/maker.webp" alt="" width="640" height="360">
                        <div>
                            <h2>Follow your favorite makers</h2>
                            <p>See updates from makers and markets you follow, newest first.</p>
                            <a class="button" href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'following']) }}">Sign in</a>
                            <a class="button secondary" href="{{ route('marketplace.public.makers') }}">Browse makers</a>
                        </div>
                    </div>
                @elseif($following && !$firstPage)
                    <div class="craft-empty stories-start">
                        <h2>No more posts here</h2>
                        <a class="button secondary" href="{{ route('marketplace.public.stories', ['feed' => 'following']) }}">Back to latest posts</a>
                    </div>
                @else
                    <div class="craft-empty stories-start">
                        <h2>Find makers near you</h2>
                        <p>Follow a maker to see their newest posts here.</p>
                        <form action="{{ route('marketplace.public.makers') }}" method="get" role="search">
                            <input type="search" name="q" maxlength="100" placeholder="City or maker name" aria-label="City or maker name">
                            <button class="button compact">Find makers</button>
                        </form>
                        <a class="button secondary" href="{{ route('marketplace.public.markets') }}">Explore market dates</a>
                    </div>
                @endif
            @endif
            @if(!$starting && $nextPage)
                <a class="feed-page-link" data-feed-next rel="next" href="{{ $nextPage }}">Load more</a>
                <span class="sr-only" data-feed-status role="status"></span>
            @endif
        </section>
    </div>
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
</div>
@endsection
