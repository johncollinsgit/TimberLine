<section class="rate-winners" aria-labelledby="rate-winners-title">
    <h3 id="rate-winners-title" tabindex="-1">{{ $recordedRates ? 'Lowest recorded prices by service' : 'Lowest quotes by service' }}</h3>
    @if($rateGroups)
        <p class="winner-context">{{ $recordedRates ? trim('Recorded '.$recordedDate) : 'USD including entered fees' }} · {{ $rateBoard['parcel']['length'] }} × {{ $rateBoard['parcel']['width'] }} × {{ $rateBoard['parcel']['height'] }} in · {{ $rateBoard['parcel']['weight_lb'] }} lb</p>
        @foreach(['primary' => array_slice($rateGroups, 0, 3), 'extra' => array_slice($rateGroups, 3)] as $part => $displayGroups)
            @if($part === 'extra')
                <details class="more-winners" @if(!$displayGroups) hidden @endif>
                    <summary><span data-extra-count>{{ count($displayGroups) }} more {{ count($displayGroups) === 1 ? 'service' : 'services' }}</span></summary>
            @endif
            <ul class="winner-list" data-winner-list="{{ $part }}" aria-label="{{ $part === 'primary' ? 'Lowest quoted price for each service' : 'Additional service winners' }}">
                @foreach($displayGroups as $group)
                    @php
                        $winnerNames = collect($group['winner_providers'])->map(fn ($key) => $rateProviders[$key] ?? $key)->values();
                        $sourceText = $winnerNames->join(', ', ' and ').($winnerNames->count() > 1 ? ' · Tied' : ($group['provider_count'] === 1 ? ' · Only source' : ''));
                    @endphp
                    <li data-winning-group="{{ $group['key'] }}">
                        <span class="winner-service">{{ $group['label'] }}</span>
                        <strong class="winner-price">{{ '$'.number_format($group['min_total_cents'] / 100, 2) }}</strong>
                        <span class="winner-source">{{ $sourceText }}</span>
                    </li>
                @endforeach
            </ul>
            @if($part === 'extra')</details>@endif
        @endforeach
        @if(!$recordedRates && collect($rateBoard['rows'] ?? [])->contains(fn ($quote) => in_array($quote['provider'], ['shopify', 'pirate_ship'], true)))
            <p class="winner-context">Staff enter Shopify and Pirate Ship estimates.</p>
        @endif
        @if(($rateBoard['sources']['easypost'] ?? '') === 'partial')
            <p class="winner-context">EasyPost returned a partial service list.</p>
        @endif
    @endif
    <p class="winner-empty" @if($rateGroups) hidden @endif>{{ $recordedRates ? 'No estimates were recorded for this parcel.' : 'Enter a provider estimate or request current rates for this parcel.' }}</p>
    @if(($rateBoard['easy_scope'] ?? null) === 'platform')
        <p class="winner-context">{{ $rateBoard['easy_account_label'] ?? 'Evergrove' }} EasyPost rates are comparison estimates. Confirm the merchant’s price before buying postage.</p>
    @endif
    <a class="text-btn" data-open-comparison href="#postage">{{ $rateGroups ? 'View sources and quote details' : 'Compare postage' }} <span aria-hidden="true">↓</span></a>
</section>
