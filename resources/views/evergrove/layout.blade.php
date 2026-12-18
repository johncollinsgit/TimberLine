@php
    $version = config('evergrove.brand_assets.cache_tag', 'eg3');
    $share = asset('brand/evergrove-share-watercolor-v1.png').'?v='.$version;
    $pageTitle = ($title ?? 'Websites, media and software').' | Evergrove Software';
    $description = $description ?? 'Work directly with John Collins on a managed website, video, 3D product model, custom software or device repair in Greenville, SC.';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="icon" href="{{ asset('brand/evergrove-logo.png') }}?v={{ $version }}">
    <link rel="preload" href="/brand/evergrove-site/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $share }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ $share }}">
    <noscript><style>[data-contact], #help, [data-scroll], .barrel-controls, #barrel [role=status] { display: none }</style></noscript>
    @vite(['resources/css/evergrove-site.css', 'resources/js/evergrove-site.js'])
</head>
<body>
    <a class="skip" href="#main">Skip to content</a>
    @include('evergrove.partials.site-nav')
    <main id="main" tabindex="-1">
        <noscript><p class="wrap"><a class="plain" href="/book#business-hurdle">Send a note to John</a></p></noscript>
        @yield('content')
    </main>
    @include('evergrove.partials.site-footer')
    @include('evergrove.partials.contact')
</body>
</html>
