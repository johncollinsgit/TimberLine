<div class="chat-title">
    <h1>{{ $compose ? 'New message' : 'Inbox' }}</h1>
    @if($compose)
        <a class="chat-tool" href="{{ $inboxUrl }}">Shop inbox</a>
    @else
        <a class="chat-tool" href="{{ $inboxUrl }}?new=1">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M9 15l1-4 9-9 3 3-9 9z"/></svg>
            New message
        </a>
    @endif
</div>
@if(!$compose)
    <nav class="chat-links" aria-label="Message shortcuts">
        <a href="{{ $asShop ? route('marketplace.public.account.messages') : route('marketplace.public.account') }}">{{ $asShop ? 'All inboxes' : 'Your account' }}</a>
        <a href="{{ route('marketplace.public.account.notifications',['messages'=>1]) }}">Message notifications</a>
    </nav>
    <div role="status"><a class="chat-tool" href="{{ $inboxUrl }}" data-new-replies hidden>New messages · Show latest</a></div>
@else
    <p class="chat-intro">Choose a shopper who contacted you or invited your shop to write first.</p>
@endif
