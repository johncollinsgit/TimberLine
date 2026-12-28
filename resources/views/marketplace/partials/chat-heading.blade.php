<div class="inbox-head">
    <div class="ib-title">
        <div>
            <h{{ $current ? '2' : '1' }}>{{ $writing ? 'New message' : 'Inbox' }}</h{{ $current ? '2' : '1' }}>
            @if($roomName)<span>{{ $roomName }}@if($filterEvent) · {{ $filterEvent->dateLabel() }}@endif</span>@endif
        </div>
        @unless($privateShop)
        <a class="ib-write" href="{{ $composeLink }}" title="{{ $composeLabel }}" aria-label="{{ $composeLabel }}">
            @include('marketplace.partials.maker-glyph',['glyph'=>$writing || $filterEvent ? 'audience':'pen'])
            <span class="ib-sr">{{ $composeLabel }}</span>
        </a>
        @endunless
    </div>
    @if($writing)<p>Choose a shopper who contacted you or invited your shop to write first.</p>@endif
    @if($rows->isNotEmpty())
        <label class="ib-find" hidden>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m16 16 5 5"/></svg>
            <input type="search" autocomplete="off" placeholder="{{ $pagers->isEmpty() ? 'Search conversations' : 'Search this page' }}" aria-label="Search conversations">
        </label>
        @unless($writing)
            <div class="ib-filters" role="group" aria-label="Filter messages" hidden>
                @foreach(['All','Unread',...$groups->reject(fn($g)=>$g==='Direct')->values()->all()] as $group)
                    <button type="button" data-inbox-filter="{{ $group }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $group }}</button>
                @endforeach
            </div>
        @endunless
    @endif
    <div role="status"><a class="ib-update" href="{{ $inboxUrl }}" data-new-replies hidden>New messages · Show latest</a></div>
</div>
