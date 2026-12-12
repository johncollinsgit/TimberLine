@extends('marketplace.layout')
@section('title', $market->name)
@section('content')
<article class="page-shell narrow">
    <a class="text-link" href="{{ route('marketplace.public.markets') }}">All markets</a>
    <h1>{{ $market->name }}</h1>
    @php
        $start = $market->starts_at->timezone($market->timezone);
        $end = $market->ends_at->timezone($market->timezone);
    @endphp
    <p><strong>@if($start->isSameDay($end))
        <time datetime="{{ $start->toIso8601String() }}">{{ $start->format('l, F j, Y · g:i a') }}</time>–<time datetime="{{ $end->toIso8601String() }}">{{ $end->format('g:i a T') }}</time>
    @else
        {{ $market->dateLabel() }}
    @endif</strong><br>{{ $market->address }}</p>
    @php
        $covers = app(\App\Services\Marketplace\MarketCovers::class);
        $cover = $covers->display($market, 'hero');
        $post = $covers->instagram($market);
    @endphp
    @include('marketplace.plus.save')
    @if($cover['scope'] === 'artwork' && $post)
        @php($permalink = 'https://www.instagram.com/'.($post['type'] ?? 'p').'/'.$post['post'].'/')
        <section class="event-inline-post" data-organizer-media aria-labelledby="event-organizer-post-title">
            <div class="organizer-dispatch-heading">
                <h2 id="event-organizer-post-title">{{ $post['title'] }}</h2>
                @include('marketplace.partials.organizer-media-switch')
            </div>
            <a class="organizer-source" href="{{ $permalink }}" rel="external">Original post from {{ '@'.$post['handle'] }}</a>
            @include('marketplace.partials.organizer-inline-media')
        </section>
    @else
        @include('marketplace.partials.event-cover', ['size' => 'hero'])
    @endif
    @if(str_starts_with($market->source?->source_key ?? '', 'village:2026-12-'))
        <p>The organizer announced extended hours starting Friday, December 11. <a class="text-link" href="https://www.instagram.com/p/DglyaIxOjhT/">Check the latest market hours</a>.</p>
    @endif
    @if($market->description)<p class="preserve-lines">{{ $market->description }}</p>@endif
    <div class="inline-actions event-actions">
        @if($market->ends_at->isFuture())
            <a class="button compact secondary" href="{{ route('marketplace.public.organizer.setup', ['claim_market' => $market->id]) }}">Claim this market</a>
        @endif
        <a class="text-link" href="{{ route('marketplace.public.community.index', ['market' => $market->slug]) }}">Organizer posts &amp; photos</a>
        <a class="button compact" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($market->address) }}">Get directions</a>
        @if($market->source)<a class="text-link" href="{{ $market->source->source_url }}">Official event information</a>@endif
        @if(str_starts_with($market->source?->source_key ?? '', 'pendleton:christkindlmarkt-'))<a class="text-link" href="https://www.townofpendleton.org/Community-Life/Public-Events/Christkindlmarkt">Browse the town’s market photo gallery</a>@endif
        @if($venue)<a class="text-link" href="{{ route('marketplace.public.markets.venue', $market->source->venue_slug) }}">{{ $venue['name'] }}</a>@endif
    </div>
    @if($market->source)<p class="fine-print">Organizer calendar last reviewed on <time datetime="{{ $market->source->verified_on }}">{{ \Illuminate\Support\Carbon::parse($market->source->verified_on)->format('M j, Y') }}</time>. The event date is shown above.</p>@endif
    <section class="panel"><h2>Meet the makers</h2>
        @forelse($market->makers as $maker)
            <a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong>@if($maker->pivot->booth)<small>Booth {{ $maker->pivot->booth }}</small>@endif</span></a>
        @empty<p>The maker lineup has yet to be announced.</p>@endforelse
        @if($market->pickup_location_id)
            <h3>Reserve for event pickup</h3>
            @include('marketplace.partials.event-pickup-details')
            @if($pickupOffers->isEmpty())<p>No maker items are accepting reservations for this date.</p>@else
            <ul>@foreach($pickupOffers as $offer)<li><a class="text-link" href="{{ route('marketplace.public.product', $offer->listing->slug) }}#event-pickup-{{ $offer->id }}">{{ $offer->listing->title }}</a></li>@endforeach</ul>
            @endif
        @endif
    </section>
</article>
@endsection
