@extends('marketplace.layout')
@section('title', 'Watch the makers')
@section('body-mode', 'cinema-page')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="watch-channel cinema" data-watch-library>
    @include('marketplace.videos.theater-header')
    @php
        $searching = isset($filters['q']);
        $lead = !$searching && $videos->onFirstPage() ? $videos->first() : null;
        $more = $videos->getCollection()->reject(fn ($item) => $lead && $lead->is($item));
    @endphp
    <div class="cinema-body">
        <h1 class="sr-only">{{ $maker ? 'Watch '.$maker->name : 'Watch the makers' }}</h1>
        @if($searching)
            <div class="cinema-row"><h2>Results for “{{ $filters['q'] }}”</h2><a href="{{ route('marketplace.public.watch') }}">Clear search</a></div>
        @endif
        @if($lead || $shorts->isNotEmpty())
            <div class="cinema-top">
                @if($lead) @include('marketplace.videos.theater-card', ['video'=>$lead, 'spotlight'=>true]) @endif
                @if($shorts->isNotEmpty())
                    @include('marketplace.videos.theater-rail', ['items'=>$shorts, 'label'=>'Shorts', 'backstage'=>false])
                @endif
            </div>
        @endif
        @if($behind->isNotEmpty())
            @include('marketplace.videos.theater-rail', ['items'=>$behind, 'label'=>'Behind the scenes', 'backstage'=>true])
        @endif
        @if($filters)
            <nav class="cinema-browse" aria-label="Video filters">
                @if($maker)<a href="{{ route('marketplace.public.watch', array_diff_key($filters, ['maker'=>true, 'playlist'=>true])) }}">See videos from all makers</a>@endif
                @if(isset($filters['playlist']))<a href="{{ route('marketplace.public.watch', ['maker'=>$maker->slug]) }}">Playlist · {{ $filters['playlist'] }} ×</a>@endif
                @foreach([''=>'All lengths', 'long'=>'Long videos', 'short'=>'Shorts'] as $key => $label)
                    <a href="{{ route('marketplace.public.watch', array_filter([...$filters, 'format'=>$key], 'strlen')) }}" @if(($filters['format'] ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                @foreach([''=>'All themes', ...\App\Models\Marketplace\MakerVideo::THEMES] as $key => $label)
                    <a href="{{ route('marketplace.public.watch', array_filter([...$filters, 'theme'=>$key], 'strlen')) }}" @if(($filters['theme'] ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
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
        <a class="cinema-invite" href="{{ route('marketplace.public.sell') }}#creator-start">Share your own maker videos</a>
    </div>
</div>
@endsection
