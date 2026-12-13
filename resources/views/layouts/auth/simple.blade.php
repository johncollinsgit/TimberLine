@props(['workspaceWizard' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    @php
        $authTenantPresentation = $authTenantPresentation ?? [];
        $tenantLabel = $authTenantPresentation['tenant_label'] ?? 'Your workspace';
        $heroTitle = $authTenantPresentation['hero_title'] ?? 'Powered by Everbranch';
        $heroSubtitle = $authTenantPresentation['hero_subtitle'] ?? 'Your team, your work, and your next step. Everything you need to keep business moving, together in Everbranch.';
        $heroTagline = $authTenantPresentation['hero_tagline'] ?? 'Everbranch by Evergrove Software';
        $productName = config('everbranch.product_name', 'Everbranch');
        $brandAssets = (array) config('everbranch.brand_assets', []);
        $brandAssetVersion = (string) ($brandAssets['cache_tag'] ?? 'eb1');
        $authLogoPath = (string) ($brandAssets['auth'] ?? 'brand/everbranch-auth.svg');
        $isLandlordMode = (bool) ($isLandlordMode ?? false);
        $hostTenantSlug = isset($hostTenant) && $hostTenant ? (string) ($hostTenant->slug ?? '') : (string) data_get($hostTenantContext ?? [], 'tenant.slug', '');
        $scenicLogin = ! $workspaceWizard && request()->routeIs('login') && ($authTenantPresentation['variant'] ?? 'none') === 'none';
    @endphp
    <body class="fb-auth-body antialiased {{ ($authTenantPresentation['variant'] ?? 'none') !== 'flagship' ? 'eb-auth-theme' : '' }}" @if ($scenicLogin) data-scenic-login @endif>

        @unless ($scenicLogin)
            <header class="eb-signin-masthead">
                @include('partials.auth-wordmark')
            </header>
        @endunless

        @if($workspaceWizard)
            <main class="w-full min-w-0 bg-[#f6f7f3] text-[#243b33]">
                {{ $slot }}
            </main>
            <footer class="fb-auth-support px-4 py-5 text-center">Need a hand? <a href="mailto:{{ config('everbranch.support_email') }}">Contact our team</a></footer>
        @else
        <div
            class="fb-auth-shell eb-photo-shell"
            data-landlord-mode="{{ $isLandlordMode ? '1' : '0' }}"
            data-host-tenant="{{ $hostTenantSlug }}"
        >
            @unless ($scenicLogin)
                <section class="fb-auth-brand-panel" aria-label="Brand and context">
                    <div class="fb-auth-brand-copy">
                        <img class="eb-workspace-photo" src="{{ asset($authTenantPresentation['photo_path'] ?? 'trajectory-brand/photos/ridgeline.webp') }}" width="128" height="128" alt="">
                        <p class="fb-auth-eyebrow">{{ $tenantLabel }}</p>
                        <h1>{{ $heroTitle }}</h1>
                        <p>{{ $heroSubtitle }}</p>
                    </div>

                    <p class="fb-auth-brand-foot">{{ $heroTagline }}</p>
                </section>
            @endunless

            <section class="fb-auth-card-wrap" aria-label="Authentication form">
                <div class="fb-auth-card">
                    @if ($scenicLogin)
                        <header class="eb-login-wordmark">
                            @include('partials.auth-wordmark')
                        </header>
                    @endif
                    {{ $slot }}
                    @if (request()->routeIs('login') && ($authTenantContext['tenant']['slug'] ?? '') === 'danceandsigncamp')
                        <p class="fb-auth-support">Registering a dancer? <a href="/family/sign-in">Open the parent portal</a></p>
                    @endif
                    <p class="fb-auth-support">Need a hand? <a href="mailto:{{ config('everbranch.support_email') }}">Contact our team</a></p>
                </div>
            </section>
        </div>

        @endif

        @fluxScripts
    </body>
</html>
