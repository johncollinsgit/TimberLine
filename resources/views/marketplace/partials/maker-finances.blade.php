@php
    $money = static fn ($cents) => ($cents < 0 ? '−' : '').'$'.number_format(abs($cents) / 100, 2);
    $labels = [
        'merchandise' => 'Product earnings',
        'shipping' => 'Shipping credits',
        'refund' => 'Refunds',
        'shipping_refund' => 'Shipping refunds',
        'postage' => 'Postage',
        'postage_void' => 'Postage credits',
    ];
    [$heading, $copy, $action, $button] = match ($setup) {
        'new' => ['Get paid', 'Continue to authorize automatic payouts. Stripe verifies your identity and bank details.', 'start', 'Set up payouts'],
        'reserved', 'incomplete' => ['Finish payout setup', 'Continue with Stripe to verify your details.', 'start', 'Continue setup'],
        'verifying' => ['Verification in progress', 'Stripe is reviewing your details. Check back for updates.', 'check', 'Check status'],
        'ready' => ['Bank connected', $automatic ? 'Eligible earnings transfer on Mondays. Bank delivery follows.' : 'Your payout details are verified. Payments still require review.', 'manage', 'Manage in Stripe'],
        'expired' => ['Setup needs review', 'Contact us so we can check your payout account.', null, null],
        'support' => ['Setup needs review', 'Contact us for help, or check again if you’ve updated your details.', 'check', 'Check status'],
        'managed' => ['Payouts managed separately', 'Contact the account owner to update payout details.', null, null],
        'unapproved' => ['Payouts', 'You can set up payouts once your shop is approved.', null, null],
        default => ['Payouts', 'Our team reviews your earnings before sending a bank payment.', null, null],
    };
@endphp

<section id="earnings" class="mf-finances" aria-labelledby="mf-title">
    <div class="mf-row">
        <h1 id="mf-title">Finances</h1>
        <a href="?tab=agreements">Selling terms</a>
    </div>
    @if($sandbox)
        <p class="mf-sandbox" role="status">Sandbox · Use Stripe test details only.</p>
    @endif
    <section class="mf-card" aria-label="Earnings and bank setup">
        <dl class="mf-balances">
            <div>
                <dt>Awaiting payout</dt>
                <dd>{{ $money($balance['eligible']) }}</dd>
            </div>
            <div>
                <dt>Pending</dt>
                <dd>{{ $money($balance['pending']) }}</dd>
            </div>
        </dl>
        <div class="mf-setup">
            <div>
                <h2>{{ $heading }}</h2>
                <p>{{ $copy }}</p>
            </div>
            @if($action)
                <form action="{{ route('marketplace.public.maker.payouts.open', $maker->id) }}" method="post">
                    @csrf
                    <button type="submit" name="action" value="{{ $action }}" class="button">{{ $button }}</button>
                </form>
            @endif
        </div>
    </section>
    <details class="mf-explainer">
        <summary>How payouts work</summary>
        <p>After fulfillment and review, earnings move from pending to awaiting payout. Each statement appears in your payout history.</p>
        @if($automatic)
            <p>We send eligible balances to Stripe on Mondays. {{ $holdDays > 0 ? 'New shops have a '.$holdDays.'-day hold.' : '' }} Your bank may need a few days to post the deposit.</p>
        @endif
        <p>Refunds and postage can reduce your balance. <a href="?tab=orders">See order details</a></p>
    </details>

    <div class="mf-row">
        <h2>Payout history</h2>
        <a href="{{ route('marketplace.public.help') }}">Get help</a>
    </div>
    @forelse($history as $payout)
        <details class="mf-payout">
            <summary>
                <span>{{ $payout['date'] }}<small>{{ $payout['status'] }}</small></span>
                <strong>{{ $money($payout['amount']) }}</strong>
            </summary>
            <dl>
                @foreach($payout['items'] as $kind => $amount)
                    <div><dt>{{ $labels[$kind] ?? 'Adjustment' }}</dt><dd>{{ $money($amount) }}</dd></div>
                @endforeach
                @if($payout['reference'])
                    <div><dt>Payment reference</dt><dd>{{ $payout['reference'] }}</dd></div>
                @endif
            </dl>
            @if($payout['status'] === 'Deposit failed')
                <p>Check your bank details in Stripe, then <a href="{{ route('marketplace.public.help') }}">contact support</a>.</p>
            @endif
        </details>
    @empty
        <p class="mf-empty">Your first statement will appear here.</p>
    @endforelse
    @if($statements->hasPages())
        <nav class="mf-row" aria-label="Statement pages">
            @if($statements->previousPageUrl())<a href="{{ $statements->previousPageUrl() }}">Newer statements</a>@endif
            @if($statements->nextPageUrl())<a href="{{ $statements->nextPageUrl() }}">Older statements</a>@endif
        </nav>
    @endif
</section>
