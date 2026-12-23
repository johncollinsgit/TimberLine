@php($organizerApp = $organizerApp ?? false)
@php($organizerInvitation = $organizerInvitation ?? false)
@php($forOrganizers = $organizerInvitation || $organizerApp)
@php($appRole = $forOrganizers ? 'market' : 'maker')
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>{{ $organizerInvitation ? 'Organize a market' : ($organizerApp ? 'Organizer app' : 'Get the app') }} · {{ \App\Services\Marketplace\MarketplaceBrand::name() }}</title>
    @include('marketplace.partials.share-preview', ['audience' => $appRole])
    @if($forOrganizers)
        <meta name="description" content="Manage applications, booth assignments and vendor payments with {{ \App\Services\Marketplace\MarketplaceBrand::name() }}.">
    @else
        <meta name="description" content="Watch local makers at work and find a market. Add {{ \App\Services\Marketplace\MarketplaceBrand::name() }} to your home screen or look around first.">
    @endif
    <link rel="icon" type="image/png" href="/images/marketplace/{{ ($basketPreview ?? false) ? 'basket/' : '' }}app-192.png">
    @unless($organizerInvitation)
        @include('marketplace.partials.app-head')
    @endunless
    @vite('resources/js/marketplace-install.js')
</head>
<body @class(['organizers' => $forOrganizers])>
<main>
    <div class="meadow" aria-hidden="true">
        <img src="/images/marketplace/welcome/{{ $forOrganizers ? 'market' : 'makers-meadow' }}.webp" alt="" fetchpriority="high">
    </div>
    <section aria-labelledby="app-name">
        <img class="app-icon" width="84" height="84" src="/images/marketplace/{{ ($basketPreview ?? false) ? 'basket/' : '' }}app-192.png" alt="">
        @if($forOrganizers)
            <span class="role-tag">{{ \App\Services\Marketplace\MarketplaceBrand::name() }}</span>
            <h1 id="app-name">Run your market</h1>
            <p class="intro">Review applications, assign booths and track vendor fees.</p>
        @else
            <h1 id="app-name">{{ \App\Services\Marketplace\MarketplaceBrand::name() }}</h1>
            <p class="intro">Find your next market, watch makers at work and see what’s for sale nearby.</p>
        @endif
        <div class="actions">
            @if($organizerInvitation)
                <a class="join" href="{{ session('marketplace_identity') ? route('marketplace.public.organizer.setup') : route('marketplace.public.join.path', 'organizer') }}">Claim or create a market</a>
            @else
                @include('marketplace.partials.install-action')
            @endif
            <a class="explore" href="{{ route($forOrganizers ? 'marketplace.public.demo.market' : 'marketplace.public.home') }}">{{ $forOrganizers ? 'Try the market demo' : 'Explore first' }}</a>
        </div>
        @if($organizerInvitation)
            <p class="claim-note">We verify your role before granting access.</p>
        @endif
        @unless($forOrganizers)
        <nav aria-label="Explore {{ \App\Services\Marketplace\MarketplaceBrand::name() }}">
            <a href="{{ route('marketplace.public.markets') }}">Markets</a>
            <a href="{{ route('marketplace.public.makers') }}">Makers</a>
            <a href="{{ route('marketplace.public.watch') }}">Watch</a>
        </nav>
        <a class="demo-link" href="{{ route('marketplace.public.demo.soap') }}">Visit the demo soap shop</a>
        @endunless
        @if(session('marketplace_identity') && ! $organizerInvitation)
            <a class="join" href="{{ route($organizerApp ? 'marketplace.public.organizer.dashboard' : 'marketplace.public.account') }}">{{ $organizerApp ? 'Open my market dashboard' : 'Open my account' }}</a>
        @elseif(!$organizerInvitation)
            <div class="maker">
                <a class="join" href="{{ route('marketplace.public.join.path', $forOrganizers ? 'organizer' : 'maker') }}">Start my maker page</a>
                <p>Join free and bring over just the products you choose.</p>
            </div>
        @endif
        @unless(session('marketplace_identity'))
            <a class="signin" href="{{ route('marketplace.public.account', ['role' => $appRole]) }}">Already a member? <strong>Sign in</strong></a>
        @endunless
    </section>
</main>
</body>
</html>
