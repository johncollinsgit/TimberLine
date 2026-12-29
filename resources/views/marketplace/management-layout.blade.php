<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if($basketPreview ?? false) data-basket-preview @endif>
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1,viewport-fit=cover">
    @if(($consoleRole ?? '') === 'maker')<meta name="theme-color" content="{{ ($basketPreview ?? false) ? '#faf7ef' : '#13392c' }}">@endif
    @if($basketPreview ?? false)
        <title>@yield('title', 'Workspace') — {{ $marketBrand::name() }}</title>
    @else
        <title>@yield('title', 'Markets & Makers')</title>
    @endif
    @unless($basketPreview ?? false)
        <link rel="icon" type="image/png" href="/images/marketplace/markets-makers-mark.png?v=tent">
    @endunless
    @if(($consoleRole ?? '') === 'maker' && session('marketplace_identity'))
        @include('marketplace.partials.welcome-scope')
        <link rel="stylesheet" href="/images/marketplace/account-center.css">
        <script src="/images/marketplace/account-center.js" defer></script>
    @endif
    @vite(['resources/css/marketplace.css', 'resources/js/marketplace-management.js'])
    @stack('head')
    @if($basketPreview ?? false)
        @include('marketplace.partials.basket-head')
    @endif
</head>
@php
    // Every caller supplies its already-authorized role/context. No tenant shell.
    $previewMode = ($consoleRole ?? '') === 'preview';
    $makerMode = ($consoleRole ?? '') === 'maker';
    $groups = \App\Services\Marketplace\MarketplaceManagementPresentation::groups();
    $activeTab = $consoleTab ?? 'overview';
    $activeLabel = $consoleTitle ?? collect($groups)->flatMap(fn($items) => $items)->get($activeTab, 'Overview');
    $retainedFilters = $previewMode ? [] : request()->only(['from', 'to', 'maker', 'customer', 'include_test']);
@endphp
<body class="mm-console" data-mm-role="{{ $consoleRole ?? 'operator' }}">
<a class="mm-skip" href="#mm-main">Skip to workspace</a>
@if($makerMode)
    @include('marketplace.partials.maker-shell')
@else
<div class="mm-shell">
    <aside class="mm-sidebar" id="mm-navigation" aria-label="{{ $marketBrand::name().' navigation' }}" tabindex="-1">
        <a class="mm-brand" href="{{ $consoleBase }}?tab=overview">
            @if($basketPreview ?? false)
                @include('marketplace.partials.basket-wordmark', ['onDark' => true])
            @else
                <img class="market-wordmark" src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
            @endif
        </a>
        <div class="mm-context"><span class="mm-context-dot" aria-hidden="true"></span><div>{{ $consoleContext }}<small>{{ ($previewMode ? 'Example workspace' : 'Merchant workspace') }}@if($consoleContextHint ?? null) · {{ $consoleContextHint }}@endif</small></div></div>
        <button type="button" class="mm-drawer-close" data-mm-close-nav aria-label="Close navigation ×">Close</button>
        <nav aria-label="Marketplace operations">
            @if(!$previewMode)
                <div class="mm-nav-group"><a href="{{ route('marketplace.operator.hq') }}" @if($activeTab === 'hq') aria-current="page" @endif>{{ $marketBrand::name() }} HQ</a></div>
            @endif
            @foreach($groups as $group => $items)
                <div class="mm-nav-group"><p>{{ $group }}</p>
                @foreach($items as $key => $label)
                    <a href="{{ $consoleBase }}{{ '?'.http_build_query(['tab'=>$key, ...$retainedFilters]) }}" @if($activeTab === $key) aria-current="page" @endif><span class="mm-nav-dot" aria-hidden="true"></span>{{ $label }}</a>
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
                        <a href="{{ route('marketplace.operator.videos') }}">Watch review queue</a>
                        <a href="{{ route('marketplace.operator.advertising') }}" @if(request()->routeIs('marketplace.operator.advertising')) aria-current="page" @endif>Advertising inquiries</a>
                </div>
            @endif
        </nav>
        <div class="mm-sidebar-bottom">
            @if(!$previewMode)<a href="{{ route('marketplace.operator.pickup') }}">Pickup operations</a>@endif
            @if(!$previewMode)<a href="{{ route('marketplace.operator.community') }}">Review community posts</a>@endif
            <a href="{{ rtrim(config('app.url'), '/') }}/dashboard">Back to Everbranch</a><a href="{{ rtrim(config('app.url'), '/') }}/settings/profile">Account & security</a>
                @if(!$previewMode && \Laravel\Fortify\Features::canManageTwoFactorAuthentication())<a href="{{ rtrim(config('app.url'), '/') }}{{ route('two-factor.show', [], false) }}">Staff two-factor authentication</a>@endif
        </div>
    </aside>
    <button type="button" class="mm-backdrop" data-mm-backdrop hidden tabindex="-1" aria-label="Close navigation"></button>
    <div class="mm-workspace" data-mm-workspace>
        <header class="mm-topbar">
            <button type="button" class="mm-menu" data-mm-menu aria-label="Navigation" aria-controls="mm-navigation" aria-expanded="false">☰</button>
            <div><span class="mm-breadcrumb">{{ $marketBrand::name() }}</span><strong data-mm-page-title>{{ $activeLabel }}</strong></div>
            <span class="mm-role-badge">{{ $previewMode ? 'Read-only preview' : 'Operator' }}</span>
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
@endif
@stack('scripts')
@if(app(\App\Services\Marketplace\SignupAttribution::class)->shouldAsk(request()))
    @include('marketplace.partials.signup-source')
@endif
</body>
</html>
