<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\User;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MakerPlusOrganizerInvites;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Http::fake();
    $this->withoutVite();
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test',
        'marketplace.operator_user_ids' => [$this->staff->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);

    $this->member = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    $this->market = Market::create(['name' => 'Harvest Fair', 'slug' => 'harvest-fair', 'status' => 'published',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'timezone' => 'America/New_York',
        'address' => '1 Test Lane', 'created_by' => $this->staff->id]);
    $this->claim = MarketOrganizer::create(['market_id' => $this->market->id, 'identity_id' => $this->member->id,
        'requested_name' => $this->market->name, 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $this->invites = app(MakerPlusOrganizerInvites::class);
    $this->dashboard = 'https://marketsandmakers.test/organizer';
    $this->url = $this->dashboard.'/maker-plus-invite';
    $this->payload = ['market_id' => $this->market->id];
    $this->sessionId = ['marketplace_identity' => $this->member->id];
});

it('queues a market invitation once for staff without nominating a shop or starting a trial', function () {
    expect($this->invites->markets($this->member)->sole()->requested)->toBeFalse();
    $this->withSession($this->sessionId);
    foreach (range(1, 2) as $attempt) {
        $this->post($this->url, $this->payload + ['identity_id' => 987, 'maker_id' => 123])
            ->assertRedirect($this->dashboard)->assertSessionHas('status');
    }
    $this->assertDatabaseCount('marketplace_audits', 1);
    $this->assertDatabaseHas('marketplace_audits', ['action' => 'maker_plus.organizer_invite_requested',
        'subject_id' => $this->market->id, 'identity_id' => $this->member->id]);
    $this->assertDatabaseCount('maker_plus_trials', 0);
    expect($this->invites->markets($this->member)->sole()->requested)->toBeTrue()
        ->and(app(MakerPlus::class)->invitations()->exists())->toBeFalse();
    $ops = 'https://app.theeverbranch.test/marketplace/operations?tab=makers';
    $this->actingAs(User::factory()->create())->get($ops)->assertForbidden();
    $this->actingAs($this->staff)->get($ops)->assertOk()->assertSee('Organizer requests')
        ->assertSee('Harvest Fair')->assertSee($this->member->email);
    $this->claim->update(['status' => 'revoked']);
    expect($this->invites->requests()->exists())->toBeFalse();
    Http::assertNothingSent();
});

it('requires a current organizer session and rejects another market or a forged identity', function () {
    $this->post($this->url, $this->payload)->assertForbidden();
    $other = Identity::create(['email' => 'someone@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])
        ->post($this->url, $this->payload + ['identity_id' => $this->member->id])->assertNotFound();
    $this->withSession($this->sessionId)->postJson($this->url, [])->assertUnprocessable();
    $this->post($this->url, ['market_id' => $this->market->id + 1])->assertNotFound();
    $this->member->update(['active' => false]);
    $this->post($this->url, $this->payload)->assertForbidden();
    $this->assertDatabaseCount('marketplace_audits', 0);
});

it('rechecks approval and market eligibility when a stale dashboard is submitted', function () {
    $this->withSession($this->sessionId);
    foreach (['requested', 'revoked'] as $status) {
        $this->claim->update(compact('status'));
        $this->post($this->url, $this->payload)->assertNotFound();
    }
    $this->claim->update(['status' => 'approved']);
    foreach ([['status' => 'draft'], ['status' => 'cancelled'], ['superseded_by_market_id' => $this->market->id], ['ends_at' => now()->subMinute()]] as $changes) {
        $this->market->update($changes + ['status' => 'published', 'superseded_by_market_id' => null]);
        expect($this->invites->markets($this->member))->toBeEmpty();
        $this->post($this->url, $this->payload)->assertNotFound();
    }
    $this->assertDatabaseCount('marketplace_audits', 0);
});
