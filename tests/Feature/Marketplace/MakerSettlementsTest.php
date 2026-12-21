<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Statement;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\User;
use App\Services\ManagedWebsite\WebsiteStripeService;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCardDisputes;
use App\Services\Marketplace\MarketplaceMakerSettlements;
use App\Services\Marketplace\MarketplaceOrders;
use App\Services\Marketplace\MarketplacePilotParticipants;
use App\Services\Marketplace\MarketplaceStripePlatform;
use App\Services\Marketplace\MarketplaceSupplierTransfers;
use App\Services\Marketplace\MarketplaceTransferFunds;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    // Create the fulfilled sale before any of the fixed December payout windows.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-17 13:00 UTC'));
    Http::preventStrayRequests();
    config([
        'marketplace.enabled' => true, 'marketplace.host' => 'makers.test', 'marketplace.checkout_provider' => 'everbranch',
        'services.stripe.account_id' => 'acct_saas', 'services.stripe.secret' => 'sk_test_saas',
        'marketplace.stripe_platform' => [
            'enabled' => true, 'account_id' => 'acct_market', 'secret' => 'sk_test_market',
            'webhook_secret' => 'whsec_market', 'automatic_payouts' => true, 'live' => false, 'initial_hold_days' => 14,
        ],
    ]);
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    $store = Store::create(['tenant_id' => $tenant->id, 'name' => 'Market', 'host' => 'makers.test', 'verified_at' => now()]);
    TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_market',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true,
        'metadata' => ['routing_mode' => 'direct']]);
    app(MarketplaceAccess::class)->settings();
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Mugs', 'slug' => 'mugs', 'city' => 'Easley', 'story' => 'Mugs', 'status' => 'approved']);
    $makerId = $this->maker->id;
    Membership::create(['maker_id' => $makerId, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $metadata = ['marketplace_maker_id' => (string) $makerId, 'marketplace_platform_id' => 'acct_market', 'marketplace_mode' => 'test'];
    Operation::create(['kind' => 'mm_maker_recipient', 'subject_id' => $makerId, 'status' => 'ready',
        'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:recipient:test:acct_market:{$makerId}")->toString(),
        'payload' => ['owner_id' => $owner->id, 'request' => ['metadata' => $metadata]], 'result' => ['account' => 'acct_mugs']]);

    $this->checkout = Checkout::create(['provider' => 'stripe', 'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', 'sandbox'),
        'group_key' => 'shipping', 'status' => 'paid', 'expires_at' => now(), 'paid_at' => now()->subDays(15),
        'provider_payment_ref' => 'pi_mugs', 'provider_cart' => ['payment_intent_id' => 'pi_mugs'],
        'snapshot' => ['merchant' => ['stripe_platform' => true, 'store_id' => $store->id, 'tenant_id' => $tenant->id,
            'account_id' => 'acct_market', 'livemode' => false, 'api_version' => WebsiteStripeService::API_VERSION,
            'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()]]]);
    $this->order = Order::create(['checkout_id' => $this->checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'cs_test_mugs',
        'number' => 'MM-1', 'customer' => [], 'email_hash' => hash('sha256', 'buyer@example.test'), 'group_key' => 'shipping',
        'merchandise_cents' => 5000, 'total_cents' => 5000, 'currency' => 'USD', 'status' => 'paid', 'test_mode' => true,
        'shipping_allocated_at' => now()]);
    $this->line = OrderLine::create(['order_id' => $this->order->id, 'maker_id' => $makerId, 'listing_id' => 1, 'provider_line_gid' => 'li_mugs',
        'title' => 'Mug', 'quantity' => 1, 'unit_price_cents' => 5000, 'maker_unit_cents' => 4325, 'rate_id' => 1,
        'fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
    $this->entry = LedgerEntry::create(['source_key' => 'sale:'.$this->line->id, 'maker_id' => $makerId,
        'order_line_id' => $this->line->id, 'kind' => 'merchandise', 'amount_cents' => 4325]);
    app(MarketplaceOrders::class)->releaseEarnings($this->order);

    $this->additionalSale = function (int $age = 1) {
        $checkout = $this->checkout->replicate();
        $checkout->forceFill(['uuid' => (string) Str::uuid(), 'paid_at' => now()->subDays($age),
            'provider_payment_ref' => 'pi_vase', 'provider_cart' => ['payment_intent_id' => 'pi_vase']])->save();
        $order = $this->order->replicate();
        $order->forceFill(['checkout_id' => $checkout->id, 'provider_order_gid' => 'cs_test_vase', 'number' => 'MM-2'])->save();
        $line = $this->line->replicate();
        $line->forceFill(['order_id' => $order->id, 'provider_line_gid' => 'li_vase'])->save();

        return LedgerEntry::create(['maker_id' => $line->maker_id, 'source_key' => 'sale:'.$line->id, 'kind' => 'merchandise',
            'order_line_id' => $line->id, 'amount_cents' => 4325, 'eligible_at' => now()]);
    };

    $this->provider = (object) ['sent' => 0, 'available' => 6000, 'lost' => false, 'recipient' => $metadata,
        'payout' => ['id' => 'po_batch', 'object' => 'payout', 'currency' => 'usd', 'livemode' => false,
            'type' => 'bank_account', 'automatic' => true, 'reconciliation_status' => 'completed', 'status' => 'paid'],
        'payoutSource' => 'py_mugs', 'disputes' => [], 'refunds' => []];
    $provider = $this->provider;
    Http::fake(function ($request) use ($provider) {
        expect($request->header('Authorization'))->toBe(['Bearer sk_test_market']);
        $path = parse_url($request->url(), PHP_URL_PATH);
        if (str_starts_with($path, '/v1/payouts') || $path === '/v1/balance_transactions') {
            expect($request->header('Stripe-Account'))->toBe(['acct_mugs']);
        } else {
            expect($request->hasHeader('Stripe-Account'))->toBeFalse();
        }
        if ($path === '/v1/transfers' && $request->method() === 'POST') {
            expect($request->hasHeader('Idempotency-Key'))->toBeTrue();
            $provider->sent++;
            if (isset($provider->reject)) {
                $provider->group = $request['transfer_group'];

                return Http::response(['error' => ['type' => 'invalid_request_error', 'code' => $provider->reject,
                    'message' => 'Untrusted response text']], $provider->errorStatus ?? 400);
            }
            $provider->transfer = ['id' => 'tr_mugs'.$provider->sent, 'destination_payment' => $provider->destinationPayment ?? 'py_mugs', 'created' => now()->timestamp,
                'livemode' => false, 'amount' => (int) $request['amount'], 'destination' => $request['destination'],
                'amount_reversed' => 0, 'reversed' => false, 'transfer_group' => $request['transfer_group'], 'currency' => 'usd'];

            return $provider->lost ? Http::response([], 503) : Http::response($provider->transfer);
        }
        expect($request->method())->toBe('GET');
        if ($path === '/v1/balance' && isset($provider->afterPreflight)) {
            ($provider->afterPreflight)();
        }
        if ($path === '/v1/balance' && isset($provider->platformSchedule)) {
            return Http::response(['object' => 'balance', 'livemode' => false,
                'available' => [['amount' => $provider->available, 'currency' => 'usd']]]);
        }
        if (in_array($path, ['/v1/disputes', '/v1/refunds'], true)) {
            expect($request['payment_intent'])->toBeIn(['pi_mugs', 'pi_vase']);
        }

        return Http::response(match ($path) {
            '/v1/account' => ['id' => 'acct_market', 'country' => 'US'],
            '/v1/balance_settings' => ['object' => 'balance_settings', 'payouts' => ['status' => 'enabled',
                'schedule' => ['interval' => $provider->platformSchedule]]],
            '/v1/payment_intents/pi_mugs' => $provider->verifiedPayment,
            '/v1/accounts/acct_mugs' => ['id' => 'acct_mugs', 'object' => 'account', 'country' => 'US', 'type' => 'express',
                'settings' => ['payouts' => ['schedule' => ['interval' => 'daily']]], 'capabilities' => ['transfers' => 'active'],
                'details_submitted' => true, 'payouts_enabled' => true, 'metadata' => $provider->recipient],
            '/v1/disputes' => ['has_more' => false, 'data' => $provider->disputes],
            '/v1/refunds' => ['has_more' => false, 'data' => $provider->refunds],
            '/v1/balance' => ['livemode' => $provider->balanceLive ?? false, 'available' => [['amount' => $provider->available, 'currency' => 'usd']],
                ...($provider->extraBalances ?? [])],
            '/v1/transfers' => ['has_more' => false, 'data' => isset($provider->transfer) ? [$provider->transfer] : []],
            '/v1/payouts' => isset($provider->payoutPage) ? ($provider->payoutPage)($request) : ['has_more' => false, 'data' => $provider->payouts ?? [$provider->payout]],
            '/v1/payouts/'.$provider->payout['id'] => $provider->payout,
            '/v1/payouts/po_batch' => $provider->earlierBatch,
            '/v1/balance_transactions' => ['has_more' => false, 'data' => [['amount' => $provider->payoutAmount ?? 4325,
                'currency' => 'usd', 'source' => $provider->payoutSource]]],
        });
    });
});

it('keeps live automatic transfers closed without an exact approved maker list', function () {
    $key = 'marketplace.stripe_platform.pilot_payout_maker_ids';
    foreach ([null, '', true, 1, '1,*', '1,', '1,08', '1:2', '1,-2', '1,0', '1,1.5', '1,9999999999999999999999999'] as $value) {
        config([$key => $value]);
        expect(MarketplacePilotParticipants::permitsPayout(null, true))->toBeFalse()
            ->and(MarketplacePilotParticipants::permitsPayout(1, true))->toBeFalse();
    }
    config([$key => '11, 21']);
    expect(MarketplacePilotParticipants::permitsPayout(1, true))->toBeFalse()
        ->and(MarketplacePilotParticipants::permitsPayout(11, true))->toBeTrue()
        ->and(MarketplacePilotParticipants::permitsPayout(21, true))->toBeTrue();
});

it('scopes new weekly transfers independently from buyer access and already sent deposits', function () {
    $maker = $this->maker->id;
    $key = 'marketplace.stripe_platform.pilot_payout_maker_ids';
    config([$key => (string) ($maker + 1), 'marketplace.stripe_platform.pilot_maker_listings' => $maker.':2']);
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    expect(app(MarketplaceMakerSettlements::class)->settle($maker))->toBeNull()
        ->and(Statement::count())->toBe(0)->and($this->provider->sent)->toBe(0);
    Http::assertNothingSent();

    config([$key => (string) $maker, 'marketplace.stripe_platform.pilot_maker_listings' => '']);
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    $statement = Statement::sole();
    expect($this->provider->sent)->toBe(1)->and($statement->status)->toBe('transferred');
    config([$key => '']);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($statement->fresh()->status)->toBe('paid')->and($this->provider->sent)->toBe(1);
});

it('rechecks maker approval inside the settlement lock before claiming any balance', function () {
    $key = 'marketplace.stripe_platform.pilot_payout_maker_ids';
    config([$key => (string) $this->maker->id]);
    $this->provider->afterPreflight = fn () => config([$key => '']);
    $this->artisan('marketplace:settle-makers')->assertFailed();
    expect(Statement::count())->toBe(0)
        ->and(Operation::where('kind', MarketplaceMakerSettlements::KIND)->count())->toBe(0)
        ->and(LedgerEntry::whereNotNull('statement_id')->count())->toBe(0)
        ->and($this->provider->sent)->toBe(0);
});

it('transfers once after fulfillment and verifies the actual bank batch before showing a deposit', function () {
    expect(app(MarketplaceOrders::class)->unassignedEarnings($this->maker->id)['eligible'])->toBe(0)
        ->and(app(MarketplaceOrders::class)->unassignedEarnings($this->maker->id, true)['eligible'])->toBe(4325);
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    $statement = Statement::sole();
    expect($this->provider->sent)->toBe(1)->and($this->provider->transfer['amount'])->toBe(4325)
        ->and($this->provider->transfer['destination'])->toBe('acct_mugs')
        ->and($statement->paid_at)->toBeNull()->and(MarketplaceSupplierTransfers::depositStatus($statement))->toBe('processing');

    $this->provider->payoutSource = 'py_unrelated';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($statement->fresh()->paid_at)->toBeNull();
    $this->provider->payoutSource = 'py_mugs';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect(MarketplaceSupplierTransfers::depositStatus($statement->fresh()))->toBe('deposited');

    $this->provider->payout['status'] = 'failed';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    expect(MarketplaceSupplierTransfers::depositStatus($statement->fresh()))->toBe('failed')
        ->and($statement->fresh()->paid_at)->toBeNull()->and($this->provider->sent)->toBe(1);
});

it('blocks an automatic sweep, then releases one protected sale once and reconciles the maker deposit', function () {
    config(['marketplace.treasury.account_id' => 'acct_market', 'marketplace.treasury.operating_account_id' => 'acct_operating']);
    $this->checkout->update(['snapshot' => [...$this->checkout->snapshot, 'nonce' => 'sale']]);
    $this->provider->platformSchedule = 'daily';
    $this->provider->verifiedPayment = ['id' => 'pi_mugs', 'object' => 'payment_intent', 'livemode' => false, 'currency' => 'usd',
        'amount_received' => 5000, 'status' => 'succeeded', 'metadata' => ['marketplace_checkout' => $this->checkout->uuid,
            'marketplace_store' => (string) $this->checkout->snapshot['merchant']['store_id'], 'marketplace_nonce' => 'sale'],
        'latest_charge' => ['id' => 'ch_mugs', 'object' => 'charge', 'payment_intent' => 'pi_mugs', 'currency' => 'usd',
            'livemode' => false, 'amount_captured' => 5000, 'captured' => true, 'paid' => true, 'amount_refunded' => 0,
            'disputed' => false, 'balance_transaction' => ['id' => 'txn_mugs', 'object' => 'balance_transaction', 'type' => 'charge',
                'currency' => 'usd', 'source' => 'ch_mugs', 'amount' => 5000, 'fee' => 175, 'net' => 4825, 'status' => 'available']]];
    $service = app(MarketplaceMakerSettlements::class);
    $cash = app(\App\Services\Marketplace\MarketplaceCashControl::class);
    expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class)
        ->and($this->provider->sent)->toBe(0)->and(Statement::count())->toBe(0)
        ->and($cash->status()['state'])->toBe('review');
    $this->provider->platformSchedule = 'manual';
    $statement = $service->settle($this->maker->id);
    expect($statement->status)->toBe('transferred')->and($statement->amount_cents)->toBe(4325)
        ->and($service->settle($this->maker->id))->toBeNull()
        ->and($cash->refresh()['state'])->toBe('protected');
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($this->provider->sent)->toBe(1)->and($cash->refresh()['state'])->toBe('protected')
        ->and(app(\App\Services\Marketplace\MarketplaceAccounting::class)->report()['totals'])
        ->toMatchArray(['eligible_cents' => 0, 'deposited_cents' => 4325, 'protected_cents' => 0, 'platform_cents' => 675]);
});

it('requires fresh attribution when an in-transit payout becomes paid', function (string $change) {
    $service = app(MarketplaceMakerSettlements::class);
    $statement = $service->settle($this->maker->id);
    $this->provider->payout['status'] = 'in_transit';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $claim = Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole();
    expect($claim->result['payout_id'])->toBe('po_batch')->and($statement->fresh()->paid_at)->toBeNull();

    $paid = [...$this->provider->payout, 'status' => 'paid'];
    $this->provider->payout = $paid;
    match ($change) {
        'other payment' => $this->provider->payoutSource = 'py_other',
        'wrong amount' => $this->provider->payoutAmount = 4324,
        'ambiguous' => $this->provider->payouts = [$paid, [...$paid, 'id' => 'po_second']],
        'incomplete' => $this->provider->payout['reconciliation_status'] = 'in_progress',
        'reversal' => $this->provider->payout['original_payout'] = 'po_previous',
    };
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    expect($statement->fresh()->status)->toBe('transferred')
        ->and($service->balance($this->maker->id, true))->toMatchArray(['initial_hold' => true, 'paused' => true]);

    unset($this->provider->payoutAmount, $this->provider->payouts);
    $this->provider->payoutSource = 'py_mugs';
    $this->provider->payout = $paid;
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($statement->fresh()->status)->toBe('paid')->and($this->provider->sent)->toBe(1)
        ->and(Audit::where('action', 'statement.payout_deposited')->count())->toBe(1);
})->with(['other payment', 'wrong amount', 'ambiguous', 'incomplete', 'reversal']);

it('leaves the first deposit unconfirmed when two automatic batches both claim the transfer', function () {
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    $this->provider->payouts = [$this->provider->payout, [...$this->provider->payout, 'id' => 'po_conflicting']];

    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    expect(Statement::sole()->status)->toBe('transferred')
        ->and(Statement::sole()->paid_at)->toBeNull()
        ->and(Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole()->result)->not->toHaveKey('payout_id');

    unset($this->provider->payouts);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect(Statement::sole()->status)->toBe('paid')->and($this->provider->sent)->toBe(1);
});

it('reconciles a replacement bank deposit to the original transfer and monitors it for late returns', function () {
    $service = app(MarketplaceMakerSettlements::class);
    $first = $service->settle($this->maker->id);
    $this->provider->payout['status'] = 'failed';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    $this->travel(16)->days();
    ($this->additionalSale)();
    expect($service->settle($this->maker->id))->toBeNull();
    $this->provider->payout = [...$this->provider->payout, 'id' => 'po_replacement', 'status' => 'paid', 'created' => now()->timestamp];
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $operation = Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole();
    expect($first->refresh()->status)->toBe('paid')->and($first->paid_at)->not->toBeNull()
        ->and($first->bank_reference)->toBe('tr_mugs1')->and($operation->status)->toBe('deposited')
        ->and($operation->result)->toMatchArray(['transfer_id' => 'tr_mugs1', 'destination_payment' => 'py_mugs',
            'payout_id' => 'po_replacement', 'failed_payout_ids' => ['po_batch']])
        ->and($service->balance($this->maker->id, true))->toMatchArray(['initial_hold' => false, 'eligible' => 4325])
        ->and(Audit::where('action', 'statement.payout_deposited')->count())->toBe(1);

    $this->travel(7)->days();
    $this->provider->payout['reversed_by'] = 'po_return';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    unset($this->provider->payout['reversed_by']);
    $this->provider->payout['id'] = 'po_batch';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    expect($first->refresh()->status)->toBe('payout_failed')->and($first->paid_at)->toBeNull()
        ->and($service->settle($this->maker->id))->toBeNull()->and($this->provider->sent)->toBe(1);
});

it('keeps failed payouts on hold without unique matching replacement evidence', function (string $change) {
    $service = app(MarketplaceMakerSettlements::class);
    $first = $service->settle($this->maker->id);
    $this->provider->payout['status'] = 'failed';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    $payout = [...$this->provider->payout, 'id' => 'po_replacement', 'status' => 'paid', 'created' => now()->timestamp];
    match ($change) {
        'recipient' => Operation::where('kind', 'mm_maker_recipient')->sole()->update(['result' => ['account' => 'acct_other']]),
        'source' => $this->provider->payoutSource = 'py_other',
        'amount' => $this->provider->payoutAmount = 4324,
        'original' => $payout['id'] = 'po_batch',
        'older' => $payout['created'] = now()->subDay()->timestamp,
        'multiple' => $this->provider->payouts = [$payout, [...$payout, 'id' => 'po_another']],
        'currency' => $payout['currency'] = 'eur',
        'manual' => $payout['automatic'] = false,
        'mode' => $payout['livemode'] = true,
        'card' => $payout['type'] = 'card',
        'pending' => $payout['status'] = 'pending',
        'reversed' => $payout['reversed_by'] = 'po_return',
        'incomplete' => $payout['reconciliation_status'] = 'in_progress',
    };
    $this->provider->payout = $payout;
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    expect($first->refresh()->status)->toBe('payout_failed')->and($first->paid_at)->toBeNull()
        ->and($service->settle($this->maker->id))->toBeNull()->and($this->provider->sent)->toBe(1)
        ->and(Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole()->result['payout_id'])->toBe('po_batch');
})->with(['recipient', 'source', 'amount', 'original', 'older', 'multiple', 'currency', 'manual', 'mode', 'card', 'pending', 'reversed', 'incomplete']);

it('recovers a lost transfer using only a lookup after automated sends are paused', function () {
    $this->provider->lost = true;
    $this->artisan('marketplace:settle-makers')->assertFailed();
    $statement = Statement::sole();
    expect(MarketplaceSupplierTransfers::depositStatus($statement))->toBe('pending');
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    config(['marketplace.stripe_platform.automatic_payouts' => false]);
    $this->provider->transfer['destination'] = 'acct_wrong';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    expect($statement->fresh()->paid_at)->toBeNull();
    $this->provider->transfer['destination'] = 'acct_mugs';
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($statement->fresh()->status)->toBe('paid')->and($this->provider->sent)->toBe(1);
});

it('does not book a successful transfer against a changed reservation', function (string $change) {
    $this->provider->lost = true;
    $this->artisan('marketplace:settle-makers')->assertFailed();
    $sent = Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole();
    $payload = $sent->payload;
    match ($change) {
        'recipient' => $payload['request']['destination'] = 'acct_other',
        'source' => $payload['source'] = 'acct_other',
        'mode' => $payload['live'] = true,
    };
    $sent->fresh()->update(['payload' => $payload]);
    expect(fn () => app(\App\Services\Marketplace\MarketplacePayoutReconciliation::class)->recordTransfer($sent, $this->provider->transfer))
        ->toThrow(HttpException::class)
        ->and(Statement::sole()->status)->toBe('sending')->and($this->provider->sent)->toBe(1)
        ->and(Audit::where('action', 'statement.automatic_transfer_confirmed')->count())->toBe(0);
})->with(['recipient', 'source', 'mode']);

it('never falls back to the platform bank payouts when a maker destination is missing', function () {
    $statement = app(MarketplaceMakerSettlements::class)->settle($this->maker->id);
    $claim = Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole();
    $payload = $claim->payload;
    $payload['request']['destination'] = null;
    $claim->update(['payload' => $payload]);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/v1/payouts'));
    expect($statement->fresh()->status)->toBe('transferred')->and($statement->fresh()->paid_at)->toBeNull();
});

it('requires unique bank attribution across every provider page', function (bool $ambiguous) {
    $service = app(MarketplaceMakerSettlements::class);
    $statement = $service->settle($this->maker->id);
    $payout = $this->provider->payout;
    $pages = [];
    $this->provider->payoutPage = function ($request) use ($ambiguous, $payout, &$pages) {
        $cursor = $request['starting_after'] ?? null;
        $pages[] = $cursor;
        expect((int) $request['limit'])->toBe(100)->and($request['created']['gte'])->not->toBeNull();

        return $cursor === null
            ? ['has_more' => true, 'data' => [[...$payout, 'id' => 'po_first', 'automatic' => $ambiguous]]]
            : ['has_more' => false, 'data' => [[...$payout, 'id' => 'po_second']]];
    };
    if ($ambiguous) {
        $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    } else {
        $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    }
    expect($pages)->toBe([null, 'po_first'])->and($this->provider->sent)->toBe(1);
    expect($statement->refresh()->status)->toBe($ambiguous ? 'transferred' : 'paid');
    $result = Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole()->result;
    $ambiguous ? expect($result)->not->toHaveKey('payout_id') : expect($result['payout_id'])->toBe('po_second');
})->with([false, true]);

it('keeps a transfer in review when a nonfinal bank page has no continuation cursor', function () {
    $statement = app(MarketplaceMakerSettlements::class)->settle($this->maker->id);
    $this->provider->payoutPage = fn () => ['has_more' => true, 'data' => []];

    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    expect($statement->refresh()->status)->toBe('transferred')->and($statement->paid_at)->toBeNull()
        ->and(Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole()->result)->not->toHaveKey('payout_id')
        ->and($this->provider->sent)->toBe(1);
});

it('keeps the first hold, then waits for day three even after the first deposit clears', function () {
    config(['marketplace.stripe_platform.business_day_payouts' => true]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-22 13:00 UTC'));
    $this->entry->update(['eligible_at' => now()]);
    $this->checkout->update(['paid_at' => now()->subDays(14)]);
    $maker = $this->maker->id;
    $service = app(MarketplaceMakerSettlements::class);
    $recent = ($this->additionalSale)(0);
    $first = $service->settle($maker);
    expect($first->amount_cents)->toBe(4325)
        ->and($recent->fresh()->statement_id)->toBeNull();
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $balance = $service->balance($maker, true);
    expect($balance)->toMatchArray(['initial_hold' => false, 'eligible' => 0, 'pending' => 4325])
        ->and($balance['hold_until']->toDateString())->toBe('2026-12-28');
    foreach (['23', '24', '25', '26', '27'] as $date) {
        $this->travelTo(\Illuminate\Support\Carbon::parse("2026-12-{$date} 13:00 UTC"));
        expect($service->settle($maker))->toBeNull();
    }
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-28 13:00 UTC'));
    $second = $service->settle($maker);
    expect($second->amount_cents)->toBe(4325)
        ->and($recent->fresh()->statement_id)->toBe($second->id)
        ->and($service->settle($maker))->toBeNull()
        ->and($this->provider->sent)->toBe(2);
});

it('pays on consecutive business days without repeating a maker claim on the same Eastern date', function () {
    config(['marketplace.stripe_platform.business_day_payouts' => true]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-21 13:00 UTC'));
    $this->checkout->update(['paid_at' => now()->subDays(15)]);
    $this->entry->update(['eligible_at' => now()]);
    $service = app(MarketplaceMakerSettlements::class);
    $maker = $this->maker->id;
    $first = $service->settle($maker);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $next = ($this->additionalSale)(7);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-22 02:00 UTC'));
    expect($first->refresh()->status)->toBe('paid')->and($service->settle($maker))->toBeNull()
        ->and($service->balance($maker, true)['claimed_today'])->toBeTrue()
        ->and($next->fresh()->statement_id)->toBeNull();
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-22 13:00 UTC'));
    expect($service->settle($maker)->amount_cents)->toBe(4325)->and($this->provider->sent)->toBe(2);
});

it('does not release a recent sale through manual approval after an earlier deposit', function () {
    config(['marketplace.stripe_platform.business_day_payouts' => true]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-21 13:00 UTC'));
    $this->checkout->update(['paid_at' => now()->subDays(15)]);
    $this->entry->update(['eligible_at' => now()]);
    $service = app(MarketplaceMakerSettlements::class);
    $service->settle($this->maker->id);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect(Statement::sole()->status)->toBe('paid');
    $later = ($this->additionalSale)(0);
    $statement = Statement::create(['uuid' => (string) Str::uuid(), 'maker_id' => $this->maker->id,
        'status' => 'approved', 'amount_cents' => $later->amount_cents]);
    $later->update(['statement_id' => $statement->id]);
    $this->travel(2)->days();
    expect(fn () => $service->assertManualEligible($statement))->toThrow(HttpException::class);
    $this->travel(1)->day();
    $service->assertManualEligible($statement);
    expect($this->provider->sent)->toBe(1);
});

it('defers a qualified sale on a bank holiday and still requires fulfillment', function () {
    config(['marketplace.stripe_platform.business_day_payouts' => true]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-25 13:00 UTC'));
    $this->checkout->update(['paid_at' => now()->subDays(16)]);
    $this->entry->update(['eligible_at' => now()]);
    $service = app(MarketplaceMakerSettlements::class);
    expect($service->settle($this->maker->id))->toBeNull();
    Http::assertNothingSent();
    $this->travel(3)->days();
    $this->line->update(['fulfilled_at' => null]);
    expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class)
        ->and($this->provider->sent)->toBe(0);
    $this->line->update(['fulfilled_at' => now()]);
    expect($service->settle($this->maker->id)->amount_cents)->toBe(4325);
});

it('keeps the weekly claim in New York time across UTC midnight', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-20 23:45:00', 'UTC'));
    $this->checkout->update(['paid_at' => now()->subDays(15)]);
    $service = app(MarketplaceMakerSettlements::class);
    $first = $service->settle($this->maker->id);
    expect($first)->not->toBeNull();
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($first->refresh()->status)->toBe('paid');
    $recent = ($this->additionalSale)(0);
    $this->travel(30)->minutes();

    expect(now('UTC')->format('N'))->toBe('1')->and(now('America/New_York')->format('N'))->toBe('7')
        ->and($service->settle($this->maker->id))->toBeNull()->and($recent->fresh()->statement_id)->toBeNull();
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-21 05:00:00', 'UTC'));
    expect(now('America/New_York')->format('o-W'))->toBe('2026-52');
    expect($service->balance($this->maker->id, true))->toMatchArray(['eligible' => 4325, 'initial_hold' => false, 'paused' => false]);
    $second = $service->settle($this->maker->id);
    expect($second->id)->not->toBe($first->id)->and($second->amount_cents)->toBe(4325)
        ->and($recent->fresh()->statement_id)->toBe($second->id)->and($this->provider->sent)->toBe(2)
        ->and(Operation::where('kind', MarketplaceMakerSettlements::KIND)->count())->toBe(2);
});

it('rechecks the maker owner and destination after the bank balance preflight', function (string $change) {
    $recipient = Operation::where('kind', 'mm_maker_recipient')->sole();
    $original = $recipient->result;
    $this->provider->afterPreflight = function () use ($change, $recipient) {
        match ($change) {
            'maker' => $this->maker->update(['status' => 'suspended']),
            'owner' => Membership::where('maker_id', $this->maker->id)->update(['active' => false]),
            'destination' => $recipient->update(['result' => ['account' => 'acct_changed']]),
        };
    };
    $this->artisan('marketplace:settle-makers')->assertFailed();
    expect(Statement::count())->toBe(0)->and($this->entry->fresh()->statement_id)->toBeNull()
        ->and(Operation::where('kind', MarketplaceMakerSettlements::KIND)->count())->toBe(0)
        ->and($this->provider->sent)->toBe(0);
    unset($this->provider->afterPreflight);
    $this->maker->update(['status' => 'approved']);
    Membership::where('maker_id', $this->maker->id)->update(['active' => true]);
    $recipient->update(['result' => $original]);
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    expect(Statement::sole()->amount_cents)->toBe(4325)->and($this->provider->sent)->toBe(1);
})->with(['maker', 'owner', 'destination']);

it('holds each new sale and releases younger fulfilled sales only after the first confirmed deposit', function () {
    $this->freezeSecond();
    $this->checkout->update(['paid_at' => now()->subDays(14)]);
    $recent = ($this->additionalSale)();
    $service = app(MarketplaceMakerSettlements::class);
    $balance = $service->balance($this->maker->id, true);
    expect($balance['eligible'])->toBe(4325)->and($balance['pending'])->toBe(4325)
        ->and($balance['initial_hold'])->toBeTrue()->and($balance['paused'])->toBeFalse()
        ->and($balance['hold_until']->equalTo(now()->addDays(13)))->toBeTrue();
    Http::assertNothingSent();

    $first = $service->settle($this->maker->id);
    expect($first->amount_cents)->toBe(4325)->and($recent->fresh()->statement_id)->toBeNull()
        ->and($service->balance($this->maker->id, true)['paused'])->toBeTrue();
    $this->travel(7)->days();
    expect($service->settle($this->maker->id))->toBeNull();
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($service->balance($this->maker->id, true))->toMatchArray(['initial_hold' => false, 'eligible' => 4325,
        'pending' => 0, 'hold_until' => null, 'paused' => false]);
    $next = $service->settle($this->maker->id);
    expect($recent->fresh()->statement_id)->toBe($next->id)->and($next->amount_cents)->toBe(4325)
        ->and($this->provider->sent)->toBe(2);
});

it('rejects unrelated or incomplete deposit evidence when evaluating new earnings', function (string $change) {
    $service = app(MarketplaceMakerSettlements::class);
    $service->settle($this->maker->id);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $claim = Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole();
    $payload = $claim->payload;
    match ($change) {
        'recipient' => $payload['request']['destination'] = 'acct_other',
        'platform' => $payload['source'] = 'acct_other',
        'mode' => $payload['live'] = true,
        'currency' => $payload['request']['currency'] = 'cad',
        'group' => $payload['request']['transfer_group'] = 'mm_statement_other',
        'missing credit' => $claim->result = [...$claim->result, 'destination_payment' => null],
        'missing timestamp' => $claim->result = [...$claim->result, 'created' => null],
        'returned' => $claim->result = [...$claim->result, 'failed_payout_ids' => ['po_batch']],
        'transfer' => $claim->result = [...$claim->result, 'transfer_id' => 'tr_other'],
        'bank' => $claim->result = [...$claim->result, 'payout_id' => null],
    };
    $claim->update(['payload' => $payload]);
    $this->travel(7)->days();
    ($this->additionalSale)();
    expect($service->balance($this->maker->id, true))->toMatchArray(['initial_hold' => true, 'eligible' => 0, 'pending' => 4325]);
    expect($service->settle($this->maker->id))->toBeNull()->and($this->provider->sent)->toBe(1);
})->with(['recipient', 'platform', 'mode', 'currency', 'group', 'missing credit', 'missing timestamp', 'returned', 'transfer', 'bank']);

it('rechecks a recently confirmed deposit before advancing another transfer', function () {
    $service = app(MarketplaceMakerSettlements::class);
    $first = $service->settle($this->maker->id);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $this->travel(7)->days();
    ($this->additionalSale)();
    $this->provider->payout['status'] = 'failed';
    expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class)
        ->and($first->fresh()->status)->toBe('payout_failed')
        ->and($service->balance($this->maker->id, true))->toMatchArray(['initial_hold' => true, 'paused' => true])
        ->and($this->provider->sent)->toBe(1);
});

it('blocks the next release when an older deposit returns after a newer one succeeds', function () {
    config(['marketplace.stripe_platform.business_day_payouts' => true]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-18 13:00 UTC'));
    $this->checkout->update(['paid_at' => now()->subDays(15)]);
    $this->entry->update(['eligible_at' => now()]);
    $maker = $this->maker->id;
    $service = app(MarketplaceMakerSettlements::class);
    $first = $service->settle($maker);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();

    $this->travel(4)->days();
    ($this->additionalSale)(7);
    $this->provider->earlierBatch = $this->provider->payout;
    $this->provider->payout['id'] = 'po_second';
    $this->provider->destinationPayment = $this->provider->payoutSource = 'py_vase';
    $second = $service->settle($maker);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($second->fresh()->status)->toBe('paid');

    $this->travel(6)->days();
    $this->provider->earlierBatch['status'] = 'failed';
    $extra = LedgerEntry::create(['maker_id' => $maker, 'source_key' => 'shipping:'.$this->line->id, 'kind' => 'shipping',
        'order_line_id' => $this->line->id, 'amount_cents' => 300, 'eligible_at' => now()]);
    expect(fn () => $service->settle($maker))->toThrow(HttpException::class)
        ->and($first->fresh()->status)->toBe('payout_failed')->and($second->fresh()->status)->toBe('paid')
        ->and($extra->fresh()->statement_id)->toBeNull()->and($this->provider->sent)->toBe(2)
        ->and($service->balance($maker, true)['paused'])->toBeTrue();
});

it('keeps recent net credits on hold and includes recent net debits before payout', function (int $deduction, int $payable, int $pending) {
    $recent = ($this->additionalSale)();
    $debit = LedgerEntry::create(['maker_id' => $recent->maker_id, 'order_line_id' => $recent->order_line_id,
        'source_key' => 'debit:'.$recent->id, 'kind' => 'postage', 'amount_cents' => -$deduction, 'eligible_at' => now()]);
    $service = app(MarketplaceMakerSettlements::class);
    expect($service->balance($this->maker->id, true))->toMatchArray(['eligible' => $payable, 'pending' => $pending]);
    $statement = $service->settle($this->maker->id);
    expect($statement->amount_cents)->toBe($payable)
        ->and($recent->fresh()->statement_id)->toBe($pending ? null : $statement->id)
        ->and($debit->fresh()->statement_id)->toBe($recent->fresh()->statement_id);
})->with([[325, 4325, 4000], [4500, 4150, 0]]);

it('blocks unresolved negative balances without issuing a payment', function (bool $eligible) {
    LedgerEntry::create(['source_key' => 'refund:1', 'maker_id' => $this->maker->id, 'order_line_id' => $this->line->id,
        'kind' => 'refund', 'amount_cents' => -4500, 'eligible_at' => $eligible ? now() : null]);
    $service = app(MarketplaceMakerSettlements::class);
    expect($service->balance($this->maker->id, true)['paused'])->toBeTrue();
    if ($eligible) {
        expect($service->settle($this->maker->id))->toBeNull();
    } else {
        expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class);
    }
    Http::assertNothingSent();
})->with([true, false]);

it('withholds a payout estimate on an unresolved sale or missing payment date', function () {
    $service = app(MarketplaceMakerSettlements::class);
    $this->checkout->update(['paid_at' => now()->subDay()]);
    $this->order->update(['review_required' => true]);
    expect($service->balance($this->maker->id, true))->toMatchArray(['paused' => true, 'pending' => 4325, 'eligible' => 0]);
    $this->order->update(['review_required' => false]);
    $this->checkout->update(['paid_at' => null]);
    expect($service->balance($this->maker->id, true))->toMatchArray(['paused' => true, 'pending' => 4325, 'eligible' => 0, 'hold_until' => null]);
    expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class);
    Http::assertNothingSent();
});

it('requires at least the approved $500 reserve for live settlements', function () {
    $funds = app(MarketplaceTransferFunds::class);
    expect($funds->reserveCents())->toBe(0);
    config(['marketplace.stripe_platform.live' => true]);
    foreach ([null, 0, -1, '0', true, '15.0', '10.25', 'invalid', 49999, '49999', 50000.0] as $value) {
        config(['marketplace.stripe_platform.refund_reserve_cents' => $value]);
        expect($funds->reserveCents())->toBeNull();
    }
    config(['marketplace.stripe_platform.refund_reserve_cents' => '50000']);
    expect($funds->reserveCents())->toBe(50000);
    Http::assertNothingSent();
});

it('checks the live pilot balance before accepting a new card and preserves in-flight maker transfers', function () {
    config(['marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.refund_reserve_cents' => 50000]);
    $merchant = ['stripe_platform' => true, 'livemode' => true];
    $platform = Mockery::mock(MarketplaceStripePlatform::class)->makePartial();
    $client = Http::asForm()->withToken(config('marketplace.stripe_platform.secret'));
    $platform->shouldReceive('forOrder')->with($merchant)->andReturn($client);
    $funds = new MarketplaceTransferFunds($platform);
    $this->provider->available = 50000;
    expect(fn () => $funds->assertPilotFunded($merchant))->toThrow(HttpException::class);
    $this->provider->balanceLive = true;
    $this->provider->available = 49999;
    expect(fn () => $funds->assertPilotFunded($merchant))->toThrow(HttpException::class);
    $this->provider->available = 50000;
    $funds->assertPilotFunded($merchant);
    Operation::create(['kind' => MarketplaceMakerSettlements::KIND, 'uuid' => (string) Str::uuid(), 'subject_id' => 123,
        'status' => 'sending', 'payload' => ['source' => 'acct_market', 'live' => true,
            'request' => ['amount' => 4935, 'currency' => 'usd']]]);
    expect(fn () => $funds->assertPilotFunded($merchant))->toThrow(HttpException::class);
    $this->provider->available = 58134;
    expect(fn () => $funds->check($client, 3200))->toThrow(HttpException::class);
    $this->provider->available = 58135;
    expect($funds->check($client, 3200))->toMatchArray(['reserve_cents' => 50000, 'sending_cents' => 4935]);
    expect($this->provider->sent)->toBe(0);
});

it('counts only settled USD refund prefunding for the live pilot and keeps maker claims in payments', function () {
    config(['marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.refund_reserve_cents' => 50000]);
    $merchant = ['stripe_platform' => true, 'livemode' => true];
    $platform = Mockery::mock(MarketplaceStripePlatform::class)->makePartial();
    $client = Http::asForm()->withToken(config('marketplace.stripe_platform.secret'));
    $platform->shouldReceive('forOrder')->with($merchant)->andReturn($client);
    $funds = new MarketplaceTransferFunds($platform);
    $this->provider->available = 0;
    $this->provider->extraBalances = ['refund_and_dispute_prefunding' => [
        'available' => [['currency' => 'usd', 'amount' => 50000]],
    ]];
    expect(fn () => $funds->assertPilotFunded($merchant))->toThrow(HttpException::class);
    $this->provider->balanceLive = true;
    $funds->assertPilotFunded($merchant);
    expect(fn () => $funds->check($client, 1))->toThrow(HttpException::class);
    foreach ([[], [['currency' => 'usd', 'amount' => -1]], [['currency' => 'eur', 'amount' => 50000]]] as $payments) {
        $this->provider->extraBalances['available'] = $payments;
        expect(fn () => $funds->assertPilotFunded($merchant))->toThrow(HttpException::class);
    }
    unset($this->provider->extraBalances['available']);
    $this->provider->extraBalances['refund_and_dispute_prefunding']['available'][0]['amount'] = 49999;
    expect(fn () => $funds->assertPilotFunded($merchant))->toThrow(HttpException::class);
    $this->provider->available = 1;
    $funds->assertPilotFunded($merchant);

    Operation::create(['kind' => MarketplaceMakerSettlements::KIND, 'uuid' => (string) Str::uuid(), 'subject_id' => 123,
        'status' => 'sending', 'payload' => ['source' => 'acct_market', 'live' => true,
            'request' => ['amount' => 4935, 'currency' => 'usd']]]);
    $this->provider->extraBalances['refund_and_dispute_prefunding']['available'][0]['amount'] = 90000;
    expect(fn () => $funds->assertPilotFunded($merchant))->toThrow(HttpException::class);
    $this->provider->available = 8134;
    expect(fn () => $funds->check($client, 3200))->toThrow(HttpException::class);
    $this->provider->available = 8135;
    expect($funds->check($client, 3200))->toMatchArray(['reserve_cents' => 50000, 'sending_cents' => 4935,
        'available_cents' => 8135, 'refund_prefunding_cents' => 90000, 'payments_reserve_cents' => 0]);
    expect($this->provider->sent)->toBe(0);
});

it('does not use pending, non-USD, unrelated or malformed funds to release earnings', function (array $prefunding) {
    config(['marketplace.stripe_platform.refund_reserve_cents' => 50000]);
    $this->provider->available = 4325;
    $this->provider->extraBalances = ['refund_and_dispute_prefunding' => $prefunding,
        'pending' => [['currency' => 'usd', 'amount' => 50000]], 'connect_reserved' => [['currency' => 'usd', 'amount' => 50000]]];
    expect(fn () => app(MarketplaceMakerSettlements::class)->settle($this->maker->id))->toThrow(HttpException::class)
        ->and(Statement::count())->toBe(0)->and($this->provider->sent)->toBe(0);
})->with([
    'awaiting settlement' => [['pending' => [['currency' => 'usd', 'amount' => 50000]]]],
    'another currency' => [['available' => [['currency' => 'cad', 'amount' => 50000]]]],
    'string amount' => [['available' => [['currency' => 'usd', 'amount' => '50000']]]],
    'negative amount' => [['available' => [['currency' => 'usd', 'amount' => -1]]]],
    'duplicate USD' => [['available' => [['currency' => 'usd', 'amount' => 50000], ['currency' => 'usd', 'amount' => 50000]]]],
    'invalid list' => [['available' => 'bad data']],
]);

it('deducts only the unfunded portion of the reserve from spendable payments and audits both balances', function () {
    config(['marketplace.stripe_platform.refund_reserve_cents' => 50000]);
    $this->provider->extraBalances = ['refund_and_dispute_prefunding' => ['available' => [
        ['currency' => 'cad', 'amount' => 50000], ['currency' => 'usd', 'amount' => 48000],
    ]]];
    $service = app(MarketplaceMakerSettlements::class);
    $this->provider->available = 6324;
    expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class)
        ->and($this->provider->sent)->toBe(0);
    $this->provider->available = 6325;
    expect($service->settle($this->maker->id)->amount_cents)->toBe(4325)
        ->and($this->provider->sent)->toBe(1)
        ->and(Audit::where('action', 'statement.automatic_transfer_requested')->sole()->details['balance_check'])
        ->toMatchArray(['reserve_cents' => 50000, 'available_cents' => 6325,
            'refund_prefunding_cents' => 48000, 'payments_reserve_cents' => 2000]);
});

it('preserves the reserve and outstanding platform claims in the balance check', function () {
    config(['marketplace.stripe_platform.refund_reserve_cents' => 1000]);
    foreach (['acct_market', 'acct_other'] as $source) {
        Operation::create(['kind' => MarketplaceMakerSettlements::KIND, 'uuid' => (string) Str::uuid(), 'subject_id' => 123,
            'status' => 'sending', 'payload' => ['source' => $source, 'live' => false,
                'request' => ['amount' => 800, 'currency' => 'usd']]]);
    }
    $service = app(MarketplaceMakerSettlements::class);
    $this->provider->available = 6124;
    expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class)
        ->and(Statement::count())->toBe(0)->and($this->provider->sent)->toBe(0);
    $this->provider->available = 6125;
    expect($service->settle($this->maker->id)->amount_cents)->toBe(4325)
        ->and(Audit::where('action', 'statement.automatic_transfer_requested')->sole()->details['balance_check'])
        ->toMatchArray(['reserve_cents' => 1000, 'sending_cents' => 800, 'available_cents' => 6125]);
});

it('discards stale funds if a concurrent transfer was claimed during the balance check', function () {
    $this->provider->afterPreflight = fn () => Operation::create(['kind' => MarketplaceMakerSettlements::KIND,
        'uuid' => (string) Str::uuid(), 'subject_id' => 123, 'status' => 'transferred',
        'payload' => ['source' => 'acct_market', 'live' => false, 'request' => ['amount' => 3000, 'currency' => 'usd']]]);
    expect(fn () => app(MarketplaceMakerSettlements::class)->settle($this->maker->id))->toThrow(HttpException::class)
        ->and(Statement::count())->toBe(0)->and($this->provider->sent)->toBe(0);
});

it('keeps protected card earnings on the scheduled payout path even after the first sale hold', function () {
    config(['marketplace.stripe_platform.live' => true]);
    $this->order->update(['test_mode' => false]);
    $this->checkout->update(['paid_at' => now()->subDays(13), 'snapshot' => ['merchant' => [...$this->checkout->snapshot['merchant'],
        'livemode' => true, 'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()]]]);
    $orders = app(MarketplaceOrders::class);
    expect(fn () => $orders->statement($this->maker->id, 1))->toThrow(HttpException::class, 'Use scheduled maker payouts for marketplace card orders.')
        ->and(Statement::count())->toBe(0)->and($this->entry->fresh()->statement_id)->toBeNull();
    $this->travel(2)->days();
    expect(fn () => $orders->statement($this->maker->id, 1))->toThrow(HttpException::class, 'Use scheduled maker payouts for marketplace card orders.')
        ->and(Statement::count())->toBe(0)->and($this->entry->fresh()->statement_id)->toBeNull();
    Http::assertNothingSent();
});

it('leaves the legacy manual desk available for non-platform orders', function () {
    config(['marketplace.stripe_platform.live' => true]);
    $this->order->update(['test_mode' => false]);
    $this->checkout->update(['snapshot' => ['merchant' => ['stripe_platform' => false, 'livemode' => true]]]);
    $orders = app(MarketplaceOrders::class);
    expect($orders->statement($this->maker->id, 1)->amount_cents)->toBe(4325);
    Http::assertNothingSent();
});

it('requires the final capture and tax totals before paying a manually captured card order', function () {
    $service = app(MarketplaceMakerSettlements::class);
    $this->order->update(['provider_order_gid' => 'pi_mugs']);
    $this->checkout->update(['provider_session_ref' => 'pi_mugs', 'snapshot' => [...$this->checkout->snapshot, 'manual_card' => true],
        'provider_cart' => [...$this->checkout->provider_cart, 'tax_record' => ['id' => 'tax_test', 'tax' => 0, 'total' => 8000]]]);
    expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class);
    Http::assertNothingSent();
    $this->checkout->update(['provider_cart' => [...$this->checkout->provider_cart,
        'tax_record' => ['id' => 'tax_test', 'tax' => 0, 'total' => 5000]]]);
    expect($service->settle($this->maker->id)->amount_cents)->toBe(4325);
});

it('stops a refused transfer and lets only the owner clear the original unpaid balance after a lookup', function () {
    config(['app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $this->withoutVite();
    $this->provider->reject = 'insufficient_capabilities_for_transfer';
    $this->artisan('marketplace:settle-makers')->assertFailed();
    $statement = Statement::sole();
    $operation = Operation::where('kind', MarketplaceMakerSettlements::KIND)->sole();
    expect($statement->status)->toBe('stopped')->and($operation->status)->toBe('rejected')
        ->and($operation->result)->toBe(['code' => 'insufficient_capabilities_for_transfer']);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    $this->artisan('marketplace:settle-makers')->assertSuccessful();

    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $tenant = $this->checkout->snapshot['merchant']['tenant_id'];
    $actor->tenants()->attach($tenant, ['role' => 'admin', 'membership_active' => true]);
    $desk = 'https://app.theeverbranch.test/marketplace/operations';
    $action = ['action' => 'release', 'statement_id' => $statement->id, 'expected_cents' => 4325];
    $this->actingAs($actor)->get($desk.'?tab=statements')->assertOk()->assertSee('Stripe rejected the transfer')
        ->assertDontSee('Check and return earnings')->assertDontSee('Untrusted response text');
    $this->post($desk.'/statements', $action)->assertForbidden();
    $actor->tenants()->updateExistingPivot($tenant, ['role' => 'owner']);
    $this->get($desk.'?tab=statements')->assertOk()->assertSee('Check and return earnings')->assertSee('transfer capability');
    $this->provider->transfer = ['id' => 'tr_unexpected'];
    $this->post($desk.'/statements', $action)->assertConflict();
    expect($this->entry->fresh()->statement_id)->toBe($statement->id);
    unset($this->provider->transfer);
    $this->post($desk.'/statements', $action)->assertRedirect();
    $this->post($desk.'/statements', $action)->assertConflict();
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains($request->url(), '/v1/transfers?')
        && $request['transfer_group'] === $this->provider->group);
    expect($this->entry->fresh()->statement_id)->toBeNull()->and($statement->fresh()->status)->toBe('released')
        ->and($statement->fresh()->paid_at)->toBeNull()->and($operation->fresh()->result['entry_ids'])->toBe([$this->entry->id])
        ->and($this->provider->sent)->toBe(1);
    $this->travel(7)->days();
    unset($this->provider->reject);
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    expect($this->provider->sent)->toBe(2)->and($this->entry->fresh()->statement_id)->not->toBe($statement->id)
        ->and($this->provider->transfer['transfer_group'])->not->toBe($this->provider->group);
});

it('never releases a transfer after an ambiguous response', function (int $status, string $code) {
    $this->provider->reject = $code;
    $this->provider->errorStatus = $status;
    $this->artisan('marketplace:settle-makers')->assertFailed();
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    expect(Statement::sole()->status)->toBe('sending')
        ->and($this->entry->fresh()->statement_id)->not->toBeNull()->and($this->provider->sent)->toBe(1);
})->with([[503, 'insufficient_capabilities_for_transfer'], [400, 'unknown_failure']]);

it('skips paused, unverified, recent and opposite-mode sales without contacting Stripe', function () {
    $service = app(MarketplaceMakerSettlements::class);
    config(['marketplace.stripe_platform.automatic_payouts' => false]);
    expect($service->settle($this->maker->id))->toBeNull();
    config(['marketplace.stripe_platform.automatic_payouts' => true]);
    $this->checkout->update(['paid_at' => now()->subDays(13)]);
    expect($service->settle($this->maker->id))->toBeNull();
    $this->checkout->update(['paid_at' => now()->subDays(15)]);
    $this->order->update(['test_mode' => false]);
    expect($service->settle($this->maker->id))->toBeNull();
    $this->order->update(['test_mode' => true]);
    Membership::where('maker_id', $this->maker->id)->update(['active' => false]);
    expect($service->settle($this->maker->id))->toBeNull()->and(Statement::count())->toBe(0);
    Http::assertNothingSent();
});

it('only pays one maker from a shared checkout and carries a refund into the next eligible week', function () {
    $second = $this->line->replicate();
    $second->forceFill(['provider_line_gid' => 'li_other', 'maker_id' => 9999, 'listing_id' => 2])->save();
    $otherMaker = LedgerEntry::create(['maker_id' => $second->maker_id, 'source_key' => 'sale:'.$second->id,
        'kind' => 'merchandise', 'order_line_id' => $second->id, 'amount_cents' => 1100, 'eligible_at' => now()]);
    $service = app(MarketplaceMakerSettlements::class);
    $first = $service->settle($this->maker->id);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($first->fresh()->amount_cents)->toBe(4325)->and($otherMaker->fresh()->statement_id)->toBeNull();

    $refund = LedgerEntry::create(['maker_id' => $this->maker->id, 'source_key' => 'refund:1', 'kind' => 'refund',
        'order_line_id' => $this->line->id, 'amount_cents' => -300, 'eligible_at' => now()]);
    $newLine = $this->line->replicate();
    $newLine->forceFill(['provider_line_gid' => 'li_later', 'listing_id' => 3])->save();
    LedgerEntry::create(['maker_id' => $this->maker->id, 'source_key' => 'sale:'.$newLine->id, 'kind' => 'merchandise',
        'order_line_id' => $newLine->id, 'amount_cents' => 4325, 'eligible_at' => now()]);
    expect($service->settle($this->maker->id))->toBeNull();
    $this->travel(7)->days();
    $newStatement = $service->settle($this->maker->id);
    expect($this->provider->transfer['amount'])->toBe(4025)
        ->and($refund->fresh()->statement_id)->toBe($newStatement->id)
        ->and($first->fresh()->amount_cents)->toBe(4325)
        ->and($this->provider->sent)->toBe(2);
});

it('presents old Connect transfers as balance credits and actual bank records as paid', function () {
    $statement = Statement::create(['maker_id' => $this->maker->id, 'uuid' => (string) Str::uuid(), 'status' => 'paid',
        'bank_reference' => 'tr_historical', 'paid_at' => now(), 'amount_cents' => 1500]);
    Operation::create(['kind' => 'mm_supplier_transfer', 'uuid' => (string) Str::uuid(), 'subject_id' => $statement->id,
        'status' => 'confirmed', 'payload' => [], 'result' => ['transfer_id' => 'tr_historical']]);
    expect(MarketplaceSupplierTransfers::depositStatus($statement))->toBe('processing');
    $manual = $statement->replicate();
    $manual->forceFill(['uuid' => (string) Str::uuid(), 'bank_reference' => 'ACH 123'])->save();
    expect(MarketplaceSupplierTransfers::depositStatus($manual))->toBe('paid');
});

it('recovers shipping refunds on the dedicated account while new sales are paused and pays only the adjusted balance', function () {
    $this->line->update(['shipping_credit_cents' => 500]);
    LedgerEntry::create(['maker_id' => $this->maker->id, 'source_key' => 'shipping:'.$this->line->id, 'kind' => 'shipping',
        'order_line_id' => $this->line->id, 'amount_cents' => 500, 'eligible_at' => now()]);
    $this->order->update(['shipping_cents' => 500, 'total_cents' => 5500]);
    $operation = Operation::create(['kind' => 'native_refund', 'uuid' => (string) Str::uuid(),
        'subject_id' => $this->line->id, 'status' => 'unknown',
        'payload' => ['merchant' => $this->checkout->snapshot['merchant'], 'quantity' => 0, 'shipping_cents' => 500,
            'expected_cents' => 500, 'payment_intent' => 'pi_mugs']]);
    $this->provider->refunds = [['id' => 're_shipping', 'amount' => 500, 'currency' => 'usd', 'status' => 'succeeded',
        'payment_intent' => 'pi_mugs', 'metadata' => ['marketplace_refund' => $operation->uuid, 'marketplace_checkout' => $this->checkout->uuid]]];
    config(['marketplace.stripe_platform.enabled' => false]);
    app(MarketplaceCardDisputes::class)->beforeTransfer($this->order->fresh());
    expect($operation->fresh()->status)->toBe('completed')
        ->and($this->order->fresh()->shipping_refunds['re_shipping']['status'])->toBe('review');
    config(['marketplace.stripe_platform.enabled' => true]);
    $service = app(MarketplaceMakerSettlements::class);
    expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class)
        ->and($this->provider->sent)->toBe(0);

    app(MarketplaceOrders::class)->allocateShippingRefund($this->order, 're_shipping', [$this->line->id => 500], 0, 1);
    $statement = $service->settle($this->maker->id);
    expect($statement->amount_cents)->toBe(4325)->and($this->provider->sent)->toBe(1)
        ->and($statement->entries()->where('kind', 'shipping_refund')->sole()->amount_cents)->toBe(-500);
});

it('rejects an adjustment arriving while the balance check is in progress', function () {
    $this->provider->afterPreflight = fn () => $this->entry->update(['amount_cents' => 4235]);
    $service = app(MarketplaceMakerSettlements::class);
    expect(fn () => $service->settle($this->maker->id))->toThrow(HttpException::class)
        ->and(Statement::count())->toBe(0)->and($this->provider->sent)->toBe(0);
    unset($this->provider->afterPreflight);
    expect($service->settle($this->maker->id)->amount_cents)->toBe(4235);
});

it('holds an unsafe batch before a transfer is reserved', function (string $scenario) {
    match ($scenario) {
        'recipient' => $this->provider->recipient['marketplace_maker_id'] = '0',
        'balance' => $this->provider->available = 4324,
        'dispute' => $this->provider->disputes = [['id' => 'dp_case', 'status' => 'lost', 'livemode' => false, 'payment_intent' => 'pi_mugs']],
        'pending refund' => $this->provider->refunds = [['id' => 're_late', 'status' => 'pending', 'payment_intent' => 'pi_mugs']],
        'unallocated refund' => $this->order->update(['fulfillment_details' => ['unallocated_refunds' => ['re_external' => ['amount_cents' => 900]]]]),
        'manual review' => $this->order->update(['review_required' => true]),
        'unfulfilled' => $this->line->update(['fulfilled_at' => null]),
        'other provider' => $this->order->update(['provider' => 'paypal']),
        'different merchant' => $this->checkout->update(['snapshot' => ['merchant' => [...$this->checkout->snapshot['merchant'], 'account_id' => 'acct_other']]]),
    };
    expect(fn () => app(MarketplaceMakerSettlements::class)->settle($this->maker->id))->toThrow(HttpException::class);
    expect(Statement::count())->toBe(0)->and($this->provider->sent)->toBe(0);
})->with(['recipient', 'balance', 'dispute', 'pending refund', 'unallocated refund', 'manual review', 'unfulfilled', 'other provider', 'different merchant']);

it('stops a cycling pagination cursor without confirming a partial result', function () {
    $statement = app(MarketplaceMakerSettlements::class)->settle($this->maker->id);
    $reads = 0;
    $this->provider->payoutPage = function () use (&$reads) {
        $reads++;

        return ['has_more' => $reads < 4, 'data' => [['id' => $reads % 2 ? 'po_first' : 'po_second']]];
    };
    $this->artisan('marketplace:reconcile-maker-payouts')->assertFailed();
    expect($reads)->toBe(3)->and($statement->fresh()->status)->toBe('transferred');
});
