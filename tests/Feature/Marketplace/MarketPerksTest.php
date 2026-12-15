<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LocalCampaign;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Order;
use App\Models\User;
use App\Services\Marketplace\MarketPerks;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['pos_live.runtime_id' => 'market_perk_test']);
    $actor = User::factory()->create()->id;
    $this->maker = Maker::create(['name' => 'Pine', 'slug' => 'pine', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Cups']);
    $this->market = Market::create(['name' => 'Creek market', 'slug' => 'creek', 'address' => 'Test street, SC', 'kind' => 'market',
        'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(3), 'timezone' => 'UTC', 'status' => 'published', 'created_by' => $actor]);
    $this->market->makers()->attach($this->maker->id, ['status' => 'approved']);
    $this->member = Identity::create(['email' => 'perk@example.test', 'active' => true]);
    $this->host = Identity::create(['email' => 'host@example.test', 'active' => true]);
    $this->grant = MarketOrganizer::create(['identity_id' => $this->host->id, 'market_id' => $this->market->id, 'requested_name' => 'Creek', 'status' => 'approved']);
    request()->setLaravelSession(app('session.store'));
    request()->session()->put('marketplace_identity', $this->member->id);
    DB::table('marketplace_market_preferences')->insert(['identity_id' => $this->member->id, 'area' => 'SC', 'passport_at' => now()]);
    $this->campaign = LocalCampaign::create(['market_id' => $this->market->id, 'actor_id' => $actor, 'kind' => 'perk', 'title' => 'Free cup sleeve',
        'sponsor' => 'Cup store', 'description' => 'Use at the market desk', 'funded_cents' => 100, 'cost_cents' => 100, 'threshold' => 1,
        'funding_reference' => 'funded-test', 'reference_hash' => hash_hmac('sha256', 'perk:funded-test', config('app.key')),
        'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    $this->order = Order::create(['identity_id' => $this->member->id, 'checkout_id' => 1, 'provider' => 'stripe', 'provider_order_gid' => 'cs_'.Str::random(),
        'number' => 'MM-'.Str::random(8), 'customer' => ['email' => $this->member->email], 'email_hash' => hash('sha256', $this->member->email),
        'group_key' => 'pickup:7', 'merchandise_cents' => 9000, 'discount_cents' => 0, 'shipping_cents' => 0, 'tax_cents' => 0,
        'total_cents' => 9000, 'currency' => 'USD', 'status' => 'paid', 'review_required' => false, 'test_mode' => false, 'shipping_allocated_at' => now()]);
    foreach ([1, 2] as $n) {
        $line = $this->order->lines()->create(['maker_id' => $this->maker->id, 'listing_id' => $n, 'provider_line_gid' => 'li_'.Str::random(10), 'title' => 'Cup',
            'quantity' => 1, 'unit_price_cents' => 4500, 'maker_unit_cents' => 3600, 'rate_id' => 1, 'fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
        EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $this->market->id, 'organizer_assignment_id' => $this->grant->id,
            'organizer_identity_id' => $this->host->id, 'status' => 'collected', 'terms' => ['market_id' => $this->market->id],
            'collected_by' => $this->host->id, 'collected_at' => now(), 'reminder_at' => now()->subDay(), 'resolve_at' => now()->addDay()]);
    }
    $this->perks = app(MarketPerks::class);
    $this->args = [$this->member->id, $this->market->id, $this->maker->id, 'pickup', (string) $this->order->id];
});

it('issues one private stamp per eligible order and redeems a funded reservation at most once even after opt out', function () {
    $service = $this->perks;
    $member = $this->member->id;
    expect($service->purchases($member))->toBe([['source_kind' => 'pickup', 'source_id' => (string) $this->order->id,
        'market_id' => $this->market->id, 'maker_id' => $this->maker->id, 'stamped' => false]]);
    $stamp = $service->stamp(...$this->args);
    expect($service->stamp(...$this->args))->toBe($stamp)->and($service->purchases($member)[0]['stamped'])->toBeTrue()
        ->and($service->counts($member))->toBe([$this->market->id => 1]);
    $entry = DB::table('marketplace_passport_stamps')->sole();
    expect(Crypt::decryptString($entry->source))->toBe((string) $this->order->id);
    $claim = $service->claim($member, $this->campaign->id);
    expect($service->claim($member, $this->campaign->id)->id)->toBe($claim->id);
    expect(fn () => $service->redeem($member, $this->market->id, $claim->code))->toThrow(HttpException::class);
    DB::table('marketplace_market_preferences')->update(['passport_at' => null]);
    expect(fn () => $service->claim($member, $this->campaign->id))->toThrow(ValidationException::class);
    request()->session()->put('marketplace_identity', $this->host->id);
    expect($service->redeem($this->host->id, $this->market->id, chunk_split(strtolower($claim->code), 4, '-')))->toBeTrue()
        ->and($service->redeem($this->host->id, $this->market->id, $claim->code))->toBeFalse();
    expect(Audit::where('action', 'market.perk_redeemed')->count())->toBe(1);
    expect(DB::table('marketplace_perk_claims')->sole()->redeemed_by)->toBe($this->host->id);
    Http::assertNothingSent();
});

it('does not treat an email match, a test order, a shipment, a pending pickup or a refund as a qualifying handoff', function () {
    foreach (['test_mode' => true, 'status' => 'partially_refunded', 'group_key' => 'shipping', 'identity_id' => $this->host->id,
        'review_required' => true, 'shipping_allocated_at' => null, 'total_cents' => 0] as $key => $invalid) {
        $saved = $this->order->$key;
        $this->order->update([$key => $invalid]);
        expect(fn () => $this->perks->stamp(...$this->args))->toThrow(ValidationException::class);
        $this->order->update([$key => $saved]);
    }
    EventPickupLine::query()->update(['status' => 'collecting']);
    expect($this->perks->purchases($this->member->id))->toBeEmpty();
    expect(fn () => $this->perks->stamp(...$this->args))->toThrow(ValidationException::class);
    expect(DB::table('marketplace_passport_stamps')->count())->toBe(0);
});

it('checks opt in, session identity, market, funding, threshold and prior reservations', function () {
    $member = $this->member->id;
    expect(fn () => $this->perks->purchases($this->host->id))->toThrow(HttpException::class);
    DB::table('marketplace_market_preferences')->update(['passport_at' => null]);
    expect(fn () => $this->perks->stamp(...$this->args))->toThrow(ValidationException::class);
    DB::table('marketplace_market_preferences')->update(['passport_at' => now()]);
    expect(fn () => $this->perks->stamp(...[...$this->args, 1 => 99999]))->toThrow(ValidationException::class);
    expect(fn () => $this->perks->stamp(...[...$this->args, 4 => '0'.$this->order->id]))->toThrow(ValidationException::class);
    $this->perks->stamp(...$this->args);
    $this->campaign->update(['threshold' => 2]);
    expect(fn () => $this->perks->claim($member, $this->campaign->id))->toThrow(ValidationException::class);
    $this->campaign->update(['threshold' => 1, 'paused_at' => now()]);
    expect(fn () => $this->perks->claim($member, $this->campaign->id))->toThrow(ModelNotFoundException::class);
    $this->campaign->update(['paused_at' => null, 'funding_reference' => null]);
    expect(fn () => $this->perks->claim($member, $this->campaign->id))->toThrow(HttpException::class);
    $this->campaign->update(['funding_reference' => 'funded-test']);
    DB::table('marketplace_perk_claims')->insert(['identity_id' => $this->host->id, 'campaign_id' => $this->campaign->id, 'code' => 'reserved', 'cost_cents' => 100]);
    expect(fn () => $this->perks->claim($member, $this->campaign->id))->toThrow(ValidationException::class);
});

it('rejects an issued code after a refund or organizer revocation and rechecks the original receipt privately', function () {
    $this->perks->stamp(...$this->args);
    $claim = $this->perks->claim($this->member->id, $this->campaign->id);
    $this->order->lines()->first()->update(['refunded_quantity' => 1]);
    expect($this->perks->counts($this->member->id))->toBeEmpty();
    request()->session()->put('marketplace_identity', $this->host->id);
    expect(fn () => $this->perks->redeem($this->host->id, $this->market->id, $claim->code))->toThrow(ValidationException::class);
    $this->grant->update(['status' => 'revoked']);
    expect(fn () => $this->perks->redeem($this->host->id, $this->market->id, $claim->code))->toThrow(HttpException::class);
    expect(DB::table('marketplace_perk_claims')->sole()->redeemed_at)->toBeNull();
});

it('closes both claim and redemption at the earlier event or campaign deadline', function (string $source) {
    $this->perks->stamp(...$this->args);
    $claim = $this->perks->claim($this->member->id, $this->campaign->id);
    $end = now()->addMinutes(10)->startOfSecond();
    $this->{$source}->update(['ends_at' => $end]);
    $this->travelTo($end);
    expect(fn () => $this->perks->claim($this->member->id, $this->campaign->id))->toThrow(ModelNotFoundException::class);
    request()->session()->put('marketplace_identity', $this->host->id);
    expect(fn () => $this->perks->redeem($this->host->id, $this->market->id, $claim->code))->toThrow(ModelNotFoundException::class)
        ->and(DB::table('marketplace_perk_claims')->sole()->redeemed_at)->toBeNull();
})->with(['campaign', 'market']);

it('holds a reservation if sponsor funds no longer cover the full set of commitments', function () {
    $this->perks->stamp(...$this->args);
    $this->campaign->update(['funded_cents' => 200]);
    $claim = $this->perks->claim($this->member->id, $this->campaign->id);
    DB::table('marketplace_perk_claims')->insert(['campaign_id' => $this->campaign->id, 'identity_id' => $this->host->id,
        'cost_cents' => 100, 'code' => 'FUNDING-RESERVED']);
    $this->campaign->update(['funded_cents' => 100]);
    expect(fn () => $this->perks->claim($this->member->id, $this->campaign->id))->toThrow(ValidationException::class);
    request()->session()->put('marketplace_identity', $this->host->id);
    expect(fn () => $this->perks->redeem($this->host->id, $this->market->id, $claim->code))->toThrow(ValidationException::class)
        ->and(DB::table('marketplace_perk_claims')->whereNotNull('redeemed_at')->count())->toBe(0);
});
