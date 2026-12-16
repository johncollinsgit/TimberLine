<section class="upcoming" aria-labelledby="next">
    <div class="uphead">
        <h2 id="next">Upcoming markets @if($dates->isNotEmpty())<span>{{ $dates->first()->starts_at->timezone($dates->first()->timezone)->year }}</span>@endif</h2>
        <a href="https://www.travelersrestfarmersmarket.com/events" target="_blank" rel="noopener">Full calendar</a>
    </div>
    @if($dates->isEmpty())
        <p>Check the official calendar for the next market date.</p>
    @else
        <ul>
        @foreach($dates as $market)
            @php
                $start = $market->starts_at->timezone($market->timezone);
                $end = $market->ends_at->timezone($market->timezone);
                $hours = $start->format('g:i a').' – '.($start->isSameDay($end) ? '' : $end->format('M j, ')).$end->format('g:i a');
                $going = in_array($market->id, $attending);
                $source = $market->source->source_url;
            @endphp
            <li @if($loop->index >= 3) hidden @endif>
                <a class="event-details" href="{{ route('marketplace.public.markets.show', $market->slug) }}"
                    data-event="{{ $market->id }}" data-end="{{ $end->toIso8601String() }}" data-hours="{{ $hours }}"
                    data-label="{{ $start->format('l, F j, Y') }}" data-description="{{ $market->description }}"
                    data-address="{{ $market->address }}" data-source="{{ str_starts_with((string) $source, 'https://') ? $source : '' }}">
                    <time datetime="{{ $start->toIso8601String() }}"><span>{{ $start->format('M') }}</span><b>{{ $start->day }}</b></time>
                    <div><strong>{{ $market->name }}</strong><span>{{ $start->format('D') }}, {{ $hours }}</span></div>
                </a>
                <div class="attendance">
                    @if($planner)
                        <form method="post" action="{{ route('marketplace.public.market-life.going', $market->id) }}">
                            @csrf
                            <input type="hidden" name="going" value="{{ $going ? '0' : '1' }}">
                            <button type="submit" aria-pressed="{{ $going ? 'true' : 'false' }}" aria-label="Attending {{ $market->name }} on {{ $start->format('F j, Y') }}">{{ $going ? '✓ Attending' : 'Attend' }}</button>
                        </form>
                    @else
                        <a href="{{ route('marketplace.public.join.path', ['path'=>'shopper', 'market'=>$market->id]) }}" aria-label="Sign in to attend {{ $market->name }} on {{ $start->format('F j, Y') }}">Attend</a>
                    @endif
                </div>
            </li>
        @endforeach
        </ul>
    @endif
</section>
