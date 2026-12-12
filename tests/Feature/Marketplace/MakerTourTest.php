<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-12 14:00:00 UTC'));
    $this->maker = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji',
        'story' => 'John and Sarah Collins founded Modern Forestry in 2015. They hand-pour soy candles in Powdersville, South Carolina.',
        'city' => 'Powdersville', 'status' => 'approved']);
    $this->base = 'https://marketsandmakers.test/makers/'.$this->maker->slug;
    $owner = User::factory()->create();
    foreach ([
        ['Swamp Rabbit Holiday Flea', 'swamp-rabbit-holiday-flea-aa18d76f3e1a', 10, 15, '205 Cedar Lane Road, Greenville, SC 29611'],
        ['Bavarian Holiday Fest', 'bavarian-holiday-fest-3e2584f6ec09', 11, 18, 'Stowe Park and Main Street, 24 S Main St, Belmont, NC 28012'],
        ['Very Merry Christmas Market', 'very-merry-christmas-market-b4aa8b9fc2ed', 12, 16, 'Trailblazer Park, 235 Trailblazer Drive, Travelers Rest, SC 29690'],
        ['Pendleton Christkindlmarkt', 'pendleton-christkindlmarkt-aa3dc4d816db', 16, 20, 'Village Green, 105 Exchange Street, Pendleton, SC 29670'],
    ] as [$name, $slug, $start, $end, $address]) {
        $event = Market::create([...compact('name', 'slug', 'address'), 'status' => 'published',
            'starts_at' => now()->addHours($start - 9), 'ends_at' => now()->addHours($end - 9),
            'timezone' => 'America/New_York', 'created_by' => $owner->id]);
        $event->makers()->attach($this->maker->id, ['status' => 'approved', 'notes' => 'Private roster notes']);
    }
});

it('keeps the shop story in About and presents real market photos, date order and local times', function () {
    $export = getenv('MARKETPLACE_CONSOLE_FIXTURES');
    if ($export) {
        $this->withVite();
    }
    $home = $this->get($this->base)->assertOk()->assertSee('modern-forestry-story-cover.webp')
        ->assertSee('Maker highlights')->assertSee('About Modern Forestry')->assertSee('John and Sarah Collins founded')
        ->assertDontSee('Shop products')->assertSee('Share profile')->assertSee('/watch/clips');
    $shop = $this->get($this->base.'?section=products')->assertOk()->assertSee('Christmas Garland')
        ->assertDontSee('John and Sarah Collins founded')->assertDontSee('Maker highlights');
    $tour = $this->get($this->base.'?section=markets')->assertOk()->assertDontSee('John and Sarah Collins founded')
        ->assertSeeInOrder(['Swamp Rabbit Holiday Flea', 'Bavarian Holiday Fest', 'Very Merry Christmas Market', 'Pendleton Christkindlmarkt'])
        ->assertSee('Greenville, SC')->assertSee('10 am – 3 pm EST')->assertSee('pendleton-farmers-hall.webp')
        ->assertSee('CC BY-SA 3.0')->assertSee('pouring-candles.webp')->assertDontSee('Private roster notes')
        ->assertSee('Directions to 205 Cedar Lane Road')->assertSee('data-save-stop', false)->assertSee('Add to calendar');
    if ($export) {
        $directory = storage_path('framework/testing/marketplace-console');
        File::ensureDirectoryExists($directory);
        foreach (compact('home', 'shop', 'tour') as $file => $response) {
            File::put($directory.'/modern-'.$file.'.html', $response->getContent());
        }
        foreach (Market::all() as $event) {
            $calendar = $this->get('https://marketsandmakers.test/makers/'.$this->maker->id.'/markets/'.$event->id.'.ics')->assertOk();
            File::put($directory.'/market-'.$event->id.'.ics', $calendar->getContent());
        }
    }
    Http::assertNothingSent();
});

it('excludes withdrawn and private appearances and makes expired dates read only', function () {
    [$first, $second, $third, $fourth] = Market::orderBy('starts_at')->get();
    $first->makers()->updateExistingPivot($this->maker->id, ['booth' => 'J11']);
    $second->makers()->updateExistingPivot($this->maker->id, ['status' => 'withdrawn']);
    $third->update(['status' => 'cancelled']);
    $fourth->update(['superseded_by_market_id' => $first->id]);
    $url = $this->base.'?section=markets';
    $this->travel(2)->hours();
    $this->get($url)->assertOk()->assertSee('Booth J11')->assertSee('Happening now')
        ->assertDontSee($second->name)->assertDontSee($third->name)->assertDontSee($fourth->name);
    $this->travel(1)->day();
    $this->get($url)->assertOk()->assertSee('Past markets')->assertSee($first->name)
        ->assertDontSee('Booth J11')->assertDontSee('Add to calendar')->assertDontSee('data-save-stop', false);
    $this->get($this->base)->assertOk()->assertDontSee($first->name);
});
