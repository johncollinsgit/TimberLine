@extends('marketplace.layout')
@section('title', 'Advertise with '.\App\Services\Marketplace\MarketplaceBrand::name())
@push('head')
<style>
.ad-desk {max-width:1080px;margin-inline:auto;overflow-wrap:anywhere}
.ad-desk :is(h1,h2,h3,p,fieldset) {margin:0}
.ad-desk h1 {font-size:clamp(1.65rem,4vw,2.4rem);line-height:1.1}
.ad-desk h2,.ad-desk legend {font:600 1.22rem/1.3 var(--market-display);padding:0}
.ad-desk header {border-radius:1rem;padding:1.15rem;background:linear-gradient(90deg,#fffdf5 12%,#fffdf5e8 38%,#fffdf530 82%),url('/images/marketplace/welcome/blue-ridge.webp') center 62%/cover}
.ad-desk header strong {display:inline-block;background:#fffdf5de;border-radius:.4rem;font-size:.9rem;padding:.1rem .25rem;margin-bottom:.25rem}
.ad-desk .ad-row,.ad-desk .ad-actions {display:flex;align-items:center;gap:.6rem;flex-wrap:wrap}
.ad-desk .ad-row {justify-content:space-between}
.ad-desk .button {min-height:44px;padding:.6rem .9rem;line-height:1.3;text-align:center;border-radius:.65rem;white-space:normal}
.ad-desk .ad-bundle,.ad-desk .ad-wrap {display:grid;align-content:start;gap:1rem;min-width:0}
.ad-desk .ad-wrap {margin-top:1rem}
.ad-desk .ad-wrap > * {min-width:0}
.ad-desk :is(#ad-inquiry,#ad-history) {scroll-margin-top:5rem}
.ad-desk .ad-picks {display:grid;gap:.6rem;grid-template-columns:repeat(2,minmax(0,1fr))}
.ad-desk fieldset {min-width:0;padding:0;border:0}
.ad-desk legend {margin-bottom:.6rem}
.ad-desk .ad-pick {display:grid;grid-template-columns:56px minmax(0,1fr) auto;gap:.7rem;align-items:center;line-height:1.25;min-height:76px;padding:.55rem .7rem .55rem .55rem;margin:0;background:#fff;border:1px solid #cdd8cd;border-radius:.85rem}
.ad-desk label.ad-pick {cursor:pointer}
.ad-desk .ad-pick input {margin:0;justify-self:end}
.ad-desk .ad-preview {display:none;gap:14px;align-items:center;grid-template-columns:minmax(85px,30%) 1fr;margin:12px 0 0;padding:10px;background:#f1f4eb;border-radius:16px}
.ad-desk .ad-preview img {width:100%;height:clamp(110px,14vw,164px);object-fit:cover;border-radius:10px}
.ad-desk .ad-preview figcaption {display:grid;gap:.3rem;line-height:1.35}
.ad-desk .ad-preview small {color:#415744;font-size:.85rem}
.ad-desk .ad-preview strong {font:600 1.2rem/1.2 var(--market-display)}
.ad-desk .ad-preview span {font-size:.95rem}
.ad-desk .ad-example-label {font-weight:650;color:#275138}
@foreach(array_keys(\App\Services\Marketplace\MarketplaceAdvertising::PLACEMENTS) as $place)
.ad-desk fieldset:has(input[value="{{ $place }}"]:checked) .sample-{{ $place }} {display:grid}
@endforeach
.ad-desk .ad-pick:has(:checked) {background:#edf4e9;box-shadow:inset 0 0 0 2px #175140}
.ad-desk .ad-pick:focus-within {outline:3px solid #4b735d;outline-offset:2px}
.ad-desk .ad-pick img {width:56px;height:56px;object-fit:cover;border-radius:.6rem}
.ad-desk .ad-pick strong {font-size:1rem}
.ad-desk .ad-pick small {display:block;font-weight:400;font-size:.87rem;color:#4e6156;margin-top:.2rem}
.ad-desk .ad-pick input {width:21px;height:21px;min-height:0;margin:0;accent-color:#174435}
.ad-desk .ad-pick span b {display:inline-block;font-size:.91rem;margin-left:.25rem;color:#266044;font-variant-numeric:tabular-nums}
.ad-desk .ad-form {display:grid;gap:.85rem;padding:1rem;align-content:start;margin:0}
.ad-desk .ad-form :is(input,textarea) {font-size:1rem;min-width:0;width:100%;margin:0;min-height:44px}
.ad-desk .ad-form label {display:grid;gap:.4rem;margin:0;font-size:.95rem}
.ad-desk .ad-form small,.ad-desk p {line-height:1.45}
.ad-desk .ad-help,.ad-desk .ad-bundle > article {margin:0;padding:1rem}
.ad-desk summary {font-weight:650;cursor:pointer;min-height:44px;align-content:center}
.ad-desk .ad-sample {display:grid;grid-template-columns:auto minmax(0,1fr);gap:1rem;align-items:center}
.ad-desk .ad-sample>div:only-child {grid-column:1/-1}
.ad-desk .ad-sample img {width:clamp(5rem,24vw,9rem);aspect-ratio:1;height:auto;object-fit:cover;border-radius:.75rem}
.ad-desk .section-box,.ad-desk .ad-bundle > article {display:grid;gap:.75rem}
.ad-desk .section-box {padding:0;border:0;margin:0}
.ad-desk .ad-help {margin-top:1rem;padding-block:.4rem}
.ad-desk .ad-help .ad-actions {margin-block:.85rem}
.ad-desk .section-box summary,.ad-desk .ad-form summary,.ad-desk .ad-help summary {display:flex;align-items:center;justify-content:space-between;gap:.65rem;list-style:none;font-size:.92rem}
.ad-desk summary::-webkit-details-marker {display:none}
.ad-desk summary:after {content:"+";line-height:1;background:#e6eee0;border-radius:50%;width:1.6rem;height:1.6rem;display:grid;place-items:center;font-size:1.25rem}
.ad-desk details[open] summary:after {content:"−"}
.ad-desk .ad-form details,.ad-desk .section-box details {margin:0;padding:0;border:0}
.ad-desk .section-box .check {font-size:.92rem;line-height:1.4}
.ad-desk .ad-pricing {background:#edf4e9;border-radius:.6rem;padding:.65rem .8rem;display:grid;gap:.35rem}
.ad-desk .ad-pricing strong {display:none}
.ad-desk .ad-sample {padding:.65rem;border-radius:.65rem;background:#f7f6ed}
.ad-desk .section-box .button {display:flex;justify-content:center}
@foreach(array_keys(\App\Services\Marketplace\MarketplaceAdvertising::PLACEMENTS) as $place)
#ad-inquiry:has(.ad-pick input[value="{{ $place }}"]:checked) .quote-{{ $place }} {display:block}
@endforeach
@media(min-width:940px){
    .ad-desk .ad-wrap:has(.ad-form) {grid-template-columns:1.35fr 1fr;gap:1.5rem}
    .ad-desk .ad-wrap:has(.ad-form) .ad-pick {grid-template-columns:1fr auto;gap:.45rem .3rem;overflow:hidden;padding:0 .8rem .65rem}
    .ad-desk .ad-wrap:has(.ad-form) .ad-pick img {grid-column:1/-1;width:calc(100% + 1.6rem);max-width:none;height:81px;margin:0 -.8rem;border-radius:0}
    .ad-desk .ad-wrap:has(.ad-form) .ad-pick:has(:checked) {outline:2px solid #175140;box-shadow:none}
    .ad-desk .section-box {grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:1.3rem;align-items:center}
    .ad-desk .section-box .ad-product,.ad-desk .section-box .ad-manage {display:grid;gap:.7rem;align-content:start}
}
.ad-desk .section-box .ad-product,.ad-desk .section-box .ad-manage {display:grid;gap:.7rem}
@media(max-width:649px){.ad-desk .ad-picks {grid-template-columns:minmax(0,1fr);gap:.4rem}.ad-desk .ad-actions .button {flex:auto}.ad-desk .ad-pick {min-height:66px;grid-template-columns:48px minmax(0,1fr) auto;gap:.55rem;padding:.45rem .6rem}.ad-desk .ad-pick img {width:48px;height:48px}.ad-desk header {padding:.9rem}.ad-desk .ad-actions {gap:.45rem}.ad-desk .ad-bundle > article {padding:.85rem}.ad-desk .ad-form {padding:.85rem}}
</style>
@endpush
@section('content')
@php
    $picks = [
        'maker_feed' => ['Maker Feed', 'Among public maker posts', 'categories/ceramics.jpg'],
        'home' => ['Home page', 'A featured product on Home', 'categories/candles.jpg'],
        'shop' => ['Featured maker', 'In Shop, below the collections', 'categories/jewelry.jpg'],
        'market' => ['Market week', 'Your confirmed booth and dates', 'welcome/market.webp'],
        'mondays' => ['Market Mondays', 'One sponsored roundup spot', 'categories/flowers.jpg'],
        'region' => ['Regional sponsor', 'One region for one month', 'welcome/makers-meadow.webp'],
    ];
    $examples = [
        'maker_feed' => ['Sunday stoneware', 'Shop the collection', 'In the public feed · Dates by agreement'],
        'home' => ['A candle for slow mornings', 'View product', 'On Home · Dates by agreement'],
        'shop' => ['Meet the metalsmith', 'Visit shop', 'Below collections · Dates by agreement'],
        'market' => ['Find us in Booth 12', 'View market', 'For your confirmed market date'],
        'mondays' => ['Fresh flowers this Saturday', 'Meet the grower', 'One sponsored roundup'],
        'region' => ['Handmade in the Upstate', 'Explore the collection', 'One region · One month'],
    ];
    $hasCampaigns = $maker && $campaigns->isNotEmpty();
@endphp
<div class="page-shell ad-desk">
    <header>
        <strong>{{ $maker?->name ?? \App\Services\Marketplace\MarketplaceBrand::name() }}</strong>
        <h1>{{ $maker ? 'Advertising' : 'Reach local shoppers' }}</h1>
    </header>
    @if(config('marketplace.promo_video_packages'))
        <section class="ad-sample" id="promo-video" style="margin-top:1rem" aria-label="Evergrove video production">
            <div>
                <strong>Evergrove promotional videos</strong>
                <p>One short for ${{ number_format(config('evergrove_site.rates.media.options.0.amount')) }} or three for ${{ number_format(config('evergrove_site.rates.media.options.1.amount')) }}. Each runs up to 30 seconds. Ad placement is separate.</p>
                <div class="ad-actions" style="margin-top:.5rem">
                    <a class="button secondary" href="https://evergrovesoftware.com/services/media?via=maker-and-basket#cost-media" rel="noreferrer">View packages &amp; ask about dates</a>
                </div>
            </div>
        </section>
    @endif
    @if($maker)
        <div class="ad-actions" style="margin-top:1rem">
            @if($hasCampaigns)<a class="button" href="#ad-inquiry">New inquiry</a>@endif
            <a class="button secondary" href="{{ route('marketplace.public.maker.stats', $maker->id) }}">View stats</a>
            @if($memberships->count() > 1)
                <a class="button secondary" href="{{ route('marketplace.public.advertising') }}">Switch shop</a>
            @endif
        </div>
    @elseif($memberships->isNotEmpty())
        <div class="ad-wrap"><h2>Choose a shop</h2>
            <div class="ad-actions">@foreach($memberships as $membership)
                <a class="button secondary" href="{{ route('marketplace.public.advertising', ['maker' => $membership->maker_id]) }}">{{ $membership->maker->name }}</a>
            @endforeach</div>
        </div>
    @else
        <div class="ad-wrap"><p>Choose a placement to see an example. Inquiries are free. You approve the ad, dates and price before it runs.</p>
            <div><a class="button" href="{{ route('marketplace.public.account', ['role' => 'maker']) }}">Sign in as a maker</a></div>
        </div>
    @endif
    @if($hasCampaigns)
        <section id="ad-history" class="ad-wrap ad-bundle" aria-label="Your inquiries">
            @foreach($campaigns as $campaign)
                <article class="panel">
                    @php($proposal = $pilots->get($campaign->id))
                    <div class="ad-row"><h2>{{ $campaign->title }}</h2>
                        <strong>{{ $proposal ? \App\Services\Marketplace\MarketplaceAdvertising::PLACEMENTS[$campaign->placement].' · '.ucfirst($proposal->status) : ucfirst($campaign->status) }}</strong>
                    </div>
                    @unless($proposal)
                        <p>{{ \App\Services\Marketplace\MarketplaceAdvertising::PLACEMENTS[$campaign->placement] }} · {{ \Illuminate\Support\Carbon::parse($campaign->desired_start)->format('M j, Y') }}</p>
                    @endunless
                    @if($campaign->response)<p>{{ $campaign->response }}</p>@endif
                    @include('marketplace.partials.ad-balance')
                    @include('marketplace.partials.local-ad-proposal')
                </article>
            @endforeach
            {{ $campaigns->links('marketplace.partials.pagination') }}
        </section>
    @endif
    <div id="ad-inquiry" class="ad-wrap">
        <fieldset>
            <legend>{{ $maker ? 'Choose a placement' : 'Where your work could appear' }}</legend>
            <div class="ad-picks">
                @foreach($picks as $key => [$name, $description, $image])
                    <label class="ad-pick">
                        <img src="/images/marketplace/{{ $image }}" width="56" height="56" alt="">
                        <span><strong>{{ $name }}</strong>
                            <b>&#36;{{ number_format($prices[$key] / 100, $prices[$key] % 100 ? 2 : 0) }}</b>
                            <small>{{ $description }}</small>
                        </span>
                        @if($maker)
                            <input type="radio" form="placement-request" name="placement" value="{{ $key }}" required @checked(old('placement') === $key)>
                        @else
                            <input type="radio" name="example" value="{{ $key }}" @checked($loop->first)>
                        @endif
                    </label>
                @endforeach
            </div>
            <div aria-live="polite">
                @foreach($examples as $key => [$headline, $action, $duration])
                    <figure class="ad-preview sample-{{ $key }}">
                        <img loading="lazy" src="/images/marketplace/{{ $picks[$key][2] }}" alt="">
                        <figcaption>
                            <small>Example · Local Ad</small>
                            <strong>{{ $headline }}</strong>
                            <span class="ad-example-label">{{ $action }}</span>
                            <small>{{ $duration }}</small>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
            <p class="fine-print">Review dates and cost before booking. Track views, clicks and attributed sales in Stats.</p>
        </fieldset>
        @if($maker)
            <form id="placement-request" method="post" class="panel ad-form" action="{{ route('marketplace.public.maker.advertising', $maker->id) }}">
                @csrf
                <input type="hidden" name="version" value="{{ $rateVersion }}">
                <input type="hidden" name="use_listed_price" value="1">
                <label>Campaign name<input name="title" required maxlength="120" value="{{ old('title') }}" placeholder="Spring collection"></label>
                <label>What are you promoting?<textarea name="brief" required rows="2" maxlength="2000" placeholder="A product, collection or market date">{{ old('brief') }}</textarea></label>
                <label>Preferred start date<input type="date" name="desired_start" required value="{{ old('desired_start') }}"></label>
                <div class="ad-pricing" aria-live="polite">
                    @foreach($picks as $key => [$name])
                        <strong class="quote-{{ $key }}">{{ $name }} · &#36;{{ number_format($prices[$key]/100, 2) }}</strong>
                    @endforeach
                    <small>One placement. You approve the price and ad before it runs.</small>
                </div>
                <details @if(old('budget') !== null || $errors->has('budget')) open @endif>
                    <summary>Set a higher budget</summary>
                    <label>Maximum in USD<input type="number" name="budget" min="0" max="100000" step="0.01" value="{{ old('budget') }}"></label>
                    <small>Market Mondays uses the exact price for one spot.</small>
                </details>
                <button class="button">Send free inquiry</button>
                <small>No payment or subscription. We’ll reply here.</small>
            </form>
        @endif
    </div>
    <details class="panel ad-help"><summary>How advertising works</summary>
        <p>Approved shop owners can request an ad. Review the placement, dates, cost, delivery commitment and credit for missed delivery. Each $0 Local Ad pilot needs separate approval.</p>
        <p>Stats shows available impressions, clicks, click-through rate and attributed sales. Advertising never changes ordinary listings, follows or Top 8 picks. Editorial picks are free.</p>
        <div class="ad-actions">
            <a class="button secondary" href="{{ route('marketplace.public.mondays') }}">See Market Mondays</a>
            <a class="button secondary" href="{{ route('marketplace.public.fees') }}">Selling fees</a>
            @if($hasFilms)<a class="button secondary" href="{{ route('marketplace.public.plus.films') }}">Maker Plus films</a>@endif
        </div>
    </details>
</div>
@endsection
