@php
    $public = $entry->status === 'published';
    $reply = (bool) $entry->parent_id;
    $title = match ($item->kind) {
        'community_reply' => $entry->public_name.' commented',
        'community_like' => $reply ? 'Like on your comment' : 'Like on your post',
        default => ($reply ? 'Your comment' : 'Your post').match ($entry->status) {
            'published' => ' is live', 'hidden' => ' was removed', default => ' was declined',
        },
    };
    $action = $public ? ($reply ? 'View comment' : 'Open post') : 'View decision';
    $created = \Illuminate\Support\Carbon::parse($item->created_at);
@endphp
<li class="notice-discussion story-alert" id="story-notice-{{ $item->event_key }}">
    <div class="story-alert-heading">
        <span class="story-alert-icon" aria-hidden="true">@include('marketplace.partials.story-action-icon', ['actionIcon' => $item->kind === 'community_like' ? 'like' : 'comment'])</span>
        <div>
            <strong>{{ $title }}</strong>
            @if($public && !$entry->story_context && filled($entry->body))
                <p>{{ Str::limit(Str::squish($entry->body), 96, '…') }}</p>
            @endif
        </div>
        @unless($item->read_at)
            <form method="post" action="{{ route('marketplace.public.account.notifications.read', $item->event_key) }}">
                @csrf
                <button class="story-read" aria-label="Unread. Mark as read" title="Mark as read">
                    <span class="notice-dot"></span>
                </button>
            </form>
        @endunless
    </div>
    <form method="post" action="{{ route('marketplace.public.account.notifications.story', $item->event_key) }}">
        @csrf
        <input type="hidden" name="page" value="{{ $items->currentPage() }}">
        @if($public)<a class="story-alert-date" href="{{ route('marketplace.public.community.permalink', $entry->id) }}" aria-label="Permalink · {{ $created->format('M j, Y') }}">@endif
        <time datetime="{{ $created->toIso8601String() }}">{{ $created->diffInSeconds(now()) < 60 ? 'Just now' : $created->diffForHumans() }}</time>
        @if($public)</a>@endif
        <button class="button compact" aria-description="{{ $item->message }}">{{ $action }}</button>
    </form>
</li>
