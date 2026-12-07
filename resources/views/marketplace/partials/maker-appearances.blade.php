<section id="maker-appearances" class="maker-appearances">
    <div class="heading-row"><h2>Meet this maker at a market</h2><a class="text-link" href="{{ route('marketplace.public.markets') }}">Browse markets</a></div>
    @if($markets->isNotEmpty())
        <ul>@foreach($markets as $market)
            <li><a href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a>
                <time datetime="{{ $market->starts_at->toIso8601String() }}">{{ $market->starts_at->timezone($market->timezone)->format('M j, Y') }}</time>
            </li>
        @endforeach</ul>
    @else
        <p>{{ $maker->name }} has no upcoming market appearances listed.</p>
    @endif
</section>
