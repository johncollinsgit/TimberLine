<div class="call-booth" id="your-booth" tabindex="-1">
    @include('marketplace.partials.maker-glyph', ['glyph' => 'pin'])
    <div>
        <strong>{{ \App\Services\Marketplace\EventBooths::label($participation->booth) }}</strong>
        <small>{{ $maker->name }}</small>
    </div>
</div>
@if(($basketPreview ?? false) && $market->pickup_location_id && $market->starts_at->isFuture())
    <div class="inline-actions">
        <a class="button compact" href="{{ route('marketplace.public.pickup.maker', ['makerId' => $maker->id, 'market' => $market->id]) }}#offers">Set up pickup</a>
    </div>
@endif
