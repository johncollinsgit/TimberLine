<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\User;
use App\Services\Marketplace\MakerPromise;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\MarketplaceHq;
use Carbon\CarbonImmutable;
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

it('serves a session-free invite, a distinct booth code and only records invitation opens once per session', function () {
    $this->withVite();
    $card = $this->get($this->site.'/invite')->assertOk()->assertHeader('X-Marketplace-Card', 'public')->assertSee('data:image/svg+xml;base64,', false)->assertSee('join?role=maker&amp;via=invite', false)->assertDontSee('csrf-token');
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $directory = storage_path('framework/testing/marketplace-console');
        Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/invite-maker.html', $card->getContent());
    }
    $this->withoutVite();
    $this->get($this->site.'/mm-worker.js')->assertOk();
    $this->get($this->site.'/invite/booth/'.$this->shop->id)->assertOk()->assertSee('/makers/meadow')->assertDontSee('role=maker');
    $this->shop->update(['status' => 'pending']);
    $this->get($this->site.'/invite/booth/'.$this->shop->id)->assertNotFound();
    $this->get($this->site.'/invite?market=999')->assertNotFound();
    $this->get($this->site.'/get-app')->assertOk()->assertSee('/images/marketplace/app.webmanifest')->assertDontSee('invite.webmanifest');
    $this->assertDatabaseCount('marketplace_invite_visits', 0);
    $this->get($this->site.'/join?role=maker&via=invite')->assertOk()
        ->assertSee('Add to Home Screen')->assertSee('Explore first')->assertSee('/join?role=maker')
        ->assertSee('Start my maker page')->assertDontSee('community-access');
    $this->get($this->site.'/join?role=maker&via=invite')->assertOk();
    $this->get($this->site.'/join?role=maker')->assertOk()->assertSee('community-access')
        ->assertSee('value="maker" required checked', false)->assertDontSee('Add to Home Screen');
    $this->get($this->site.'/join?role=market&via=invite')->assertOk()->assertSee('community-access')->assertDontSee('Add to Home Screen');
    $this->get($this->site.'/join?role=maker&via=invite&provider=google')->assertOk()->assertSee('community-access');
    $this->get('https://app.theeverbranch.test/get-app')->assertNotFound();
    expect(DB::table('marketplace_invite_visits')->count())->toBe(1)
        ->and(DB::table('marketplace_memberships')->count())->toBe(0);
});

it('requires an active shop owner for a versioned community promise', function () {
    $member = Identity::create(['email' => 'artist@example.test', 'active' => true]);
    $path = $this->site.'/maker/'.$this->shop->id.'/promise';
    $this->withSession(['marketplace_identity' => $member->id])->post($path, ['maker_promise' => 1])->assertForbidden();
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $member->id, 'role' => 'owner', 'active' => true]);
    $this->post($path)->assertSessionHasErrors('maker_promise');
    foreach ([1, 2] as $_) {
        $this->post($path, ['maker_promise' => 1])->assertRedirect();
    }
    expect(DB::table('marketplace_audits')->where('action', MakerPromise::ACTION)->count())->toBe(1);
    $this->actingAs($this->owner)->get($this->hq)->assertOk()->assertDontSee('Meadow Ceramics');
});

it('separates receivables, partial refunds and direct contribution in the protected HQ', function () {
    $this->actingAs(User::factory()->create())->get($this->hq)->assertForbidden();
    $this->actingAs($this->owner)->get($this->site.'/marketplace/operations/hq')->assertNotFound();
    foreach ([1, 2, 3] as $n) {
        $order = Order::create(['checkout_id' => $n, 'provider_order_gid' => 'order'.$n, 'number' => '#'.$n, 'customer' => ['email' => 'internal-example@test.test'], 'email_hash' => hash('sha256', 'internal-example@test.test'), 'group_key' => 'shipping', 'merchandise_cents' => 6000, 'total_cents' => 6000, 'currency' => 'USD', 'status' => 'paid', 'test_mode' => $n === 2, 'review_required' => $n === 3, 'processing_cost_cents' => 125, 'shipping_subsidy_cents' => 50, 'shipping_allocated_at' => now()]);
        OrderLine::create(['order_id' => $order->id, 'maker_id' => $this->shop->id, 'listing_id' => 1, 'provider_line_gid' => 'L'.$n, 'title' => 'Clay mug', 'quantity' => 2, 'refunded_quantity' => 1, 'unit_price_cents' => 3000, 'maker_unit_cents' => 2600, 'rate_id' => 1]);
    }
    Operation::create(['uuid' => (string) Illuminate\Support\Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => $this->shop->id, 'status' => 'receivable', 'payload' => [], 'result' => ['test' => false, 'fee_cents' => 455, 'merchandise_cents' => 7000]]);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/marketplace-console');
        Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/operations-hq.html', $this->get($this->hq)->assertOk()->getContent());
        foreach ([7, 30, 90, 365] as $days) {
            file_put_contents($directory.'/operations-hq-'.$days.'.html', $this->get($this->hq.'?days='.$days)->assertOk()->getContent());
        }
    }
    $this->get($this->hq.'?days=7')->assertOk()->assertSee('Meadow Ceramics')->assertSee('Clay mug')->assertSee('$30.00')->assertSee('$2.25')->assertSee('$4.55')->assertDontSee('internal-example@test.test');
    $this->getJson($this->hq.'?days=500')->assertUnprocessable();
});

it('excludes unresolved provider, shipping and dispute holds and keeps missing costs separate from a verified zero', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 16:00:00 UTC'));
    $example = function (int $n, array $changes = []) {
        $order = Order::create([
            'checkout_id' => $n, 'provider_order_gid' => 'order'.$n, 'number' => '#'.$n,
            'customer' => ['email' => 'qa@test.test'], 'email_hash' => hash('sha256', 'qa@test.test'),
            'group_key' => 'shipping', 'merchandise_cents' => 6000, 'total_cents' => 6000,
            'currency' => 'USD', 'status' => 'paid', 'test_mode' => false,
            'processing_cost_cents' => 100, 'shipping_allocated_at' => now(), ...$changes,
        ]);

        return $order->lines()->create([
            'maker_id' => $this->shop->id, 'listing_id' => $n, 'provider_line_gid' => 'L'.$n, 'title' => 'Piece '.$n,
            'quantity' => 2, 'refunded_quantity' => 1, 'unit_price_cents' => 3000, 'maker_unit_cents' => 2600, 'rate_id' => 1,
        ]);
    };
    $example(1, ['shipping_allocated_at' => null]);
    $example(2, ['shipping_refunds' => ['r1' => ['status' => 'review', 'amount_cents' => 400]]]);
    $example(3, ['fulfillment_details' => ['stripe_disputes' => ['open']]]);
    $pending = $example(4);
    Operation::create(['uuid' => (string) Illuminate\Support\Str::uuid(), 'kind' => 'paypal_refund',
        'subject_id' => $pending->id, 'status' => 'unknown', 'payload' => []]);
    $unposted = $example(5);
    Operation::create(['uuid' => (string) Illuminate\Support\Str::uuid(), 'kind' => 'native_refund',
        'subject_id' => $unposted->id, 'status' => 'completed', 'payload' => [], 'result' => ['status' => 'succeeded', 'id' => 'ref_5']]);
    $pickup = $example(6, ['group_key' => 'pickup:1', 'processing_cost_cents' => null]);
    $pickup->eventPickup()->create(['market_id' => 1, 'organizer_assignment_id' => 1, 'organizer_identity_id' => 1, 'status' => 'collected',
        'terms' => ['organizer_total_cents' => 120], 'organizer_accrued_cents' => 60, 'reminder_at' => now()->subDay(), 'resolve_at' => now()->addDay(), 'collected_at' => now()]);
    $example(7, ['created_at' => now()->subDays(12), 'processing_cost_cents' => 0, 'shipping_subsidy_cents' => 20,
        'shipping_refunds' => ['r2' => ['status' => 'allocated', 'amount_cents' => 200, 'platform_cost_cents' => 80]]]);

    $report = app(MarketplaceHq::class);
    $week = $report->earnings(CarbonImmutable::now()->subDays(7), CarbonImmutable::now());
    expect($week['orders'])->toBe(1)->and($week['held'])->toBe(5)->and($week['unknown'])->toBe(1)
        ->and($week['organizer'])->toBe(60)->and($week['contribution'])->toBe(340)
        ->and($week['products']->pluck('title')->all())->toBe(['Piece 6']);
    $this->actingAs($this->owner)->get($this->hq.'?days=7')->assertOk()->assertSee('$3.40')->assertSee('Unavailable')->assertDontSee('Piece 7');
    foreach ([30, 90, 365] as $days) {
        $this->get($this->hq.'?days='.$days)->assertOk()->assertSee('Piece 7')->assertSee('$6.40')
            ->assertViewHas('earnings', fn (array $data) => $data['orders'] === 2 && $data['unknown'] === 1 && $data['shipping'] === 100 && array_sum(array_column($data['trend'], 'kept')) === $data['contribution'] && array_sum(array_column($data['trend'], 'net')) === $data['sales']);
    }
});
