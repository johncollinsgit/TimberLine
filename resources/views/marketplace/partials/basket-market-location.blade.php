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
            <div data-event-full>
                <div class="mb-pin-tools">
                    <button type="button" data-map-step="1" aria-label="Zoom in">+</button>
                    <button type="button" data-map-step="-1" aria-label="Zoom out">−</button>
                    <button type="button" data-map-center aria-label="Center on market" title="Center on market">
                        <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>
            <div class="mb-dialog-directions">
                @if($address !== '')<p>{{ $address }}</p>@endif
                <div class="mb-map-actions">
                    <a data-google-place href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($lat.','.$lng) }}"
                       target="_blank" rel="noopener noreferrer" aria-label="Open in Google Maps">Google Maps</a>
                    <a data-event-directions href="{{ $directions }}">Get directions</a>
                </div>
            </div>
        </dialog>
    </div>
@else
    <p class="mb-location-notice">{{ $address === '' ? 'Location to be announced.' : 'No pin yet. Directions use the listed address.' }}</p>
@endif
@if($destination !== '' && (($showDirections ?? true) || $address === ''))
    <a class="button mb-event-directions" href="{{ $directions }}">Get directions</a>
@endif
