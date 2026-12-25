@foreach(['booth_policy' => 'Booth cancellation', 'setup' => 'Setup'] as $termKey => $termTitle)
    @if(filled($terms[$termKey] ?? null))
        <p class="call-note"><strong>{{ $termTitle }}</strong><br>{!! nl2br(e($terms[$termKey])) !!}</p>
    @endif
@endforeach
