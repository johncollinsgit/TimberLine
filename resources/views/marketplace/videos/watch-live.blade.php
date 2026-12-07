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
            <a class="text-link" href="{{ route('marketplace.public.watch') }}">Browse recorded maker videos →</a>
        </section>
    @endif
</div>
@endsection
