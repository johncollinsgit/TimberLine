@php
    $brandAssets = (array) config('everbranch.brand_assets', []);
    $brandAssetVersion = (string) ($brandAssets['cache_tag'] ?? 'eb1');
    $brandLockupPath = (string) ($brandAssets['lockup'] ?? 'brand/everbranch-lockup.svg');
    $brandMarkPath = (string) ($brandAssets['mark'] ?? 'brand/everbranch-mark.svg');
    $productName = (string) config('everbranch.product_name', 'Everbranch');
    $cta = is_array($cta ?? null) ? $cta : [];
    $startClientCta = is_array($cta['start_client'] ?? null) && filled($cta['start_client']['href'] ?? null)
        ? $cta['start_client']
        : ['href' => route('platform.start'), 'label' => 'Get started'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head', [
        'title' => $productName.' | A development partner who gets to know your business.',
        'exact_title' => true,
        'description' => 'Custom software, websites and automation built around your people, your needs and the way you work.',
        'brand_assets' => array_replace($brandAssets, ['og_image' => 'brand/everbranch-share-watercolor-v1.png']),
    ])
    <meta property="og:image:width" content="1734">
    <meta property="og:image:height" content="907">
    <meta property="og:image:alt" content="Everbranch. A development partner who gets to know your business. Watercolor trees and mountains.">
</head>
<body class="fb-public-body eb-studio-body" data-premium-motion="public">
    <a class="eb-skip-link" href="#main-content">Skip to main content</a>

    <header class="eb-studio-nav-wrap">
        <nav class="eb-studio-nav" aria-label="Primary navigation">
            <a class="eb-studio-brand" href="#top" aria-label="{{ $productName }} home">
                <img src="{{ asset($brandLockupPath) }}?v={{ $brandAssetVersion }}" alt="{{ $productName }}" />
            </a>
            <div class="eb-studio-nav__links" aria-label="Explore Everbranch">
                <a href="#explore">Explore</a>
                <a href="{{ route('platform.modules.explore') }}">Branches</a>
                <a href="#guide-tab-websites">Websites</a>
                <a href="{{ route('platform.plans') }}">Plans</a>
            </div>
            <div class="eb-studio-nav__actions">
                <a class="eb-studio-text-link" href="{{ route('login') }}">Log in</a>
                <a class="eb-studio-button eb-studio-button--dark" href="{{ route('platform.plans') }}"><x-everbranch.action-leaf />Pricing</a>
            </div>
        </nav>
    </header>

    <main id="main-content">
        <section id="top" class="eb-studio-hero" aria-label="Everbranch" data-studio-hero>
            <div class="eb-studio-hero__media" aria-hidden="true">
                <img class="eb-studio-hero__slide is-active" data-studio-hero-slide src="{{ asset('images/public-site/everbranch-residential-electrical-hero.jpg') }}" alt="" fetchpriority="high" decoding="async" />
                <img class="eb-studio-hero__slide eb-studio-hero__slide--field" data-studio-hero-slide src="{{ asset('images/public-site/everbranch-hvac-electrical-field.jpg') }}" alt="" loading="lazy" decoding="async" />
                <img class="eb-studio-hero__slide eb-studio-hero__slide--owner" data-studio-hero-slide src="{{ asset('images/public-site/everbranch-field-owner-office.jpg') }}" alt="" fetchpriority="low" decoding="async" />
            </div>
            <div class="eb-studio-hero__shade"></div>
            <div class="eb-studio-container eb-studio-hero__content" data-studio-reveal>
                <h1 class="sr-only">Everbranch</h1>
                <div class="eb-studio-hero__actions">
                    <a class="eb-studio-button eb-studio-button--light" href="{{ $startClientCta['href'] }}"><x-everbranch.action-leaf />{{ config('self_service.trial_enabled', true) ? 'Start free trial' : 'Get started' }}</a>
                    <a class="eb-studio-button eb-studio-button--light" href="https://teams-demo.theeverbranch.com/#property"><x-everbranch.action-leaf />Try the demo</a>
                    <button class="eb-studio-play" type="button" data-studio-film-open aria-haspopup="dialog">
                        <span class="eb-studio-play__icon" aria-hidden="true">▶</span>
                        <span>See the Everbranch story</span>
                    </button>
                    <button class="eb-studio-button eb-studio-button--light eb-guide-ask" type="button" data-ask-everbranch-open><x-everbranch.action-leaf />Ask Everbranch</button>
                </div>
                <p class="eb-studio-hero__note">{{ config('self_service.trial_enabled', true) ? config('module_catalog.offers.standard.trial.days', 14).' days to explore. No card. No automatic charge.' : config('product_surfaces.public_offer.summary') }}@if(config('self_service.trial_enabled', true))<br><span>To activate: {{ config('product_surfaces.public_offer.summary') }}</span>@endif</p>
            </div>
        </section>

        @include('platform.partials.demo-guide')

        @include('platform.partials.capability-guide')

        <section id="industries" class="eb-studio-industries" aria-labelledby="industries-title">
            <div class="eb-studio-container">
                <div class="eb-studio-section-heading">
                    <p class="eb-studio-eyebrow">Built around real work</p>
                    <h2 id="industries-title">Made for your day.</h2>
                    <p>Open a fictional website and operations-workspace example for a business like yours. Every person, request, message, and campaign is demo content.</p>
                </div>
                <div class="eb-studio-industry-grid" data-industry-options>
                    <a class="eb-studio-industry-card" href="{{ route('platform.industry-demo', ['discipline' => 'retail']) }}" data-industry-option="retail"><img src="{{ asset('images/public-site/everbranch-industry-retail.jpg') }}" alt="" loading="lazy" decoding="async" /><div class="eb-collection-lockup" aria-hidden="true"><img src="{{ asset($brandLockupPath) }}?v={{ $brandAssetVersion }}" alt="" /> <small>Retail</small></div><span><small>01 · Wholesale · loyalty · follow-ups</small><strong>Retail &amp; product brands</strong><em>Keep buyer questions, customer context, events, and reorders moving.</em><b><x-everbranch.action-leaf />Explore the example</b></span></a>
                    <a class="eb-studio-industry-card" href="{{ route('platform.industry-demo', ['discipline' => 'field']) }}" data-industry-option="field"><img src="{{ asset('images/public-site/everbranch-industry-field-service-exterior.jpg') }}" alt="" loading="lazy" decoding="async" /><div class="eb-collection-lockup" aria-hidden="true"><img src="{{ asset($brandLockupPath) }}?v={{ $brandAssetVersion }}" alt="" /> <small>Field</small></div><span><small>02 · Jobs · schedules · customer updates</small><strong>Field &amp; service teams</strong><em>Give office and field teams one living record for every job.</em><b><x-everbranch.action-leaf />Explore the example</b></span></a>
                    <a class="eb-studio-industry-card" href="{{ route('platform.industry-demo', ['discipline' => 'projects']) }}" data-industry-option="projects"><img src="{{ asset('images/public-site/everbranch-industry-projects.jpg') }}" alt="" loading="lazy" decoding="async" /><div class="eb-collection-lockup" aria-hidden="true"><img src="{{ asset($brandLockupPath) }}?v={{ $brandAssetVersion }}" alt="" /> <small>Projects</small></div><span><small>03 · Projects · files · handoffs</small><strong>Project work</strong><em>Bring approvals, materials, notes, and next steps out of the cracks.</em><b><x-everbranch.action-leaf />Explore the example</b></span></a>
                    <a class="eb-studio-industry-card" href="{{ route('platform.industry-demo', ['discipline' => 'studio']) }}" data-industry-option="studio"><img src="{{ asset('images/public-site/everbranch-industry-studios.jpg') }}" alt="" loading="lazy" decoding="async" /><div class="eb-collection-lockup" aria-hidden="true"><img src="{{ asset($brandLockupPath) }}?v={{ $brandAssetVersion }}" alt="" /> <small>Studio</small></div><span><small>04 · Clients · tasks · messages</small><strong>Independent studios</strong><em>Make room for the craft without losing the business behind it.</em><b><x-everbranch.action-leaf />Explore the example</b></span></a>
                    <a class="eb-studio-industry-card" href="{{ route('platform.industry-demo', ['discipline' => 'practice']) }}" data-industry-option="practice"><img src="{{ asset('images/public-site/everbranch-field-owner-office.jpg') }}" alt="" loading="lazy" decoding="async" /><div class="eb-collection-lockup" aria-hidden="true"><img src="{{ asset($brandLockupPath) }}?v={{ $brandAssetVersion }}" alt="" /> <small>Care</small></div><span><small>05 · Consultations · records · guidance</small><strong>Professional practices</strong><em>Make the first conversation, preparation, and follow-up feel considered.</em><b><x-everbranch.action-leaf />Explore the example</b></span></a>
                    <a class="eb-studio-industry-card" href="{{ route('platform.industry-demo', ['discipline' => 'community']) }}" data-industry-option="community"><img src="{{ asset('images/public-site/everbranch-field-team.jpg') }}" alt="" loading="lazy" decoding="async" /><div class="eb-collection-lockup" aria-hidden="true"><img src="{{ asset($brandLockupPath) }}?v={{ $brandAssetVersion }}" alt="" /> <small>Nonprofit</small></div><span><small>06 · Programs · people · invitations</small><strong>Community teams</strong><em>Keep people, gatherings, and the next useful message connected.</em><b><x-everbranch.action-leaf />Explore the example</b></span></a>
                </div>
            </div>
        </section>

        <section id="customer-loop" class="eb-studio-loop" aria-labelledby="customer-loop-title">
            <div class="eb-studio-container eb-studio-loop__grid eb-studio-loop__compact">
                <div>
                    <p class="eb-studio-eyebrow eb-studio-eyebrow--light">Customer Loop</p>
                    <h2 id="customer-loop-title">Keep the connection.</h2>
                    <p>Turn finished work into a thoughtful follow-up. You review every message.</p>
                    <a class="eb-studio-button eb-studio-button--light" href="{{ $startClientCta['href'] }}"><x-everbranch.action-leaf />Plan your Customer Loop</a>
                </div>

            </div>
        </section>

        <section id="how-it-works" class="eb-studio-story" aria-labelledby="story-title" data-studio-story>
            <div class="eb-studio-container eb-studio-story__grid">
                <div class="eb-studio-story__copy">
                    <p class="eb-studio-eyebrow">One clear picture</p>
                    <h2 id="story-title">See the next step.</h2>
                    <p>Follow a customer from first question to finished work.</p>
                    <div class="eb-studio-story__steps" aria-label="Everbranch workflow moments">
                        <button class="is-active" type="button" aria-pressed="true" data-studio-step="inbox">01 <span>A customer asks</span></button>
                        <button type="button" aria-pressed="false" data-studio-step="work">02 <span>Your team moves</span></button>
                        <button type="button" aria-pressed="false" data-studio-step="followup">03 <span>The relationship continues</span></button>
                    </div>
                    <p class="eb-studio-sr-status" data-studio-step-status aria-live="polite">Choose a workflow moment.</p>
                </div>
                <div class="eb-studio-product-frame" aria-live="polite" data-studio-frame>
                    <div class="eb-studio-product-frame__topbar"><img src="{{ asset($brandMarkPath) }}?v={{ $brandAssetVersion }}" alt="" /><span><x-brand.wordmark /> workspace</span><span class="eb-studio-product-frame__presence">3 teammates online</span></div>
                    <div class="eb-studio-product-frame__body"><aside aria-label="Example workspace navigation"><span class="is-active">Overview</span><span>Customers</span><span>Work</span><span>Messages</span><span>Files</span></aside><div class="eb-studio-product-frame__canvas"><div class="eb-studio-product-frame__label" data-studio-frame-label>Customer question</div><div class="eb-studio-product-frame__headline" data-studio-frame-headline>“Can we get this ready for the fall market?”</div><div class="eb-studio-product-frame__person"><span>MR</span><div><strong data-studio-frame-name>Maple &amp; Reed</strong><small data-studio-frame-subtitle>Wholesale buyer · first order</small></div></div><div class="eb-studio-product-frame__cards"><article><small data-studio-card-one-label>REQUEST</small><strong data-studio-card-one>Line sheet + delivery question</strong><span data-studio-card-one-meta>Received just now</span></article><article><small data-studio-card-two-label>NEXT STEP</small><strong data-studio-card-two>Reply with current collection</strong><span data-studio-card-two-meta>Assigned to Jordan</span></article></div><div class="eb-studio-product-frame__activity" data-studio-frame-activity><span></span>Customer, context, and next step are already in the same place.</div></div></div>
                </div>
            </div>
        </section>



    </main>

    <footer class="eb-studio-footer">
        <div class="eb-studio-container eb-studio-footer__grid">
            <div><img src="{{ asset($brandLockupPath) }}?v={{ $brandAssetVersion }}" alt="{{ $productName }}" /><p>One place to run the work that matters.</p><p>Everbranch is operated by <a href="https://evergrovesoftware.com">Evergrove Software LLC</a>.</p></div>
            <div><a href="#how-it-works">How it works</a><a href="#industries">Who it helps</a><a href="#customer-loop">Customer Loop</a><a class="eb-studio-nav__demo-link" href="{{ route('platform.industry-demo', ['discipline' => 'field']) }}">Explore a system</a><a href="{{ route('platform.modules.explore') }}">Branches</a><a href="{{ route('platform.plans') }}">Plans</a><a href="/everbranch-history.html">Everbranch history</a></div>
            <div><a href="{{ route('platform.contact') }}">Contact</a><a href="{{ route('legal.privacy') }}">Privacy</a><a href="{{ route('legal.terms') }}">Terms</a><a href="{{ route('legal.sms') }}">SMS terms</a></div>
        </div>
    </footer>

    @php($storyAssetVersion = '20260810-systems')
    <dialog class="eb-studio-film" data-studio-film aria-labelledby="film-title" aria-describedby="film-description">
        <button class="eb-studio-film__close" type="button" data-studio-film-close aria-label="Close Everbranch story">×</button>
        <div class="eb-studio-film__frame">
            <video class="eb-studio-film__video" data-studio-film-video controls playsinline preload="metadata" poster="{{ asset('media/everbranch-story-poster.jpg').'?v='.$storyAssetVersion }}" aria-describedby="film-description">
                <source data-studio-film-src="{{ asset('media/everbranch-story.mp4').'?v='.$storyAssetVersion }}" type="video/mp4" />
                Your browser does not support the Everbranch story video.
            </video>
        </div>
        <div class="eb-studio-film__caption"><p class="eb-studio-eyebrow">The Everbranch story · 90 seconds</p><h2 id="film-title">The Everbranch story.</h2><p id="film-description">A visual overview of how Everbranch connects the systems behind retail, wholesale, and field service so teams can care for every customer. A narration script is available in the transcript below; this first edition is designed to work without sound.</p><details><summary>Read the transcript</summary><p>After eleven years in small business, our founder saw a simple truth: being in business is about caring for people. But the relationship can be spread across retail counters, wholesale orders, websites, email, phone calls, and texts. Everbranch connects those everyday systems around one customer, so your team can care for people at every step — without the headache.</p></details></div>
    </dialog>
    @include('platform.partials.ask-everbranch')
</body>
</html>
