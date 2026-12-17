@php
    $content = is_array($content ?? null) ? $content : [];
    $planCards = (array) ($plan_cards ?? []);
    $branches = (array) ($branch_cards ?? []);
    $premiumProducts = (array) ($premium_products ?? []);
    $storeKeys = (array) config('module_catalog.offers.store.included_module_keys', []);
    $storeBranches = collect($branches)->whereIn('key', $storeKeys)->sortBy(fn ($branch) => array_search($branch['key'], $storeKeys, true));
    $trialEnabled = \App\Support\PublicPricing::trialsOpen();
    $deadline = $content['deadline'] ?? null;
    $checkoutOpen = app(\App\Services\Billing\SelfServiceStandardPurchaseService::class)->readiness('store')['ready'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head', ['title' => 'Everbranch pricing'])
    <style>
        body.eb-studio-support-body .eb-plans.fb-contact-shell { max-width:1200px; width:100%; }
        body.eb-studio-support-body .eb-plans .fb-contact-overview { padding:0; margin:0; }
        .eb-plans .fb-card { min-width: 0; padding: clamp(1rem, 3vw, 1.65rem); overflow-wrap: anywhere; }
        .eb-plans .eb-offer { display: grid; gap: .65rem; align-content: start; }
        .eb-plans .eb-offer__heading { display:flex; align-items:center; gap:.75rem; }
        .eb-plans .eb-offer__heading img { width:64px; height:68px; border-radius:14px; object-fit:cover; flex:none; order:2; margin-left:auto; }
        .eb-plans .eb-offer h2 { font-size:clamp(1.15rem,2.2vw,1.4rem); line-height:1.15; margin:0 0 .25rem; }
        .eb-plans .eb-offer h2[id] { scroll-margin-top:6rem; }
        .eb-plans .eb-offer__help { color:#24553e; font-weight:600; line-height:1.4; }
        .eb-plans .eb-offer__terms { display:grid; gap:.25rem; }
        .eb-plans .eb-offer__terms p { font-size:.92rem; line-height:1.4; }
        .eb-plans .eb-offer p,.eb-plans .eb-offer li { line-height:1.45; }
        .eb-plans .eb-offer li::marker { color:#35654c; }
        .eb-plans .eb-offer .eb-benefits {font-size:.95rem;}
        .eb-plans .eb-offer__terms .eb-trial { color:#24553e; }
        .eb-plans .eb-plans-list { display:grid; grid-template-columns:minmax(0,1fr);gap:1rem; }
        @media (min-width:980px) {
            .eb-plans .eb-plans-list {grid-template-columns:repeat(3,minmax(0,1fr));row-gap:.8rem}
            body.eb-studio-support-body .eb-plans.fb-contact-shell { padding-top:2rem }
            .eb-plans .eb-offer__heading img {width:clamp(48px,5vw,72px);height:68px}
            .eb-plans .eb-offer {grid-template-rows:subgrid;grid-row:span 5;align-items:start;row-gap:.8rem;padding:clamp(1rem,1.5vw,1.4rem)}
        }
        .eb-plans .eb-benefits {padding-top:.2rem}
        .eb-plans .eb-plans-list { margin-top: 1rem; }
        .eb-plans .eb-offer p, .eb-plans .eb-offer ul { margin: 0; }
        .eb-plans .eb-offer .eb-price { font-size: clamp(1.02rem, 1.4vw, 1.16rem); color: #15463b; font-weight: 700; line-height: 1.3; }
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
            .eb-plans .eb-offer__heading img {width:58px;height:62px}
            .eb-plans .eb-plans-list {gap:.8rem}
            .eb-plans .fb-btn { width: 100%; }
        }
        .eb-plans .eb-plan-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.3rem 1rem; }
        .eb-plans .eb-plan-head h1 { margin:0 0 .25rem; }
        .eb-plans .eb-plan-head p { margin:0; font-size:.96rem; color:#39554a; }
        .eb-plans .eb-compare-link { display:inline-flex; align-items:center; min-height:44px; font-weight:700; color:#13503d; text-decoration:underline; text-underline-offset:.23em; }
        @media (min-width:761px) {
            .eb-plans .eb-compare-link { padding:.6rem 1.15rem; border:1px solid #c6d4c8; border-radius:100px; background:#fffdf6; text-decoration:none; }
            .eb-plans .eb-compare-link:hover { background:#153f35; color:#fff; }
        }
        .eb-intro { margin-top:1rem; padding:1.1rem 1.3rem; display:flex; justify-content:space-between; align-items:center; gap:1rem; color:#153f35; border-radius:14px; background:linear-gradient(90deg,#fffaf0 2%,rgba(255,250,240,.93) 35%,rgba(255,250,240,0) 72%),url('{{ asset("brand/watercolor-home/blue-ridge.webp") }}') center 58% / cover; }
        .eb-intro[hidden] { display:none; }
        .eb-intro strong { display:block; font:600 clamp(1.3rem,2vw,1.65rem)/1.15 Fraunces,Georgia,serif; letter-spacing:-.02em; }
        .eb-intro p { max-width:54ch; margin:.3rem 0 0; font-size:.95rem; line-height:1.4; }
        .eb-clock:not([hidden]) { display:grid; flex:none; grid-template-columns:repeat(4,1fr); padding:.68rem .3rem; min-width:17rem; color:white; background:#153f35; border-radius:12px; text-align:center; }
        .eb-clock span { padding:0 .45rem; font-size:.82rem; line-height:1.2; }
        .eb-clock span + span { border-left:1px solid #ffffff47; }
        .eb-clock b { display:block; font-size:1.5rem; line-height:1.05; font-variant-numeric:tabular-nums; margin-bottom:.18rem; }
        .eb-compare { margin-top:2rem; scroll-margin-top:1rem; }
        .eb-compare h2 { margin-bottom:.75rem; font:500 clamp(1.75rem,3vw,2.2rem)/1.2 Fraunces,Georgia,serif; letter-spacing:-.035em; color:#153f35; }
        .eb-compare table { width:100%; table-layout:fixed; border-collapse:separate; border-spacing:0; color:#163f35; background:#fff; border-radius:12px; box-shadow:0 0 0 1px #dbe5dd; }
        .eb-compare th,.eb-compare td { text-align:center; padding:.65rem .4rem; font-size:1rem; line-height:1.3; font-weight:600; vertical-align:middle; }
        .eb-compare th:first-child { width:36%; text-align:left; padding-left:1.2rem; }
        .eb-compare thead { position:sticky; top:0; z-index:1; }
        .eb-compare thead th { background:#173f36; color:white; font-weight:700; }
        .eb-compare thead th:first-child { border-radius:12px 0 0; }
        .eb-compare thead th:last-child { border-radius:0 12px 0 0; }
        .eb-compare thead .eb-monthly { display:block; font-weight:500; color:#f4edd8; font-variant-numeric:tabular-nums; margin-top:.12rem; }
        .eb-compare tbody tr + tr > * { border-top:1px solid #e1e8e2; }
        .eb-compare svg { display:block; width:24px; height:24px; margin:auto; color:#176144; }
        .eb-compare .eb-excluded { color:#687573; font-weight:700; }
        .eb-compare p { margin:.75rem 0 0; font-size:.95rem; line-height:1.5; color:#375346; }
        @media (max-width:760px) {
            .eb-plans .eb-plan-head h1 { font-size:clamp(1.75rem,6vw,2rem); }
            .eb-plans .eb-plan-head p { font-size:.89rem; }
            .eb-plans .eb-plan-head { gap:0 .5rem; }
            .eb-intro { display:block; margin-top:.35rem; padding:.9rem; background-image:linear-gradient(180deg,#fffaf0 4%,rgba(255,250,240,.9) 38%,rgba(255,250,240,0) 78%),url('{{ asset("brand/watercolor-home/blue-ridge.webp") }}'); }
            .eb-intro p { font-size:.9rem; }
            .eb-clock:not([hidden]) { min-width:0; max-width:19rem; margin:.95rem auto 0; padding:.5rem .2rem; }
            .eb-clock b { font-size:1.32rem; }
            .eb-clock span { padding:0 .22rem; }
        }
        .eb-enterprise { margin-top:1rem; border-radius:16px; overflow:hidden; background:#fffdf8; border:1px solid #d2ddd2; color:#153f35; }
        .eb-enterprise header { padding:1.15rem 1.3rem; display:flex; align-items:center; justify-content:space-between; gap:1rem; background:linear-gradient(90deg,#fcf8ee 5%,rgba(252,248,238,.95) 38%,rgba(252,248,238,.05) 72%),url('{{ asset("brand/watercolor-home/teams-banner.webp") }}') center 48% / cover; }
        .eb-enterprise h2 { font:600 clamp(1.45rem,2.3vw,1.85rem)/1.15 Fraunces,Georgia,serif; letter-spacing:-.025em; }
        .eb-enterprise p { margin:.3rem 0 0; font-weight:600; line-height:1.4; }
        .eb-enterprise dl { display:grid; grid-template-columns:repeat(3,1fr); gap:.8rem 1.85rem; padding:1.1rem 1.3rem; }
        .eb-enterprise dt { font-weight:700; margin-bottom:.22rem; }
        .eb-enterprise dd { color:#385349; font-size:.96rem; line-height:1.4; }
        .eb-plans .eb-enterprise .fb-btn { flex:none; color:white; background:#153f35; border-color:#153f35; }
        .eb-plans .eb-enterprise .fb-btn:hover { background:#23594c; }
        .eb-compare .eb-all-plans { margin:0 0 .85rem; }
        .eb-compare h2 { margin-bottom:.3rem; }
        .eb-compare .eb-short { display:none; }
        @media (max-width:760px) {
            .eb-enterprise header { display:block; padding:1rem; background-image:linear-gradient(165deg,#fcfaef 8%,rgba(252,250,239,.9) 48%,rgba(252,250,239,.06) 83%),url('{{ asset("brand/watercolor-home/teams-banner.webp") }}'); }
            .eb-enterprise p { font-size:.95rem; }
            .eb-enterprise p span { display:block; }
            .eb-enterprise h2 { font-size:clamp(1.22rem,6vw,1.6rem); }
            .eb-plans .eb-enterprise .fb-btn { width:100%; margin-top:.9rem; }
            .eb-enterprise dl { display:block; padding:.8rem 1rem; }
            .eb-enterprise dl > div { line-height:1.35; }
            .eb-enterprise dl > div + div { margin-top:.55rem; }
            .eb-enterprise dt,.eb-enterprise dd { font-size:.93rem; }
            .eb-enterprise dt { margin-bottom:.06rem; }
        }
        @media (max-width:620px) {
            .eb-compare { margin-top:1.2rem; }
            .eb-compare .eb-long { display:none; }
            .eb-compare .eb-short { display:inline; }
            .eb-compare th,.eb-compare td { padding:.29rem .05rem; font-size:clamp(.86rem,3.65vw,1rem); letter-spacing:-.015em; }
            .eb-compare thead th { padding-block:.55rem; }
            .eb-compare th:first-child { width:35%; padding-left:.55rem; }
            .eb-compare th:nth-child(2) { width:17%; }
            .eb-compare svg { width:21px; height:21px; }
            .eb-compare p { margin-top:.55rem; font-size:.9rem; line-height:1.35; }
            .eb-compare .eb-all-plans { margin-bottom:.6rem; }
        }
        @media (max-width:370px) {
            .eb-compare { margin-inline:-.25rem; }
            .eb-compare thead th { font-size:.83rem; }
            .eb-compare .eb-trades { display:none; }
        }
    </style>
    @if($deadline)
        <script src="{{ asset('js/store-countdown.js') }}" defer></script>
    @endif
</head>
<body class="fb-public-body eb-studio-support-body" data-premium-motion="public">
    @include('platform.partials.studio-support-nav')
    <main class="fb-public-shell fb-contact-shell eb-studio-support-shell eb-plans">
        <section class="fb-contact-overview eb-plan-head" aria-label="Plans overview">
            <div>
                <h1 class="fb-contact-title">Choose your plan</h1>
                <p>{{ $content['subtitle'] }}</p>
            </div>
            <a class="eb-compare-link" href="#compare-plans">Compare plans</a>
        </section>
        @if($deadline)
            <section class="eb-intro" aria-label="Store launch offer" data-store-promotion
                data-now="{{ now()->getTimestampMs() }}" data-end="{{ $deadline->getTimestampMs() }}">
                <div>
                    <strong>Keep Store at {{ $content['monthly']['store'] }}/month</strong>
                    <p>Start your trial by {{ $deadline->subDay()->format('M j, Y') }} (ET). Activate later and keep your rate. New trials are {{ $content['regular'] }}/month from {{ $deadline->format('M j') }}.</p>
                </div>
                <div class="eb-clock" role="timer" aria-label="Time left to start your Store trial at this rate" aria-live="off" hidden>
                    @foreach(['Days', 'Hours', 'Min', 'Sec'] as $unit)
                        <span><b></b>{{ $unit }}</span>
                    @endforeach
                </div>
            </section>
        @endif
        <section class="eb-plans-list" aria-label="Everbranch plans">
            @foreach($planCards as $card)
                @php($store = $card['plan_key'] === 'store')
                <article class="fb-card eb-offer" aria-labelledby="plan-{{ $card['plan_key'] }}">
                    <div class="eb-offer__heading">
                        <img src="{{ asset('images/branch-covers/gallery/'.(['store' => 'managed_website', 'solo' => 'field_service', 'signature' => 'team_work'][$card['plan_key']]).'.webp') }}" width="64" height="68" alt="">
                        <div>
                            <h2 id="plan-{{ $card['plan_key'] }}" class="font-semibold">{{ $card['label'] }}</h2>
                            <p class="eb-price" @if($store && $deadline) data-regular-price="{{ $content['regular'] }}/month per business" @endif>{{ $card['price_display'] }}</p>
                        </div>
                    </div>
                    <p>{{ $card['summary'] }}</p>
                    <div class="eb-offer__terms">
                        @if($card['plan_key'] === 'solo')
                            <p>{{ config('product_surfaces.assisted_launches.solo.audience') }}</p>
                        @elseif($card['plan_key'] === 'signature')
                            <p>For businesses that need custom workflows or a team setup.</p>
                        @endif
                        <p class="eb-offer__help">{{ $card['support'] }}</p>
                        @if($store && $trialEnabled)
                            <p class="eb-trial">{{ config('module_catalog.offers.standard.trial.days', 14) }} days free. No card. No automatic charge.</p>
                        @endif
                        @if($store)
                            <p>@unless($checkoutOpen)Store checkout is not open yet. @endunless<strong>Online orders require pilot approval.</strong></p>
                        @endif
                    </div>
                    <div>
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
        <article class="eb-enterprise" aria-labelledby="plan-enterprise">
            <header>
                <div>
                    <h2 id="plan-enterprise">Everbranch Enterprise</h2>
                    <p>Priced per department workspace. <span>Unlimited seats per department.</span></p>
                </div>
                <a class="fb-btn fb-btn-primary" href="{{ route('platform.contact', ['intent' => 'walkthrough', 'offer' => 'enterprise'], false) }}">Request Enterprise pricing</a>
            </header>
            <dl>
                <div>
                    <dt>Department workspaces</dt>
                    <dd>Route requests, assign work and track projects across teams.</dd>
                </div>
                <div>
                    <dt>Enterprise security</dt>
                    <dd>Your organization gets a separate database and private file storage. Control access by department and role.</dd>
                </div>
                <div>
                    <dt>Bring your existing software</dt>
                    <dd>John helps you choose what to keep, connect or replace. We quote data migration and integrations separately.</dd>
                </div>
            </dl>
        </article>
        @include('platform.partials.plan-comparison')
        <section class="fb-section" aria-labelledby="included-branches-title">
            <div class="fb-section-header">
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
                <p class="mt-3">{{ $content['billing_note'] }}</p>
                <p class="mt-3">Payment processing and bulk marketing are separate. {{ config('module_catalog.offers.standard.usage_fees_note') }}</p>
            </div>
        </section>
    </main>
    @include('platform.partials.ask-everbranch')
</body>
</html>
