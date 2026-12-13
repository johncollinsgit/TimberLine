@php($organizerApp = $organizerApp ?? false)
@php($appRole = $organizerApp ? 'market' : 'maker')
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>{{ $organizerApp ? 'Organizer app' : 'Get the app' }} · Markets &amp; Makers</title>
    <meta name="description" content="Watch local makers at work and find a market. Add Markets &amp; Makers to your home screen or look around first.">
    <link rel="icon" type="image/png" href="/images/marketplace/app-192.png">
    @include('marketplace.partials.app-head')
    @vite('resources/js/marketplace-install.js')
</head>
<body @class(['organizers' => $organizerApp])>
<main>
    <div class="meadow" aria-hidden="true">
        <img src="/images/marketplace/welcome/{{ $organizerApp ? 'market' : 'makers-meadow' }}.webp" alt="" fetchpriority="high">
    </div>
    <section aria-labelledby="app-name">
        <img class="app-icon" width="84" height="84" src="/images/marketplace/app-192.png" alt="">
        @if($organizerApp)
            <span class="role-tag">Markets &amp; Makers</span>
            <h1 id="app-name">Run your market</h1>
            <p class="intro">Review applications, assign booths and see which vendors still owe fees or paperwork.</p>
        @else
            <h1 id="app-name">Markets &amp; Makers</h1>
            <p class="intro">Find your next market, watch makers at work and see what’s for sale nearby.</p>
        @endif
        <div class="actions">
            @include('marketplace.partials.install-action')
            <a class="explore" href="{{ route($organizerApp ? 'marketplace.public.demo.market' : 'marketplace.public.home') }}">{{ $organizerApp ? 'Try the market demo' : 'Explore first' }} <span aria-hidden="true">→</span></a>
        </div>
        @unless($organizerApp)
        <nav aria-label="Explore Markets and Makers">
            <a href="{{ route('marketplace.public.markets') }}">Markets</a>
            <a href="{{ route('marketplace.public.makers') }}">Makers</a>
            <a href="{{ route('marketplace.public.watch') }}">Watch</a>
        </nav>
        <a class="demo-link" href="{{ route('marketplace.public.demo.soap') }}">Visit the demo soap shop <span aria-hidden="true">→</span></a>
        @endunless
        @if(session('marketplace_identity'))
            <a class="join" href="{{ route($organizerApp ? 'marketplace.public.organizer.dashboard' : 'marketplace.public.account') }}">{{ $organizerApp ? 'Open my market dashboard' : 'Open my account' }} <span aria-hidden="true">→</span></a>
        @else
            <div class="maker">
                <a class="join" href="{{ route('marketplace.public.join', ['role' => $appRole]) }}">{{ $organizerApp ? 'Claim or create a market' : 'Start my maker page' }} <span aria-hidden="true">→</span></a>
                <p>{{ $organizerApp ? 'We review every claim. Keep your own application process or collect entries here.' : 'Join free and bring over just the products you choose.' }}</p>
            </div>
            <a class="signin" href="{{ route('marketplace.public.account', ['role' => $appRole]) }}">Already a member? <strong>Sign in</strong></a>
        @endif
    </section>
</main>
</body>
</html>
