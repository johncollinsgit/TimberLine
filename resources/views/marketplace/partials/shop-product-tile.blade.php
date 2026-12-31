@if($tile['url'])
    <a class="shop-product-link" href="{{ $tile['url'] }}">
@else
    <div class="shop-product-link">
@endif
    <div class="shop-maker-photo">
        @if(filled($tile['photo']))
            <img src="{{ $tile['photo'] }}" alt="{{ $tile['alt'] ?? '' }}" loading="lazy" width="440" height="440"
                @if(!empty($tile['srcset'])) srcset="{{ $tile['srcset'] }}" sizes="(max-width: 580px) 44vw, (max-width: 780px) 30vw, (max-width: 1400px) 23vw, 330px" @endif>
        @else
            <img class="shop-card-mark" src="{{ (($basketPreview ?? false) ? $marketBrand::mark() : '/images/marketplace/markets-makers-mark.png?v=tent') }}" alt="" width="76" height="76">
        @endif
    </div>
    <h3>{{ $tile['title'] }}</h3>
    @if(!empty($tile['caption']))
        <p class="shop-price">{{ $tile['caption'] }}</p>
    @elseif(!empty($tile['quote']))
        <p class="shop-price">Request a quote</p>
    @elseif(isset($tile['price']))
        <p class="shop-price">{{ !empty($tile['from']) ? 'From ' : '' }}${{ number_format($tile['price'] / 100, 2) }}</p>
    @endif
@if($tile['url'])
    </a>
@else
    </div>
@endif
<a class="shop-maker-icon" href="{{ route('marketplace.public.maker', ['slug'=>$slug, ...(($visitor ?? false) ? ['visitor'=>1] : [])]) }}" aria-label="Visit {{ $name }}" title="{{ $name }}">
    @if(($basketPreview ?? false) && ($basketShop ?? false))
        @include('marketplace.partials.maker-glyph', ['glyph' => 'markets'])
        {{ $name }}
    @elseif($avatar)
        <img src="{{ $avatar }}" alt="" width="28" height="28" loading="lazy">
    @else
        <span aria-hidden="true">{{ mb_substr($name, 0, 1) }}</span>
    @endif
</a>
