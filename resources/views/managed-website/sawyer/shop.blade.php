@php
    $mediaUrls = app(\App\Services\ManagedWebsite\WebsiteMediaUrls::class);
@endphp
<section class="sn-hero"><div class="sn-hero-copy"><span class="sn-eyebrow">Made in South Carolina</span><h1 class="sn-title">Feel good in your skin.</h1><p class="sn-copy">Natural skincare made with intention on the Sawyer homestead. Find your new daily favorites, from aluminum-free deodorant to nourishing face care.</p><a class="sn-btn" href="#collection" style="align-self:flex-start">Explore the collection </a></div><div class="sn-hero-image"><img src="/images/sawyer-naturals/57b6a4_7b967617417e452dbaa4841c5bff29d0~mv2.webp" alt="Sawyer Naturals skincare collection arranged on a shelf"></div></section>
<section class="sn-wrap" id="collection">
    <div class="sn-section-head"><div><span class="sn-eyebrow">The collection</span><h2>{{ $selectedCollection?->title ?: ($category === 'all' ? 'Care for every day.' : str($category)->replace('-', ' ')->title()) }}</h2></div></div>
    <nav class="sn-chips" aria-label="Product categories">
        @foreach(['all' => 'Shop all', 'deodorant' => 'Deodorant', 'face-care' => 'Face care', 'soaps' => 'Soaps', 'beards' => 'Beards', 'scrubs-butters' => 'Scrubs & butters', 'apparel' => 'Apparel', 'gift-cards' => 'Gift cards'] as $key => $label)
            <a class="sn-chip {{ $category === $key ? 'active' : '' }}" @if($category === $key) aria-current="page" @endif href="{{ (($storePreview ?? false) ? route('managed-website.preview.shop', array_filter(['tenant' => $site->tenant->slug, 'category' => $key === 'all' ? '' : $key, 'q' => $search, 'collection' => $collection], fn ($value) => $value !== '')) : route('managed-website.store.index', array_filter(['category' => $key === 'all' ? '' : $key, 'q' => $search, 'collection' => $collection], fn ($value) => $value !== ''))) }}">{{ $label }}</a>
        @endforeach
    </nav>
    @include('managed-website.storefront-filters')
    <div class="sn-grid">
        @forelse($products as $product)
            @php
                $photo = $mediaUrls->forSite($site, data_get($product->media, '0'));
                $gift = in_array('gift-cards', (array) data_get($product->service_details, 'categories', []), true);
                $sellable = $product->variants->filter(fn ($variant) => $variant->storefrontMaximum($product->track_inventory) > 0);
                $variant = ($sellable->isNotEmpty() ? $sellable : $product->variants)->sortBy('price_cents')->first();
            @endphp
            <article class="sn-card">
                <a @class(['sn-card-image', 'sn-card-image--empty' => !$gift && !$photo]) href="{{ ($productUrls[$product->id] ?? (($storePreview ?? false) ? route('managed-website.preview.product', ['product' => $product->id, 'tenant' => $tenant->slug]) : route('managed-website.store.products.show', ['handle' => $product->handle]))) }}">
                    @if($photo)<img loading="lazy" src="{{ $photo }}" alt="{{ $product->title }}">@elseif($gift)<span class="sn-gift-art"><span>Sawyer Naturals</span><strong>A little care<br>goes a long way.</strong><small>eGift Card</small></span>@else<span>{{ $product->title }}</span>@endif
                </a>
                @if($sellable->isEmpty())<span class="sn-card-badge">{{ in_array('gift-cards', (array) data_get($product->service_details, 'categories', []), true) ? 'Coming soon' : 'Sold out' }}</span>@elseif($variant?->compare_at_price_cents && $variant->compare_at_price_cents > $variant->price_cents)<span class="sn-card-badge">Sale</span>@endif
                <div class="sn-card-text">
                    <p>{{ str(data_get($product->service_details, 'categories.0', 'Natural skincare'))->replace('-', ' ')->title() }}</p>
                    <a href="{{ ($productUrls[$product->id] ?? (($storePreview ?? false) ? route('managed-website.preview.product', ['product' => $product->id, 'tenant' => $tenant->slug]) : route('managed-website.store.products.show', ['handle' => $product->handle]))) }}"><h3>{{ $product->title }}</h3></a>
                    @if($product->product_type === 'quote')<strong>Request a quote</strong>@elseif($variant)<strong>{{ $product->variants->count() > 1 ? 'From ' : '' }}${{ number_format($variant->price_cents / 100, 2) }}</strong>@if($variant->compare_at_price_cents > $variant->price_cents)<span class="sn-old">${{ number_format($variant->compare_at_price_cents / 100, 2) }}</span>@endif @endif
                </div>
            </article>
        @empty
            <p class="sn-copy">No products match. Try another category, collection or search.</p>
        @endforelse
    </div>
    @include('managed-website.storefront-pagination')
</section>
<section class="sn-wrap" style="margin-top:90px"><div style="display:grid;grid-template-columns:1fr 1fr;background:#e8eee5"><img src="/images/sawyer-naturals/57b6a4_f4652bc6caf94ba7b4cbd07de0e3707f~mv2.webp" alt="Handmade Sawyer Naturals soaps" style="width:100%;height:100%;min-height:260px;object-fit:cover"><div style="padding:clamp(30px,5vw,70px)"><span class="sn-eyebrow">From our homestead</span><h2 style="font:500 clamp(28px,3vw,43px) var(--serif);line-height:1.15;margin:12px 0">Thoughtful care, from the first ingredient.</h2><p class="sn-copy">We use essential oils instead of perfume or synthetic fragrance and craft every product in Upstate South Carolina.</p><a class="sn-btn sn-btn-light" href="/about">Our story</a></div></div></section>
