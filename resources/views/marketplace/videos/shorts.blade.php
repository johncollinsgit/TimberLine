@extends('marketplace.layout')
@section('title', $videos->first()?->title ?? 'Maker shorts')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
@php
    $signedIn = (bool) app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request());
    $allVideos = route('marketplace.public.watch', array_diff_key($filters, ['format' => true]));
    $nextPage = $videos->nextPageUrl();
@endphp
<div class="shorts-feed" data-shorts-feed data-watch-library>
    <div class="shorts-bar">
        <a class="shorts-back" href="{{ $allVideos }}" aria-label="Back to Watch">
            @include('marketplace.videos.viewer-logo')
            <span><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m14 5-7 7 7 7"/></svg>Watch</span>
        </a>
        <h1>Shorts @if($maker)<span class="sr-only">by {{ $maker->name }}</span>@endif</h1>
        <details class="shorts-library" data-short-library>
            <summary>Library</summary>
            <div class="shorts-popover">
                @include('marketplace.videos.library')
                <a class="text-link" href="{{ route('marketplace.public.watch', ['format' => 'short']) }}">Shorts from all makers</a>
            </div>
        </details>
        @if($videos->isNotEmpty())
            <div class="shorts-arrows" hidden data-short-navigation>
                <button type="button" aria-label="Previous short" aria-keyshortcuts="ArrowUp PageUp" data-short-prev disabled>
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m5 15 7-7 7 7"/></svg>
                </button>
                <button type="button" aria-label="Next short" aria-keyshortcuts="ArrowDown PageDown" data-short-next>
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m5 9 7 7 7-7"/></svg>
                </button>
            </div>
        @endif
    </div>
    @if($videos->isNotEmpty())
        <p id="shorts-help" class="sr-only">Swipe, scroll or use the up and down arrows to change videos. Press M to toggle sound.</p>
        <div class="shorts-track" data-shorts-track tabindex="0" role="region" aria-label="Maker shorts" aria-describedby="shorts-help">
            @foreach($videos as $video)
                @include('marketplace.videos.short-item', [
                    'cards' => collect($cardsByVideo[$video->id] ?? []),
                    'markets' => collect($marketsByVideo[$video->id] ?? []),
                ])
            @endforeach
        </div>
        <div class="shorts-feedback">
            <span role="status" data-short-status></span>
            <a class="text-link" data-shorts-page @if($nextPage) href="{{ $nextPage }}" @else hidden @endif>Load more shorts</a>
        </div>
    @else
        <div class="shorts-empty">
            <h2>No shorts match these filters yet.</h2>
            <a class="text-link" href="{{ route('marketplace.public.watch') }}">Browse all maker videos</a>
        </div>
    @endif
</div>
@endsection
