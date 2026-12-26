<article class="mn-card" data-note-card>
    <div class="mn-meta">
        <span>{{ $entry['place'] }}</span>
        <time datetime="{{ $entry['month'] }}">{{ \Illuminate\Support\Carbon::parse($entry['month'].'-01')->format('M Y') }}</time>
    </div>
    <h2>{{ $entry['event'] }}</h2>
    @if($entry['quote'])
        <blockquote>“{{ $entry['quote'] }}”</blockquote>
    @else
        <ul>@foreach($entry['tips'] as $tip)<li>{{ $tip }}</li>@endforeach</ul>
    @endif
    <div class="mn-credit">
        @if($entry['quote'])
            <img src="/images/marketplace/modern-forestry/pouring-candles.webp" alt="" loading="lazy" width="32" height="32">
        @else
            @include('marketplace.plus.tool-icon', ['icon'=>'markets'])
        @endif
        <strong>{{ $entry['shop'] }}</strong>
        <span>{{ $entry['quote'] ? 'Selected highlight' : 'Booth note' }}</span>
    </div>
</article>
