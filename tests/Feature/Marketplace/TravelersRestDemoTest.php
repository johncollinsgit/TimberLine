<?php

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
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
    $this->desk = 'https://marketsandmakers.test/trfm';
});

it('reveals the organizer preview only behind its own gate and keeps other sessions intact', function () {
    $locked = $this->get($this->desk)->assertOk()->assertHeader('Cache-Control')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('Workspace password')
        ->assertDontSee('Modern Forestry')->assertDontSee('Bridge City Coffee')->assertDontSee('TRFM');
    $this->post($this->desk, ['password' => 'wrong'])->assertSessionHasErrors('password')->assertSessionMissing('trfm_preview');
    $this->get($this->desk)->assertDontSee('Modern Forestry');
    $this->withSession(['marketplace_cart' => [42 => ['quantity' => 2]]])
        ->post($this->desk, ['password' => 'TRFM'])->assertRedirect($this->desk)
        ->assertSessionHas('trfm_preview')->assertSessionMissing('marketplace_identity');
    expect($locked->headers->get('Cache-Control'))->toContain('no-store', 'private');
    DB::enableQueryLog();
    $desk = $this->get($this->desk)->assertOk()->assertHeader('Cache-Control')
        ->assertSee('Modern Forestry')->assertSee('Map wizard')->assertSee('Preview reminder')
        ->assertDontSee('app.asana.com')->assertDontSee('docs.google.com')->assertDontSee('fetch(', false);
    expect($desk->headers->get('Cache-Control'))->toContain('no-store', 'private');
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => preg_match('/^\s*(insert|update|delete|replace)\b.*marketplace_/i', $sql)))->toBeEmpty();
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $output = storage_path('framework/testing/marketplace-console');
        File::ensureDirectoryExists($output);
        file_put_contents($output.'/trfm-gate.html', $locked->getContent());
        file_put_contents($output.'/trfm.html', $desk->getContent());
    }
    $this->post($this->desk.'/lock')->assertRedirect($this->desk)->assertSessionMissing('trfm_preview')
        ->assertSessionHas('marketplace_cart.42.quantity', 2);
    $this->get($this->desk)->assertDontSee('Modern Forestry');
});

it('expires a preview and gates it on the public host switch', function () {
    $this->post($this->desk, ['password' => 'TRFM'])->assertSessionHas('trfm_preview');
    $this->travel(9)->hours();
    $this->get($this->desk)->assertSee('Workspace password')->assertDontSee('Modern Forestry');
    config(['marketplace.enabled' => false]);
    $this->get($this->desk)->assertNotFound();
});

it('keeps the December pavilion roster aligned with the numbered map', function () {
    $layout = json_decode(file_get_contents(resource_path('data/marketplace/trfm.json')), true, 512, JSON_THROW_ON_ERROR);
    $positions = collect($layout['booths'])->keyBy('id');
    expect($positions)->toHaveCount(42)
        ->and($positions->where('tent', true))->toHaveCount(21)
        ->and($positions[32]['vendor'])->toBe('Modern Forestry')
        ->and($positions[13]['vendor'])->toBe('')
        ->and($layout['vendors'])->toHaveCount(41);
    foreach ($layout['vendors'] as $vendor) {
        $booth = $positions[$vendor['booth']];
        expect($booth['vendor'])->toBe($vendor['name'])
            ->and($booth['x'])->toBeBetween(0, 100)
            ->and($booth['y'])->toBeBetween(0, 100);
    }
});
