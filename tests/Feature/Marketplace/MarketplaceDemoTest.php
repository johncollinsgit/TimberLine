<?php

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->base = 'https://marketsandmakers.test/demo/';
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
        $output = storage_path('framework/testing/marketplace-console');
        Illuminate\Support\Facades\File::ensureDirectoryExists($output);
        foreach (['soap', 'market'] as $sample) {
            file_put_contents($output.'/demo-'.$sample.'.html', $this->get($this->base.$sample)->assertOk()->getContent());
        }
    }
});

it('shows a sample maker with local product, bag, pickup, inventory and post interactions', function () {
    $this->get($this->base.'soap')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Rill &amp; Fern Soap Co.', false)->assertSee('Wild Rose')->assertSee('Creekside Fir')
        ->assertSee('Morning Oat')->assertSee('Lavender Dusk')->assertSee('Maker workspace')
        ->assertSee('Simulate market pickup')->assertSee('Market pickups')->assertSee('Post a shop update')
        ->assertSee('/demo/market', false)->assertSee('Booth B12')->assertSee('data-stock', false);
});

it('shows the same Saturday and soap booth in an isolated organizer and market preview', function () {
    $this->travelTo(Illuminate\Support\Carbon::parse('2027-01-08 23:30:00', 'America/New_York'));
    $this->get($this->base.'soap')->assertOk()->assertSee('Jan 9');
    $this->get($this->base.'market')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Fern Hollow Market')->assertSee('Jan 9')->assertSee('Rill &amp; Fern Soap Co.', false)
        ->assertSee('B12')->assertSee('/demo/soap', false)->assertSee('Organizer workspace')
        ->assertSee('Booth map')->assertSee('Applications')->assertSee('Reminder preview')
        ->assertSee('Apply on another site')->assertSee('Invitation only');
});

it('has no live order, messaging or vendor writes and stays behind the public host switch', function (string $path) {
    DB::enableQueryLog();
    $this->withSession(['marketplace_cart' => [42 => ['quantity' => 2]]])
        ->get($this->base.$path)->assertOk()->assertSessionHas('marketplace_cart.42.quantity', 2)
        ->assertSee('Interactive demo')->assertSee('Reset demo')->assertDontSee('method="post"', false)
        ->assertDontSee('fetch(', false)->assertDontSee('localStorage', false);
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => preg_match('/^\s*(insert|update|delete|replace)\b.*marketplace_/i', $sql)))->toBeEmpty();
    expect(Route::getRoutes()->getByName('marketplace.public.demo.'.$path)->methods())->toBe(['GET', 'HEAD']);
    Http::assertNothingSent();
    config(['marketplace.enabled' => false]);
    $this->get($this->base.$path)->assertNotFound();
})->with(['soap', 'market']);
