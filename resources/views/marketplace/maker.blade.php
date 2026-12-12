@extends('marketplace.layout')
@section('title', $maker->name)
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
@php
    $photos = app(\App\Services\Marketplace\MakerProfile::class)->photos($maker);
    $portrait = $channelArt ? $channelArt.'-avatar.webp' : $maker->image_url;
    $cover = app(\App\Services\Marketplace\MakerProfile::class)->coverImage($maker) ?? ($storeGoods->first()['photo_url'] ?? null);
    $picturedProducts = $listings->getCollection()->filter(fn ($product) => !empty($product->images[0]))->take(6);
    $communityUrl = route('marketplace.public.community.index', ['maker' => $maker->slug]);
@endphp
<article class="mm-profile">
    <header class="mm-profile-header">
        <div class="mm-profile-cover">@if($cover)<img src="{{ $cover }}" alt="" fetchpriority="high" width="1280" height="360">@endif</div>
        <div class="mm-profile-identity">
            @if($portrait)<img class="mm-profile-avatar" src="{{ $portrait }}" alt="" width="100" height="100">@else<span class="mm-profile-avatar" aria-hidden="true">{{ mb_substr($maker->name, 0, 1) }}</span>@endif
            <h1>{{ $maker->name }}</h1>
            @if(filled($bio['location'] ?? null))<p class="mm-profile-location">{{ $bio['location'] }}</p>@endif
            @if($maker->story)<p class="mm-profile-intro">{{ Str::limit($maker->story, 220) }}</p>@endif
            <div class="mm-profile-actions">
                @if($identity)
                    <form method="post" action="{{ route('marketplace.public.maker.follow', $maker->slug) }}">@csrf
                        <input type="hidden" name="following" value="{{ $isFollowing ? 0 : 1 }}">
                        <button class="button {{ $isFollowing ? 'secondary' : '' }}">{{ $isFollowing ? 'Unfollow maker' : 'Follow maker' }}</button>
                    </form>
                    @if($isFollowing)<a class="button secondary" href="{{ route('marketplace.public.account.maker-messages', $maker->id) }}">Message maker</a>@endif
                @else
                    <a class="button" href="{{ route('marketplace.public.join', ['maker' => $maker->slug, 'follow' => 1]) }}" aria-label="Sign in to follow {{ $maker->name }}">Follow maker</a>
                @endif
                @if($identity)
                    @if(\Illuminate\Support\Facades\DB::table('marketplace_alert_subscriptions')->where(['maker_id'=>$maker->id,'identity_id'=>$identity->id])->exists())
                        <a class="text-link" href="{{ route('marketplace.public.plus.preferences') }}">Manage event alerts</a>
                    @else
                        <form method="post" action="{{ route('marketplace.public.plus.subscribe',$maker->id) }}">@csrf<button class="button secondary">Get event alerts</button><small>Market Monday · Weekly email about upcoming markets{{ app(\App\Services\Marketplace\MakerPlus::class)->digestReady() ? '' : ' when the pilot opens' }}</small></form>
                    @endif
                @else
                    <a class="text-link" href="{{ route('marketplace.public.join',['maker'=>$maker->slug,'role'=>'customer']) }}">Sign in for event alerts</a>
                @endif
                @if($listings->total() || $storeGoods->isNotEmpty() || $storeProducts->total() || ! empty($everbranchCollection))
                    <a class="button secondary" href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'products']) }}">Shop products</a>
                @endif
                <details class="mm-profile-more mm-profile-share" data-share-post><summary>Share profile</summary><div><label>Profile link<input readonly type="url" value="{{ route('marketplace.public.maker', $maker->slug) }}"></label>
                    <button type="button" hidden data-title="{{ $maker->name }}">Share link</button><small role="status"></small>
                </div></details>
                @if($identity)<details class="mm-profile-more"><summary>More<span class="sr-only"> profile actions</span></summary><div>
                    <a href="{{ route('marketplace.public.makers') }}">Maker directory</a>
                        <form method="post" action="{{ route('marketplace.public.account.top-eight.maker', $maker->slug) }}">@csrf
                            <input type="hidden" name="action" value="{{ $inTopEight ? 'remove' : 'add' }}">
                            <button>{{ $inTopEight ? 'Remove from Top 8' : 'Add to Top 8' }}</button>
                        </form><a href="{{ route('marketplace.public.account.favorites') }}">Your Top 8</a>
                </div></details>@endif
            </div>
        </div>
        <nav class="mm-profile-nav" aria-label="Profile sections">
            @foreach(['overview' => 'Overview', 'products' => 'Products', 'markets' => 'Markets'] as $key => $label)
                <a href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, ...($key === 'overview' ? [] : ['section' => $key])]) }}" @if($section === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </header>
    <div class="mm-profile-columns mm-profile-view-{{ $section }}">
        <div class="mm-profile-main">
            @if($section === 'overview')
            @include('marketplace.videos.live')
            <section class="mm-profile-panel" id="maker-posts">
                <div class="mm-profile-section-title"><h2>Posts</h2><a href="{{ $communityUrl }}">View all posts</a></div>
                @foreach($posts as $entry)@include('marketplace.community.entry', ['viewer' => $identity])@endforeach
                @if($posts->isEmpty() && $videos->isNotEmpty())
                    @php($latest = $videos->first())
                    @include('marketplace.videos.media', ['video' => $latest])
                    <h3><a href="{{ route('marketplace.public.watch.show', $latest->id) }}">{{ $latest->title }}</a></h3>
                @elseif($posts->isEmpty() && $storeGoods->isNotEmpty())
                    @php($featured = $storeGoods->first())
                    <a class="mm-profile-feature" href="{{ route('marketplace.public.shop.good', [$featured['maker_slug'], $featured['slug']]) }}">
                        <img loading="lazy" src="{{ $featured['photo_url'] }}" @if($featured['photo_srcset']) srcset="{{ $featured['photo_srcset'] }}" sizes="(max-width: 760px) 90vw, 620px" @endif alt="{{ $featured['title'] }}">
                        <span><small>From the shop</small><strong>{{ $featured['title'] }}</strong></span>
                    </a>
                @elseif($posts->isEmpty())
                    <p class="mm-profile-empty">{{ $maker->name }} hasn’t shared any posts yet.</p>
                @endif
            </section>
            @endif
            @if($section === 'products' || $section === 'overview')
            <section class="mm-profile-panel" id="maker-goods"><div class="mm-profile-section-title"><h2>Products</h2>@if($section === 'overview')<a href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'products']) }}">All products</a>@endif</div>
                @if($listings->isNotEmpty() || $storeGoods->isNotEmpty())
                    <div class="market-product-grid">
                        @foreach(($section === 'products' ? $listings : $listings->getCollection()->take(3)) as $listing)@include('marketplace.partials.card')@endforeach
                        @foreach(($section === 'products' ? $storeGoods : $storeGoods->take(max(0, 3 - $listings->count()))) as $item)@include('marketplace.partials.editorial-shop-card')@endforeach
                    </div>
                    @if($section === 'products'){{ $listings->links('marketplace.partials.pagination') }}@endif
                @elseif(! $storeProducts->total() && empty($everbranchCollection))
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
            </section>
            @include('marketplace.partials.store-products')
            @endif
            @if($section === 'markets')@include('marketplace.partials.maker-appearances')@endif
            @if($section === 'overview' && ($photos || $picturedProducts->isNotEmpty() || $storeGoods->isNotEmpty()))
                <section id="maker-photos" class="mm-profile-panel"><h2>Photos</h2><div class="mm-profile-photos">
                    @foreach($photos as $id => $caption)
                        <figure><a href="{{ route('marketplace.public.maker.photo', [$maker->slug, $id]) }}"><img src="{{ route('marketplace.public.maker.photo', [$maker->slug, $id]) }}" loading="lazy" alt="{{ $caption }}"></a><figcaption>{{ $caption }}</figcaption></figure>
                    @endforeach
                    @foreach($picturedProducts as $product)
                        <a href="{{ route('marketplace.public.product', $product->slug) }}"><img src="{{ $product->images[0] }}" loading="lazy" alt="{{ $product->title }}"></a>
                    @endforeach
                    @foreach($storeGoods->take(max(0, 6 - count($photos) - $picturedProducts->count())) as $good)
                        <a href="{{ route('marketplace.public.shop.good', [$good['maker_slug'], $good['slug']]) }}"><img src="{{ $good['photo_url'] }}" @if($good['photo_srcset']) srcset="{{ $good['photo_srcset'] }}" sizes="(max-width: 700px) 28vw, 175px" @endif loading="lazy" alt="{{ $good['title'] }}"></a>
                    @endforeach
                </div></section>
            @endif
            @if($section === 'overview' && $videos->isNotEmpty())
                <section id="maker-videos" class="mm-profile-panel"><div class="mm-profile-section-title"><h2>Videos</h2><a href="{{ route('marketplace.public.watch', ['maker' => $maker->slug]) }}" aria-label="Watch {{ $maker->name }}">All videos</a></div>
                    <div class="mm-profile-videos">@foreach($videos as $video)
                        <div>@include('marketplace.videos.media')<a href="{{ route('marketplace.public.watch.show', $video->id) }}"><strong>{{ $video->title }}</strong></a></div>
                    @endforeach</div>
                </section>
            @endif
        </div>
        @if($section === 'overview')<div class="mm-profile-side">
            @include('marketplace.social.maker-summary')
            @include('marketplace.partials.public-maker-story')
            @include('marketplace.partials.maker-people')
            @include('marketplace.partials.maker-appearances')
        </div>@endif
    </div>
    @if($identity)
        @include('marketplace.social.report', ['reportKind' => 'maker', 'reportId' => $maker->id])
    @else
        <a class="text-link" href="{{ route('marketplace.public.account') }}">Sign in to report this business</a>
    @endif
</article>
@endsection
