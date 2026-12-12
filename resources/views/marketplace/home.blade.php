@extends('marketplace.layout')
@section('title', 'The maker feed')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('masthead-title', 'feed-title')
@section('masthead')
<div class="painted-feed">
    <h1 id="feed-title">The maker feed<span>.</span></h1>
</div>
@endsection
@section('content')
<div class="craft-floor community-floor">
    <aside class="community-rail">
        <div class="desktop-shortcuts"><h2>Your market</h2>@include('marketplace.partials.community-shortcuts')</div>
        <details class="mobile-shortcuts"><summary>Explore the market</summary>@include('marketplace.partials.community-shortcuts')</details>
    </aside>
    <section id="feed" aria-labelledby="feed-title" class="craft-feed">
        <nav class="feed-tabs" aria-label="Maker feed">
            <a href="{{ route('marketplace.public.home') }}#feed" @unless($following) aria-current="page" @endunless>All makers</a>
            <a href="{{ route('marketplace.public.home', ['feed' => 'following']) }}#feed" @if($following) aria-current="page" @endif>Following</a>
            <a href="{{ route('marketplace.public.watch', ['format' => 'short']) }}">Shorts</a>
            <a href="{{ route('marketplace.public.watch', ['format' => 'long']) }}">Long videos</a>
            <a href="{{ route('marketplace.public.community.index') }}">Community</a>
        </nav>
        @if(!$identity && !request()->query() && !session('marketplace_cart') && !session('marketplace_shop_bag') && !session('marketplace_challenge'))
            @include('marketplace.partials.welcome')
        @endif
        @forelse($posts as $post)
            @if($post['kind'] === 'community')
                @include('marketplace.community.entry', ['entry' => $post['record'], 'viewer' => $identity])
            @else
                @include('marketplace.partials.feed-post', $post)
            @endif
        @empty
            <div class="craft-empty"><h2>{{ $following ? 'Your followed makers' : 'The first workbench is opening soon.' }}</h2>
                @if($following)<p>{{ $identity ? 'Follow a maker from their shop to see their updates here.' : 'Sign in to follow makers and see their latest work here.' }}</p>
                    <a class="button" href="{{ route($identity ? 'marketplace.public.makers' : 'marketplace.public.account') }}">{{ $identity ? 'Find makers' : 'Sign in to follow makers' }}</a>
                @else<a class="button" href="{{ route('marketplace.public.sell') }}">Open your shop</a>@endif
            </div>
        @endforelse
        {{ $posts->links('marketplace.partials.pagination') }}
    </section>
    <aside class="craft-board" aria-label="Maker and market directory">
        <a class="show-invite" href="{{ route('marketplace.public.sell') }}">
            <img src="/images/marketplace/pottery-workbench.webp" alt="Watercolor of a potter shaping clay beside an open workshop window" width="1200" height="800">
            <div><h2>{{ config('marketplace.maker_invitation') }}</h2><span class="invite-link">Start your maker page</span></div>
        </a>
        <div class="hub-actions"><a href="{{ route('marketplace.public.fees') }}">What does it cost to sell?</a><a href="{{ route('marketplace.public.advertising') }}">Promote your shop</a></div>
        <section class="board-section" id="makers"><div class="board-heading"><h2>Maker directory</h2><a href="{{ route('marketplace.public.makers') }}">View all</a></div>
            @foreach($makers as $maker)
                <a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong>@if($maker->city)<small>{{ $maker->city }}</small>@endif</span></a>
            @endforeach
            @if($makers->isEmpty())<a href="{{ route('marketplace.public.sell') }}">Apply to sell</a>@endif
        </section>
        <a class="calendar-link" id="shop" href="{{ route('marketplace.public.shop') }}">Shop handmade goods</a>
        <a class="calendar-link" href="{{ route('marketplace.public.markets') }}">Markets</a>
    </aside>
</div>
@endsection
