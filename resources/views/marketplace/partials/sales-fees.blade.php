<section data-mm-pane id="booth-fees" class="ms-directory ms-fees">
    @php
        $booked = $fees->filter(fn($fee) => $fee->accepted_at || $fee->status === 'confirmed');
        $formsDue = fn($fee) => array_diff_key($fee->outstanding(), ['balance'=>true]);
        $confirmed = $fees->where('status','confirmed')->count() + $dates->where('makers.0.pivot.status','approved')->count();
        $due = $booked->sum(fn($fee) => $fee->balanceCents());
        $missing = $booked->sum(fn($fee) => count($formsDue($fee)));
    @endphp
    <div class="ms-title">
        <h1>Maker desk</h1>
        <nav class="ms-actions" aria-label="Market tools">
            <a class="ms-link" href="{{ route('marketplace.public.account.notifications') }}">Reminders</a>
            @if($maker->status === 'approved')
                <a class="ms-link" href="{{ route('marketplace.public.booth',$maker->id) }}">Booth QR</a>
                <a class="ms-link" href="{{ route('marketplace.public.maker.closeout',$maker->id) }}">Closeout</a>
            @endif
            <a class="ms-link" href="?tab=earnings">Earnings &amp; statements</a>
            <a class="ms-action" href="?tab=markets">Market dates</a>
            @if($canPlanMarkets)<a class="ms-action ms-primary" href="{{ route('marketplace.public.maker.market-plan',$maker->id) }}">Plan dates</a>@endif
        </nav>
    </div>
    <div class="ms-balances" aria-label="Upcoming market summary">
        <span><strong>{{ $confirmed }}</strong> confirmed {{ Str::plural('market',$confirmed) }}</span>
        <span><strong>{{ '$'.number_format($booked->sum('paid_cents')/100,2) }}</strong> paid</span>
        <span><strong>{{ '$'.number_format($due/100,2) }}</strong> outstanding</span>
        <span><strong>{{ $missing }}</strong> missing {{ Str::plural('form',$missing) }}</span>
    </div>
    <div class="ms-desk-heading"><h2>Booth fees &amp; spaces</h2><span>Totals exclude unaccepted offers.</span></div>
    <div class="ms-sheet">
        @include('marketplace.partials.sales-toolbar', [
            'label'=>'booth fees', 'views'=>['due'=>'Balance due', 'settled'=>'Paid or waived', 'invited'=>'Invitations','forms'=>'Forms due', 'unpriced'=>'No fee set'],
            'sorts'=>['date-asc'=>'Market date', 'due-asc'=>'Due date', 'amount-desc'=>'Highest balance', 'name-asc'=>'Market A–Z'],
            'columns'=>['Market / booth', 'Status', 'Due date', 'Balance'],
        ])
        <div class="dashboard-list">
            @foreach($fees as $fee)
                @php
                    $invited = $fee->status === 'invited' && !$fee->accepted_at;
                    $state = $invited ? 'invited' : (is_null($fee->fee_cents) ? 'unpriced' : ($fee->balanceCents() ? 'due' : 'settled'));
                @endphp
                <details class="mm-record" data-mm-row data-mm-status="{{ $state }}" @if(!$invited && $formsDue($fee)) data-ms-flag="forms" @endif data-mm-detail="fee-{{ $fee->id }}"
                    data-ms-date="{{ $fee->market->starts_at->timestamp }}" data-ms-due="{{ $fee->due_on?->timestamp ?? 9999999999 }}" data-ms-amount="{{ $fee->balanceCents() }}">
                    <summary>
                        <span class="ms-item">
                            @include('marketplace.partials.sales-image', ['photo'=>app(\App\Services\Marketplace\MarketCovers::class)->display($fee->market, 'card')['src'], 'fallback'=>'markets'])
                            <span><strong data-ms-name>{{ $fee->market->name }}</strong>
                            <small>{{ $fee->market->starts_at->timezone($fee->market->timezone)->format('M j, Y') }} · {{ $fee->booth ? 'Booth '.$fee->booth : 'Booth pending' }}</small>
                        </span></span>
                        <span><span class="ms-pill">{{ $invited ? 'Invited' : $fee->paymentStatus() }}</span></span>
                        <span>{{ $fee->due_on?->format('M j, Y') ?? '—' }}</span>
                        <span class="ms-money">{{ is_null($fee->fee_cents) ? '—' : ($invited ? 'Offer ' : '').'$'.number_format($fee->balanceCents()/100,2) }}</span>
                    </summary>
                    <div class="mm-record-body ms-booking">
                        <div class="ms-booking-place">
                            <span class="ms-pill">{{ $fee->rosterStatus() }}</span>
                            <h3>{{ $fee->booth ? 'Booth '.$fee->booth : 'Space pending' }}</h3>
                            <strong>{{ $fee->market->name }}</strong>
                            <p>{{ $fee->market->dateLabel() }}<br>{{ $fee->market->address }}</p>
                        </div>
                        @if($fee->fee_cents !== null)
                            <dl>
                                <div><dt>Booth fee</dt><dd>{{ '$'.number_format($fee->fee_cents/100,2) }}</dd></div>
                                <div><dt>Paid</dt><dd>{{ '$'.number_format($fee->paid_cents/100,2) }}</dd></div>
                                <div><dt>{{ $invited ? 'If accepted' : 'Balance' }}</dt><dd>{{ '$'.number_format($fee->balanceCents()/100,2) }}</dd></div>
                            </dl>
                        @else
                            <p>The organizer has not set a fee.</p>
                        @endif
                        @if($fee->due_on && $fee->balanceCents())<p>{{ $invited ? 'Proposed due date' : 'Payment due' }} · {{ $fee->due_on->format('M j, Y') }}</p>@endif
                        @if($fee->hold_until)<p>Hold deadline · {{ $fee->hold_until->timezone($fee->market->timezone)->format('M j, g:i A T') }}</p>@endif
                        @if($formsDue($fee))
                            <p><strong>Paperwork</strong> · {{ implode(' · ', $formsDue($fee)) }}</p>
                        @endif
                        <div class="ms-title">
                            <a href="{{ $fee->privateUrl() }}" class="ms-action ms-primary">{{ $invited ? 'Review booth invitation' : ($fee->balanceCents() ? 'Payment & paperwork' : 'Booth details & forms') }}</a>
                            @if($fee->status === 'confirmed')
                                <a class="ms-link" href="{{ route('marketplace.public.organizer.messages',['marketId'=>$fee->market_id,'channel'=>'shop_'.$fee->id]) }}">Message organizer</a>
                            @endif
                        </div>
                        <div class="ms-actions">
                            <a class="ms-link" href="{{ route('marketplace.public.markets.show',$fee->market->slug) }}">View market</a>
                            @if($fee->status === 'confirmed')
                                <a class="ms-link" href="?tab=pickups&amp;pack={{ $fee->market_id }}">Pack pickups</a>
                                <a class="ms-link" href="{{ route('marketplace.public.organizer.messages',['marketId'=>$fee->market_id,'channel'=>'vendors']) }}">Vendor messages</a>
                            @endif
                        </div>
                    </div>
                </details>
            @endforeach
            @foreach($dates as $date)
                @php
                    $place = $date->makers->first()->pivot;
                    $invited = $place->status === 'invited';
                @endphp
                <details class="mm-record" data-mm-row data-mm-status="{{ $invited ? 'invited' : 'unpriced' }}" data-mm-detail="date-{{ $date->id }}"
                    data-ms-date="{{ $date->starts_at->timestamp }}" data-ms-due="9999999999">
                    <summary>
                        <span class="ms-item">
                            @include('marketplace.partials.sales-image',['photo'=>app(\App\Services\Marketplace\MarketCovers::class)->display($date, 'card')['src'], 'fallback'=>'markets'])
                            <span><strong data-ms-name>{{ $date->name }}</strong><small>{{ $date->starts_at->timezone($date->timezone)->format('M j, Y') }} · {{ $place->booth ? 'Booth '.$place->booth : 'Space pending' }}</small></span>
                        </span>
                        <span><span class="ms-pill">{{ $invited ? 'Invited' : 'Confirmed' }}</span></span><span>Fee not set</span><span>—</span>
                    </summary>
                    <div class="mm-record-body ms-booking">
                        <h3>{{ $place->booth ? 'Booth '.$place->booth : 'Space pending' }}</h3>
                        <p>{{ $date->name }} · {{ $date->dateLabel() }}<br>{{ $date->address }}</p>
                        <div class="ms-actions">
                            <a class="ms-link" href="?tab=markets#market-{{ $date->id }}">{{ $invited ? 'Review invitation' : 'Manage date' }}</a>
                            @unless($invited)<a class="ms-link" href="?tab=pickups&amp;pack={{ $date->id }}">Pack pickups</a>@endunless
                        </div>
                    </div>
                </details>
            @endforeach
            @if($fees->isEmpty() && $dates->isEmpty())
                <div class="ms-message"><strong>No active booth offers</strong><p>Organizers can link a booth offer to your approved shop for an upcoming market.</p></div>
            @endif
        </div>
        <footer><span data-mm-count role="status"></span>Based on the organizer’s records. Opening this list does not accept an offer or pay a fee.</footer>
    </div>
</section>
