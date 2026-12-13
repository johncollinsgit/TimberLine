<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\BoothInvoice;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\StockLedger;
use App\Services\Marketplace\MarketProgramHq;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->hq = 'https://app.market-link.test/marketplace/operations';
    $this->programs = $this->hq.'/programs';
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['app.url' => 'https://app.market-link.test', 'marketplace.enabled' => true, 'marketplace.operator_user_ids' => [$this->owner->id], 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'market-link.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->tenant = Tenant::create(['name' => 'Farm', 'slug' => 'market-farm']);
    $this->maker = Maker::create(['name' => 'East Creek', 'slug' => 'east-creek', 'status' => 'approved', 'story' => 'A farm', 'city' => 'Easley', 'tenant_id' => $this->tenant->id]);
    $this->market = Market::create(['name' => 'Market on Main', 'slug' => 'main', 'address' => 'Roundabout', 'kind' => 'market',
        'starts_at' => '2026-12-10 17:00:00', 'ends_at' => '2026-12-10 22:00:00', 'timezone' => 'America/New_York', 'status' => 'published', 'created_by' => $this->owner->id]);
    $this->market->makers()->attach($this->maker->id, ['status' => 'approved']);
    $stock = app(StockLedger::class);
    $this->map = ['market_id' => $this->market->id, 'maker_id' => $this->maker->id, 'tenant_id' => $this->tenant->id, 'event_id' => 41, 'confirmed' => '1'];
    foreach ([41 => 'Morning show', 42 => 'Unrelated date'] as $event => $name) {
        $stock->rows('pools', $this->tenant->id)->insert(['id' => bin2hex(random_bytes(16)), 'tenant_id' => $this->tenant->id, 'name' => $name, 'kind' => 'show', 'event_key' => 'event:'.$event, 'reviewed_by' => $this->owner->id]);
        $stock->rows('event_links', $this->tenant->id)->insert(['tenant_id' => $this->tenant->id, 'provider' => 'manual', 'external_id' => (string) $event,
            'event_id' => $event, 'reviewed_by' => $this->owner->id,
            'metadata' => json_encode(['name' => $name, 'start_on' => $event === 41 ? '2026-12-10' : '2026-12-11', 'end_on' => '2026-12-12'])]);
    }
});

it('shows and links only the correct stock workspace and dates, with an authenticated reversible approval', function () {
    $this->actingAs(User::factory()->create())->get($this->programs)->assertForbidden();
    $this->post($this->programs.'/pay-events', $this->map)->assertForbidden();
    $this->actingAs($this->owner)->get($this->programs)->assertOk()->assertSee('Market on Main')->assertDontSee('Morning show');
    $this->get($this->programs.'?market_id='.$this->market->id.'&maker_id='.$this->maker->id)
        ->assertOk()->assertSee('Morning show')->assertDontSee('Unrelated date');
    $this->post($this->programs.'/pay-events', [...$this->map, 'event_id' => 42])->assertStatus(409);
    $this->post($this->programs.'/pay-events', [...$this->map, 'tenant_id' => $this->tenant->id + 1])->assertNotFound();
    $this->post($this->programs.'/pay-events', [...$this->map, 'confirmed' => '0'])->assertSessionHasErrors('confirmed');
    $this->post($this->programs.'/pay-events', $this->map)->assertRedirect();
    $this->post($this->programs.'/pay-events', $this->map)->assertRedirect();
    $grant = Operation::where('kind', MarketProgramHq::LINK)->sole();
    expect($grant->payload)->toBe(['tenant_id' => $this->tenant->id, 'maker_id' => $this->maker->id, 'event_id' => 41])
        ->and($grant->actor_user_id)->toBe($this->owner->id);
    $this->get($this->programs)->assertOk()->assertSee('Pay event #41');
    $revoke = $this->programs.'/pay-events/'.$grant->id.'/revoke';
    $this->actingAs(User::factory()->create())->post($revoke, ['confirmed' => 1])->assertForbidden();
    $this->actingAs($this->owner)->post($revoke, ['confirmed' => 1])->assertRedirect();
    expect($grant->fresh()->status)->toBe('revoked');
    $this->market->makers()->updateExistingPivot($this->maker->id, ['status' => 'invited']);
    $this->post($this->programs.'/pay-events', $this->map)->assertNotFound();
    Http::assertNothingSent();
});

it('keeps vendor money, pilot estimates, overdue holds and stamp activity separate from private drawer data', function () {
    $market = $this->market->id;
    VendorAccount::create(['market_id' => $market, 'name' => 'Confirmed', 'status' => 'confirmed', 'fee_cents' => 5500, 'paid_cents' => 5500]);
    $vendor = VendorAccount::create(['market_id' => $market, 'name' => 'Pending', 'status' => 'invited', 'fee_cents' => 4200, 'paid_cents' => 400, 'hold_until' => now()->subHour()]);
    BoothInvoice::create(['intent' => (string) Str::uuid(), 'market_id' => $market, 'tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id, 'open_vendor' => $vendor->id,
        'amount_cents' => 3800, 'state' => 'review', 'details' => ['private' => 'omit-private-billing-email']]);
    Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'event_pilot', 'subject_id' => $market, 'status' => 'enrolled',
        'payload' => ['identity_id' => 511, 'key' => 'organizer-511', 'free' => false, 'discount' => true, 'cap' => 3000, 'terms' => 'pilot-1']]);
    foreach ([['closed', 1300, 50, false], ['revised', 5100, 45, false], ['closed', 320, 0, false], ['closed', 999999, 1, true]] as [$state, $due, $difference, $private]) {
        $op = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => $private ? 'mm_closeout_maker_'.$market : 'mm_closeout_organizer',
            'subject_id' => $market, 'status' => $state, 'payload' => [], 'result' => ['due' => $due, 'variance' => 0, 'terminal_variance' => $difference]]);
        Audit::create(['identity_id' => 511, 'action' => 'market.closeout_saved', 'subject_id' => $op->id]);
    }
    DB::table('marketplace_passport_stamps')->insert(['market_id' => $market, 'maker_id' => $this->maker->id, 'identity_id' => 511, 'source_kind' => 'test', 'source_hash' => hash('sha256', 'x'), 'source' => 'private']);
    foreach ([true, false] as $n => $redeemed) {
        DB::table('marketplace_perk_claims')->insert(['campaign_id' => $n + 1, 'identity_id' => 511, 'cost_cents' => 100, 'code' => 'secret-'.$n, 'redeemed_at' => $redeemed ? now() : null]);
    }
    $report = app(MarketProgramHq::class)->snapshot();
    expect($report)->toMatchArray(['volume' => 5900, 'outstanding' => 3800, 'overdue' => 1, 'paid_booths' => 1,
        'pilot_estimate' => 75, 'pilot_collected' => null, 'open_invoices' => 1, 'invoice_review' => 1,
        'reimbursements' => 320, 'checks' => 1, 'snap_checks' => 1, 'stamps' => 1, 'claims' => 2, 'redeemed' => 1]);
    expect($report['organizers'][511]['days'])->toBe(2);
    $this->actingAs($this->owner)->get($this->hq.'/hq')->assertOk()->assertSee('Market programs')
        ->assertSee('$0.75')->assertSee('Organizer #511')->assertSee('$59.00')->assertDontSee('secret-0')->assertDontSee('omit-private-billing-email');
});
