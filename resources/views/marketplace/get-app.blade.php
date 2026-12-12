<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>Get the app · Markets &amp; Makers</title>
    <meta name="description" content="Watch local makers at work and find a market. Add Markets &amp; Makers to your home screen or look around first.">
    <link rel="icon" type="image/png" href="/images/marketplace/app-192.png">
    @include('marketplace.partials.app-head')
    @vite('resources/js/marketplace-install.js')
</head>
<body>
<main>
    <div class="meadow" aria-hidden="true">
        <img src="/images/marketplace/welcome/makers-meadow.webp" alt="" fetchpriority="high">
    </div>
    <section aria-labelledby="app-name">
        <img class="app-icon" width="84" height="84" src="/images/marketplace/app-192.png" alt="">
        <h1 id="app-name">Markets &amp; Makers</h1>
        <p class="intro">Find your next market, watch makers at work and see what’s for sale nearby.</p>
        <div class="actions">
            <details id="install">
                <summary>
                    <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                    Add to Home Screen
                </summary>
                <div class="instructions">
                    <p data-device="ios">Open this page in <strong>Safari</strong>. Tap <strong>Share</strong>, then <strong>Add to Home Screen</strong>. If offered, turn on <strong>Open as Web App</strong>. Tap <strong>Add</strong>.</p>
                    <p data-device="android">Open this page in <strong>Chrome</strong>. Tap <strong>⋮</strong>, then <strong>Install and create shortcut</strong> or <strong>Add to Home screen</strong>. Choose <strong>Install</strong> if offered.</p>
                    <p data-device="desktop">In Chrome or Edge, choose the install icon in the address bar or look for <strong>Install</strong> in the browser menu. In Safari on Mac, use <strong>File → Add to Dock</strong>.</p>
                    <p class="in-app" hidden>If you scanned inside another app, use its menu to open this page in your browser.</p>
                </div>
            </details>
            <p id="install-status" role="status"></p>
            <a class="explore" href="{{ route('marketplace.public.home') }}">Explore first <span aria-hidden="true">→</span></a>
        </div>
        <nav aria-label="Explore Markets and Makers">
            <a href="{{ route('marketplace.public.markets') }}">Markets</a>
            <a href="{{ route('marketplace.public.makers') }}">Makers</a>
            <a href="{{ route('marketplace.public.watch') }}">Watch</a>
        </nav>
        @if(session('marketplace_identity'))
            <a class="join" href="{{ route('marketplace.public.account') }}">Open my account <span aria-hidden="true">→</span></a>
        @else
            <div class="maker">
                <a class="join" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Start my maker page <span aria-hidden="true">→</span></a>
                <p>Join free and bring over just the products you choose.</p>
            </div>
            <a class="signin" href="{{ route('marketplace.public.account', ['role' => 'maker']) }}">Already a member? <strong>Sign in</strong></a>
        @endif
    </section>
</main>
</body>
</html>
