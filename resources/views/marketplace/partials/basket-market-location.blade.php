@php
    $lat = $market->source?->latitude;
    $lng = $market->source?->longitude;
    $hasPin = is_numeric($lat) && is_numeric($lng) && abs($lat) <= 85 && abs($lng) <= 180 && ((float) $lat || (float) $lng);
    $address = trim((string) $market->address);
    $destination = $address !== '' ? $address : ($hasPin ? $lat.','.$lng : '');
    $directions = 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($destination);
@endphp
@if($hasPin)
    @vite('resources/js/marketplace-map.js')
    <div class="mb-event-location" data-event-location data-lat="{{ $lat }}" data-lng="{{ $lng }}" @include('marketplace.partials.map-provider')>
        <div class="mb-event-frame" data-event-frame hidden aria-busy="true">
            <div data-event-canvas role="region" aria-label="Map of {{ $market->name }}"></div>
            <button type="button" class="mb-event-expand" data-event-expand aria-haspopup="dialog" hidden>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 9V4h5m6 0h5v5M4 15v5h5m6 0h5v-5"/>
                </svg>
                Larger map
            </button>
        </div>
        <p data-event-status role="status" hidden>Map unavailable. Use directions to find the market.</p>
        <dialog class="mb-event-dialog" aria-labelledby="mb-map-title">
            <div class="mb-dialog-heading">
                <h2 id="mb-map-title">{{ $market->name }}</h2>
                <form method="dialog"><button type="submit" autofocus>Close</button></form>
            </div>
            <div data-event-full></div>
            <div class="mb-dialog-directions">
                @if($address !== '')<p>{{ $address }}</p>@endif
                <a href="{{ $directions }}">Get directions</a>
            </div>
        </dialog>
    </div>
@else
    <p class="mb-location-notice">{{ $address === '' ? 'Location to be announced.' : 'No pin yet. Directions use the listed address.' }}</p>
@endif
@if($destination !== '' && (($showDirections ?? true) || $address === ''))
    <a class="button mb-event-directions" href="{{ $directions }}">Get directions</a>
@endif
