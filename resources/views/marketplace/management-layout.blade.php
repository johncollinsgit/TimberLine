<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Markets & Makers')</title>
    <link rel="icon" type="image/png" href="/images/marketplace/markets-makers-mark.png?v=tent">
    @vite(['resources/css/marketplace.css', 'resources/js/marketplace-management.js'])
    @stack('head')
</head>
@php
    // Every caller supplies its already-authorized role/context. No tenant shell.
    $previewMode = ($consoleRole ?? '') === 'preview';
    $makerMode = ($consoleRole ?? '') === 'maker';
    $canPlanMarkets ??= $makerMode && app(\App\Services\Marketplace\MarketplaceAccess::class)->canPlanMarketDates(request(), $maker);
    $groups = \App\Services\Marketplace\MarketplaceManagementPresentation::groups($makerMode ? 'maker' : 'operator');
    $activeTab = $consoleTab ?? ($makerMode ? 'products' : 'overview');
    $activeLabel = $consoleTitle ?? collect($groups)->flatMap(fn($items) => $items)->get($activeTab, 'Maker details');
    $retainedFilters = $makerMode || $previewMode ? [] : request()->only(['from', 'to', 'maker', 'customer', 'include_test']);
@endphp
<body class="mm-console" data-mm-role="{{ $consoleRole ?? 'operator' }}">
<a class="mm-skip" href="#mm-main">Skip to workspace</a>
<div class="mm-shell">
    <aside class="mm-sidebar" id="mm-navigation" aria-label="Markets & Makers navigation" tabindex="-1">
        <a class="mm-brand" href="{{ $consoleBase }}{{ $makerMode ? '#products' : '?tab=overview' }}"><img class="market-wordmark" src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers"></a>
        <div class="mm-context"><span class="mm-context-dot" aria-hidden="true"></span><div>{{ $consoleContext }}<small>{{ $makerMode ? 'Maker workspace' : ($previewMode ? 'Example workspace' : 'Merchant workspace') }}@if($consoleContextHint ?? null) · {{ $consoleContextHint }}@endif</small></div></div>
        <button type="button" class="mm-drawer-close" data-mm-close-nav aria-label="Close navigation ×">Close</button>
        <nav aria-label="{{ $makerMode ? 'Maker workspace' : 'Marketplace operations' }}">
            @if(!$makerMode && !$previewMode)
                <div class="mm-nav-group"><a href="{{ route('marketplace.operator.hq') }}" @if($activeTab === 'hq') aria-current="page" @endif>Markets &amp; Makers HQ</a></div>
            @endif
            @if($makerMode)
                <div class="mm-nav-group"><p>Maker page</p>
                    <a href="{{ route('marketplace.public.maker.audience', $maker->id) }}" @if($activeTab === 'audience') aria-current="page" @endif><span class="mm-nav-dot" aria-hidden="true"></span>Followers &amp; messages</a>
                    <a href="{{ route('marketplace.public.maker.profile.edit', $maker->id) }}" @if($activeTab === 'profile') aria-current="page" @endif><span class="mm-nav-dot" aria-hidden="true"></span>Public profile</a>
                    @if($canPlanMarkets)
                        <a href="/maker/{{ $maker->id }}/launch" @if($activeTab === 'launch') aria-current="page" @endif><span class="mm-nav-dot" aria-hidden="true"></span>Shop setup</a>
                        <a href="/maker/{{ $maker->id }}/delivery" @if($activeTab === 'delivery') aria-current="page" @endif><span class="mm-nav-dot" aria-hidden="true"></span>Pickup &amp; shipping</a>
                        <a href="{{ route('marketplace.public.maker.market-plan', $maker->id) }}" @if($activeTab === 'market-plan') aria-current="page" @endif><span class="mm-nav-dot" aria-hidden="true"></span>Market dates</a>
                    @endif
                </div>
                <div class="mm-nav-group"><p>Reporting</p>
                    <a href="{{ route('marketplace.public.maker.stats', $maker->id) }}" @if($activeTab === 'stats') aria-current="page" @endif><span class="mm-nav-dot" aria-hidden="true"></span>Maker stats</a>
                </div>
            @endif
            @foreach($groups as $group => $items)
                <div class="mm-nav-group"><p>{{ $group }}</p>
                @foreach($items as $key => $label)
                    <a href="{{ $consoleBase }}{{ $makerMode ? '#'.$key : '?'.http_build_query(['tab'=>$key, ...$retainedFilters]) }}" @if($activeTab === $key) aria-current="page" @endif @if($makerMode) data-mm-pane-link="{{ $key }}" @endif><span class="mm-nav-dot" aria-hidden="true"></span>{{ $label }}</a>
                @endforeach
                </div>
            @endforeach
            @if(!$makerMode && !$previewMode)
                <div class="mm-nav-group"><a href="{{ route('marketplace.operator.labels') }}" @if($activeTab === 'labels') aria-current="page" @endif>FedEx postage</a></div>
                <div class="mm-nav-group"><p>Launch</p><a href="{{ route('marketplace.operator.sellers') }}" @if(request()->routeIs('marketplace.operator.sellers')) aria-current="page" @endif>Seller readiness</a><a href="{{ route('marketplace.operator.launch') }}" @if($activeTab === 'launch') aria-current="page" @endif>Launch controls</a></div>
                <div class="mm-nav-group"><p>Referrals</p><a href="{{ route('marketplace.operator.referrals') }}" @if($activeTab === 'referrals') aria-current="page" @endif>Historical referrals</a></div>
                <div class="mm-nav-group"><p>Customer service</p><a href="{{ route('marketplace.operator.support') }}" @if($activeTab === 'support') aria-current="page" @endif>Support inbox</a></div>
            @endif
            @if(!$previewMode)
                <div class="mm-nav-group"><p>Video</p>
                    @if($makerMode)
                        <a href="{{ $consoleBase }}/studio">Maker Studio</a>
                    @else
                        <a href="{{ route('marketplace.operator.videos') }}">Watch review queue</a>
                        <a href="{{ route('marketplace.operator.advertising') }}" @if(request()->routeIs('marketplace.operator.advertising')) aria-current="page" @endif>Advertising inquiries</a>
                    @endif
                </div>
            @endif
        </nav>
        <div class="mm-sidebar-bottom">
            @if(!$previewMode && !$makerMode)<a href="{{ route('marketplace.operator.pickup') }}">Pickup operations</a>@endif
            @if(!$previewMode && !$makerMode)<a href="{{ route('marketplace.operator.community') }}">Review community posts</a>@endif
            @if($makerMode)<a href="/account">Maker account</a><a href="{{ route('marketplace.public.account.security') }}">Sign-in security</a><small>Independent makers welcome.<br>No Everbranch subscription required.</small>
            @else<a href="{{ rtrim(config('app.url'), '/') }}/dashboard">Back to Everbranch</a><a href="{{ rtrim(config('app.url'), '/') }}/settings/profile">Account & security</a>
                @if(!$previewMode && \Laravel\Fortify\Features::canManageTwoFactorAuthentication())<a href="{{ rtrim(config('app.url'), '/') }}{{ route('two-factor.show', [], false) }}">Staff two-factor authentication</a>@endif
            @endif
        </div>
    </aside>
    <button type="button" class="mm-backdrop" data-mm-backdrop hidden tabindex="-1" aria-label="Close navigation"></button>
    <div class="mm-workspace" data-mm-workspace>
        <header class="mm-topbar">
            <button type="button" class="mm-menu" data-mm-menu aria-label="Navigation" aria-controls="mm-navigation" aria-expanded="false">☰</button>
            <div><span class="mm-breadcrumb">{{ $makerMode ? 'Your business' : 'Markets & Makers' }}</span><strong data-mm-page-title>{{ $activeLabel }}</strong></div>
            @if($makerMode && !$previewMode)@include('marketplace.partials.notification-bell')@endif
            <span class="mm-role-badge">{{ $previewMode ? 'Read-only preview' : ($makerMode ? 'Maker' : 'Operator') }}</span>
        </header>
        @if($previewMode)
            <div class="mm-preview-banner"><strong>Private preview · Example data</strong><span>Read only · Storefront off · Payments off</span></div>
        @endif
        <main class="mm-main" id="mm-main" tabindex="-1">
            @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="notice error" role="alert"><strong>Please check these details.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @yield('content')
        </main>
    </div>
</div>
<noscript><style>@media(max-width:800px){.mm-sidebar{position:static;transform:none;visibility:visible;width:100%;height:auto}.mm-menu,.mm-drawer-close{display:none}}</style></noscript>
@stack('scripts')
</body>
</html>
