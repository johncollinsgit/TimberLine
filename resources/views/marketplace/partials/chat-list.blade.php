@pushOnce('head', 'mm-inbox')
    @vite('resources/js/marketplace-inbox.js')
@endPushOnce
@php
    $rows = \App\Services\Marketplace\ConversationInbox::rows($desk);
    $privateShop = $desk['shop'] && $desk['shop']->status !== 'approved';
    $writing = $desk['compose'] && !$privateShop;
    $inboxUrl = $desk['url'];
    $filterEvent = $desk['filter'] ?? null;
    $roomName = $desk['shop']?->name ?? $filterEvent?->name;
    $pagers = collect([$desk['threads'] ?? null, $desk['inquiries'] ?? null])->filter(fn($pages)=>$pages?->hasPages());
    $groups = $rows->pluck('group')->unique();
    $unread = $rows->sum('unread');
    $composeLink = $writing || $filterEvent ? $inboxUrl : $inboxUrl.'?new=1';
    $composeLabel = $writing ? 'Shop inbox' : ($filterEvent ? 'All messages' : 'New message');
@endphp
<aside class="inbox-rail" aria-label="Conversations" @if($filterEvent) id="organizer-inbox" @endif>
    @include('marketplace.partials.chat-heading')
    <div class="inbox-stream">
        @if($filterEvent)
            <h2>Shopper messages</h2>
        @endif
        @forelse($rows as $item)
            <a class="inbox-row" href="{{ $item['url'] }}" data-inbox-row="{{ $item['group'] }}" data-unread="{{ (int)$item['unread'] }}"
                @if($current===$item['key']) aria-current="page" @endif>
                <span class="ib-avatar" data-kind="{{ $item['group'] }}" aria-hidden="true">
                    @if(filled($item['photo']??null))
                        <img src="{{ $item['photo'] }}" alt="" referrerpolicy="no-referrer" loading="lazy">
                    @else
                        @include('marketplace.partials.maker-glyph',['glyph'=>$item['icon']])
                    @endif
                </span>
                <span class="ib-copy">
                    <strong>{{ $item['name'] }}</strong>
                    <span class="ib-context">
                        @unless(str_starts_with($item['name'],'Private shopper · #'))<b>{{ $item['tag'] }}</b>@endunless
                        @if($item['detail'] && !in_array($item['detail'],['Shopper wrote last','Maker wrote last','Your shop wrote last','You wrote last']))
                            <span>{{ $item['detail'] }}</span>
                        @endif
                    </span>
                </span>
                <span class="ib-tail">
                    @php($when=$item['time']->copy()->timezone('America/New_York'))
                    <time datetime="{{ $when->toIso8601String() }}">{{ $when->isToday() ? $when->format('g:i a') : $when->format('M j') }}</time>
                    @if($item['unread'])<span class="ib-unread"><span aria-hidden="true">{{ $item['unread'] }}</span><span class="ib-sr">{{ $item['unread'] }} unread</span></span>@endif
                </span>
            </a>
        @empty
            <div class="ib-empty">
                <strong>{{ $filterEvent ? 'No shopper messages for this date.' : ($writing ? 'No invitations yet' : 'No messages yet') }}</strong>
                @if($privateShop)
                    <p>Shoppers can message you once your shop is approved.</p>
                    <a class="ib-primary" href="{{ route('marketplace.public.maker.shop-preview', $desk['shop']->id) }}">Preview shop</a>
                @elseif($desk['shop'])
                    <p>Shoppers can message you from your shop.</p>
                @endif
            </div>
        @endforelse
        <div class="ib-empty" data-no-results role="status" hidden>No matches <button type="button" data-inbox-clear>Clear filters</button></div>
        @foreach($pagers as $pages)
            {{ $pages->links('marketplace.partials.pagination') }}
        @endforeach
        @unless($writing || $filterEvent)
            @include('marketplace.partials.organizer-conversations')
        @endunless
    </div>
    <div class="ib-foot">
        <a href="{{ $desk['shop'] ? route('marketplace.public.account.messages') : route('marketplace.public.account') }}">
            @include('marketplace.partials.maker-glyph',['glyph'=>'customers']){{ $desk['shop'] ? 'All inboxes' : 'Your account' }}
        </a>
        <a href="{{ route('marketplace.public.account.notifications',['messages'=>1]) }}">@include('marketplace.partials.maker-glyph',['glyph'=>'bell']) Message notifications</a>
    </div>
</aside>
@if(!$current)
<section class="inbox-start">
    <div class="ib-picture" aria-hidden="true">
        <img src="/images/marketplace/welcome/blue-ridge.webp" alt="">
        <span>@include('marketplace.partials.maker-glyph',['glyph'=>'audience'])</span>
    </div>
    @if($rows->isNotEmpty())
        <h2>{{ $writing ? 'Who would you like to message?' : ($unread ? $unread.' '.Str::plural('unread message', $unread) : 'Your conversations') }}</h2>
        @php($first = $rows->firstWhere('unread','>',0) ?? $rows->first())
        <a class="ib-primary" href="{{ $first['url'] }}">{{ $writing ? 'Message '.$first['name'] : ($unread ? 'Open first unread' : 'Open latest') }} @include('marketplace.partials.maker-glyph',['glyph'=>'next'])</a>
    @elseif($privateShop)
        <h2>Your shop is still private</h2>
        <a class="ib-primary" href="{{ route('marketplace.public.maker.setup', $desk['shop']->id) }}">Continue setup</a>
    @elseif($desk['shop'])
        <h2>Share your shop</h2>
        <a class="ib-primary" href="{{ route('marketplace.public.maker', $desk['shop']->slug) }}">View shop @include('marketplace.partials.maker-glyph',['glyph'=>'next'])</a>
    @else
        <h2>{{ $filterEvent ? $filterEvent->name : 'Start a conversation' }}</h2>
        <a class="ib-primary" href="{{ $composeLink }}">{{ $composeLabel }} @include('marketplace.partials.maker-glyph',['glyph'=>'next'])</a>
    @endif
</section>
@endif
