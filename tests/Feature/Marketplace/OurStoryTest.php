<?php

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    config([
        'marketplace.enabled' => true,
        'marketplace.host' => 'marketsandmakers.test',
        'marketplace.basket_design_preview' => true,
        'marketplace.profile' => 'markets',
        'marketplace.checkout_enabled' => false,
        'marketplace.checkout_provider' => 'shopify',
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->base = 'https://marketsandmakers.test';
});

it('links the public footer to the complete story and local archive images', function () {
    $home = $this->get($this->base.'/')->assertOk();
    expect(substr_count($home->getContent(), 'href="/our-story"'))->toBe(1);

    $page = $this->get($this->base.'/our-story')->assertOk()
        ->assertSee('How Markets & Makers began')
        ->assertSee('rel="canonical" href="'.$this->base.'/our-story"', false)
        ->assertSee('property="og:image" content="'.$this->base.'/images/marketplace/our-story/John-and-Sarah-Modern-Forestry-retouched.webp"', false)
        ->assertSeeInOrder(['retouched.', 'Before the doors opened', 'from our 2018 archive.',
            'An online market for the Upstate', 'August 2017 signup email.', 'From booth to booth',
            'our 2019 Modern Forestry archive.'])
        ->assertDontSee('drive.google.com')->assertDontSee('Website draft')->assertDontSee('Handoff');
    preg_match_all('~<img src="/images/marketplace/our-story/([^"]+)"~', $page->getContent(), $files);
    expect($files[1])->toHaveCount(4);
    foreach ($files[1] as $file) {
        expect(is_file(public_path('images/marketplace/our-story/'.$file)))->toBeTrue();
    }
    Http::assertNothingSent();
});

it('does not serve the story when marketplace access is disabled', function () {
    config(['marketplace.enabled' => false]);
    $this->get($this->base.'/our-story')->assertNotFound();
});
