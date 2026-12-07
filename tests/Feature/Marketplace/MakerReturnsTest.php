<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MakerReturn;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch', 'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
});

it('lets a verified buyer work with their maker and keeps shipping, pickup and payments separate', function (): void {
    $tenant = Tenant::create(['name' => 'Return market', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Market', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $buyer = Identity::create(['email' => 'buyer@returns.example.test', 'active' => true]);
    $seller = Identity::create(['email' => 'maker@returns.example.test', 'active' => true]);
    $unrelated = Identity::create(['email' => 'another@returns.example.test', 'active' => true]);
    $maker = \App\Models\Marketplace\Maker::create(['name' => 'Clay House', 'slug' => 'clay-house', 'city' => 'Greenville', 'status' => 'approved', 'story' => 'Handmade pottery']);
    $maker->memberships()->create(['identity_id' => $seller->id, 'role' => 'owner', 'active' => true]);
    $checkout = \App\Models\Marketplace\Checkout::create(['uuid' => (string) Str::uuid(), 'group_key' => 'shipping', 'status' => 'paid', 'provider' => 'stripe', 'snapshot' => [], 'session_hash' => hash('sha256', 'fixture'), 'expires_at' => now()->addHour()]);
    $order = Order::create(['number' => 'MM-RETURN', 'checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'pi_return', 'email_hash' => hash('sha256', $buyer->email), 'customer' => ['email' => $buyer->email], 'group_key' => 'shipping', 'test_mode' => true, 'merchandise_cents' => 2000, 'total_cents' => 2000]);
    $line = $order->lines()->create(['maker_id' => $maker->id, 'listing_id' => 111, 'rate_id' => 10, 'title' => 'Clay cup', 'provider_line_gid' => 'li_return', 'quantity' => 2, 'unit_price_cents' => 1000, 'maker_unit_cents' => 850]);
    $url = 'https://marketsandmakers.test/account/orders/'.$order->id.'/lines/'.$line->id.'/returns';
    $payload = ['request_key' => (string) Str::uuid(), 'quantity' => 1, 'message' => 'The handle cracked.'];
    $this->post($url, $payload)->assertForbidden();
    $this->withSession(['marketplace_identity' => $unrelated->id])->post($url, $payload)->assertNotFound();
    $this->withSession(['marketplace_identity' => $buyer->id])->post($url, $payload)->assertUnprocessable();
    $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $this->post($url, $payload)->assertRedirect();
    $this->post($url, $payload)->assertRedirect();
    $this->post($url, [...$payload, 'quantity' => 2])->assertConflict();
    $this->post($url, [...$payload, 'request_key' => (string) Str::uuid()])->assertConflict();
    $case = MakerReturn::sole();
    expect(DB::table('marketplace_returns')->value('buyer_message'))->not->toContain('cracked');
    expect(DB::table('marketplace_customer_notifications')->where('identity_id', $seller->id)->where('kind', 'return_requested')->count())->toBe(1);
    $this->get('https://marketsandmakers.test/account/orders/'.$order->id)->assertOk()->assertSee('The handle cracked.');
    $desk = 'https://marketsandmakers.test/maker/'.$maker->id.'/returns';
    $this->get($desk)->assertForbidden();
    $reply = ['status' => 'approved', 'message' => 'Bring the cup to our booth.'];
    $this->post($desk.'/'.$case->id, $reply)->assertForbidden();
    $this->withSession(['marketplace_identity' => $seller->id])->get($desk)->assertOk()->assertSee('The handle cracked.');
    $this->post($desk.'/'.$case->id, ['status' => 'received'])->assertConflict();
    $this->post($desk.'/'.$case->id, $reply)->assertRedirect();
    $this->post($desk.'/'.$case->id, $reply)->assertRedirect();
    $this->post($desk.'/'.$case->id, ['status' => 'received'])->assertRedirect();
    expect($case->fresh()->label())->toContain('awaiting refund')->and($line->fresh()->refunded_quantity)->toBe(0)
        ->and(DB::table('marketplace_customer_notifications')->where('identity_id', $buyer->id)->where('kind', 'return_update')->count())->toBe(2);
    $staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $ops = 'https://app.theeverbranch.test/marketplace/operations';
    $this->actingAs($staff)->get($ops.'/returns')->assertForbidden();
    $staff->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $this->get($ops.'/returns')->assertOk()->assertSee('Clay cup')->assertSee('Review original payment refund');
    $this->post($ops.'/refunds/'.$line->id.'/preview', ['return_id' => $case->id, 'quantity' => 2, 'shipping_amount' => '0'])->assertConflict();
    $this->withSession(['marketplace_identity' => $buyer->id])->get('https://marketsandmakers.test/account/orders/'.$order->id)->assertOk()->assertSee('Bring the cup to our booth.');
    Http::assertNothingSent();

    Operation::create(['uuid' => $case->refundKey(), 'subject_id' => $line->id, 'kind' => 'native_refund', 'status' => 'completed', 'payload' => [], 'result' => ['id' => 're_return']]);
    expect($case->fresh()->refundConfirmed())->toBeFalse();
    \App\Models\Marketplace\LedgerEntry::create(['source_key' => 'native-refund:re_return:'.$line->id, 'maker_id' => $maker->id, 'order_line_id' => $line->id, 'kind' => 'refund', 'amount_cents' => -850]);
    $line->update(['refunded_quantity' => 1]);
    expect($case->fresh()->label())->toBe('Refund confirmed');
    $this->post($url, [...$payload, 'request_key' => (string) Str::uuid()])->assertRedirect();
    expect(MakerReturn::count())->toBe(2)->and(Operation::count())->toBe(1);
});
