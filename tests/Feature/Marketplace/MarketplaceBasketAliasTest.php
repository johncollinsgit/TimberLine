<?php

use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\TenantSiteDomain;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->withoutVite();
    config([
        'app.url' => 'https://app.theeverbranch.test',
        'marketplace.enabled' => true,
        'marketplace.checkout_enabled' => false,
        'marketplace.checkout_provider' => 'everbranch',
        'marketplace.host' => 'marketsandmakers.com',
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);

    $tenant = Tenant::create(['name' => 'Example market', 'slug' => 'example-market']);
    $this->store = Store::create(['tenant_id' => $tenant->id, 'host' => 'marketsandmakers.com', 'name' => 'Example market', 'verified_at' => now()]);
    $this->alias = 'https://makerandbasket.com';
    $this->primary = 'https://marketsandmakers.com';
});

it('keeps the current storefront and session on the primary with the alias off by default', function () {
    expect(config('marketplace.basket_alias_verified'))->toBeFalse();
    $this->get($this->alias.'/')->assertNotFound()->assertHeaderMissing('Location');
    $this->get($this->primary.'/')->assertOk()->assertSee('data-home-choices')->assertCookie('markets-and-makers-session');
});

it('temporarily redirects only public discovery links without starting a session or changing the store', function () {
    config(['marketplace.basket_alias_verified' => true]);
    foreach (['/', '/shop', '/markets', '/makers', '/stories', '/market-feed', '/watch', '/watch/clips', '/sell', '/seller-fees',
        '/makers/modern-forestry', '/markets/spring-fair', '/products/wick-trimmer', '/shop/category/candles',
        '/shop/goods/modern-forestry/wick-trimmer', '/watch/27'] as $path) {
        foreach (['GET', 'HEAD'] as $method) {
            $this->call($method, $this->alias.$path)
                ->assertStatus(302)->assertHeader('Location', $this->primary.$path.'#')
                ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex')
                ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('Set-Cookie');
        }
    }
    $access = app(MarketplaceAccess::class);
    expect($access->publicHost('makerandbasket.com'))->toBeFalse()
        ->and($access->store()->is($this->store))->toBeTrue()
        ->and(route('marketplace.public.shop'))->toBe($this->primary.'/shop');
    $this->get($this->primary.'/')->assertOk()->assertSee('data-home-choices')->assertCookie('markets-and-makers-session');
    $this->assertDatabaseCount('marketplace_stores', 1);
    Http::assertNothingSent();
});

it('rejects private links, all queries, account callbacks, posts and non-discovery requests', function () {
    config(['marketplace.basket_alias_verified' => true]);
    foreach (['/login', '/account', '/account/auth/google/callback?code=example', '/checkout', '/cart',
        '/organizer/setup', '/maker/1', '/api/v1/browse', '/up', '/webhooks/stripe', '/shop?token=example',
        '/?signature=example', '/makers/modern-forestry?utm_source=example', '/products/item%2Fprivate', '/watch/clips?test=1', '/watch/live/abc/player'] as $path) {
        $this->get($this->alias.$path)->assertNotFound()->assertHeaderMissing('Location')->assertHeaderMissing('Set-Cookie');
    }
    foreach (['POST', 'PUT', 'DELETE'] as $method) {
        $this->call($method, $this->alias.'/shop', ['_method' => 'GET'])->assertNotFound()->assertHeaderMissing('Location');
    }
    $this->call('GET', $this->alias.'/shop', [], [], [], [], 'example')->assertNotFound()->assertHeaderMissing('Location');
    $this->get($this->alias.'/shop', ['Authorization' => 'Bearer example'])->assertNotFound()->assertHeaderMissing('Location');
});

it('requires the exact HTTPS host and the verified, enabled primary', function () {
    config(['marketplace.basket_alias_verified' => true]);
    foreach (['http://makerandbasket.com', 'https://makerandbasket.com:8043', 'https://www.makerandbasket.com', 'https://other.example.invalid'] as $host) {
        $this->get($host.'/')->assertNotFound()->assertHeaderMissing('Location');
    }
    config(['marketplace.enabled' => false]);
    $this->get($this->alias.'/')->assertNotFound()->assertHeaderMissing('Location');
    config(['marketplace.enabled' => true, 'marketplace.host' => 'other.example.test']);
    $this->get($this->alias.'/')->assertNotFound()->assertHeaderMissing('Location');
    config(['marketplace.host' => 'marketsandmakers.com', 'marketplace.checkout_provider' => 'shopify']);
    $this->store->update(['verified_at' => null]);
    $this->get($this->alias.'/')->assertNotFound()->assertHeaderMissing('Location');
});

it('will not alias another workspace’s store or managed website', function (bool $website) {
    config(['marketplace.basket_alias_verified' => true]);
    $other = Tenant::create(['name' => 'Other store', 'slug' => 'other-store']);
    if ($website) {
        $site = TenantSite::create(['tenant_id' => $other->id, 'subdomain' => 'other-store']);
        TenantSiteDomain::create(['tenant_id' => $other->id, 'tenant_site_id' => $site->id, 'hostname' => 'makerandbasket.com', 'verification_token' => 'fixture']);
    } else {
        Store::create(['tenant_id' => $other->id, 'name' => 'Other store', 'host' => 'makerandbasket.com']);
    }
    $this->get($this->alias.'/')->assertNotFound()->assertHeaderMissing('Location');
})->with([false, true]);
