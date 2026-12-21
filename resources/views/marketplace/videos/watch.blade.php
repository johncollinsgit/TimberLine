@extends('marketplace.layout')
@section('title', 'Watch the makers')
@section('body-mode', 'cinema-page')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="watch-channel cinema" data-watch-library @if($basketPreview ?? false) data-watch-index @endif>
    @include('marketplace.videos.theater-header')
    @php
        $searching = isset($filters['q']);
        $lead = !$searching && $videos->onFirstPage() ? $videos->first() : null;
        $rail = $shorts;
        if (($basketPreview ?? false) && !$searching && $videos->onFirstPage()) {
            // Never embed or auto-start an external video. Keep every film on one shelf only.
            $native = fn ($item) => !$item->youtubeFilm();
            $lead = $videos->getCollection()->first($native) ?? $shorts->first($native) ?? $lead ?? $shorts->first();
            $rail = $shorts->reject(fn ($item) => $lead?->is($item))->values();
        }
        $more = $videos->getCollection()->reject(fn ($item) => $lead && $lead->is($item));
        if (($basketPreview ?? false) && $rail->count() > 6) {
            $more = $more->concat($rail->slice(6))->sortByDesc('publish_at');
            $rail = $rail->take(6);
        }
    @endphp
    <div class="cinema-body">
        <h1 class="sr-only">{{ $maker ? 'Watch '.$maker->name : 'Watch the makers' }}</h1>
        @if($searching)
            <div class="cinema-row"><h2>Results for “{{ $filters['q'] }}”</h2><a href="{{ route('marketplace.public.watch') }}">Clear search</a></div>
        @endif
        @if($lead || $shorts->isNotEmpty())
            <div class="cinema-top">
                @if($lead) @include('marketplace.videos.theater-card', ['video'=>$lead, 'spotlight'=>true]) @endif
                @if($rail->isNotEmpty())
                    @include('marketplace.videos.theater-rail', ['items'=>$rail])
                @endif
            </div>
        @endif
        @if($filters)
            <nav class="cinema-browse" aria-label="Video filters">
                @if($maker)<a href="{{ route('marketplace.public.watch', array_diff_key($filters, ['maker'=>true, 'playlist'=>true])) }}">See videos from all makers</a>@endif
                @if(isset($filters['playlist']))<a href="{{ route('marketplace.public.watch', ['maker'=>$maker->slug]) }}">Playlist · {{ $filters['playlist'] }} ×</a>@endif
                @foreach([''=>'All lengths', 'long'=>'Long videos', 'short'=>'Shorts'] as $key => $label)
                    <a href="{{ route('marketplace.public.watch', array_filter([...$filters, 'format'=>$key], 'strlen')) }}" @if(($filters['format'] ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
        @if($more->isNotEmpty())
            <section class="cinema-more">
                @unless($searching)<div class="cinema-row"><h2>More to watch</h2><a href="{{ route('marketplace.public.watch', [...$filters, 'format'=>'long']) }}">Long videos @include('marketplace.videos.theater-icon', ['icon'=>'next'])</a></div>@endunless
                <div class="cinema-grid">
                    @foreach($more as $video)
                        @include('marketplace.videos.theater-card', ['spotlight'=>false])
                    @endforeach
                </div>
            </section>
        @elseif(!$lead && $shorts->isEmpty())
            <div class="cinema-empty">
                @if($filters)<h2>No videos match these filters yet.</h2><a href="{{ route('marketplace.public.watch') }}">Browse all maker videos</a>
                @else<h2>The makers are getting ready.</h2><a href="{{ route('marketplace.public.makers') }}">Explore the maker directory</a>@endif
            </div>
        @endif
        {{ $videos->links('marketplace.partials.pagination') }}
        <a class="cinema-invite" href="{{ route('marketplace.public.sell') }}">Share your own maker videos</a>
    </div>
</div>
@endsection
