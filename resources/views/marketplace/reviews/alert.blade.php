@php($created = \Illuminate\Support\Carbon::parse($item->created_at))
<li class="notice-discussion" id="review-notice-{{ $item->event_key }}">
    <div class="notice-film">
        <span class="notice-camera" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3Z"/></svg>
        </span>
        <div>
            <strong>@unless($item->read_at)<span class="notice-dot" aria-label="Unread" role="img"></span>@endunless {{ $item->message }}</strong>
            @if($title = $products[$item->event_key]['title'] ?? null)<span>{{ $title }}</span>@endif
        </div>
    </div>
    <form method="post" action="{{ route('marketplace.public.account.notifications.review', $item->event_key) }}">
        @csrf
        <input type="hidden" name="page" value="{{ $items->currentPage() }}">
        <time datetime="{{ $created->toIso8601String() }}">{{ $created->diffInSeconds(now()) < 60 ? 'Just now' : $created->diffForHumans() }}</time>
        <button class="button compact">View review</button>
    </form>
</li>
