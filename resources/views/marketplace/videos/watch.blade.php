@extends('marketplace.layout')
@section('title', 'Watch the makers')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="page-shell watch-channel" data-watch-library>
    <div class="watch-collection-head">
    <h1 class="{{ $maker ? '' : 'sr-only' }}">{{ $maker ? 'Watch '.$maker->name : 'Watch the makers' }}</h1>
    @if(!empty($filters['playlist']))
        <a class="text-link" href="{{ route('marketplace.public.watch', ['maker' => $maker->slug]) }}">Playlist · {{ $filters['playlist'] }} ×</a>
    @endif
    @if($hasClips)
        <a class="mm-open-clips" href="{{ route('marketplace.public.watch.clips', array_filter(['maker' => $maker?->slug])) }}">
            <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20"><rect x="5" y="1" width="14" height="22" rx="4" stroke="currentColor" stroke-width="2" fill="none"/><path fill="currentColor" d="M10 8v8l6-4Z"/></svg>
            Watch clips
        </a>
    @endif
    <details class="watch-shelf"><summary>My library</summary>
        @include('marketplace.videos.library')
    </details>
    </div>
    @php($lead = !$filters && $videos->onFirstPage() ? $videos->first() : null)
    @if($lead)
        @include('marketplace.videos.tile', ['video' => $lead, 'featured' => true])
    @endif
    <nav class="watch-filters" aria-label="Video theme">
        @foreach(['' => 'All themes', ...\App\Models\Marketplace\MakerVideo::THEMES] as $theme => $label)
            <a href="{{ route('marketplace.public.watch', array_filter([...$filters, 'theme' => $theme])) }}" @if((string) ($filters['theme'] ?? '') === $theme) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <nav class="watch-filters" aria-label="Video length">
        @foreach(['' => 'All lengths', 'short' => 'Shorts', 'long' => 'Long videos'] as $format => $label)
            <a href="{{ route('marketplace.public.watch', array_filter([...$filters, 'format' => $format])) }}" @if((string) ($filters['format'] ?? '') === $format) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if($maker)<p><a href="{{ route('marketplace.public.watch', array_diff_key($filters, ['maker' => true, 'playlist' => true])) }}">See videos from all makers</a></p>@endif
    <div class="watch-grid">
        @forelse($videos as $video)
            @unless($lead && $lead->is($video)) @include('marketplace.videos.tile') @endunless
        @empty
            <div>
                @if($filters)<h2>No videos match these filters yet.</h2><a class="text-link" href="{{ route('marketplace.public.watch') }}">Browse all maker videos</a>
                @else<h2>The makers are getting ready.</h2><p>Published maker videos will appear here.</p><a class="text-link" href="{{ route('marketplace.public.makers') }}">Explore the maker directory</a>
                @endif
            </div>
        @endforelse
    </div>
    {{ $videos->links('marketplace.partials.pagination') }}
    <a class="text-link" href="{{ route('marketplace.public.sell') }}#creator-start">Share your own maker videos</a>
</div>
@endsection
