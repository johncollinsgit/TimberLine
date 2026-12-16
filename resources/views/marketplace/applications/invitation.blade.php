@if(($market ?? null) instanceof \App\Models\Marketplace\Market && $market->exists && $market->starts_at?->isFuture() && $market->status === 'published' && ! $market->superseded_by_market_id)
    @php
        $invitation = ($callsLoaded ?? false) ? $marketCall :
            app(\App\Services\Marketplace\MarketApplications::class)->availableCalls(collect([$market->id]))->get($market->id);
    @endphp
    @if($invitation?->mode === 'hosted')
        <div class="inline-actions">
            @if($invitation->accepting($market))
                <a class="button compact" href="{{ route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $applyingShop->id ?? null]) }}">Apply as a maker</a>
                @if($invitation->closes_at)<small>Apply by {{ $invitation->closes_at->timezone($market->timezone)->format('M j, g:i a T') }}</small>@endif
            @else
                <small>Applications closed</small>
                <a class="text-link" href="{{ route('marketplace.public.applications.apply', $market->id) }}">Check an application</a>
            @endif
        </div>
    @elseif($invitation?->mode === 'external' && ($externalUrl = \App\Services\Marketplace\MarketApplicationLinks::externalUrl($invitation)))
        <a class="button compact secondary" href="{{ $externalUrl }}" rel="nofollow noopener noreferrer" target="_blank">Apply on {{ parse_url($externalUrl, PHP_URL_HOST) }}</a>
    @elseif($invitation?->mode === 'invite')
        <small>Maker spaces are by invitation.</small>
    @endif
@endif
