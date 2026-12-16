<section class="chat-list">
    <h2>{{ $asShop ? ($compose ? 'Available shoppers' : 'Private messages') : 'Your conversations' }}</h2>
    @forelse($threads as $thread)
        <a class="chat-entry" href="{{ $asShop ? route('marketplace.public.maker.conversation', [$thread->maker_id, $thread->id]) : route('marketplace.public.account.maker-messages', $thread->maker_id) }}">
            @if(!$asShop && isset($portraits[$thread->maker_id]))
                @include('marketplace.partials.craft-avatar',['maker'=>$portraits[$thread->maker_id]])
            @endif
            <span class="chat-summary">
                <strong>{{ $asShop ? ($thread->public_name ?: 'Private shopper').' · #'.$thread->id : $thread->name }}</strong>
                <small>
                    @if($thread->stopped_at)Closed
                    @elseif($thread->last_from_maker === null){{ $asShop ? 'Invited you to write first' : 'Invitation sent' }}
                    @elseif((bool)$thread->last_from_maker === $asShop){{ $asShop ? 'Your shop wrote last' : 'You wrote last' }}
                    @else{{ $asShop ? 'Shopper wrote last' : 'Maker wrote last' }}
                    @endif
                    @php($timestamp = \Illuminate\Support\Carbon::parse($thread->updated_at))
                    · {{ $timestamp->diffInSeconds(now()) < 60 ? 'Just now' : $timestamp->diffForHumans() }}
                </small>
            </span>
            @if($thread->unread_count)<span class="chat-unread">{{ $thread->unread_count }} unread</span>@endif
        </a>
    @empty
        <p>{{ $asShop ? 'When a follower sends a message or invites you to write first, you’ll find them here.' : 'No conversations yet. Select New message to find a maker.' }}</p>
    @endforelse
    {{ $threads->links('marketplace.partials.pagination') }}
</section>
