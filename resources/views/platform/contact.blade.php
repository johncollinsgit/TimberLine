@php
    $content = is_array($contact ?? null) ? $contact : [];
    $intentValue = in_array(($intent ?? ''), ['contact', 'sales', 'walkthrough'], true) ? (string) $intent : 'contact';
    $isWalkthrough = $intentValue === 'walkthrough';
    $enterprise = $isWalkthrough && request('offer') === 'enterprise';
    $assistedKey = $isWalkthrough ? match (request('offer')) {
        'solo' => 'solo',
        'signature', 'private' => 'signature',
        default => null,
    } : null;
    $assisted = $assistedKey ? config('product_surfaces.public_plans.cards.'.$assistedKey) : null;
    $branchKey = request('module');
    $branch = $assisted && is_string($branchKey) && array_key_exists($branchKey, config('branch_examples', []))
        ? config('module_catalog.modules.'.$branchKey.'.display_name') : null;
    $brandAssets = (array) config('everbranch.brand_assets', []);
    $brandAssetVersion = (string) ($brandAssets['cache_tag'] ?? 'eb1');
    $brandLockupPath = (string) ($brandAssets['lockup'] ?? 'brand/everbranch-lockup.svg');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head', ['title' => $enterprise ? 'Request Enterprise pricing' : 'Contact '.config('everbranch.product_name', 'Everbranch')])
</head>
<body class="fb-public-body eb-studio-support-body" data-premium-motion="public">
    @include('platform.partials.studio-support-nav')

    <main class="fb-public-shell fb-contact-shell eb-studio-support-shell">


        <section class="fb-contact-panel fb-contact-panel--page" aria-label="Contact Everbranch" data-reveal data-premium-surface>
            <div>
                @if($enterprise)
                    <p class="fb-section-kicker">Everbranch Enterprise</p>
                    <h1 class="fb-contact-title">Tell us about your team</h1>
                    <p class="fb-contact-summary">Priced per department workspace. Unlimited seats per department.</p>
                @elseif($assisted)
                    <p class="fb-section-kicker">{{ $assisted['name'] }}</p>
                    <h1 class="fb-contact-title">{{ $assistedKey === 'solo' ? 'Plan your setup with John' : 'Work with a developer' }}</h1>
                    @if($assistedKey === 'solo')<p class="mt-2">{{ config('product_surfaces.assisted_launches.solo.audience') }}</p>@endif
                    <p class="fb-contact-summary"><strong>{{ $assisted['price_display'] }}</strong><br>{{ $assisted['summary'] }}</p>
                    <p class="mt-3">{{ $assisted['support'] }} Larger projects are quoted separately.</p>
                @else
                <p class="fb-section-kicker">Contact</p>
                <h1 class="fb-contact-title">{{ $isWalkthrough ? 'Let’s take a look.' : 'Let’s talk.' }}</h1>
                <p class="fb-contact-summary">
                    {{ $isWalkthrough
                        ? 'Choose what you would like to explore. We will arrange a walkthrough.'
                        : 'Tell us what you need. We will help with the next step.' }}
                </p>
                @endif
            </div>

            @include('platform.partials.contact-form', [
                'sourcePage' => match (true) {
                    $enterprise => 'everbranch_walkthrough_enterprise',
                    $assistedKey !== null => 'everbranch_walkthrough_'.$assistedKey,
                    $isWalkthrough => 'everbranch_walkthrough',
                    default => 'everbranch_contact',
                },
                'submitLabel' => match (true) {
                    $enterprise => 'Request Enterprise pricing',
                    $assisted !== null => 'Request a consultation',
                    $isWalkthrough => 'Request a meeting',
                    default => 'Send message',
                },
            ])
        </section>
    </main>
</body>
</html>
