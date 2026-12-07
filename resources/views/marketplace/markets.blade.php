@extends('marketplace.layout')
@section('title', 'Markets')
@section('content')
<div class="page-shell">
    <h1>Markets</h1>
    <p>Find upcoming markets, craft shows, and pop-ups. See which makers are coming and where to pick up eligible orders.</p>
    @if(request()->filled('market') || request()->filled('maker'))
        <p><a class="text-link" href="{{ route('marketplace.public.markets') }}">See all upcoming markets</a></p>
    @endif
    <div class="maker-grid">
        @forelse($markets as $market)
            @php
                $start = $market->starts_at->timezone($market->timezone);
                $end = $market->ends_at->timezone($market->timezone);
            @endphp
            <article class="panel" id="market-{{ $market->id }}">
                @if($market->image_url)<img class="market-cover" src="{{ $market->image_url }}" alt="" loading="lazy">@endif
                <span class="eyebrow">{{ ucfirst($market->kind) }}</span>
                <h2>{{ $market->name }}</h2>
                <p><time datetime="{{ $start->toIso8601String() }}">{{ $start->format('l, F j · g:i a') }}</time>–<time datetime="{{ $end->toIso8601String() }}">{{ $end->format($start->isSameDay($end) ? 'g:i a T' : 'l, F j · g:i a T') }}</time><br>{{ $market->address }}</p>
                @if($market->description)<p class="preserve-lines">{{ $market->description }}</p>@endif
                <p><a class="text-link" href="{{ route('marketplace.public.community.index', ['market' => $market->slug]) }}">Posts from {{ $market->name }}</a></p>
                <h3>Meet the makers</h3>
                <div class="inline-actions">
                    @forelse($market->makers as $maker)
                        <a class="text-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">{{ $maker->name }} <span aria-hidden="true">↗</span></a>
                    @empty
                        <span class="help">Maker lineup to come.</span>
                    @endforelse
                </div>
                @if($market->pickup_location_id && (!$market->pickup_cutoff_at || $market->pickup_cutoff_at->isFuture()))
                    <p class="fine-print">Order pickup is available for eligible goods from participating makers. Choose this market on the product page.</p>
                @endif
            </article>
        @empty
            <div class="empty-state">
                <h2>No upcoming markets</h2>
                <p>Look for new dates here, or browse goods from the makers online.</p>
                <a class="button" href="{{ route('marketplace.public.shop') }}">Explore the goods</a>
            </div>
        @endforelse
    </div>
    {{ $markets->links() }}
</div>
@endsection
