@php
    $billStart = $market->starts_at->timezone($market->timezone);
    $billEnd = $market->ends_at->timezone($market->timezone);
@endphp
<div class="event-bill event-bill-{{ $market->kind === 'show' ? 'show' : 'market' }}" aria-hidden="true">
    <div><span>{{ $billStart->format('M') }}</span><strong>{{ $billStart->format('j') }}</strong></div>
    <div>
        <strong>{{ $billStart->format('l') }}@if(! $billStart->isSameDay($billEnd)) – {{ $billEnd->format('l') }}@endif</strong>
        <span>@if($billStart->isSameDay($billEnd)){{ $billStart->format('g:i a') }} – {{ $billEnd->format('g:i a') }}@else{{ $market->dateLabel() }}@endif</span>
    </div>
</div>
