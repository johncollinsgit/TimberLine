<div class="day-strip">
    <div class="day-faces" aria-hidden="true">
        @foreach($lineup->take(3) as $vendor)
            <img src="{{ $vendor->avatarUrl() ?: $marketBrand::mark() }}" alt="">
        @endforeach
    </div>
    <div><strong>{{ $followCount ? $followCount.' '.Str::plural('maker',$followCount).' you follow' : 'Meet the makers' }}</strong>
        <small>{{ $lineup->count() }} {{ Str::plural('maker',$lineup->count()) }}@if($open) · {{ $offers->count() }} for pickup @endif</small>
    </div>
    <a href="{{ $marketLink }}" data-day-open="day-lineup" class="day-soft">See lineup</a>
</div>
