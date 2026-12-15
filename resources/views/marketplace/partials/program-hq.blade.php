@php
    $programs = app(\App\Services\Marketplace\MarketProgramHq::class)->snapshot();
    $programMoney = \App\Services\Marketplace\MarketCloseout::money(...);
@endphp
<section class="box" id="market-programs" style="grid-column:1/-1">
    <div class="heading-row">
        <div><span class="eyebrow">Current balances · Lifetime activity</span><h2>Market programs</h2></div>
        @if(app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer(auth()->user()))
            <a class="text-link" href="{{ route('marketplace.operator.programs') }}">Review Pay event links ({{ $programs['connections'] }})</a>
        @endif
    </div>
    <div class="facts">
        <span><b>{{ $programMoney($programs['volume']) }}</b>Booth payments to organizers</span>
        <span><b>{{ $programMoney($programs['outstanding']) }}</b>Active booth balances</span>
        <span><b>{{ $programMoney($programs['pilot_estimate']) }}</b>Estimated platform pilot fees</span>
    </div>
    <p class="muted">Booth payments include organizer records after refunds. Platform pilot collections are not recorded. The estimate uses {{ $programs['paid_booths'] }} fully paid, confirmed booths across {{ $programs['enrollments'] }} enrolled dates, with discounts and caps applied.</p>
    @if($programs['pilot_vendor_credits'] || $programs['pilot_organizer_credits'])
        <div class="row"><span>Estimated cap credits</span><b>{{ $programMoney($programs['pilot_vendor_credits']) }} vendors · {{ $programMoney($programs['pilot_organizer_credits']) }} organizers</b></div>
    @endif
    @if($programs['pilot_review'])
        <div class="row"><span>Booking totals changed after closeout</span><b>{{ $programs['pilot_review'] }} to review</b></div>
    @endif
    <div class="row"><span>Unsettled booth invoices · {{ $programs['invoice_review'] }} need review</span><b>{{ $programs['open_invoices'] }}</b></div>
    <div class="row"><span>Past-due booth holds</span><b>{{ $programs['overdue'] }}</b></div>
    <div class="row"><span>Vendor reimbursements still owed</span><b>{{ $programMoney($programs['reimbursements']) }}</b></div>
    <div class="row"><span>Organizer counts to check · {{ $programs['snap_checks'] }} SNAP differences</span><b>{{ $programs['checks'] }}</b></div>
    <div class="row"><span>SNAP activity without a terminal comparison</span><b>{{ $programs['unreported'] }}</b></div>
    <div class="row"><span>Active passport stamps</span><b>{{ $programs['stamps'] }}</b></div>
    <div class="row"><span>Perks redeemed / claimed</span><b>{{ $programs['redeemed'] }} / {{ $programs['claims'] }}</b></div>
    @if($programs['claims'] && app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer(auth()->user()))
        <a class="text-link" href="{{ route('marketplace.operator.programs', ['perks'=>1]) }}">Review funded perks</a>
    @endif
    @if($programs['organizers'])
        <details>
            <summary>Review by organizer</summary>
            <p class="muted">Each count appears under the organizer who last saved it. Reimbursements use the latest closeout for each event. Private maker drawers are excluded.</p>
            @foreach($programs['organizers'] as $organizerId => $desk)
                <div class="row">
                    <span><strong>{{ $organizerId ? 'Organizer #'.$organizerId : 'Unassigned desk' }}</strong> · {{ $desk['days'] }} days<br>
                    {{ $desk['cash'] }} cash differences · {{ $desk['snap'] }} SNAP differences · {{ $desk['unreported'] }} not compared</span>
                    <b>{{ $programMoney($desk['due']) }} due</b>
                </div>
            @endforeach
        </details>
    @endif
</section>
