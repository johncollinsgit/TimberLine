<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') | Tina Collins Dance &amp; Sign@else Dance &amp; Sign with Tina Collins @endif</title>
    <link rel="icon" href="/dance/favicon.svg" type="image/svg+xml">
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
        @if(request()->attributes->get('dance_staff'))<a href="/studio">Studio management</a>@endif
        <a href="https://www.dialectcoachtina.com/contact">Contact Tina</a></nav>
    </div></footer>
</body>
</html>
