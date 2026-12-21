<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\MarketplaceFulfillment;
use App\Services\Marketplace\StudioPickup;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

function buyerPickupReceiptFixture(): array
{
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'pickup.test', 'app.url' => 'https://app.pickup.test', 'marketplace.checkout_provider' => 'everbranch']);
    $tenant = Tenant::create(['name' => 'Test marketplace', 'slug' => 'test-marketplace']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Test marketplace', 'host' => 'pickup.test', 'verified_at' => now()]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $buyer = Identity::create(['email' => 'buyer@example.test', 'active' => true]);
    $maker = Maker::create(['slug' => 'test-studio', 'name' => 'Test studio', 'city' => 'Easley', 'story' => 'Candles', 'status' => 'approved']);
    $location = PickupLocation::create(['name' => 'Studio', 'address' => 'New location', 'instructions' => 'New instructions', 'shopify_location_gid' => 'eb:studio:1', 'active' => true]);
    $group = 'pickup:'.$location->id;
    $checkout = Checkout::create(['uuid' => Str::uuid(), 'session_hash' => hash('sha256', 'receipt'), 'expires_at' => now()->addHour(),
        'group_key' => $group, 'status' => 'paid', 'provider' => 'stripe', 'paid_at' => now(), 'snapshot' => [
            'pickup' => ['name' => 'Studio', 'address' => '100 Main St, Suite 8', 'instructions' => 'Wait for your ready notice before visiting. Use the side door.'],
        ]]);
    $order = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'pi_receipt',
        'number' => 'MM-TEST', 'identity_id' => $buyer->id, 'customer' => ['email' => $buyer->email],
        'email_hash' => hash('sha256', $buyer->email), 'group_key' => $group, 'status' => 'paid', 'test_mode' => false,
        'merchandise_cents' => 2400, 'shipping_cents' => 0, 'tax_cents' => 0, 'total_cents' => 2400]);
    $line = ['maker_id' => $maker->id, 'rate_id' => 1, 'quantity' => 1, 'unit_price_cents' => 1200, 'maker_unit_cents' => 1000];
    $other = $order->lines()->create($line + ['listing_id' => 1, 'provider_line_gid' => 'li_1', 'title' => 'Another item']);
    $item = $order->lines()->create($line + ['listing_id' => 2, 'provider_line_gid' => 'li_2', 'title' => 'Wick Trimmer']);
    $url = 'https://pickup.test/account/orders/'.$order->id;

    return compact('buyer', 'tenant', 'maker', 'location', 'checkout', 'order', 'other', 'item', 'url');
}

test('the private receipt leads with a ready item and its saved location until handoff', function (): void {
    $this->withoutVite();
    extract(buyerPickupReceiptFixture());
    $code = app(MarketplaceFulfillment::class)->pickupCode($item);
    $this->withSession(['marketplace_identity' => $buyer->id])->get($url)->assertOk()
        ->assertSee('Wait for your ready notice')->assertDontSee($code)->assertDontSee('maps/dir/');
    $item->update(['fulfillment_status' => 'ready']);
    $this->get($url)->assertOk()
        ->assertSeeInOrder(['Ready for pickup', $code, 'Wick Trimmer', '100 Main St, Suite 8', 'Directions', 'Use the side door.', 'Another item'])
        ->assertSee('destination=100%20Main%20St%2C%20Suite%208', false)->assertDontSee('New location')
        ->assertDontSee(app(MarketplaceFulfillment::class)->pickupCode($other));
    $order->update(['review_required' => true]);
    $this->get($url)->assertOk()->assertDontSee($code)->assertDontSee('maps/dir/')->assertDontSee('Ready for pickup');
    $order->update(['review_required' => false]);
    $other->update(['refunded_quantity' => 1, 'fulfillment_status' => 'ready']);
    $this->get($url)->assertOk()->assertDontSee('Wait for your ready notice')->assertSee($code)
        ->assertDontSee(app(MarketplaceFulfillment::class)->pickupCode($other));
    $item->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $this->get($url)->assertOk()->assertSee('Collected')->assertSee('100 Main St, Suite 8')
        ->assertDontSee('Wait for your ready notice')->assertDontSee('Use the side door.')->assertDontSee($code)->assertDontSee('maps/dir/');
});

test('a sold out studio item shows only matching reviewed hours and upcoming closures on its ready receipt', function (): void {
    $this->travelTo('2026-12-25 01:30:00 UTC');
    $this->withoutVite();
    extract(buyerPickupReceiptFixture());
    $maker->update(['tenant_id' => $tenant->id]);
    $listing = Listing::create(['maker_id' => $maker->id, 'slug' => 'trimmer', 'title' => 'Wick Trimmer', 'status' => 'approved',
        'category' => 'Home', 'description' => 'Trimmer', 'price_cents' => 1200, 'images' => [], 'shipping' => false,
        'stock_quantity' => 0, 'pickup_location_ids' => [$location->id]]);
    $other->delete();
    $item->update(['listing_id' => $listing->id]);
    $location->update(['address' => '100 Main St, Suite 8', 'instructions' => 'Wait for your ready notice and bring your pickup code. Regular pickup is Monday–Thursday, 9 a.m.–noon Eastern. Check Test studio on Google Maps for holiday hours. Use the side door.']);
    $saved = $location->only(['id', 'name', 'address', 'instructions']);
    $checkout->update(['snapshot' => ['pickup' => $saved, 'lines' => [$item->only(['maker_id', 'listing_id'])]]]);
    $profile = ['maker_slug' => $maker->slug, 'tenant_id' => $tenant->id, 'pickup_id' => $location->id,
        'listing_id' => $listing->id, 'address' => $location->address, 'regular_hours' => 'Mon–Thu, 9 a.m.–noon Eastern',
        'time_zone' => 'America/New_York', 'reviewed_on' => '2026-12-19', 'closed_dates' => ['2026-12-24']];
    $settings = Setting::updateOrCreate(['id' => 1], ['readiness' => ['studio_pickups' => [$maker->id => $profile]]]);
    $this->withSession(['marketplace_identity' => $buyer->id])->get($url)->assertOk()
        ->assertDontSee('Closed Dec 24')->assertDontSee($profile['regular_hours']);
    $item->update(['fulfillment_status' => 'ready']);
    $this->get($url)->assertOk()->assertSeeInOrder([$saved['address'], $profile['regular_hours'], 'Closed Dec 24',
        'Directions', 'Bring your pickup code.', 'Use the side door.'])->assertDontSee('Wait for your ready notice')->assertDontSee('Regular pickup is');
    $item->setRelation('eventPickup', new EventPickupLine(['status' => 'reserved']));
    expect(app(StudioPickup::class)->forReadyLine($order, $item))->toBeNull();
    foreach (['listing_id' => 12345, 'maker_slug' => 'other', 'tenant_id' => 12345, 'pickup_id' => 12345,
        'address' => 'Somewhere else', 'time_zone' => 'unknown'] as $key => $value) {
        $settings->update(['readiness' => ['studio_pickups' => [$maker->id => [$key => $value] + $profile]]]);
        $this->get($url)->assertOk()->assertSee($saved['address'])->assertDontSee('Closed Dec 24')->assertDontSee($profile['regular_hours']);
    }
    $settings->update(['readiness' => ['studio_pickups' => [$maker->id => $profile]]]);
    $order->update(['fulfillment_details' => ['pickup' => ['name' => 'Other', 'address' => '9 South St']]]);
    $this->get($url)->assertOk()->assertSee('9 South St')->assertDontSee('Closed Dec 24')->assertDontSee($profile['regular_hours']);
    $order->update(['fulfillment_details' => []]);
    $this->travelTo('2026-12-25 05:01:00 UTC');
    $this->get($url)->assertOk()->assertSee($profile['regular_hours'])->assertDontSee('Closed Dec 24');
    $this->travelTo('2027-01-20 14:00:00 UTC');
    $this->get($url)->assertOk()->assertDontSee($profile['regular_hours'])->assertDontSee('Regular pickup is')->assertSee('Use the side door.');
    Http::assertNothingSent();
});
