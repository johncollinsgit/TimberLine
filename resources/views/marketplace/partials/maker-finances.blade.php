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
        in_array($setup, ['new', 'reserved', 'incomplete'], true) => 'After setup',
        default => 'Under review',
    };
    [$heading, $copy, $action, $button] = match ($setup) {
        'new' => ['Get paid', 'Enter your identity and bank details only in Stripe. You’ll return here to check your status.', 'start', 'Set up payouts'],
        'reserved', 'incomplete' => ['Finish payout setup', 'Continue in Stripe, then return here to check your status.', 'start', 'Continue setup'],
        'platform_blocked' => ['Payout setup paused', 'Markets & Makers needs to update its Stripe settings. Retry after support confirms the fix.', 'start', 'Retry setup'],
        'verifying' => ['Verification in progress', 'Stripe is reviewing your details.', 'check', 'Check status'],
        'ready' => ['Bank connected', $automatic
            ? ($businessDays ? 'Transfers start at 8 a.m. ET on US banking days.' : 'Transfers run Mondays at 8 a.m. ET. Bank delivery follows.')
            : 'Your payout details are verified. Payments still require review.', 'manage', 'Manage in Stripe'],
        'expired' => ['Setup needs review', 'Contact us so we can check your payout account.', null, null],
        'support' => ['Setup needs review', 'Contact us for help, or check again if you’ve updated your details.', 'check', 'Check status'],
        'managed' => ['Payouts managed separately', 'Contact the account owner to update payout details.', null, null],
        'unapproved' => ['Payouts', 'You can set up payouts once your shop is approved.', null, null],
        default => ['Payouts', 'Bank setup isn’t available for this shop yet.', null, null],
    };
@endphp

<section id="earnings" class="mf-finances" aria-labelledby="mf-title">
    <div class="mf-row">
        <h1 id="mf-title">Finances</h1>
        <a href="?tab=agreements">Maker agreement</a>
    </div>
    @if($sandbox)
        <p class="mf-sandbox" role="status">Sandbox · Use Stripe test details only.</p>
    @endif
    <section class="mf-card" aria-label="Earnings and bank setup">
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
        <div class="mf-setup">
            <div>
                <h2>{{ $heading }}</h2>
                <p>{{ $copy }}</p>
                @if(in_array($setup, ['platform_blocked', 'expired', 'support', 'offline'], true))
                    <a href="{{ route('marketplace.public.help') }}">Contact support</a>
                @endif
            </div>
            @if($action)
                <form action="{{ route('marketplace.public.maker.payouts.open', $maker->id) }}" method="post">
                    @csrf
                    <button type="submit" name="action" value="{{ $action }}" class="button">{{ $button }}</button>
                </form>
            @endif
        </div>
    </section>
    <div class="mf-row">
        @if($canPlanMarkets)
            <a href="{{ route('marketplace.public.maker.setup', $maker->id) }}">Shop setup</a>
        @endif
        <details class="mf-explainer">
        <summary>How payouts work</summary>
        <p>Pending earnings need fulfillment, review or time to clear. Payout history shows transfers already in progress.</p>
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
                        <div><dt>Net earnings</dt><dd>{{ $money($item['amount']) }}</dd></div>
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
        <p class="mf-empty">Your first statement will appear here.</p>
    @endforelse
    @if($statements->hasPages())
        <nav class="mf-row" aria-label="Statement pages">
            @if($statements->previousPageUrl())<a href="{{ $statements->previousPageUrl() }}">Newer statements</a>@endif
            @if($statements->nextPageUrl())<a href="{{ $statements->nextPageUrl() }}">Older statements</a>@endif
        </nav>
    @endif
</section>
