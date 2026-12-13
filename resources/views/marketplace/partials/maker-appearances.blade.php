<section id="maker-appearances" class="maker-appearances">
    <div class="heading-row"><h2>Markets</h2><a class="text-link" href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'markets', ...(($visitor ?? false) ? ['visitor'=>1] : [])]) }}">All dates</a></div>
    @if($markets->isNotEmpty())
        <ul>@foreach($markets->take(3) as $market)
            @php($cover = app(\App\Services\Marketplace\MarketCovers::class)->display($market, 'card'))
            <li class="maker-appearance">
                @if($cover['scope'] !== 'artwork' || $marketArt->isNotEmpty())
                    @if($cover['scope'] === 'artwork')@php($cover = $marketArt[$loop->index % $marketArt->count()])@endif
                    <figure><img width="680" height="425" src="{{ $cover['src'] }}" alt="{{ $cover['alt'] }}" loading="lazy">
                        @isset($cover['credit'])<figcaption>@include('marketplace.partials.event-credit')</figcaption>@endisset
                    </figure>
                @endif
                <div><a href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a>
                    <time datetime="{{ $market->starts_at->toIso8601String() }}">{{ $market->dateLabel() }}</time>
                </div>
            </li>
        @endforeach</ul>
    @else
        <p>{{ $maker->name }} has no upcoming market appearances listed.</p>
    @endif
</section>
