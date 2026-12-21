<p>Maker agreement v{{ $terms['version'] }} · Rate {{ $terms['rate_version'] }}@isset($terms['sale_version']) · Sale terms v{{ $terms['sale_version'] }}@endisset</p>
@if(!($preview ?? false))
    <p>{{ $terms['operator'] }}</p>
    <p>At acceptance · {{ $terms['scope'] }} · {{ $terms['fee'] }} {{ $terms['processing'] }}</p>
@endif
<p class="preserve-lines">{{ $terms['terms'] }}</p>
@foreach($terms['clauses'] as $label => $text)
    @if(!($preview ?? false) || !in_array($label, ['Payouts', 'Marketplace sales'], true))
        <p><strong>{{ $label }}.</strong> {{ $text }}</p>
    @endif
@endforeach
@if(!($preview ?? false))
    <p>{{ $terms['consent'] }}</p>
@endif
