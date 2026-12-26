@extends('marketplace.layout')
@section('title', 'Featured community photos')
@section('content')
<div class="page-shell community-page community-photo-page">
    @if($entries->isEmpty())
        @include('marketplace.community.photo-heading', [
            'cover' => $emptyCover, 'heading' => 'Featured community photos',
            'description' => 'Featured photos will appear here when selected by the marketplace team with the photographer’s permission.',
            'actionUrl' => route('marketplace.public.community.index'), 'actionLabel' => 'Explore community posts',
        ])
    @else
    <a class="back-link" href="{{ route('marketplace.public.community.index') }}">Community</a><h1>Featured community photos</h1>
    <div class="community-gallery">
        @foreach($entries as $entry)
            <figure>
                <a data-photo-group="featured" data-photo-entry="{{ route('marketplace.public.community.permalink', $entry->id) }}" data-photo-title="{{ $entry->public_name }}" href="{{ route('marketplace.public.community.permalink', $entry->id) }}">
                    <img class="community-photo" src="{{ route('marketplace.public.community.featured.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">
                </a>
                <figcaption>
                    @if($authorUrl = $entry->authorUrl())
                        <a class="community-author" href="{{ $authorUrl }}">{{ $entry->public_name }}</a>
                    @else{{ $entry->public_name }}@endif
                </figcaption>
            </figure>
        @endforeach
    </div>
    {{ $entries->links('marketplace.partials.pagination') }}
    @endif
</div>
@endsection
