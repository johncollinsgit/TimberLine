<article class="shop-maker-card">
    @include('marketplace.partials.shop-product-tile', [
        'tile' => ['url' => route('marketplace.public.product', $listing->slug), 'title' => $cardTitle ?? $listing->title,
            'photo' => $listing->images[0] ?? null, 'price' => $listing->price_cents],
        'slug' => $listing->maker->slug, 'name' => $listing->maker->name, 'avatar' => $listing->maker->avatarUrl(),
    ])
</article>
