@foreach($timingOrder['lines'] as $line)
    @php
        $opening = isset($line['opening']) ? \Illuminate\Support\Carbon::parse($line['opening']) : null;
        $zone = $line['timezone'] ?? ($opening?->getOffset() ? $opening->getTimezone() : 'UTC');
        $ready = isset($line['ready']) ? \Illuminate\Support\Carbon::parse($line['ready'])->timezone($zone) : null;
        $shipBy = isset($line['ship_by']) ? \Illuminate\Support\Carbon::parse($line['ship_by'])->timezone($zone) : null;
        $scan = isset($line['last_scan']) ? \Illuminate\Support\Carbon::parse($line['last_scan'])->timezone($zone) : null;
    @endphp
    <section class="mq-timing-line">
        <h3>{{ $line['title'] }}</h3>
        <p>{{ match($line['state']) {
            'on_time' => 'Ready on time',
            'late' => 'Ready after market opening',
            'shipping' => 'No shipping timing saved for this review',
            'shipping_on_time' => 'Carrier scans confirm it shipped on time',
            'shipping_late' => 'Carrier scanned a package after the estimated ship date',
            'missing_ship_estimate' => 'No estimated ship date saved at checkout',
            'missing_carrier_scan' => 'Waiting for a verified scan on every package',
            'store_pickup' => 'Shop pickup timing is outside this preview',
            'outside_market' => 'Market pickup timing unavailable',
            'changed_pickup' => 'Pickup arrangements changed',
            'missing_opening' => 'Market opening time unavailable',
            'missing_ready' => 'First ready time unavailable',
            'ready_after_fulfillment' => 'Ready time recorded after fulfillment',
        } }}</p>
        @if($opening || $ready || $shipBy || $scan)
            <dl>
                @if($opening)<div><dt>Market opens</dt><dd>{{ $opening->timezone($zone)->format('M j, g:i A T') }}</dd></div>@endif
                @if($ready)<div><dt>First ready time</dt><dd>{{ $ready->format('M j, g:i A T') }}</dd></div>@endif
                @if($shipBy)<div><dt>Estimated ship date</dt><dd>{{ $shipBy->format('D, M j T') }}</dd></div>@endif
                @if($scan)<div><dt>Last package scanned</dt><dd>{{ $scan->format('M j, g:i A T') }}</dd></div>@endif
            </dl>
        @endif
    </section>
@endforeach
