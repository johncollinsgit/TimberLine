<p>Maker agreement v{{ $terms['version'] }} · Rate {{ $terms['rate_version'] }}</p>
@if(!($preview ?? false))
    <p>{{ $terms['operator'] }}</p>
    <p>At acceptance · {{ $terms['scope'] }} · {{ $terms['fee'] }} {{ $terms['processing'] }}</p>
@endif
<p class="preserve-lines">{{ $terms['terms'] }}</p>
@foreach($terms['clauses'] as $label => $text)
    @if(!($preview ?? false) || $label !== 'Payouts')
        <p><strong>{{ $label }}.</strong> {{ $text }}</p>
    @endif
@endforeach
@if(!($preview ?? false))
    <p>{{ $terms['consent'] }}</p>
@endif
