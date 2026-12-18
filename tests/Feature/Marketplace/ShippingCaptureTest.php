<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Services\Marketplace\FedExParcelMap;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCardPricing;
use App\Services\Marketplace\MarketplaceFedEx;
use App\Services\Marketplace\MarketplaceLabels;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.checkout_enabled' => false, 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.fedex' => ['enabled' => true, 'labels' => true, 'key' => 'EZTK_fixture', 'account' => 'ca_sandbox', 'live_verified' => false]]);
    app(MarketplaceAccess::class)->settings();
    $this->shipping = app(MarketplaceFedEx::class);
    $this->labels = app(MarketplaceLabels::class);
    $this->destination = ['name' => 'Demo Buyer', 'street1' => '200 Example St', 'city' => 'Easley', 'state' => 'SC', 'zip' => '29640', 'country' => 'US', 'phone' => '8645550143'];
    $this->owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $entries = [];
    foreach (['mug' => 5000, 'vase' => 3000] as $title => $price) {
        $maker = Maker::create(['name' => ucfirst($title).' Studio', 'slug' => $title, 'status' => 'approved', 'city' => 'Easley', 'story' => 'Sample']);
        $listing = Listing::create(['maker_id' => $maker->id, 'title' => $title, 'slug' => $title, 'price_cents' => $price, 'category' => 'Ceramics',
            'images' => [], 'description' => 'Sample', 'shipping' => true, 'status' => 'approved', 'revision' => 1, 'published_revision' => 1]);
        $maker->update(['private_details' => ['delivery' => [
            'shipping' => true, 'origin' => [...$this->destination, 'street1' => $maker->id.' Maker Lane'],
            'return' => [...$this->destination, 'street1' => $maker->id.' Return St'],
            'packages' => ['small' => ['name' => 'Small', 'length' => 10, 'width' => 8, 'height' => 7, 'weight' => 2.5, 'capacity' => 2]],
            'items' => [$listing->id => ['package' => 'small', 'length' => 4, 'width' => 3, 'height' => 3, 'weight' => 12.25]],
        ]]]);
        $entries[$title] = ['listing' => $listing->fresh(), 'quantity' => 1];
        if ($title === 'mug') {
            Membership::create(['identity_id' => $this->owner->id, 'maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
        }
    }
    $this->entries = $entries;
    $this->makerId = $entries['mug']['listing']->maker_id;
    $this->api = $api = (object) ['shipments' => [], 'buys' => [], 'price' => '6.00', 'service' => 'FEDEX_GROUND', 'unavailable' => false];
    Http::preventStrayRequests();
    Http::fake(function ($request) use ($api) {
        if ($request->url() === 'https://api.easypost.com/v2/shipments') {
            expect($request->method())->toBe('POST')->and($request['shipment']['carrier_accounts'])->toBe(['ca_sandbox']);
            if ($api->unavailable) {
                return Http::response([], 503);
            }
            $i = count($api->shipments) + 1;
            $id = 'shp_test'.$i;
            $rate = ['id' => 'rate_test'.$i, 'shipment_id' => $id, 'mode' => 'test', 'carrier_account_id' => 'ca_sandbox', 'carrier' => 'FedExDefault',
                'delivery_days' => 4, 'currency' => 'USD', 'service' => $api->service, 'rate' => $api->price];
            $rates = [$rate, [...$rate, 'shipment_id' => 'shp_other', 'rate' => '0.01'], [...$rate, 'mode' => 'production', 'rate' => '0.02']];
            if (! isset($api->noExpress)) {
                $rates[] = [...$rate, 'service' => 'FEDEX_2_DAY', 'delivery_days' => 2, 'rate' => '9.00', 'id' => 'rate_fast'.$i];
            }
            $api->shipments[$id] = $request['shipment'] + ['id' => $id, 'mode' => 'test', 'rates' => $rates];

            return Http::response($api->shipments[$id]);
        }
        if (! preg_match('~/shipments/(shp_test\d+)(/buy)?$~', $request->url(), $m)) {
            throw new RuntimeException('Unexpected outgoing call');
        }
        $id = $m[1];
        if (isset($m[2])) {
            expect($request->method())->toBe('POST')->and($request['rate']['id'])->toBe($api->shipments[$id]['rates'][0]['id']);
            $api->buys[] = $id;
            $rate = $api->shipments[$id]['rates'][0];
            $api->shipments[$id] += ['selected_rate' => [...$rate, 'rate' => $api->selected ?? $rate['rate']],
                'fees' => [['type' => 'PostageFee', 'charged' => true, 'amount' => $rate['rate'].'000', 'refunded' => false]],
                'postage_label' => ['id' => 'pl_sample'], 'status' => 'pre_transit', 'tracking_code' => '123456789012'];
        } elseif (isset($api->preflight)) {
            ($api->preflight)();
        }

        return Http::response($api->shipments[$id]);
    });
});

function heldParcelQuote($test, array $entries, string $speed = 'ground'): array
{
    $choices = $test->shipping->rate($test->shipping->pack($entries), $test->destination);

    return ['account' => $test->shipping->account(), 'destination' => $test->destination, 'parcels' => $choices[$speed]];
}

/** Drive the payments branch's own reduction logic against the real packing and quoting services. */
function reduceShippingSnapshot(array $carrier, array $entries, array $remove, bool $free = false): array
{
    $map = FedExParcelMap::summarize($carrier);
    $lines = [];
    foreach ($entries as $entry) {
        $listing = $entry['listing'];
        $lines[] = ['listing_id' => $listing->id, 'maker_id' => $listing->maker_id, 'revision' => $listing->revision,
            'quantity' => $entry['quantity'], 'maker_cents' => $listing->price_cents - 500, 'fee_cents' => 500, 'discount_unit_cents' => 0];
    }

    return app(MarketplaceCardPricing::class)->reduced(['carrier' => $carrier, 'lines' => $lines, 'card_speed' => $map['speed'],
        'subsidy_limit_cents' => 1200, 'shipping_allowance' => $free ? 600 : 0], $remove);
}

/** Simulate only the payments session's published final order. No capture, refund, tax or checkout code. */
function capturedMug($test, array $carrier, bool $free = false): Order
{
    $maker = $test->makerId;
    $listing = $test->entries['mug']['listing']->id;
    $snapshot = ['carrier' => $carrier, 'lines' => [['listing_id' => $listing, 'maker_id' => $maker, 'quantity' => 1]],
        'shipping_by_maker' => [$maker => 600], 'shipping_cents' => $free ? 0 : 600, 'shipping_subsidy_cents' => $free ? 600 : 0,
        'shipping_subsidy_actor' => $free ? 9 : null];
    $checkout = Checkout::create(['uuid' => Str::uuid(), 'session_hash' => hash('sha256', 'sample'), 'group_key' => 'shipping', 'provider' => 'stripe',
        'status' => 'paid', 'paid_at' => now(), 'expires_at' => now(), 'provider_payment_ref' => 'pi_sample', 'snapshot' => $snapshot]);
    $order = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'cs_sample', 'number' => 'MM-1051',
        'group_key' => 'shipping', 'test_mode' => true, 'customer' => ['email' => 'sample@example.test'], 'email_hash' => hash('sha256', 'sample@example.test'),
        'merchandise_cents' => 5000, 'shipping_cents' => $free ? 0 : 600, 'tax_cents' => $free ? 350 : 392, 'total_cents' => $free ? 5350 : 5992,
        'status' => 'paid', 'shipping_allocated_at' => now(), 'shipping_subsidy_cents' => $free ? 600 : 0]);
    OrderLine::create(['order_id' => $order->id, 'maker_id' => $maker, 'listing_id' => $listing, 'provider_line_gid' => 'line_mug',
        'title' => 'Mug', 'quantity' => 1, 'unit_price_cents' => 5000, 'maker_unit_cents' => 4500, 'shipping_credit_cents' => 600, 'rate_id' => 1]);
    $payment = Mockery::mock(MarketplaceNativeCheckout::class);
    $payment->shouldReceive('reconcile')->andReturnUsing(fn () => isset($test->api->unpaid) ? null : $order->fresh());
    app()->instance(MarketplaceNativeCheckout::class, $payment);

    return $order->fresh();
}

it('preserves the mug parcel and removes the entire vase maker before the simulated final capture', function () {
    $carrier = heldParcelQuote($this, $this->entries);
    $costs = FedExParcelMap::summarize($carrier)['costs'];
    expect(array_values($costs))->toBe([600, 600])->and((5000 + 3000 + array_sum($costs)) * 107 / 100)->toEqual(9844)
        ->and($this->api->buys)->toBeEmpty()->and($carrier['parcels'][0]['origin'])->not->toBe($carrier['parcels'][1]['origin']);
    $this->travel(30)->minutes();
    $reduced = reduceShippingSnapshot($carrier, $this->entries, [$this->entries['vase']['listing']->id => 1]);
    $final = $reduced['carrier'];
    expect($reduced['shipping_cents'])->toBe(600)->and($reduced['shipping_by_maker'])->toBe([$this->makerId => 600]);
    expect($final['parcels'])->toBe([$carrier['parcels'][0]])->and($final['destination'])->toBe($this->destination)
        ->and(count($this->api->shipments))->toBe(2)->and($this->api->buys)->toBeEmpty();
    $order = capturedMug($this, $final);
    expect($order->total_cents)->toBe(5992)->and((5000 + array_sum(FedExParcelMap::summarize($final)['costs'])) * 107 / 100)->toEqual(5992);
    $vase = $this->entries['vase']['listing']->maker_id;
    expect(fn () => $this->labels->boxes($order, $vase))->toThrow(HttpException::class)
        ->and(fn () => $this->labels->buy($order, $this->makerId, 1, 600, $this->owner->id))->toThrow(HttpException::class);
    foreach ([1, 2] as $attempt) {
        expect($this->labels->buy($order, $this->makerId, 0, 600, $this->owner->id)->status)->toBe('purchased');
    }
    expect($this->api->buys)->toBe(['shp_test1'])->and(LedgerEntry::where('kind', 'postage')->sum('amount_cents'))->toBe(-600);
});

it('requotes only the reduced shared box at the original speed and excludes stale shipments', function () {
    $entries = $this->entries;
    $entries['mug']['quantity'] = 2;
    $original = heldParcelQuote($this, $entries, 'express');
    $remove = [$entries['mug']['listing']->id => 1];
    $new = reduceShippingSnapshot($original, $entries, $remove)['carrier'];
    $parcels = collect($new['parcels'])->keyBy('maker_id');
    $changed = $parcels[$this->makerId];
    expect($original['parcels'][0]['parcel']['weight'])->toEqual(27)
        ->and($changed['parcel']['weight'])->toEqual(14.75)
        ->and($changed['service'])->toBe('FEDEX_2_DAY')
        ->and($changed['shipment_id'])->toBe('shp_test3')
        ->and($changed['rate_id'])->toBe('rate_fast3')
        ->and($changed['origin'])->toBe($original['parcels'][0]['origin'])
        ->and($changed['return'])->toBe($original['parcels'][0]['return'])
        ->and($parcels[$entries['vase']['listing']->maker_id])->toBe($original['parcels'][1])->and($this->api->buys)->toBeEmpty();
    $this->api->noExpress = true;
    expect(fn () => reduceShippingSnapshot($original, $entries, $remove))->toThrow(HttpException::class);
});

it('rejects an over-allowance or unavailable quote and stale accounts without buying any label', function ($change) {
    $entries = $this->entries;
    $entries['mug']['quantity'] = 2;
    $original = heldParcelQuote($this, $entries);
    match ($change) {
        'higher' => $this->api->price = '6.01',
        'outage' => $this->api->unavailable = true,
        'missing' => $this->api->service = 'SMART_POST',
        'fraction' => $this->api->price = '6.001',
        'account' => $original['account'] = 'rotated',
    };
    $exception = in_array($change, ['account', 'higher']) ? HttpException::class : ValidationException::class;
    expect(fn () => reduceShippingSnapshot($original, $entries, [$entries['mug']['listing']->id => 1], true))->toThrow($exception)
        ->and($this->api->buys)->toBeEmpty()->and(Operation::where('kind', 'fedex_label')->count())->toBe(0);
})->with(['higher', 'outage', 'missing', 'fraction', 'account']);

it('separates fragile goods and rejects pickup, imported products and invalid shipping dimensions', function () {
    $entry = $this->entries['mug'];
    $entry['quantity'] = 2;
    $listing = $entry['listing'];
    $maker = $listing->maker;
    $details = $maker->private_details;
    $details['delivery']['items'][$listing->id]['fragile'] = true;
    $maker->update(['private_details' => $details]);
    expect($this->shipping->pack([$entry]))->toHaveCount(2)
        ->and(fn () => $this->shipping->pack([$entry + ['group' => 'pickup:1']]))->toThrow(ValidationException::class);
    $details['delivery']['packages']['small']['length'] = 108;
    $details['delivery']['packages']['small']['width'] = 40;
    $maker->update(['private_details' => $details]);
    expect(fn () => $this->shipping->pack([$entry]))->toThrow(ValidationException::class);
    $listing->shopify_product_gid = 'gid://shopify/Product/123';
    expect(fn () => $this->shipping->pack([$entry]))->toThrow(ValidationException::class);
    Http::assertNothingSent();
});

it('refuses an authorization, mismatched payment, financial hold or stale paid map', function (string $state) {
    $carrier = heldParcelQuote($this, [$this->entries['mug']]);
    $order = capturedMug($this, $carrier);
    $checkout = $order->checkout;
    $snapshot = $checkout->snapshot;
    match ($state) {
        'authorization' => $checkout->update(['status' => 'authorized', 'paid_at' => null]),
        'no payment reference' => $checkout->update(['provider_payment_ref' => null]),
        'not reconciled' => $this->api->unpaid = true,
        'review' => $order->update(['review_required' => true]),
        'wrong shipping credit' => $order->lines()->update(['shipping_credit_cents' => 599]),
        'inconsistent subsidy' => $order->update(['shipping_subsidy_cents' => 600]),
        'receipt mismatch' => $checkout->update(['snapshot' => [...$snapshot, 'lines' => []]]),
        'residual parcel' => $checkout->update(['snapshot' => [...$snapshot, 'carrier' => heldParcelQuote($this, $this->entries)]]),
        'refund during preflight' => $this->api->preflight = fn () => $order->lines()->update(['refunded_quantity' => 1]),
        'requote during preflight' => $this->api->preflight = fn () => $checkout->update(['snapshot' => data_set($snapshot, 'carrier.parcels.0.rate_id', 'rate_changed')]),
    };
    expect(fn () => $this->labels->buy($order, $this->makerId, 0, 600, $this->owner->id))->toThrow(ValidationException::class)
        ->and($this->api->buys)->toBeEmpty()->and(LedgerEntry::count())->toBe(0);
})->with(['authorization', 'no payment reference', 'not reconciled', 'review', 'wrong shipping credit', 'inconsistent subsidy', 'receipt mismatch', 'residual parcel', 'refund during preflight', 'requote during preflight']);

it('requires the reviewed shipment even when the final parcel has the same price', function () {
    $entry = $this->entries['mug'];
    $carrier = heldParcelQuote($this, [[...$entry, 'quantity' => 2]]);
    $order = capturedMug($this, $carrier);
    $old = $this->labels->boxes($order, $this->makerId)[0]['uuid'];
    $snapshot = $order->checkout->snapshot;
    $final = reduceShippingSnapshot($carrier, [[...$entry, 'quantity' => 2]], [$entry['listing']->id => 1])['carrier'];
    $order->checkout->update(['snapshot' => [...$snapshot, 'carrier' => $final]]);
    expect(fn () => $this->labels->buy($order, $this->makerId, 0, 600, $this->owner->id, reviewed: $old))->toThrow(HttpException::class)
        ->and($this->api->buys)->toBeEmpty();
    $new = $this->labels->boxes($order->fresh(), $this->makerId)[0]['uuid'];
    $this->labels->buy($order, $this->makerId, 0, 600, $this->owner->id, reviewed: $new);
    expect($this->api->buys)->toBe(['shp_test2']);
});

it('cancels a purchase claim if maker ownership is revoked during preflight', function () {
    $order = capturedMug($this, heldParcelQuote($this, [$this->entries['mug']]));
    $this->api->preflight = fn () => Membership::where('maker_id', $this->makerId)->update(['active' => false]);
    expect(fn () => $this->labels->buy($order, $this->makerId, 0, 600, $this->owner->id))->toThrow(HttpException::class)
        ->and($this->api->buys)->toBeEmpty()->and(Operation::where('kind', 'fedex_label')->count())->toBe(0);
});

it('holds changed card receipts even when the exposed box price and listing still match', function (string $change) {
    $entry = $this->entries['mug'];
    $entries = [[...$entry, 'quantity' => 2]];
    $before = heldParcelQuote($this, $entries);
    $final = reduceShippingSnapshot($before, $entries, [$entry['listing']->id => 1])['carrier'];
    $order = capturedMug($this, $final);
    $checkout = $order->checkout;
    $snapshot = [...$checkout->snapshot, 'manual_card' => true, 'card_speed' => 'ground'];
    $cart = ['payment_intent_id' => 'pi_sample', 'quote' => ['total' => 5992], 'tax_record' => ['total' => 5992, 'tax' => 392],
        'changes' => [['snapshot' => ['carrier' => $before]]]];
    $checkout->update(['snapshot' => $snapshot, 'provider_cart' => $cart]);
    expect(FedExParcelMap::captured($order))->toBeTrue();
    match ($change) {
        'old shipment' => $snapshot['carrier']['parcels'][0]['shipment_id'] = $before['parcels'][0]['shipment_id'],
        'origin' => $snapshot['carrier']['parcels'][0]['origin']['zip'] = '29601',
        'destination' => $snapshot['carrier']['destination']['zip'] = '29601',
        'speed' => $snapshot['card_speed'] = 'express',
        'total' => $cart['quote']['total'] = 9844,
    };
    $checkout->update(['snapshot' => $snapshot, 'provider_cart' => $cart]);
    expect(FedExParcelMap::captured($order))->toBeFalse()
        ->and(fn () => $this->labels->buy($order, $this->makerId, 0, 600, $this->owner->id))->toThrow(ValidationException::class)
        ->and($this->api->buys)->toBeEmpty();
})->with(['old shipment', 'origin', 'destination', 'speed', 'total']);

it('keeps a label past the void window out of the carrier refund queue', function () {
    $order = capturedMug($this, heldParcelQuote($this, [$this->entries['mug']]));
    $op = $this->labels->buy($order, $this->makerId, 0, 600, $this->owner->id);
    $this->travel(91)->days();
    expect(fn () => $this->labels->requestVoid($op, $this->owner->id))->toThrow(ValidationException::class)
        ->and($op->fresh()->status)->toBe('purchased')->and(LedgerEntry::where('kind', 'postage_void')->count())->toBe(0);
});

it('keeps free delivery separate from maker credit and holds conflicting wallet costs without retrying', function () {
    $reduced = reduceShippingSnapshot(heldParcelQuote($this, $this->entries), $this->entries, [$this->entries['vase']['listing']->id => 1], true);
    expect($reduced['shipping_cents'])->toBe(0)->and($reduced['shipping_subsidy_cents'])->toBe(600)
        ->and($reduced['shipping_by_maker'])->toBe([$this->makerId => 600]);
    $order = capturedMug($this, $reduced['carrier'], free: true);
    expect(FedExParcelMap::captured($order))->toBeTrue()->and($order->shipping_cents)->toBe(0)->and($order->lines()->sole()->shipping_credit_cents)->toBe(600);
    $this->api->selected = '9.20';
    $buy = fn () => $this->labels->buy($order, $this->makerId, 0, 600, $this->owner->id);
    expect($buy)->toThrow(ValidationException::class)->and($buy()->status)->toBe('review')
        ->and($this->api->buys)->toBe(['shp_test1'])->and(LedgerEntry::count())->toBe(0);
});
