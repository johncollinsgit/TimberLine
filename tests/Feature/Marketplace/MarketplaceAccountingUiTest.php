<?php

use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\User;
use App\Services\Marketplace\MarketplaceAccounting;
use App\Services\Marketplace\MarketplaceCashControl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config([
        'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test',
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->payments = 'https://app.theeverbranch.test/marketplace/operations?tab=payments';
    $this->export = 'https://app.theeverbranch.test/marketplace/operations/accounting.csv';
    $this->operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $this->tenant->id, 'name' => 'Markets and Makers', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->operator->tenants()->attach($this->tenant->id, ['role' => 'owner', 'membership_active' => true]);

    $totals = [
        'captured_cents' => 13000, 'refunded_cents' => 1000, 'net_cents' => 12000, 'maker_cents' => 10000,
        'pending_cents' => 1000, 'eligible_cents' => 2000, 'transferred_cents' => 3000, 'deposited_cents' => 4000,
        'reversed_cents' => 0, 'tax_cents' => 900, 'shipping_cents' => 500, 'postage_cents' => 225, 'organizer_cents' => 0,
        'platform_cents' => 875, 'protected_cents' => 3900, 'receivable_cents' => 0,
    ];
    $this->ledger = new class
    {
        public array $data;

        public function report(): array
        {
            return $this->data;
        }
    };
    $this->ledger->data = [
        'live' => false, 'ok' => true, 'currency' => 'USD', 'issues' => [], 'orders' => 1, 'totals' => $totals,
        'rows' => [[...$totals, 'order_id' => 42, 'number' => 'MM-42', 'paid_at' => '2026-12-18T08:30:00Z',
            'review' => false, 'processing_cost_cents' => null, 'metadata' => ['email' => 'private@example.test']]],
    ];
    $this->controls = new class
    {
        public array $data = [
            'separate' => true, 'checked_at' => '2026-12-18T08:40:00Z', 'state' => 'protected',
            'message' => 'The last check covered maker payments and the refund reserve.', 'available_cents' => 987654,
            'reserve_cents' => 50000, 'shortfall_cents' => 0, 'stripe_fees_cents' => 412,
        ];

        public function required(): bool
        {
            return true;
        }

        public function configured(): bool
        {
            return true;
        }

        public function status(?array $report = null): array
        {
            return $this->data;
        }
    };
    $this->app->instance(MarketplaceAccounting::class, $this->ledger);
    $this->app->instance(MarketplaceCashControl::class, $this->controls);
});

test('an operator sees sandbox obligations, fees and distinct maker payment stages without a withdrawable balance', function (): void {
    $this->actingAs($this->operator)->get($this->payments)->assertOk()
        ->assertSeeInOrder(['Marketplace funds', 'Sandbox', '1 order', 'Export orders CSV', 'Net collected', '$120.00', 'After refunds',
            'Maker earnings', '$100.00', 'Sales tax', '$9.00', 'Marketplace share', '$8.75', 'Before Stripe costs',
            'On hold', '$10.00', 'Eligible', '$20.00', 'In transit', '$30.00', 'Deposited', '$40.00',
            'Funds verified', 'Refund reserve', '$500.00', 'Stripe processing fees', '$4.12', 'Share after processing', '$4.63'])
        ->assertDontSee('$9,876.54')->assertDontSee('private@example.test');
    Http::assertNothingSent();
});

test('export uses decimal USD, protects spreadsheet text and excludes customer data', function (): void {
    $this->ledger->data['rows'][0]['number'] = " \t=SUM(2,3)\n";
    $response = $this->actingAs($this->operator)->get($this->export)->assertOk()->assertDownload();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    expect($response->headers->get('Content-Disposition'))->toContain('markets-and-makers-sandbox-orders-');
    $csv = $response->streamedContent();
    expect($csv)->not->toContain('private@example.test');
    [$header, $line] = explode("\n", trim($csv));
    $row = array_combine(str_getcsv($header, escape: ''), str_getcsv($line, escape: ''));
    expect($row)->toMatchArray(['mode' => 'sandbox', 'order_number' => "'=SUM(2,3)", 'captured_usd' => '130.00',
        'maker_usd' => '100.00', 'platform_usd' => '8.75', 'processing_cost_usd' => '']);
});

test('discrepancies pause both totals and direct export until resolved', function (): void {
    $order = Order::create(['provider' => 'stripe', 'checkout_id' => 42, 'provider_order_gid' => 'cs_review',
        'number' => 'MM-42', 'customer' => ['email' => 'buyer@example.test'], 'email_hash' => hash('sha256', 'buyer@example.test'),
        'group_key' => 'shipping', 'merchandise_cents' => 13000, 'total_cents' => 13000,
        'test_mode' => true, 'created_at' => '2026-01-12 17:30:00']);
    $this->ledger->data['ok'] = false;
    $this->ledger->data['issues'] = ['Check the refund allocation.'];
    $this->ledger->data['rows'][0]['order_id'] = $order->id;
    $this->ledger->data['rows'][0]['review'] = true;
    $this->actingAs($this->operator)->get($this->payments)->assertOk()
        ->assertSee('Totals and export paused')->assertSee('1 order to review')->assertSee('MM-42')
        ->assertSee('Check the refund allocation.')->assertSee('include_test=1')->assertDontSee('Funds verified')
        ->assertSee('from=2026-01-12')->assertSee('detail=order-'.$order->id)->assertSee('Review MM-42')
        ->assertDontSee('Export orders CSV')->assertDontSee('$120.00');
    $this->get($this->export)->assertStatus(409);
});

test('overdue cash checks hide past reserve and cost figures', function (): void {
    $this->controls->data['state'] = 'stale';
    $this->controls->data['message'] = 'Refresh the last check.';
    $this->actingAs($this->operator)->get($this->payments)->assertOk()->assertSee('Check overdue')
        ->assertSee('Last checked')->assertDontSee('$500.00')->assertDontSee('$4.12');
});

test('a funding gap and maker debt remain visible separately from current earnings', function (): void {
    $this->ledger->data['totals']['receivable_cents'] = 1440;
    $this->controls->data['state'] = 'review';
    $this->controls->data['message'] = 'Cover the shortfall before resuming sales and payouts.';
    $this->controls->data['shortfall_cents'] = 7550;
    $this->controls->data['waiting'] = [42];
    $this->controls->data['pending_cents'] = 391;
    $this->actingAs($this->operator)->get($this->payments)->assertOk()
        ->assertSeeInOrder(['Maker earnings', '$100.00', 'To recover from makers', '$14.40',
            'Review required', 'Funding gap', '$75.50', 'Obligations pending at Stripe', '$3.91'])->assertDontSee('Funds verified');
});

test('a different business, host or checkout cannot download marketplace accounting', function (): void {
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $other->tenants()->attach(Tenant::create(['name' => 'Other', 'slug' => 'other'])->id, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($other)->get($this->export)->assertForbidden();
    $this->get($this->payments)->assertForbidden();
    $this->actingAs($this->operator)->get(str_replace('app.theeverbranch.test', 'marketsandmakers.test', $this->export))->assertNotFound();
    $this->operator->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => false]);
    $this->get($this->export)->assertForbidden();
    config(['marketplace.checkout_provider' => 'shopify', 'marketplace.operator_user_ids' => [$this->operator->id]]);
    $this->get($this->export)->assertNotFound();
});

test('a new dedicated store moves from setup to an empty sandbox ledger without contacting Stripe', function (): void {
    $this->app->forgetInstance(MarketplaceAccounting::class);
    $this->app->forgetInstance(MarketplaceCashControl::class);
    config(['marketplace.stripe_platform.enabled' => false]);
    $this->actingAs($this->operator)->get($this->payments)->assertOk()
        ->assertSee('Setup needed')->assertDontSee('Export orders CSV')->assertDontSee('Funds verified');
    $this->get($this->export)->assertStatus(409);

    config([
        'services.stripe.account_id' => 'acct_saas', 'services.stripe.secret' => 'sk_test_saas',
        'marketplace.stripe_platform.enabled' => true, 'marketplace.stripe_platform.live' => false,
        'marketplace.stripe_platform.secret' => 'sk_test_market', 'marketplace.stripe_platform.account_id' => 'acct_market',
    ]);
    TenantPaymentAccount::create(['tenant_id' => $this->tenant->id, 'provider' => 'stripe_connect',
        'provider_account_id' => 'acct_market', 'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true,
        'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    $this->get($this->payments)->assertOk()->assertSee('0 orders')->assertSee('Your first paid order')
        ->assertDontSee('Export orders CSV');
    Http::assertNothingSent();
});
