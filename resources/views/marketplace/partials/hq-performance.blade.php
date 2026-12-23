<section class="panes" aria-label="Business performance">
    <div class="box">
        <h2>Marketplace today</h2>
        <div class="row"><span>Independent makers registered</span><b>Unverified</b></div>
        <a class="row" href="{{ route('marketplace.operator.index', ['tab' => 'makers']) }}">
            <span>Approved shops with an active owner</span><b>{{ $participation['approved'] }} of {{ $participation['registered'] }}</b>
        </a>
        <a class="row" href="{{ route('marketplace.operator.index', ['tab' => 'listings']) }}">
            <span>Published direct listings</span><b>{{ $participation['published'] }}</b>
        </a>
        <a class="row" href="{{ route('marketplace.operator.launch') }}">
            <span>Products open to public checkout</span><b>{{ $participation['purchasable'] ?? 'Check availability' }}</b>
        </a>
        <a class="row" href="{{ route('marketplace.operator.index', ['tab' => 'markets']) }}#organizer-access">
            <span>Approved organizer accounts</span><b>{{ $participation['organizers'] }}</b>
        </a>
        <div class="row"><span>Current and upcoming market dates</span><b>{{ $participation['markets'] }}</b></div>
        <div class="row"><span>Applications for these dates</span><b>{{ $participation['applications'] }}</b></div>
        <div class="row"><span>Confirmed booths with a location</span><b>{{ $participation['booths'] }}</b></div>
        <p class="muted">Shop totals cover pending and approved profiles with active owners. Accounts can include staff or tests. Public checkout excludes invitation-only sales.</p>
    </div>
    <div class="box">
        <h2>Direct orders · {{ $days }} days</h2>
        <a class="row" href="{{ route('marketplace.operator.index', ['tab' => 'orders', 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">
            <span>Paid orders</span><b>{{ $earnings['orders'] }}</b>
        </a>
        <div class="row"><span>Fulfilled orders</span><b>{{ $earnings['fulfilled'] }}</b></div>
        <div class="row"><span>Gross merchandise sales</span><b>{{ $usd($earnings['merchandise']) }}</b></div>
        <div class="row"><span>Commission on fulfilled orders</span><b>{{ $earnings['commission'] === null ? 'Unverified' : $usd($earnings['commission']) }}</b></div>
        <div class="row"><span>Repeat customers</span><b>{{ $earnings['repeat'] }}</b></div>
        <div class="row"><span>Orders with refunds</span><b>{{ $earnings['refundedOrders'] }}</b></div>
        <div class="row"><span>Complaints</span><b>Unclassified</b></div>
        @if(config('marketplace.promo_video_packages'))
            <a class="row" href="{{ route('marketplace.public.advertising') }}#promo-video"><span>Paid promotional videos</span><b>Unverified</b></a>
        @else
            <div class="row"><span>Paid promotional videos</span><b>Offers paused</b></div>
        @endif
        <details>
            <summary>How to read these numbers</summary>
            <p class="muted">Live orders by order date, excluding financial holds. Gross sales precede discounts and refunds and exclude shipping and tax. Fulfillment requires every retained item to qualify. Commission uses the original fee split, excluding processing.</p>
            @if($earnings['missingFees'])
                <p class="muted">Check the fee split or partial refund for {{ $earnings['missingFees'] }} fulfilled {{ Str::plural('order', $earnings['missingFees']) }}.</p>
            @endif
            <p class="muted">Repeat customers have fulfilled orders placed on separate days in this period. We exclude guests, invited pilot accounts and purchases from their own shops.</p>
            <p class="muted">Review complaints in support and verify paid videos against invoices. Inquiries and referral estimates are excluded from income.</p>
        </details>
        @if(config('marketplace.checkout_provider') === 'everbranch')
            <p class="muted"><a href="{{ route('marketplace.operator.support') }}">Support inbox</a> · <a href="{{ route('marketplace.operator.referrals') }}">Carolina Barrel Co. referrals</a></p>
        @endif
    </div>
</section>
