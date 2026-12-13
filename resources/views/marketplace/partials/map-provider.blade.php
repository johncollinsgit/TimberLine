@if(config('marketplace.google_maps.key'))
    data-google-maps="{{ config('marketplace.google_maps.key') }}" data-map-id="{{ config('marketplace.google_maps.map_id') }}"
    @if(config('marketplace.google_maps.places')) data-places-enabled @endif
@endif
