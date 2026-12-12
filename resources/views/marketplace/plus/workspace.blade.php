@extends('marketplace.layout')
@section('title', 'Upcoming markets · '.$maker->name)
@section('content')
<div class="page-shell narrow">
    <a class="text-link" href="{{ route('marketplace.public.advertising', ['maker'=>$maker->id]) }}">Promote your shop</a>
    <h1>Upcoming markets</h1>
    @if($hasFilms)
        <p><a class="text-link" href="{{ route('marketplace.public.plus.films') }}">Watch the private Maker Plus films</a></p>
    @endif
    @if($trial)
        <p>Maker Plus founding trial {{ now()->lt($trial->ends_at) ? 'ends' : 'ended' }} {{ \Illuminate\Support\Carbon::parse($trial->ends_at)->format('M j, Y') }}. No card or automatic charge.</p>
        @if($activeTrial)
            @include('marketplace.plus.earnings')
        @endif
    @else
        @include('marketplace.plus.benefits')
        @include('marketplace.plus.invitation', ['shop' => $maker, 'pending' => $requested])
    @endif
    <p>Market Monday is a weekly email for shoppers who opt in to your shop’s event alerts. Only confirmed appearances can be featured.</p>
    @forelse($events as $event)
        <article class="panel">
            <h2>{{ $event->name }}</h2>
            @include('marketplace.plus.appearance')
            <p>{{ $saves[$event->market_id] ?? 0 }} saves for this event across participating shops</p>
            @if($activeTrial)
                <p><a class="text-link" href="{{ route('marketplace.public.plus.booth-kit', [$maker->id, $event->market_id]) }}">Print a QR sign &amp; make a Story</a></p>
                <form method="post" action="{{ route('marketplace.public.plus.feature', [$maker->id,$event->market_id]) }}">@csrf
                    @if($featured->contains($event->market_id)) @method('DELETE') @endif
                    <button class="button">{{ $featured->contains($event->market_id) ? 'Remove from Market Monday' : 'Feature in Market Monday' }}</button>
                </form>
            @endif
        </article>
    @empty <p>Your confirmed upcoming appearances will appear here.</p>
    @endforelse
    <h2>Alert results</h2>
    <p>{{ $counts['delivered'] ?? 0 }} confirmed deliveries · {{ $counts['accepted'] ?? 0 }} awaiting delivery confirmation · {{ $counts['failed'] ?? 0 }} failed</p>
</div>
@endsection
