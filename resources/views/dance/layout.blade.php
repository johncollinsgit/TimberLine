<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if(request()->routeIs('dance.home', 'dance.program'))
        @php
            $pageProgram = request()->routeIs('dance.program') ? $collection : null;
            $pageDescription = $pageProgram['description'] ?? 'Explore weekly dance classes and seasonal dance and sign language camps with Tina Collins. View the teaching schedule and sign up as a family.';
        @endphp
        <link rel="canonical" href="{{ url()->current() }}">
        <meta name="description" content="{{ $pageDescription }}">
        <meta property="og:title" content="{{ $pageProgram ? $pageProgram['title'].' | Tina Collins' : 'Dance & Sign with Tina Collins' }}">
        <meta property="og:description" content="{{ $pageDescription }}">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:image" content="{{ url('/dance/images/'.($pageProgram['image'] ?? 'hero-wide').'.webp') }}">
    @else
        <meta name="robots" content="noindex,nofollow">
        <meta name="csrf-token" content="{{ csrf_token() }}">
    @endif
    @hasSection('title')
        <title>@yield('title') | Tina Collins Dance &amp; Sign</title>
    @else
        <title>Dance &amp; Sign with Tina Collins</title>
    @endif
    <link rel="icon" href="/dance/lift-emblem.png" type="image/png" sizes="256x256">
    @vite('resources/css/dance-site.css')
    @stack('head')
</head>
<body>
    <a href="#main-content" class="skip">Skip to content</a>
    <header class="masthead">
        <div class="container nav-row">
            @include('dance.brand')
            <nav class="site-nav" aria-label="Main navigation">
                <a href="/#schedule">Weekly schedule</a><a href="/programs/camps">Dance &amp; sign camps</a><a href="/#about">Meet Tina</a>
            </nav>
            <div class="nav-actions">
                <a class="parent-link" href="/family"><span>Parent portal</span></a>
                <details class="mobile-menu"><summary aria-label="Navigation menu">Menu</summary>
                    <nav aria-label="Mobile navigation"><a href="/#schedule">Weekly schedule</a><a href="/#programs">Programs</a><a href="/programs/camps">Dance &amp; sign camps</a><a href="/#about">Meet Tina</a></nav>
                </details>
            </div>
        </div>
    </header>
    <div id="main-content" tabindex="-1">@yield('content')</div>
    <footer class="site-footer"><div class="container footer-row">@include('dance.brand')
        <nav aria-label="Footer navigation"><a href="/#programs">Programs</a><a href="/family">Parent portal</a>
        <a href="/studio">{{ request()->attributes->get('dance_staff') ? 'Studio management' : 'Staff sign-in' }}</a>
        <a href="https://www.dialectcoachtina.com/contact">Contact Tina</a></nav>
    </div></footer>
</body>
</html>
