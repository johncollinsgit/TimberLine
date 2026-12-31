<section class="shop-heroes" aria-label="Shop by collection">
    <a class="shop-tile main-pick" href="#all-products" @if($weekend->isNotEmpty()) data-day-open="day-weekend" @endif>
        <img alt="" fetchpriority="high" src="{{ $weekend->first()['photo'] ?? $art.'market.webp' }}">
        <span class="shop-eyebrow">Weekend picks</span>
        <h1>@if($morning->isNotEmpty())Slow<br>mornings @else Shop local makers @endif</h1>
        <span class="shop-pill">{{ $weekend->isNotEmpty() ? 'Shop collection' : 'All products' }}</span>
    </a>
    @if($gift)
        <a class="shop-tile" href="{{ route('marketplace.public.shop', ['budget'=>25]) }}">
            <img alt="" src="{{ $gift['photo'] }}"><span>Gifts up to $25</span>
        </a>
    @else
        <a class="shop-tile" href="#all-products" data-day-open="day-gifts">
            <img alt="" src="{{ $photos->first()['photo'] ?? $art.'market.webp' }}"><span>Gift finder</span>
        </a>
    @endif
    <a class="shop-tile" href="{{ route('marketplace.public.makers') }}">
        <img alt="" src="{{ $art }}market.webp"><span>Meet the makers</span>
    </a>
</section>
