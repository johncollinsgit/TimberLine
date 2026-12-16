<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title') · Travelers Rest Farmers Market</title>
<link rel="stylesheet" href="/images/marketplace/tr/market.css">
</head><body>
<header><nav class="wrap"><a href="{{ route('marketplace.public.home') }}"><img src="/images/marketplace/markets-makers-wordmark.png?v=tent" alt="Markets & Makers"></a><span class="tagline">Find us between Saturdays</span>
<a class="homeTR" href="{{ route('marketplace.public.tr') }}">Market home</a></nav></header>
<main class="wrap trdesk"><aside><div class="sidewrap"><img src="/images/marketplace/tr/logo.jpg" class="logo" alt="Travelers Rest Farmers Market"><h1>Travelers Rest<br>Farmers Market</h1>
<div class="details"><a href="{{ route('marketplace.public.tr') }}">Meet the makers</a><a href="{{ route('marketplace.public.tr.media') }}">Market videos</a><a href="{{ route('marketplace.public.tr.admin') }}">Organizer desk</a></div></div></aside>
<div class="content"><h2>@yield('title')</h2>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@yield('body')</div></main></body></html>
