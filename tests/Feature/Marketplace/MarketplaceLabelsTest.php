<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\User;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceFedEx;
use App\Services\Marketplace\MarketplaceLabels;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplaceOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'fixture', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test', 'marketplace.fedex.key' => 'EZTK_testfixture', 'marketplace.fedex.account' => 'ca_testfixture',
        'marketplace.fedex.enabled' => true, 'marketplace.fedex.labels' => true, 'marketplace.fedex.live_verified' => true]);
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
    Http::preventStrayRequests();
    app(MarketplaceAccess::class)->settings();
    $this->labels = app(MarketplaceLabels::class);
});

function mmFedExOrder(bool $live = false): object
{
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $buyer = Identity::create(['email' => 'buyer@example.test', 'active' => true]);
    $maker = Maker::create(['name' => 'Candles', 'slug' => 'candles', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Local']);
    $other = Maker::create(['name' => 'Soap', 'slug' => 'soap', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Local']);
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $address = ['name' => 'Test Customer', 'street1' => '100 Example St', 'city' => 'Easley', 'zip' => '29640', 'country' => 'US', 'state' => 'SC'];
    $parcel = ['weight' => 17.2, 'length' => 12, 'width' => 8, 'height' => 6];
    $boxes = [];
    foreach ([$maker, $other, $maker] as $i => $supplier) {
        $boxes[] = ['maker_id' => $supplier->id, 'shipment_id' => 'shp_box'.$i, 'rate_id' => 'rate_box'.$i, 'service' => 'FEDEX_GROUND',
            'items' => [$supplier->id => 1], 'cents' => 625, 'parcel' => $parcel, 'origin' => $address, 'return' => $address];
    }
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', 'fixture'), 'provider' => 'stripe', 'connection_id' => null, 'group_key' => 'shipping',
        'status' => 'paid', 'expires_at' => now(), 'paid_at' => now(), 'snapshot' => ['carrier' => ['account' => app(MarketplaceFedEx::class)->account(), 'parcels' => $boxes, 'destination' => $address]]]);
    $order = Order::create(['provider' => 'stripe', 'checkout_id' => $checkout->id, 'connection_id' => null, 'provider_order_gid' => 'cs_fixture', 'number' => 'MM-TEST', 'identity_id' => $buyer->id,
        'email_hash' => hash('sha256', $buyer->email), 'customer' => ['email' => $buyer->email], 'group_key' => 'shipping', 'merchandise_cents' => 3000, 'shipping_cents' => 1875,
        'total_cents' => 4875, 'shipping_allocated_at' => now(), 'test_mode' => ! $live, 'status' => 'paid']);
    foreach ([$maker, $other] as $supplier) {
        $qty = $supplier->is($maker) ? 2 : 1;
        $item = OrderLine::create(['maker_id' => $supplier->id, 'listing_id' => $supplier->id, 'provider_line_gid' => 'line_'.$supplier->id, 'order_id' => $order->id,
            'title' => $supplier->is($maker) ? 'Cedarwood candle' : $supplier->name, 'quantity' => $qty, 'unit_price_cents' => 1000, 'maker_unit_cents' => 900, 'rate_id' => 1, 'shipping_credit_cents' => 625 * $qty]);
        foreach (['merchandise' => 900 * $qty, 'shipping' => 625 * $qty] as $kind => $amount) {
            LedgerEntry::create(['source_key' => $kind.':'.$item->id, 'maker_id' => $supplier->id, 'order_line_id' => $item->id, 'kind' => $kind, 'amount_cents' => $amount]);
        }
    }
    $line = $order->lines()->where('maker_id', $maker->id)->first();
    $url = 'https://marketsandmakers.test/maker/'.$maker->id.'/orders/'.$order->id.'/labels';
    $payments = Mockery::mock(MarketplaceNativeCheckout::class);
    $payments->shouldReceive('reconcile')->andReturn($order);
    app()->instance(MarketplaceNativeCheckout::class, $payments);
    $provider = (object) ['bought' => [], 'fail' => false, 'refund' => null, 'bad' => null, 'url' => 'https://easypost-files.s3.us-west-2.amazonaws.com/files/postage_label/fixture.pdf'];
    Http::fake(function ($request) use ($provider, $address, $parcel, $live) {
        if ($request->url() === 'https://easypost-files.s3.us-west-2.amazonaws.com/files/postage_label/fixture.pdf') {
            expect($request->hasHeader('Authorization'))->toBeFalse();

            return Http::response('%PDF-1.4 test');
        }
        if ($request->url() === 'https://api.easypost.com/v2/shipments') {
            expect($request->data()['shipment']['parcel'])->toBe($parcel);

            return Http::response(['id' => 'shp_box3', 'mode' => 'test', 'rates' => [['id' => 'rate_box3', 'carrier' => 'FedEx', 'carrier_account_id' => 'ca_testfixture', 'currency' => 'USD', 'service' => 'FEDEX_GROUND', 'rate' => '7.10']]]);
        }
        if (! preg_match('~^https://api.easypost.com/v2/shipments/shp_box([0-3])(?:/(buy|refund))?$~D', $request->url(), $m)) {
            throw new RuntimeException('Unexpected provider request.');
        }
        $i = $m[1];
        if (($m[2] ?? '') === 'buy') {
            expect($request->data())->toBe(['rate' => ['id' => 'rate_box'.$i]]);
            $provider->bought[] = $i;
            if ($provider->fail) {
                return Http::response([], 503);
            }
        }
        if (($m[2] ?? '') === 'refund') {
            $provider->refund = 'submitted';
        }
        $rate = ['id' => 'rate_box'.$i, 'carrier' => 'FedEx', 'carrier_account_id' => 'ca_testfixture', 'currency' => 'USD', 'service' => 'FEDEX_GROUND', 'rate' => $i === '3' ? '7.10' : '6.25'];
        $shipment = ['id' => 'shp_box'.$i, 'mode' => $live ? 'production' : 'test', 'from_address' => $address, 'to_address' => $address, 'return_address' => $address,
            'parcel' => $parcel, 'rates' => [$rate], 'status' => $provider->state[$i] ?? 'pre_transit', 'refund_status' => $provider->refund];
        if (in_array($i, $provider->bought, true)) {
            $shipment += ['selected_rate' => $rate, 'tracking_code' => '123456789'.$i, 'postage_label' => ['id' => 'pl_box'.$i, 'label_url' => $provider->url]];
        }
        if (isset($shipment['selected_rate']) && isset($provider->fee)) {
            $shipment['fees'] = [['type' => 'PostageFee', 'charged' => true, 'amount' => $provider->fee, 'refunded' => false]];
        }
        if (isset($provider->tracker[$i])) {
            $shipment['tracker'] = ['id' => $provider->tracker[$i], 'tracking_code' => $shipment['tracking_code'], 'status' => $provider->state[$i] ?? 'pre_transit'];
        }
        if ($provider->bad) {
            data_set($shipment, $provider->bad, 'invalid');
        }

        return Http::response($shipment);
    });

    return (object) compact('owner', 'buyer', 'maker', 'other', 'order', 'checkout', 'line', 'url', 'provider');
}

it('lets only the maker buy and reprint their boxes and tracks each box after handoff', function () {
    $f = mmFedExOrder();
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/marketplace-console');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
    }
    $this->get($f->url)->assertForbidden();
    $this->withSession(['marketplace_identity' => $f->owner->id])->get($f->url)->assertOk()->assertSee('Create test label')->assertDontSee('Soap');
    $this->post($f->url, ['action' => 'buy', 'index' => 1, 'accepted' => 625])->assertNotFound();
    $this->post($f->url, ['action' => 'buy', 'index' => 0, 'accepted' => 1])->assertStatus(422);
    $this->post($f->url, ['action' => 'buy', 'index' => 0, 'accepted' => 625])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($f->url, ['action' => 'buy', 'index' => 0, 'accepted' => 625])->assertRedirect()->assertSessionHasNoErrors();
    if (isset($directory)) {
        file_put_contents($directory.'/maker-labels.html', $this->get($f->url)->assertOk()->getContent());
    }
    $this->get($f->url.'/0/print')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get($f->url.'/0/print')->assertOk();
    $this->get($f->url.'/1/print')->assertNotFound();
    $this->post($f->url, ['action' => 'ship', 'confirm' => '1'])->assertSessionHasErrors('shipping');
    expect($f->line->fresh()->fulfilled_at)->toBeNull();
    $this->post($f->url, ['action' => 'buy', 'index' => 2, 'accepted' => 625])->assertRedirect()->assertSessionHasNoErrors();
    if (isset($directory)) {
        file_put_contents($directory.'/maker-handoff.html', $this->get($f->url)->assertOk()->getContent());
    }
    $this->post($f->url, ['action' => 'ship', 'confirm' => '1'])->assertRedirect()->assertSessionHasNoErrors();
    expect($f->provider->bought)->toBe(['0', '2'])
        ->and(LedgerEntry::where('kind', 'postage')->sum('amount_cents'))->toBe(-1250)
        ->and(LedgerEntry::whereNotNull('eligible_at')->count())->toBe(0)
        ->and($f->order->fresh()->fulfillment_details['fedex_tracking'][$f->line->id])->toHaveCount(2)
        ->and($f->order->lines()->where('maker_id', $f->other->id)->first()->fulfilled_at)->toBeNull()
        ->and(DB::table('marketplace_customer_notifications')->where('kind', 'fedex_shipped')->count())->toBe(0);
    $this->withSession(['marketplace_identity' => $f->buyer->id])->get($f->url.'/0/print')->assertForbidden();
});

it('reserves one purchase through a timeout and credits only a verified void', function () {
    $f = mmFedExOrder();
    $f->provider->fail = true;
    $buy = fn () => $this->labels->buy($f->order, $f->maker->id, 0, 625, $f->owner->id);
    expect($buy)->toThrow(ValidationException::class);
    $op = $buy();
    expect($op->status)->toBe('sending')
        ->and(app(MarketplaceOrders::class)->financialReviewPending($f->order))->toBeTrue()
        ->and(fn () => $this->labels->assertShippable($f->line, []))->toThrow(ValidationException::class);
    config(['marketplace.fedex.labels' => false, 'marketplace.fedex.enabled' => false]);
    $op = $this->labels->refresh($op);
    $op = $this->labels->requestVoid($op, $f->owner->id);
    expect($op->status)->toBe('void_pending')
        ->and(LedgerEntry::where('kind', 'postage_void')->count())->toBe(0);
    $f->provider->refund = 'refunded';
    $this->labels->refresh($op);
    $this->labels->refresh($op);
    expect($f->provider->bought)->toBe(['0'])
        ->and(LedgerEntry::where('kind', 'postage_void')->sum('amount_cents'))->toBe(625)
        ->and($this->labels->attention()['unresolved'])->toBe(0);
    $this->labels->assertShippable($f->line, []);
});

it('refuses changed shipment evidence before sending a buy', function ($path) {
    $f = mmFedExOrder();
    $f->provider->bad = $path;
    expect(fn () => $this->labels->buy($f->order, $f->maker->id, 0, 625, $f->owner->id))->toThrow(ValidationException::class)
        ->and($f->provider->bought)->toBe([])
        ->and(Operation::where('kind', 'fedex_label')->count())->toBe(0);
})->with(['id', 'mode', 'to_address.zip', 'return_address.street1', 'parcel.weight', 'rates.0.rate', 'rates.0.carrier_account_id']);

it('blocks redirected label downloads and honors original account binding', function () {
    $f = mmFedExOrder();
    $op = $this->labels->buy($f->order, $f->maker->id, 0, 625, $f->owner->id);
    $f->provider->url = 'https://example.test/files/postage_label/bad.pdf';
    expect(fn () => $this->labels->document($op))->toThrow(ValidationException::class);
    config(['marketplace.fedex.account' => 'ca_new']);
    expect(fn () => $this->labels->refresh($op))->toThrow(ValidationException::class);
});

it('nets shipping against postage once, reopens approval for carrier invoices and carries negative balances until credited', function () {
    $f = mmFedExOrder(true);
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.operator_user_ids' => [$actor->id]]);
    $op = $this->labels->buy($f->order, $f->maker->id, 0, 625, $f->owner->id);
    $this->labels->buy($f->order, $f->maker->id, 2, 625, $f->owner->id);
    $this->labels->dispatch($f->order, $f->maker->id, $f->owner->id);
    expect(DB::table('marketplace_customer_notifications')->where('kind', 'fedex_shipped')->count())->toBe(1);
    $this->withSession(['marketplace_identity' => $f->buyer->id])->get('https://marketsandmakers.test/account/orders')
        ->assertOk()->assertSee('Track FedEx 1234567890')->assertSee('Track FedEx 1234567892');
    $statement = app(MarketplaceOrders::class)->statement($f->maker->id, $actor->id);
    expect($statement->amount_cents)->toBe(1800);
    $statement->update(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now()]);
    $url = 'https://app.theeverbranch.test/marketplace/operations/labels';
    $this->actingAs($actor)->get($url)->assertOk()->assertSee('shp_box0');
    $post = ['action' => 'adjust', 'confirm' => '1', 'direction' => 'charge', 'reference' => 'ADJ-1234', 'evidence' => 'FedEx invoice 123 item A', 'amount' => '20.00'];
    $this->post($url.'/'.$op->uuid, $post)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url.'/'.$op->uuid, $post)->assertSessionHasErrors('shipping');
    expect($statement->fresh()->status)->toBe('review')
        ->and($this->labels->blocked($f->maker->id))->toBeTrue()
        ->and($this->labels->attention()['negative'])->toBe(1)
        ->and($this->labels->blocked($f->other->id))->toBeFalse();
    $this->labels->adjust($op, $actor->id, 'CREDIT-1234', 'FedEx credit item A', 2000);
    expect($this->labels->blocked($f->maker->id))->toBeFalse();
});

it('quotes a replacement only after confirmed void and binds fresh consent to the new shipment', function () {
    $f = mmFedExOrder();
    $this->withSession(['marketplace_identity' => $f->owner->id]);
    $op = $this->labels->buy($f->order, $f->maker->id, 0, 625, $f->owner->id);
    $op = $this->labels->requestVoid($op, $f->owner->id);
    $this->post($f->url, ['action' => 'replace', 'index' => 0])->assertSessionHasErrors('shipping');
    $f->provider->refund = 'refunded';
    $this->labels->refresh($op);
    $f->provider->refund = null;
    $this->get($f->url)->assertOk()->assertSee('Get replacement price');
    $this->post($f->url, ['action' => 'replace', 'index' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($f->url)->assertOk()->assertSee('7.10')->assertSee('Replacement quote');
    $quote = Operation::where('kind', 'fedex_requote')->firstOrFail();
    expect($f->provider->bought)->toBe(['0']);
    $this->post($f->url, ['action' => 'buy', 'index' => 0, 'accepted' => 625])->assertStatus(409);
    $this->post($f->url, ['action' => 'buy', 'index' => 0, 'accepted' => 710, 'quote' => $quote->uuid])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($f->url, ['action' => 'void', 'index' => 0, 'confirm' => 1])->assertStatus(409);
    $this->post($f->url, ['action' => 'ship', 'confirm' => 1, 'handoff' => str_repeat('0', 64)])->assertSessionHasErrors('shipping');
    $this->get($f->url.'/0/print')->assertOk();
    expect($f->provider->bought)->toBe(['0', '3'])
        ->and($f->checkout->fresh()->snapshot['carrier']['parcels'][0]['cents'])->toBe(625)
        ->and($op->fresh()->status)->toBe('voided')
        ->and(LedgerEntry::whereIn('kind', ['postage', 'postage_void'])->sum('amount_cents'))->toBe(-710);
});

it('holds unresolved purchases and lets HQ retire them only after checking provider absence', function () {
    $f = mmFedExOrder();
    $f->provider->fail = true;
    $buy = fn () => $this->labels->buy($f->order, $f->maker->id, 0, 625, $f->owner->id);
    expect($buy)->toThrow(ValidationException::class);
    $op = $buy();
    $resolve = fn () => $this->labels->resolve($op, 1, 'Support case 1000 confirmed no label purchased');
    expect($resolve)->toThrow(ValidationException::class);
    $this->travel(16)->minutes();
    expect($resolve)->toThrow(ValidationException::class);
    $f->provider->bought = [];
    $resolve();
    expect($buy()->status)->toBe('unused')
        ->and($f->provider->bought)->toBe([])
        ->and(LedgerEntry::where('kind', 'postage')->count())->toBe(0);
});

it('prevents label purchases for held or changed orders', function () {
    $f = mmFedExOrder();
    $f->order->update(['review_required' => true]);
    $buy = fn () => $this->labels->buy($f->order, $f->maker->id, 0, 625, $f->owner->id);
    expect($buy)->toThrow(ValidationException::class);
    $f->order->update(['review_required' => false]);
    $f->line->update(['refunded_quantity' => 1]);
    expect($buy)->toThrow(ValidationException::class)->and($f->provider->bought)->toBe([]);
});

it('holds mismatched postage evidence without debiting a guessed cost and reconciles once', function () {
    $f = mmFedExOrder();
    $f->provider->fee = '6.26000';
    expect(fn () => $this->labels->buy($f->order, $f->maker->id, 0, 625, $f->owner->id))->toThrow(ValidationException::class)
        ->and($this->labels->active($f->line))->toBeTrue()
        ->and(LedgerEntry::where('kind', 'postage')->count())->toBe(0);
    $op = Operation::where('kind', 'fedex_label')->firstOrFail();
    $f->provider->fee = '6.25000';
    $this->labels->refresh($op);
    $this->labels->refresh($op);
    expect($f->provider->bought)->toBe(['0'])->and(LedgerEntry::where('kind', 'postage')->sum('amount_cents'))->toBe(-625);
});

it('prints a private per-box packing slip excluding other makers, totals and billing data', function () {
    $f = mmFedExOrder();
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
    }
    $this->get($f->url.'/0/slip')->assertForbidden();
    $this->withSession(['marketplace_identity' => $f->buyer->id])->get($f->url.'/0/slip')->assertForbidden();
    $this->withSession(['marketplace_identity' => $f->owner->id])->get($f->url.'/1/slip')->assertNotFound();
    $slip = $this->get($f->url.'/2/slip')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSee('Print packing slip')->assertSee('Box 2 of 2')->assertSee('MM-TEST')->assertSee('Test Customer')
        ->assertSee('100 Example St')->assertSee('Candles')->assertSee('Cedarwood candle')->assertSee('<td>1</td>', false)
        ->assertDontSee('Soap')->assertDontSee('6.25')->assertDontSee('12.50')->assertDontSee('$')->assertDontSee($f->buyer->email);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $directory = storage_path('framework/testing/marketplace-console');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        file_put_contents($directory.'/maker-slip.html', $slip->getContent());
    }
    $f->line->update(['refunded_quantity' => 1]);
    $this->get($f->url.'/2/slip')->assertStatus(409);
    Http::assertNothingSent();
});

it('polls bounded verified handoffs by GET and never regresses scans, charges money or resends notices', function () {
    $f = mmFedExOrder(true);
    foreach ([0, 2] as $index) {
        $this->labels->buy($f->order, $f->maker->id, $index, 625, $f->owner->id);
    }
    $this->labels->dispatch($f->order, $f->maker->id, $f->owner->id);
    $calls = Http::recorded()->count();
    $ledger = LedgerEntry::all()->toArray();
    $history = 'https://marketsandmakers.test/account/orders';
    $this->withSession(['marketplace_identity' => $f->buyer->id])->get($history)->assertOk()->assertSee('Awaiting FedEx scan.');
    $this->travel(31)->minutes();
    config(['marketplace.fedex.enabled' => false]);
    expect($this->labels->refreshTracking())->toBe(0)->and(Http::recorded()->count())->toBe($calls);
    config(['marketplace.fedex.enabled' => true]);
    $f->provider->state = [0 => 'in_transit', 2 => 'delivered'];
    $f->provider->tracker = [0 => 'trk_primary', 2 => 'trk_second'];
    expect($this->labels->refreshTracking(1))->toBe(1)->and(Http::recorded()->count())->toBe($calls + 1);
    $this->artisan('marketplace:fedex-tracking')->assertSuccessful();
    $this->get($history)->assertOk()->assertSee('In transit')->assertSee('Delivered');
    $this->get($history.'/'.$f->order->id)->assertOk()->assertSee('In transit')->assertSee('Delivered');
    $this->travel(31)->minutes();
    $f->provider->state = [];
    $this->labels->refreshTracking();
    $this->get($history)->assertOk()->assertSee('In transit')->assertSee('Delivered');
    $this->travel(31)->minutes();
    $f->provider->state = [0 => 'delivered'];
    $f->provider->tracker = [0 => 'trk_wrong'];
    $this->labels->refreshTracking();
    $this->get($history)->assertOk()->assertSee('In transit');
    expect(Http::recorded()->slice($calls)->every(fn ($call) => $call[0]->method() === 'GET'))->toBeTrue()
        ->and(LedgerEntry::all()->toArray())->toBe($ledger)
        ->and(DB::table('marketplace_customer_notifications')->where('kind', 'fedex_shipped')->count())->toBe(1);
});

it('does not contact the carrier for test shipments during scheduled refresh', function () {
    $f = mmFedExOrder();
    foreach ([0, 2] as $index) {
        $this->labels->buy($f->order, $f->maker->id, $index, 625, $f->owner->id);
    }
    $this->labels->dispatch($f->order, $f->maker->id, $f->owner->id);
    $calls = Http::recorded()->count();
    $this->travel(45)->minutes();
    expect($this->labels->refreshTracking())->toBe(0)->and(Http::recorded()->count())->toBe($calls);
});

it('does not imply a carrier scan when a maker entered their own tracking', function () {
    $f = mmFedExOrder(true);
    $f->line->update(['tracking_number' => 'MANUAL123', 'fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
    $history = 'https://marketsandmakers.test/account/orders';
    $this->withSession(['marketplace_identity' => $f->buyer->id])->get($history)->assertOk()
        ->assertSee('Handoff reported by maker')->assertDontSee('In transit')->assertDontSee('Awaiting FedEx scan.');
    $this->get($history.'/'.$f->order->id)->assertOk()->assertSee('MANUAL123')->assertSee('Handoff reported by maker');
    $this->travel(45)->minutes();
    $this->artisan('marketplace:fedex-tracking')->assertSuccessful();
    Http::assertNothingSent();
});
