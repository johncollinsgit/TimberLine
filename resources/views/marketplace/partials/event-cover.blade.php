@php
    $covers = app(\App\Services\Marketplace\MarketCovers::class);
    $cover = $market ? $covers->display($market, $size) : $cover;
    $post = $market && !($hidePost ?? false) ? $covers->instagram($market, profile: $profileCover ?? false) : null;
@endphp
<figure class="event-photo event-photo-{{ $size }} event-photo-{{ $cover['scope'] }}">
    @if($discovery ?? false)
        <a class="market-thumbnail" href="{{ route('marketplace.public.markets.show', $market->slug) }}" aria-label="{{ $market->name }}">
    @endif
    @if($cover['scope'] === 'artwork' && ($discovery ?? false))
        <img class="market-cover" src="/images/marketplace/welcome/{{ ['market', 'makers-meadow', 'maker', 'blue-ridge'][$market->id % 4] }}.webp" alt="" width="680" height="425" loading="lazy">
    @elseif($cover['scope'] === 'artwork' && $market && !($profileCover ?? false))
        @include('marketplace.partials.event-bill')
    @else
    <img class="market-cover" src="{{ $cover['src'] }}" alt="{{ $cover['alt'] }}" width="{{ $size === 'hero' ? 1280 : 680 }}" height="{{ $size === 'hero' ? 600 : 425 }}" loading="{{ $size === 'hero' ? 'eager' : 'lazy' }}">
    @endif
    @if($discovery ?? false)</a>@endif
    @if(isset($cover['credit']) || $post)
        <figcaption>
            @if(isset($cover['credit']))
                <div>@include('marketplace.partials.event-credit')</div>
            @endif
            @if($post)
                <div class="event-organizer-post">
                    <span>{{ $post['title'] }}</span>
                    <a href="https://www.instagram.com/{{ $post['type'] ?? 'p' }}/{{ $post['post'] }}/" rel="external">@if($size === 'hero')Original post from {{ '@'.$post['handle'] }}@else View {{ '@'.$post['handle'] }} on Instagram @endif</a>
                </div>
            @endif
        </figcaption>
    @endif
</figure>
