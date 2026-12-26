@extends('marketplace.layout')
@section('title', 'Watch Live')
@section('body-mode', 'cinema-page')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="watch-channel cinema" data-watch-library>
    @include('marketplace.videos.theater-header')
    <div class="cinema-body cinema-broadcast">
        <h1 class="sr-only">Watch Live</h1>
        @if($liveShows->isNotEmpty())
            @include('marketplace.videos.live')
        @else
            <section class="cinema-empty">
                <h2>No makers are live right now.</h2>
                @if($recording)
                    <article class="recent-film" data-watch-card><h3>{{ $recording->title }}</h3><p>Recorded by <a href="{{ route('marketplace.public.maker', $recording->maker->slug) }}">{{ $recording->maker->name }}</a></p>
                        @include('marketplace.videos.media', ['video' => $recording])
                        @include('marketplace.videos.engagement', ['video' => $recording])
                    </article>
                @endif
                <a class="cinema-more-films" href="{{ route('marketplace.public.watch') }}">
                    Browse videos @include('marketplace.videos.theater-icon', ['icon' => 'next'])
                </a>
            </section>
        @endif
    </div>
</div>
@endsection
