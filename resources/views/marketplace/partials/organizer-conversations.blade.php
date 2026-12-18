@if($filter || $inquiries->total())
    <section class="chat-list" id="organizer-inbox">
        <h2>{{ $filter ? 'Shopper messages' : 'Market conversations' }}</h2>
        @if($filter)
            <p>{{ $filter->name }} · {{ $filter->dateLabel() }}</p>
            <a class="text-link" href="{{ route('marketplace.public.account.messages') }}">All messages</a>
        @endif
        @forelse($inquiries as $entry)
            @continue(!$entry->market)
            <a class="chat-entry" href="{{ route('marketplace.public.account.market-chat', $entry->id) }}">
                <span class="chat-summary">
                    <strong>{{ $entry->asTeam ? 'Private shopper · #'.$entry->id : $entry->market->name }}</strong>
                    <small>
                        @unless($filter){{ $entry->asTeam ? $entry->market->name.' · ' : '' }}{{ $entry->market->starts_at->timezone($entry->market->timezone)->format('M j, Y') }} · @endunless
                        @if($entry->status === 'closed' || !$entry->market->ends_at->isFuture())Closed · @endif
                        {{ $entry->updated_at->diffInSeconds(now()) < 60 ? 'Just now' : $entry->updated_at->diffForHumans() }}
                    </small>
                </span>
                @if($entry->unread_count)<span class="chat-unread">{{ $entry->unread_count }} unread</span>@endif
            </a>
        @empty
            <p>No shopper messages for this date.</p>
        @endforelse
        {{ $inquiries->links('marketplace.partials.pagination') }}
    </section>
@endif
