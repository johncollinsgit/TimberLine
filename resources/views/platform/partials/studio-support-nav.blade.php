@php
    $studioBrandAssets = (array) config('everbranch.brand_assets', []);
    $studioBrandAssetVersion = (string) ($studioBrandAssets['cache_tag'] ?? 'eb1');
    $inSetup = request()->routeIs('platform.start', 'platform.build');
@endphp
<header class="eb-studio-support-nav-wrap">
    <nav class="eb-studio-support-nav" aria-label="Everbranch public navigation">
        <a href="{{ url('/') }}" aria-label="Everbranch home">
            <img src="{{ asset('brand/watercolor-home/everbranch-lockup.svg') }}?v={{ $studioBrandAssetVersion }}" alt="Everbranch" />
        </a>
        <div>
            <a href="{{ route('platform.promo') }}#industries">Explore preview</a>
            <a href="{{ route('platform.modules.explore') }}">Branches</a>
            @unless($inSetup || request()->routeIs('platform.plans'))
                <a href="{{ route('platform.plans') }}">Plans &amp; trial</a>
            @endunless
            <a href="{{ route('login') }}">Log in</a>
            @if($inSetup)
                <a class="eb-studio-support-nav__cta" href="{{ route('platform.plans') }}">Plans &amp; trial</a>
            @else
                <a class="eb-studio-support-nav__cta" href="{{ route('platform.start') }}">Get Started<span> with Everbranch</span></a>
            @endif
        </div>
    </nav>
</header>
@if(request()->routeIs('platform.contact'))
    @include('platform.partials.ask-everbranch')
@endif
