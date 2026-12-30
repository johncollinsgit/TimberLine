@extends('marketplace.layout')
@section('title', ($basketPreview ?? false) ? 'Community' : 'Real Local Stories')
@section('page-class', ($basketPreview ?? false) ? 'stories-page community-feed-page' : 'stories-page')
@section('masthead-title', 'feed-title')
@section('hide-footer', true)
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@if($basketPreview ?? false)
    @section('community-search')
        <a class="stories-people-tab" href="{{ route('marketplace.public.community.people') }}" aria-label="Find people">
            @include('marketplace.partials.icon', ['name' => 'search'])
        </a>
    @endsection
    @if($identity)
        @section('community-inbox')
            <a class="stories-inbox" href="{{ route('marketplace.public.account.messages') }}" aria-label="Messages">
                <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true">
                    <rect x="2.5" y="4.5" width="19" height="15" rx="4"/><path d="m4 6 8 6 8-6"/>
                </svg>
            </a>
        @endsection
    @endif
@endif
@section('content')
<div class="stories-layout" @if($basketPreview ?? false) data-community-stream @endif>
    @include('marketplace.partials.community-menu')
    <div class="stories-main">
        @if($basketPreview ?? false)
            <div class="stream-heading"><h1 id="feed-title">Community</h1>
        @else
        <header class="stories-heading"><div><h1 id="feed-title">Real Local Stories</h1><p>Only good news.</p></div>
            <details class="stories-options"><summary>Explore</summary><nav aria-label="More stories">
                <a href="{{ route('marketplace.public.market-feed') }}">Market updates</a>
                <a href="{{ route('marketplace.public.social.hub') }}">Circles & friends</a>
                @if($identity)<a href="{{ route('marketplace.public.community.mine') }}">My posts</a>@endif
            </nav></details>
        </header>
        @endif
        <nav class="stories-filter" aria-label="Story selection">
            <a href="{{ route('marketplace.public.stories') }}" @unless($following) aria-current="page" @endunless>{{ ($basketPreview ?? false) ? 'For you' : 'Discover' }}</a>
            <a href="{{ route('marketplace.public.stories', ['feed' => 'following']) }}" @if($following) aria-current="page" @endif>Following</a>
            @if($basketPreview ?? false)
                <a href="{{ route('marketplace.public.social.hub') }}#circles">Circles</a>
            @else
                <a class="stories-people-tab" aria-label="Find people" href="{{ route('marketplace.public.community.people') }}">People</a>
            @endif
        </nav>
        @if($basketPreview ?? false)</div>@endif
        @if(($basketPreview ?? false) && !$identity && !$following && $firstPage)
            <aside class="stream-join">
                <span>Follow local makers and join the conversation.</span>
                <a href="{{ route('marketplace.public.join.path', ['path'=>'shopper', 'return_to'=>'following']) }}">Join free</a>
            </aside>
        @endif
        @if(!$starting && $authors->isNotEmpty())
            @php($composePersonal = request('compose') === 'personal' && $authors->has('customer'))
            @if($basketPreview ?? false)
                @include('marketplace.community.story-composer', ['viewer' => $identity])
            @else
            <details class="community-compose stories-compose" @if($errors->any() || $composePersonal) open @endif>
                <summary>Share something good</summary>
                @include('marketplace.community.story-authors', ['viewer' => $identity])
            </details>
            @endif
        @endif
        <section id="feed" class="craft-feed stories-stream" @if(($basketPreview ?? false) && config('marketplace.story_autoplay')) data-story-playback @endif aria-labelledby="feed-title" data-feed-page="{{ $feedPage }}" data-feed-scope="{{ $feedScope }}" @if($feedCursor) data-feed-cursor="{{ $feedCursor }}" @endif>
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
    @include('marketplace.partials.community-maker-rail')
</div>
@if($basketPreview ?? false)
    @include('marketplace.partials.story-discussion')
@endif
@endsection
