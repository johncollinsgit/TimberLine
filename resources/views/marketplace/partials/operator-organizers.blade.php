<section class="panel" id="organizer-access">
    <h2>Organizer access</h2>
    <a class="text-link" href="{{ route('marketplace.operator.markets.date-requests') }}">Review event date proposals</a>
    <p>Verify each organizer’s connection to the event before granting access to its maker roster and pickup counts.</p>
    @php($mayConfirm = app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer(request()->user()))
    @if($mayConfirm)
        <a class="text-link" href="{{ route('marketplace.operator.tr.roster') }}">Manage TR makers</a>
        <details class="section-box"><summary>Market logos and colors</summary>
            <div class="inline-actions">
                @foreach(config('marketplace_venues', []) as $venueKey => $profile)
                    <a class="button compact secondary" href="{{ route('marketplace.operator.venues.design',$venueKey) }}">{{ $profile['name'] }}</a>
                @endforeach
            </div>
        </details>
    @endif
    @unless($mayConfirm)<p>Only the marketplace owner can confirm or revoke organizer access.</p>@endunless
    @forelse($organizerRequests as $claim)
        @php($scope = $claimScopes->get($claim->id)?->payload)
        @php($dateCount = count($scope['dates'] ?? []))
        <details class="section-box">
            <summary><strong>{{ $scope['name'] ?? $claim->market?->name ?? $claim->requested_name }}@if($dateCount) · {{ $dateCount }} posted dates @endif</strong> · {{ $claim->identity?->email }} · {{ $claim->status === 'requested' ? 'Awaiting review' : 'Approved' }}</summary>
            @if($claim->market)
                <p>{{ $claim->market->dateLabel() }} · {{ $claim->market->address }}</p>
                @if($claim->market->status === 'published')
                    <a class="text-link" href="{{ route('marketplace.public.markets.show', $claim->market->slug) }}" target="_blank" rel="noopener">View listing</a>
                @endif
                @if($claim->market->source?->external())
                    <a class="text-link" href="{{ $claim->market->source->source_url }}" target="_blank" rel="noopener noreferrer">Check the original announcement</a>
                @endif
            @endif
            @if($dateCount)
                <details><summary>Review all {{ $dateCount }} dates, including past events</summary>
                    <ul>@foreach($scope['dates'] as $date)<li>{{ $date }}</li>@endforeach</ul>
                    <p>Approval includes these events and their vendor records. New events and directory editing require separate approval.</p>
                </details>
            @endif
            @if($mayConfirm)
            @if($claim->context)<p class="preserve-lines">{{ $claim->context }}</p>@endif
            <form class="inline-actions" method="post" action="{{ route('marketplace.operator.markets.organizers', $claim->id) }}">@csrf
                @if($dateCount)<input type="hidden" name="series" value="{{ $claimScopes[$claim->id]->uuid }}">@endif
                @if($claim->status === 'requested')
                    @php($available = $claim->market_id
                        ? $claim->market && ! $claim->market->superseded_by_market_id && in_array($claim->market->status, ['draft', 'published'], true) && $claim->market->ends_at->gte(now())
                        : $claimDates->isNotEmpty())
                    @if(! $claim->market_id && $available)
                        <label>Event to assign<select name="market_id" required>
                            <option value="">Choose the event to approve</option>
                            @foreach($claimDates as $event)<option value="{{ $event->id }}">{{ $event->name }} · {{ $event->dateLabel() }} · {{ $event->address }}{{ $event->status === 'draft' ? ' (draft)' : '' }}</option>@endforeach
                        </select></label>
                    @endif
                    @if($available)
                        <button class="button compact" name="decision" value="approve">{{ $dateCount ? 'Approve market · '.$dateCount.' dates' : 'Grant organizer access' }}</button>
                    @else
                        <p>{{ $claim->market_id ? 'This date is no longer available for approval.' : 'Add an upcoming market date before assigning this request.' }}</p>
                    @endif
                    <button class="button compact secondary" name="decision" value="decline" formnovalidate>Decline request</button>
                @else
                    <button class="button compact secondary" name="decision" value="revoke">{{ $dateCount ? 'Revoke this market grant' : 'Revoke organizer access' }}</button>
                @endif
            </form>
            @endif
        </details>
    @empty
        <p>No organizer requests or active assignments.</p>
    @endforelse
    {{ $organizerRequests->links('marketplace.partials.pagination') }}
</section>
