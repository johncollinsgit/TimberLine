@extends('marketplace.layout')
@section('title', $videos->first()?->title ?? 'Shorts')
@section('body-mode', 'shorts-viewer')
@section('theme-color', '#000000')
@section('hide-footer', 'yes')
@push('head')
    <style>html.market-public-site,body.shorts-viewer{background:#000;color:white}</style>
    @vite('resources/js/marketplace-videos.js')
@endpush
@section('content')
@php
    $back = route('marketplace.public.watch', array_intersect_key($filters, array_flip(['maker', 'theme', 'playlist'])));
@endphp
@if($videos->isNotEmpty())
<div class="watch-channel clip-room" data-clips data-watch-library>
    <a class="clip-back" href="{{ $back }}" aria-label="Back to Watch" title="Back to Watch" @if($basketPreview ?? false) data-watch-back @endif>
        @include('marketplace.videos.viewer-logo')
    </a>
    <dialog class="clip-sheet" aria-label="Video library" data-clip-library>
        <form method="dialog"><button class="clip-close" aria-label="Close">×</button></form>
        @include('marketplace.videos.library')
    </dialog>
    <div class="clip-stack" tabindex="0" role="region" aria-label="Shorts">
        @foreach($videos as $video)
            @php
                $watchUrl = route('marketplace.public.watch.show', $video->id);
                $makerUrl = route('marketplace.public.maker', $video->maker->slug);
                $cards = $cardsByVideo[$video->id];
                $markets = $marketsByVideo->get($video->id, collect());
                $description = \App\Services\Marketplace\WatchMarkets::description($video->description, $markets);
                $moments = $cards->filter(fn ($item) => !empty($item['card']['preview_url'])
                    || !empty($item['card']['check_on_click'])
                    || (!empty($item['card']['available']) && !empty($item['card']['href'])))
                    ->map(fn ($item) => [
                        'id' => $item['tag']->id, 'start' => $item['tag']->start_seconds, 'end' => $item['tag']->end_seconds,
                        'name' => $item['card']['label'] ?? $item['tag']->label,
                        'price' => $item['card']['price'] ?? null, 'image' => $item['card']['image'] ?? null,
                    ])->values();
            @endphp
            <article class="clip-frame" id="clip-{{ $video->id }}" data-watch-card data-film-detail data-clip data-clip-id="{{ $video->id }}" data-share-url="{{ $watchUrl }}" aria-label="{{ $video->title }}">
                <div class="clip-screen">
                    @include('marketplace.videos.media', ['detail' => true, 'clipViewer' => true, 'spotlight' => $loop->first])
                    <div class="clip-top"></div>
                    <div class="clip-label">
                        @include('marketplace.videos.disclosures')
                        @if($moments->isNotEmpty() && !$video->youtubeFilm())
                            <button type="button" class="clip-tag" inert aria-haspopup="dialog" data-clip-cues="{{ $moments->toJson() }}">
                                <img hidden width="32" height="32" alt="">
                                <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 8h16l1 13H3L4 8Zm4 1V6a4 4 0 0 1 8 0v3"/></svg>
                                <span></span><strong></strong>
                            </button>
                        @endif
                        <a class="clip-maker" href="{{ $makerUrl }}">@include('marketplace.partials.craft-avatar', ['maker' => $video->maker])<strong id="clip-maker-{{ $video->id }}">{{ $video->maker->name }}</strong></a>
                        <button class="clip-name" data-clip-open>{{ $video->title }}</button>
                    </div>
                    <div class="clip-tools">
                        <div class="clip-quick">
                            @include('marketplace.videos.clip-follow', ['inlineFollow' => true])
                            <button type="button" data-open-shop aria-haspopup="dialog">Shop</button>
                            @if($video->commentsEnabled())<button type="button" data-ask-clip aria-haspopup="dialog">Ask</button>@endif
                        </div>
                        @include('marketplace.videos.engagement', ['clipTray'=>true])
                        @include('marketplace.videos.save')
                    </div>
                </div>
                <dialog class="clip-sheet" data-sheet="comment" aria-label="Comments">
                    <form method="dialog"><button class="clip-close" aria-label="Close">×</button></form>
                    @include('marketplace.videos.comments', ['video' => $video])
                </dialog>
                <dialog class="clip-sheet" data-sheet="shop" aria-label="Shop and market dates">
                    <form method="dialog"><button class="clip-close" aria-label="Close">×</button></form>
                    @include('marketplace.videos.clip-shop', ['video' => $video])
                </dialog>
                <dialog class="clip-sheet" data-sheet="more" aria-label="Video details">
                    <form method="dialog"><button class="clip-close" aria-label="Close">×</button></form>
                    <h2>{{ $video->title }}</h2>
                    @include('marketplace.videos.views')
                    @if($description !== '')<p class="preserve-lines">{{ $description }}</p>@endif
                    @include('marketplace.videos.transcript', ['clipSuffix' => '-'.$video->id])
                    @include('marketplace.videos.related')
                    <button class="clip-option" data-open-library>Watch later</button>
                    @if(app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request()))
                        @include('marketplace.social.report', ['reportKind' => 'video', 'reportId' => $video->id])
                    @else
                        <a class="clip-option" href="{{ route('marketplace.public.account') }}">Sign in to report this video</a>
                    @endif
                </dialog>
            </article>
        @endforeach
        @if($videos->hasMorePages())<div class="clip-more"><a href="{{ $videos->nextPageUrl() }}">More Shorts</a></div>@endif
    </div>
    <div class="clip-nav" aria-label="Choose a clip"></div>
    <span class="clip-note" role="status"></span>
</div>
@else
    <div class="shorts-empty">
        <h1>No Shorts here yet</h1>
        <a href="{{ route('marketplace.public.watch.clips') }}">All Shorts</a>
        <a href="{{ $back }}">Back to Watch</a>
    </div>
@endif
@endsection
