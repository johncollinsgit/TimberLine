<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\User;
use App\Services\Marketplace\MarketNotices;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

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
        ->assertSee('Maker highlights')->assertSeeText('About Modern Forestry')->assertSeeText('John and Sarah Collins founded')
        ->assertDontSee('Shop products')->assertSee('Share profile')->assertSee('/watch/clips');
    $shop = $this->get($this->base.'?section=products')->assertOk()->assertSee('Christmas Garland')
        ->assertSee('<meta property="og:description" content="John and Sarah Collins founded', false)
        ->assertDontSeeText('John and Sarah Collins founded')->assertDontSee('Maker highlights');
    $tour = $this->get($this->base.'?section=markets')->assertOk()->assertDontSeeText('John and Sarah Collins founded')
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

it('links a maker’s next confirmed booth to the current roster and removes cancelled directions', function (): void {
    $fixture = getenv('MAKER_APPEARANCE_FIXTURES');
    if ($fixture) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
    $capture = function (string $name, TestResponse $page) use ($fixture): void {
        if ($fixture) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/maker-appearance-'.$name.'.html', $page->getContent());
        }
    };
    $maker = Maker::create(['name' => 'Fern Paper Co.', 'slug' => 'fern-paper-booth', 'status' => 'approved',
        'city' => 'Greenville', 'story' => 'Botanical prints made by hand.', 'image_url' => '/images/marketplace/categories/art-prints.jpg']);
    [$first, $second] = Market::orderBy('starts_at')->limit(2)->get();
    $first->makers()->attach($maker->id, ['status' => 'approved', 'booth' => 'A4', 'notes' => 'Private maker directions']);
    $second->makers()->attach($maker->id, ['status' => 'approved', 'booth' => 'D11']);
    $origin = 'https://marketsandmakers.test';
    $home = $origin.'/makers/'.$maker->slug;
    $tour = $home.'?section=markets';
    $guide = $origin.'/markets/'.$first->slug.'?maker='.$maker->slug.'#directory';
    $calendar = $origin.'/makers/'.$maker->id.'/markets/'.$first->id.'.ics';
    $profile = $this->get($home)->assertOk();
    $capture('after', $profile->assertSeeText('Next market')->assertSeeText('Find Booth A4')->assertSee($guide, false)
        ->assertDontSee('Private maker directions'));
    $capture('tour', $this->get($tour)->assertOk()->assertSee($guide, false)->assertSeeText('Find Booth A4')
        ->assertSeeText('Find Booth D11')->assertSeeText('Directions')->assertSeeText('Add to calendar'));
    $capture('guide', $this->get($guide)->assertOk()->assertSee('data-focused-maker', false)
        ->assertSeeText('Booth A4')->assertDontSee('Private maker directions'));
    $this->get($calendar)->assertOk()->assertSee('STATUS:CONFIRMED', false)->assertSee('#directory', false);
    $first->makers()->updateExistingPivot($maker->id, ['booth' => 'Booth C7']);
    $capture('moved', $this->get($home)->assertOk()->assertSeeText('Find Booth C7')->assertDontSeeText('Find Booth Booth C7')
        ->assertDontSeeText('Find Booth A4')->assertSee($guide, false));
    $capture('guide-moved', $this->get($guide)->assertOk()->assertSeeText('Booth C7')->assertDontSeeText('Booth A4'));
    app(MarketNotices::class)->save('market:'.$first->id, $first->id, [
        'notice_type' => 'cancelled', 'notice_text' => 'Cancelled due to weather.',
    ], false);
    $capture('next', $this->get($home)->assertOk()->assertSeeText('Find Booth D11')->assertDontSeeText('Find Booth C7'));
    $capture('cancelled', $this->get($tour)->assertOk()->assertSeeText('Cancelled dates')->assertSeeText($first->name)
        ->assertDontSeeText('Find Booth C7')->assertDontSee($calendar, false));
    $this->get($calendar)->assertNotFound();
    $capture('guide-cancelled', $this->get($guide)->assertOk()->assertDontSeeText('Booth C7')->assertDontSee('data-focused-maker', false));
    $second->makers()->updateExistingPivot($maker->id, ['status' => 'withdrawn']);
    $this->get($home)->assertOk()->assertDontSeeText('Next market')->assertDontSeeText('Find Booth D11');
    Http::assertNothingSent();
});
