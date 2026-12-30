<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\User;
use App\Services\Marketplace\MarketplaceAdvertising;
use App\Services\Marketplace\PilotPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->site = 'https://marketsandmakers.test';
    $this->hq = 'https://app.theeverbranch.test/marketplace/operations/hq';
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.operator_user_ids' => [$this->owner->id], 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->shop = Maker::create(['name' => 'Meadow Ceramics', 'slug' => 'meadow', 'city' => 'Seneca', 'status' => 'approved', 'story' => 'Clay cups']);
});

function pilotForm(): array
{
    $data = ['confirm' => '1', 'version' => 1];
    foreach (PilotPolicy::GROUPS as $fields) {
        foreach ($fields as $key => $f) {
            $data[$key] = is_int($f[1]) && ! str_ends_with($key, '_days') ? $f[1] / 100 : $f[1];
        }
    }

    return $data;
}

it('restricts policy tools and requires explicit confirmation', function () {
    $url = dirname($this->hq).'/pilot';
    $this->actingAs(User::factory()->create(['is_active' => true, 'email_verified_at' => now()]))->get($url)->assertForbidden();
    $this->post($url, pilotForm())->assertForbidden();
    $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Rates &amp; program settings', false)->assertSee('Booth bookings')->assertSee('Monthly Codex allocation');
    $this->post($url, ['confirm' => '0'] + pilotForm())->assertSessionHasErrors('confirm');
    $this->post($url, ['standard_bps' => '100.004'] + pilotForm())->assertSessionHasErrors('standard_bps');
    $this->post($url, ['retail_bps' => '12'] + pilotForm())->assertSessionHasErrors('retail_bps');
    $this->post($url, ['booth_payer' => 'anyone'] + pilotForm())->assertSessionHasErrors('booth_payer');
    expect(PilotPolicy::current()['version'])->toBe(1);
});
it('preserves older snapshots, rejects stale forms and restores with an audit trail without activating payments', function () {
    $url = dirname($this->hq).'/pilot';
    $this->actingAs($this->owner)->post($url, ['standard_bps' => '12.25', 'codex_cents' => '188.30', 'first_event_free' => '0', 'checkout_enabled' => 1, 'sponsor_cents' => '213.50'] + pilotForm())->assertRedirect($url);
    expect(PilotPolicy::at(1)['standard_bps'])->toBe(1000)
        ->and(PilotPolicy::current())->toMatchArray(['standard_bps' => 1225, 'codex_cents' => 18830, 'first_event_free' => false, 'version' => 2])
        ->and(MarketplaceAdvertising::prices()['region'])->toBe(21350);
    $this->post($url, pilotForm())->assertConflict();
    $this->get($this->hq.'?days=30')->assertOk()->assertSee('188.30')->assertSee('After operating costs');
    $this->get($url.'?restore=1')->assertOk()->assertSee('Reviewing version 1');
    $this->post($url, ['version' => 2] + pilotForm())->assertRedirect();
    expect(PilotPolicy::current())->toBe(['version' => 3] + PilotPolicy::defaults())
        ->and(PilotPolicy::at(2)['standard_bps'])->toBe(1225)
        ->and(DB::table('marketplace_audits')->where('action', 'pilot.terms_published')->count())->toBe(2)
        ->and((bool) DB::table('marketplace_settings')->value('checkout_enabled'))->toBeFalse();
});

it('applies configured promotion prices to new requests while keeping previous quotes', function () {
    $maker = $this->shop;
    $member = Identity::create(['email' => 'supplier@fixture.test', 'active' => true]);
    Membership::create(['identity_id' => $member->id, 'maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
    $url = $this->site.'/maker/'.$maker->id.'/advertising';
    $ad = ['placement' => 'region', 'budget' => '200', 'version' => '1', 'title' => 'Summer', 'brief' => 'Local market', 'desired_start' => now()->addWeek()->toDateString()];
    $this->withSession(['marketplace_identity' => $member->id])->post($url, $ad)->assertRedirect()->assertSessionHasNoErrors();
    PilotPolicy::publish(['sponsor_cents' => 22000], 1, $this->owner);
    $this->post($url, $ad)->assertConflict();
    $this->post($url, ['version' => 2] + $ad)->assertSessionHasErrors('budget');
    expect(DB::table('marketplace_ad_requests')->sole()->budget_cents)->toBe(20000);
    expect(DB::table('marketplace_ad_reports')->count())->toBe(0);
});

it('shows the optional Maker Plus price per shop and keeps the original offer and owner overrides intact', function () {
    $settings = dirname($this->hq).'/pilot';
    $this->actingAs($this->owner)->get($settings)->assertOk()->assertDontSee('Reviewing version')
        ->assertViewHas('values', fn ($policy) => $policy['plus_cents'] === 800 && ! array_key_exists('trial_days', $policy));
    $this->get($settings.'?restore=1')->assertOk()->assertSee('Reviewing version 1')
        ->assertViewHas('values', fn ($policy) => $policy['plus_cents'] === 1500);
    foreach (['/sell', '/seller-fees'] as $path) {
        $this->get($this->site.$path)->assertOk()->assertSeeText('Verified Maker and Organizer badges are free.')
            ->assertSeeText('Maker Plus')->assertSeeText('$8 per shop per month')->assertSeeText('Optional, even during shop review.')
            ->assertDontSeeText('day trial')->assertDontSeeText('No card or automatic charge.');
    }
    $this->post($settings, ['plus_cents' => '8.50', 'trial_days' => 21] + pilotForm())->assertRedirect($settings);
    PilotPolicy::publish(['boost_cents' => 3200], 2, $this->owner);
    $this->get($this->site.'/seller-fees')->assertOk()->assertSeeText('$8.50 per shop per month')->assertDontSeeText('free 21-day trial');
    expect(PilotPolicy::at(1)['plus_cents'])->toBe(1500)
        ->and(PilotPolicy::at(2)['plus_cents'])->toBe(850)
        ->and(PilotPolicy::current())->toMatchArray(['version' => 3, 'plus_cents' => 850])->not->toHaveKey('trial_days');
    $this->assertDatabaseCount('maker_plus_trials', 0);
});
