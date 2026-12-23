<?php

use App\Models\MarketingProfile;
use App\Models\MarketingProfileLink;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LocalCampaign;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\StockLedger;
use App\Services\Marketplace\MarketPerks;
use App\Services\Marketplace\VerifiedMarketSale;
use App\Services\PaymentsCore\Contract;
use App\Services\PaymentsCore\MerchantBinding;
use App\Services\PaymentsCore\PaymentJournal;
use App\Services\PaymentsCore\SaleSnapshot;
use App\Services\Pos\PosStore;
use App\Services\Pos\StockPosCommerce;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['pos_live.runtime_id' => 'market_receipt_test']);
    $tenant = $this->tenant = Tenant::create(['name' => 'Test store', 'slug' => 'market-receipt-store'])->id;
    $this->store = app(PosStore::class);
    $actor = User::factory()->create()->id;
    $this->maker = Maker::create(['tenant_id' => $tenant, 'name' => 'Pine', 'slug' => 'pine', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Cups']);
    $this->market = Market::create(['name' => 'Creek market', 'slug' => 'creek', 'address' => 'Test street', 'kind' => 'market',
        'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'timezone' => 'UTC', 'status' => 'published', 'created_by' => $actor]);
    $this->market->makers()->attach($this->maker->id, ['status' => 'approved']);
    $this->identity = Identity::create(['email' => 'customer@example.test', 'active' => true]);
    request()->setLaravelSession(app('session.store'));
    request()->session()->put('marketplace_identity', $this->identity->id);

    $this->profile = MarketingProfile::create(['tenant_id' => $tenant, 'normalized_email' => $this->identity->email, 'email' => $this->identity->email]);
    $sale = $this->sale = bin2hex(random_bytes(16));
    $register = bin2hex(random_bytes(16));
    $this->link = MarketingProfileLink::create(['tenant_id' => $tenant, 'marketing_profile_id' => $this->profile->id,
        'source_type' => 'pos_sale', 'source_id' => $this->store->runtime().':'.$sale, 'match_method' => 'register_selected',
        'source_meta' => ['register_id' => $register, 'actor_id' => $actor]]);
    $inventory = app(StockLedger::class);
    $pool = bin2hex(random_bytes(16));
    $inventory->rows('pools', $tenant)->insert(['id' => $pool, 'tenant_id' => $tenant, 'kind' => 'show', 'name' => 'Creek', 'event_key' => 'event:81', 'reviewed_by' => $actor]);
    $inventory->rows('event_links', $tenant)->insert(['tenant_id' => $tenant, 'event_id' => 81, 'provider' => 'manual', 'external_id' => 'creek', 'reviewed_by' => $actor,
        'metadata' => json_encode(['start_on' => now()->subDay()->toDateString(), 'end_on' => now()->addDay()->toDateString(), 'timezone' => 'UTC'])]);
    $this->grant = Operation::create(['uuid' => (string) Str::uuid(), 'subject_id' => $this->market->id, 'kind' => 'mm_pos_market_link',
        'actor_user_id' => $actor, 'status' => 'approved', 'payload' => ['maker_id' => $this->maker->id, 'event_id' => 81, 'tenant_id' => $tenant]]);
    $binding = (new MerchantBinding($tenant, $register, 'square_native', 'test_merchant', 'test_location', 'live', $this->store->runtime()))->snapshot();
    $lines = [['line_id' => 'counter_basket', 'kind' => 'merchandise', 'quantity' => 1, 'unit_amount_minor' => 500, 'tax_amount_minor' => 35]];
    $this->snapshot = ['binding' => $binding, 'sale' => (new SaleSnapshot($sale, 'usd', $lines))->snapshot(),
        'customer' => ['id' => $this->profile->id], 'terms' => ['source' => StockPosCommerce::VERSION, 'stock_pool_id' => $pool, 'total_minor' => 535,
            'display' => [['item_id' => bin2hex(random_bytes(16)), 'title' => 'Ceramic cup', 'quantity' => 1]]]];
    $this->payment = ['id' => bin2hex(random_bytes(16)), 'tenant_id' => $tenant, 'sale_id' => $sale, 'request_id' => (string) Str::uuid(),
        'kind' => 'payment', 'state' => 'succeeded', 'provider_id' => 'test_payment', 'amount_minor' => 535, 'currency' => 'usd', 'binding' => $binding,
        'terms' => $this->snapshot['sale']];
    $this->store->rows('sales', $tenant)->insert($this->store->values($tenant, [
        'id' => $sale, 'register_id' => $register, 'location_id' => 'test_location', 'actor_id' => $actor, 'request_id' => (string) Str::uuid(),
        'payment_request_id' => $this->payment['request_id'], 'sdk_attempt_id' => (string) Str::uuid(),
        'snapshot' => $this->store->encrypt($this->snapshot), 'snapshot_hash' => Contract::hash($this->snapshot), 'amount_minor' => 535, 'currency' => 'usd',
        'commerce_source' => StockPosCommerce::VERSION, 'state' => 'succeeded', 'attempt_id' => $this->payment['id'], 'stock_state' => 'committed',
        'created_at' => now(), 'expires_at' => now()->addMinutes(10),
    ]));
    $journal = Mockery::mock(PaymentJournal::class);
    $journal->shouldReceive('get')->with($tenant, $this->payment['id'])->andReturnUsing(fn () => $this->payment);
    app()->instance(PaymentJournal::class, $journal);
    $this->check = app(VerifiedMarketSale::class);
    $this->args = [$this->maker->id, $this->market->id, $this->identity->id, $this->sale];
});

it('reads only explicit confirmed evidence and rechecks the original receipt after sign-out and a refund', function () {
    DB::enableQueryLog();
    expect($this->check->verify(...$this->args))->toBeTrue();
    expect($this->check->recent($this->identity->id))->toBe([['sale_id' => $this->sale, 'market_id' => $this->market->id, 'maker_id' => $this->maker->id]])
        ->and($this->check->recent($this->identity->id + 1))->toBe([]);
    expect(collect(DB::getQueryLog())->every(fn ($row) => str_starts_with(strtolower(ltrim($row['query'])), 'select') || str_starts_with(strtolower($row['query']), 'pragma')))->toBeTrue();
    DB::disableQueryLog();
    request()->session()->forget('marketplace_identity');
    expect($this->check->recent($this->identity->id))->toBe([]);
    expect($this->check->verify(...$this->args))->toBeFalse()
        ->and($this->check->recheck(...$this->args))->toBeTrue();
    $this->store->event($this->tenant, $this->sale, 'square_refund_observed', ['refund_id' => 'test_1', 'payment_id' => 'test_payment', 'amount_minor' => 100]);
    expect($this->check->recheck(...$this->args))->toBeFalse();
    Http::assertNothingSent();
});

it('requires a reviewed marketplace assignment, tenant, event stock and confirmed roster', function () {
    $mapping = $this->grant->payload;
    foreach (['tenant_id', 'event_id', 'maker_id'] as $field) {
        $this->grant->update(['payload' => [...$mapping, $field => 999999]]);
        expect($this->check->verify(...$this->args))->toBeFalse();
    }
    $this->grant->update(['payload' => $mapping, 'status' => 'revoked']);
    expect($this->check->verify(...$this->args))->toBeFalse();
    $this->grant->update(['status' => 'approved']);
    expect($this->check->verify(...$this->args))->toBeTrue();
    $this->market->makers()->updateExistingPivot($this->maker->id, ['status' => 'applied']);
    expect($this->check->verify(...$this->args))->toBeFalse();
});

it('keeps one private Pay receipt bound to its sponsor reservation before and after refunds', function (bool $redeemed) {
    $member = $this->identity->id;
    $host = Identity::create(['email' => 'local-host@example.test', 'active' => true]);
    MarketOrganizer::create(['identity_id' => $host->id, 'market_id' => $this->market->id, 'requested_name' => 'Creek', 'status' => 'approved']);
    DB::table('marketplace_market_preferences')->insert(['identity_id' => $member, 'area' => 'SC', 'passport_at' => now()]);
    $campaign = LocalCampaign::create(['market_id' => $this->market->id, 'actor_id' => $this->grant->actor_user_id, 'kind' => 'perk',
        'title' => 'Water tumbler', 'description' => 'Pick up at the desk', 'funded_cents' => 200, 'cost_cents' => 100, 'threshold' => 1,
        'funding_reference' => 'reviewed', 'reference_hash' => hash_hmac('sha256', 'perk:reviewed', config('app.key')),
        'starts_at' => now()->subMinutes(3), 'ends_at' => now()->addMinutes(6)]);
    $perks = app(MarketPerks::class);
    expect($perks->purchases($member))->toBe([['source_kind' => 'pos', 'source_id' => $this->sale,
        'market_id' => $this->market->id, 'maker_id' => $this->maker->id, 'stamped' => false]]);
    $perks->stamp($member, $this->market->id, $this->maker->id, 'pos', $this->sale);
    $claim = $perks->claim($member, $campaign->id);
    if ($redeemed) {
        request()->session()->put('marketplace_identity', $host->id);
        expect($perks->redeem($host->id, $this->market->id, $claim->code))->toBeTrue();
        request()->session()->put('marketplace_identity', $member);
    }
    $this->store->event($this->tenant, $this->sale, 'square_refund_observed', ['refund_id' => 'test_2', 'payment_id' => 'test_payment', 'amount_minor' => 20]);
    expect($perks->counts($member))->toBeEmpty();
    request()->session()->put('marketplace_identity', $host->id);
    if ($redeemed) {
        expect($perks->redeem($host->id, $this->market->id, $claim->code))->toBeFalse()
            ->and((string) DB::table('marketplace_perk_claims')->whereNotNull('redeemed_at')->sum('cost_cents'))->toBe('100');
    } else {
        expect(fn () => $perks->redeem($host->id, $this->market->id, $claim->code))->toThrow(ValidationException::class);
        expect(DB::table('marketplace_perk_claims')->find($claim->id)->redeemed_at)->toBeNull();
    }
    Http::assertNothingSent();
})->with(['refund before redemption' => [false], 'refund after redemption' => [true]]);

it('rejects invalid or conflicting identities without using email as a receipt', function () {
    expect($this->check->verify(...[...$this->args, 3 => 'bad']))->toBeFalse();
    $this->link->update(['match_method' => 'email']);
    expect($this->check->verify(...$this->args))->toBeFalse();
    $this->link->update(['match_method' => 'register_selected']);
    expect($this->check->verify(...$this->args))->toBeTrue();
    MarketingProfile::create(['tenant_id' => $this->tenant, 'normalized_email' => $this->identity->email, 'email' => $this->identity->email]);
    expect($this->check->verify(...$this->args))->toBeFalse();
});

it('refuses other tenders, custom charges, altered receipts and journal review or mismatch', function () {
    $original = $this->payment;
    foreach (['state' => 'review', 'amount_minor' => 1, 'provider_id' => null, 'parked_for_review' => true, 'source' => 'everbranch_cash'] as $key => $bad) {
        $this->payment = [...$original, $key => $bad];
        expect($this->check->verify(...$this->args))->toBeFalse();
    }
    $this->payment = $original;
    foreach (['tender' => 'ebt', 'reward_only' => true, 'terms.display.0.title' => 'Booth fee', 'terms.display.0.custom_charge' => true, 'binding.environment' => 'test'] as $key => $bad) {
        $snapshot = $this->snapshot;
        data_set($snapshot, $key, $bad);
        $this->store->rows('sales', $this->tenant)->where('id', $this->sale)->update(['snapshot' => $this->store->encrypt($snapshot), 'snapshot_hash' => Contract::hash($snapshot)]);
        expect($this->check->verify(...$this->args))->toBeFalse();
    }
    $this->store->rows('sales', $this->tenant)->where('id', $this->sale)->update(['snapshot' => 'invalid']);
    expect($this->check->verify(...$this->args))->toBeFalse();
});

it('shows only the signed-in buyer’s verified booth items, maker and market in order history', function () {
    $this->withoutVite();
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify']);
    Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Illuminate\Support\Facades\Route::setRoutes($routes);
    $url = 'https://marketsandmakers.test/account/orders';
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($url)->assertOk()
        ->assertSeeText('Ceramic cup')->assertSeeText('At the booth')->assertSeeText('$5.35')
        ->assertSee('/markets/creek')->assertSee('/makers/pine')
        ->assertDontSee($this->sale)->assertDontSee('test_payment')->assertDontSee($this->identity->email);
    $history = 'https://marketsandmakers.test/account/purchases';
    $this->get($history)->assertOk()->assertSeeText('At the booth')->assertSeeText('Ceramic cup')
        ->assertDontSee($this->sale)->assertDontSee('test_payment')->assertDontSee($this->identity->email);
    $other = Identity::create(['email' => 'other-buyer@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($url)->assertDontSeeText('Ceramic cup');
    $this->get($history)->assertOk()->assertDontSeeText('Ceramic cup');
    $this->store->event($this->tenant, $this->sale, 'square_refund_observed', ['refund_id' => 'test_1', 'payment_id' => 'test_payment', 'amount_minor' => 100]);
    $this->withSession(['marketplace_identity' => $this->identity->id])->get($url)->assertDontSeeText('Ceramic cup');
    $this->get($history)->assertOk()->assertDontSeeText('Ceramic cup');
    Http::assertNothingSent();
});
