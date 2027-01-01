@php
    $money = \App\Services\Marketplace\MarketCloseout::money(...);
    $totals = $accounting['totals'];
    $cashState = $cashControl['state'];
    $cashCurrent = $accounting['ok'] && $cashControl['separate'] && in_array($cashState, ['review', 'protected', 'sales_only'], true);
    $setupOnly = $cashState === 'setup' && ! $accounting['ok'] && ! $accounting['orders'];
    $cashLabel = match ($cashState) {
        'protected' => 'Funds verified',
        'sales_only' => 'Payouts paused',
        'stale' => 'Check overdue',
        'review' => ($cashControl['waiting_for_reserve'] ?? false) ? 'Refund deposit pending' : 'Review required',
        default => 'Setup needed',
    };
@endphp
<section class="mm-funds" aria-labelledby="mm-funds-title">
    <div class="mm-funds-head">
        <div>
            <h1 id="mm-funds-title">Marketplace funds</h1>
            <span>{{ $accounting['live'] ? 'Live' : 'Sandbox' }}</span>
            @if($accounting['ok']){{ number_format($accounting['orders']) }} {{ Str::plural('order', $accounting['orders']) }} · @endif All time · USD
        </div>
        @if($accounting['ok'] && $accounting['orders'])
            <a class="button" href="{{ route('marketplace.operator.accounting.csv') }}">Export orders CSV</a>
        @endif
    </div>
    @if(!$accounting['ok'])
        <div class="mm-funds-status is-warning">
            <strong>{{ $setupOnly ? 'Setup needed' : 'Totals and export paused' }}</strong>
            @if($reviewOrders->isNotEmpty())
                <p>{{ $reviewOrders->count() }} {{ Str::plural('order', $reviewOrders->count()) }} to review · {{ $reviewOrders->take(5)->pluck('number')->implode(', ') }}{{ $reviewOrders->count() > 5 ? '…' : '' }}</p>
            @endif
            @foreach(array_slice($accounting['issues'], 0, 3) as $issue)
                <p>{{ $issue }}</p>
            @endforeach
            @if(!$setupOnly)
                <a href="{{ route('marketplace.operator.index', [
                    'tab' => 'orders', 'include_test' => $accounting['live'] ? null : 1,
                    'from' => $reviewDay, 'to' => $reviewDay,
                    'detail' => $reviewDay ? 'order-'.$reviewOrders->first()['order_id'] : null,
                ]) }}">{{ $reviewDay ? 'Review '.$reviewOrders->first()['number'] : 'Review orders' }}</a>
            @endif
        </div>
    @elseif($accounting['orders'])
        <dl class="mm-funds-amounts">
            @foreach(['net' => 'Net collected', 'maker' => 'Maker earnings', 'tax' => 'Sales tax', 'platform' => 'Marketplace share'] as $field => $label)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd>{{ $money($totals[$field.'_cents']) }}</dd>
                    @if($field === 'net')<small>After refunds</small>@endif
                    @if($field === 'platform')<small>Before Stripe costs</small>@endif
                </div>
            @endforeach
        </dl>
        <div class="mm-funds-stages">
            <h2>Maker payouts</h2>
            <dl class="mm-funds-amounts">
                @foreach(['pending' => 'On hold', 'eligible' => 'Eligible', 'transferred' => 'In transit', 'deposited' => 'Deposited'] as $field => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $money($totals[$field.'_cents']) }}</dd></div>
                @endforeach
            </dl>
            @if($totals['receivable_cents'] > 0)
                <p><strong>To recover from makers · {{ $money($totals['receivable_cents']) }}</strong> <a href="?tab=statements">Review statements</a></p>
            @endif
        </div>
    @else
        <p class="mm-funds-empty">Your first paid order will show the maker share, sales tax and marketplace fees here.</p>
    @endif
    @if($accounting['ok'])
        <div @class(['mm-funds-status', 'is-warning' => $cashState !== 'protected'])>
            <strong>{{ $cashLabel }}</strong>
            @if($cashControl['checked_at'])
                <time datetime="{{ $cashControl['checked_at'] }}">Last checked {{ \Illuminate\Support\Carbon::parse($cashControl['checked_at'])->timezone('America/New_York')->format('M j, g:i a T') }}</time>
            @endif
            <p>{{ $cashControl['message'] }}</p>
            @if($cashCurrent)
                <dl class="mm-funds-lines">
                    @foreach(['reserve' => 'Refund reserve available', 'refund_target' => 'Required refund reserve', 'refund_pending' => 'Refund deposit pending', 'shortfall' => 'Funding gap', 'stripe_fees' => 'Stripe processing fees'] as $key => $label)
                        @if(isset($cashControl[$key.'_cents']) && ($key !== 'refund_pending' || $cashControl[$key.'_cents'] > 0))
                            <div><dt>{{ $label }}</dt><dd>{{ $money($cashControl[$key.'_cents']) }}</dd></div>
                        @endif
                    @endforeach
                    @if($cashControl['stripe_fees_cents'] !== null && $accounting['orders'])
                        <div><dt>Share after processing</dt><dd>{{ $money($totals['platform_cents'] - $cashControl['stripe_fees_cents']) }}</dd></div>
                    @endif
                    @if(!empty($cashControl['waiting']))
                        <div><dt>Obligations pending at Stripe</dt><dd>{{ $money($cashControl['pending_cents']) }}</dd></div>
                    @endif
                </dl>
            @endif
        </div>
    @endif
    @if($accounting['ok'] && $accounting['orders'])
        <details>
            <summary>Order breakdown</summary>
            <dl class="mm-funds-lines">
                @foreach(['captured' => 'Payments captured', 'refunded' => 'Refunds issued', 'shipping' => 'Shipping collected', 'postage' => 'Label costs', 'organizer' => 'Organizer share', 'reversed' => 'Transfers reversed', 'protected' => 'Outstanding obligations'] as $key => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $money($totals[$key.'_cents']) }}</dd></div>
                @endforeach
            </dl>
            <p>Shipping can be part of maker earnings. Stripe processing fees exclude Connect and monthly costs.</p>
        </details>
    @endif
</section>
