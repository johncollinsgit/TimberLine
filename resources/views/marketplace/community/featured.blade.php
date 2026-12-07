@extends('marketplace.layout')
@section('title', 'Featured community photos')
@section('content')
<div class="page-shell community-page">
    <a class="back-link" href="{{ route('marketplace.public.community.index') }}">← Community</a><h1>Featured community photos</h1>
    <div class="community-gallery">
        @forelse($entries as $entry)
            <figure>
                <a href="{{ route('marketplace.public.community.show', $entry->parent_id ?? $entry->id) }}#community-{{ $entry->id }}">
                    <img class="community-photo" src="{{ route('marketplace.public.community.featured.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">
                    <figcaption>{{ $entry->public_name }}</figcaption>
                </a>
            </figure>
        @empty<p>Featured photos will appear here when selected by the marketplace team with the photographer’s permission.</p>@endforelse
    </div>
    {{ $entries->links() }}
</div>
@endsection
