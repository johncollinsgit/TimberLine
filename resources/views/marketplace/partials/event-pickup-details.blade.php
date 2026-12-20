@if($market->pickup_location_id)
    @php($eventCutoff = app(\App\Services\Marketplace\EventPickupOffers::class)->cutoff($market)->timezone($market->timezone))
    <p><strong>Start checkout by</strong> · <time datetime="{{ $eventCutoff->toIso8601String() }}">{{ $eventCutoff->format('M j, Y · g:i a T') }}</time>. Makers may close earlier.</p>
    @php($collectionInstructions = $market->pickup_instructions ?: $market->pickupLocation?->instructions)
    @if(filled($collectionInstructions))<p class="preserve-lines"><strong>Collection instructions</strong><br>{{ $collectionInstructions }}</p>
    @else<p>Check your maker’s pickup agreement for collection instructions.</p>@endif
@endif
