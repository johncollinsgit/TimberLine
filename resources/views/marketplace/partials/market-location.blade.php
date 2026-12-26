@php
    $proposalPin = isset($proposal) ? $proposal->payload : [];
    $pin = $event?->exists && ! $event->isDirty('address') ? $event->source : null;
    $latitude = $proposalPin['latitude'] ?? $pin?->latitude;
    $longitude = $proposalPin['longitude'] ?? $pin?->longitude;
    $optionalPin = $optionalPin ?? false;
@endphp
<div class="market-location-editor full" data-location-editor @include('marketplace.partials.map-provider')>
    <label>Venue and public address
        <input name="address" maxlength="{{ ($staff ?? false) ? 3000 : 1000 }}" required autocomplete="off"
            value="{{ ($staff ?? false) ? $event?->address : old('address', $event?->address) }}">
    </label>
    @if($optionalPin)
        <details data-optional-pin @if(old('latitude') !== null || old('longitude') !== null || $errors->hasAny(['latitude', 'longitude'])) open @endif>
            <summary>Mark the entrance on a map (optional)</summary>
    @endif
    <div class="inline-actions">
        <button type="button" class="button compact secondary" data-find-address hidden>Pin address</button>
        <button type="button" class="text-button" data-start-places hidden>Find a place</button>
        <button type="button" class="text-button" data-find-position hidden>Use my location</button>
    </div>
    <div data-place-search hidden></div>
    <div class="venue-pin-map" data-venue-map hidden aria-label="Market entrance"></div>
    <p class="fine-print" role="status" data-pin-status>Use the public entrance. You can also enter coordinates below.</p>
    @unless($optionalPin)
        <details>
            <summary>Map coordinates</summary>
    @endunless
        <div class="form-grid">
            <label>Latitude<input name="latitude" type="number" step="any" min="-85" max="85" value="{{ ($staff ?? false) ? $latitude : old('latitude', $latitude) }}"></label>
            <label>Longitude<input name="longitude" type="number" step="any" min="-180" max="180" value="{{ ($staff ?? false) ? $longitude : old('longitude', $longitude) }}"></label>
        </div>
    </details>
</div>
