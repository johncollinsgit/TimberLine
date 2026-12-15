<?php

beforeEach(function (): void {
    $this->withoutVite();
});

test('Everbranch brand assets are configured and available', function (): void {
    $assets = (array) config('everbranch.brand_assets');

    expect((string) ($assets['cache_tag'] ?? ''))->toMatch('/^eb\d+$/')
        ->and($assets['mark'] ?? null)->toBe('brand/everbranch-mark.svg')
        ->and($assets['lockup'] ?? null)->toBe('brand/everbranch-lockup.svg')
        ->and($assets['auth'] ?? null)->toBe('brand/everbranch-auth.svg')
        ->and($assets['favicon_svg'] ?? null)->toBe('brand/everbranch-favicon.svg')
        ->and($assets['og_image'] ?? null)->toBe('og-image-v2.png');

    foreach ([
        'public/brand/everbranch-mark.png',
        'public/brand/everbranch-mark.svg',
        'public/brand/everbranch-lockup.svg',
        'public/brand/everbranch-auth.svg',
        'public/brand/everbranch-lockup.png',
        'public/brand/everbranch-lockup-light.png',
        'public/brand/everbranch-wordmark.svg',
        'public/brand/everbranch-favicon.svg',
        'public/favicon.png',
        'public/favicon.ico',
        'public/apple-touch-icon.png',
        'public/og-image.png',
        'public/og-image-v2.png',
    ] as $path) {
        expect(file_exists(base_path($path)))->toBeTrue();
    }

    $master = file_get_contents(public_path($assets['lockup']));
    expect($master)->toContain('id="lettering"')->not->toContain('<text');
    foreach ([$assets['auth'], 'field/brand/everbranch-lockup.svg'] as $copy) {
        expect(file_get_contents(public_path($copy)))->toBe($master);
    }

    foreach ([
        'public/brand/forestry-backstage-mark.svg',
        'public/brand/forestry-backstage-lockup.svg',
        'public/brand/forestry-backstage-auth.svg',
        'public/brand/forestry-backstage-favicon.svg',
        'public/brand/forestry-backstage-intro-tree.png',
    ] as $path) {
        expect(file_exists(base_path($path)))->toBeFalse();
    }
});

test('public and auth surfaces render Everbranch logo assets and refreshed metadata', function (): void {
    $cacheTag = (string) config('everbranch.brand_assets.cache_tag');

    $this->get(route('platform.promo'))
        ->assertOk()
        ->assertSee('brand/everbranch-lockup.svg?v='.$cacheTag, false)
        ->assertSee('brand/everbranch-mark.svg?v='.$cacheTag, false)
        ->assertSee('brand/everbranch-favicon.svg?v='.$cacheTag, false)
        ->assertSee('<title>Everbranch | A development partner who gets to know your business.</title>', false)
        ->assertSee('Custom software, websites and automation built around your people, your needs and the way you work.', false)
        ->assertSee('brand/everbranch-share-watercolor-v1.png?v='.$cacheTag, false)
        ->assertSee('<meta property="og:image:width" content="1734">', false)
        ->assertSee('<meta property="og:image:height" content="907">', false)
        ->assertDontSee('og-image-v2.png?v='.$cacheTag, false)
        ->assertDontSee('brand/forestry-backstage-lockup.svg?v=fb2', false);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('brand/everbranch-auth.svg?v='.$cacheTag, false)
        ->assertDontSee('#svgView(', false)
        ->assertSee('brand/everbranch-favicon.svg?v='.$cacheTag, false)
        ->assertSee('og-image-v2.png?v='.$cacheTag, false)
        ->assertDontSee('brand/forestry-backstage-auth.svg?v=fb2', false);

    $shareImage = getimagesize(public_path('brand/everbranch-share-watercolor-v1.png'));
    expect($shareImage)->not->toBeFalse()
        ->and($shareImage[0])->toBe(1734)
        ->and($shareImage[1])->toBe(907);
});

test('shared logo components use config backed Everbranch assets', function (): void {
    $cacheTag = (string) config('everbranch.brand_assets.cache_tag');
    $logo = trim((string) $this->blade('<x-app-logo />'));
    $icon = trim((string) $this->blade('<x-app-logo-icon class="size-8" />'));
    $reviewEmail = (string) file_get_contents(resource_path('views/emails/product-review-submitted.blade.php'));

    expect($logo)->toContain('brand/everbranch-lockup.svg?v='.$cacheTag)
        ->and($logo)->toContain('Everbranch')
        ->and($icon)->toContain('brand/everbranch-mark.svg?v='.$cacheTag)
        ->and($icon)->not->toContain('brand/forestry-backstage-mark.svg')
        ->and($reviewEmail)->toContain("config('everbranch.product_name', 'Everbranch')")
        ->and($reviewEmail)->not->toContain("'Forestry Backstage'");
});

test('Shopify app identity remains Modern Forestry Backstage during brand asset rollout', function (): void {
    $toml = (string) file_get_contents(base_path('shopify.app.toml'));

    expect($toml)->toContain('name = "Modern Forestry Backstage"')
        ->and($toml)->toContain('handle = "modernforestrybackstage"')
        ->and($toml)->not->toContain('name = "Everbranch"');
});
