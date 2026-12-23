<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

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

it('gives published products, makers, dates and videos their own share cards on the established origin', function () {
    if (getenv('MARKETPLACE_SHARE_FIXTURES')) {
        $this->withVite();
    }
    $asset = '/images/marketplace/categories/ceramics.jpg';
    $makerPhoto = '/images/marketplace/pottery-workbench.webp';
    $scene = '/images/marketplace/welcome/market.webp';
    $maker = Maker::create(['name' => 'River Studio', 'slug' => 'river-studio', 'city' => 'Easley', 'status' => 'approved',
        'image_url' => $makerPhoto, 'story' => 'Small-batch pottery from Easley.']);
    $product = Listing::create(['maker_id' => $maker->id, 'title' => 'River bowl', 'slug' => 'river-bowl', 'variant_label' => 'Blue',
        'category' => 'Ceramics', 'description' => 'A handmade bowl for everyday meals.', 'images' => [$asset], 'price_cents' => 2800,
        'stock_quantity' => 3, 'shipping' => true, 'status' => 'approved']);
    $start = now('America/New_York')->next('Saturday')->setTime(9, 0)->utc();
    $market = Market::create(['name' => 'Saturday Market', 'slug' => 'saturday-market', 'status' => 'published', 'address' => 'Easley, SC',
        'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4), 'created_by' => User::factory()->create()->id,
        'description' => 'Meet the makers at the spring market.', 'image_url' => $scene]);
    $market->makers()->attach($maker->id, ['status' => 'approved']);
    Storage::fake('marketplace_video');
    $poster = 'bowl.mp4.jpg';
    Storage::disk('marketplace_video')->put('bowl.mp4', 'fixture video');
    Storage::disk('marketplace_video')->put($poster, file_get_contents(public_path('images/marketplace/studio.jpg')));
    $short = MakerVideo::create(['maker_id' => $maker->id, 'title' => 'Glazing a river bowl', 'format' => 'short', 'source_type' => 'video/mp4',
        'source_path' => 'private/upload.mp4', 'render_path' => 'bowl.mp4', 'status' => 'approved', 'publish_at' => now(),
        'description' => 'A potter shows how the blue glaze goes on.']);
    $film = $short->replicate()->fill(['title' => 'Inside River Studio', 'format' => 'long']);
    $film->save();
    $card = function (string $name, string $path, string $title, string $image, string $description, string $context = '?review=private-test-ref') {
        $page = $this->get($this->origin.$path.$context)->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $meta = fn (string $name) => $xpath->query('//head/meta[@property="'.$name.'"]/@content');
        expect($meta('og:title')->length)->toBe(1)->and($meta('og:title')->item(0)->nodeValue)->toBe($title.' · Maker & Basket');
        expect($meta('og:url')->item(0)->nodeValue)->toBe($this->origin.$path)
            ->and($xpath->query('//head/link[@rel="canonical"]/@href')->item(0)->nodeValue)->toBe($this->origin.$path)
            ->and($meta('og:image')->item(0)->nodeValue)->toBe($this->origin.$image)
            ->and($meta('og:description')->item(0)->nodeValue)->toContain($description)
            ->and($xpath->query('//head/meta[@name="description"]')->length)->toBe(1);
        expect($document->saveHTML($document->getElementsByTagName('head')->item(0)))->not->toContain('private-test-ref', 'private/upload.mp4');
        if (getenv('MARKETPLACE_SHARE_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put("$dir/share-$name.html", $page->getContent());
        }
    };
    $card('product', '/products/river-bowl', 'River bowl · Blue', $asset, 'A handmade bowl');
    $card('maker', '/makers/river-studio', 'River Studio', $makerPhoto, 'Small-batch pottery', '?section=products&visitor=1&review=private-test-ref');
    $card('event', '/markets/saturday-market', 'Saturday Market', $scene, 'Easley, SC');
    $organizer = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $organizer->id, 'status' => 'approved', 'requested_name' => $market->name]);
    $card('guide', '/markets/saturday-market', 'Saturday Market', $scene, 'Easley, SC');
    $card('short', '/watch/'.$short->id, $short->title, '/watch/'.$short->id.'/poster.jpg', 'A potter shows');
    $card('film', '/watch/'.$film->id, $film->title, '/watch/'.$film->id.'/poster.jpg', 'A potter shows');
    $this->get($this->origin.'/watch/'.$short->id.'/poster.jpg')->assertOk();
    $this->get($this->origin.'/account')->assertOk()->assertDontSee('property="og:url"', false);
    $this->get($this->origin.'/cart')->assertOk()->assertDontSee('property="og:url"', false);
    $product->update(['status' => 'pending']);
    $this->get($this->origin.'/products/river-bowl')->assertNotFound();
    $short->update(['status' => 'draft']);
    $this->get($this->origin.'/watch/'.$short->id)->assertNotFound();
    Http::assertNothingSent();
});

it('uses only public raster previews without private or temporary source URLs', function () {
    $title = 'Private preview policy';
    $html = view('marketplace.partials.share-preview', ['basketPreview' => true, 'share' => ['title' => $title,
        'images' => ['/account/receipt.jpg', '//elsewhere.example/cover.jpg', 'https://images.example/photo.jpg?signature=private',
            'https://account:secret@elsewhere.example/cover.jpg', 'https://127.0.0.1/cover.jpg', 'https://bucket.local/cover.jpg', 'https://images.example/mark.svg']]])->render();
    expect($html)->toContain('/basket/between-saturdays.jpg', $title)->not->toContain('signature', '127.0.0.1', 'secret', 'receipt.jpg');
    expect(\App\Services\Marketplace\MarketplaceSharePreview::image($this->origin, ['https://cdn.shopify.com/s/files/river.jpg?v=12']))
        ->toBe('https://cdn.shopify.com/s/files/river.jpg?v=12');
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
