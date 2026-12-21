@php
    $base = route('marketplace.public.maker.dashboard', $maker->id);
    $links = [
        'home' => ['Home', $base],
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
    <div class="mh-bar">
        <a class="mh-brand" href="{{ $base }}">
            @if($basketPreview ?? false)
                @include('marketplace.partials.basket-wordmark')
            @else
                <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
            @endif
        </a>
        <a class="mh-switch" href="{{ route('marketplace.public.maker.switch') }}" aria-label="Switch shop, {{ $maker->name }}">
            @include('marketplace.partials.craft-avatar')
            <strong>{{ $maker->name }}</strong>

        </a>
        <nav class="mh-tabs" aria-label="Maker workspace">
            @foreach($links as $key => [$label, $url])
                <a href="{{ $url }}" @if($key === 'audience') data-shop-inbox @endif @if($section === $key) aria-current="page" @endif>
                    @include('marketplace.partials.maker-glyph', ['glyph'=>$key])
                    {{ $label }}
                    @if($key === 'audience' && ($noticeCounts->shop_chats ?? 0))<span aria-label="{{ $noticeCounts->shop_chats }} unread {{ Str::plural('message', $noticeCounts->shop_chats) }}">{{ $noticeCounts->shop_chats > 99 ? '99+' : $noticeCounts->shop_chats }}</span>@endif
                </a>
            @endforeach
        </nav>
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
