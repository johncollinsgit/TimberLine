@extends('marketplace.layout')
@section('title', 'Maker clips')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
@if($clips->isNotEmpty())
<div class="watch-channel clip-room" data-clips data-watch-library>
    <a class="clip-back" href="{{ route('marketplace.public.watch') }}" aria-label="Back to Watch" title="Back to Watch">
        <svg viewBox="0 0 24 24" aria-hidden="true" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m10 5-7 7 7 7M3 12h18"/></svg>
    </a>
    <dialog class="clip-sheet" aria-label="Video library" data-clip-library>
        <form method="dialog"><button class="clip-close" aria-label="Close">×</button></form>
        @include('marketplace.videos.library')
    </dialog>
    <div class="clip-stack" tabindex="0" aria-label="Maker clips">
        @foreach($clips as $video)
            @php($watchUrl = route('marketplace.public.watch.show', $video->id))
            @php($makerUrl = route('marketplace.public.maker', $video->maker->slug))
            <article class="clip-frame" id="clip-{{ $video->id }}" data-film-detail data-clip data-clip-id="{{ $video->id }}" data-share-url="{{ $watchUrl }}" aria-label="{{ $video->title }}">
                <div class="clip-screen" data-watch-card>
                    @include('marketplace.videos.media', ['detail' => true])
                    <div class="clip-top">
                        <a class="clip-profile" href="{{ $makerUrl }}" aria-label="Visit {{ $video->maker->name }}" title="{{ $video->maker->name }}">@include('marketplace.partials.craft-avatar', ['maker' => $video->maker])</a>
                    </div>
                    <div class="clip-label">
                        <a class="clip-maker" href="{{ $makerUrl }}">@include('marketplace.partials.craft-avatar', ['maker' => $video->maker])<strong>{{ $video->maker->name }}</strong></a>
                        <button class="clip-name" data-clip-open>{{ $video->title }}</button>
                    </div>
                    <div class="clip-tools">@include('marketplace.videos.save')</div>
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
                    @include('marketplace.videos.transcript', ['clipSuffix' => '-'.$video->id, 'cards' => collect()])
                    <a class="clip-option" href="{{ $watchUrl }}">Full player and products</a>
                    <a class="clip-option" href="{{ $makerUrl }}">Visit {{ $video->maker->name }}</a>
                    <button class="clip-option" data-open-library>Watch later</button>
                    @if(app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request()))
                        @include('marketplace.social.report', ['reportKind' => 'video', 'reportId' => $video->id])
                    @else
                        <a class="clip-option" href="{{ route('marketplace.public.account') }}">Sign in to report this video</a>
                    @endif
                </dialog>
            </article>
        @endforeach
        @if($clips->hasMorePages())<div class="clip-more"><a href="{{ $clips->nextPageUrl() }}">More clips</a></div>@endif
    </div>
    <div class="clip-nav" aria-label="Choose a clip"></div>
    <span class="clip-note" role="status"></span>
</div>
@else
    <div class="page-shell"><h1>Maker clips</h1>
        @if($clips->hasMorePages())<a href="{{ $clips->nextPageUrl() }}">More clips</a>@endif
        <a class="text-link" href="{{ route('marketplace.public.watch') }}">Browse all videos</a>
    </div>
@endif
@endsection
