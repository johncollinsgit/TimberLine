<?php

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantPaymentAccount;
use App\Models\TenantSite;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderNotification;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\WebsiteInvoicePaymentService;
use App\Services\ManagedWebsite\WebsiteOrderNotificationService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

it('describes issued lift barrel lines in the hosted installment without changing the charge', function (string $tenantSlug, string $method, string $installment, int $amount) {
    Http::preventStrayRequests();
    Queue::fake();
    Http::fake([
        'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_fixture']),
        'https://api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_fixture', 'url' => 'https://checkout.stripe.com/c/pay/cs_fixture']),
    ]);
    $tenant = Tenant::create(['name' => 'Fictional maker', 'slug' => $tenantSlug]);
    $site = TenantSite::create(['tenant_id' => $tenant->id, 'subdomain' => $tenantSlug,
        'settings' => ['connected_renderer' => ConnectedWebsiteService::RENDERER]]);
    TenantModuleEntitlement::create(['tenant_id' => $tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available',
        'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider_account_id' => 'acct_fixture', 'status' => 'ready',
        'charges_enabled' => true, 'payouts_enabled' => true, 'platform_fee_bps' => 0, 'metadata' => ['routing_mode' => 'direct']]);
    config()->set(['managed_website.invoices_enabled' => true, 'managed_website.commerce_enabled' => true, 'managed_website.editor_enabled' => true,
        'managed_website.invoice_tenant_ids' => [$tenant->id], 'managed_website.editor_tenant_ids' => [$tenant->id],
        'managed_website.stripe_connect_webhook_secret' => 'whsec_fixture', 'services.stripe.secret' => 'sk_test_fixture',
        'services.stripe.account_id' => 'acct_platformfixture', 'commercial.billing_readiness.tenant_payments' => ['enabled' => true, 'tenant_slugs' => [$tenantSlug]]]);
    $order = WebsiteOrder::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'number' => 'INV-123', 'lookup_token' => Str::random(64),
        'source' => 'staff_quote', 'order_status' => 'open', 'currency' => 'usd', 'fulfillment_method' => $method, 'total_cents' => 73000,
        'customer_snapshot' => ['name' => 'Fictional buyer', 'email' => 'buyer@example.test'], 'service_request' => ['invoice' => [
            'version' => 1, 'issued_at' => now()->toIso8601String(), 'accepted_at' => now()->toIso8601String(), 'manual_tax_confirmed' => true,
            'delivery_details' => 'Private address and delivery instructions', 'deposit_cents' => 18000]]]);
    foreach ([
        ['physical', 'lift-barrel', 'Natural wood with black bands', 2],
        ['physical', 'lift-barrel', 'Dark walnut with antique bands', 1],
        ['physical', 'lift-barrel', 'Burnt wood with black bands', 3],
        ['physical', 'lift-barrel', 'Private buyer inscription', 1],
        ['physical', 'other-product', 'Another product option', 1],
        ['quote', 'lift-barrel', 'A custom line', 1],
    ] as [$type, $handle, $finish, $quantity]) {
        $order->lines()->create(['tenant_id' => $tenant->id, 'title' => 'Historical catalog title', 'product_type' => $type, 'quantity' => $quantity,
            'unit_price_cents' => 8000, 'line_total_cents' => 8000 * $quantity, 'snapshot' => ['product_handle' => $handle, 'variant_title' => $finish]]);
    }
    if ($installment === 'balance') {
        $order->payments()->create(['tenant_id' => $tenant->id, 'amount_cents' => 18000, 'status' => 'paid',
            'metadata' => ['checkout_version' => 2, 'paid_confirmed' => true]]);
    }

    app(WebsiteInvoicePaymentService::class)->checkout($order, $installment, 'https://fixture.example.test');

    $product = ['name' => 'INV-123 · '.ucfirst($installment)];
    if ($tenantSlug === ConnectedWebsiteService::SLUG) {
        $product['description'] = '2 × Lift Barrel, Natural wood with black bands · 1 × Lift Barrel, Dark walnut with antique bands'
            .' · 3 × Lift Barrel, Burnt wood with black bands · 1 × Lift Barrel';
        if ($method === 'ltl_freight') {
            $product['description'] .= ' · Pallet freight (LTL) delivery';
        }
    }
    Http::assertSent(function (Request $request) use ($product, $amount) {
        if ($request->url() !== 'https://api.stripe.com/v1/checkout/sessions') {
            return false;
        }
        parse_str($request->body(), $payload);

        return $payload['line_items'] === [['price_data' => ['currency' => 'usd', 'unit_amount' => (string) $amount,
            'product_data' => $product], 'quantity' => '1']];
    });

    $notifications = app(WebsiteOrderNotificationService::class);
    DB::transaction(fn () => $notifications->record($order, 'fixture-payment', 'invoice_payment'));
    $items = WebsiteOrderNotification::where('website_order_id', $order->id)->sole()->snapshot['items'];
    $titles = array_fill(0, 6, 'Historical catalog title');
    if ($tenantSlug === ConnectedWebsiteService::SLUG) {
        $titles[0] .= ' · Natural wood with black bands';
        $titles[1] .= ' · Dark walnut with antique bands';
        $titles[2] .= ' · Burnt wood with black bands';
    }
    expect(array_column($items, 'title'))->toBe($titles)
        ->and(array_column($items, 'quantity'))->toBe([2, 1, 3, 1, 1, 1])
        ->and(array_column($items, 'line_total_cents'))->toBe([16000, 8000, 24000, 8000, 8000, 8000]);
})->with([
    'LTL deposit' => [ConnectedWebsiteService::SLUG, 'ltl_freight', 'deposit', 18000],
    'LTL balance' => [ConnectedWebsiteService::SLUG, 'ltl_freight', 'balance', 55000],
    'pickup in full' => [ConnectedWebsiteService::SLUG, 'pickup', 'full', 73000],
    'another merchant with the same product handle' => ['different-maker', 'ltl_freight', 'full', 73000],
]);
