@php($pilot = $pilots->get($campaign->id))
@if($pilot)
    @php($destination = \App\Services\Marketplace\MarketplaceAdvertising::LOCAL_DESTINATIONS[$campaign->placement])
    <section class="section-box"><h3>Local Ad · {{ ucfirst($pilot->status) }}</h3>
        <p><strong>{{ $pilot->headline }}</strong></p><p>{{ $pilot->copy }}</p>
        @if($pilot->photo_url)<img src="{{ $pilot->photo_url }}" alt="Proposed ad image" width="112" height="112">@endif
        <p>{{ $destination }} · {{ $pilot->starts_on }} through {{ $pilot->ends_on }} (Eastern time). The maximum charge for this pilot is $0. You can withdraw at any time.</p>
        <p>Product link · <a class="text-link" href="{{ route('marketplace.public.product', $pilot->listing->slug) }}">{{ $pilot->listing->title }}</a></p>
        @if(($pilot->approved_at && $pilot->starts_on <= now(config('marketplace.timezone'))->toDateString()) || $delivery->has($campaign->id))
            <p>{{ number_format($delivery->get($campaign->id)->views ?? 0) }} measured {{ Str::plural('view', (int) ($delivery->get($campaign->id)->views ?? 0)) }} · {{ number_format($delivery->get($campaign->id)->clicks ?? 0) }} measured product {{ Str::plural('click', (int) ($delivery->get($campaign->id)->clicks ?? 0)) }}</p>
            <p class="fine-print">Views require half the card on screen for one continuous second. Each browser session counts once per campaign per day. Clicks follow measured views.</p>
        @endif
        @if($pilot->status === 'proposed' || $pilot->status === 'approved')
        <form class="stack" method="post" action="{{ route('marketplace.public.advertising.decide', [$maker->id,$campaign->id]) }}">@csrf
            <input type="hidden" name="revision" value="{{ $pilot->revision }}">
            @if($pilot->status === 'proposed')
            <label class="check"><input type="checkbox" name="consent" value="1"> I approve the ad, product link and dates for the {{ $destination }} at no charge.</label>
            <button class="button" name="decision" value="approve">Approve Local Ad</button>@endif
            <button class="text-button" name="decision" value="withdraw">Withdraw Local Ad</button>
        </form>@endif
    </section>
@endif
