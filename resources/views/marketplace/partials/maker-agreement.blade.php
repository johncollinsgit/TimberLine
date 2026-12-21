<section data-mm-pane id="agreements" class="mf-finances ma-agreement" aria-labelledby="ma-title">
    <div class="mf-row">
        <h1 id="ma-title">Maker agreement</h1>
        <a href="?tab=earnings">Finances</a>
    </div>
    <h2 class="ma-sr">Your rate agreements</h2>
    @if($marketplace)
        @php($pending = $agreements->filter(fn ($offer) => !$offer['acceptance']))
        @foreach($agreements as $offer)
            @php($rate = $offer['rate'])
            @php($terms = $offer['terms'])
            @php($accepted = $offer['acceptance'])
            <article class="mf-card">
                <header>
                    <p>{{ $offer['scope'] }} · Version {{ $rate->version }}</p>
                    <h2>{{ $offer['pricing']['fee'] }}</h2>
                    @if($offer['pricing']['processing'])<p>{{ $offer['pricing']['processing'] }}</p>@endif
                </header>
                <div class="ma-body">
                    @if($accepted)
                        <p class="ma-status">Accepted {{ $accepted->created_at->copy()->timezone('America/New_York')->format('M j, Y') }}</p>
                        <details>
                            <summary>View accepted terms</summary>
                            @if($terms)
                                @include('marketplace.partials.maker-clauses')
                            @else
                                <p class="preserve-lines">{{ $rate->terms }}</p>
                            @endif
                        </details>
                    @elseif(!$scheduleReady)
                        <p>You can review and sign once your payout schedule is confirmed.</p>
                    @else
                        <p>{{ $terms['operator'] }}</p>
                        @isset($terms['clauses']['Payouts'])
                            <p><strong>Payouts.</strong> {{ $terms['clauses']['Payouts'] }}</p>
                        @endisset
                        @isset($terms['clauses']['Marketplace sales'])
                            <p><strong>Marketplace sales.</strong> {{ $terms['clauses']['Marketplace sales'] }}</p>
                            <p>At 10% off, a $20 item sells for $18. Your commission is calculated on $18.</p>
                        @endisset
                        <details @if(!$terms['processing']) open @endif>
                            <summary>{{ $terms['clauses'] ? 'Fees, refunds and responsibilities' : 'Rate terms' }}</summary>
                            @include('marketplace.partials.maker-clauses', ['preview' => true])
                        </details>
                        @if($maker->status === 'approved')
                            <form method="post" action="{{ route('marketplace.public.maker.rates', $maker->id) }}" class="stack">
                                @csrf
                                <input type="hidden" name="rate_id" value="{{ $rate->id }}">
                                <input type="hidden" name="digest" value="{{ $offer['digest'] }}">
                                <label class="check"><input type="checkbox" name="accepted" value="1" required>{{ $terms['consent'] }}</label>
                                <button class="button">Accept agreement</button>
                            </form>
                        @else
                            <p>Available for acceptance after shop approval.</p>
                        @endif
                    @endif
                </div>
            </article>
        @endforeach
        @if($pending->isEmpty() && config('marketplace.checkout_provider') === 'everbranch')
            @if($payoutSetupAction ?? null)
                <form class="ma-next ma-payout-action" method="post" action="{{ route('marketplace.public.maker.payouts.open', $maker->id) }}">
                    @csrf
                    <p id="ma-payout-note">Stripe handles identity verification and bank details.</p>
                    <button class="button" type="submit" name="action" value="{{ $payoutSetupAction['action'] }}" aria-describedby="ma-payout-note">{{ $payoutSetupAction['label'] }}</button>
                </form>
            @else
                <a class="button ma-next" href="?tab=earnings#payout-setup">Continue to Finances</a>
            @endif
        @endif
        @include('marketplace.partials.cancellation-terms')
    @elseif($path !== 'shopify')
        <p>Choose Markets &amp; Makers checkout in Shop setup to review your selling terms.</p>
    @endif
    @if(in_array($path, ['shopify', 'both'], true))
        <a class="ma-link" href="/maker/{{ $maker->id }}/store-catalog">Review Shopify terms in your catalog</a>
    @endif
    @foreach($history as $previous)
        @php($terms = $previous['terms'])
        <details class="ma-extra">
            <summary>{{ $terms['scope'] }} · Accepted {{ $previous['accepted']->created_at->format('M j, Y') }}</summary>
            @include('marketplace.partials.maker-clauses')
        </details>
    @endforeach
    <div class="mf-row">
        @if($canPlanMarkets)
            <a href="/maker/{{ $maker->id }}/launch">Shop setup</a>
        @endif
        <a href="{{ route('marketplace.public.help') }}">Contact support</a>
    </div>
</section>
