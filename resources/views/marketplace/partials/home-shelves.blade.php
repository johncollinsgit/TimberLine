@php
    $search = $term !== '' ? ['q' => $term] : [];
    $hasProducts = $products->isNotEmpty();
@endphp
@if($hasProducts)
    @component('marketplace.partials.home-shelf', ['key' => 'products', 'label' => $search ? 'Products' : 'Fresh from the makers', 'url' => route('marketplace.public.shop', $search)])
        @foreach($products as $card)
            @if($card['kind'] === 'ad')
                @include('marketplace.partials.home-local-ad', ['placement' => $card['item']])
            @elseif($card['kind'] === 'showcase')
                @include('marketplace.partials.showcase-card')
            @elseif($card['kind'] === 'listing')
                @php($listing = $card['item'])
                <article class="shop-maker-card" id="home-listing-{{ $listing->id }}">
                    @include('marketplace.partials.shop-product-tile', [
                        'tile' => ['url' => route('marketplace.public.product', $listing->slug), 'title' => $listing->title,
                            'photo' => $listing->images[0] ?? null, 'price' => $listing->price_cents],
                        'slug' => $listing->maker->slug, 'name' => $listing->maker->name, 'avatar' => $listing->maker->avatarUrl(),
                    ])
                    @if($identity)
                        @php($saved = $savedListings->contains($listing->id))
                        <form class="shop-save-form" action="{{ route('marketplace.public.product.preference', [$listing->slug, 'saved']) }}" method="post">
                            @csrf
                            <input type="hidden" name="from" value="home">
                            <input type="hidden" name="find" value="{{ $term }}">
                            @if(!$search)
                                <input type="hidden" name="home_turn" value="{{ session('marketplace_home_turn') }}">
                            @endif
                            <input type="hidden" name="selected" value="{{ $saved ? 0 : 1 }}">
                            <button class="shop-save-action" aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="Save {{ $listing->title }}">Save</button>
                        </form>
                    @else
                        <a class="shop-save-action" href="{{ route('marketplace.public.account') }}" aria-label="Sign in to save {{ $listing->title }}">Sign in to save</a>
                    @endif
                </article>
            @elseif($card['kind'] === 'store')
                @php($product = $card['item'])
                @php($variant = $product['selected'])
                <article class="shop-maker-card">
                    @include('marketplace.partials.shop-product-tile', [
                        'tile' => ['url' => $search ? route('marketplace.public.shop', $search).'#'.$product['anchor'] : route('marketplace.public.selected-catalog.visit', $variant->id), 'title' => $variant->title,
                            'photo' => $variant->snapshot['photo'] ?? null, 'price' => $variant->snapshot['price_cents'] ?? null,
                            'from' => $product['from'] ?? false],
                        'slug' => $variant->maker->slug, 'name' => $variant->maker->name, 'avatar' => $variant->maker->avatarUrl(),
                    ])
                </article>
            @else
                @php($item = $card['item'])
                <article class="shop-maker-card" @isset($item['preference_id']) id="shop-good-{{ $item['preference_id'] }}" @endisset>
                    @include('marketplace.partials.shop-product-tile', [
                        'tile' => ['url' => route('marketplace.public.shop.good', [$item['maker_slug'], $item['slug']]), 'title' => $item['home_title'] ?? $item['title'],
                            'photo' => $item['photo_url'], 'srcset' => $item['photo_srcset'], 'price' => $item['price_cents'] ?? null,
                            'from' => $item['price_is_from'] ?? false, 'quote' => $item['purchase_mode'] === 'quote'],
                        'slug' => $item['maker_slug'], 'name' => $item['maker_name'], 'avatar' => $item['maker_avatar'],
                    ])
                    @if($item['affiliate'] ?? false)<small>Affiliate link · We may earn a commission.</small>@endif
                    @include('marketplace.partials.save-referral', ['referralSource' => 'home'])
                </article>
            @endif
        @endforeach
    @endcomponent
@endif
@if($markets->isNotEmpty())
    @component('marketplace.partials.home-shelf', ['key' => 'markets', 'label' => 'Upcoming markets', 'url' => route('marketplace.public.markets', $search)])
        @foreach($markets as $market)
            @include('marketplace.partials.market-square')
        @endforeach
    @endcomponent
@endif
@if($videos->isNotEmpty())
    @component('marketplace.partials.home-shelf', ['key' => 'videos', 'label' => $search ? 'Videos' : 'Watch the makers', 'url' => route('marketplace.public.watch', $search)])
        @foreach($videos as $clip)
            <a class="home-video" href="{{ route('marketplace.public.watch.show', $clip->id) }}" @if($basketPreview ?? false) data-watch-card id="home-clip-{{ $clip->id }}" @endif>
                @php($poster = route('marketplace.public.watch.poster', $clip->id))
                <span class="home-video-poster">
                    @if($basketPreview ?? false)
                        <img class="home-video-backdrop" src="{{ $poster }}" loading="lazy" alt="" aria-hidden="true">
                    @endif
                    <img src="{{ $poster }}" width="480" height="270" loading="lazy" alt="">
                </span>
                <strong>{{ $clip->title }}</strong>
                <span>{{ $clip->maker->name }}</span>
            </a>
        @endforeach
    @endcomponent
@endif
@if($makers->isNotEmpty())
    @component('marketplace.partials.home-shelf', ['key' => 'makers', 'label' => $search ? 'Makers' : 'Meet your neighbors', 'url' => route('marketplace.public.makers', $search)])
        @foreach($makers as $maker)
            <a class="home-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                @if(!$maker->avatarUrl() && config('marketplace-makers.'.$maker->slug.'.clips') && \App\Services\Marketplace\MakerFeatures::visible($maker, $identity))
                    <img class="craft-avatar" src="{{ \App\Services\Marketplace\MakerFeatures::artwork($maker,'logo.webp') }}" alt="" width="44" height="44" loading="lazy">
                @elseif(!$maker->avatarUrl() && ($work = config('marketplace-makers.'.$maker->slug.'.welcome_photo')) && !config('marketplace-makers.'.$maker->slug.'.clips'))
                    <img class="craft-avatar" src="{{ $work }}" alt="" width="44" height="44" loading="lazy">
                @else
                    @include('marketplace.partials.craft-avatar')
                @endif
                <span><strong>{{ $maker->name }}</strong>{{ $maker->city }}</span>
            </a>
        @endforeach
    @endcomponent
@endif
@if($search && !$hasProducts && $markets->isEmpty() && $makers->isEmpty() && $videos->isEmpty())
    <p>No matches yet. Try a product name, maker or town.</p>
@endif
