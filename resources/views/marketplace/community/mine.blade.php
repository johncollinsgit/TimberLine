@extends('marketplace.layout')
@section('title', 'Your contributions')
@section('content')
<div class="page-shell community-page">
    <a class="back-link" href="{{ route('marketplace.public.community.index') }}">Community</a><h1>Your contributions</h1>
    @forelse($entries as $entry)
        <article class="community-entry">
            <header><strong>{{ $entry->video_id ? 'Video comment' : ($entry->parent_id ? 'Comment' : 'Post') }} by {{ $entry->public_name }}</strong>
                <small>{{ ucfirst($entry->status) }}</small>
            </header>
            @if($entry->video_id && $entry->status === 'published')
                <a class="text-link" href="{{ route('marketplace.public.watch.show', ['videoId' => $entry->video_id, 'comments' => $entry->video_id]) }}#video-comments-{{ $entry->video_id }}">Open video</a>
            @endif
            @if($entry->body)<p class="preserve-lines">{{ $entry->body }}</p>@endif
            @if($entry->photo)
                <img class="community-photo" src="{{ route('marketplace.public.community.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">
                @if(in_array($entry->status, ['published', 'pending'], true))
                    <form method="post" action="{{ route('marketplace.public.community.consent', $entry->id) }}">
                        @csrf<input type="hidden" name="allowed" value="{{ $entry->photo->feature_consented_at ? 0 : 1 }}">
                        <button class="text-button">{{ $entry->photo->feature_consented_at ? 'Withdraw permission to feature this photo' : 'Allow this photo to appear in the public featured gallery' }}</button>
                    </form>
                @endif
            @endif
            @if($entry->status !== 'withdrawn')
                <form method="post" action="{{ route('marketplace.public.community.withdraw', $entry->id) }}">@csrf<button class="text-button">Withdraw {{ $entry->parent_id || $entry->video_id ? 'comment' : 'post' }}</button></form>
            @endif
        </article>
    @empty<p>Your submitted posts and comments will appear here.</p>@endforelse
    {{ $entries->links('marketplace.partials.pagination') }}
</div>
@endsection
