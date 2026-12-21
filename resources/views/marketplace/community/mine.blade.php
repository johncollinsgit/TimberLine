@extends('marketplace.layout')
@section('title', 'Your contributions')
@section('content')
<div class="page-shell community-page studio-mine">
    <header class="studio-mine-head">
        <h1>My posts</h1><a class="button compact secondary" href="{{ route('marketplace.public.stories') }}">Browse stories</a>
    </header>
    @if(session('story_receipt'))
        @php($receipt = $entries->getCollection()->find(session('story_receipt')))
        @if($receipt && $receipt->status === 'pending')
            <div class="studio-receipt" role="status"><strong>Pending review · {{ $receipt->public_name }}</strong><span>Your post will be public once approved.</span></div>
        @endif
        @push('scripts')
            <script>
                try {
                    const key = @json(session('story_key'));
                    for (const name of Object.keys(sessionStorage)) {
                        if (name.startsWith('mm:story:') && JSON.parse(sessionStorage.getItem(name))?.key === key) sessionStorage.removeItem(name);
                    }
                } catch {}
            </script>
        @endpush
    @endif
    @forelse($entries as $entry)
        <article class="community-entry">
            <header><strong>{{ $entry->video_id ? 'Video comment' : ($entry->parent_id ? 'Comment' : 'Post') }} by {{ $entry->public_name }}</strong>
                <small>{{ ucfirst($entry->status) }}</small>
            </header>
            @if($entry->story_context && $entry->status === 'published')
                <a class="button compact secondary" href="{{ route('marketplace.public.community.show', $entry->id) }}">Open story</a>
            @endif
            @if($entry->video_id && $entry->status === 'published')
                <a class="text-link" href="{{ route('marketplace.public.watch.show', ['videoId' => $entry->video_id, 'comments' => $entry->video_id]) }}#video-comments-{{ $entry->video_id }}">Open video</a>
            @endif
            @if($entry->story_context)
                @include('marketplace.community.story-links', ['fullStory' => true])
            @elseif($entry->body)
                <p class="preserve-lines">{{ $entry->body }}</p>
            @endif
            @if($entry->photo)
                <img class="community-photo" src="{{ route('marketplace.public.community.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">
                @if(in_array($entry->status, ['published', 'pending'], true))
                    <form method="post" action="{{ route('marketplace.public.community.consent', $entry->id) }}">
                        @csrf<input type="hidden" name="allowed" value="{{ $entry->photo->feature_consented_at ? 0 : 1 }}">
                        <button class="button compact secondary">{{ $entry->photo->feature_consented_at ? 'Stop featuring this photo' : 'Allow public gallery use' }}</button>
                    </form>
                @endif
            @endif
            @if($entry->status !== 'withdrawn')
                <details class="studio-withdraw">
                    <summary>Withdraw {{ $entry->parent_id || $entry->video_id ? 'comment' : 'post' }}</summary>
                    <small>This removes it from public view and review. You can’t undo this.</small>
                    <form method="post" action="{{ route('marketplace.public.community.withdraw', $entry->id) }}">@csrf<button class="button compact secondary">Confirm withdrawal</button></form>
                </details>
            @endif
        </article>
    @empty<p>Your submitted posts and comments will appear here.</p>@endforelse
    {{ $entries->links('marketplace.partials.pagination') }}
</div>
@endsection
