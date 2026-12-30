<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

it('links a verified owner directly from the welcome to their pending shop’s offer without enrolling them', function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    config([
        'marketplace.enabled' => true,
        'marketplace.host' => 'marketsandmakers.test',
        'marketplace.profile' => 'markets',
        'marketplace.basket_design_preview' => true,
        'marketplace.checkout_provider' => 'everbranch',
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);

    $tenant = Tenant::create(['name' => 'Markets', 'slug' => 'market-store']);
    Store::create(['tenant_id' => $tenant->id, 'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $shop = Maker::create(['name' => 'Oak Paper', 'slug' => 'oak-paper', 'city' => 'Easley', 'story' => 'Stationery', 'status' => 'pending']);
    $membership = $owner->memberships()->create(['maker_id' => $shop->id, 'role' => 'owner', 'active' => true]);
    $launch = route('marketplace.public.maker.setup', $shop->id);
    $workspace = route('marketplace.public.plus.workspace', $shop->id);
    $this->withSession(['marketplace_identity' => $owner->id])->get($launch)
        ->assertOk()->assertSee('data-first-arrival')->assertDontSee('data-arrival-plus')->assertDontSee('aria-label="Market planning"', false);
    $this->withSession(['marketplace_authenticated_at' => now()->timestamp])->get($launch)
        ->assertOk()->assertSee('data-arrival-plus href="'.$workspace.'"', false)
        ->assertSee('data-arrival-enter')->assertSee('Skip intro')->assertSee('Replay welcome')
        ->assertSee('aria-label="Market planning"', false)->assertSee('Add a product')
        ->assertDontSee('/plus/checkout')->assertDontSee('billing_consent');
    $this->get($workspace)->assertOk();
    expect($shop->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('maker_plus_subscriptions', 0);
    $this->assertDatabaseCount('maker_plus_trials', 0);
    Http::assertNothingSent();

    $shop->update(['status' => 'approved']);
    $this->get($launch)->assertOk()->assertDontSee('data-arrival-plus');
    $membership->update(['active' => false]);
    $this->get($launch)->assertForbidden();
});
