<section class="sp-card sp-market">
    @if($compact)
        <div class="sp-section-heading">
            <h2>{{ $editing ? 'My next market' : 'Find me here' }}</h2>
            <a href="#markets">See all</a>
        </div>
    @endif
    <a class="sp-event" href="{{ $event['url'] }}">
        <img src="{{ $event['photo'] }}" alt="{{ $event['photoAlt'] }}" loading="lazy">
        <time datetime="{{ $event['startsAt']->toIso8601String() }}">{{ $event['startsAt']->format('M') }}<b>{{ $event['startsAt']->format('j') }}</b></time>
        <strong>{{ $event['name'] }}</strong>
        <span>{{ $event['date'] }}</span>
        @if($event['location'])<span>{{ $event['location'] }}</span>@endif
        @if($event['maker'])<span>{{ $event['maker'] }}</span>@endif
    </a>
    <a class="button compact secondary" href="{{ $event['url'] }}">
        @include('marketplace.partials.maker-glyph', ['glyph'=>'markets'])
        {{ $event['booth'] ?: 'View market' }}
    </a>
</section>
