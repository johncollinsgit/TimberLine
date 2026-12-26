<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\SquarespaceStore;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.squarespace.enabled' => true, 'marketplace.squarespace.client_id' => 'market-client',
        'marketplace.squarespace.client_secret' => 'fixture-secret', 'services.squarespace.api_base' => 'https://api.squarespace.com']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    Store::create(['tenant_id' => Tenant::create(['name' => 'Marketplace', 'slug' => 'marketplace'])->id,
        'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->apply = 'https://marketsandmakers.test/sell';
    $this->data = ['name' => 'Clay Studio', 'city' => 'Easley', 'story' => 'Stoneware', 'maker_promise' => 1, 'connect_squarespace' => '1'];
});

it('keeps a single signup through consent, private import and scheduled stock refresh', function () {
    $this->get($this->apply)->assertOk()->assertSee('Connect Squarespace');
    $url = $this->post($this->apply, $this->data)->assertSessionHasNoErrors()
        ->assertRedirectContains('https://login.squarespace.com/api/1/login/oauth/provider/authorize?')->getTargetUrl();
    $this->withCookie(config('session.cookie'), session()->getId());
    parse_str(parse_url($url, PHP_URL_QUERY), $params);
    $maker = Maker::sole();
    expect($maker->status)->toBe('pending')->and($maker->memberships->sole()->identity_id)->toBe($this->owner->id);
    $catalog = route('marketplace.public.maker.squarespace.catalog', $maker->id);
    Http::fake([
        'https://login.squarespace.com/api/1/login/oauth/provider/tokens' => Http::response([
            'token_type' => 'bearer', 'access_token' => 'fake-access', 'refresh_token' => 'fake-refresh',
            'access_token_expires_at' => now()->addMinutes(30)->timestamp, 'refresh_token_expires_at' => now()->addDays(7)->timestamp,
        ]),
        'https://api.squarespace.com/1.0/authorization/website' => Http::response(['id' => 'clay', 'title' => 'Clay Studio']),
        'https://api.squarespace.com/v2/commerce/products' => Http::response(['products' => [[
            'id' => 'cup', 'name' => 'Stoneware cup', 'type' => 'PHYSICAL', 'isVisible' => true,
            'variants' => [['id' => 'cup-sage', 'sku' => 'sage', 'stock' => ['quantity' => 8, 'unlimited' => false],
                'pricing' => ['basePrice' => ['currency' => 'USD', 'value' => '12.00']]]],
        ]], 'pagination' => ['hasNextPage' => false]]),
        'https://api.squarespace.com/1.0/commerce/inventory' => Http::response(['inventory' => [
            ['variantId' => 'cup-sage', 'quantity' => 3, 'isUnlimited' => false],
        ], 'pagination' => ['hasNextPage' => false]]),
    ]);
    $this->get($params['redirect_uri'].'?state='.$params['state'].'&code=grant')->assertRedirect($catalog);
    $this->get($catalog)->assertOk()->assertSee('Stoneware cup')->assertSee('Import all');
    $this->post($catalog.'/import', ['mode' => 'all', 'revision' => SquarespaceStore::sole()->revision])
        ->assertSessionHasNoErrors()->assertRedirectToRoute('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'products']);
    expect(Listing::sole()->stock_quantity)->toBe(8);
    $this->artisan('marketplace:sync-squarespace --recover-only')->assertSuccessful();
    expect(Listing::sole()->stock_quantity)->toBe(8);
    $other = Maker::create(['name' => 'Expired', 'slug' => 'expired', 'status' => 'pending', 'city' => 'Easley', 'story' => 'Bowls']);
    $expired = SquarespaceStore::create(['maker_id' => $other->id, 'website_id' => 'expired', 'name' => 'Expired', 'status' => 'connected']);
    $this->artisan('marketplace:sync-squarespace')->assertFailed();
    expect($expired->fresh()->status)->toBe('reauth_required')
        ->and(Listing::sole()->stock_quantity)->toBe(3)->and(Listing::sole()->status)->toBe('draft');
    $this->artisan('marketplace:sync-squarespace')->assertSuccessful();
});

it('keeps the signup usable if access is switched off during application', function () {
    config(['marketplace.squarespace.enabled' => false]);
    Http::fake();
    $this->get($this->apply)->assertOk()->assertDontSee('Connect Squarespace');
    $response = $this->post($this->apply, $this->data)->assertSessionHasNoErrors();
    $response->assertRedirectToRoute('marketplace.public.bring', Maker::sole()->id);
    $this->get($response->getTargetUrl())->assertOk()->assertDontSee('Connect Squarespace');
    $this->artisan('marketplace:sync-squarespace')->assertSuccessful();
    Http::assertNothingSent();
});

it('rejects mixed provider intents before creating a shop', function () {
    $this->post($this->apply, [...$this->data, 'connect_shopify' => '1'])->assertSessionHasErrors('website');
    expect(Maker::count())->toBe(0);
});
