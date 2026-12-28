<?php

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Services\Marketplace\MakerDashboard;
use App\Services\Marketplace\MakerStats;
use App\Services\Marketplace\MarketplaceHostedShopify;
use Carbon\CarbonImmutable;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(Carbon::parse('2026-11-03 17:00:00', 'UTC'));
    config(['marketplace.timezone' => 'America/New_York', 'marketplace_watch.measure' => true]);
    $this->shop = Maker::create(['name' => 'Red Oak', 'slug' => 'oak', 'status' => 'approved', 'city' => 'Greenville', 'story' => 'Woodwork']);
    $this->other = Maker::create(['name' => 'Clay River', 'slug' => 'clay', 'status' => 'approved', 'city' => 'Greenville', 'story' => 'Pottery']);
    $this->dashboard = app(MakerDashboard::class);
    $this->order = fn (array $data = []) => Order::create($data + [
        'checkout_id' => Order::count() + 1, 'provider' => 'stripe', 'provider_order_gid' => Str::uuid(),
        'number' => 'MM-'.Str::random(8), 'customer' => ['email' => 'private@example.test'], 'email_hash' => hash('sha256', 'private@example.test'),
        'group_key' => 'pickup:1', 'merchandise_cents' => 600, 'total_cents' => 600, 'status' => 'paid', 'test_mode' => false,
    ]);
    $this->line = fn (Order $order, array $data = []) => $order->lines()->create($data + [
        'maker_id' => $this->shop->id, 'listing_id' => 1, 'provider_line_gid' => Str::random(),
        'title' => 'Spoon', 'quantity' => 1, 'unit_price_cents' => 600, 'maker_unit_cents' => 550, 'rate_id' => 1,
    ]);
    $this->event = fn (OrderLine $line, string $status, ?string $collected = null) => EventPickupLine::create([
        'order_line_id' => $line->id, 'market_id' => 1, 'organizer_assignment_id' => 1, 'organizer_identity_id' => 1,
        'status' => $status, 'terms' => [], 'collected_at' => $collected, 'reminder_at' => now()->subDay(), 'resolve_at' => now()->addDay(),
    ]);
});

it('fills equal local calendar windows across DST without inventing views for empty shops', function () {
    foreach ([1, 7, 13, 30, 90] as $length) {
        $report = $this->dashboard->report($this->shop, $length, CarbonImmutable::now());
        expect($report['days'])->toHaveCount(2 * $length)
            ->and($report['tracking_from'])->toBeNull()
            ->and(array_unique(array_column($report['days'], 'views')))->toBe([null])
            ->and(array_sum(array_column($report['days'], 'sales')))->toBe(0);
    }
    foreach ([0, 91] as $length) {
        expect(fn () => $this->dashboard->report($this->shop, $length, CarbonImmutable::now()))->toThrow(HttpException::class);
    }
    $this->other->update(['status' => 'pending']);
    expect(fn () => $this->dashboard->report($this->other, 7, CarbonImmutable::now()))->toThrow(HttpException::class);
});

it('reconciles net sales and order links with maker stats including partial refunds and hosted sales', function () {
    $order = ($this->order)(['created_at' => '2026-11-01 03:59:59']);
    $first = ($this->line)($order, ['quantity' => 3, 'discount_cents' => 101, 'refunded_quantity' => 1]);
    ($this->line)($order);
    ($this->line)($order, ['maker_id' => $this->other->id, 'unit_price_cents' => 4500]);
    foreach ([['test_mode' => true], ['review_required' => true], ['status' => 'pending']] as $exclude) {
        ($this->line)(($this->order)($exclude));
    }
    foreach ([[$this->shop->id, false], [$this->shop->id, true], [$this->other->id, false]] as [$shop, $test]) {
        Operation::create([
            'kind' => MarketplaceHostedShopify::FEE, 'uuid' => Str::uuid(), 'subject_id' => $shop, 'status' => 'receivable',
            'payload' => [], 'created_at' => '2026-11-01 04:00:00',
            'result' => ['number' => '#101', 'test' => $test, 'original_units' => 2, 'units' => 1, 'fulfillment' => 'FULFILLED',
                'gross_merchandise_cents' => 2000, 'original_merchandise_cents' => 1800, 'merchandise_cents' => 900],
        ]);
    }
    $report = $this->dashboard->report($this->shop, 3, CarbonImmutable::now());
    $stats = app(MakerStats::class)->report($this->shop, 3, CarbonImmutable::now());
    $previous = $report['days']['2026-10-31'];
    $current = $report['days']['2026-11-01'];
    expect($report['previous_from']->toDateString())->toBe('2026-10-29')
        ->and($report['from']->toDateString())->toBe('2026-11-01')
        ->and($previous['sales'])->toBe(1733)->toBe($stats['previous']['net_cents'])
        ->and($previous['orders']['sales'])->toBe([['id' => $order->id, 'line_id' => $first->id, 'label' => $order->number, 'hosted' => false, 'net_cents' => 1733]])
        ->and($current['sales'])->toBe(900)->toBe($stats['current']['net_cents'])
        ->and($current['orders']['sales'])->toBe([['id' => null, 'line_id' => null, 'label' => 'Shopify #101', 'hosted' => true, 'net_cents' => 900]])
        ->and($current['unconfirmed'])->toBe(1)->and($current['shipments'])->toBe(0)
        ->and($this->dashboard->report($this->other, 3, CarbonImmutable::now())['days']['2026-10-31']['sales'])->toBe(4500)
        ->and(json_encode($report))->not->toContain('private@example.test');
});

it('counts each completed method once per shop on its last handoff even when a pickup switched to shipping', function () {
    $order = ($this->order)(['created_at' => '2026-09-01 13:00:00']);
    $done = ['fulfillment_status' => 'fulfilled'];
    $early = ($this->line)($order, $done + ['fulfilled_at' => '2026-10-31 15:00:00']);
    $last = ($this->line)($order, $done + ['fulfilled_at' => '2026-11-01 05:00:00']);
    ($this->event)($early, 'collected', '2026-10-31 15:00:00');
    ($this->event)($last, 'collected', '2026-11-01 05:00:00');
    $shipped = ($this->line)($order, $done + ['fulfilled_at' => '2026-11-02 05:00:00', 'tracking_number' => 'TRK100']);
    ($this->event)($shipped, 'shipped');
    ($this->line)($order, $done + ['maker_id' => $this->other->id, 'fulfilled_at' => '2026-11-03 07:00:00']);
    $days = $this->dashboard->report($this->shop, 3, CarbonImmutable::now())['days'];
    expect(array_sum(array_column($days, 'sales')))->toBe(0)
        ->and(array_sum(array_column($days, 'pickups')))->toBe(1)
        ->and(array_sum(array_column($days, 'shipments')))->toBe(1)
        ->and(array_sum(array_column($days, 'unconfirmed')))->toBe(0)
        ->and($days['2026-11-01']['orders']['pickups'][0]['line_id'])->toBe($last->id)
        ->and($days['2026-11-02']['orders']['shipments'][0]['line_id'])->toBe($shipped->id);
    $before = $this->dashboard->report($this->shop, 2, CarbonImmutable::parse('2026-10-31 23:59:59', 'America/New_York'));
    expect(array_sum(array_column($before['days'], 'pickups')))->toBe(0);
});

it('keeps work in progress and uncertain handoffs out of completed totals', function () {
    $done = ['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()];
    $shipping = ['group_key' => 'shipping'];
    ($this->line)(($this->order)($shipping), $done + ['tracking_number' => 'TRK1']);
    ($this->line)(($this->order)($shipping), $done);
    ($this->line)(($this->order)(), ['fulfillment_status' => 'fulfilled']);
    ($this->line)(($this->order)(), ['fulfillment_status' => 'ready']);
    ($this->event)(($this->line)(($this->order)(), $done), 'reserved');
    ($this->event)(($this->line)(($this->order)()), 'collected');
    ($this->event)(($this->line)(($this->order)()), 'shipping_paid');
    $partial = ($this->order)($shipping);
    ($this->line)($partial, $done + ['tracking_number' => 'PARTIAL1']);
    ($this->line)($partial);
    foreach ([['test_mode' => true], ['review_required' => true], ['status' => 'pending']] as $exclude) {
        ($this->line)(($this->order)($exclude), $done);
    }
    $today = $this->dashboard->report($this->shop, 7, CarbonImmutable::now())['days']['2026-11-03'];
    expect($today)->toMatchArray(['pickups' => 0, 'shipments' => 1, 'unconfirmed' => 4])
        ->and($today['orders']['unconfirmed'])->toHaveCount(4);
});

it('keeps a switched order out of pickup totals through repeated updates and through the spring clock change', function () {
    $order = ($this->order)(['created_at' => '2026-03-01 15:00:00']);
    $line = ($this->line)($order);
    $event = ($this->event)($line, 'shipping_paid');
    $end = CarbonImmutable::parse('2026-03-10 23:59:59', 'America/New_York');
    $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => '2026-03-09 03:59:59', 'tracking_number' => 'SWITCH']);
    $waiting = $this->dashboard->report($this->shop, 3, $end)['days']['2026-03-08'];
    expect($waiting)->toMatchArray(['pickups' => 0, 'shipments' => 0, 'unconfirmed' => 1]);
    foreach (range(1, 2) as $attempt) {
        $event->update(['status' => 'shipped']);
        $days = $this->dashboard->report($this->shop, 3, $end)['days'];
        expect($days['2026-03-08'])->toMatchArray(['pickups' => 0, 'shipments' => 1, 'unconfirmed' => 0])
            ->and($days['2026-03-09']['shipments'])->toBe(0)
            ->and(array_sum(array_column($days, 'pickups')))->toBe(0);
    }
});

it('bounds report rows without truncating totals for busy shops', function () {
    foreach (range(1, 28) as $i) {
        ($this->line)(($this->order)(), ['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    }
    $today = $this->dashboard->report($this->shop, 90, CarbonImmutable::now())['days']['2026-11-03'];
    expect($today['sales'])->toBe(16800)->and($today['order_counts']['sales'])->toBe(28)
        ->and($today['pickups'])->toBe(28)->and($today['orders']['sales'])->toHaveCount(25)
        ->and($today['orders']['pickups'])->toHaveCount(25);
});

it('records only public human shop visits with private aggregate sources and blank pre-tracking dates', function () {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'makers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $phone = ['User-Agent' => 'Mozilla/5.0 (iPhone) Mobile Safari/604.1'];
    $url = 'https://makers.test/makers/oak';
    $this->get($url.'?visitor=1', $phone)->assertOk();
    foreach ([['User-Agent' => 'Googlebot'], ['Sec-GPC' => '1'], ['DNT' => '1'], ['Purpose' => 'prefetch']] as $excluded) {
        $this->get($url, $excluded + $phone)->assertOk();
    }
    $this->get($url.'?section=wrong', $phone)->assertRedirect();
    expect(DB::table('marketplace_shop_views')->count())->toBe(0);
    $referral = ['Referer' => 'https://www.google.com/search?q=private'];
    $visit = $this->get($url, $phone + $referral)->assertOk();
    $cookie = config('session.cookie');
    $this->withCookie($cookie, $visit->getCookie($cookie)->getValue());
    $this->get($url, $phone + $referral)->assertOk();
    expect(DB::table('marketplace_shop_views')->sum('views'))->toBe(1);
    $this->travel(31)->seconds();
    $this->get($url, $phone + $referral)->assertOk();
    $this->travel(31)->seconds();
    $this->get($url, $phone + ['Referer' => 'https://private.example.test/customer/123'])->assertOk();
    expect(DB::table('marketplace_shop_views')->sum('views'))->toBe(3);
    $this->travel(31)->seconds();
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $owner->id])->get($url, $phone)->assertOk();
    expect(DB::table('marketplace_shop_views')->sum('views'))->toBe(3);
    $this->get('https://makers.test/makers/clay', $phone)->assertOk();
    $this->travel(31)->seconds();
    $this->get('https://makers.test/makers/clay', $phone + ['Referer' => 'https://www.instagram.com/stories/private'])->assertOk();
    $this->travel(31)->seconds();
    $this->get('https://makers.test/makers/clay', $phone + ['Referer' => 'https://makers.test/shop'])->assertOk();
    $this->travel(1)->day();
    $result = $this->dashboard->report($this->shop, 7, CarbonImmutable::now());
    expect($result['tracking_from']->toDateString())->toBe('2026-11-03')
        ->and($result['days']['2026-11-02']['views'])->toBeNull()
        ->and($result['days']['2026-11-03']['views'])->toBe(3)
        ->and($result['days']['2026-11-03']['sources'])->toEqual(['Search engines' => 2, 'Other websites' => 1])
        ->and($result['days']['2026-11-04']['views'])->toBe(0)
        ->and($this->dashboard->report($this->other, 7, CarbonImmutable::now())['days']['2026-11-03']['sources'])
        ->toEqual(['Direct or unknown' => 1, 'Social media' => 1, 'Marketplace links' => 1])
        ->and(DB::table('marketplace_shop_views')->get()->toJson())->not->toContain('private');
    config(['marketplace_watch.measure' => false]);
    $this->get('https://makers.test/makers/clay', $phone)->assertOk();
    expect(DB::table('marketplace_shop_views')->sum('views'))->toBe(6);
    expect($this->dashboard->report($this->shop, 7, CarbonImmutable::now())['tracking_from'])->toBeNull();
});
