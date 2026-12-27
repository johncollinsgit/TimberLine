@php
    $isTr ??= true;
    $brand ??= app(\App\Services\Marketplace\MarketPages::class)->venueBrand(\App\Services\Marketplace\TravelersRest::VENUE);
    $pageName = $brand['display_name'] ?: ($pageName ?? 'Travelers Rest Farmers Market');
    $homeUrl ??= route('marketplace.public.tr');
    $mediaUrl ??= route('marketplace.public.tr.media');
@endphp
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title') · {{ $pageName }}</title>
<link rel="stylesheet" href="/images/marketplace/tr/market.css?v=3">
<link rel="stylesheet" href="/images/marketplace/tr/chat.css?v=1">
@include('marketplace.tr.theme')
@stack('head')
</head><body>
<header><nav class="wrap"><a href="{{ \App\Services\Marketplace\MemberHome::current()?->url ?? route('marketplace.public.home') }}" data-member-home><img src="{{ ($basketPreview ?? false) ? $marketBrand::art('ink.svg') : '/images/marketplace/markets-makers-wordmark.png?v=tent' }}" alt="{{ $marketBrand::name() }}"></a>
<span class="tagline">Find us between Saturdays</span>
<a class="homeTR" href="{{ $homeUrl }}">Market home</a>
@include('marketplace.tr.inbox')
</nav></header>
<main class="wrap trdesk"><aside><div class="sidewrap">@include('marketplace.tr.logo')<h1>{{ $pageName }}</h1>
<div class="details"><a href="{{ $homeUrl }}">Meet the makers</a><a href="{{ $mediaUrl }}">Market videos</a>
@if($isTr)<a href="{{ route('marketplace.public.tr.admin') }}">Organizer desk</a>@endif
</div></div></aside>
<div class="content"><h2>@yield('title')</h2>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@yield('body')</div></main></body></html>
