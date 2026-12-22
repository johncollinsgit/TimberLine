@php
    $reader = $planner ?? app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request());
    $recapId = app(\App\Services\Marketplace\StudioStories::class)->recapId($market, $reader);
@endphp
@if($recapId)
    <a class="button market-recap" href="{{ route('marketplace.public.community.show', $recapId) }}">Read recap</a>
@endif
<a class="button secondary" href="{{ route('marketplace.public.community.index', ['market' => $market->slug]) }}">{{ $recapId ? 'All posts' : 'Organizer posts & photos' }}</a>
@if($nextDate ?? null)
    @php($nextStart = $nextDate->starts_at->timezone($nextDate->timezone))
    <a class="button {{ $recapId ? 'secondary' : 'market-recap' }} market-next" href="{{ route('marketplace.public.markets.show', $nextDate->slug) }}">
        Next market <time datetime="{{ $nextStart->toIso8601String() }}">{{ $nextStart->format('D, M j') }}</time>
    </a>
@endif
