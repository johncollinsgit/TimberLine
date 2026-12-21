@php
    $guestCount = $shopperRsvps['count'];
    $guestLabel = $guestCount
        ? number_format($guestCount).' '.Str::plural('shopper', $guestCount).($past ? ' planned to come' : ' going')
        : ($past ? 'No shopper RSVPs' : 'No shopper RSVPs yet');
@endphp
@if($shopperRsvps['names']->isNotEmpty() || $shopperRsvps['previous'] || $shopperRsvps['next'])
    <details class="mb-shopper-rsvps" id="shopper-rsvps" @if(request()->has('shoppers')) open @endif>
        <summary>
            <strong>{{ $guestLabel }}</strong>
            <span class="button compact secondary">
                @if($basketPreview ?? false)
                    <span class="when-closed">View names</span><span class="when-open">Hide names</span>
                @else
                    Shared names
                @endif
            </span>
        </summary>
        @if($shopperRsvps['names']->isNotEmpty())
            <ul aria-label="Shoppers sharing their names for this date">
                @foreach($shopperRsvps['names'] as $guestName)
                    <li>{{ $guestName }}</li>
                @endforeach
            </ul>
            @if(!$shopperRsvps['previous'] && !$shopperRsvps['next'] && $guestCount > $shopperRsvps['names']->count())
                @php($privateCount = $guestCount - $shopperRsvps['names']->count())
                <p>{{ number_format($privateCount) }} private {{ Str::plural('name', $privateCount) }}</p>
            @endif
        @else
            <p>No shared names on this page.</p>
        @endif
        @if($shopperRsvps['previous'] || $shopperRsvps['next'])
            <nav class="inline-actions" aria-label="Shopper list pages">
                @if($shopperRsvps['previous'])<a class="button secondary compact" href="{{ $shopperRsvps['previous'] }}">Previous</a>@endif
                @if($shopperRsvps['next'])<a class="button compact" href="{{ $shopperRsvps['next'] }}">More names</a>@endif
            </nav>
        @endif
    </details>
@else
    <div class="mb-shopper-rsvps" id="shopper-rsvps">
        <strong>{{ $guestLabel }}</strong>
        @if($guestCount && !$past)<span>Names private</span>@endif
    </div>
@endif
