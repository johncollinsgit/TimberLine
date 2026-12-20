<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Statement;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Services\Marketplace\EventPickupSettlement;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAccounting;
use App\Services\Marketplace\MarketplaceMakerSettlements;
use App\Services\Marketplace\MarketplaceOrders;
use App\Services\Marketplace\MarketplaceRefundRecovery;
use App\Services\Marketplace\MarketplaceStripePlatform;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'market.test', 'marketplace.checkout_provider' => 'everbranch',
        'services.stripe.account_id' => 'acct_saas', 'services.stripe.secret' => 'sk_test_saas',
        'marketplace.stripe_platform' => ['enabled' => true, 'live' => false, 'secret' => 'sk_test_market',
            'account_id' => 'acct_market', 'automatic_payouts' => true, 'initial_hold_days' => 14, 'business_day_payouts' => true]]);
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    $store = Store::create(['tenant_id' => $tenant->id, 'host' => 'market.test', 'name' => 'Market', 'verified_at' => now()]);
    TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_market',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true,
        'metadata' => ['routing_mode' => 'direct']]);
    app(MarketplaceAccess::class)->settings();
    $this->ledger = app(MarketplaceAccounting::class);
    $items = [];
    foreach ([['cups', 2, 2500, 4325, 100], ['bowls', 1, 3000, 2600, 0]] as [$name, $units, $price, $earnings, $discount]) {
        $maker = Maker::create(['name' => $name, 'slug' => $name, 'city' => 'Easley', 'story' => $name, 'status' => 'approved']);
        $items[] = ['listing_id' => count($items) + 1, 'maker_id' => $maker->id, 'price_cents' => $price, 'quantity' => $units,
            'discount_unit_cents' => $discount, 'maker_total_cents' => $earnings];
    }
    $this->checkout = Checkout::create(['provider' => 'stripe', 'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', 'accounting'),
        'group_key' => 'shipping', 'status' => 'paid', 'expires_at' => now(), 'paid_at' => now()->subDays(15),
        'provider_payment_ref' => 'pi_sales', 'provider_order_gid' => 'cs_sales', 'provider_session_ref' => 'cs_sales',
        'provider_cart' => ['payment_intent_id' => 'pi_sales', 'shipping_tax_cents' => 30, 'settled_lines' => [
            1 => ['id' => 'li_1', 'amount_total' => 5060], 2 => ['id' => 'li_2', 'amount_total' => 3170]]],
        'snapshot' => ['lines' => $items, 'merchant' => ['stripe_platform' => true, 'store_id' => $store->id,
            'tenant_id' => $tenant->id, 'account_id' => 'acct_market', 'livemode' => false,
            'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()]]]);
    $this->order = Order::create(['provider' => 'stripe', 'checkout_id' => $this->checkout->id, 'provider_order_gid' => 'cs_sales',
        'number' => 'MM-1', 'customer' => ['email' => 'buyer@example.test'], 'email_hash' => hash('sha256', 'buyer@example.test'),
        'group_key' => 'shipping', 'merchandise_cents' => 8000, 'discount_cents' => 200, 'shipping_cents' => 600,
        'tax_cents' => 460, 'total_cents' => 8860, 'currency' => 'USD', 'status' => 'paid', 'test_mode' => true]);
    foreach ($items as $item) {
        $line = OrderLine::create(['order_id' => $this->order->id, 'maker_id' => $item['maker_id'], 'listing_id' => $item['listing_id'],
            'provider_line_gid' => 'li_'.$item['listing_id'], 'title' => 'Ceramics', 'quantity' => $item['quantity'], 'rate_id' => 1,
            'unit_price_cents' => $item['price_cents'], 'maker_unit_cents' => intdiv($item['maker_total_cents'], $item['quantity']),
            'maker_total_cents' => $item['maker_total_cents'], 'discount_cents' => $item['discount_unit_cents'] * $item['quantity'],
            'fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
        LedgerEntry::create(['maker_id' => $line->maker_id, 'order_line_id' => $line->id, 'source_key' => 'sale:'.$line->id,
            'kind' => 'merchandise', 'amount_cents' => $line->makerTotalCents()]);
    }
    $this->first = $this->order->lines()->oldest('id')->first();
    app(MarketplaceOrders::class)->allocateShipping($this->order, [$this->first->id => 700], 100, 1);
    $this->order->refresh();
    $this->post = fn (string $kind, string $key, int $amount) => LedgerEntry::create(['maker_id' => $this->first->maker_id,
        'order_line_id' => $this->first->id, 'source_key' => $key, 'kind' => $kind, 'amount_cents' => $amount, 'eligible_at' => now()]);
});

it('balances the buyer receipt, maker earnings, labels, subsidies and retained margin without estimating fees', function () {
    ($this->post)('postage', 'postage:label1', -500);
    ($this->post)('postage_adjustment', 'postage_adjustment:credit1', 10);
    $report = $this->ledger->report();
    expect($report['issues'])->toBeEmpty()
        ->and($report['totals'])->toMatchArray(['captured_cents' => 8860, 'net_cents' => 8860, 'maker_cents' => 7135,
            'eligible_cents' => 7135, 'pending_cents' => 0, 'postage_cents' => 490, 'shipping_cents' => 600,
            'tax_cents' => 460, 'protected_cents' => 8085, 'platform_cents' => 775])
        ->and($report['rows'][0]['processing_cost_cents'])->toBeNull()
        ->and(json_encode($report))->not->toContain('buyer@example.test', 'pi_sales', 'acct_market')
        ->and($this->ledger->report())->toBe($report);
    $this->checkout->update(['paid_at' => now()->subDays(12)]);
    $this->order->update(['processing_cost_cents' => 123]);
    $held = $this->ledger->report();
    expect($held['totals'])->toMatchArray(['pending_cents' => 7135, 'eligible_cents' => 0, 'protected_cents' => 8085])
        ->and($held['rows'][0]['processing_cost_cents'])->toBe(123);
    Http::assertNothingSent();
});

it('fails closed on unaudited claims and never counts another account or mode', function () {
    $source = $this->checkout->snapshot['merchant'];
    foreach ([['livemode' => true], ['account_id' => 'acct_saas'], ['stripe_platform' => false]] as $other) {
        $this->checkout->update(['snapshot' => ['merchant' => $other + $source]]);
        expect($this->ledger->report())->toMatchArray(['rows' => [], 'orders' => 0]);
    }
    foreach ([['store_id' => 999], ['tenant_id' => 999], ['platform_fingerprint' => 'wrong']] as $bad) {
        $this->checkout->update(['snapshot' => ['merchant' => $bad + $source]]);
        expect($this->ledger->report())->toMatchArray(['ok' => false, 'rows' => []]);
    }
    $this->checkout->update(['snapshot' => []]);
    expect($this->ledger->report()['ok'])->toBeFalse();
    config(['services.stripe.account_id' => 'acct_market']);
    expect($this->ledger->report()['ok'])->toBeFalse();
});

it('holds unresolved orders and excludes them from release', function ($failure) {
    match ($failure) {
        'dispute' => $this->order->update(['fulfillment_details' => ['stripe_disputes' => ['cases' => ['du_case' => 'lost']]]]),
        'refund' => $this->order->update(['fulfillment_details' => ['unallocated_refunds' => ['re_other' => ['amount_cents' => 100]]]]),
        'missing credit' => LedgerEntry::where('source_key', 'sale:'.$this->first->id)->delete(),
        'wrong maker' => LedgerEntry::where('source_key', 'sale:'.$this->first->id)->update(['maker_id' => 987]),
        'missing tax' => $this->order->update(['tax_cents' => 0]),
        'impossible processing fee' => $this->order->update(['processing_cost_cents' => 99888]),
        'unknown' => ($this->post)('misc', 'unsupported', -100),
    };
    $report = $this->ledger->report();
    expect($report['ok'])->toBeFalse()->and($report['rows'][0]['review'])->toBeTrue()
        ->and($report['totals']['eligible_cents'])->toBe(0)->and($report['totals']['protected_cents'])->toBeGreaterThanOrEqual(8860);
})->with(['dispute', 'refund', 'missing credit', 'wrong maker', 'missing tax', 'impossible processing fee', 'unknown']);

it('shows transfer reservations, bank transit and actual deposits as separate states', function () {
    $maker = $this->first->maker_id;
    $statement = Statement::create(['uuid' => (string) Str::uuid(), 'maker_id' => $maker, 'status' => 'sending', 'amount_cents' => 5025]);
    LedgerEntry::where('maker_id', $maker)->update(['statement_id' => $statement->id]);
    $send = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => MarketplaceMakerSettlements::KIND,
        'subject_id' => $statement->id, 'status' => 'sending', 'payload' => ['maker_id' => $maker, 'source' => 'acct_market',
            'live' => false, 'request' => ['amount' => 5025, 'currency' => 'usd', 'destination' => 'acct_ceramics',
                'transfer_group' => 'mm_statement_'.$statement->uuid]]]);
    $claimed = $this->ledger->report();
    expect($claimed['issues'])->toBeEmpty()->and($claimed['totals'])->toMatchArray([
        'pending_cents' => 5025, 'eligible_cents' => 2600, 'protected_cents' => 8085, 'deposited_cents' => 0]);
    $statement->update(['status' => 'transferred', 'bank_reference' => 'tr_cups']);
    $send->update(['status' => 'transferred', 'result' => ['transfer_id' => 'tr_cups', 'created' => now()->timestamp, 'destination_payment' => 'py_cups']]);
    $sent = $this->ledger->report();
    expect($sent['issues'])->toBeEmpty()->and($sent['totals'])->toMatchArray([
        'pending_cents' => 0, 'protected_cents' => 3060, 'deposited_cents' => 0, 'transferred_cents' => 5025]);
    $statement->update(['status' => 'paid', 'paid_at' => now()]);
    expect($this->ledger->report()['ok'])->toBeFalse();
    $send->update(['status' => 'deposited', 'result' => [...$send->result, 'payout_id' => 'po_cups']]);
    $deposited = $this->ledger->report();
    expect($deposited['issues'])->toBeEmpty()->and($deposited['totals'])->toMatchArray([
        'deposited_cents' => 5025, 'transferred_cents' => 0, 'platform_cents' => 775, 'protected_cents' => 3060]);

    // The first maker owes a correction. The second maker still owns their full $26.
    ($this->post)('postage_adjustment', 'postage_adjustment:debit', -115);
    $adjusted = $this->ledger->report();
    expect($adjusted['issues'])->toBeEmpty()->and($adjusted['totals'])->toMatchArray([
        'receivable_cents' => 115, 'eligible_cents' => 2600, 'protected_cents' => 3175, 'platform_cents' => 775]);

    // After the deposit, a shipping-only refund debits the original maker.
    $key = (string) Str::uuid();
    $refund = Operation::create(['uuid' => $key, 'kind' => 'native_refund', 'subject_id' => $this->first->id, 'status' => 'completed',
        'payload' => ['quantity' => 0, 'shipping_cents' => 200, 'shipping_tax_cents' => 10, 'expected_cents' => 210,
            'merchant' => $this->checkout->snapshot['merchant'], 'payment_intent' => 'pi_sales'],
        'result' => ['status' => 'succeeded', 'id' => 're_ship', 'currency' => 'usd', 'payment_intent' => 'pi_sales', 'amount' => 210,
            'metadata' => ['marketplace_refund' => $key, 'marketplace_checkout' => $this->checkout->uuid]]]);
    app(MarketplaceOrders::class)->recordShippingOnlyRefund($this->order, $refund);
    app(MarketplaceOrders::class)->allocateShippingRefund($this->order, 're_ship', [$this->first->id => 200], 0, 1);
    $case = Operation::where('kind', MarketplaceRefundRecovery::KIND)->sole();
    expect($this->ledger->report()['ok'])->toBeFalse();
    $case->update(['status' => 'completed', 'result' => ['transfer' => 'tr_cups', 'fee_cents' => 0]]);
    expect($this->ledger->report()['totals']['receivable_cents'])->toBe(315);
    // A verified reversal clears the refund debt without recording a second sale.
    Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'mm_reversal_check', 'subject_id' => $statement->id, 'status' => 'completed',
        'payload' => ['transfer' => 'tr_cups', 'live' => false], 'result' => ['matches' => ['trr_cups' => ['review' => $case->uuid, 'amount' => 200]]]]);
    expect($this->ledger->report()['ok'])->toBeFalse();
    ($this->post)('transfer_reversal', 'stripe-reversal:trr_cups', 200);
    $recovered = $this->ledger->report();
    expect($recovered['issues'])->toBeEmpty()->and($recovered['totals'])->toMatchArray([
        'receivable_cents' => 115, 'eligible_cents' => 2600, 'protected_cents' => 3165, 'platform_cents' => 775,
        'deposited_cents' => 4825, 'reversed_cents' => 200, 'net_cents' => 8650, 'refunded_cents' => 210]);

    $send->update(['result' => [...$send->result, 'failed_payout_ids' => ['po_cups']]]);
    expect($this->ledger->report()['ok'])->toBeFalse();
});

it('balances discounted partial refunds, maker rounding, shipping allocation and tax only once', function () {
    $line = $this->first;
    $key = (string) Str::uuid();
    $refund = Operation::create(['uuid' => $key, 'kind' => 'native_refund', 'subject_id' => $line->id, 'status' => 'completed',
        'payload' => ['quantity' => 1, 'shipping_cents' => 200, 'shipping_tax_cents' => 10, 'expected_cents' => 2740,
            'merchant' => $this->checkout->snapshot['merchant'], 'payment_intent' => 'pi_sales'],
        'result' => ['status' => 'succeeded', 'id' => 're_sales', 'currency' => 'usd', 'payment_intent' => 'pi_sales', 'amount' => 2740,
            'metadata' => ['marketplace_refund' => $key, 'marketplace_checkout' => $this->checkout->uuid]]]);
    ($this->post)('refund', 'native-refund:re_sales:'.$line->id, -$line->makerRefundCents(1));
    $line->update(['refunded_quantity' => 1]);
    $this->order->update(['shipping_refunds' => ['re_sales' => ['amount_cents' => 200, 'status' => 'review']]]);
    expect($this->ledger->report()['ok'])->toBeFalse();
    app(MarketplaceOrders::class)->allocateShippingRefund($this->order, 're_sales', [$line->id => 170], 30, 1);
    $report = $this->ledger->report();
    expect($report['issues'])->toBeEmpty()
        ->and($report['totals'])->toMatchArray(['captured_cents' => 8860, 'refunded_cents' => 2740,
            'net_cents' => 6120, 'tax_cents' => 320, 'shipping_cents' => 400, 'maker_cents' => 5293,
            'protected_cents' => 5613, 'platform_cents' => 507])
        ->and($this->ledger->report())->toBe($report);
    $refund->update(['result' => [...$refund->result, 'payment_intent' => 'pi_another']]);
    expect($this->ledger->report()['ok'])->toBeFalse();
});

it('protects the original pickup reward before an organizer collects it', function () {
    $snapshot = $this->checkout->snapshot;
    $snapshot['lines'][0]['pickup_terms'] = ['market_id' => 1, 'organizer_assignment_id' => 1, 'organizer_identity_id' => 1,
        'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDays(2)->toIso8601String()];
    $this->checkout->update(['snapshot' => $snapshot]);
    expect($this->ledger->report()['ok'])->toBeFalse();
    app(EventPickupSettlement::class)->register($this->first, $snapshot['lines'][0]);
    $report = $this->ledger->report();
    expect($report['issues'])->toBeEmpty()->and($report['totals'])->toMatchArray([
        'organizer_cents' => 96, 'protected_cents' => 8181, 'platform_cents' => 679]);

});
