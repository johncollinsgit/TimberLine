<section class="panel" id="organizer-access">
    <h2>Organizer access</h2>
    <a class="text-link" href="{{ route('marketplace.operator.markets.date-requests') }}">Review event date proposals</a>
    <p>Verify each organizer’s connection to the event before granting access to its maker roster and pickup counts.</p>
    @php($mayConfirm = app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer(request()->user()))
    @unless($mayConfirm)<p>Only the marketplace owner can confirm or revoke organizer access.</p>@endunless
    @forelse($organizerRequests as $claim)
        <details class="section-box">
            <summary><strong>{{ $claim->market?->name ?? $claim->requested_name }}</strong> · {{ $claim->identity?->email }} · {{ $claim->status === 'requested' ? 'Awaiting review' : 'Approved' }}</summary>
            @if($claim->market)
                <p>{{ $claim->market->dateLabel() }} · {{ $claim->market->address }}</p>
                @if($claim->market->status === 'published')
                    <a class="text-link" href="{{ route('marketplace.public.markets.show', $claim->market->slug) }}" target="_blank" rel="noopener">View listing</a>
                @endif
                @if($claim->market->source?->source_url)
                    <a class="text-link" href="{{ $claim->market->source->source_url }}" target="_blank" rel="noopener noreferrer">Check the original announcement</a>
                @endif
            @endif
            @if($mayConfirm)
            @if($claim->context)<p class="preserve-lines">{{ $claim->context }}</p>@endif
            <form class="inline-actions" method="post" action="{{ route('marketplace.operator.markets.organizers', $claim->id) }}">@csrf
                @if($claim->status === 'requested')
                    @unless($claim->market_id)
                        <label>Event to assign<select name="market_id">
                            <option value="">Choose the event to approve</option>
                            @foreach($markets as $event)<option value="{{ $event->id }}">{{ $event->name }} · {{ $event->starts_at->timezone($event->timezone)->format('M j, Y') }}</option>@endforeach
                        </select></label>
                    @endunless
                    <button class="button compact" name="decision" value="approve">Grant organizer access</button>
                    <button class="button compact secondary" name="decision" value="decline">Decline request</button>
                @else
                    <button class="button compact secondary" name="decision" value="revoke">Revoke organizer access</button>
                @endif
            </form>
            @endif
        </details>
    @empty
        <p>No organizer requests or active assignments.</p>
    @endforelse
    {{ $organizerRequests->links('marketplace.partials.pagination') }}
</section>
