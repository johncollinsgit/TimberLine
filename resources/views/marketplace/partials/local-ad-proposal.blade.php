@php($pilot = $pilots->get($campaign->id))
@if($pilot)
    @php($destination = \App\Services\Marketplace\MarketplaceAdvertising::LOCAL_DESTINATIONS[$campaign->placement])
    <div class="section-box">
        <div class="ad-product">
        <div class="ad-sample">
            @if($pilot->photo_url)<img src="{{ $pilot->photo_url }}" alt="Proposed ad image" width="112" height="112">@endif
            <div><strong>{{ $pilot->headline }}</strong><p>{{ $pilot->copy }}</p></div>
        </div>
        <p><a class="button secondary" href="{{ route('marketplace.public.product', $pilot->listing->slug) }}">View {{ $pilot->listing->title }} · &#36;{{ number_format($pilot->listing->price_cents/100, 2) }}</a></p>
        </div>
        <div class="ad-manage">
        <p>{{ $destination }} · {{ \Illuminate\Support\Carbon::parse($pilot->starts_on)->format('M j, Y') }} – {{ \Illuminate\Support\Carbon::parse($pilot->ends_on)->format('M j, Y') }} (ET)</p>
        <small>Pilot maximum charge · $0. You can withdraw at any time.</small>
        @if(($pilot->approved_at && $pilot->starts_on <= now(config('marketplace.timezone'))->toDateString()) || $delivery->has($campaign->id))
            <p>{{ number_format($delivery->get($campaign->id)->views ?? 0) }} measured {{ Str::plural('view', (int) ($delivery->get($campaign->id)->views ?? 0)) }} · {{ number_format($delivery->get($campaign->id)->clicks ?? 0) }} measured product {{ Str::plural('click', (int) ($delivery->get($campaign->id)->clicks ?? 0)) }}</p>
            @php($pilotCtr = \App\Services\Marketplace\MarketplaceAdvertising::clickThroughRate($delivery->get($campaign->id)->clicks ?? null, $delivery->get($campaign->id)->views ?? null))
            <strong>Click-through rate (CTR) · {{ $pilotCtr === null ? 'No measured views yet' : number_format($pilotCtr, 2).'%' }}</strong>
            <details><summary>How we count</summary><p>A view requires half the ad on screen for a full second. We count one view and one product click per session each day. CTR is the percentage of measured views that led to a click.</p></details>
        @endif
        @if($pilot->status === 'proposed' || $pilot->status === 'approved')
        <form class="stack" method="post" action="{{ route('marketplace.public.advertising.decide', [$maker->id,$campaign->id]) }}">@csrf
            <input type="hidden" name="revision" value="{{ $pilot->revision }}">
            @if($pilot->status === 'proposed')
            <label class="check"><input type="checkbox" name="consent" value="1"> I approve the ad, product link and dates for the {{ $destination }} at no charge.</label>
            <button class="button" name="decision" value="approve">Approve Local Ad</button>@endif
            <button class="button secondary" name="decision" value="withdraw">Withdraw Local Ad</button>
        </form>@endif
        </div>
    </div>
@endif
