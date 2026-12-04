<?php

use App\Models\IntegrationConnection;
use App\Models\Tenant;
use App\Services\Shipping\PackingRateComparison;
use App\Services\Shipping\PackingRateGroups;
use App\Services\Shipping\PlatformRateAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->platform = new PlatformRateAccount(Storage::fake('local')->path('rate-fixtures/platform.key'));
    app()->instance(PlatformRateAccount::class, $this->platform);
    Http::preventStrayRequests();
    $this->studio = Tenant::create(['name' => 'Packing studio', 'slug' => 'rate-studio']);
    $this->comparison = app(PackingRateComparison::class);
    $this->parcel = ['from_zip' => '01001', 'to_zip' => '30303', 'length' => 7, 'width' => 7, 'height' => 7,
        'weight_lb' => '4.44', 'delivery_type' => 'residential', 'ship_date' => today()->toDateString()];
    $this->account = fn (string $mode = 'production', string $token = 'fixture-key') => IntegrationConnection::create([
        'tenant_id' => $this->studio->id, 'provider' => 'easypost', 'external_account_id' => 'fixture-'.$mode,
        'status' => 'connected', 'access_token' => $token,
        'metadata' => ['native_shipping' => ['mode' => $mode]],
    ]);
    $this->capture = fn ($provider, array $extra = []) => $this->comparison->update($this->studio, 'shopify:11',
        array_merge($this->parcel, ['provider' => $provider], $extra));
    $this->rawRate = ['object' => 'Rate', 'mode' => 'production', 'carrier' => 'USPS', 'service' => 'GroundAdvantage',
        'currency' => 'USD', 'rate' => '7.16', 'list_rate' => '12.12', 'retail_rate' => '15.35', 'delivery_days' => 2];
});

it('quotes with the workspace account, minimal domestic package data, and no purchase or shipment request', function () {
    $this->freezeSecond();
    ($this->account)();
    Http::fake(['https://api.easypost.com/beta/rates' => Http::response(['rates' => [
        $this->rawRate, [...$this->rawRate, 'rate' => '7.90'], [...$this->rawRate, 'mode' => 'test', 'rate' => '1.00'],
        [...$this->rawRate, 'currency' => 'CAD'], [...$this->rawRate, 'rate' => null], [...$this->rawRate, 'service' => 'Priority', 'rate' => '8.67'],
    ], 'messages' => [['carrier' => 'Example', 'message' => 'unavailable']]])]);
    $captured = ($this->capture)('easypost');
    expect($captured['sources']['easypost'])->toBe('partial')->and($captured['easy_ready'])->toBeTrue()->and($captured['rows'])->toHaveCount(2)
        ->and($captured['rows'][0])->toMatchArray(['provider' => 'easypost', 'service' => 'USPS Ground Advantage', 'postage_cents' => 716,
            'fees_cents' => null, 'total_cents' => 716, 'days' => 2, 'expires_at' => now()->addMinutes(15)->utc()->toIso8601String()]);
    Http::assertSentCount(1);
    $request = Http::recorded()[0][0];
    expect($request->method())->toBe('POST')->and($request->url())->toBe('https://api.easypost.com/beta/rates')
        ->and($request->data())->toBe(['shipment' => ['from_address' => ['zip' => '01001', 'country' => 'US'],
            'to_address' => ['zip' => '30303', 'country' => 'US', 'residential' => true],
            'parcel' => ['length' => '7', 'width' => '7', 'height' => '7', 'weight' => 71.04]]]);
    expect(json_encode($captured))->not->toContain('fixture-key');
    $this->assertDatabaseCount('website_shipments', 0);
});

it('replaces each source independently, normalizes equivalent parcels, and clears old values on failure or a parcel change', function () {
    ($this->account)();
    Http::fake(['https://api.easypost.com/beta/rates' => Http::sequence()->push(['rates' => [$this->rawRate]])->push([], 503)]);
    ($this->capture)('easypost');
    $input = ['rates' => [['service' => ' Ground   Advantage ', 'postage' => '5.00', 'fees' => '1.80', 'days' => '3'],
        ['service' => 'ground advantage', 'postage' => '6.60', 'fees' => '0.00', 'days' => '2']]];
    $manual = ($this->capture)('pirate_ship', ['length' => '7.000', ...$input]);
    expect($manual['rows'])->toHaveCount(2)->and($manual['rows'][0]['total_cents'])->toBe(660)->and($manual['rows'][0]['fees_cents'])->toBe(0);
    $again = ($this->capture)('easypost');
    expect($again['rows'])->toHaveCount(1)->and($again['sources'])->toMatchArray(['easypost' => 'unavailable', 'pirate_ship' => 'ready']);
    $empty = ($this->capture)('pirate_ship', ['rates' => []]);
    expect($empty['rows'])->toBe([])->and($empty['sources']['pirate_ship'])->toBe('unavailable');
    ($this->capture)('pirate_ship', $input);
    $other = ($this->capture)('shopify', ['height' => 8, ...$input]);
    expect($other['rows'])->toHaveCount(1)->and($other['sources'])->toBe(['easypost' => 'unquoted', 'shopify' => 'ready', 'pirate_ship' => 'unquoted']);
    Http::assertSentCount(2);
});

it('isolates credentials, workspace and order captures and excludes expired, rotated and non-production account rates', function () {
    $other = Tenant::create(['name' => 'Packing second', 'slug' => 'rate-second']);
    $conn = ($this->account)();
    Http::fake(['https://api.easypost.com/beta/rates' => ['rates' => [$this->rawRate]]]);
    ($this->capture)('easypost');
    ($this->capture)('shopify', ['rates' => [['service' => 'Ground', 'postage' => 9]]]);
    expect($this->comparison->board($other, 'shopify:11')['parcel'])->toBeNull()
        ->and($this->comparison->board($this->studio, 'native:11')['rows'])->toBe([]);
    $conn->update(['access_token' => 'rotated-fixture']);
    $rotated = $this->comparison->board($this->studio, 'shopify:11');
    expect($rotated['sources']['easypost'])->toBe('unquoted')->and($rotated['rows'])->toHaveCount(1);
    $new = ($this->account)('test', 'test-key');
    expect(($this->capture)('easypost')['easy_ready'])->toBeFalse();
    $new->update(['status' => 'disconnected', 'metadata' => ['native_shipping' => ['mode' => 'production']]]);
    expect(($this->capture)('easypost')['sources']['easypost'])->toBe('unavailable');
    $this->travel(16)->minutes();
    expect($this->comparison->board($this->studio, 'shopify:11')['rows'])->toBe([]);
    Http::assertSentCount(1);
});

it('never overwrites a newer request or parcel with an older completion', function (bool $changeParcel) {
    ($this->account)();
    $calls = 0;
    Http::fake(function () use (&$calls, $changeParcel) {
        if (++$calls === 1) {
            expect($this->comparison->board($this->studio, 'shopify:11')['sources']['easypost'])->toBe('checking');
            ($this->capture)('easypost', $changeParcel ? ['height' => '9'] : []);

            return Http::response(['rates' => [[...$this->rawRate, 'rate' => '1.00']]]);
        }

        return Http::response(['rates' => [[...$this->rawRate, 'rate' => '8.50']]]);
    });
    $result = ($this->capture)('easypost');
    expect($calls)->toBe(2)->and($result['rows'])->toHaveCount(1)
        ->and($result['rows'][0]['total_cents'])->toBe(850)->and($result['parcel']['height'])->toBe($changeParcel ? '9' : '7');
})->with([false, true]);

it('keeps the requested date instead of presenting a current rate as a future quote', function () {
    ($this->account)();
    $inTwoDays = today()->addDays(2)->toDateString();
    $board = ($this->capture)('easypost', ['ship_date' => $inTwoDays]);
    expect($board['parcel']['ship_date'])->toBe($inTwoDays)->and($board['rows'])->toBe([])
        ->and($board['sources']['easypost'])->toBe('unavailable')->and($board['note'])->toContain('today');
    Http::assertNothingSent();
});

it('compares the same service across independent sources and reports every current tied provider', function () {
    $this->freezeSecond();
    ($this->account)();
    Http::fake(['https://api.easypost.com/beta/rates' => Http::response(['rates' => [
        [...$this->rawRate, 'rate' => '6.60', 'carrier_account_id' => 'ca_studio_a'],
        [...$this->rawRate, 'rate' => '7.15', 'carrier_account_id' => 'ca_studio_b'],
        [...$this->rawRate, 'service' => 'Priority', 'rate' => '9.07'],
    ], 'messages' => [['carrier' => 'another carrier']]])]);
    ($this->capture)('easypost');
    $this->travel(2)->minutes();
    ($this->capture)('pirate_ship', ['rates' => [
        ['service' => 'USPS Ground Advantage Cubic', 'postage' => '6.60'],
        ['service' => 'USPS Priority Mail Cubic', 'postage' => '9.07'],
    ]]);
    $board = ($this->capture)('shopify', ['rates' => [
        ['service' => 'USPS Ground Advantage (Cubic rate)', 'postage' => '7.16'],
        ['service' => 'USPS Priority Mail Cubic', 'postage' => '8.67'],
    ]]);
    [$ground, $priority] = $board['service_groups'];
    expect($ground)->toMatchArray(['key' => 'usps-ground-advantage', 'label' => 'USPS Ground Advantage',
        'min_total_cents' => 660, 'winner_providers' => ['easypost', 'pirate_ship'], 'provider_count' => 3])
        ->and($ground['rows'])->toHaveCount(4)
        ->and($ground['rows'][0])->toMatchArray(['source_service' => 'USPS GroundAdvantage', 'account_scope' => 'workspace',
            'account_label' => 'Packing studio', 'rate_basis' => null])
        ->and($ground['rows'][1]['rate_basis'])->toBe('Cubic')
        ->and($priority)->toMatchArray(['key' => 'usps-priority-mail', 'min_total_cents' => 867, 'winner_providers' => ['shopify']])
        ->and($board['sources']['easypost'])->toBe('partial')
        ->and(json_encode($board))->not->toContain('ca_studio_');
    $this->travel(14)->minutes();
    $fresh = $this->comparison->board($this->studio, 'shopify:11');
    expect($fresh['service_groups'][0]['winner_providers'])->toBe(['pirate_ship'])
        ->and($fresh['service_groups'][0]['provider_count'])->toBe(2)->and($fresh['sources']['easypost'])->toBe('unquoted');
});

it('preserves packaging restrictions, add-ons, express commitments and unknown-carrier descriptions', function () {
    $rows = [
        ['shopify', 'USPS Priority Mail', 800], ['easypost', 'USPS Priority', 750], ['pirate_ship', 'USPS Priority Mail Weight-based', 760],
        ['shopify', 'USPS Priority Mail Flat Rate', 500], ['shopify', 'USPS Priority Mail Express', 3600],
        ['shopify', 'USPS Priority Mail + Signature', 799], ['pirate_ship', 'USPS Priority Mail + Adult Signature', 750],
        ['shopify', 'Ground', 180], ['pirate_ship', 'Ground', 160],
        ['shopify', 'UPS Ground Saver', 380], ['pirate_ship', 'UPS Ground', 520],
    ];
    $groups = PackingRateGroups::forRows(array_map(fn ($r) => ['provider' => $r[0], 'service' => $r[1], 'total_cents' => $r[2]], $rows));
    $basic = collect($groups)->firstWhere('key', 'usps-priority-mail');
    expect($groups)->toHaveCount(9)->and($basic['rows'])->toHaveCount(3)->and($basic['winner_providers'])->toBe(['easypost'])
        ->and(collect($basic['rows'])->firstWhere('provider', 'pirate_ship')['rate_basis'])->toBe('Weight-based');
});

it('uses the central production estimate only in workspaces with no EasyPost record and invalidates it on rotation', function () {
    $this->platform->save('central-rate-test-fixture-first');
    $other = Tenant::create(['name' => 'Second', 'slug' => 'second-rate-platform']);
    Http::fake(['https://api.easypost.com/beta/rates' => ['rates' => [[...$this->rawRate, 'carrier_account_id' => 'ca_central_private']]]]);
    $board = ($this->capture)('easypost');
    expect($board)->toMatchArray(['easy_scope' => 'platform', 'easy_ready' => true, 'easy_account_label' => 'Evergrove'])
        ->and($board['rows'][0])->toMatchArray(['account_scope' => 'platform', 'account_label' => 'Evergrove'])
        ->and(json_encode($board))->not->toContain('central-rate-test-fixture-first')->not->toContain('ca_central_private');
    $second = $this->comparison->board($other, 'shopify:11');
    expect($second['rows'])->toBe([])->and($second['easy_scope'])->toBe('platform');
    $second = $this->comparison->update($other, 'shopify:11', [...$this->parcel, 'provider' => 'easypost']);
    expect($second['rows'][0]['carrier_account_ref'])->not->toBe($board['rows'][0]['carrier_account_ref']);
    $this->platform->save('central-rate-test-fixture-second');
    expect($this->comparison->board($this->studio, 'shopify:11')['rows'])->toBe([]);
    $workspace = ($this->account)('test');
    expect(($this->capture)('easypost'))->toMatchArray(['easy_scope' => null, 'easy_ready' => false, 'rows' => []]);
    $workspace->update(['status' => 'disconnected', 'metadata' => ['native_shipping' => ['mode' => 'production']]]);
    expect(($this->capture)('easypost')['easy_scope'])->toBeNull();
    $workspace->update(['status' => 'connected', 'external_account_label' => 'Workspace wallet']);
    expect(($this->capture)('easypost'))->toMatchArray(['easy_scope' => 'workspace', 'easy_account_label' => 'Workspace wallet']);
    DB::table('integration_connections')->where('id', $workspace->id)->update(['access_token' => 'unreadable ciphertext']);
    expect(($this->capture)('easypost')['easy_ready'])->toBeFalse();
    Http::assertSentCount(3);
    foreach (Http::recorded() as [$request]) {
        expect($request->url())->toBe('https://api.easypost.com/beta/rates');
    }
    $this->assertDatabaseCount('website_shipments', 0);
});

it('compares equivalent FedEx account codes and retains distinct morning and Saturday services', function () {
    $rows = [
        ['easypost', 'FedExDefault GROUND_HOME_DELIVERY', 1793],
        ['shopify', 'FedEx Home Delivery', 3263],
        ['easypost', 'FedEx Default FedEx 2 Day Am', 5114],
        ['shopify', 'FedEx 2Day A.M.', 4640],
        ['easypost', 'FedEx Default FedEx 2 Day', 3002],
        ['shopify', 'FedEx 2Day', 4278],
        ['shopify', 'UPS Next Day Air', 4278],
        ['pirate_ship', 'UPS Next Day Air – Saturday Delivery', 5878],
    ];
    $groups = collect(PackingRateGroups::forRows(array_map(fn ($r) => ['provider' => $r[0], 'service' => $r[1], 'total_cents' => $r[2]], $rows)));
    expect($groups)->toHaveCount(5)
        ->and($groups->firstWhere('key', 'fedex-home-delivery')['provider_count'])->toBe(2)
        ->and($groups->firstWhere('key', 'fedex-2day-am')['winner_providers'])->toBe(['shopify'])
        ->and($groups->firstWhere('key', 'fedex-2day')['winner_providers'])->toBe(['easypost']);
});
