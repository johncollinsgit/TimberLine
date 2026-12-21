@php
    $money = static fn ($cents) => ($cents < 0 ? '−' : '').'$'.number_format(abs($cents) / 100, 2);
    $labels = [
        'merchandise' => 'Product earnings',
        'shipping' => 'Shipping credits',
        'refund' => 'Refunds',
        'shipping_refund' => 'Shipping refunds',
        'postage' => 'Postage',
        'postage_void' => 'Postage credits',
        'cancellation_fee' => 'Cancellation fees',
        'transfer_reversal' => 'Transfer reversals',
    ];
    $canSchedule = $automatic && $setup === 'ready';
    $paused = $canSchedule && ($balance['paused'] || $balance['eligible'] < 0);
    $inTransit = $paused && in_array($openStatement, ['sending', 'transferred'], true);
    $nextLabel = match (true) {
        $inTransit => 'On the way',
        $paused => 'On hold',
        $nextPayout !== null => $nextPayout,
        $canSchedule && $balance['pending'] > 0 => 'After fulfillment and review',
        $canSchedule => 'No payout due',
        $setup === 'verifying' => 'After verification',
        in_array($setup, ['new', 'reserved', 'incomplete', 'bank_schedule'], true) => 'After setup',
        default => 'Under review',
    };
    [$tone, $heading, $copy, $action, $button] = match ($setup) {
        'new' => ['action', 'Connect your bank', 'Stripe will ask for your identity and bank details. Return to Finances to see your status.', 'start', 'Set up payouts'],
        'reserved' => ['action', 'Resume payout setup', 'Continue your existing setup request with Stripe.', 'start', 'Continue setup'],
        'incomplete' => ['action', 'Finish payout setup', 'Stripe needs more information. Already submitted it? Check status here.', 'start', 'Continue setup'],
        'platform_blocked' => ['attention', 'Payout setup paused', 'Markets & Makers needs to finish its Stripe setup. You can resume here once it’s resolved.', 'start', 'Retry setup'],
        'verifying' => ['waiting', 'Verification in progress', 'Stripe is reviewing your details. Check here for an update.', 'check', 'Check status'],
        'bank_schedule' => ['action', 'Finish bank setup', 'Stripe verified your details. Finish setup to turn on automatic bank deposits.', 'start', 'Enable bank deposits'],
        'ready' => ['success', 'Bank connected', $automatic
            ? ($businessDays ? 'Transfers start at 8 a.m. ET on US banking days.' : 'Transfers run Mondays at 8 a.m. ET. Bank delivery follows.')
            : 'Your payout details are verified. Payments still require review.', 'manage', 'Manage in Stripe'],
        'expired' => ['attention', 'Setup needs review', 'Your original setup request expired. Contact support to review it.', null, null],
        'support' => ['attention', 'Setup needs review', 'Contact support for help. If you recently updated your Stripe details, check your status again.', 'check', 'Check status'],
        'managed' => ['waiting', 'Payouts managed separately', 'Ask the account owner to review or update payout details.', null, null],
        'unapproved' => ['waiting', 'Waiting for shop approval', 'Payout setup opens after your shop is approved.', null, null],
        default => ['waiting', 'Payout setup unavailable', 'Contact support to check whether your shop can take direct payments.', null, null],
    };
    $feedback = session('maker_payout_feedback');
    if (($feedback['maker_id'] ?? null) !== $maker->id) {
        $feedback = null;
    }
    $feedbackKind = $feedback['kind'] ?? ($errors->has('payouts') ? 'unavailable' : null);
    [$feedbackTitle, $feedbackCopy] = match ($feedbackKind) {
        'checked' => ['Status checked with Stripe', null],
        'expired' => ['Stripe link expired', $action ? 'Use the action below to continue or check your status.' : 'Contact support if you need help resuming setup.'],
        'unavailable' => ['Couldn’t reach Stripe or confirm its response', 'Try the action below again in a moment. Contact support if it keeps happening.'],
        'busy' => ['A payout check is already running', 'Wait a moment, then try again to see the latest status.'],
        'blocked' => $setup === 'platform_blocked' ? [null, null] : ['Marketplace setup needs attention', 'Contact support for help connecting payouts.'],
        default => [null, null],
    };
    $reference = $feedback['reference'] ?? $payoutSupportReference ?? null;
    $supportUrl = route('marketplace.public.help', $reference ? ['payout_reference' => $reference] : []);
    $helpFirst = in_array($setup, ['platform_blocked', 'expired'], true) || $feedbackKind === 'blocked';
    $needsHelp = in_array($setup, ['platform_blocked', 'expired', 'support', 'offline'], true)
        || in_array($feedbackKind, ['blocked', 'unavailable'], true);
    $canRecheck = in_array($setup, ['incomplete', 'ready', 'bank_schedule'], true);
@endphp

<section id="earnings" class="mf-finances" aria-labelledby="mf-title">
    <div class="mf-row">
        <h1 id="mf-title">Finances</h1>
        <a href="?tab=agreements">Maker agreement</a>
    </div>
    @if($sandbox)
        <p class="mf-sandbox" role="status">Sandbox · Use Stripe test details only.</p>
    @endif
    <section id="payout-setup" class="mf-card mf-setup" data-tone="{{ $tone }}" aria-labelledby="mf-payout-title">
        <div class="mf-setup-intro">
            <div class="mf-setup-icon" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    @if($setup === 'ready')
                        <path d="m5 12 4 4L19 6"/>
                    @elseif(in_array($setup, ['verifying', 'unapproved'], true))
                        <circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/>
                    @elseif($tone === 'attention')
                        <circle cx="12" cy="12" r="8"/><path d="M12 8v4m0 4h.01"/>
                    @else
                        <path d="m3 9 9-5 9 5M4 20h16M6 11v6m6-6v6m6-6v6"/>
                    @endif
                </svg>
            </div>
            <div>
                <p class="mf-setup-label">Payout setup</p>
                <h2 id="mf-payout-title">{{ $heading }}</h2>
                <p>{{ $copy }}</p>
            </div>
        </div>
        @if($feedbackTitle || $reference)
            <div class="mf-feedback" role="{{ in_array($feedbackKind, ['unavailable', 'blocked'], true) ? 'alert' : 'status' }}">
                @if($feedbackTitle)<strong>{{ $feedbackTitle }}</strong>@endif
                @if($feedbackCopy)<p>{{ $feedbackCopy }}</p>@endif
                @if($reference)<p class="mf-reference">Support reference <code>{{ $reference }}</code></p>@endif
            </div>
        @endif
        @if($action || $needsHelp)
            <div class="mf-setup-actions">
                @if($helpFirst)<a class="button mf-help-button" href="{{ $supportUrl }}">Contact support</a>@endif
                @if($action)
                    <form action="{{ route('marketplace.public.maker.payouts.open', $maker->id) }}" method="post">
                        @csrf
                        <button type="submit" name="action" value="{{ $action }}" @class(['button', 'mf-button-secondary' => $helpFirst])>{{ $button }}</button>
                        @if($canRecheck)
                            <button type="submit" name="action" value="check" class="button mf-button-secondary">Check status</button>
                        @endif
                    </form>
                @endif
                @if($needsHelp && !$helpFirst)<a href="{{ $supportUrl }}">Contact support</a>@endif
            </div>
        @endif
    </section>
    <section class="mf-card" aria-label="Earnings">
        <dl class="mf-balances">
            <div>
                <dt>{{ $balance['eligible'] < 0 ? 'Balance' : ($canSchedule && !$paused ? 'Available' : 'Awaiting payout') }}</dt>
                <dd>{{ $money($balance['eligible']) }}</dd>
            </div>
            <div>
                <dt>Pending</dt>
                <dd>{{ $money($balance['pending']) }}</dd>
            </div>
        </dl>
        @if($automatic && !in_array($setup, ['managed', 'unapproved'], true))
            <div class="mf-next">
                <span>
                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <rect x="3" y="5" width="18" height="16" rx="3"/>
                        <path d="M7 3v4m10-4v4M3 11h18M8 16h3"/>
                    </svg>
                    {{ $businessDays ? 'Next transfer' : 'Next payout' }}
                </span>
                <strong>{{ $nextPayout ? 'Est. ' : '' }}{{ $nextLabel }}</strong>
            </div>
            @if($inTransit)
                <p class="mf-note">We’ll schedule the next transfer once your bank confirms this deposit.</p>
            @elseif($paused && $openStatement === 'payout_failed')
                <p class="mf-note">Your last deposit failed. Check your bank details in Stripe.</p>
            @elseif($paused && $balance['eligible'] < 0)
                <p class="mf-note">Payouts pause until your balance is positive.</p>
            @elseif($paused)
                <p class="mf-note">We’re reviewing a payment or adjustment before your next payout.</p>
            @elseif($canSchedule && $balance['hold_until'])
                <p class="mf-note">The earliest hold ends {{ $balance['hold_until']->copy()->timezone('America/New_York')->format('M j, Y') }}.</p>
            @endif
        @endif
    </section>
    <div class="mf-row">
        @if($canPlanMarkets)
            <a href="{{ route('marketplace.public.maker.setup', $maker->id) }}">Shop setup</a>
        @endif
        <details class="mf-explainer">
        <summary>How payouts work</summary>
        <p>Pending earnings need fulfillment, review or time to clear. Use Activity to match fees to a sale and Payout history to match statements to bank deposits.</p>
        @if($automatic)
            @if($holdDays > 0 && $balance['initial_hold'])
                <p>Until your first confirmed bank deposit, we hold each sale for {{ $holdDays }} days from payment.</p>
            @endif
            @if($businessDays)
                <p>Sales qualify on the third US banking day after payment or when fulfilled, whichever comes later. Holds still apply. Bank delivery can take longer.</p>
            @else
                <p>We send eligible earnings to Stripe on Mondays. Your bank may take a few days to post the deposit.</p>
            @endif
        @endif
        <p>Refunds, postage and agreed fees can reduce your balance.</p>
        </details>
    </div>

    @if($activity->isNotEmpty() || !$activity->onFirstPage())
        <div class="mf-row" id="finance-activity">
            <h2>Activity</h2>
            <a href="?tab=orders">See orders</a>
        </div>
        @foreach($activity as $item)
            @php($sale = $item['sale'])
            @if($sale)
                <details class="mf-payout">
                    <summary>
                        <span>{{ $item['title'] }}<small>{{ $item['number'] }} · {{ $item['date'] }}</small></span>
                        <strong>{{ $money($item['amount']) }}</strong>
                    </summary>
                    <dl>
                        @foreach($sale as $label => $amount)
                            <div><dt>{{ $label }}</dt><dd>{{ $money($amount) }}</dd></div>
                        @endforeach
                        <div class="mf-net"><dt>Net earnings</dt><dd>{{ $money($item['amount']) }}</dd></div>
                    </dl>
                </details>
            @else
                <div class="mf-entry">
                    <span>{{ $labels[$item['kind']] ?? 'Adjustment' }}<small>{{ $item['number'] }} · {{ $item['date'] }}</small></span>
                    <strong>{{ $money($item['amount']) }}</strong>
                </div>
            @endif
        @endforeach
        @if($activity->hasPages())
            <nav class="mf-row" aria-label="Activity pages">
                @if($activity->previousPageUrl())<a href="{{ $activity->previousPageUrl() }}">Newer activity</a>@endif
                @if($activity->nextPageUrl())<a href="{{ $activity->nextPageUrl() }}">Older activity</a>@endif
            </nav>
        @endif
    @endif
    <div class="mf-row" id="payout-history">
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
        <p class="mf-empty">Transfers and confirmed bank deposits will appear here.</p>
    @endforelse
    @if($statements->hasPages())
        <nav class="mf-row" aria-label="Statement pages">
            @if($statements->previousPageUrl())<a href="{{ $statements->previousPageUrl() }}">Newer statements</a>@endif
            @if($statements->nextPageUrl())<a href="{{ $statements->nextPageUrl() }}">Older statements</a>@endif
        </nav>
    @endif
</section>
