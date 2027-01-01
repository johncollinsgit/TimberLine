<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Services\Marketplace\MakerPlusBilling;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAccounting;
use App\Services\Marketplace\MarketplaceCashControl;
use App\Services\Marketplace\MarketplaceMakerSettlements;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplaceStripePlatform;
use App\Services\Marketplace\MarketplaceTransferFunds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->source = 'acct_market';
    $this->provider = (object) [
        'balance' => ['object' => 'balance', 'livemode' => false, 'available' => [['currency' => 'usd', 'amount' => 16505]],
            'refund_and_dispute_prefunding' => ['available' => [['currency' => 'usd', 'amount' => 50000]]]],
        'settings' => ['object' => 'balance_settings', 'payouts' => ['status' => 'enabled', 'schedule' => ['interval' => 'manual']]],
        'account' => ['id' => $this->source, 'country' => 'US'],
    ];
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch', 'marketplace.host' => 'market.test',
        'marketplace.treasury.account_id' => $this->source, 'marketplace.treasury.operating_account_id' => 'acct_operating',
        'services.stripe.account_id' => 'acct_saas', 'services.stripe.secret' => 'sk_test_saas',
        'marketplace.stripe_platform' => ['enabled' => true, 'account_id' => $this->source, 'secret' => 'sk_test_market',
            'live' => false, 'manual_cards' => true, 'refund_reserve_cents' => 50000, 'initial_hold_days' => 14]]);
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    $this->store = Store::create(['tenant_id' => $tenant->id, 'name' => 'Market', 'host' => 'market.test', 'verified_at' => now()]);
    TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => $this->source,
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true,
        'metadata' => ['routing_mode' => 'direct']]);
    app(MarketplaceAccess::class)->settings();
    $this->control = app(MarketplaceCashControl::class);
    Http::fake(function ($request) {
        expect($request->method())->toBe('GET')
            ->and($request->hasHeader('Stripe-Account'))->toBeFalse()
            ->and($request->header('Authorization'))->toBe(['Bearer sk_test_market'])
            ->and(parse_url($request->url(), PHP_URL_HOST))->toBe('api.stripe.com');

        return Http::response(match (parse_url($request->url(), PHP_URL_PATH)) {
            '/v1/account' => $this->provider->account,
            '/v1/balance_settings' => $this->provider->settings,
            '/v1/balance' => $this->provider->balance,
            '/v1/balance_transactions' => ['object' => 'list', 'data' => $this->provider->transactions ?? []],
            '/v1/payment_intents/'.$this->provider->payment['id'] => $this->provider->payment,
        });
    });
});

function mmTaxDebit(object $context): void
{
    $context->provider->balance['available'][0]['amount'] = -5;
    $context->provider->transactions = [[
        'id' => 'txn_tax', 'object' => 'balance_transaction', 'balance_type' => 'payments',
        'description' => 'Tax Api Calculation (2026-12-31)', 'type' => 'stripe_fee', 'currency' => 'usd',
        'status' => 'available', 'net' => -5, 'amount' => -5, 'fee' => 0,
    ]];
}

it('opens incoming sales for matched tax fees without authorizing a single cent of payout', function () {
    mmTaxDebit($this);
    expect($this->control->refresh())->toMatchArray([
        'state' => 'sales_only', 'shortfall_cents' => 5, 'available_cents' => -5, 'reserve_cents' => 50000,
    ])->and($this->control->acceptsPayments())->toBeTrue()
        ->and(app(MarketplaceNativeCheckout::class)->blockers(beforeLaunch: true))->not->toContain(MarketplaceNativeCheckout::RESERVE_UNVERIFIED);
    $this->control->assertSale('stripe');

    $client = app(MarketplaceStripePlatform::class)->client();
    expect(fn () => app(MarketplaceTransferFunds::class)->check($client, 1))->toThrow(HttpException::class)
        ->and(fn () => $this->control->beforeTransfer('acct_maker', 1, ['available_cents' => 1], [1]))->toThrow(HttpException::class)
        ->and(fn () => $this->control->assertSale('paypal'))->toThrow(HttpException::class);
    $this->provider->balance['refund_and_dispute_prefunding']['available'][0]['amount']--;
    expect(fn () => $this->control->assertSale('stripe'))->toThrow(HttpException::class);
    $this->provider->balance['refund_and_dispute_prefunding']['available'][0]['amount']++;
    $this->provider->balance['available'][0]['amount'] = 0;
    expect($this->control->refresh()['state'])->toBe('protected');
});

it('requires proof for every cent and refuses unrelated debits or impaired reserves', function (string $key, mixed $value) {
    mmTaxDebit($this);
    data_set($this->provider, $key, $value);
    expect($this->control->refresh()['state'])->toBe('review')
        ->and($this->control->acceptsPayments())->toBeFalse()
        ->and(fn () => $this->control->assertSale('stripe'))->toThrow(HttpException::class);
})->with([
    ['transactions', []], ['transactions.0.description', 'Dispute'], ['transactions.0.type', 'refund'],
    ['transactions.0.balance_type', 'refund_and_dispute_prefunding'], ['transactions.0.currency', 'eur'],
    ['transactions.0.status', 'pending'], ['transactions.0.net', '-5'], ['transactions.0.net', 5],
    ['balance.available.0.amount', -4], ['balance.available.0.amount', -6],
    ['balance.refund_and_dispute_prefunding.available.0.amount', 49999],
]);

it('limits the tax fee exception and keeps ambiguous claims and new obligations closed', function () {
    mmTaxDebit($this);
    $this->provider->balance['available'][0]['amount'] = -10;
    $this->provider->transactions[] = $this->provider->transactions[0];
    expect($this->control->refresh()['state'])->toBe('review');
    $this->provider->transactions[1]['id'] = 'txn_another';
    expect($this->control->refresh()['state'])->toBe('sales_only');
    $this->provider->transactions[1]['amount'] = $this->provider->transactions[1]['net'] = -96;
    $this->provider->balance['available'][0]['amount'] = -101;
    expect($this->control->refresh()['state'])->toBe('review');
    mmTaxDebit($this);
    $claim = Operation::create(['kind' => MarketplaceMakerSettlements::KIND, 'uuid' => (string) Str::uuid(),
        'subject_id' => 1, 'status' => 'sending', 'payload' => []]);
    expect($this->control->refresh()['state'])->toBe('review');
    $claim->update(['status' => 'failed']);
    expect($this->control->refresh()['state'])->toBe('sales_only');
    mmProtectedSale($this, mmTestPayment($this));
    expect($this->control->acceptsPayments())->toBeFalse()
        ->and(fn () => $this->control->assertSale('stripe'))->toThrow(HttpException::class);
});

it('rechecks tax fee coverage at the live card window and retains the payout guard', function () {
    mmTaxDebit($this);
    $this->control->refresh();
    $client = app(MarketplaceStripePlatform::class)->client();
    $platform = Mockery::mock(MarketplaceStripePlatform::class)->makePartial();
    $platform->shouldReceive('live')->andReturnTrue();
    $platform->shouldReceive('forOrder')->andReturn($client);
    $funds = new MarketplaceTransferFunds($platform);
    $merchant = ['stripe_platform' => true, 'livemode' => true];
    $this->provider->balance['livemode'] = true;
    $control = Mockery::mock(MarketplaceCashControl::class);
    $control->shouldReceive('required')->andReturnTrue();
    $control->shouldReceive('assertSale')->once()->with('stripe');
    app()->instance(MarketplaceCashControl::class, $control);
    $funds->assertPilotFunded($merchant);
    expect(fn () => $funds->check($client, 1))->toThrow(HttpException::class);
    $this->provider->balance['refund_and_dispute_prefunding']['available'][0]['amount']--;
    expect(fn () => $funds->assertPilotFunded($merchant))->toThrow(HttpException::class);
});

it('allows Maker Plus enrollment only while sales evidence is current', function () {
    mmTaxDebit($this);
    $this->control->refresh();
    config(['marketplace.applications' => true, 'marketplace_applications.ai_key' => 'fixture',
        'marketplace.stripe_live_verified' => true, 'maker_plus_billing' => [
            'enabled' => true, 'price' => 'price_old', 'price_v2' => 'price_plus',
            'product' => 'prod_plus', 'portal' => 'bpc_plus', 'live_verified_v2' => true,
        ]]);
    $platform = Mockery::mock(MarketplaceStripePlatform::class);
    $platform->shouldReceive('live', 'enabled', 'paymentVerified')->andReturnTrue();
    $platform->shouldReceive('webhookSecret')->andReturn('whsec_test');
    $billing = app()->makeWith(MakerPlusBilling::class, ['platform' => $platform]);
    expect($billing->acceptingNewShops())->toBeTrue();
    $this->travel(31)->minutes();
    expect($billing->acceptingNewShops())->toBeFalse();
});

function mmProtectedSale($context, array $payment): Order
{
    $id = $payment['id'];
    $context->provider->payment = $payment;
    $maker = Maker::create(['name' => 'Mugs', 'slug' => 'mugs', 'city' => 'Easley', 'story' => 'Mugs', 'status' => 'approved']);
    $checkout = Checkout::create(['provider' => 'stripe', 'uuid' => $payment['metadata']['marketplace_checkout'],
        'session_hash' => hash('sha256', 'cash'), 'group_key' => 'shipping', 'status' => 'paid',
        'expires_at' => now(), 'paid_at' => now()->subDays(15), 'provider_payment_ref' => $id, 'provider_session_ref' => $id,
        'provider_cart' => ['payment_intent_id' => $id, 'charge_id' => $payment['latest_charge']['id'],
            'tax_record' => ['id' => 'tax_fixture', 'total' => 19000, 'tax' => 0]],
        'snapshot' => ['manual_card' => true, 'nonce' => $payment['metadata']['marketplace_nonce'],
            'merchant' => ['stripe_platform' => true, 'store_id' => $context->store->id, 'tenant_id' => $context->store->tenant_id,
                'account_id' => $context->source, 'livemode' => false, 'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()]]]);
    $order = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => $id,
        'number' => 'MM-1', 'customer' => [], 'email_hash' => hash('sha256', 'buyer@example.test'), 'group_key' => 'shipping',
        'merchandise_cents' => 19000, 'total_cents' => 19000, 'currency' => 'USD', 'status' => 'paid', 'test_mode' => true,
        'shipping_allocated_at' => now()]);
    $line = OrderLine::create(['order_id' => $order->id, 'maker_id' => $maker->id, 'listing_id' => 1, 'provider_line_gid' => 'li_mugs',
        'title' => 'Mug', 'quantity' => 1, 'unit_price_cents' => 19000, 'maker_unit_cents' => 16505, 'rate_id' => 1,
        'fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
    LedgerEntry::create(['source_key' => 'sale:'.$line->id, 'maker_id' => $maker->id, 'order_line_id' => $line->id,
        'kind' => 'merchandise', 'amount_cents' => 16505, 'eligible_at' => now()]);

    return $order;
}

function mmTestPayment($context): array
{
    return ['id' => 'pi_card', 'object' => 'payment_intent', 'status' => 'succeeded', 'livemode' => false,
        'amount' => 20000, 'amount_received' => 19000, 'currency' => 'usd',
        'metadata' => ['marketplace_checkout' => (string) Str::uuid(), 'marketplace_nonce' => (string) Str::uuid(),
            'marketplace_store' => (string) $context->store->id],
        'latest_charge' => ['id' => 'ch_card', 'object' => 'charge', 'payment_intent' => 'pi_card', 'livemode' => false,
            'currency' => 'usd', 'amount_captured' => 19000, 'amount_refunded' => 0, 'paid' => true, 'captured' => true,
            'disputed' => false, 'balance_transaction' => ['id' => 'txn_card', 'object' => 'balance_transaction',
                'type' => 'charge', 'currency' => 'usd', 'source' => 'ch_card', 'status' => 'available',
                'amount' => 19000, 'net' => 18419, 'fee' => 581]]];
}

it('reconciles fees with read-only Stripe access and locks the funded release to the checked ledger', function () {
    $order = mmProtectedSale($this, mmTestPayment($this));
    expect($this->control->status()['state'])->toBe('stale');
    Http::assertNothingSent();
    $this->artisan('marketplace:check-funds')->assertSuccessful();
    expect($order->fresh()->processing_cost_cents)->toBe(581);
    expect($this->control->status())->toMatchArray(['state' => 'protected', 'reserve_cents' => 50000,
        'available_cents' => 16505, 'shortfall_cents' => 0, 'stripe_fees_cents' => 581]);
    $this->control->assertSale('stripe');
    $proof = $this->control->beforeTransfer('acct_maker', 16505, ['available_cents' => 16505], [$order->id]);
    $this->control->assertUnchanged($proof);
    $row = Operation::where('kind', 'mm_funds_check')->sole();
    expect($row->getRawOriginal('result'))->not->toContain('available_cents')
        ->and(json_encode($row->result))->not->toContain('pi_card', 'ch_card', 'sk_test')
        ->and(app(MarketplaceAccounting::class)->report()['totals']['platform_cents'])->toBe(2495);
    LedgerEntry::first()->update(['amount_cents' => 16506]);
    expect(fn () => $this->control->assertUnchanged($proof))->toThrow(HttpException::class)
        ->and($this->control->status()['state'])->toBe('stale')
        ->and($this->control->refresh()['state'])->toBe('review');
});

it('never spends the refund reserve on a maker or covers a missing reserve with sales', function (int $available, int $refunds, int $gap) {
    mmProtectedSale($this, mmTestPayment($this));
    $this->provider->balance['available'][0]['amount'] = $available;
    $this->provider->balance['refund_and_dispute_prefunding'] = [
        'available' => [['currency' => 'usd', 'amount' => $refunds]], 'pending' => [['currency' => 'usd', 'amount' => 50000]]];
    expect($this->control->refresh())->toMatchArray(['state' => 'review', 'shortfall_cents' => $gap])
        ->and(fn () => $this->control->assertSale('stripe'))->toThrow(HttpException::class);
})->with([[16504, 99999, 1], [100000, 0, 50000], [-697, 50000, 17202], [16504, 49999, 2]]);

it('keeps launch and new sales blocked until the pending refund deposit settles', function () {
    $this->provider->balance['refund_and_dispute_prefunding'] = [
        'available' => [['currency' => 'usd', 'amount' => 0]],
        'pending' => [['currency' => 'usd', 'amount' => 50000]],
    ];
    expect($this->control->refresh())->toMatchArray([
        'state' => 'review', 'waiting_for_reserve' => true, 'reserve_cents' => 0,
        'refund_pending_cents' => 50000, 'refund_target_cents' => 50000, 'shortfall_cents' => 50000,
    ])->and(fn () => $this->control->assertSale('stripe'))->toThrow(HttpException::class);

    $pending = app(MarketplaceNativeCheckout::class)->blockers(beforeLaunch: true);
    expect($pending)->toContain(MarketplaceNativeCheckout::RESERVE_UNVERIFIED);
    $this->provider->balance['refund_and_dispute_prefunding'] = [
        'available' => [['currency' => 'usd', 'amount' => 50000]], 'pending' => [],
    ];
    expect($this->control->refresh())->toMatchArray([
        'state' => 'protected', 'waiting_for_reserve' => false, 'reserve_cents' => 50000, 'shortfall_cents' => 0,
    ])->and(app(MarketplaceNativeCheckout::class)->blockers(beforeLaunch: true))
        ->toBe(array_values(array_diff($pending, [MarketplaceNativeCheckout::RESERVE_UNVERIFIED])));
    expect(app(MarketplaceAccess::class)->settings()->checkout_enabled)->toBeFalse();
});

it('rejects a changed or missing binding and blocks a live bypass even if checkout falls back to direct', function () {
    foreach (['marketplace.treasury.operating_account_id', 'services.stripe.account_id'] as $field) {
        $old = config($field);
        config([$field => $this->source]);
        expect($this->control->refresh()['state'])->toBe('setup');
        config([$field => $old]);
    }
    config(['marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.enabled' => false,
        'marketplace.treasury.account_id' => null]);
    expect($this->control->required())->toBeTrue()
        ->and(app(MarketplaceNativeCheckout::class)->blockers())->toContain('Verify the dedicated marketplace funds account and card checkout.')
        ->and(fn () => $this->control->assertSale('stripe'))->toThrow(HttpException::class);
    Http::assertNothingSent();
});

it('refuses the wrong business, mode, currency, order, transaction, refund or dispute', function ($key, $bad) {
    mmProtectedSale($this, mmTestPayment($this));
    expect($this->control->refresh()['state'])->toBe('protected');
    data_set($this->provider, $key, $bad);
    expect($this->control->refresh()['state'])->toBe('review')
        ->and($this->control->status()['state'])->toBe('review')
        ->and(fn () => $this->control->beforeTransfer('acct_maker', 16505, ['available_cents' => 16505], [1]))->toThrow(HttpException::class);
})->with([
    ['account.id', 'acct_operating'], ['account.country', 'CA'], ['balance.livemode', true],
    ['balance.available.0.currency', 'cad'], ['balance.available.1', ['currency' => 'usd', 'amount' => 9]],
    ['balance.available.0.amount', '16505'], ['settings.payouts.schedule.interval', 'daily'],
    ['settings.payouts.status', 'disabled'], ['payment.metadata.marketplace_checkout', 'other'],
    ['payment.metadata.marketplace_store', '999'], ['payment.metadata.marketplace_nonce', 'other'],
    ['payment.amount_received', 20000], ['payment.livemode', true], ['payment.latest_charge.amount_refunded', 1],
    ['payment.latest_charge.disputed', true], ['payment.latest_charge.balance_transaction.source', 'ch_other'],
    ['payment.latest_charge.balance_transaction.fee', 0], ['payment.latest_charge.balance_transaction.status', 'unknown'],
]);

it('counts pending cash toward only its own liability and never releases it to the bank', function () {
    $order = mmProtectedSale($this, mmTestPayment($this));
    $this->provider->payment['latest_charge']['balance_transaction']['status'] = 'pending';
    $this->provider->balance['pending'] = [['currency' => 'usd', 'amount' => 18419]];
    $this->provider->balance['available'][0]['amount'] = 0;
    expect($this->control->refresh())->toMatchArray(['state' => 'protected', 'pending_cents' => 16505])
        ->and(fn () => $this->control->beforeTransfer('acct_maker', 16505, ['available_cents' => 16505], [$order->id]))->toThrow(HttpException::class);
    $this->provider->balance['pending'][0]['amount'] = 0;
    expect(fn () => $this->control->assertSale('stripe'))->toThrow(HttpException::class);
});

it('expires evidence and rejects concurrent checks, other accounts and unsupported routes', function () {
    expect($this->control->refresh()['state'])->toBe('protected');
    $lock = Cache::lock('mm:funds:'.Operation::where('kind', 'mm_funds_check')->sole()->uuid, 300);
    $lock->get();
    expect($this->control->refresh()['state'])->toBe('stale');
    $lock->release();
    $this->travel(31)->minutes();
    expect($this->control->status()['state'])->toBe('stale')
        ->and(fn () => $this->control->beforeTransfer('acct_operating', 1, [], []))->toThrow(HttpException::class)
        ->and(fn () => $this->control->beforeTransfer('acct_saas', 1, [], []))->toThrow(HttpException::class)
        ->and(fn () => $this->control->assertSale('paypal'))->toThrow(HttpException::class);
    config(['marketplace.treasury.account_id' => 'acct_other']);
    expect($this->control->status()['state'])->toBe('setup');
});
