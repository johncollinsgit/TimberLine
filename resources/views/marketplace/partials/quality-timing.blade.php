@foreach($timingOrder['lines'] as $line)
    @php
        $opening = isset($line['opening']) ? \Illuminate\Support\Carbon::parse($line['opening']) : null;
        $zone = $line['timezone'] ?? ($opening?->getOffset() ? $opening->getTimezone() : 'UTC');
        $ready = isset($line['ready']) ? \Illuminate\Support\Carbon::parse($line['ready'])->timezone($zone) : null;
    @endphp
    <section class="mq-timing-line">
        <h3>{{ $line['title'] }}</h3>
        <p>{{ match($line['state']) {
            'on_time' => 'Ready on time',
            'late' => 'Ready after market opening',
            'shipping' => 'Shipping timing is outside this preview',
            'store_pickup' => 'Shop pickup timing is outside this preview',
            'outside_market' => 'Market pickup timing unavailable',
            'changed_pickup' => 'Pickup arrangements changed',
            'missing_opening' => 'Market opening time unavailable',
            'missing_ready' => 'First ready time unavailable',
            'ready_after_fulfillment' => 'Ready time recorded after fulfillment',
        } }}</p>
        @if($opening || $ready)
            <dl>
                @if($opening)<div><dt>Market opens</dt><dd>{{ $opening->timezone($zone)->format('M j, g:i A T') }}</dd></div>@endif
                @if($ready)<div><dt>First ready time</dt><dd>{{ $ready->format('M j, g:i A T') }}</dd></div>@endif
            </dl>
        @endif
    </section>
@endforeach
