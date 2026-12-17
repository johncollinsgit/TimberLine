@extends('marketplace.layout')
@section('title', 'Advertise with Markets & Makers')
@section('content')
<div class="page-shell member-hub">
    <header class="hub-intro"><div><p class="craft-kicker">Advertising</p><h1>Put your work in front of local shoppers.</h1><p>Tell the market team what you want to promote. We’ll review the fit and propose dates, a placement, and a fixed price for you to approve before anything runs.</p><a class="button" href="#ad-inquiry">Plan a placement</a></div><img src="/images/marketplace/categories/jewelry.jpg" width="620" height="520" alt="A close look at a handcrafted necklace"></header>
    <h2>Where your work could appear</h2>
    <div class="hub-cards">
        <article><h3>Maker Feed spotlight · &#36;{{ number_format($prices['maker_feed']/100,2) }}</h3><p>Introduce your shop with a photo or short film about the work behind a collection.</p></article>
        <article><h3>Home page spotlight · &#36;{{ number_format($prices['home']/100,2) }}</h3><p>Feature an approved product on the Markets &amp; Makers home page. Local Ad pilots require separate approval and cost $0.</p></article>
        <article><h3>Shop category feature · &#36;{{ number_format($prices['shop']/100,2) }}</h3><p>Show a relevant product to people already browsing its category.</p></article>
        <article><h3>Market week · &#36;{{ number_format($prices['market']/100,2) }}</h3><p>Help shoppers find your booth and eligible goods at a market you’re confirmed to attend.</p></article>
        <article><h3>Market Mondays</h3><p>A reviewed, clearly labeled sponsorship costs &#36;{{ number_format($prices['mondays']/100,2) }}. Tell us which market you’re attending. Editorial picks are free.</p><a class="text-link" href="{{ route('marketplace.public.mondays') }}">See this week’s roundup</a></article>
        <article><h3>Regional sponsor · &#36;{{ number_format($prices['region']/100,2) }}</h3><p>Support a month of local coverage in one region.</p></article>
    </div>
    <section class="panel"><h2>How the advertising pilot works</h2>
        <ol class="hub-steps"><li>Choose a placement, describe your creative, and set your maximum budget.</li><li>Review a proposal showing where your ad will appear, its dates, price, delivery commitment and what happens if it falls short. You approve the offer before booking. Submitting an inquiry is free.</li><li>Shoppers see <strong>Local Ad</strong> alongside the advertiser’s name. Your private Stats page shows verified views, clicks, spend and sales attributed to the campaign when those figures are available.</li></ol>
        <p>Ordinary listings, maker follows, and customers’ Top 8 picks are independent of advertising. <a class="text-link" href="{{ route('marketplace.public.fees') }}">See selling fees</a></p>
    </section>
    <section id="ad-inquiry"><h2>Request a placement</h2>
    @if($hasFilms)
        <p><a class="text-link" href="{{ route('marketplace.public.plus.films') }}">Watch the private Maker Plus films</a></p>
    @endif
    @if($maker)
        <p><a class="button secondary" href="{{ route('marketplace.public.plus.workspace',$maker->id) }}">Upcoming markets · Maker Plus</a></p>
        <form class="stack panel" method="post" action="{{ route('marketplace.public.maker.advertising', $maker->id) }}">@csrf
            <strong>{{ $maker->name }}</strong>
            <input type="hidden" name="version" value="{{ $rateVersion }}"><label>Campaign name<input name="title" required maxlength="120" value="{{ old('title') }}"></label>
            <label>Placement<select name="placement">@foreach(\App\Services\Marketplace\MarketplaceAdvertising::PLACEMENTS as $key => $label)<option value="{{ $key }}" @selected(old('placement') === $key)>{{ $label }} · &#36;{{ number_format($prices[$key]/100,2) }}</option>@endforeach</select></label>
            <label>What would you like to promote?<textarea name="brief" required maxlength="2000">{{ old('brief') }}</textarea></label>
            <label>Preferred start date<input type="date" name="desired_start" required value="{{ old('desired_start') }}"></label>
            <label>Maximum budget in USD · exact price for one Monday spot<input type="number" name="budget" min="0" max="100000" step="0.01" required value="{{ old('budget') }}"></label>
            <button class="button">Send inquiry</button>
        </form>
        <h2>Your inquiries</h2>
        @forelse($campaigns as $campaign)<article class="panel"><strong>{{ $campaign->title }}</strong><p>{{ ucfirst($campaign->status) }} · {{ \App\Services\Marketplace\MarketplaceAdvertising::PLACEMENTS[$campaign->placement] }}</p>@if($campaign->response)<p>{{ $campaign->response }}</p>@endif
        @include('marketplace.partials.ad-balance')
        @include('marketplace.partials.local-ad-proposal')</article>@empty<p>Your first inquiry will appear here.</p>@endforelse
        {{ $campaigns->links('marketplace.partials.pagination') }}
        <a class="text-link" href="{{ route('marketplace.public.maker.stats', $maker->id) }}">View your Stats</a>
    @elseif($memberships->isNotEmpty())
        <p>Choose your shop.</p>@foreach($memberships as $membership)<a class="button secondary" href="{{ route('marketplace.public.advertising', ['maker' => $membership->maker_id]) }}#ad-inquiry">{{ $membership->maker->name }}</a>@endforeach
    @else
        <p>Approved makers can request a placement from their account.</p><a class="button" href="{{ route('marketplace.public.account', ['role' => 'maker']) }}">Open maker sign-in</a>
    @endif</section>
</div>
@endsection
