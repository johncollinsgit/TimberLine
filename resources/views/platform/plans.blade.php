@php
    $content = is_array($content ?? null) ? $content : [];
    $planCards = (array) ($plan_cards ?? []);
    $branches = (array) ($branch_cards ?? []);
    $premiumProducts = (array) ($premium_products ?? []);
    $storeKeys = (array) config('module_catalog.offers.store.included_module_keys', []);
    $storeBranches = collect($branches)->whereIn('key', $storeKeys)->sortBy(fn ($branch) => array_search($branch['key'], $storeKeys, true));
    $trialEnabled = config('self_service.trial_enabled') && config('self_service.registration_enabled');
    $checkoutOpen = app(\App\Services\Billing\SelfServiceStandardPurchaseService::class)->readiness('store')['ready'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head', ['title' => 'Everbranch pricing'])
    <style>
        .eb-plans .fb-card { min-width: 0; padding: clamp(1rem, 3vw, 1.65rem); overflow-wrap: anywhere; }
        .eb-plans .eb-offer { display: flex; flex-direction: column; gap: .75rem; }
        .eb-plans .eb-benefits { order: 2; padding-top: .3rem; }
        .eb-plans .eb-plans-list { margin-top: 1rem; }
        .eb-plans .eb-offer p, .eb-plans .eb-offer ul { margin: 0; }
        .eb-plans .eb-offer .eb-price { font-size: clamp(1.15rem, 3vw, 1.55rem); color: #15463b; font-weight: 700; line-height: 1.3; }
        .eb-plans .fb-btn { min-height: 48px; padding: .8rem 1rem; text-align: center; white-space: normal; line-height: 1.35; }
        .eb-plans .eb-offer .fb-btn { width: 100%; color: white; background: #153f35; border-color: #153f35; }
        .eb-plans .eb-offer .fb-btn:hover { background: #23594c; }
        .eb-plans .eb-offer .fb-btn:focus-visible { outline: 3px solid #995622; outline-offset: 3px; }
        @media (max-width: 680px) {
            .eb-plans.fb-public-shell { width: 100%; padding: 1rem !important; }
            .eb-plans .fb-grid { grid-template-columns: minmax(0, 1fr); }
            .eb-plans .fb-contact-overview { padding: 0; }
            .eb-plans .fb-contact-title { margin: .4rem 0; font-size: 1.9rem; }
            .eb-plans .eb-offer { gap: .5rem; }
            .eb-plans .eb-offer p, .eb-plans .eb-offer li { line-height: 1.45; }
            .eb-plans .fb-btn { width: 100%; }
        }
    </style>
</head>
<body class="fb-public-body eb-studio-support-body" data-premium-motion="public">
    @include('platform.partials.studio-support-nav')
    <main class="fb-public-shell fb-contact-shell eb-studio-support-shell eb-plans">
        <section class="fb-contact-overview" aria-label="Plans overview">
            <p class="fb-section-kicker">Plans and pricing</p>
            <h1 class="fb-contact-title">Choose how you launch.</h1>
            <p class="fb-contact-summary">{{ $content['subtitle'] ?? '' }}</p>
        </section>
        <section class="fb-grid fb-grid-2 eb-plans-list" aria-label="Everbranch plans">
            @foreach($planCards as $card)
                @php($store = $card['plan_key'] === 'store')
                <article class="fb-card eb-offer" aria-labelledby="plan-{{ $card['plan_key'] }}">
                    <h2 id="plan-{{ $card['plan_key'] }}" class="text-2xl font-semibold">{{ $card['label'] }}</h2>
                    <p class="eb-price">{{ $card['price_display'] }}</p>
                    <p class="mt-3">{{ $card['summary'] }}</p>
                    @if($store)
                        @if($trialEnabled)
                            <p class="font-semibold">Try it free for {{ config('module_catalog.offers.standard.trial.days', 14) }} days.</p>
                            <p class="text-sm">No card. No automatic charge.</p>
                        @endif
                        @unless($checkoutOpen)
                            <p class="mt-2 text-sm">Store checkout is not open yet. Build and preview privately.</p>
                        @endunless
                    @else
                        <p class="text-sm">Two hours of private developer time each month. Larger projects quoted separately.</p>
                    @endif
                    <div class="pt-2">
                        @if($store && !$trialEnabled && !$checkoutOpen)
                            <a class="fb-btn fb-btn-secondary" href="{{ route('platform.contact', ['intent' => 'walkthrough']) }}">Ask about Store</a>
                        @else
                            <a class="fb-btn fb-btn-primary" href="{{ $card['cta']['href'] }}">{{ $card['cta']['label'] }}</a>
                        @endif
                    </div>
                    <ul class="eb-benefits list-disc space-y-2 pl-5">
                        @foreach($card['highlights'] as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
        </section>
        <section class="fb-section" aria-labelledby="included-branches-title">
            <div class="fb-section-header">
                <p class="fb-section-kicker">Included core branches</p>
                <h2 id="included-branches-title">Included with Store</h2>
                <p>@include('onboarding.partials.store-access')</p>
            </div>
            <div class="eb-plan-branches">
                @foreach($storeBranches as $branch)
                    <a class="eb-plan-branch" href="{{ route('platform.modules.show', ['module' => $branch['key']]) }}">
                        <img src="{{ asset('images/branch-covers/gallery/'.$branch['key'].'.webp') }}" width="506" height="335" loading="lazy" alt="">
                        <h3>{{ $branch['display_name'] }}</h3>
                    </a>
                @endforeach
            </div>
            <a class="fb-btn fb-btn-secondary mt-5" href="{{ route('platform.modules.explore') }}">Explore all Branches</a>
        </section>
        <section class="fb-section" aria-labelledby="premium-software-title">
            <div class="fb-section-header">
                <p class="fb-section-kicker">Separate premium software</p>
                <h2 id="premium-software-title">Room to grow.</h2>
                <p>These products have separate pricing and an agreement before activation.</p>
            </div>
            <div class="fb-grid fb-grid-3">
                @foreach($premiumProducts as $product)
                    <article class="fb-card">
                        <h3>{{ $product['name'] }}</h3>
                        <p class="mt-2">Separate pricing</p>
                        <a class="fb-btn fb-btn-secondary mt-3" href="{{ route('platform.contact', ['intent' => 'sales']) }}">Request pricing</a>
                    </article>
                @endforeach
            </div>
        </section>
        <section class="fb-section" aria-label="Getting started">
            <div class="fb-card">
                <h2 class="text-xl font-semibold">Before you choose</h2>
                <p class="mt-3">Your Everbranch subscription covers the software. You connect your own payment account separately to receive customer payments.</p>
                <p class="mt-4">{{ $content['billing_note'] ?? '' }}</p>
            </div>
        </section>
    </main>
    @include('platform.partials.ask-everbranch')
</body>
</html>
