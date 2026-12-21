<?php

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->withoutVite();
    config([
        'app.url' => 'https://app.theeverbranch.test',
        'marketplace.enabled' => true,
        'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify',
        'marketplace.checkout_enabled' => false,
        'marketplace.basket_design_preview' => true,
        'marketplace_editorial_shop.products' => [],
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->origin = 'https://marketsandmakers.test';
});

it('keeps the review local even with a configured preview flag and preserves existing hosts and sign-in', function () {
    $env = app()->environment();
    try {
        app()->instance('env', 'production');
        $view = view('marketplace.videos.viewer-logo')->render();
        expect($view)->toContain('tent-opening.webp')->not->toContain('basket/cream');
    } finally {
        app()->instance('env', $env);
    }
    config(['marketplace.basket_design_preview' => false]);
    $this->get($this->origin.'/shop?basket_preview=1')->assertOk()
        ->assertSee('markets-makers-wordmark.png')->assertDontSee('data-basket-preview');
    Http::assertNothingSent();
});

it('releases the approved identity only on the verified marketplace with a separate rollback', function () {
    $env = app()->environment();
    try {
        config(['marketplace.basket_design_preview' => false, 'marketplace.host' => 'marketsandmakers.com']);
        app()->instance('env', 'production');
        expect(\App\Services\Marketplace\MarketplaceBrand::live())->toBeTrue()
            ->and(\App\Services\Marketplace\MarketplaceMailBrand::name())->toBe('Maker & Basket')
            ->and(config('marketplace.checkout_enabled'))->toBeFalse();
        expect(view('marketplace.videos.viewer-logo')->render())->toContain('basket/cream');
        expect(view('marketplace.partials.basket-head')->render())->toContain('basket/basket.svg')->not->toContain('noindex');
        expect(view('marketplace.partials.app-head')->render())->toContain('basket/app.webmanifest', 'basket/app-192.png', '/mm-worker.js');
        expect(view('marketplace.partials.share-preview')->render())->toContain('basket/between-saturdays.jpg', 'Maker &amp; Basket');
        $manifest = json_decode(file_get_contents(public_path('images/marketplace/basket/app.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        expect($manifest['name'])->toBe('Maker & Basket')->and($manifest['start_url'])->toBe('/');
        foreach ($manifest['icons'] as $icon) {
            [$w, $h] = getimagesize(public_path('images/marketplace/basket/'.$icon['src']));
            expect($icon['sizes'])->toBe($w.'x'.$h);
        }
        config(['marketplace.basket_brand_live' => false, 'marketplace.basket_design_preview' => true]);
        expect(view('marketplace.videos.viewer-logo')->render())->toContain('tent-opening.webp');
        expect(\App\Services\Marketplace\MarketplaceMailBrand::name())->toBe('Markets & Makers');
    } finally {
        app()->instance('env', $env);
    }
    Http::assertNothingSent();
});

it('serves the static lockup by default and reserves motion for devices that allow it', function () {
    $html = view('marketplace.partials.basket-wordmark')->render();
    expect($html)->toContain('src="/images/marketplace/basket/ink.svg"', 'alt="Maker &amp; Basket"');
    foreach (['ink', 'ink-wide', 'cream', 'ink-motion', 'ink-motion-wide', 'cream-motion'] as $variant) {
        $file = public_path("images/marketplace/basket/{$variant}.svg");
        $svg = file_get_contents($file);
        expect(strlen($svg))->toBeLessThan(21000);
        $doc = new DOMDocument;
        expect($doc->loadXML($svg, LIBXML_NONET))->toBeTrue();
        expect($doc->getElementsByTagName('script')->length)->toBe(0);
        expect($doc->getElementsByTagName('animate')->length > 0)->toBe(str_contains($variant, 'motion'));
    }
    foreach ([false, true] as $onDark) {
        $html = view('marketplace.partials.basket-wordmark', compact('onDark'))->render();
        preg_match_all('/<source [^>]+>/', $html, $matches);
        foreach ($matches[0] as $source) {
            expect(str_contains($source, 'prefers-reduced-motion: no-preference'))->toBe(str_contains($source, '/ink-motion') || str_contains($source, '/cream-motion'));
        }
    }
});

it('keeps discovery, sign-in, recovery and cart actions on the existing site during preview', function () {
    foreach ([['Reed Studio', 'Market basket', 'handwoven'], ['Mountain Clay', 'Stoneware cup', 'ceramics'], ['Wild Garden', 'Fresh stems', 'flowers'], ['North Star', 'Delicate pendant', 'jewelry']] as [$name, $title, $category]) {
        $photo = '/images/marketplace/categories/'.$category.'.jpg';
        $shop = Maker::create(['name' => $name, 'slug' => 'demo-'.$category, 'city' => 'Easley', 'status' => 'approved',
            'approved_at' => now(), 'image_url' => $photo, 'story' => 'Made in small batches']);
        Listing::create(['maker_id' => $shop->id, 'title' => $title, 'slug' => 'demo-'.$category, 'category' => $category,
            'description' => 'Handmade in Easley.', 'images' => [$photo], 'price_cents' => 2800,
            'stock_quantity' => 2, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    }
    $start = now('America/New_York')->next('Saturday')->setTime(9, 0)->utc();
    $host = User::factory()->create();
    foreach (['market' => 'Spring Market', 'makers-meadow' => 'Saturday on Main', 'maker' => 'Artisan Market'] as $art => $name) {
        Market::create(['name' => $name, 'slug' => 'example-'.$art, 'status' => 'published', 'address' => 'Easley, SC',
            'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4), 'created_by' => $host->id,
            'description' => match ($art) {
                'market' => 'Meet local potters, florists and candle makers.',
                'makers-meadow' => 'Fresh produce and small-batch pantry goods line Main Street.',
                default => 'Discover handwoven baskets, ceramics and prints.',
            },
            'image_url' => '/images/marketplace/welcome/'.$art.'.webp']);
        $start = $start->addWeek();
    }
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    foreach (['login' => 'account', 'reset' => 'account?access=reset', 'join' => 'join', 'shop' => 'shop', 'markets' => 'markets', 'cart' => 'cart'] as $name => $path) {
        $response = $this->get($this->origin.'/'.$path)->assertOk()->assertSee('data-basket-preview')
            ->assertSee('basket/ink-motion.svg')->assertSee('basket/ink.svg')
            ->assertSee('Maker & Basket')->assertDontSee('makerandbasket.com')
            ->assertDontSee('markets-makers-wordmark.png')->assertDontSee('tent-opening.webp');
        if ($name === 'login') {
            $response->assertSee('autocomplete="current-password"', false)->assertSee('Forgot password?')
                ->assertSee('access=reset')->assertSee('access=email')->assertSee('name="_token"', false);
        }
        if ($name === 'shop') {
            $response->assertSee('Stoneware cup')->assertSee('Market basket');
        }
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/'.$name.'.html', $response->getContent());
            config(['marketplace.basket_design_preview' => false]);
            File::put($directory.'/before-'.$name.'.html', $this->get($this->origin.'/'.$path)->assertOk()->getContent());
            config(['marketplace.basket_design_preview' => true]);
        }
    }
    Http::assertNothingSent();
});
