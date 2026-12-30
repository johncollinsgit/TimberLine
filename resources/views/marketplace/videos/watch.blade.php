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
        $lineup = ($basketPreview ?? false) && $lead;
        $upNext = $lineup ? $more->take(5) : collect();
        $more = $more->slice($upNext->count());
        $extraClips = collect();
        if (($basketPreview ?? false) && $rail->count() > 6) {
            $extraClips = $rail->slice(6);
            $rail = $rail->take(6);
        }
    @endphp
    <div class="cinema-body">
        <h1 class="sr-only">{{ $maker ? 'Watch '.$maker->name : 'Watch the makers' }}</h1>
        @if($searching)
            <div class="cinema-row"><h2>Results for “{{ $filters['q'] }}”</h2><a href="{{ route('marketplace.public.watch') }}">Clear search</a></div>
        @endif
        @if($filters)
            <nav class="cinema-browse" aria-label="Video filters">
                @if($maker)<strong>{{ $maker->name }}</strong>@endif
                @if($maker)<a href="{{ route('marketplace.public.watch', array_diff_key($filters, ['maker'=>true, 'playlist'=>true])) }}">See videos from all makers</a>@endif
                @if(isset($filters['playlist']))<a href="{{ route('marketplace.public.watch', ['maker'=>$maker->slug]) }}">Playlist · {{ $filters['playlist'] }} ×</a>@endif
                @foreach([''=>'All lengths', 'long'=>'Long videos', 'short'=>'Clips'] as $key => $label)
                    <a href="{{ route('marketplace.public.watch', array_filter([...$filters, 'format'=>$key], 'strlen')) }}" @if(($filters['format'] ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
        @if($lead || $shorts->isNotEmpty())
            <div class="{{ $lineup ? 'cinema-lineup' : 'cinema-top' }}">
                @if($lead) @include('marketplace.videos.theater-card', ['video'=>$lead, 'spotlight'=>true]) @endif
                @if($rail->isNotEmpty())
                    @include('marketplace.videos.theater-rail', ['items'=>$rail])
                @endif
                @if($upNext->isNotEmpty())
                    <section class="cinema-up-next" aria-label="Up next">
                        <div class="cinema-row">
                            <h2>Up next @if($personalized)<span class="sr-only">More for you</span>@endif</h2>
                            <label hidden data-queue-auto>Autoplay <input type="checkbox" role="switch"></label>
                        </div>
                        @foreach($upNext as $video)
                            @include('marketplace.videos.theater-card', ['spotlight'=>false])
                        @endforeach
                    </section>
                @endif
            </div>
        @endif
        @if($more->isNotEmpty())
            <section class="cinema-more">
                @unless($searching)
                    <div class="cinema-row">
                        <h2>{{ $lead ? ($personalized ? 'More for you' : 'More to watch') : 'Videos' }}</h2>
                        @unless(isset($filters['format']))
                            <a href="{{ route('marketplace.public.watch', [...$filters, 'format'=>'long']) }}">Long videos @include('marketplace.videos.theater-icon', ['icon'=>'next'])</a>
                        @endunless
                    </div>
                @endunless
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
        @if($extraClips->isNotEmpty())
            @include('marketplace.videos.theater-rail', ['items'=>$extraClips, 'additional'=>true])
        @endif
        {{ $videos->links('marketplace.partials.pagination') }}
        <nav class="cinema-discover" aria-label="Explore beyond Watch">
            <a href="{{ route('marketplace.public.stories') }}">Explore Community</a>
            @if($scope === 'guest')
                <a href="{{ route('marketplace.public.sell') }}">Join as a maker</a>
            @else
                <a href="{{ route('marketplace.public.makers') }}">Find makers</a>
            @endif
        </nav>
    </div>
</div>
@endsection
