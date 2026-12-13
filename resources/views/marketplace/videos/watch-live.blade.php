@extends('marketplace.layout')
@section('title', 'Watch Live')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="page-shell watch-channel">
    <h1>Watch Live</h1>
    @if($liveShows->isNotEmpty())
        @include('marketplace.videos.live')
    @else
        <section class="craft-empty">
            <h2>No makers are live right now.</h2>
            @if($recording)
                <article class="recent-film" data-watch-card><h3>{{ $recording->title }}</h3><p>Recorded by <a href="{{ route('marketplace.public.maker', $recording->maker->slug) }}">{{ $recording->maker->name }}</a></p>
                    @include('marketplace.videos.media', ['video' => $recording])
                    @include('marketplace.videos.engagement', ['video' => $recording])
                </article>
            @endif
            <a class="button secondary"  href="{{ route('marketplace.public.watch') }}">Browse recorded maker videos</a>
        </section>
    @endif
</div>
@endsection
