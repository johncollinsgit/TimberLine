@extends('marketplace.layout')
@section('title', $profile['name'])
@section('content')
<article class="page-shell narrow">
    <a class="text-link" href="{{ route('marketplace.public.markets') }}">All markets</a>
    @if($venue === \App\Services\Marketplace\TravelersRest::VENUE)
        <a class="text-link" href="{{ route('marketplace.public.tr') }}">Explore the TR maker directory and map</a>
    @endif
    <h1>{{ $profile['name'] }}</h1>
    @include('marketplace.partials.follow-market')
    @if($markets->first())
        @include('marketplace.partials.event-cover', ['market' => $markets->first(), 'size' => 'hero'])
    @elseif($cover = config('marketplace_venue_photos')[$profile['address']] ?? null)
        @include('marketplace.partials.event-cover', ['market' => null, 'size' => 'hero', 'cover' => $cover])
    @endif
    <p>{{ $profile['about'] }}</p><p><strong>{{ $profile['place'] }}</strong><br>{{ $profile['address'] }}</p>
    <div class="inline-actions"><a class="text-link" href="{{ $profile['official_url'] }}">Market website</a>
        <a class="text-link" href="{{ $profile['calendar_url'] }}">Official calendar</a>
        <a class="text-link" href="{{ $profile['photos_url'] }}">{{ $profile['photos_label'] }}</a>
    </div>
    <section class="panel"><h2>Upcoming dates</h2>
        @forelse($markets as $market)
            <a class="board-maker" href="{{ route('marketplace.public.markets.show', $market->slug) }}"><span><strong>{{ $market->name }}</strong>
                <small>{{ $market->dateLabel() }}</small></span></a>
        @empty<p>Check the official calendar for upcoming market dates.</p>@endforelse
        {{ $markets->links('marketplace.partials.pagination') }}
    </section>
</article>
@endsection
