<?php

use App\Models\Order;
use App\Models\Tenant;
use App\Services\Shipping\RecordedPackingRates;
use Illuminate\Support\Facades\Storage;

it('restores a dated order and store bound comparison without replacing current parcel work', function () {
    Storage::fake('team_private');
    $tenant = (new Tenant)->forceFill(['id' => 8]);
    $other = (new Tenant)->forceFill(['id' => 9]);
    $order = new Order(['tenant_id' => 8, 'shopify_order_id' => '987654', 'source' => 'shopify_retail']);
    $store = 'workshop-example.myshopify.com';
    $empty = ['parcel' => null, 'rows' => [], 'sources' => [], 'easy_ready' => false];
    $parcel = ['length' => 7, 'width' => 5, 'height' => 3, 'weight_lb' => 2.25, 'from_zip' => '10001',
        'to_zip' => '10101', 'delivery_type' => 'unspecified', 'ship_date' => today()->toDateString()];
    $capture = ['recorded_at' => now()->subHour()->format(DATE_ATOM), 'parcel' => $parcel, 'rows' => [
        ['provider' => 'easypost', 'service' => 'USPS GroundAdvantage', 'postage_cents' => 785, 'account_scope' => 'platform', 'account_label' => 'Evergrove'],
        ['provider' => 'shopify', 'service' => 'USPS Ground Advantage Cubic', 'postage_cents' => 760, 'fees_cents' => 25],
    ]];
    $service = app(RecordedPackingRates::class);
    $service->save($tenant, $order, $store, $capture);
    $record = $service->overlay($empty, $tenant, $order, $store);
    expect($record)->toMatchArray(['recorded' => true, 'recorded_at' => $capture['recorded_at'], 'easy_ready' => false])
        ->and($record['service_groups'][0]['winner_providers'])->toBe(['easypost', 'shopify'])
        ->and($record['rows'][0])->not->toHaveKey('expires_at')
        ->and($service->overlay($empty, $other, $order, $store))->toBe($empty)
        ->and($service->overlay($empty, $tenant, $order, 'other.myshopify.com'))->toBe($empty);
    $active = array_replace($empty, ['parcel' => $parcel]);
    expect($service->overlay($active, $tenant, $order, $store))->toBe($active);
    $order->shopify_order_id = '987655';
    expect($service->overlay($empty, $tenant, $order, $store))->toBe($empty);
});
