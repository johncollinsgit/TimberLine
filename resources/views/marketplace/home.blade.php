@extends('marketplace.layout')
@section('title', 'The maker feed')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('masthead-title', 'feed-title')
@if($showWelcome)
    @push('head')
        {{-- Respect a remembered dismissal and direct post links before the first paint. --}}
        <script>
            (() => {
                // A dismissal of the retired feed card must not hide the new homepage.
                const url = new URL(location.href);
                let skip = !!url.hash;
                if (!skip && url.searchParams.get('welcome') === '1') {
                    url.searchParams.delete('welcome');
                    try { localStorage.removeItem('mm_home_welcome_v2'); } catch {}
                    history.replaceState(history.state, '', url);
                } else {
                    try { skip ||= localStorage.getItem('mm_home_welcome_v2') === '1'; } catch {}
                }
                if (skip) document.documentElement.classList.add('skip-market-welcome');
            })();
        </script>
        @vite('resources/js/marketplace-welcome.js')
    @endpush
@endif
@section('content')
<div class="maker-discovery">
    @if($showWelcome)
        @include('marketplace.partials.welcome')
    @endif
    @include('marketplace.partials.feed-switch', ['markets' => false])
    <section id="feed" aria-labelledby="feed-title" class="craft-feed discovery-grid" data-feed-page="{{ $posts->currentPage() }}" data-feed-scope="{{ $feedScope }}">
        @if($following)
            <div class="feed-filter"><strong>Following</strong><a class="text-link" href="{{ route('marketplace.public.home') }}#feed">All makers</a></div>
        @endif
        @if($welcome)
            @include('marketplace.partials.welcome-picks', $welcome)
        @endif
        @if($posts->previousPageUrl())
            <a class="feed-page-link" rel="prev" href="{{ $posts->previousPageUrl() }}">Newer posts</a>
        @endif
        @include('marketplace.partials.feed-entries')
        @if($posts->isEmpty())
            <div class="craft-empty"><h2>{{ $following ? 'Your followed makers' : 'The first workbench is opening soon.' }}</h2>
                @if($following)<p>{{ $identity ? 'Follow a maker from their shop to see their updates here.' : 'Sign in to follow makers and see their latest work here.' }}</p>
                    <a class="button" href="{{ route($identity ? 'marketplace.public.makers' : 'marketplace.public.account') }}">{{ $identity ? 'Find makers' : 'Sign in to follow makers' }}</a>
                @else<a class="button" href="{{ route('marketplace.public.sell') }}">Open your shop</a>@endif
            </div>
        @endif
        @if($posts->nextPageUrl())
            <a class="feed-page-link" data-feed-next rel="next" href="{{ $posts->nextPageUrl() }}">Load more</a>
            <span class="sr-only" data-feed-status role="status"></span>
        @endif
    </section>
    <aside class="discovery-directory" aria-label="Maker and market directory">
        <section class="board-section" id="makers"><div class="board-heading"><h2>Maker directory</h2><a href="{{ route('marketplace.public.makers') }}">View all</a></div>
            @foreach($makers as $maker)
                <a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong>@if($maker->city)<small>{{ $maker->city }}</small>@endif</span></a>
            @endforeach
            @if($makers->isEmpty())<a href="{{ route('marketplace.public.sell') }}">Apply to sell</a>@endif
        </section>
        <div class="desktop-shortcuts" id="shop">@include('marketplace.partials.community-shortcuts')</div>
    </aside>
</div>
@endsection
