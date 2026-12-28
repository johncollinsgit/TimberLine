@php
    $base = route('marketplace.public.maker.dashboard', $maker->id);
    $memberHome = \App\Services\Marketplace\MemberHome::current();
    $homeHref = $memberHome?->url ?? $base;
    $links = [
        'home' => ['Home', $homeHref],
        'orders' => ['Orders', $base.'?tab=orders'],
        'markets' => ['Markets', $base.'?tab=markets'],
        'audience' => ['Inbox', route('marketplace.public.maker.audience', $maker->id)],
        'more' => ['More', $base.'?tab=more'],
    ];
    $noticeCounts = app(\App\Services\Marketplace\MarketplaceNotifications::class)->badges(request(), $maker->id);
    $section = isset($links[$activeTab]) ? $activeTab : 'more';
    $makerErrors = $activeTab === 'earnings'
        ? collect($errors->getMessages())->except('payouts')->flatten()->all()
        : $errors->all();
@endphp
<header class="mh-head">
    <div class="mh-bar{{ $memberHome ? ' mh-member-bar' : '' }}">
        <a class="mh-brand" href="{{ $homeHref }}" data-member-home aria-label="{{ $marketBrand::spoken().' home' }}">
            @if($basketPreview ?? false)
                @include('marketplace.partials.basket-wordmark')
            @else
                <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
            @endif
        </a>
        @if($memberHome)
            <a class="mh-switch" data-home-switch href="{{ route('marketplace.public.account.home') }}" aria-label="Switch role or shop, Home is {{ $memberHome->label }}">
                @include('marketplace.partials.craft-avatar')
                <span><strong>{{ $maker->name }}</strong><small>Switch</small></span>
            </a>
        @endif
        <nav class="mh-tabs" aria-label="Maker workspace">
            @foreach($links as $key => [$label, $url])
                <a href="{{ $url }}" @if($key === 'home') data-member-home @elseif($key === 'audience') data-shop-inbox @endif @if($section === $key && ($key !== 'home' || $base === $homeHref)) aria-current="page" @endif>
                    @include('marketplace.partials.maker-glyph', ['glyph'=>$key])
                    {{ $label }}
                    @if($key === 'audience' && ($noticeCounts->shop_chats ?? 0))<span aria-label="{{ $noticeCounts->shop_chats }} unread {{ Str::plural('message', $noticeCounts->shop_chats) }}">{{ $noticeCounts->shop_chats > 99 ? '99+' : $noticeCounts->shop_chats }}</span>@endif
                </a>
            @endforeach
        </nav>
        @if($memberHome)
            <a class="mh-community" data-home-community href="{{ route('marketplace.public.stories') }}">
                @include('marketplace.partials.maker-glyph', ['glyph' => 'customers']) Community
            </a>
        @endif
        @include('marketplace.partials.notification-bell', ['badgeShop' => $maker->id])
    </div>
</header>
<main class="mm-main mh-main {{ $activeTab === 'home' && isset($home) ? 'mh-daily' : '' }}" id="mm-main" tabindex="-1">
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    @if($makerErrors)
        <div class="notice error" role="alert"><strong>Please check these details.</strong>
            <ul>@foreach($makerErrors as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if($section === 'more' && !in_array($activeTab, ['more','catalog','products','customers','pickups','booth-fees','earnings','agreements','launch'],true))
        <a class="mh-back" href="{{ $base }}?tab=more">More</a>
    @endif
    @yield('content')
</main>
