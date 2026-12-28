<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PaymentEvent;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\PickupOffer;
use App\Models\Marketplace\PickupProgram;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MakerPlusBilling;
use App\Services\Marketplace\MarketplaceAccounting;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\MarketplaceStripePlatform;
use App\Services\Marketplace\NightWatchMetrics;
use App\Services\Marketplace\NightWatchWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-28 16:00 UTC'));
    config(['marketplace.timezone' => 'America/New_York', 'marketplace.host' => 'night-market.test']);
    $this->owner = Identity::create(['email' => 'person@example.test', 'active' => true]);
    $this->shop = fn (int $i) => Maker::create(['name' => "Shop $i", 'slug' => "shop-$i",
        'city' => 'Easley', 'story' => 'Stoneware', 'status' => 'approved', 'approved_at' => now()]);
    $this->market = fn (int $i, string $address) => Market::create(['slug' => "market-$i", 'name' => "Market $i",
        'address' => $address, 'kind' => 'market', 'timezone' => 'America/New_York', 'starts_at' => now()->addDays(10),
        'ends_at' => now()->addDays(10)->addHours(4), 'status' => 'published', 'created_by' => User::factory()->create()->id]);
    $this->platform = function () {
        config(['marketplace.stripe_platform.account_id' => 'acct_fixture', 'marketplace.stripe_platform.live' => true]);
        // Exercise the real read-only ledger against isolated fixtures. No provider or production credentials.
        $this->partialMock(MarketplaceStripePlatform::class, function ($mock) {
            $mock->shouldReceive('enabled')->andReturn(true);
        });
        $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
        $store = Store::create(['tenant_id' => $tenant->id, 'host' => 'night-market.test', 'name' => 'Market', 'verified_at' => now()]);

        return ['stripe_platform' => true, 'store_id' => $store->id, 'tenant_id' => $tenant->id,
            'account_id' => 'acct_fixture', 'livemode' => true, 'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()];
    };
    $this->snapshot = fn (int $days = 7) => app(NightWatchMetrics::class)->snapshot($days);
});

it('compares the same local time across daylight saving and counts first approvals once', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-10 15:00 UTC')); // 11 a.m. Tuesday
    foreach (['2026-03-03 15:59', '2026-03-03 16:01', '2026-03-08 04:59', '2026-03-08 05:00', '2026-03-10 15:01'] as $at) {
        Identity::create(['email' => Str::random().'@example.test', 'created_at' => $at.':00', 'active' => true]);
    }
    $maker = ($this->shop)(1);
    foreach ([now()->subDays(4), now()->subDay()] as $approved) {
        Audit::create(['action' => 'maker.approved', 'subject_id' => $maker->id, 'created_at' => $approved]);
    }
    $report = ($this->snapshot)();
    expect($report['previous']['members'])->toBe(1)
        ->and($report['current']['members'])->toBe(2)
        ->and($report['current']['approvals'])->toBe(1)
        ->and($report['comparison'])->toHaveCount(7)
        ->and(array_sum(array_column($report['comparison'], 'members')))->toBe($report['previous']['members'])
        ->and($report['series'][2]['approvals'])->toBe(1)
        ->and($report['series'][3]['members'])->toBe(1)
        ->and($report['series'][4]['members'])->toBe(1)
        ->and(($this->snapshot)(30)['series'])->toHaveCount(30)
        ->and(($this->snapshot)(1)['series'])->toHaveCount(1)
        ->and(($this->snapshot)(90)['series'])->toHaveCount(90);
});

it('includes public topics, counts private activity and collapses duplicate reports without exposing content', function () {
    $writer = $this->owner->id;
    DB::table('marketplace_social_people')->insert(['identity_id' => $writer, 'discoverable' => true, 'public_name' => 'Market visitor']);
    foreach (['public', 'private'] as $visibility) {
        $circle = DB::table('marketplace_circles')->insertGetId(['name' => $visibility, 'visibility' => $visibility,
            'founder_identity_id' => $writer, 'introduction' => 'Notes', 'created_at' => now()]);
        $post = fn ($parent = null) => CommunityEntry::create(['identity_id' => $writer, 'request_key' => (string) Str::uuid(),
            'public_name' => 'Market visitor', 'body' => $visibility.' discussion', 'actor_kind' => 'person', 'parent_id' => $parent,
            'status' => 'published', 'published_at' => now()]);
        $entry = $post();
        $post($entry->id);
        DB::table('marketplace_circle_posts')->insert(['entry_id' => $entry->id, 'circle_id' => $circle]);
    }
    $conversation = DB::table('marketplace_maker_conversations')->insertGetId(['maker_id' => ($this->shop)(1)->id, 'identity_id' => $writer]);
    DB::table('marketplace_maker_messages')->insert(['conversation_id' => $conversation, 'request_id' => (string) Str::uuid(),
        'from_maker' => false, 'created_at' => now(), 'body' => 'Private question']);
    foreach ([1, 2, 3] as $person) {
        DB::table('marketplace_social_reports')->insert(['reporter_id' => $person, 'target_kind' => 'maker', 'target_id' => 1,
            'reason' => 'Spam', 'created_at' => now()]);
    }
    $data = ($this->snapshot)();
    expect($data['current'])->toMatchArray(['messages' => 1, 'circles' => 2, 'posts' => 2, 'comments' => 2])
        ->and($data['attention']['reports'])->toBe(1)
        ->and($data['topics'])->toHaveCount(1)
        ->and($data['topics'][0])->toMatchArray(['title' => 'public discussion', 'comments' => 1])
        ->and(json_encode($data))->not->toContain('private discussion', 'Private question', '@example.test');
    DB::table('marketplace_circles')->update(['visibility' => 'private']);
    expect(app(NightWatchMetrics::class)->publicTopics(7))->toBeEmpty();
});

it('counts each approved pickup shop once, keeps zero-coverage dates and separates towns by state', function () {
    $market = ($this->market)(1, 'Main St, Anderson, SC 29621');
    ($this->market)(2, 'Saluda, NC');
    ($this->market)(3, 'Saluda, SC');
    ($this->market)(7, 'Franklin, GA');
    ($this->market)(4, 'Flat Rock, NC'); // more than one Census place
    ($this->market)(5, 'Unknown');
    ($this->market)(6, 'Greenville, SC')->update(['status' => 'cancelled']);
    $place = PickupLocation::create(['name' => 'Fair', 'address' => 'Tent 1', 'instructions' => 'Near gate',
        'shopify_location_gid' => 'eb:market:test', 'active' => true]);
    $market->update(['pickup_location_id' => $place->id]);
    $claim = MarketOrganizer::create(['identity_id' => $this->owner->id, 'market_id' => $market->id, 'requested_name' => 'Fair', 'status' => 'approved']);
    PickupProgram::create(['market_id' => $market->id, 'organizer_assignment_id' => $claim->id, 'active' => true]);
    DB::table('marketplace_saved_events')->insert(['identity_id' => $this->owner->id, 'market_id' => $market->id, 'saved_at' => now(), 'maker_ids' => '[]']);
    $add = function (int $n) use ($market, $place) {
        $shop = ($this->shop)($n);
        $market->makers()->attach($shop->id, ['status' => 'approved']);
        foreach (['cup', 'mug'] as $name) {
            $product = Listing::create(['maker_id' => $shop->id, 'slug' => $name.$n, 'title' => $name, 'category' => 'Art',
                'description' => 'A small cup', 'images' => [], 'price_cents' => 1000, 'shipping' => false, 'status' => 'approved',
                'pickup_location_ids' => [$place->id]]);
            PickupOffer::create(['maker_id' => $shop->id, 'market_id' => $market->id, 'listing_id' => $product->id,
                'accepted_by' => $this->owner->id, 'kind' => 'resellable', 'terms' => 'Normal terms', 'active' => true]);
        }

        return $shop;
    };
    $add(1);
    $add(2);
    $add(3);
    $data = ($this->snapshot)();
    $progress = fn () => collect(($this->snapshot)()['areas'])->firstWhere('name', 'Anderson')['makers'];
    expect($data['areas'][0])->toMatchArray(['name' => 'Anderson', 'state' => 'SC', 'markets' => 1, 'saves' => 1, 'makers' => 3])
        ->and($data['upcoming_makers'])->toBe(3)
        ->and($data['areas'])->toHaveCount(3)
        ->and($data['areas'][1])->toMatchArray(['name' => 'Saluda', 'state' => 'NC', 'makers' => 0])
        ->and($data['areas'][2])->toMatchArray(['name' => 'Saluda', 'state' => 'SC', 'makers' => 0]);
    $add(4);
    $fifth = $add(5);
    expect($progress())->toBe(5);
    $market->makers()->updateExistingPivot($fifth->id, ['status' => 'withdrawn']);
    expect($progress())->toBe(4);
    $market->makers()->updateExistingPivot($fifth->id, ['status' => 'approved']);
    expect($progress())->toBe(5);
    $claim->update(['status' => 'revoked']);
    expect($progress())->toBe(0);
});

it('counts only paid live Maker Plus invoices once across repeated reconciliations and includes collected channel fees', function () {
    config(['marketplace.stripe_platform.account_id' => 'acct_fixture', 'marketplace.stripe_platform.live' => true]);
    $maker = ($this->shop)(1);
    $attempt = (string) Str::uuid();
    $subscription = ['uuid' => $attempt, 'maker_id' => $maker->id, 'identity_id' => $this->owner->id, 'account_id' => 'acct_fixture',
        'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint(), 'api_version' => 'fixture',
        'livemode' => true, 'price_id' => 'price_a', 'product_id' => 'prod_a', 'checkout_request' => '{}', 'status' => 'active'];
    DB::table(MakerPlusBilling::TABLE)->insert($subscription);
    $record = function ($invoice, $days, $status = 'active', array $totals = []) use (&$maker, &$attempt) {
        $event = 'evt_'.Str::random();
        PaymentEvent::create(['provider' => 'maker_plus', 'merchant_key' => 'acct_fixture', 'event_id' => $event,
            'payload_hash' => hash('sha256', $event), 'payload' => ['attempt' => $attempt, 'livemode' => true], 'status' => 'processed']);
        Audit::create(['action' => 'maker_plus.reconciled', 'subject_id' => $maker->id, 'created_at' => now()->subDays($days),
            'details' => ['attempt' => $attempt, 'event' => $event, 'status' => $status, 'invoice' => $invoice, 'charge' => 'ch_'.$invoice,
                'subtotal_cents' => 500, 'tax_cents' => 35, 'total_cents' => 535, ...$totals]]);
    };
    $record('in_jan', 35);
    $record('in_jan', 5);
    $record('in_feb', 4);
    $record('in_feb', 3);
    $record('in_mar', 2, 'past_due');
    $receipt = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => 1,
        'status' => 'receivable', 'payload' => [], 'result' => ['fee_cents' => 200, 'test' => false]]);
    foreach ([['billed', 200], ['collected', 200], ['collected', -25]] as [$status, $delta]) {
        Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'mm_fee_evidence', 'subject_id' => $receipt->id,
            'status' => $status, 'payload' => ['delta' => $delta]]);
    }
    $summary = ($this->snapshot)();
    expect($summary['current'])->toMatchArray(['subscriptions' => 1, 'plus_cents' => 500, 'plus_tax_cents' => 35, 'revenue_cents' => 675, 'hosted_cents' => 175, 'missing_costs' => 3, 'cost_cents' => 0, 'gross_sales_cents' => 0])
        ->and($summary['series'][2]['plus_cents'])->toBe(500)
        ->and($summary['unmapped_cents'])->toBe(675)
        ->and(($this->snapshot)(30)['previous']['plus_cents'])->toBe(500);
    $original = [$maker, $attempt];
    $maker = ($this->shop)(2);
    $attempt = (string) Str::uuid();
    DB::table(MakerPlusBilling::TABLE)->insert(['uuid' => $attempt, 'maker_id' => $maker->id, 'price_id' => 'price_b'] + $subscription);
    $new = ['offer' => 'monthly-v2', 'subtotal_cents' => 800, 'tax_cents' => 49, 'total_cents' => 849];
    $record('in_eight', 2, 'active', $new);
    $record('in_eight', 1, 'active', $new);
    $record('in_bad', 1, 'active', ['offer' => 'monthly-v2']);
    expect(($this->snapshot)()['current'])->toMatchArray([
        'subscriptions' => 2, 'plus_cents' => 1300, 'plus_tax_cents' => 84, 'revenue_cents' => 1475,
    ]);
    $record('in_eight', 0, 'review');
    expect(($this->snapshot)()['current']['plus_cents'])->toBe(500);
    [$maker, $attempt] = $original;
    DB::table(MakerPlusBilling::TABLE)->update(['livemode' => false]);
    expect(($this->snapshot)()['current']['plus_cents'])->toBe(0);
    DB::table(MakerPlusBilling::TABLE)->update(['livemode' => true]);
    $record('in_feb', 0, 'review');
    expect(($this->snapshot)()['current']['plus_cents'])->toBe(0);
    Http::assertNothingSent();
});

it('keeps legacy fulfillment unclassified and counts distinct sellers across days and per order', function () {
    $now = CarbonImmutable::now();
    $window = new NightWatchWindow(7, $now);
    $shop = ($this->shop)(1);
    $line = (new OrderLine(['maker_id' => $shop->id, 'quantity' => 3, 'refunded_quantity' => 1, 'unit_price_cents' => 400, 'discount_cents' => 30]))
        ->setRelation('maker', $shop)->setRelation('eventPickup', null);
    $window->recordSale($now, [$line, clone $line], 'legacy');
    $window->recordSale($now->subDay(), [$line], 'pickup:12');
    $window->recordSale($now->subDays(7), [$line], null);
    $line->refunded_quantity = 3;
    $window->recordSale($now, [$line], 'shipping');
    $data = $window->values();
    expect($data['current'])->toMatchArray(['unknown_orders' => 1, 'unknown_items' => 4, 'unknown_sales_cents' => 1560,
        'pickup_orders' => 1, 'shipping_orders' => 0, 'active_makers' => 1, 'unknown_active_makers' => 1])
        ->and($data['previous']['unknown_sales_cents'])->toBe(780)
        ->and($data['comparison'][6]['active_makers'])->toBe(1)
        ->and($data['selling_makers'][0])->toMatchArray(['orders' => 2, 'items' => 6]);
});

it('treats a paid shipping replacement as shipped without counting the same market, seller or receipt twice', function () {
    $now = CarbonImmutable::now();
    $window = new NightWatchWindow(1, $now);
    $shop = ($this->shop)(1);
    $terms = ['market_id' => 10, 'market' => 'Original market', 'address' => 'Private test address'];
    $line = fn ($status) => (new OrderLine(['maker_id' => $shop->id, 'quantity' => 1, 'unit_price_cents' => 1200]))
        ->setRelation('maker', $shop)->setRelation('eventPickup', new EventPickupLine(['market_id' => 10, 'terms' => $terms, 'status' => $status]));
    $window->recordSale($now, [$line('collected'), $line('shipping_paid'), $line('shipped')], 'pickup:12');
    $data = $window->values();
    expect($data['current'])->toMatchArray(['active_makers' => 1, 'active_markets' => 1,
        'shipping_active_markets' => 1, 'pickup_active_markets' => 1, 'shipping_sales_cents' => 2400, 'pickup_sales_cents' => 1200])
        ->and($data['selling_markets'][0])->toMatchArray(['name' => 'Original market', 'items' => 3, 'orders' => 1, 'shipping_orders' => 1, 'pickup_orders' => 1])
        ->and($data['selling_makers'][0])->toMatchArray(['name' => 'Shop 1', 'items' => 3, 'orders' => 1, 'shipping_orders' => 1, 'pickup_orders' => 1])
        ->and(json_encode($data))->not->toContain('Private test address');
});

it('tracks verified merchandise and only platform costs separately from monthly operating estimates', function () {
    $merchant = ($this->platform)();
    $maker = ($this->shop)(1);
    $fees = ['marketplace_cents' => 120, 'processing_cents' => 61, 'sold_item_cents' => 0];
    $sale = ['listing_id' => 1, 'maker_id' => $maker->id, 'price_cents' => 1200, 'quantity' => 1,
        'discount_unit_cents' => 0, 'maker_total_cents' => 1019, 'fees' => $fees];
    $checkout = Checkout::create(['provider' => 'stripe', 'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', 'fees'),
        'group_key' => 'shipping', 'status' => 'paid', 'expires_at' => now(), 'paid_at' => now()->subDay(),
        'provider_payment_ref' => 'pi_cost', 'provider_order_gid' => 'cs_cost', 'provider_session_ref' => 'cs_cost',
        'provider_cart' => ['payment_intent_id' => 'pi_cost', 'shipping_tax_cents' => 0,
            'settled_lines' => [1 => ['id' => 'li_cost', 'amount_total' => 1280]]],
        'snapshot' => ['merchant' => $merchant, 'lines' => [$sale], 'shipping_subsidy_cents' => 90]]);
    $order = Order::create(['provider' => 'stripe', 'checkout_id' => $checkout->id, 'provider_order_gid' => 'cs_cost',
        'number' => 'MM-FEE', 'customer' => ['email' => 'fee@example.test'], 'email_hash' => hash('sha256', 'fee@example.test'),
        'group_key' => 'shipping', 'merchandise_cents' => 1200, 'discount_cents' => 0, 'tax_cents' => 80, 'total_cents' => 1280,
        'currency' => 'USD', 'status' => 'paid', 'test_mode' => false, 'shipping_allocated_at' => now(),
        'processing_cost_cents' => 69, 'shipping_subsidy_cents' => 90]);
    $line = $order->lines()->create(['maker_id' => $maker->id, 'listing_id' => 1, 'provider_line_gid' => 'li_cost',
        'title' => 'Pot', 'quantity' => 1, 'rate_id' => 1, 'unit_price_cents' => 1200, 'maker_unit_cents' => 1019,
        'maker_total_cents' => 1019, 'shipping_credit_cents' => 90, 'discount_cents' => 0,
        'fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
    foreach (['sale' => ['merchandise', 1019], 'shipping' => ['shipping', 90]] as $key => [$kind, $cents]) {
        LedgerEntry::create(['maker_id' => $maker->id, 'order_line_id' => $line->id,
            'source_key' => $key.':'.$line->id, 'kind' => $kind, 'amount_cents' => $cents]);
    }
    Operation::create(['kind' => 'mm_pilot_terms', 'uuid' => (string) Str::uuid(), 'subject_id' => 2, 'status' => 'active',
        'payload' => ['version' => 2, 'codex_cents' => 1100, 'overhead_cents' => 2500]]);
    expect(app(MarketplaceAccounting::class)->report()['issues'])->toBeEmpty();
    $snapshot = ($this->snapshot)(1);
    $costs = ['gross_sales_cents' => 1200, 'cost_cents' => 98, 'processing_cost_cents' => 8, 'shipping_cost_cents' => 90,
        'revenue_cents' => 120, 'missing_costs' => 0];
    expect($snapshot['monthly_estimates'])->toEqual(['codex_cents' => 1100, 'overhead_cents' => 2500])
        ->and($snapshot['current']['cost_cents'])->toBe(0)
        ->and($snapshot['previous'])->toMatchArray($costs)
        ->and($snapshot['comparison'][0])->toMatchArray($costs)
        ->and(($this->snapshot)()['series'][5])->toMatchArray($costs);
    $saved = $checkout->snapshot;
    $checkout->update(['snapshot' => array_replace_recursive($saved, ['lines' => [0 => ['fees' => 'legacy']]])]);
    expect(($this->snapshot)()['current'])->toMatchArray(['gross_sales_cents' => 1200, 'cost_cents' => 90, 'missing_fees' => 1, 'missing_costs' => 1]);
    $checkout->update(['snapshot' => $saved]);
    $order->update(['processing_cost_cents' => 50]);
    expect(($this->snapshot)()['current'])->toMatchArray(['cost_cents' => 90, 'processing_cost_cents' => 0, 'missing_costs' => 0]);
    $order->update(['processing_cost_cents' => null]);
    expect(($this->snapshot)()['current'])->toMatchArray(['cost_cents' => 90, 'processing_cost_cents' => 0, 'missing_costs' => 1]);
    Http::assertNothingSent();
});

it('reconciles mixed lines against the ledger, hides small groups and preserves historical market towns', function () {
    $merchant = ($this->platform)();
    $anderson = ($this->market)(1, 'Main St, Anderson, SC 29621');
    $greenville = ($this->market)(2, 'High St, Greenville, SC');
    $items = [];
    foreach ([1, 2, 3] as $n) {
        $maker = ($this->shop)($n);
        $item = ['listing_id' => $n, 'maker_id' => $maker->id, 'price_cents' => 1200, 'quantity' => $n === 1 ? 2 : 1,
            'discount_unit_cents' => $n === 1 ? 50 : 0, 'maker_total_cents' => $n === 1 ? 2050 : 1000,
            'fees' => ['marketplace_cents' => $n === 1 ? 240 : 120, 'processing_cents' => $n === 1 ? 110 : 80, 'sold_item_cents' => 0]];
        if ($n < 3) {
            $date = $n === 1 ? $anderson : $greenville;
            $item['pickup_terms'] = ['market_id' => $date->id, 'address' => $date->address, 'organizer_total_cents' => $n === 1 ? 46 : 24];
        }
        $items[] = $item;
    }
    $sale = function (int $buyer) use ($merchant, $items) {
        $group = 'shipping';
        $pi = 'pi_'.$buyer;
        $checkout = Checkout::create(['provider' => 'stripe', 'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', 's'.$buyer),
            'group_key' => $group, 'status' => 'paid', 'expires_at' => now(), 'paid_at' => now()->subDays(2),
            'provider_payment_ref' => $pi, 'provider_order_gid' => 'cs_'.$buyer, 'provider_session_ref' => 'cs_'.$buyer,
            'provider_cart' => ['payment_intent_id' => $pi, 'shipping_tax_cents' => 0, 'settled_lines' => [
                1 => ['id' => 'li_1', 'amount_total' => 2460], 2 => ['id' => 'li_2', 'amount_total' => 1280], 3 => ['id' => 'li_3', 'amount_total' => 1280]]],
            'snapshot' => ['merchant' => $merchant, 'lines' => $items]]);
        $order = Order::create(['provider' => 'stripe', 'checkout_id' => $checkout->id, 'provider_order_gid' => 'cs_'.$buyer,
            'number' => 'MM-'.$buyer, 'customer' => ['email' => $buyer.'@example.test'], 'email_hash' => hash('sha256', $buyer.'@example.test'),
            'group_key' => $group, 'merchandise_cents' => 4800, 'discount_cents' => 100, 'tax_cents' => 320, 'total_cents' => 5020,
            'currency' => 'USD', 'status' => 'paid', 'test_mode' => false, 'shipping_allocated_at' => now()]);
        foreach ($items as $item) {
            $line = $order->lines()->create(['maker_id' => $item['maker_id'], 'listing_id' => $item['listing_id'],
                'provider_line_gid' => 'li_'.$item['listing_id'], 'title' => 'Ceramics', 'quantity' => $item['quantity'], 'rate_id' => 1,
                'unit_price_cents' => 1200, 'maker_unit_cents' => intdiv($item['maker_total_cents'], $item['quantity']),
                'maker_total_cents' => $item['maker_total_cents'], 'discount_cents' => $item['discount_unit_cents'] * $item['quantity'],
                'fulfilled_at' => now()->subDay(), 'fulfillment_status' => 'fulfilled']);
            $entry = ['maker_id' => $line->maker_id, 'order_line_id' => $line->id];
            LedgerEntry::create($entry + ['source_key' => 'sale:'.$line->id, 'kind' => 'merchandise', 'amount_cents' => $line->makerTotalCents()]);
            if ($item['quantity'] === 2) {
                $uuid = (string) Str::uuid();
                Operation::create(['uuid' => $uuid, 'kind' => 'native_refund', 'subject_id' => $line->id, 'status' => 'completed',
                    'payload' => ['quantity' => 1, 'shipping_cents' => 0, 'expected_cents' => 1230, 'merchant' => $merchant, 'payment_intent' => $pi],
                    'result' => ['status' => 'succeeded', 'id' => 're_'.$buyer, 'currency' => 'usd', 'payment_intent' => $pi, 'amount' => 1230,
                        'metadata' => ['marketplace_refund' => $uuid, 'marketplace_checkout' => $checkout->uuid]]]);
                LedgerEntry::create($entry + ['source_key' => 'native-refund:re_'.$buyer.':'.$line->id, 'kind' => 'refund', 'amount_cents' => -1025]);
                $line->update(['refunded_quantity' => 1]);
            }
            if (isset($item['pickup_terms'])) {
                $share = $item['quantity'] === 2 ? 23 : 24;
                EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $item['pickup_terms']['market_id'],
                    'terms' => $item['pickup_terms'], 'organizer_assignment_id' => 1, 'organizer_identity_id' => $this->owner->id,
                    'organizer_accrued_cents' => $share, 'status' => 'collected', 'collected_at' => now()->subDay(),
                    'reminder_at' => now()->subDays(2), 'resolve_at' => now()->addDay()]);
                DB::table('marketplace_pickup_organizer_entries')->insert(['order_line_id' => $line->id, 'identity_id' => $this->owner->id,
                    'retained_quantity' => 1, 'amount_cents' => $share, 'created_at' => now()]);
            }
        }
    };
    $sale(1);
    expect(app(MarketplaceAccounting::class)->report()['issues'])->toBeEmpty();
    $one = ($this->snapshot)();
    expect($one['current'])->toMatchArray(['orders' => 1, 'pickups' => 1, 'commission_cents' => 263,
        'captured_cents' => 5020, 'refunds_cents' => 1230, 'sales_cents' => 3550, 'tax_cents' => 240,
        'gross_sales_cents' => 4800, 'cost_cents' => 0, 'missing_costs' => 1, 'maker_cents' => 3025, 'organizer_cents' => 47, 'first_sales' => 3, 'held' => 0])
        ->and($one['unmapped_cents'])->toBe(263)
        ->and($one['current'])->toMatchArray(['pickup_orders' => 1, 'shipping_orders' => 1, 'items' => 3,
            'pickup_items' => 2, 'shipping_items' => 1, 'pickup_sales_cents' => 2350, 'shipping_sales_cents' => 1200,
            'active_makers' => 3, 'active_markets' => 2, 'shipping_active_makers' => 1, 'pickup_active_makers' => 2, 'unknown_items' => 0]);
    $order = Order::where('number', 'MM-1')->firstOrFail();
    $order->update(['processing_cost_cents' => 300]);
    expect(($this->snapshot)()['current'])->toMatchArray(['missing_costs' => 1, 'processing_cost_cents' => 0]);
    $refund = Operation::where('kind', 'native_refund')->firstOrFail();
    $line = $order->lines()->findOrFail($refund->subject_id);
    $case = Operation::create(['kind' => 'mm_refund_recovery', 'subject_id' => $line->id, 'uuid' => (string) Str::uuid(), 'status' => 'completed',
        'payload' => ['maker_id' => $line->maker_id, 'order_id' => $order->id, 'live' => true, 'refund_id' => 're_1', 'refund_uuid' => $refund->uuid],
        'result' => ['fee_cents' => 65, 'refund_fee_cents' => -8, 'refund_transaction' => 'txn_returned']]);
    LedgerEntry::create(['maker_id' => $line->maker_id, 'order_line_id' => $line->id, 'source_key' => 'cancel-fee:'.$case->uuid,
        'kind' => 'cancellation_fee', 'amount_cents' => -65]);
    // 300 processor charge less 215 retained maker fees, 65 recovered and 8 returned by Stripe.
    expect(($this->snapshot)()['current'])->toMatchArray(['missing_costs' => 0, 'processing_cost_cents' => 12, 'cost_cents' => 12]);
    $sale(2);
    $sale(3);
    $anderson->update(['address' => 'Changed, Atlanta, GA']);
    $data = ($this->snapshot)();
    expect($data['current']['first_sales'])->toBe(3)
        ->and($data['series'][4])->toMatchArray(['orders' => 3, 'pickup_orders' => 3, 'shipping_orders' => 3, 'items' => 9, 'pickup_items' => 6, 'shipping_items' => 3,
            'pickup_sales_cents' => 7050, 'shipping_sales_cents' => 3600, 'active_makers' => 3, 'active_markets' => 2])
        ->and($data['selling_markets'])->toHaveCount(2)
        ->and($data['selling_markets'][0])->toMatchArray(['name' => 'Market 2', 'sales_cents' => 3600, 'pickup_orders' => 3, 'shipping_orders' => 0])
        ->and($data['selling_markets'][1])->toMatchArray(['name' => 'Market 1', 'sales_cents' => 3450, 'pickup_orders' => 3, 'shipping_orders' => 0])
        ->and($data['selling_makers'])->toHaveCount(3)
        ->and(array_sum(array_column($data['selling_makers'], 'sales_cents')))->toBe(10650)
        ->and($data['current']['revenue_cents'])->toBe(789)
        ->and($data['unmapped_cents'])->toBe(360)
        ->and(collect($data['areas'])->firstWhere('name', 'Anderson')['commission_cents'])->toBe(141)
        ->and(collect($data['areas'])->firstWhere('name', 'Greenville')['series'][4]['commission_cents'])->toBe(288)
        ->and(json_encode($data))->not->toContain('Main St', 'High St', 'acct_fixture', '@example.test');
    EventPickupLine::where('market_id', $anderson->id)->first()->update(['private_details' => ['alternative_at' => now()->toIso8601String()]]);
    expect(($this->snapshot)()['unmapped_cents'])->toBe(501);
    Order::where('number', 'MM-1')->update(['review_required' => true]);
    expect(($this->snapshot)()['current'])->toMatchArray(['held' => 3, 'revenue_cents' => 0, 'gross_sales_cents' => 0, 'cost_cents' => 0]);
    Order::query()->update(['test_mode' => true]);
    expect(($this->snapshot)()['current'])->toMatchArray(['orders' => 0, 'held' => 0, 'revenue_cents' => 0]);
    Http::assertNothingSent();
});

it('keeps a regional calendar bounded and reports newly submitted applications and open problems', function () {
    $staff = User::factory()->create();
    $rows = [];
    for ($n = 1; $n <= 240; $n++) {
        $rows[] = ['slug' => 'town-'.$n, 'name' => 'Town fair '.$n, 'kind' => 'market', 'status' => 'published',
            'address' => $n % 2 ? 'Main Street, Downtown Anderson, SC 29621' : 'Main St, Brevard, NC',
            'timezone' => 'America/New_York', 'created_at' => now(), 'starts_at' => now()->addDays(4),
            'ends_at' => now()->addDays(4)->addHours(4), 'created_by' => $staff->id];
    }
    foreach (array_chunk($rows, 60) as $batch) {
        DB::table('marketplace_markets')->insert($batch);
    }
    $shop = ($this->shop)(1);
    $pending = ($this->shop)(2);
    $pending->update(['status' => 'pending', 'approved_at' => null]);
    DB::table('marketplace_maker_applications')->insert(['id' => (string) Str::uuid(), 'market_id' => Market::min('id'),
        'maker_id' => $shop->id, 'revision' => 1, 'status' => 'submitted', 'submission' => '{}', 'submitted_at' => now()]);
    DB::table('marketplace_alert_deliveries')->insert(['identity_id' => $this->owner->id, 'delivery_key' => 'sample',
        'delivery_ref' => (string) Str::uuid(), 'channel' => 'email', 'state' => 'unknown', 'maker_ids' => '[]', 'updated_at' => now()]);
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $data = ($this->snapshot)(30);
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect($data['current'])->toMatchArray(['markets' => 240, 'applications' => 1, 'approvals' => 1])
        ->and($data['upcoming'])->toBe(240)
        ->and($data['areas'])->toHaveCount(2)
        ->and($data['areas'][0]['markets'])->toBe(120)
        ->and($data['attention'])->toMatchArray(['failures' => 1, 'pending_makers' => 1])
        ->and(count($queries))->toBeLessThan(50);
    Http::assertNothingSent();
});
