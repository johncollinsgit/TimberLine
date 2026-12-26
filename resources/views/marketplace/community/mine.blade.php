@extends('marketplace.layout')
@section('title', 'Your contributions')
@section('content')
<div class="page-shell community-page studio-mine">
    <header class="studio-mine-head">
        <h1>My posts</h1><a class="button compact secondary" href="{{ route('marketplace.public.stories') }}">Browse stories</a>
    </header>
    @include('marketplace.community.unsent-posts')
    @if(session('story_receipt'))
        <span hidden data-story-receipt="{{ session('story_key') }}"></span>
        @push('scripts')
            @vite('resources/js/marketplace-story-draft.js')
        @endpush
    @endif
    @forelse($entries as $entry)
        <article class="community-entry" id="contribution-{{ $entry->id }}">
            @include('marketplace.community.notice-back')
            <header><strong>{{ $entry->video_id ? 'Video comment' : ($entry->parent_id ? 'Comment' : 'Post') }} by {{ $entry->public_name }}</strong>
                @if($entry->status === 'pending')
                    <small @if(session('story_receipt') === $entry->id) role="status" @endif>Pending review</small>
                @else
                    <small>{{ ucfirst($entry->status) }}</small>
                @endif
            </header>
            @if($entry->status === 'pending' && $entry->actor_kind === 'maker' && $linkedShops->containsStrict($entry->maker_id) && in_array($entry->id, $profilePosts, true))
                <small>Shop and personal profile after approval</small>
            @endif
            @if($entry->story_context)
                @php([$destinations, $issue] = app(\App\Services\Marketplace\StudioStories::class)->review($entry))
                @include('marketplace.community.story-links', ['fullStory' => true, 'resolvedLinks' => $destinations])
                @if($issue)<p><strong>{{ $issue }}</strong></p>@endif
            @elseif($entry->body)
                <p class="preserve-lines">{{ $entry->body }}</p>
            @endif
            @if($discussions->has($entry->id))
                <a class="button compact secondary" href="{{ route('marketplace.public.watch.discussion', $entry->id) }}">{{ $entry->parent_id ? 'View reply' : 'View comment' }}</a>
            @elseif(!$entry->video_id && $entry->status === 'pending' && $entry->parent_id && $posts->has($entry->parent_id))
                <a class="button compact secondary" href="{{ route('marketplace.public.community.show', $entry->parent_id) }}#comments">Back to discussion</a>
            @elseif($posts->has($entry->id))
                <a class="button compact secondary" href="{{ route('marketplace.public.community.permalink', $entry->id) }}">{{ $entry->parent_id ? 'View comment' : 'Open story' }}</a>
            @endif
            @if($personal->has($entry->id))
                @include('marketplace.social.profile-post', ['profile' => $publicProfile, 'show' => !in_array($entry->id, $profilePosts)])
            @endif
            @if($entry->story_context && $entry->status === 'pending' && $actors->has($entry->actor_kind.':'.($entry->maker_id ?? $entry->market_id)))
                @php($editor = $entry->maker_id ? 'marketplace.public.maker.update' : 'marketplace.public.organizer.story')
                <a class="button compact" href="{{ route($editor, ['id' => $entry->maker_id ?? $entry->market_id, 'revise' => $entry->id]) }}">{{ $issue ? 'Fix post' : 'Edit post' }}</a>
            @endif
            @if($entry->photo)
                <img class="community-photo" src="{{ route('marketplace.public.community.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">
                @if(!$privateThreads->has($entry->parent_id ?? $entry->id) && in_array($entry->status, ['published', 'pending'], true))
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
    @empty<p>No submitted posts yet.</p>@endforelse
    {{ $entries->links('marketplace.partials.pagination') }}
</div>
@endsection
