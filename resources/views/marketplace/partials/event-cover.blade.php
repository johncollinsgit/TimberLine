@php($cover = app(\App\Services\Marketplace\MarketCovers::class)->display($market, $size))
<figure class="event-photo event-photo-{{ $size }} event-photo-{{ $cover['scope'] }}">
    <img class="market-cover" src="{{ $cover['src'] }}" alt="{{ $cover['alt'] }}" width="{{ $size === 'hero' ? 1280 : 680 }}" height="{{ $size === 'hero' ? 600 : 425 }}" loading="lazy">
    @if(isset($cover['credit']))<figcaption>
        {{ $cover['scope'] === 'market' ? 'Market photo' : 'Event photo' }} · <a href="{{ $cover['source'] }}" rel="external">{{ $cover['credit'] }}</a>
    </figcaption>@endif
    @if($post = app(\App\Services\Marketplace\MarketCovers::class)->instagram($market))
        <figcaption class="event-organizer-post">
            <span>{{ $post['title'] }}</span>
            <a href="https://www.instagram.com/{{ $post['type'] ?? 'p' }}/{{ $post['post'] }}/" data-event-instagram="{{ $post['post'] }}" data-instagram-type="{{ $post['type'] ?? 'p' }}" data-post-title="{{ $post['title'] }}">View {{ '@'.$post['handle'] }} on Instagram</a>
        </figcaption>
    @endif
</figure>
