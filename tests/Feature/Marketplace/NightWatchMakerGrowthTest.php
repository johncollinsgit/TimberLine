<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PaymentEvent;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\MakerPlusBilling;
use App\Services\Marketplace\MakerPlusReceipts;
use App\Services\Marketplace\MarketplaceStripePlatform;
use App\Services\Marketplace\NightWatchMakerGrowth;
use App\Services\Marketplace\NightWatchRevenue;
use App\Services\Marketplace\NightWatchTerritory;
use App\Services\Marketplace\NightWatchWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-03-10 15:00 UTC'));
    config(['marketplace.timezone' => 'America/New_York', 'marketplace.host' => 'market-growth.test',
        'marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.account_id' => 'acct_growth',
        'marketplace_watch.test_maker_ids' => []]);
    $this->shop = fn (CarbonImmutable $at) => Maker::create(['slug' => Str::random(), 'name' => 'Test Kitchen',
        'story' => 'Private', 'city' => 'Easley', 'created_at' => $at->utc()]);
    $this->growth = function () {
        $window = new NightWatchWindow(7, CarbonImmutable::now());
        app(NightWatchRevenue::class)->measure($window, new NightWatchTerritory($window));

        return app(NightWatchMakerGrowth::class)->measure($window);
    };
});

it('keeps each new shop in one local signup cohort and measures the first saved listing, including drafts', function () {
    $window = new NightWatchWindow(7, CarbonImmutable::now());
    $listing = fn ($maker, $at) => Listing::create(['maker_id' => $maker->id, 'created_at' => $at->utc(),
        'slug' => Str::random(), 'title' => 'Cup', 'description' => 'Stoneware', 'category' => 'Art',
        'images' => [], 'price_cents' => 1200, 'status' => 'draft']);
    $from = $window->from;
    $one = ($this->shop)($from);
    $listing($one, $from->subSecond());
    $listing($one, $from->addMinutes(8));
    $listing($one, $from->addMinutes(3));
    $listing(($this->shop)($window->to), $window->to);
    $listing(($this->shop)($from), $window->to->addSecond());
    $prior = ($this->shop)($window->priorTo->subSeconds(8));
    $listing($prior, $window->priorTo);
    $listing(($this->shop)($window->priorFrom), $window->priorTo->addSecond());
    ($this->shop)($window->priorTo->addSecond());
    ($this->shop)($window->priorFrom->subSecond());
    ($this->shop)($window->to->addSecond());
    $fixture = ($this->shop)($from);
    config(['marketplace_watch.test_maker_ids' => [$fixture->id]]);

    $db = DB::connection();
    $db->flushQueryLog();
    $db->enableQueryLog();
    $report = app(NightWatchMakerGrowth::class)->measure($window);
    $db->disableQueryLog();
    expect($db->getQueryLog())->toHaveCount(2)
        ->and($report['current'])->toMatchArray(['shops' => 3, 'first_product' => 2, 'median_product_seconds' => 90,
            'first_sale' => 0, 'median_sale_seconds' => null])
        ->and($report['previous'])->toMatchArray(['shops' => 2, 'first_product' => 1, 'median_product_seconds' => 8])
        ->and(json_encode($report))->not->toContain('Private', 'Kitchen', 'Easley', 'maker_id');
});

it('counts a shop only once when its live Plus checkout converts, excluding replays, reviews, trials and sandbox rows', function () {
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $shop = ($this->shop)(CarbonImmutable::now()->subDays(2));
    $other = ($this->shop)(CarbonImmutable::now()->subDays(2));
    $unpaid = ($this->shop)(CarbonImmutable::now()->subDays(2));
    $prior = ($this->shop)(CarbonImmutable::now()->subDays(8));
    $attempt = function ($maker, $options = []) use ($owner) {
        $uuid = (string) Str::uuid();
        DB::table(MakerPlusBilling::TABLE)->insert($options + ['uuid' => $uuid, 'maker_id' => $maker->id,
            'identity_id' => $owner->id, 'account_id' => 'acct_growth', 'livemode' => true,
            'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint(), 'api_version' => 'fixture',
            'price_id' => 'price_a', 'product_id' => 'prod_a', 'checkout_request' => '{}',
            'session_id' => 'cs_live_'.Str::random(), 'created_at' => $maker->created_at->addHour()]);

        return $uuid;
    };
    $receipt = function ($maker, $uuid, $invoice, $status = 'active', $amount = 800) {
        $event = 'evt_'.Str::random();
        PaymentEvent::create(['provider' => 'maker_plus', 'merchant_key' => 'acct_growth', 'event_id' => $event,
            'payload_hash' => hash('sha256', $event), 'payload' => ['attempt' => $uuid, 'livemode' => true], 'status' => 'processed']);
        Audit::create(['action' => 'maker_plus.reconciled', 'subject_id' => $maker->id, 'details' => [
            'attempt' => $uuid, 'event' => $event, 'status' => $status, 'invoice' => $invoice, 'charge' => 'ch_'.$invoice,
            'offer' => $amount === 500 ? 'monthly-v1' : 'monthly-v2', 'subtotal_cents' => $amount,
            'tax_cents' => 35, 'total_cents' => $amount + 35,
        ]]);
    };
    $attempt($shop, ['status' => 'expired']);
    $uuid = $attempt($shop);
    $receipt($shop, $uuid, 'in_one');
    $receipt($shop, $uuid, 'in_one');
    $receipt($shop, $uuid, 'in_two');
    $receipt($other, $attempt($other, ['livemode' => false]), 'in_test');
    $receipt($other, $attempt($other, ['platform_fingerprint' => 'foreign']), 'in_foreign');
    $attempt($other, ['session_id' => null]);
    $receipt($unpaid, $attempt($unpaid), 'in_trial', 'trialing', 0);
    $receipt($prior, $attempt($prior), 'in_later'); // Not paid by the previous period's cutoff.
    $report = ($this->growth)();
    expect($report['current'])->toMatchArray(['shops' => 3, 'plus_checkouts' => 2, 'plus_checkout_paid' => 1, 'plus_paid' => 1])
        ->and($report['previous'])->toMatchArray(['shops' => 1, 'plus_checkouts' => 1, 'plus_checkout_paid' => 0, 'plus_paid' => 0])
        ->and(app(MakerPlusReceipts::class)->forPayer($shop->id, $owner->id)[0])->not->toHaveKeys(['maker_id', 'checkout_at']);

    $receipt($shop, $uuid, 'in_one', 'review');
    $receipt($shop, $uuid, 'in_two', 'review');
    expect(($this->growth)()['current']['plus_paid'])->toBe(0);
    $receipt($other, $attempt($other), 'in_old', 'active', 500);
    expect(($this->growth)()['current'])->toMatchArray(['plus_checkouts' => 3, 'plus_paid' => 1, 'plus_checkout_paid' => 1]);
    config(['marketplace.stripe_platform.live' => false]);
    expect(($this->growth)()['current'])->toMatchArray(['plus_checkouts' => 0, 'plus_paid' => 0, 'plus_checkout_paid' => 0]);
    Http::assertNothingSent();
});

it('takes the earliest retained sale per new shop and counts each order once across lines and refunds', function () {
    $start = CarbonImmutable::now()->subDay();
    $first = ($this->shop)($start);
    $second = ($this->shop)($start);
    $prior = ($this->shop)($start->subWeek());
    $test = ($this->shop)($start);
    config(['marketplace_watch.test_maker_ids' => [$test->id]]);
    $window = new NightWatchWindow(7, CarbonImmutable::now());
    $line = fn ($maker, $refund = 0, $discount = 0) => (new OrderLine(['maker_id' => $maker->id, 'quantity' => 2,
        'refunded_quantity' => $refund, 'unit_price_cents' => 400, 'discount_cents' => $discount]))
        ->setRelation('maker', $maker)->setRelation('eventPickup', null);
    $window->recordSale($start->addMinutes(1), [$line($first, 2), $line($second, 0, 800), $line($test)], 'shipping');
    $window->recordSale($start->addMinutes(5), [$line($first), $line($first), $line($second, 1)], 'shipping');
    $window->recordSale($start->addMinutes(2), [$line($first), $line($prior)], 'pickup:1');
    $report = app(NightWatchMakerGrowth::class)->measure($window);
    expect($window->makerSaleTimes()[$first->id])->toHaveCount(2)
        ->and($window->makerSaleTimes())->not->toHaveKey($test->id)
        ->and($report['current'])->toMatchArray(['shops' => 2, 'first_sale' => 2, 'median_sale_seconds' => 210, 'median_product_seconds' => null])
        ->and($report['previous'])->toMatchArray(['shops' => 1, 'first_sale' => 0, 'median_sale_seconds' => null])
        ->and($window->values())->not->toHaveKeys(['paidPlus', 'makerSales']);
});

it('requires the same live payment and ledger evidence as reported revenue for a first sale', function () {
    $this->partialMock(MarketplaceStripePlatform::class, function ($mock) {
        $mock->shouldReceive('enabled')->andReturn(true);
    });
    $shop = ($this->shop)(CarbonImmutable::now()->subHours(2));
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    $store = Store::create(['tenant_id' => $tenant->id, 'host' => 'market-growth.test', 'name' => 'Market', 'verified_at' => now()]);
    $merchant = ['stripe_platform' => true, 'store_id' => $store->id, 'tenant_id' => $tenant->id,
        'account_id' => 'acct_growth', 'livemode' => true, 'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()];
    $checkout = Checkout::create(['provider' => 'stripe', 'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', 'growth'),
        'group_key' => 'shipping', 'status' => 'paid', 'expires_at' => now(), 'paid_at' => now()->subHour(),
        'provider_payment_ref' => 'pi_growth', 'provider_order_gid' => 'cs_growth', 'provider_session_ref' => 'cs_growth',
        'provider_cart' => ['payment_intent_id' => 'pi_growth'], 'snapshot' => ['merchant' => $merchant]]);
    $order = Order::create(['provider' => 'stripe', 'checkout_id' => $checkout->id, 'provider_order_gid' => 'cs_growth',
        'number' => 'MM-GROWTH', 'customer' => ['email' => 'buyer@example.test'], 'email_hash' => hash('sha256', 'buyer@example.test'),
        'group_key' => 'shipping', 'merchandise_cents' => 1200, 'total_cents' => 1200,
        'currency' => 'USD', 'status' => 'paid', 'test_mode' => false, 'shipping_allocated_at' => now()]);
    $line = $order->lines()->create(['maker_id' => $shop->id, 'listing_id' => 1, 'provider_line_gid' => 'li_growth',
        'title' => 'Cup', 'quantity' => 1, 'rate_id' => 1, 'unit_price_cents' => 1200, 'maker_unit_cents' => 1019]);
    expect(($this->growth)()['current']['first_sale'])->toBe(0);
    LedgerEntry::create(['maker_id' => $shop->id, 'order_line_id' => $line->id, 'source_key' => 'sale:'.$line->id,
        'kind' => 'merchandise', 'amount_cents' => 1019]);
    expect(($this->growth)()['current'])->toMatchArray(['first_sale' => 1, 'median_sale_seconds' => 3600]);
    foreach ([['review_required' => true], ['review_required' => false, 'status' => 'void'],
        ['status' => 'failed'], ['status' => 'paid', 'test_mode' => true]] as $changes) {
        $order->update($changes);
        expect(($this->growth)()['current']['first_sale'])->toBe(0);
    }
    Http::assertNothingSent();
});
