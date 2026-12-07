@extends('marketplace.layout')
@section('title', 'The maker feed')
@push('head') @vite('resources/js/marketplace-feed.js') @endpush
@section('content')
<div class="craft-floor">
    <section id="feed" aria-labelledby="feed-title" class="craft-feed">
        <header class="feed-heading"><h1 id="feed-title">The maker feed<span>.</span></h1></header>
        <nav class="feed-tabs" aria-label="Maker feed">
            <a href="{{ route('marketplace.public.home') }}#feed" @unless($following) aria-current="page" @endunless>All makers</a>
            <a href="{{ route('marketplace.public.home', ['feed' => 'following']) }}#feed" @if($following) aria-current="page" @endif>Following</a>
            <a href="{{ route('marketplace.public.watch', ['format' => 'short']) }}">Shorts</a>
            <a href="{{ route('marketplace.public.watch', ['format' => 'long']) }}">Long videos</a>
            <a href="{{ route('marketplace.public.community.index') }}">Community</a>
        </nav>
        @forelse($posts as $post)
            @if($post['kind'] === 'community')
                @include('marketplace.community.entry', ['entry' => $post['record'], 'viewer' => $identity])
            @else
                @include('marketplace.partials.feed-post', $post)
            @endif
        @empty
            <div class="craft-empty"><h2>{{ $following ? 'Your followed makers' : 'The first workbench is opening soon.' }}</h2>
                @if($following)<p>{{ $identity ? 'Follow a maker from their shop to see their updates here.' : 'Sign in to follow makers and see their latest work here.' }}</p>
                    <a class="button" href="{{ $identity ? '#makers' : route('marketplace.public.account') }}">{{ $identity ? 'Find makers' : 'Sign in to follow makers' }}</a>
                @else<a class="button" href="{{ route('marketplace.public.sell') }}">Open your shop</a>@endif
            </div>
        @endforelse
        {{ $posts->links() }}
    </section>
    <aside class="craft-board" aria-label="Craft show directory">
        <a class="show-invite" href="{{ route('marketplace.public.sell') }}">
            <img src="/images/marketplace/pottery-workbench.webp" alt="Watercolor of a potter shaping clay beside an open workshop window" width="1200" height="800">
            <div><h2>Open your shop</h2><span class="invite-link">Share your work ↗</span></div>
        </a>
        <section class="board-section"><div class="board-heading"><h2>Maker directory</h2><a href="#makers">View all</a></div>
            @foreach($makers->take(4) as $maker)
                <a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong>@if($maker->city)<small>{{ $maker->city }}</small>@endif</span><span aria-hidden="true">↗</span></a>
            @endforeach
            @if($makers->isEmpty())<a href="{{ route('marketplace.public.sell') }}">Apply to sell →</a>@endif
        </section>
        <a class="calendar-link" href="{{ route('marketplace.public.markets') }}">Craft shows &amp; pop-ups <span aria-hidden="true">→</span></a>
    </aside>
</div>
@include('marketplace.partials.shop')
<section class="makers-section craft-directory" id="makers"><div class="heading-row"><h2>Meet the makers</h2><a class="text-link" href="{{ route('marketplace.public.sell') }}">Open your shop →</a></div>
    <div class="maker-grid">@forelse($makers as $maker)
        <a class="maker-story" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<div><h3>{{ $maker->name }}</h3>@if($maker->city)<small>{{ $maker->city }}</small>@endif<p>{{ Str::limit($maker->story, 120) }}</p></div></a>
    @empty<p>Maker applications are open.</p>@endforelse</div>
    {{ $makers->links() }}
</section>
@endsection
