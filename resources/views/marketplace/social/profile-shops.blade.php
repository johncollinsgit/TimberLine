<section class="sp-feed" id="shop" aria-label="Shops">
    @foreach($profileShops as $maker)
        <section class="sp-card sp-shop">
            <a class="sp-shop-name" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                @include('marketplace.partials.craft-avatar')
                <span>
                    <strong>{{ $maker->name }}</strong>
                    @isset($plusShops[$maker->id])
                        @include('marketplace.partials.maker-plus-badge')
                    @endisset
                    @if($maker->city)<small>{{ $maker->city }}</small>@endif
                </span>
                @include('marketplace.partials.maker-glyph',['glyph'=>'next'])
            </a>
            @if($maker->listings->isNotEmpty())
                <div class="sp-shelf">
                    @foreach($maker->listings as $product)
                        <a href="{{ route('marketplace.public.product', $product->slug) }}">
                            @if(!empty($product->images[0]))
                                <img loading="lazy" src="{{ $product->images[0] }}" alt="">
                            @else
                                @include('marketplace.partials.craft-avatar')
                            @endif
                            <strong>{{ $product->title }}</strong>
                            <span>&#36;{{ number_format($product->price_cents / 100, 2) }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
            <div class="sp-buttons">
                <a class="button compact" href="{{ route('marketplace.public.maker',$maker->slug) }}">Visit shop</a>
                @if($editing)
                    <a class="button compact secondary" href="{{ route('marketplace.public.maker.update', $maker->id) }}">New shop post</a>
                @elseif(!$ownProfile && $viewer && !$viewerFollowingIds->contains($maker->id))
                    <form method="post" action="{{ route('marketplace.public.maker.follow',$maker->slug) }}">
                        @csrf
                        <button class="button compact secondary" name="following" value="1">Follow shop</button>
                    </form>
                @elseif(!$ownProfile && $viewer)
                    <span>Following</span>
                @endif
            </div>
        </section>
    @endforeach
</section>
