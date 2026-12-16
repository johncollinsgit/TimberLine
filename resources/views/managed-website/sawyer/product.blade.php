@php
    $mediaUrls = app(\App\Services\ManagedWebsite\WebsiteMediaUrls::class);
    $photos = collect($product->media ?? [])->map(fn ($url) => $mediaUrls->forSite($site, $url))->filter()->values();
    $gift = in_array('gift-cards', (array) data_get($product->service_details, 'categories', []), true);
@endphp
<div class="sn-wrap">
    <div class="sn-breadcrumb"><a href="{{ $homeUrl ?? '/' }}">Home</a> / <a href="{{ ($shopUrl ?? route('managed-website.store.index')) }}">Shop</a> / {{ $product->title }}</div>
    <div @class(['sn-product', 'sn-product--text' => !$gift && $photos->isEmpty()])>
        @if($photos->isNotEmpty() || $gift)
        <div>
            <div class="sn-product-main">
                @if($photos->isNotEmpty())<img src="{{ $photos->first() }}" alt="{{ data_get($product->service_details, 'image_alt') ?: $product->title }}">@else<span class="sn-gift-art"><span>Sawyer Naturals</span><strong>A little care<br>goes a long way.</strong><small>eGift Card</small></span>@endif
            </div>
            @if($photos->count() > 1)<div class="sn-product-thumbs">@foreach($photos->slice(1, 4) as $image)<img loading="lazy" src="{{ $image }}" alt="Additional view of {{ $product->title }}">@endforeach</div>@endif
        </div>
        @endif
        <div class="sn-product-details">
            <span class="sn-eyebrow">Made on the homestead</span><h1>{{ $product->title }}</h1>
            <p class="sn-copy">{{ $product->description }}</p>
            @if($product->product_type === 'quote')
                @include('managed-website.quote-request')
            @else
                @include('managed-website.variant-picker', ['design' => 'sawyer'])
            @endif
            @if(! ($storePreview ?? false) && $product->product_type === 'physical')
                @include('managed-website.store-wishlist')
                @includeIf('managed-website.store-reviews')
            @endif
            <details class="sn-product-info"><summary>Our ingredient promise</summary><p class="sn-copy">Sawyer Naturals uses essential oils and avoids perfumes or synthetic fragrances.</p></details>
            <details class="sn-product-info"><summary>Returns & exchanges</summary><p class="sn-copy">Unopened and unused full-size products may be returned or exchanged. Contact sawyernaturals@gmail.com within 14 days of delivery.</p></details>
        </div>
    </div>
</div>
