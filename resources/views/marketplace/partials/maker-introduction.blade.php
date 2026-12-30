@php
    $policy = \App\Services\Marketplace\PilotPolicy::current();
    $rates = \App\Services\Marketplace\MarketplaceRates::labels($policy);
    $example = \App\Services\Marketplace\MarketplaceRates::saleFees(5000, 1, false, $policy);
@endphp
<div class="maker-introduction">
    <div class="intro-actions">
        <section class="intro-card" aria-labelledby="account-entry-title">
            <div class="intro-form">
                <h1 id="account-entry-title">Start your maker page</h1>
                <p class="intro-cost">No listing fees. Pay when you sell.</p>
                <a href="{{ route('marketplace.public.fees') }}" data-intro-fees>Selling fees
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                </a>
                @include('marketplace.partials.join-form', ['makerEntry' => true])
                <div class="intro-return">Already have an account? <a class="account-sign-in" href="{{ route('marketplace.public.account', $context) }}">Sign in</a></div>
            </div>
            <a class="intro-demo" href="{{ route('marketplace.public.demo.soap') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12S5 5 12 5s10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                Preview a maker shop
            </a>
        </section>
        <nav aria-label="More ways to visit">
            <a href="{{ route('marketplace.public.join') }}">Change role</a>
            <a href="{{ route('marketplace.public.markets') }}">Browse markets</a>
        </nav>
    </div>
    <div class="intro-story">
        <div class="intro-feature">
            <section class="intro-meadow">
                <h2><span>What if your first </span><span>Saturday sale came </span><span>on <em>Thursday?</em></span></h2>
            </section>
            @include('marketplace.partials.founder-welcome', ['welcome' => \App\Services\Marketplace\MakerWelcome::card()])
        </div>
        <div class="intro-benefits">
            <section>
                <span class="intro-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11v10h16V11M2 8l3-5h14l3 5v1a2.5 2.5 0 0 1-5 0 2.5 2.5 0 0 1-5 0 2.5 2.5 0 0 1-5 0 2.5 2.5 0 0 1-5 0zM9 21v-6h6v6"/></svg>
                </span>
                <div>
                    <h2>Join free. Sell all week.</h2>
                    <p>Add products by hand or import your shop. Offer market pickup or shipping once approved.</p>
                </div>
            </section>
            <section>
                <span class="intro-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="7" r="3.5"/><path d="M2 20v-1a7 6 0 0 1 14 0v1m0-16a3.5 3.5 0 0 1 0 7m2 3q4 1 4 6"/></svg>
                </span>
                <div>
                    <h2>Social media without the drama.</h2>
                    <p>Share studio clips. Ask fellow makers which shows are worth the drive.</p>
                </div>
            </section>
        </div>
        <section class="intro-plus">
            <h2>Maker Plus <strong>{{ '$'.number_format($policy['plus_cents'] / 100, $policy['plus_cents'] % 100 ? 2 : 0) }}/month</strong></h2>
            @if(config('marketplace.applications') && app(\App\Services\Marketplace\ApplicationQuestionMapper::class)->enabled())
                <p>Add a market link or PDF. Your AI application assistant drafts answers from your profile and flags what’s changed.</p>
            @elseif(config('marketplace.applications'))
                <p>Add a market link or PDF. Reuse your answers and track application deadlines.</p>
            @else
                <p>Find vendor openings, plan your next markets and keep track of deadlines.</p>
            @endif
            <small>Optional · Per shop, plus applicable tax. Available during review.</small>
            <a href="{{ route('marketplace.public.plus.entry') }}">Explore Maker Plus
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
            </a>
        </section>
    </div>
    <dialog aria-labelledby="fee-example-title" data-intro-example>
        <h2 id="fee-example-title">What you pay</h2>
        <dl>
            <div><dt>Join and list products</dt><dd>Free</dd></div>
            <div><dt>Standard selling fee</dt><dd>{{ $rates['standard'] }} per sale</dd></div>
            <div><dt>Payment processing</dt><dd>{{ $rates['processing'] }}</dd></div>
            <div><dt>You keep on a $50 order</dt><dd>{{ '$'.number_format($example['maker_cents']/100, 2) }}</dd></div>
        </dl>
        <p>Processing applies once per Markets &amp; Makers order. The example excludes shipping and tax. Shopify stores pay their own processor.</p>
        <a class="button" href="{{ route('marketplace.public.fees') }}">Full selling fees</a>
        <form method="dialog"><button class="intro-demo">Close</button></form>
    </dialog>
</div>
