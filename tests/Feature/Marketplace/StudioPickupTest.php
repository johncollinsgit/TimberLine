<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Setting;
use App\Models\Tenant;
use App\Services\Marketplace\MarketplaceMarkets;
use App\Services\Marketplace\StudioPickup;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo('2026-12-19 17:00:00 UTC');
    $tenant = Tenant::create(['name' => 'Test Studio', 'slug' => 'test-studio']);
    $this->maker = Maker::create(['slug' => 'test-studio', 'name' => 'Test Studio', 'tenant_id' => $tenant->id,
        'city' => 'Easley', 'story' => 'Shop', 'status' => 'approved']);
    $this->studio = PickupLocation::create(['name' => 'Studio', 'active' => false, 'address' => '1 Test St',
        'instructions' => 'Wait for confirmation', 'shopify_location_gid' => 'eb:pickup:123']);
    $this->profile = ['tenant_id' => $tenant->id, 'maker_slug' => $this->maker->slug, 'product_slug' => 'item',
        'variant_gid' => 'gid://shopify/ProductVariant/83', 'pickup_id' => $this->studio->id,
        'listing_id' => 104, 'location_gid' => 'gid://shopify/Location/9988',
        'address' => '1 Test St', 'regular_hours' => 'Mon–Thu, 9 a.m.–noon Eastern',
        'google_maps' => 'https://www.google.com/maps/place/Example', 'closed_dates' => ['2026-12-24'],
        'time_zone' => 'America/New_York', 'reviewed_on' => '2026-12-19'];
    $this->settings = Setting::create(['id' => 1, 'readiness' => ['studio_pickups' => [$this->maker->id => $this->profile]]]);
    $this->item = ['maker_slug' => $this->maker->slug, 'product_url' => 'https://test.example/products/item?variant=83',
        'slug' => 'item', 'stock_status' => 'available'];
    $this->hours = app(StudioPickup::class);
});

test('studio hours include the holiday and a live map without enabling pickup or promising a ready time', function () {
    $studio = $this->hours->forProduct($this->maker, $this->item);
    $html = view('marketplace.partials.studio-pickup', compact('studio'))->render();
    expect($html)->toContain('Wait for your ready notice', 'Closed Dec 24', 'Mon–Thu, 9 a.m.–noon Eastern',
        '1 Test St', 'href="https://www.google.com/maps/place/Example"')
        ->not->toContain('Same day', 'Reserve now');
    expect(app(MarketplaceMarkets::class)->pickupAvailable($this->maker, $this->studio->id))->toBeFalse();
    $this->travelTo('2026-12-25 01:30:00 UTC');
    expect($this->hours->forProduct($this->maker, $this->item)['closure'])->toBe('Dec 24');
    $this->travelTo('2027-01-22 14:00:00 UTC');
    expect($this->hours->forProduct($this->maker, $this->item))->toMatchArray([
        'hours' => null, 'closure' => null, 'maps' => $this->profile['google_maps'],
    ]);
    Http::assertNothingSent();
});

test('a studio cannot be used by another maker or a transferred store', function () {
    $this->studio->update(['active' => true]);
    $other = Maker::create(['slug' => 'another', 'name' => 'Another', 'city' => 'Easley', 'story' => 'Shop', 'status' => 'approved']);
    $markets = app(MarketplaceMarkets::class);
    expect($markets->pickupAvailable($this->maker, $this->studio->id))->toBeTrue()
        ->and($markets->pickupAvailable($other, $this->studio->id))->toBeFalse();
    $this->maker->tenant_id = 87654;
    expect($markets->pickupAvailable($this->maker, $this->studio->id))->toBeFalse()
        ->and($this->hours->forProduct($this->maker, $this->item))->toBeNull();
});

test('pickup details stay scoped to the reviewed in-stock item and Google Maps', function () {
    $variant = $this->profile['variant_gid'];
    $location = $this->profile['location_gid'];
    expect($this->hours->matchesStock($this->maker, 104, $location, $variant))->toBeTrue()
        ->and($this->hours->matchesStock($this->maker, 105, $location, $variant))->toBeFalse()
        ->and($this->hours->matchesStock($this->maker, 104, 'gid://shopify/Location/9999', $variant))->toBeFalse()
        ->and($this->hours->matchesStock($this->maker, 104, $location, 'gid://shopify/ProductVariant/84'))->toBeFalse()
        ->and($this->hours->matchesStock($this->maker, 105, $location, 'gid://shopify/ProductVariant/84'))->toBeTrue();
    $this->settings->update(['readiness' => ['studio_pickups' => [$this->maker->id => [
        'listing_id' => '104',
    ] + $this->profile]]]);
    expect($this->hours->matchesStock($this->maker, 104, $location, $variant))->toBeFalse();
    foreach (['stock_status' => 'sold_out', 'maker_slug' => 'other', 'slug' => 'other',
        'product_url' => 'https://test.example/products/item?variant=84'] as $key => $value) {
        expect($this->hours->forProduct($this->maker, [$key => $value] + $this->item))->toBeNull();
    }
    $this->settings->update(['readiness' => ['studio_pickups' => [$this->maker->id => [
        'google_maps' => 'https://www.google.com.example/maps/place/Fake',
    ] + $this->profile]]]);
    expect($this->hours->forProduct($this->maker, $this->item))->toBeNull();
});
