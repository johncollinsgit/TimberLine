<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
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
    $this->maker = Maker::create(['name' => 'River, Clay', 'slug' => 'river-clay', 'story' => 'Ceramics', 'city' => 'Easley', 'status' => 'approved']);
    $this->market = Market::create(['name' => 'Studio day', 'slug' => 'studio-day', 'status' => 'published',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'timezone' => 'America/New_York',
        'address' => '12 Example Street, '.str_repeat('Été 🌲 ', 16), 'created_by' => User::factory()->create()->id]);
    $this->market->makers()->attach($this->maker->id, ['status' => 'approved', 'booth' => "A;4\r\nATTENDEE:ignored", 'notes' => 'Never include this private note']);
    $this->url = 'https://marketsandmakers.test/makers/'.$this->maker->id.'/markets/'.$this->market->id.'.ics';
});

it('exports only a confirmed public appearance in calendar format and escapes and folds UTF-8 safely', function () {
    $response = $this->get($this->url)->assertOk()->assertDownload()
        ->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
    $body = $response->getContent();
    $unfolded = str_replace("\r\n ", '', $body);
    expect($body)->toStartWith("BEGIN:VCALENDAR\r\n")->toEndWith("END:VCALENDAR\r\n")
        ->not->toContain('Never include this private note', "\r\nATTENDEE:", 'VALARM');
    expect($unfolded)->not->toContain('ATTENDEE:ignored')->toContain('SUMMARY:River\, Clay at Studio day',
        'URL:https://marketsandmakers.test/markets/studio-day?maker=river-clay#directory', 'DTSTART:'.$this->market->starts_at->utc()->format('Ymd\THis\Z'),
        'DTEND:'.$this->market->ends_at->utc()->format('Ymd\THis\Z'));
    foreach (explode("\r\n", $body) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75)->and(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }
    $this->view('marketplace.partials.appearance-tools', ['maker' => $this->maker, 'market' => $this->market])
        ->assertSee($this->url)->assertSee('Add to calendar')->assertSee('data-save-stop', false)->assertDontSee('Never include this private note');
    expect(DB::table('marketplace_saved_events')->count())->toBe(0);
    Http::assertNothingSent();
});

it('hides withdrawn, unapproved, past, superseded and cancelled market days even with a known URL', function () {
    foreach (['invited', 'applied', 'declined', 'withdrawn'] as $status) {
        $this->market->makers()->updateExistingPivot($this->maker->id, compact('status'));
        $this->get($this->url)->assertNotFound();
    }
    $this->market->makers()->updateExistingPivot($this->maker->id, ['status' => 'approved']);
    $this->maker->update(['status' => 'pending']);
    $this->get($this->url)->assertNotFound();
    $this->maker->update(['status' => 'approved']);
    $this->market->update(['status' => 'cancelled']);
    $this->get($this->url)->assertNotFound();
    $this->market->update(['status' => 'published', 'superseded_by_market_id' => $this->market->id]);
    $this->get($this->url)->assertNotFound();
    $this->market->update(['superseded_by_market_id' => null, 'ends_at' => now()->subDay()]);
    $this->get($this->url)->assertNotFound();
});
