<section id="requests" class="organizer-requests" aria-labelledby="requests-title">
    <h2 id="requests-title">Your requests</h2>
    @if($claims->getCollection()->contains('status', 'requested') || $proposals->getCollection()->contains(fn ($proposal) => $proposal->status === 'requested' && empty($proposal->payload['market_id'])))
        <p>Once we approve your organizer access, you can open your dashboard here.</p>
    @endif
    @if($claims->total())
        <section class="panel" aria-labelledby="claim-history-title">
            <h3 id="claim-history-title">Organizer access</h3>
            <ul class="request-rows">
                @foreach($claims as $claim)
                    <li class="status-row">
                        <div class="heading-row">
                            <strong>{{ $claim->requested_name }}</strong>
                            <span @class(['request-state', 'is-approved' => $claim->status === 'approved'])>{{ match ($claim->status) { 'requested' => 'Awaiting review', 'matched' => 'Matched to existing event', default => ucfirst($claim->status) } }}</span>
                        </div>
                        @if($scope = $claimScopes->get($claim->id))<p>{{ count($scope->payload['dates']) }} posted dates</p>
                        @elseif($claim->market)<p>{{ $claim->market->dateLabel() }}</p>@endif
                        @if($claim->status === 'approved' && $claim->market)
                            <a class="button compact secondary" href="{{ route('marketplace.public.organizer.dashboard', ['date' => $claim->market->id, 'when' => $claim->market->ends_at->isPast() ? 'past' : null]) }}">Open market dashboard</a>
                        @endif
                    </li>
                @endforeach
            </ul>
            {{ $claims->links('marketplace.partials.pagination') }}
        </section>
    @endif
    @if($proposals->total())
        <section class="panel" aria-labelledby="proposal-history-title">
            <h3 id="proposal-history-title">Date proposals</h3>
            <ul class="request-rows">
                @foreach($proposals as $proposal)
                    <li class="status-row">
                        <div class="heading-row">
                            <strong>{{ $proposal->payload['name'] }}</strong>
                            <span class="request-state">{{ match ($proposal->status) { 'requested' => 'Awaiting review', 'applied' => 'Saved', default => 'Declined' } }}</span>
                        </div>
                        @php
                            $start = \Illuminate\Support\Carbon::parse($proposal->payload['starts_at'])->timezone($proposal->payload['timezone']);
                            $end = \Illuminate\Support\Carbon::parse($proposal->payload['ends_at'])->timezone($proposal->payload['timezone']);
                        @endphp
                        <p>{{ $start->format('M j, Y · g:i a') }} – {{ $end->format($start->isSameDay($end) ? 'g:i a T' : 'M j, Y · g:i a T') }} · {{ $proposal->payload['address'] }}</p>
                    </li>
                @endforeach
            </ul>
            {{ $proposals->links('marketplace.partials.pagination') }}
        </section>
    @endif
    @if(!$claims->total() && !$proposals->total())
        <div class="panel"><p>No requests yet.</p><a class="button secondary" href="{{ route('marketplace.public.organizer.setup', ['view' => 'claim']) }}">Find your market</a></div>
    @endif
</section>
