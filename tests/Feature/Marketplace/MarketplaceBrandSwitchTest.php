<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\MarketplaceBrand;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    config([
        'marketplace.enabled' => true,
        'marketplace.basket_brand_live' => true,
        'marketplace.basket_design_preview' => true,
        'marketplace.basket_alias_verified' => true,
        'marketplace.host' => 'marketsandmakers.com',
        'marketplace.checkout_enabled' => false,
        'marketplace.checkout_provider' => 'everbranch',
        'marketplace.profile' => 'markets',
        'mail.default' => 'array',
        'marketplace-mail.signin_from_address' => 'login@marketsandmakers.test',
    ]);
});

it('uses the same design while changing the tent, accessible name, install assets and share art', function () {
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();
    foreach (['markets', 'basket', 'markets'] as $key) {
        config(['marketplace.profile' => $key]);
        $tent = $key === 'markets';
        $dir = $tent ? 'tent' : 'basket';
        $name = $tent ? 'Markets & Makers' : 'Maker & Basket';
        expect(MarketplaceBrand::basket())->toBeTrue()
            ->and(MarketplaceBrand::name())->toBe($name)
            ->and(view('marketplace.partials.basket-head')->render())->toContain('basket/identity.css', $dir.'/'.($tent ? 'mark' : 'basket').'.svg')
            ->and(view('marketplace.partials.app-head')->render())->toContain($dir.'/app.webmanifest', $dir.'/app-192.png')
            ->and(view('marketplace.partials.basket-wordmark')->render())->toContain($dir.'/ink.svg', e($name))
            ->and(view('marketplace.videos.viewer-logo')->render())->toContain($dir.'/cream.svg', e($name))
            ->and(view('marketplace.partials.share-preview')->render())->toContain($dir.'/between-saturdays.jpg', e($name));
        $root = public_path('images/marketplace/'.$dir.'/');
        $manifest = json_decode(file_get_contents($root.'app.webmanifest'), true, flags: JSON_THROW_ON_ERROR);
        expect($manifest['name'])->toBe($name)
            ->and(file_get_contents($root.'offline.html'))->toContain(e($name));
        foreach ($manifest['icons'] as $icon) {
            [$w, $h] = getimagesize($root.$icon['src']);
            expect($icon['sizes'])->toBe($w.'x'.$h);
        }
    }
});

it('preserves the exact sign-in link and sender address with the new tent', function () {
    $url = 'https://marketsandmakers.test/fixture?signature=sample';
    Mail::mailer('array')->to('shop@example.test')->send(new MarketplaceSignInMail($url));
    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($message->getFrom()[0]->getName())->toBe('Markets & Makers')
        ->and($message->getFrom()[0]->getAddress())->toBe('login@marketsandmakers.test')
        ->and($message->getTextBody())->toContain('Markets & Makers', $url)
        ->and($message->getHtmlBody())->toContain('Markets &amp; Makers', $url)->not->toContain('Maker &amp; Basket')
        ->and($message->getAttachments()[0]->getBody())->toBe(file_get_contents(public_path('images/marketplace/tent/wordmark-mail.png')));
    Http::assertNothingSent();
});

it('keeps discovery on the verified origin in either direction and never redirects private flows', function ($key, $host, $old) {
    config(['marketplace.profile' => $key, 'marketplace.host' => $host]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $tenant = Tenant::create(['name' => 'Demo', 'slug' => 'brand-test']);
    $store = Store::create(['tenant_id' => $tenant->id, 'host' => $host, 'name' => 'Example market', 'verified_at' => now()]);
    foreach (['/shop', '/markets/spring', '/makers/willow', '/shop/goods/willow/cup', '/invite/market', '/join/maker', '/watch/clips'] as $path) {
        $this->get("https://$old".$path)->assertStatus(302)->assertHeader('Location', "https://$host".$path.'#')->assertHeaderMissing('Set-Cookie');
    }
    foreach (['/checkout', '/account', '/join?signature=example', '/unsubscribe', '/webhooks/stripe'] as $path) {
        $this->get("https://$old".$path)->assertNotFound()->assertHeaderMissing('Location');
    }
    $this->get("https://$host/")->assertOk()->assertSee(MarketplaceBrand::name())->assertSee('data-basket-preview');
    $directory = $key === 'markets' ? 'tent' : 'basket';
    foreach (['/invite', '/invite/market'] as $card) {
        $this->get("https://$host".$card)->assertOk()->assertHeader('X-Marketplace-Card', 'public')
            ->assertSee("/images/marketplace/$directory/ink.svg")->assertSee(MarketplaceBrand::name());
    }
    $this->get("https://$host/mm-worker.js")->assertOk()->assertSee('self.tentBrand = '.($key === 'markets' ? 'true' : 'false').';', false);
    expect($store->fresh()->tenant_id)->toBe($tenant->id)
        ->and(config('marketplace.checkout_enabled'))->toBeFalse();
    Http::assertNothingSent();
})->with([
    ['markets', 'marketsandmakers.com', 'makerandbasket.com'],
    ['basket', 'makerandbasket.com', 'marketsandmakers.com'],
]);

it('refuses an unknown profile', function () {
    config(['marketplace.profile' => 'unknown']);
    MarketplaceBrand::profile();
})->throws(InvalidArgumentException::class);

it('only activates the polished production profile with the corresponding verified host', function () {
    $prior = app()->environment();
    try {
        app()->instance('env', 'production');
        foreach (['markets', 'basket'] as $key) {
            config(['marketplace.profile' => $key]);
            $profile = MarketplaceBrand::profile();
            config(['marketplace.host' => $profile['primary']]);
            expect(MarketplaceBrand::live())->toBeTrue()
                ->and(MarketplaceBrand::name())->toBe($profile['name'])
                ->and(MarketplaceBrand::tent())->toBe($key === 'markets');
            config(['marketplace.host' => $profile['alternate']]);
            expect(MarketplaceBrand::live())->toBeFalse();
        }
    } finally {
        app()->instance('env', $prior);
    }
});
