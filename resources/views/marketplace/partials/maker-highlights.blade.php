@php
    $featurePhoto = $marketArt->first();
    $featureItem = $storeGoods->first();
    $spotlight = $videos->first();
    $aboutPhoto = config('marketplace-makers.'.$maker->slug.'.story_image');
    $tiles = [];
    if ($aboutPhoto) {
        $tiles[] = ['url' => '#maker-story', 'src' => $aboutPhoto['src'], 'label' => 'Our story', 'icon' => 'M4 4c3-1 6-.3 8 2 2-2.3 5-3 8-2v15c-3-1-6-.4-8 1.5-2-1.9-5-2.5-8-1.5zM12 6v14'];
    }
    if ($nextDate) {
        $place = app(\App\Services\Marketplace\MarketCovers::class)->display($nextDate, 'card');
        $visual = $place['scope'] === 'artwork' || isset($place['credit']) ? $featurePhoto : $place;
        $nextPhoto = $place['scope'] !== 'artwork' && $place['src'] !== $cover ? $place : null;
        if ($visual && !$nextAppearance['booth']) {
            $tiles[] = ['url' => $makerUrl.'?section=markets'.(($visitor ?? false) ? '&visitor=1' : ''), 'src' => $visual['src'], 'label' => 'Markets', 'icon' => 'M5 5h14v15H5zM5 10h14M9 3v4m6-4v4'];
        }
    }
    if ($spotlight && (!$spotlight->youtubeFilm() || !$featureItem)) {
        $tiles[] = ['url' => route('marketplace.public.watch.show', $spotlight->id), 'src' => route('marketplace.public.watch.poster', $spotlight->id), 'label' => 'Watch', 'icon' => 'M7 4v16l13-8z'];
    }
    if ($featureItem && $featureItem['photo_url'] && count($tiles) < 3) {
        $tiles[] = ['url' => route('marketplace.public.shop.good', [$featureItem['maker_slug'], $featureItem['slug']]), 'src' => $featureItem['photo_url'], 'label' => $featureItem['title'], 'icon' => 'M5 8h14l1 13H4zM8 10V7a4 4 0 1 1 8 0v3'];
    }
@endphp
@if($nextAppearance['booth'] ?? null)
    <aside class="mm-next-appearance" aria-label="Next market">
        @if($nextPhoto)<img src="{{ $nextPhoto['src'] }}" alt="{{ $nextPhoto['alt'] }}" width="72" height="72">@endif
        <div>
            <small>Next market</small>
            <h2>{{ $nextDate->name }}</h2>
            <time datetime="{{ $nextDate->starts_at->toIso8601String() }}">{{ $nextDate->dateLabel() }}</time>
            @if(isset($nextPhoto['credit']))
                <small>@include('marketplace.partials.event-credit', ['cover' => $nextPhoto])</small>
            @endif
        </div>
        <a class="button" href="{{ $nextAppearance['url'] }}">Find {{ $nextAppearance['booth'] }}</a>
    </aside>
@endif
@if(count($tiles) > 1 || (($nextAppearance['booth'] ?? null) && $tiles))
    <nav aria-label="Maker highlights" class="mm-highlights">
        @foreach($tiles as $tile)
            <a href="{{ $tile['url'] }}">
                <img src="{{ $tile['src'] }}" alt="" width="520" height="420">
                <span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $tile['icon'] }}"/></svg>{{ $tile['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
@pushOnce('scripts', 'mm-profile-menus')
<script type="module">
    const about = document.getElementById('maker-story');
    const reveal = () => { if (about && location.hash === '#maker-story') about.open = true; };
    reveal();
    window.addEventListener('hashchange', reveal);
    document.querySelector('a[href="#maker-story"]')?.addEventListener('click', () => { if (about) about.open = true; });
</script>
@endPushOnce
