@php
    $reader = $planner ?? app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request());
    $recapId = app(\App\Services\Marketplace\StudioStories::class)->recapId($market, $reader);
@endphp
@if($recapId)
    <a class="button market-recap" href="{{ route('marketplace.public.community.show', $recapId) }}">Read recap</a>
@endif
<a class="button secondary" href="{{ route('marketplace.public.community.index', ['market' => $market->slug]) }}">{{ $recapId ? 'All posts' : 'Organizer posts & photos' }}</a>
