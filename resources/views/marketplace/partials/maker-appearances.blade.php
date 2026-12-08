<section id="maker-appearances" class="maker-appearances">
    <div class="heading-row"><h2>Meet this maker at a market</h2><a class="text-link" href="{{ route('marketplace.public.markets') }}">Browse markets</a></div>
    @if($markets->isNotEmpty())
        <ul>@foreach($markets as $market)
            @php($cover = app(\App\Services\Marketplace\MarketCovers::class)->display($market, 'card'))
            <li class="maker-appearance">
                @if(isset($cover['credit']))
                    <figure><img width="680" height="425" src="{{ $cover['src'] }}" alt="{{ $cover['alt'] }}" loading="lazy">
                        <figcaption>@include('marketplace.partials.event-credit')</figcaption>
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
