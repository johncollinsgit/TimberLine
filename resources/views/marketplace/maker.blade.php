@extends('marketplace.layout')
@section('title', $maker->name)
@php
    $features = \App\Services\Marketplace\MakerFeatures::products($maker, $identity);
    $cover = app(\App\Services\Marketplace\MakerProfile::class)->shopBanner($maker, (bool) $features, $storeGoods->first()['photo_url'] ?? $listings->first()?->images[0] ?? null);
@endphp
@section('public-share')
    @include('marketplace.partials.share-preview', ['share' => [
        'title' => $maker->name, 'description' => filled($maker->story) ? $maker->story : 'Meet the maker and explore their shop.',
        'url' => route('marketplace.public.maker', $maker->slug), 'images' => [$cover, $maker->image_url],
    ]])
@endsection
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
@php
    $photos = app(\App\Services\Marketplace\MakerProfile::class)->photos($maker);
    $portrait = $channelArt ? $channelArt.'-avatar.webp' : ($maker->image_url ?? ($features ? \App\Services\Marketplace\MakerFeatures::artwork($maker, 'logo.webp') : null));
    $picturedProducts = $listings->getCollection()->filter(fn ($product) => !empty($product->images[0]))->take(6);
    $communityUrl = route('marketplace.public.community.index', ['maker' => $maker->slug]);
    $makerUrl = route('marketplace.public.maker', $maker->slug);
    $portfolio = collect($photos)->map(fn ($caption, $id) => [
        'src' => route('marketplace.public.maker.photo', [$maker->slug, $id]), 'alt' => $caption ?: $maker->name,
    ])->values()->concat(config('marketplace-makers.'.$maker->slug.'.gallery', []))->unique('src')->values();
    $wide = $cover && $cover !== $maker->image_url && ($features || $photos || config('marketplace-makers.'.$maker->slug.'.cover_image'));
    $productArt = $picturedProducts->first()?->images[0] ?? $storeGoods->first()['photo_url'] ?? null;
    $useWindow = $section === 'overview' && ($wide || $productArt) && !$channelArt;
    $windowUrl = $features || $listings->isNotEmpty() || $storeGoods->isNotEmpty() || $storeProducts->total() || !empty($everbranchCollection)
        ? route('marketplace.public.maker', ['slug'=>$maker->slug,'section'=>'products',...($visitor ? ['visitor'=>1] : [])]) : null;
    $showroom = $maker->slug === \App\Services\Marketplace\StaveRise\Showroom::MAKER_SLUG;
    $marketArt = $portfolio->concat($picturedProducts->map(fn ($item) => ['src' => $item->images[0], 'alt' => $item->title]))
        ->concat($storeGoods->where('maker_slug', $maker->slug)->map(fn ($item) => ['src' => $item['photo_url'], 'alt' => $item['title']]))
        ->push(['src' => $cover, 'alt' => $maker->name])->filter(fn ($photo) => filled($photo['src']))->unique('src')->values();
    $alerts = $identity && \Illuminate\Support\Facades\DB::table('marketplace_alert_subscriptions')->where(['maker_id'=>$maker->id,'identity_id'=>$identity->id])->exists();
    $nextDate = $section === 'overview' ? $markets->first() : null;
    $nextAppearance = $nextDate ? \App\Services\Marketplace\EventBooths::appearanceLink($nextDate, $maker->slug, $nextDate->appearance_booth) : null;
    $moreMarkets = ($nextAppearance['booth'] ?? null) ? $markets->slice(1)->values() : $markets;
@endphp
<article class="mm-profile">
    @include('marketplace.partials.repeat-return')
    <header @class(['mm-profile-header', 'has-window'=>$useWindow])>
        @if($useWindow)
            @include('marketplace.partials.shop-window', [
                'frame'=>app(\App\Services\Marketplace\ShopWindow::class)->frame($maker, $wide ? $cover : $productArt, (bool) $wide),
                'shopAction'=>$showroom ? route('marketplace.public.shop.stave-rise') : $windowUrl,
                'shopLabel'=>$showroom ? 'Explore the showroom' : 'Browse products', 'windowPlus'=>$hasMakerPlus,
            ])
        @else
        <div class="mm-profile-cover">@if($cover)<img src="{{ $cover }}" alt="" fetchpriority="high" width="1280" height="360">@endif</div>
        @endif
        <div class="mm-profile-identity">
            @if($portrait || !$useWindow)
            @if($portrait)<img class="mm-profile-avatar" src="{{ $portrait }}" alt="" width="100" height="100">@else<span class="mm-profile-avatar" aria-hidden="true">{{ mb_substr($maker->name, 0, 1) }}</span>@endif
            @endif
            @unless($useWindow)
            <div class="mm-profile-name">
                <div class="mm-profile-title">
                    <h1>{{ $maker->name }}</h1>
                    @includeWhen($hasMakerPlus, 'marketplace.partials.maker-plus-badge')
                </div>
                @if(filled($bio['location'] ?? null))
                    <p class="mm-profile-location"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>{{ $bio['location'] }}</p>
                @endif
            </div>
            @endunless
            <div class="mm-profile-actions">
                @if($identity)
                    <form class="mm-follow" method="post" action="{{ route('marketplace.public.maker.follow', $maker->slug) }}">@csrf
                        <input type="hidden" name="following" value="{{ $isFollowing ? 0 : 1 }}">
                        <button class="button {{ $isFollowing ? 'secondary' : '' }}" aria-label="{{ $isFollowing ? 'Unfollow' : 'Follow' }} {{ $maker->name }}">{{ $isFollowing ? 'Following' : 'Follow' }}</button>
                    </form>
                @else
                    <a class="button mm-follow" href="{{ route('marketplace.public.join', ['maker' => $maker->slug, 'follow' => 1]) }}" aria-label="Sign in to follow {{ $maker->name }}">Follow</a>
                @endif
                @include('marketplace.partials.message-maker')
                <details class="mm-profile-more ms-menu" name="profile-actions">
                    <summary>More<span class="sr-only"> profile actions</span></summary>
                    <div>
                    @if(!$identity)
                        <a href="{{ route('marketplace.public.join',['maker'=>$maker->slug,'role'=>'customer']) }}">Sign in for event alerts</a>
                    @elseif($alerts)
                        <a href="{{ route('marketplace.public.plus.preferences') }}">Manage event alerts</a>
                    @else
                        <strong>Event alerts</strong>
                        <form method="post" action="{{ route('marketplace.public.plus.subscribe',$maker->id) }}">@csrf
                            <small>Market Monday · Weekly email about {{ $maker->name }}’s upcoming markets{{ app(\App\Services\Marketplace\MakerPlus::class)->digestReady() ? '' : ' when the pilot opens' }}</small>
                            <button>Get event alerts</button>
                        </form>
                    @endif

                        <div class="mm-profile-share" data-share-post><label>Share profile<input readonly type="url" value="{{ $makerUrl }}"></label>
                        <button type="button" hidden data-title="{{ $maker->name }}">Share link</button><small role="status"></small>
                    </div>
                        @if($identity)

                        <form method="post" action="{{ route('marketplace.public.account.top-eight.maker', $maker->slug) }}">@csrf
                            <input type="hidden" name="action" value="{{ $inTopEight ? 'remove' : 'add' }}">
                            <input type="hidden" name="shared" value="{{ $sharedTopEight ? 1 : 0 }}">
                            <input type="hidden" name="on_profile" value="{{ $profileTopEight ? 1 : 0 }}">
                            <button>{{ $inTopEight ? 'Remove from Top 8' : ($profileTopEight ? 'Add to public Top 8' : ($sharedTopEight ? 'Add to shared Top 8' : 'Add to Top 8')) }}</button>
                        </form><a href="{{ route('marketplace.public.account.favorites', ['view' => 'makers']) }}">Your Top 8</a>
                        <a href="{{ route('marketplace.public.makers') }}">Maker directory</a>

                        @endif
                    </div>
                </details>
            </div>
        </div>
        <nav class="mm-profile-nav" aria-label="Profile sections">
            @foreach(['overview' => 'Overview', 'products' => 'Products', 'markets' => 'Markets'] as $key => $label)
                <a href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, ...($visitor ? ['visitor'=>1] : []), ...($key === 'overview' ? [] : ['section' => $key])]) }}" @if($section === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </header>
    @push('scripts')
        <script type="module">
            const actions = document.querySelector('.mm-profile-actions');
            const close = (restore) => {
                const open = actions?.querySelector('details[open]');
                if (!open) return;
                open.open = false;
                if (restore) open.querySelector('summary').focus();
            };
            document.addEventListener('click', event => { if (!actions?.contains(event.target)) close(false); });
            document.addEventListener('keydown', event => { if (event.key === 'Escape') close(true); });
        </script>
    @endpush
    @if($section === 'overview')
        @include('marketplace.partials.maker-welcome')
        @include('marketplace.partials.maker-highlights')
    @endif
    <div class="mm-profile-columns mm-profile-view-{{ $section }}">
        <div class="mm-profile-main">
            @if($section === 'overview')
            @include('marketplace.videos.live')
            @if($posts->isNotEmpty())
            <section class="mm-profile-panel" id="maker-posts">
                <div class="mm-profile-section-title"><h2>Posts</h2><a href="{{ $communityUrl }}">View all posts</a></div>
                @php($storyDates = app(\App\Services\Marketplace\StudioStories::class)->feedDates($posts))
                @foreach($posts as $entry)@include('marketplace.community.entry', ['viewer' => $identity])@endforeach
            </section>
            @endif
            @endif
            @if($section === 'products' || $section === 'overview')
            @php($hasShowroom = $maker->slug === \App\Services\Marketplace\StaveRise\Showroom::MAKER_SLUG && $maker->status === 'approved')
            @php($hasCatalog = $features || ($hasShowroom && $section === 'products') || $listings->isNotEmpty() || $storeGoods->isNotEmpty() || !empty($everbranchCollection))
            @if($section === 'products' || $hasCatalog || $storeProducts->total())
            <section class="mm-profile-panel" id="maker-goods"><div class="mm-profile-section-title"><h2>Products</h2>@if($section === 'overview')<a href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'products', ...($visitor ? ['visitor'=>1] : [])]) }}">All products</a>@endif</div>
                @if($hasShowroom && $section === 'products')@include('marketplace.stave-rise.link')@endif
                @if($features)@include('marketplace.videos.feature-grid')@endif
                @if($listings->isNotEmpty() || $storeGoods->isNotEmpty())
                    <div class="market-product-grid">
                        @foreach(($section === 'products' ? $listings : $listings->getCollection()->take(3)) as $listing)@include('marketplace.partials.card')@endforeach
                        @foreach(($section === 'products' ? $storeGoods : $storeGoods->take(max(0, 3 - $listings->count()))) as $item)@include('marketplace.partials.editorial-shop-card')@endforeach
                    </div>
                    @if($section === 'products'){{ $listings->links('marketplace.partials.pagination') }}@endif
                @elseif(! $features && ! $hasShowroom && ! $storeProducts->total() && empty($everbranchCollection))
                    <p>No products listed yet. <a class="text-link" href="{{ route('marketplace.public.shop') }}">Browse the shop</a></p>
                @endif
            @if(! empty($everbranchCollection))
                <div id="everbranch-collection">
                    <h3>{{ $everbranchCollection['title'] }}</h3>
                    @if($everbranchCollection['products']->total())
                        @include('marketplace.partials.everbranch-products', ['products' => $section === 'overview' ? $everbranchCollection['products']->getCollection()->take(3) : $everbranchCollection['products']])
                        @if($section === 'products'){{ $everbranchCollection['products']->fragment('everbranch-collection')->links('marketplace.partials.pagination') }}@endif
                    @else<p>This collection has no public products yet.</p>@endif
                </div>
            @endif
                @include('marketplace.partials.store-products', ['profileOnly' => !$hasCatalog])
            </section>
            @endif
            @endif
            @if($section === 'markets')@include('marketplace.partials.market-tour')@endif
            @if($section === 'overview' && $portfolio->isNotEmpty())
                <section id="maker-photos" class="mm-profile-panel"><h2>Photos</h2><div class="mm-profile-photos">
                    @foreach($portfolio as $photo)
                        <figure>
                            <a data-photo-group="portfolio" data-photo-title="{{ $maker->name }}" data-photo-destination="{{ $communityUrl }}" data-photo-action="Maker posts" href="{{ $photo['src'] }}">
                                <img src="{{ $photo['src'] }}" loading="lazy" alt="{{ $photo['alt'] ?: $maker->name }}">
                            </a>
                            @if($photo['alt'] && $photo['alt'] !== $maker->name)<figcaption>{{ $photo['alt'] }}</figcaption>@endif
                        </figure>
                    @endforeach
                </div></section>
            @endif
            @if($section === 'overview' && $videos->isNotEmpty())
                <section id="maker-videos" class="mm-profile-panel"><div class="mm-profile-section-title"><h2>Videos</h2><a href="{{ route('marketplace.public.watch', ['maker' => $maker->slug]) }}" aria-label="Watch {{ $maker->name }}">All videos</a></div>
                    @foreach(['short' => 'shorts', 'long' => 'films'] as $format => $group)
                        @php($profileVideos = $videos->where('format', $format))
                        @continue($profileVideos->isEmpty())
                        <div class="mm-profile-videos mm-profile-{{ $group }}" role="group" aria-label="{{ $format === 'short' ? 'Clips' : 'Films' }}">
                            @foreach($profileVideos as $video)
                                @php($duration = (int) $video->duration)
                                <a class="mm-profile-video" href="{{ route('marketplace.public.watch.show', $video->id) }}">
                                    <img src="{{ route('marketplace.public.watch.poster', $video->id) }}" loading="lazy"
                                        alt="Watch {{ $video->title }} by {{ $video->maker->name }}">
                                    @if($video->youtubeFilm())<small>On YouTube</small>@endif
                                    @include('marketplace.videos.disclosures')
                                    @if($duration > 0)
                                        <small class="mm-profile-duration">{{ $duration >= 3600 ? gmdate('G:i:s', $duration) : intdiv($duration, 60).gmdate(':s', $duration) }}</small>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </section>
            @endif
        </div>
        @if($section === 'overview')<div class="mm-profile-side">
            @include('marketplace.partials.public-maker-story')
            @include('marketplace.partials.maker-people')
            @if($moreMarkets->isNotEmpty())@include('marketplace.partials.maker-appearances', ['markets' => $moreMarkets])@endif
            @include('marketplace.social.maker-summary')
        </div>@endif
    </div>
    @if($identity)
        @include('marketplace.social.report', ['reportKind' => 'maker', 'reportId' => $maker->id])
    @else
        <a class="text-link" href="{{ route('marketplace.public.account') }}">Sign in to report this business</a>
    @endif
</article>
@endsection
