<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LocalCampaign;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\User;
use App\Services\Marketplace\MarketMondays;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(Carbon::parse('2027-01-04 14:05:00', 'UTC'));
    $this->withoutVite();
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test',
        'marketplace.monday_delivery' => false, 'marketplace_alerts.email_enabled' => false,
        'services.sendgrid.api_key' => 'fake-key', 'marketplace.operator_user_ids' => [$this->staff->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->host = 'https://marketsandmakers.test';
    $this->ops = 'https://app.theeverbranch.test/marketplace/operations/local-campaigns';
    $this->events = collect(['SC', 'GA', 'NC', 'FL'])->mapWithKeys(fn ($code) => [$code => Market::create([
        'name' => $code.' market', 'slug' => 'market-'.strtolower($code), 'status' => 'published',
        'address' => '12 Example Rd, Sample, '.$code.' 12345', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(5),
        'created_by' => $this->staff->id, 'timezone' => 'America/New_York',
    ])]);
    $this->base = ['market_id' => $this->events['SC']->id, 'title' => 'The potter’s wheel', 'description' => 'Watch a clay demo.',
        'starts_at' => '2027-01-04T08:00', 'ends_at' => '2027-01-07T12:00', 'reviewed' => '1'];
    $this->sponsor = ['kind' => 'sponsored', 'placement_cents' => 5000, 'sponsor' => 'Clay Co.'] + $this->base;
    $this->member = Identity::create(['active' => true, 'email' => 'sample@example.test']);
});

it('requires an operator and verified positive perk funding without exposing or reusing evidence', function () {
    $perk = ['kind' => 'perk', 'sponsor' => 'Clay Co.', 'cost_cents' => 500, 'funded_cents' => 1000, 'threshold' => 3,
        'funding_reference' => 'Proof-91-Two'] + $this->base;
    $this->actingAs(User::factory()->create())->post($this->ops, $perk)->assertForbidden();
    $this->actingAs($this->staff)->get($this->ops)->assertOk()->assertSee('Local placements');
    $this->post($this->ops, ['cost_cents' => 0, 'threshold' => 0] + $perk)->assertSessionHasErrors(['cost_cents', 'threshold']);
    $this->post($this->ops, ['funding_reference' => ''] + $perk)->assertSessionHasErrors('funding_reference');
    $this->post($this->ops, ['funded_cents' => 400] + $perk)->assertSessionHasErrors('funded_cents');
    $this->post($this->ops, $perk)->assertRedirect();
    $item = LocalCampaign::active()->sole();
    expect($item->funding_reference)->toBe('Proof-91-Two')
        ->and($item->getRawOriginal('funding_reference'))->not->toContain('Proof-91-Two')
        ->and($item->toArray())->not->toHaveKey('funding_reference');
    $this->post($this->ops, ['funding_reference' => ' proof-91-two '] + $perk)->assertSessionHasErrors();
    expect(session()->getOldInput('funding_reference'))->toBeNull();
    $this->get($this->host.'/mondays')->assertOk()->assertSee('Perk funded by Clay Co.')->assertDontSee('Proof-91-Two');
    $this->post($this->ops.'/'.$item->id.'/state', ['state' => 'pause'])->assertRedirect();
    expect(LocalCampaign::active()->count())->toBe(0);
    $this->post($this->ops.'/'.$item->id.'/state', ['state' => 'resume'])->assertRedirect();
    expect(LocalCampaign::active()->count())->toBe(1);
    Http::assertNothingSent();
});

it('links the free roundup to current public markets and excludes cancellations and unsupported addresses', function () {
    $this->actingAs($this->staff)->post($this->ops, ['kind' => 'editorial', 'sponsor' => 'Unused', 'placement_cents' => 5000] + $this->base)->assertRedirect();
    expect(LocalCampaign::sole()->placement_cents)->toBe(0)->and(LocalCampaign::sole()->sponsor)->toBeNull();
    $this->get($this->host.'/mondays')->assertOk()->assertSee('Editor’s pick')->assertSee('SC market')
        ->assertSee('GA market')->assertSee('NC market')->assertDontSee('FL market')->assertSee('/markets/market-sc');
    $this->get($this->host.'/mondays?area=NC')->assertOk()->assertSee('NC market')->assertDontSee('SC market')->assertDontSee('Watch a clay demo.');
    $this->events['SC']->update(['status' => 'cancelled']);
    $this->get($this->host.'/mondays')->assertOk()->assertDontSee('Watch a clay demo.')->assertDontSee('SC market');
    $this->post($this->ops, $this->sponsor)->assertSessionHasErrors('market_id');
    Http::assertNothingSent();
});

it('requires a reviewed, in-budget sponsorship and confirmed attendance for a linked maker', function () {
    $maker = Maker::create(['name' => 'River Clay', 'slug' => 'river-clay', 'story' => 'Ceramics', 'city' => 'Easley', 'status' => 'approved']);
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $this->member->id, 'role' => 'owner', 'active' => true]);
    $ad = ['placement' => 'mondays', 'title' => 'Ceramics', 'brief' => 'Meet us at the SC market.', 'budget' => 50, 'desired_start' => '2027-01-04'];
    $url = $this->host.'/maker/'.$maker->id.'/advertising';
    $this->withSession(['marketplace_identity' => $this->member->id])->post($url, ['budget' => 76] + $ad)->assertSessionHasErrors('budget');
    $this->post($url, $ad)->assertRedirect();
    $id = DB::table('marketplace_ad_requests')->sole()->id;
    $this->actingAs($this->staff);
    $this->post($this->ops, ['placement_cents' => 2499] + $this->sponsor)->assertSessionHasErrors('placement_cents');
    $this->post($this->ops, ['placement_cents' => 7501] + $this->sponsor)->assertSessionHasErrors('placement_cents');
    $placement = ['request_id' => $id] + $this->sponsor;
    $this->post($this->ops, $placement)->assertSessionHasErrors('request_id');
    DB::table('marketplace_ad_requests')->where('id', $id)->update(['status' => 'reviewing']);
    $this->post($this->ops, $placement)->assertSessionHasErrors('request_id');
    $this->events['SC']->makers()->attach($maker->id, ['status' => 'approved']);
    $this->post($this->ops, ['placement_cents' => 5100] + $placement)->assertSessionHasErrors('placement_cents');
    $this->post($this->ops, $placement)->assertRedirect();
    $this->post($this->ops, $placement)->assertSessionHasErrors();
    $this->get($this->host.'/mondays')->assertOk()->assertSee('Sponsored by River Clay');
    expect(LocalCampaign::sole()->placement_cents)->toBe(5000);
    Http::assertNothingSent();
});

it('gates and deduplicates the Monday email, scopes each area and separates paid opt-in and unsubscribe', function () {
    Http::fake(['https://api.sendgrid.com/v3/mail/send' => Http::response('', 202, ['X-Message-Id' => 'example-id'])]);
    $this->actingAs($this->staff)->post($this->ops, $this->sponsor)->assertRedirect();
    foreach (['sample' => 'SC', 'paid' => 'ALL', 'other' => 'GA', 'off' => 'SC', 'inactive' => 'SC'] as $name => $area) {
        $member = $name === 'sample' ? $this->member : Identity::create(['email' => $name.'@example.test', 'active' => $name !== 'inactive']);
        DB::table('marketplace_market_preferences')->insert(['identity_id' => $member->id, 'area' => $area,
            'mondays_at' => $name === 'off' ? null : now(), 'sponsors_at' => $name === 'sample' ? null : now(), 'passport_at' => now()]);
    }
    $this->artisan('marketplace:market-mondays')->assertSuccessful();
    config(['marketplace.monday_delivery' => true]);
    $this->artisan('marketplace:market-mondays')->assertSuccessful();
    Http::assertNothingSent();
    config(['marketplace_alerts.email_enabled' => true]);
    $this->artisan('marketplace:market-mondays')->assertSuccessful();
    $this->artisan('marketplace:market-mondays')->assertSuccessful();
    Http::assertSentCount(3);
    $messages = Http::recorded()->mapWithKeys(fn ($pair) => [$pair[0]['personalizations'][0]['to'][0]['email'] => $pair[0]['content'][1]['value']]);
    expect($messages['sample@example.test'])->toContain('SC market')->not->toContain('Sponsored', 'GA market')
        ->and($messages['paid@example.test'])->toContain('Sponsored by Clay Co.', 'GA market', 'NC market', 'Unsubscribe from Market Mondays')
        ->and($messages['other@example.test'])->toContain('GA market')->not->toContain('SC market', 'Sponsored')
        ->and(app(MarketMondays::class)->summary()['activity']['accepted'])->toBe(3);
    $url = URL::signedRoute('marketplace.public.mondays.unsubscribe', ['member' => $this->member->id]);
    $this->post($url.'x')->assertForbidden();
    $this->get($url)->assertOk()->assertSee('Unsubscribe from Market Mondays');
    $prefs = DB::table('marketplace_market_preferences')->where('identity_id', $this->member->id);
    expect($prefs->value('mondays_at'))->not->toBeNull();
    $this->post($url)->assertOk();
    expect($prefs->value('mondays_at'))->toBeNull()->and($prefs->value('passport_at'))->not->toBeNull();
});
