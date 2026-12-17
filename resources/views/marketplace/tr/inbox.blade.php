@php($noticeCounts = app(\App\Services\Marketplace\MarketplaceNotifications::class)->badges(request()))
@if($noticeCounts)
    @vite('resources/js/marketplace-notice-counts.js')
    <details class="market-mail" data-market-mail>
        <summary aria-label="Inbox and notifications{{ $noticeCounts->total ? ', '.$noticeCounts->total.' unread' : '' }}" title="Inbox and notifications">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 14a4 4 0 0 1-4 4H9l-5 4v-4a3 3 0 0 1-2-3V7a4 4 0 0 1 4-4h11a4 4 0 0 1 4 4zM7 9h9M7 13h6"/></svg>
            <b>Inbox</b>
            @if($noticeCounts->total)<span aria-hidden="true">{{ $noticeCounts->total > 99 ? '99+' : $noticeCounts->total }}</span>@endif
        </summary>
        <div>
            <a class="market-inbox" href="{{ route('marketplace.public.account.messages') }}" aria-label="Inbox{{ $noticeCounts->chats ? ', '.$noticeCounts->chats.' unread' : '' }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 13l3-9h12l3 9v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 13h5l1.5 3h5l1.5-3h5"/></svg>
                Inbox
                @if($noticeCounts->chats)<span aria-hidden="true">{{ $noticeCounts->chats > 99 ? '99+' : $noticeCounts->chats }}</span>@endif
            </a>
            <a href="{{ route('marketplace.public.account.messages', ['new' => 1]) }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8M9 15l1-4 9-9 3 3-9 9z"/></svg>
                New message
            </a>
            @include('marketplace.partials.notification-bell')
            <a href="{{ route('marketplace.public.plus.preferences') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5.5" y="2" width="13" height="20" rx="2.5"/><path d="M10 18h4"/></svg>
                Text alerts
            </a>
        </div>
    </details>
@endif
