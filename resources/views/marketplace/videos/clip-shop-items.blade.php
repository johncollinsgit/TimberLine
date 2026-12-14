@if($products->isNotEmpty())
    <h3>In this clip</h3>
    @foreach($products as ['tag' => $tag, 'card' => $card])
        @include('marketplace.videos.clip-product')
    @endforeach
@endif
@if($markets->isNotEmpty())
    <h3>Meet in person</h3>
    @foreach($markets as $market)
        @php($date = $market->starts_at->timezone($market->timezone))
        <a class="clip-shop-row" href="{{ route('marketplace.public.markets.show', $market->slug) }}">
            <time aria-hidden="true" datetime="{{ $date->toDateString() }}">{{ $date->format('M') }}<b>{{ $date->format('j') }}</b></time>
            <span><strong>{{ $market->name }}</strong><small>{{ $market->dateLabel() }}</small></span>
        </a>
    @endforeach
@endif
