@php
    $start = $market->starts_at->copy()->timezone($market->timezone);
    $end = $market->ends_at->copy()->timezone($market->timezone);
    $clock = fn ($time) => $time->format($time->minute ? 'g:i a' : 'g a');
    $details = route('marketplace.public.markets.show', $market->slug);
    $status = $participation?->status;
    $canResumeDraft = $application === 'draft' && !$cancelled && !$vendor
        && !in_array($status, ['invited', 'applied', 'approved'], true) && $call?->accepting($market);
    $badge = match (true) {
        $cancelled => 'Cancelled',
        $vendor !== null => $vendor->rosterStatus(),
        $status === 'invited' => 'Invited',
        $status === 'approved' => 'Confirmed',
        filled($application) => \App\Models\Marketplace\MakerApplication::STATES[$application],
        filled($status) => ucfirst($status),
        $planned => 'Saved privately',
        default => null,
    };
@endphp
<article class="me-card" data-event-card id="market-{{ $market->id }}" aria-labelledby="event-name-{{ $market->id }}"
    data-query="{{ $market->name }} {{ $market->address }} {{ $start->format('l F j Y') }} {{ $end->format('l F j Y') }}"
    data-start="{{ $start->toDateString() }}" data-end="{{ $end->toDateString() }}"
    data-date="{{ $start->format('D, M j, Y') }} · {{ $clock($start) }}" @if($series) data-series="{{ $series }}" @endif @if($mine || $planned) data-mine @endif>
    <a class="me-link" href="{{ $details }}" aria-label="{{ $market->name }} · {{ $market->dateLabel() }} · View event">
        <div class="me-image">
            <img src="{{ $cover['src'] }}" alt="{{ $cover['alt'] ?? '' }}" width="680" height="425"
                loading="{{ $loop->index < 2 ? 'eager' : 'lazy' }}" decoding="async" referrerpolicy="no-referrer">
            <time datetime="{{ $start->toIso8601String() }}"><span>{{ $start->format('M') }}</span>{{ $start->day }}</time>
            @if($badge)<span class="me-state @if($cancelled) is-cancelled @elseif($status === 'invited') is-invited @endif">{{ $badge }}</span>@endif
        </div>
        <div class="me-info">
            <h2 id="event-name-{{ $market->id }}">{{ $market->name }}</h2>
            <span class="me-meta">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 6.5V12l3.5 2"/></svg>
                <span>{{ $start->format('D, M j, Y') }} · {{ $clock($start) }} – {{ $start->isSameDay($end) ? '' : $end->format($start->year === $end->year ? 'M j, ' : 'M j, Y, ') }}{{ $clock($end) }} {{ $end->format('T') }}</span>
            </span>
            <span class="me-meta">@include('marketplace.partials.maker-glyph', ['glyph'=>'pin']) <span>{{ $market->address }}</span></span>
            @if(filled($participation?->booth))<strong class="me-booth">Your booth: {{ $participation->booth }}</strong>@endif
        </div>
    </a>
    <div class="me-actions">
        @if($status === 'approved' && $maker->status === 'approved' && $market->pickup_location_id && !$cancelled && $start->isFuture())
            <a class="button" href="{{ route('marketplace.public.pickup.maker', ['makerId' => $maker->id, 'market' => $market->id]) }}#offers">Set up pickup</a>
        @endif
        @if(!$cancelled && $vendor)
            <a class="button" href="{{ $vendor->privateUrl() }}">Booth offer &amp; forms · {{ $vendor->rosterStatus() }}</a>
        @endif
        @if(!$cancelled && (($status === 'invited' && !$vendor) || in_array($status, ['applied','approved'], true)))
            <form method="post" action="/maker/{{ $maker->id }}/markets">
                @csrf
                <input type="hidden" name="market_id" value="{{ $market->id }}">
                @if($status === 'invited')
                    @if($maker->status === 'approved')
                        <button class="button" name="action" value="accept">Accept invitation</button>
                    @else
                        <p>Your shop needs approval before you can accept.</p>
                    @endif
                    <button class="button secondary" name="action" value="decline">Decline invitation</button>
                @else
                    @if($status === 'approved')<small>Withdrawing sends outstanding pickups to the team for review.</small>@endif
                    <button class="button secondary" name="action" value="withdraw">Withdraw participation</button>
                @endif
            </form>
        @endif
        @if($canResumeDraft)
            <a class="button compact" data-hosted-application href="{{ route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $maker->id]) }}">Continue draft</a>
        @elseif($application)
            <a class="text-link" href="{{ route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $maker->id]) }}">
                View application · {{ \App\Models\Marketplace\MakerApplication::STATES[$application] }}
            </a>
        @elseif($guide ?? null)
            <div class="me-apply-details">
                <strong>{{ $guide['title'] }}</strong>
                <span>{{ $guide['note'] }}</span>
                @if($guide['cost'])<span>{{ $guide['cost'] }}</span>@endif
            </div>
            <a class="button compact secondary" href="{{ $guide['url'] }}" rel="nofollow noopener noreferrer" target="_blank">{{ $guide['label'] }}</a>
        @elseif(!$mine && !$cancelled)
            @include('marketplace.applications.invitation', ['marketCall' => $call, 'applyingShop' => $maker, 'callsLoaded' => true, 'finderCard' => true])
        @endif
        @if(config('marketplace.applications') && ($plusActive ?? false) && ($plusOwner ?? false)
            && !$mine && !$cancelled && !$application && !$vendor && !in_array($status, ['applied','approved','invited'], true)
            && $start->isFuture() && !($guide['closed'] ?? false) && (!empty($guide) || $call?->mode === 'external'))
            <a class="button compact" href="{{ route('marketplace.public.assistant.index',['id'=>$maker->id,'market'=>$market->id]) }}">Prepare application</a>
        @endif
        @if(!$application && ($cancelled || (!$mine && (!$call || in_array($call->mode, ['listing','invite'], true) || !$start->isFuture()))))
            <div class="me-open">
                <a class="me-details" href="{{ $details }}" aria-label="View details for {{ $market->name }}">View event</a>
            </div>
        @endif
    </div>
    @if(isset($noteDates[$market->id]) && !$cancelled)
        <div class="mn-event">@include('marketplace.plus.notes-link', ['unlocked'=>$plusActive, 'noteEvent'=>$market])</div>
    @endif
    @if($market->pickup_location_id && !$cancelled)
        <details class="me-pickup">
            <summary>Pickup details</summary>
            @include('marketplace.partials.event-pickup-details')
        </details>
    @endif
</article>
