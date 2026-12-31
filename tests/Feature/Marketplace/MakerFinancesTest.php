<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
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
use App\Services\Billing\TenantStripeConnectionService;
use App\Services\Marketplace\MakerStripeOnboarding;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceMakerSettlements;
use App\Services\Marketplace\MarketplacePilotParticipants;
use App\Services\Marketplace\MarketplacePilotReview;
use App\Services\Marketplace\MarketplaceStripePlatform;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

beforeEach(function () {
    config([
        'marketplace.stripe_platform.initial_hold_days' => 14,
        'marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'everbranch', 'marketplace.checkout_enabled' => false,
        'services.stripe.account_id' => 'acct_everbranch', 'services.stripe.secret' => 'sk_test_everbranch',
        'marketplace.stripe_platform.enabled' => true, 'marketplace.stripe_platform.live' => false,
        'marketplace.stripe_platform.secret' => 'sk_test_markets', 'marketplace.stripe_platform.account_id' => 'acct_markets',
        'marketplace.stripe_platform.webhook_secret' => 'whsec_mmtest',
        'marketplace.stripe_platform.automatic_payouts' => true,
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortByDesc(fn ($route) => $route->getDomain() === 'marketsandmakers.test') as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();

    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    TenantPaymentAccount::create([
        'tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_markets', 'status' => 'ready',
        'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct'],
    ]);
    $this->owner = Identity::create(['email' => 'maker@studio.example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Fern Pottery', 'slug' => 'fern-pottery', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Test pottery']);
    $this->membership = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->screen = "https://marketsandmakers.test/maker/{$this->maker->id}?tab=earnings";
    $this->payoutSetup = $this->screen.'#payout-setup';
    $this->start = "https://marketsandmakers.test/maker/{$this->maker->id}/payouts";
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->recipient = [
        'id' => 'acct_maker', 'object' => 'v2.core.account', 'livemode' => false, 'dashboard' => 'express',
        'identity' => ['country' => 'us'], 'applied_configurations' => ['recipient'],
        'defaults' => ['currency' => 'usd', 'responsibilities' => ['fees_collector' => 'application', 'losses_collector' => 'application', 'requirements_collector' => 'stripe']],
        'configuration' => ['recipient' => ['capabilities' => ['stripe_balance' => [
            'stripe_transfers' => ['status' => 'active'], 'payouts' => ['status' => 'active'],
        ]]]],
        'metadata' => ['marketplace_maker_id' => (string) $this->maker->id, 'marketplace_platform_id' => 'acct_markets', 'marketplace_mode' => 'test'],
        'requirements' => ['entries' => []],
        'external_accounts' => ['data' => [['last4' => 'sensitive_1234']]],
    ];
    $this->incomplete = [...$this->recipient, 'requirements' => ['entries' => [['minimum_deadline' => ['status' => 'currently_due'], 'awaiting_action_from' => 'user']]]];
    $this->platform = ['id' => 'acct_markets', 'country' => 'US'];
    $this->daily = ['object' => 'balance_settings', 'payouts' => ['schedule' => ['interval' => 'daily'], 'status' => 'enabled']];
    $this->url = 'https://connect.stripe.com/setup/c/acct_maker/test-onboarding';
    $this->link = ['object' => 'v2.core.account_link', 'account' => 'acct_maker', 'livemode' => false, 'url' => $this->url, 'use_case' => ['type' => 'account_onboarding']];
});

function financeSale(Maker $maker, string $title, CarbonInterface $paidAt, bool $sandbox = true): OrderLine
{
    $store = app(MarketplaceAccess::class)->store();
    $intent = 'pi_'.Str::random(12);
    $checkout = Checkout::create([
        'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
        'paid_at' => $paidAt, 'expires_at' => $paidAt, 'group_key' => 'shipping', 'status' => 'paid',
        'provider_payment_ref' => $intent, 'provider_cart' => ['payment_intent_id' => $intent],
        'snapshot' => ['merchant' => ['stripe_platform' => true, 'store_id' => $store->id, 'tenant_id' => $store->tenant_id,
            'account_id' => 'acct_markets', 'livemode' => ! $sandbox, 'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()],
            'lines' => [
                ['maker_id' => $maker->id + 100, 'listing_id' => 1, 'fees' => ['marketplace_cents' => 510, 'processing_cents' => 165, 'sold_item_cents' => 0]],
                ['maker_id' => $maker->id, 'listing_id' => 1, 'fees' => ['marketplace_cents' => 500, 'processing_cents' => 175, 'sold_item_cents' => 0]],
            ]],
    ]);
    $order = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'cs_'.Str::random(),
        'number' => 'MM-'.$checkout->id, 'customer' => ['email' => 'private@buyer.example.test'], 'email_hash' => hash('sha256', 'private@buyer.example.test'),
        'group_key' => 'shipping', 'merchandise_cents' => 5000, 'total_cents' => 5000, 'currency' => 'USD',
        'test_mode' => $sandbox, 'status' => 'paid', 'shipping_allocated_at' => now()]);
    $line = OrderLine::create(['order_id' => $order->id, 'maker_id' => $maker->id, 'listing_id' => 1, 'provider_line_gid' => 'li_'.Str::random(),
        'title' => $title, 'quantity' => 2, 'unit_price_cents' => 2500, 'maker_unit_cents' => 2162, 'maker_total_cents' => 4325,
        'rate_id' => 1, 'fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
    LedgerEntry::create(['source_key' => 'sale:'.$line->id, 'maker_id' => $maker->id, 'order_line_id' => $line->id,
        'kind' => 'merchandise', 'amount_cents' => 4325, 'eligible_at' => now()]);

    return $line;
}

it('shows the business-day estimate and separates it from bank delivery', function () {
    $this->travelTo(Carbon::parse('2026-12-22 15:30 UTC'));
    config(['marketplace.stripe_platform.business_day_payouts' => true, 'marketplace.stripe_platform.initial_hold_days' => 0]);
    $makerId = $this->maker->id;
    Operation::create(['kind' => 'mm_maker_recipient', 'subject_id' => $makerId, 'status' => 'ready',
        'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:recipient:test:acct_markets:{$makerId}")->toString(),
        'payload' => ['owner_id' => $this->owner->id, 'request' => ['metadata' => $this->recipient['metadata']]],
        'result' => ['account' => 'acct_maker']]);
    financeSale($this->maker, 'Glazed pitcher', now());
    $this->get($this->screen)->assertOk()->assertSeeText('Next transfer')->assertSeeText('Est. Mon, Dec 28')
        ->assertSeeText('third US banking day')->assertSeeText('Bank delivery can take longer')
        ->assertDontSeeText('Mondays')->assertDontSeeText('14 days')
        ->assertViewHas('balance', fn ($balance) => $balance['pending'] === 4325 && $balance['eligible'] === 0);
    $this->travelTo(Carbon::parse('2026-12-28 13:01 UTC'));
    $this->get($this->screen)->assertSeeText('Est. Mon, Dec 28')
        ->assertViewHas('balance', fn ($balance) => $balance['pending'] === 0 && $balance['eligible'] === 4325);
    Http::assertNothingSent();
});

it('estimates the next Monday transfer using each held sale and no bank arrival promise', function () {
    config(['marketplace.stripe_platform.business_day_payouts' => false]);
    $this->travelTo(Carbon::parse('2026-12-21 12:59:00 UTC')); // Monday, 7:59 a.m. Eastern
    $makerId = $this->maker->id;
    Operation::create(['kind' => 'mm_maker_recipient', 'subject_id' => $makerId, 'status' => 'ready',
        'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:recipient:test:acct_markets:{$makerId}")->toString(),
        'payload' => ['owner_id' => $this->owner->id, 'request' => ['metadata' => $this->recipient['metadata']]],
        'result' => ['account' => 'acct_maker']]);
    financeSale($this->maker, 'Pine needle basket', now()->subDays(7)->addMinutes(2));
    $this->get($this->screen)->assertOk()->assertSeeText('Available')->assertSeeText('Est. Mon, Jan 4, 2027')
        ->assertSeeText('The earliest hold ends Dec 28, 2026')->assertSeeText('each sale for 14 days')
        ->assertViewHas('balance', fn ($balance) => $balance['pending'] === 4325 && $balance['eligible'] === 0);
    financeSale($this->maker, 'Glazed blue mug', now()->subDays(15));
    $this->get($this->screen)->assertOk()->assertSeeText('Est. Mon, Dec 21')
        ->assertViewHas('balance', fn ($balance) => $balance['pending'] === 4325 && $balance['eligible'] === 4325);
    $this->travel(1)->minute();
    $this->get($this->screen)->assertSeeText('Est. Mon, Dec 28');
    config(['marketplace.stripe_platform.pilot_payout_maker_ids' => (string) ($makerId + 1)]);
    $this->get($this->screen)->assertDontSeeText('Est. Mon')->assertSeeText('Payments still require review')
        ->assertViewHas('balance', fn ($balance) => $balance['eligible'] === 4325);
    config(['marketplace.stripe_platform.pilot_payout_maker_ids' => (string) $makerId]);
    $this->get($this->screen)->assertSeeText('Est. Mon, Dec 28');
    $statement = Statement::create(['uuid' => (string) Str::uuid(), 'status' => 'transferred', 'maker_id' => $makerId, 'amount_cents' => 4325]);
    LedgerEntry::oldest('id')->first()->update(['statement_id' => $statement->id]);
    $this->get($this->screen)->assertSeeText('once your bank confirms this deposit')->assertDontSeeText('Est. Mon');
    $statement->update(['status' => 'payout_failed']);
    $this->get($this->screen)->assertSeeText('On hold')->assertSeeText('Your last deposit failed')->assertDontSeeText('Est. Mon');
    config(['marketplace.stripe_platform.automatic_payouts' => false]);
    $this->get($this->screen)->assertDontSeeText('Next payout')->assertSeeText('Payments still require review');
    Http::assertNothingSent();
});

it('shows the frozen sale fees, refund and recovery entries to this maker only', function () {
    $other = Maker::create(['name' => 'Another shop', 'slug' => 'another', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Pottery']);
    $line = financeSale($this->maker, 'Summer teacup', now());
    $foreign = financeSale($other, 'Other maker item', now());
    financeSale($this->maker, 'Live item', now(), false);
    LedgerEntry::create(['source_key' => 'mismatch', 'kind' => 'refund', 'amount_cents' => -999,
        'maker_id' => $this->maker->id, 'order_line_id' => $foreign->id]);
    foreach (['refund' => -2162, 'cancellation_fee' => -81, 'transfer_reversal' => 2162] as $kind => $amount) {
        LedgerEntry::create(['source_key' => $kind, 'maker_id' => $this->maker->id, 'order_line_id' => $line->id,
            'kind' => $kind, 'amount_cents' => $amount, 'eligible_at' => now()]);
    }
    $this->get($this->screen)->assertOk()->assertSeeText('After setup')->assertSeeText('Summer teacup')
        ->assertSeeText('Marketplace fee')->assertSeeText('−$5.00')->assertSeeText('Payment processing')
        ->assertSeeText('−$1.75')->assertSeeText('$43.25')->assertDontSeeText('−$5.10')
        ->assertSeeText('Refunds')->assertSeeText('−$21.62')->assertSeeText('Cancellation fees')
        ->assertSeeText('−$0.81')->assertSeeText('Transfer reversals')
        ->assertDontSeeText('Live item')->assertDontSeeText('Other maker item')->assertDontSeeText('−$9.99')
        ->assertDontSee('private@buyer.example.test')->assertDontSee('acct_markets');
    foreach (range(1, 6) as $index) {
        financeSale($this->maker, 'Other teacup '.$index, now());
    }
    $this->get($this->screen)->assertSeeText('Older activity')->assertDontSeeText('Summer teacup');
    $this->get($this->screen.'&activity=2')->assertSeeText('Newer activity')->assertSeeText('Summer teacup');
    Http::assertNothingSent();
});

it('uses the settlement hold for each order and links a missing fulfillment to its exact item', function () {
    $this->travelTo(Carbon::parse('2026-12-21 12:00 UTC'));
    $line = financeSale($this->maker, 'Pine bowl', now()->subDays(4));
    $this->get($this->screen)->assertOk()->assertSeeText('Held until Dec 31, 2026')->assertDontSeeText('Eligible for transfer');
    $line->update(['fulfilled_at' => null, 'fulfillment_status' => 'unfulfilled']);
    LedgerEntry::where('order_line_id', $line->id)->update(['eligible_at' => null]);
    $this->get($this->screen)->assertSeeText('Needs fulfillment')->assertSeeText('Review fulfillment')
        ->assertSee('tab=orders&amp;detail=line-'.$line->id, false)->assertDontSeeText('Held until');
    $line->order->update(['review_required' => true]);
    $this->get($this->screen)->assertSeeText('Payment in review')->assertDontSeeText('Review fulfillment');
    Http::assertNothingSent();
});

it('shows only the entries in the selected payout and exports their exact net with the original fees', function () {
    $first = financeSale($this->maker, " \t=1+2", now()->subDays(15));
    $first->order->update(['number' => '@example']);
    $second = financeSale($this->maker, 'Olive mug', now()->subDays(16));
    $rows = ['shipping' => 500, 'postage' => -425, 'postage_void' => 425, 'postage_adjustment' => -50,
        'refund' => -2162, 'shipping_refund' => -100, 'cancellation_fee' => -80, 'transfer_reversal' => 60];
    foreach ($rows as $kind => $amount) {
        LedgerEntry::create(['source_key' => 'private-provider-key-'.$kind, 'maker_id' => $this->maker->id,
            'order_line_id' => $first->id, 'kind' => $kind, 'amount_cents' => $amount, 'eligible_at' => now()]);
    }
    $statement = Statement::create(['status' => 'transferred', 'uuid' => (string) Str::uuid(), 'maker_id' => $this->maker->id,
        'amount_cents' => 8650 + array_sum($rows), 'bank_reference' => 'tr_hidden']);
    LedgerEntry::where('maker_id', $this->maker->id)->update(['statement_id' => $statement->id]);
    LedgerEntry::create(['source_key' => 'later-debit', 'maker_id' => $this->maker->id,
        'order_line_id' => $first->id, 'kind' => 'refund', 'amount_cents' => -2163]);
    $url = $this->start.'/statements/'.$statement->uuid;
    $this->get($this->screen)->assertOk()->assertSeeText('Sent to Stripe · Pending review')->assertSeeText('−$21.63')
        ->assertSeeText('Sent to Stripe')->assertSee($url);
    $this->get($url)->assertOk()->assertSeeText('2 orders')->assertSeeText('Bank deposit pending')
        ->assertSeeText('Olive mug')->assertSeeText('Payment processing')->assertSeeText('−$1.75')
        ->assertSeeText('Postage adjustments')->assertSeeText('Postage credits')->assertSeeText('−$21.62')
        ->assertDontSeeText('−$21.63')->assertDontSee('tr_hidden')->assertDontSee('private@buyer.example.test');
    $download = $this->get($url.'.csv')->assertOk()->assertDownload('maker-sandbox-payout-'.$statement->uuid.'.csv');
    expect($download->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $csv = $download->streamedContent();
    $lines = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim($csv)));
    $columns = array_shift($lines);
    $data = collect($lines)->map(fn ($line) => array_combine($columns, $line));
    expect($csv)->not->toContain('tr_hidden', 'private@buyer', 'acct_', 'private-provider-key', '-21.63')
        ->and($data)->toHaveCount(10)
        ->and($data->first())->toMatchArray(['mode' => 'sandbox', 'order_number' => "'@example", 'item' => "'=1+2", 'status' => 'On the way',
            'deposit_confirmed_et' => '', 'merchandise_usd' => '50.00', 'marketplace_fee_usd' => '-5.00', 'processing_fee_usd' => '-1.75', 'net_usd' => '43.25'])
        ->and($data->sum(fn ($row) => (int) str_replace('.', '', $row['net_usd'])))->toBe($statement->amount_cents);
    Http::assertNothingSent();
});

it('labels a Stripe transfer as deposited only while the bank deposit evidence matches', function () {
    $line = financeSale($this->maker, 'Milk jug', now()->subDays(16));
    $statement = Statement::create(['status' => 'paid', 'uuid' => (string) Str::uuid(), 'maker_id' => $this->maker->id,
        'amount_cents' => 4325, 'paid_at' => Carbon::parse('2026-12-21 18:00 UTC'), 'bank_reference' => 'tr_undisclosed']);
    LedgerEntry::where('order_line_id', $line->id)->update(['statement_id' => $statement->id]);
    $url = $this->start.'/statements/'.$statement->uuid;
    $this->get($url)->assertOk()->assertSeeText('Bank deposit pending')->assertDontSeeText('Paid by bank')->assertDontSee('tr_undisclosed');
    $attempt = Operation::create(['kind' => 'mm_weekly_transfer', 'subject_id' => $statement->id, 'uuid' => (string) Str::uuid(),
        'status' => 'deposited', 'payload' => ['maker_id' => $this->maker->id, 'source' => 'acct_markets', 'live' => false,
            'request' => ['destination' => 'acct_pottery', 'currency' => 'usd', 'amount' => 4325, 'transfer_group' => 'mm_statement_'.$statement->uuid]],
        'result' => ['transfer_id' => 'tr_undisclosed', 'destination_payment' => 'py_hidden', 'created' => now()->timestamp, 'payout_id' => 'po_hidden']]);
    $this->get($url)->assertOk()->assertSeeText('Bank confirmed Dec 21, 2026')->assertDontSee('po_hidden')->assertDontSee('acct_pottery');
    $this->get($this->screen)->assertSeeText('Bank deposit confirmed')->assertSeeText('Deposited');
    $attempt->update(['result' => [...$attempt->result, 'failed_payout_ids' => ['po_hidden']]]);
    $this->get($url)->assertSeeText('In review')->assertDontSeeText('Bank confirmed');
    $statement->update(['status' => 'payout_failed', 'paid_at' => null]);
    $this->get($url)->assertSeeText('Deposit failed')->assertSeeText('Contact support');
    Http::assertNothingSent();
});

it('protects the statement screen and CSV from mixed ledgers, invalid totals and unauthorized access', function () {
    $line = financeSale($this->maker, 'Tea pot', now());
    $other = Maker::create(['name' => 'Second shop', 'slug' => 'second-shop', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Test']);
    $foreign = financeSale($other, 'Private cup', now());
    $live = financeSale($this->maker, 'Live cup', now(), false);
    $statement = Statement::create(['status' => 'transferred', 'uuid' => (string) Str::uuid(), 'maker_id' => $this->maker->id, 'amount_cents' => 4325]);
    $url = $this->start.'/statements/'.$statement->uuid;
    LedgerEntry::where('order_line_id', $line->id)->update(['statement_id' => $statement->id]);
    foreach ([$foreign, $live] as $invalid) {
        $row = LedgerEntry::where('order_line_id', $invalid->id)->sole();
        $row->update(['statement_id' => $statement->id]);
        $this->get($url)->assertNotFound();
        $this->get($url.'.csv')->assertNotFound();
        $row->update(['statement_id' => null]);
    }
    $statement->update(['amount_cents' => 4300]);
    $this->get($url.'.csv')->assertStatus(409);
    $statement->update(['amount_cents' => 4325, 'status' => 'released']);
    $this->get($url)->assertNotFound();
    $statement->update(['status' => 'transferred', 'maker_id' => $other->id]);
    $this->get($url.'.csv')->assertNotFound();
    $statement->update(['maker_id' => $this->maker->id]);
    $this->membership->update(['role' => 'staff']);
    $this->get($url)->assertForbidden();
    $this->get($url.'.csv')->assertForbidden();
    $this->membership->update(['role' => 'owner', 'active' => false]);
    $this->get($url.'.csv')->assertForbidden();
    $this->membership->update(['active' => true]);
    $this->maker->update(['status' => 'pending']);
    $this->get($url.'.csv')->assertForbidden();
    Http::assertNothingSent();
});

it('shows an offline finance summary and blocks unapproved shops, revoked owners and live credentials', function () {
    $response = $this->get($this->screen)->assertOk()
        ->assertSeeText('Set up payouts')->assertSeeText('Sandbox')->assertDontSee('acct_');
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->maker->update(['status' => 'pending']);
    $this->post($this->start, ['action' => 'start'])->assertForbidden();
    $this->maker->update(['status' => 'approved']);
    $this->membership->update(['active' => false]);
    $this->get($this->screen)->assertForbidden();
    $this->post($this->start, ['action' => 'start'])->assertForbidden();
    $this->membership->update(['active' => true]);
    config(['marketplace.stripe_platform.live' => true]);
    $this->get($this->screen)->assertDontSeeText('Set up payouts')->assertDontSeeText('Sandbox');
    $this->post($this->start, ['action' => 'start'])->assertForbidden();
    Http::assertNothingSent();
});

it('blocks uninvited live payout setup before creating a reservation or calling Stripe', function () {
    config(['marketplace.stripe_platform.live' => true]);
    $this->partialMock(MarketplaceStripePlatform::class)->shouldReceive('enabled')->andReturnTrue();
    $id = $this->maker->id;
    foreach ([null, '', '*', (string) ($id + 1), $id.',*', '0'.$id, $id.':1'] as $list) {
        config(['marketplace.stripe_platform.pilot_payout_maker_ids' => $list]);
        $this->get($this->screen)->assertOk()->assertDontSeeText('Set up payouts');
        $this->post($this->start, ['action' => 'start'])->assertForbidden();
    }
    expect(Operation::where('kind', 'mm_maker_recipient')->exists())->toBeFalse();
    Http::assertNothingSent();
});

it('allows only the invited owner to enroll without expanding the reviewed sales or transfer pilot', function () {
    $id = $this->maker->id;
    $owner = $this->owner->id;
    $key = 'marketplace.stripe_platform.enrollment_pairs';
    config(['marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.pilot_payout_maker_ids' => '999',
        'marketplace.stripe_platform.pilot_buyer_ids' => '7', 'marketplace.stripe_platform.pilot_maker_listings' => '999:88',
        'marketplace.stripe_platform.manual_cards' => true, $key => null]);
    $this->partialMock(MarketplaceStripePlatform::class)->shouldReceive('enabled')->andReturnTrue();
    $scope = MarketplacePilotReview::current()->scope;
    foreach ([$id.':'.($owner + 1), ($id + 1).':'.$owner, "$id:*", "$id:$owner,*", "0$id:$owner", (string) $id] as $invalid) {
        config([$key => $invalid]);
        $this->post($this->start, ['action' => 'start'])->assertForbidden();
    }
    config([$key => "998:99, $id:$owner"]);
    expect(MarketplacePilotReview::current()->scope)->toBe($scope)
        ->and(MarketplacePilotParticipants::permitsPayout($id, true))->toBeFalse()
        ->and(app(MarketplaceMakerSettlements::class)->enabled($id))->toBeFalse();
    $this->get($this->screen)->assertOk()->assertSeeText('Set up payouts');
    Http::assertNothingSent();
    Http::fake(['https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response([], 503)]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup);
    expect(Operation::where('kind', 'mm_maker_recipient')->sole()->status)->toBe('reserved');
    config([$key => null]);
    $this->post($this->start, ['action' => 'start'])->assertForbidden();
    Http::assertSentCount(2);
});

it('checks the live invite again before retrying an unconfirmed recipient', function () {
    $key = 'marketplace.stripe_platform.pilot_payout_maker_ids';
    config(['marketplace.stripe_platform.live' => true, $key => (string) $this->maker->id,
        'marketplace.stripe_platform.automatic_payouts' => false]);
    $this->partialMock(MarketplaceStripePlatform::class)->shouldReceive('enabled')->andReturnTrue();
    Http::fake(['https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response([], 503)]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'unavailable')->assertSessionHasNoErrors();
    $original = Operation::where('kind', 'mm_maker_recipient')->sole();
    config([$key => null]);
    $this->get($this->screen)->assertOk()->assertDontSeeText('Continue setup');
    $this->post($this->start, ['action' => 'start'])->assertForbidden();
    expect($original->fresh()->status)->toBe('reserved');
    Http::assertSentCount(2);
});

it('keeps an existing owner’s return and account management open after their live invitation ends', function () {
    $id = $this->maker->id;
    $key = 'marketplace.stripe_platform.pilot_payout_maker_ids';
    config(['marketplace.stripe_platform.live' => true, $key => '999, '.$id,
        'marketplace.stripe_platform.automatic_payouts' => false]);
    $this->partialMock(MarketplaceStripePlatform::class)->shouldReceive('enabled')->andReturnTrue();
    $metadata = [...$this->recipient['metadata'], 'marketplace_mode' => 'live'];
    $link = [...$this->link, 'livemode' => true];
    $dashboard = 'https://accounts.stripe.com/r/acct_maker#test';
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v1/balance_settings' => Http::response($this->daily),
        'https://api.stripe.com/v2/core/accounts' => Http::response([...$this->incomplete, 'livemode' => true, 'metadata' => $metadata]),
        'https://api.stripe.com/v2/core/accounts/acct_maker*' => Http::response([...$this->recipient, 'livemode' => true, 'metadata' => $metadata]),
        'https://api.stripe.com/v2/core/account_links' => Http::sequence()->push($link)
            ->push([...$link, 'use_case' => ['type' => 'account_dashboard'], 'url' => $dashboard]),
    ]);
    $this->get($this->screen)->assertOk()->assertSeeText('Set up payouts');
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->url);
    $callback = Http::recorded(fn ($r) => $r->url() === 'https://api.stripe.com/v2/core/account_links')
        ->sole()[0]['use_case']['account_onboarding']['return_url'];
    config([$key => '']);
    $this->get($this->screen)->assertOk()->assertSeeText('Continue setup');
    $this->get($callback)->assertRedirect($this->payoutSetup);
    $this->get($this->screen)->assertOk()->assertSeeText('Manage in Stripe');
    $this->post($this->start, ['action' => 'manage'])->assertRedirect($dashboard);
    expect(Http::recorded(fn ($r) => $r->url() === 'https://api.stripe.com/v2/core/accounts'))->toHaveCount(1);
});

it('keeps sandbox setup available when the live invitation list is empty', function () {
    config(['marketplace.stripe_platform.pilot_payout_maker_ids' => '']);
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response($this->incomplete),
        'https://api.stripe.com/v2/core/account_links' => Http::response($this->link),
    ]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->url);
});

it('resumes an expired Stripe link with the original recipient and verifies its status on return', function () {
    $links = [];
    Http::fake(function (Request $request) use (&$links) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        expect($request->hasHeader('Authorization', 'Bearer sk_test_markets'))->toBeTrue()
            ->and($request->header('Stripe-Account'))->toBe($path === '/v1/balance_settings' ? ['acct_maker'] : []);
        if (str_starts_with($path, '/v2/')) {
            $dashboard = $path === '/v2/core/account_links' && data_get($request->data(), 'use_case.type') === 'account_dashboard';
            expect($request->header('Stripe-Version'))->toBe([$dashboard ? '2026-11-18.endive' : TenantStripeConnectionService::ACCOUNTS_V2_VERSION]);
            if ($dashboard) {
                $details = $request['use_case']['account_dashboard'];
                expect(array_keys($details))->toBe(['refresh_url'])
                    ->and($details['refresh_url'])->toStartWith($this->start.'/refresh/');
            }
            if ($request->method() === 'POST') {
                expect($request->hasHeader('Content-Type', 'application/json'))->toBeTrue();
            } else {
                expect($request['include'])->toBe(['defaults', 'configuration.recipient', 'identity', 'requirements']);
            }
        }

        return match ($path) {
            '/v1/account' => Http::response($this->platform),
            '/v1/balance_settings' => Http::response($this->daily),
            '/v2/core/accounts' => Http::response($this->incomplete),
            '/v2/core/accounts/acct_maker' => Http::response(count($links) >= 2 ? $this->recipient : $this->incomplete),
            '/v2/core/account_links' => (function () use ($request, &$links) {
                expect($request['account'])->toBe('acct_maker');
                $type = $request['use_case']['type'];
                $links[] = $request['use_case'][$type];

                return Http::response($type === 'account_dashboard'
                    ? [...$this->link, 'url' => 'https://accounts.stripe.com/r/acct_maker#alu_test_dashboard', 'use_case' => ['type' => $type]]
                    : $this->link);
            })(),
        };
    });
    $this->post($this->start, ['action' => 'start', 'account' => 'acct_other'])->assertRedirect($this->url);
    $this->get($this->screen)->assertOk()->assertSeeText('Continue setup')->assertDontSeeText('Set up payouts');
    $operation = Operation::where('kind', 'mm_maker_recipient')->sole();
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.stripe.com/v2/core/accounts'
        && $request->hasHeader('Idempotency-Key', $operation->uuid) && $request['dashboard'] === 'express'
        && $request['configuration'] === ['recipient' => ['capabilities' => ['stripe_balance' => ['stripe_transfers' => ['requested' => true]]]]]
        && $request['defaults']['responsibilities'] === ['fees_collector' => 'application', 'losses_collector' => 'application']
        && $request['identity']['country'] === 'us' && $request['defaults']['currency'] === 'usd'
        && $request['contact_email'] === $this->owner->email && $request['metadata'] === $this->recipient['metadata']);
    expect($links[0]['refresh_url'])->toStartWith($this->start.'/refresh/')
        ->and(app(MakerStripeOnboarding::class)->destination($this->maker->id))->toBeNull();
    $this->get($links[0]['refresh_url'])->assertRedirect($this->url);
    $this->get($links[0]['return_url'])->assertRedirect($this->payoutSetup);
    expect($operation->fresh()->status)->toBe('incomplete');
    $this->get($links[1]['return_url'])->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'checked');
    $this->get($this->screen)->assertSeeText('Bank connected')->assertSeeText('US banking days')->assertDontSee('acct_maker');
    $this->post($this->start, ['action' => 'manage'])->assertRedirect('https://accounts.stripe.com/r/acct_maker#alu_test_dashboard');
    $this->get($links[2]['refresh_url'])->assertRedirect('https://accounts.stripe.com/r/acct_maker#alu_test_dashboard');
    expect(app(MakerStripeOnboarding::class)->destination($this->maker->id))->toBe('acct_maker')
        ->and($operation->fresh()->result)->toBe(['account' => 'acct_maker'])
        ->and($operation->fresh()->payload['api_version'])->toBe(TenantStripeConnectionService::ACCOUNTS_V2_VERSION)
        ->and(Http::recorded(fn ($r) => $r->url() === 'https://api.stripe.com/v2/core/accounts'))->toHaveCount(1);
    $this->membership->update(['active' => false]);
    expect(app(MakerStripeOnboarding::class)->destination($this->maker->id))->toBeNull();
});

it('returns a signed-out maker to the original payout setup after signing in', function (string $access) {
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response($this->incomplete),
        'https://api.stripe.com/v2/core/account_links' => Http::response($this->link),
        'https://api.stripe.com/v2/core/accounts/acct_maker*' => Http::sequence()->push([
            ...$this->recipient,
            'requirements' => ['entries' => [['minimum_deadline' => ['status' => 'currently_due'], 'awaiting_action_from' => 'stripe']]],
        ])->push($this->recipient),
        'https://api.stripe.com/v1/balance_settings' => Http::response($this->daily),
    ]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->url);
    $link = Http::recorded(fn ($request) => $request->url() === 'https://api.stripe.com/v2/core/account_links')->sole()[0];
    $callback = $link['use_case']['account_onboarding'][$access === 'password' ? 'return_url' : 'refresh_url'];

    $second = Maker::create(['name' => 'Juniper Studio', 'slug' => 'juniper-studio', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Fixtures']);
    Membership::create(['maker_id' => $second->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $choice = $this->post(route('marketplace.public.account.home.save'), ['role' => 'maker', 'maker_id' => $second->id])
        ->assertRedirect(route('marketplace.public.maker.dashboard', $second->id));
    $cookie = collect($choice->headers->getCookies())->sole(fn ($cookie) => str_starts_with($cookie->getName(), 'mm_home_'));
    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    $this->withSession(['marketplace_identity' => null]);
    $account = route('marketplace.public.account', ['role' => 'maker']);
    $this->get($callback)->assertRedirect($account)->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($account)->assertOk()->assertSeeText('Sign in to return to payout setup.')->assertDontSee($callback);
    Http::assertSentCount(3);

    if ($access === 'password') {
        IdentityFactor::create(['identity_id' => $this->owner->id, 'password_hash' => Hash::make('fixture-password-2026'), 'version' => 1]);
        $login = $this->post(route('marketplace.public.password.login'), ['email' => $this->owner->email, 'password' => 'fixture-password-2026', 'role' => 'maker']);
    } else {
        Mail::fake();
        $this->post(route('marketplace.public.account.link'), ['email' => $this->owner->email, 'entry' => 'signin', 'role' => 'maker'])->assertRedirect();
        $email = Mail::sent(MarketplaceSignInMail::class)->sole();
        expect($email->signInUrl)->not->toContain($callback, 'payouts/');
        $login = $this->post($email->signInUrl);
    }
    $login->assertRedirect($this->payoutSetup)->assertSessionHas('maker_payout_feedback.kind', 'resumed');
    $this->get($this->screen)->assertOk()->assertSeeText('Check Stripe for the latest status.')->assertSeeTextInOrder(['Check status', 'Continue setup']);
    $this->get($callback)->assertRedirect($this->payoutSetup)->assertSessionHas('maker_payout_feedback.kind', 'expired');
    Http::assertSentCount(3);

    $this->post($this->start, ['action' => 'check'])->assertRedirect($this->payoutSetup);
    $this->get($this->screen)->assertOk()->assertSeeText('Verification in progress')->assertDontSeeText('Bank connected');
    $this->post($this->start, ['action' => 'check'])->assertRedirect($this->payoutSetup);
    $this->get($this->screen)->assertOk()->assertSeeText('Bank connected');
    expect(Operation::where('kind', 'mm_maker_recipient')->count())->toBe(1);
    expect(Http::recorded(fn ($request) => $request->method() === 'POST'))->toHaveCount(2);
})->with(['password', 'email link']);

it('checks shop ownership again after a signed-out Stripe return', function () {
    Http::fake();
    $this->withSession(['marketplace_identity' => null])->get($this->start.'/return/'.str_repeat('S', 48))
        ->assertRedirect(route('marketplace.public.account', ['role' => 'maker']));
    $another = Identity::create(['email' => 'other@studio.example.test', 'active' => true]);
    IdentityFactor::create(['identity_id' => $another->id, 'password_hash' => Hash::make('fixture-password-2026'), 'version' => 1]);
    $this->post(route('marketplace.public.password.login'), ['email' => $another->email, 'password' => 'fixture-password-2026', 'role' => 'maker'])
        ->assertRedirect(route('marketplace.public.account'))
        ->assertSessionHas('status', 'Use the account that owns the shop to resume payouts.');
    $this->get($this->screen)->assertForbidden();
    $this->get($this->start.'/return/'.str_repeat('S', 48))->assertForbidden();
    Http::assertNothingSent();
});

it('returns an expired Stripe callback to payout setup without making new provider requests', function () {
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response($this->incomplete),
        'https://api.stripe.com/v2/core/account_links' => Http::response($this->link),
    ]);

    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->url);
    $callback = Http::recorded(fn ($request) => $request->url() === 'https://api.stripe.com/v2/core/account_links')
        ->sole()[0]['use_case']['account_onboarding']['return_url'];
    $this->travel(3)->hours();

    $this->get($callback)->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'expired')->assertSessionHasNoErrors();
    $this->get($this->screen)->assertOk()->assertSeeText('Continue setup')->assertDontSee($callback);
    Http::assertSentCount(3);
});

it('keeps the original Stripe account when the setup link fails and gives the maker a recovery path', function () {
    Log::spy();
    $privateProviderMessage = 'bank_1234 private Stripe setup diagnostic';
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response($this->incomplete),
        'https://api.stripe.com/v2/core/accounts/acct_maker?*' => Http::response($this->incomplete),
        'https://api.stripe.com/v2/core/account_links' => Http::sequence()
            ->push(['error' => ['code' => 'api_error', 'message' => $privateProviderMessage]], 503, ['Request-Id' => 'req_Finance503'])
            ->push($this->link),
    ]);

    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'unavailable')->assertSessionHasNoErrors();
    $reference = session('maker_payout_feedback.reference');
    $this->get($this->screen)->assertOk()->assertSee('id="payout-setup"', false)
        ->assertSeeText('Continue setup')->assertDontSee('req_Finance503')
        ->assertDontSee($privateProviderMessage)->assertDontSee('acct_maker');
    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $context['reference'] === $reference
        && $context['step'] === 'create_account_link' && $context['stripe_status'] === 503
        && $context['stripe_request_id'] === 'req_Finance503' && $context['stripe_error_code'] === 'api_error'
        && ! str_contains(json_encode($context), $privateProviderMessage))->once();
    $operation = Operation::where('kind', 'mm_maker_recipient')->sole();
    expect($operation->status)->toBe('incomplete')->and($operation->result['account'])->toBe('acct_maker');

    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->url);
    expect(Http::recorded(fn ($request) => $request->url() === 'https://api.stripe.com/v2/core/accounts'))->toHaveCount(1);
    expect($operation->fresh()->result['account'])->toBe('acct_maker');
});

it('returns a neutral in-progress state if payout setup is already running', function () {
    $makerId = $this->maker->id;
    $key = Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:recipient:test:acct_markets:{$makerId}")->toString();
    $lock = Cache::lock('mm-payouts-'.$key, 150);
    expect($lock->get())->toBeTrue();

    try {
        $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup)
            ->assertSessionHas('maker_payout_feedback.kind', 'busy')->assertSessionHasNoErrors();
        expect(Operation::where('kind', 'mm_maker_recipient')->exists())->toBeFalse();
        Http::assertNothingSent();
    } finally {
        $lock->release();
    }
});

it('distinguishes a marketplace Stripe verification failure from a maker problem', function () {
    Http::fake(['https://api.stripe.com/v1/account' => Http::response([
        'error' => ['message' => 'Private account configuration'],
    ], 403)]);

    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'blocked')
        ->assertSessionHas('maker_payout_feedback.maker_id', $this->maker->id)->assertSessionHasNoErrors();
    $reference = session('maker_payout_feedback.reference');
    expect($reference)->toMatch('/^MM-[A-Z0-9]{10}$/');
    $this->get($this->screen)->assertOk()->assertSeeText($reference)->assertDontSee('Private account configuration');
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

it('does not open another account for a manually assigned shop or a mismatched platform', function () {
    config(['marketplace.supplier_transfers.accounts' => [$this->maker->id => 'acct_historic']]);
    $this->get($this->screen)->assertDontSeeText('Set up payouts');
    $this->post($this->start, ['action' => 'start'])->assertForbidden();
    config(['marketplace.supplier_transfers.accounts' => [], 'marketplace.stripe_platform.account_id' => 'acct_other']);
    $this->post($this->start, ['action' => 'start'])->assertForbidden();
    Http::assertNothingSent();
});

it('resumes the original v1 Express account without creating another recipient', function () {
    $makerId = $this->maker->id;
    $metadata = $this->recipient['metadata'];
    Operation::create(['kind' => 'mm_maker_recipient', 'subject_id' => $makerId, 'status' => 'incomplete',
        'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:recipient:test:acct_markets:{$makerId}")->toString(),
        'payload' => ['owner_id' => $this->owner->id, 'request' => ['type' => 'express', 'metadata' => $metadata]],
        'result' => ['account' => 'acct_legacy']]);
    $recipient = ['id' => 'acct_legacy', 'object' => 'account', 'country' => 'US', 'type' => 'express', 'metadata' => $metadata,
        'details_submitted' => true, 'capabilities' => ['transfers' => 'active'], 'payouts_enabled' => true,
        'settings' => ['payouts' => ['schedule' => ['interval' => 'daily']]]];
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v1/accounts/acct_legacy' => Http::sequence()
            ->push([...$recipient, 'details_submitted' => false])->push($recipient)->push($recipient),
        'https://api.stripe.com/v1/account_links' => Http::response(['object' => 'account_link', 'url' => 'https://connect.stripe.com/setup/c/acct_legacy/token']),
        'https://api.stripe.com/v1/accounts/acct_legacy/login_links' => Http::response(['object' => 'login_link', 'url' => 'https://connect.stripe.com/express/acct_legacy/token']),
    ]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect('https://connect.stripe.com/setup/c/acct_legacy/token');
    $this->post($this->start, ['action' => 'check'])->assertRedirect($this->payoutSetup);
    $this->post($this->start, ['action' => 'manage'])->assertRedirect('https://connect.stripe.com/express/acct_legacy/token');
    expect(app(MakerStripeOnboarding::class)->destination($makerId))->toBe('acct_legacy');
});

it('authorizes automatic bank deposits during setup but pauses transfers on a later schedule change', function () {
    $manual = ['object' => 'balance_settings', 'payouts' => ['schedule' => ['interval' => 'manual'], 'status' => 'enabled']];
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response($this->recipient),
        'https://api.stripe.com/v2/core/accounts/acct_maker?*' => Http::response($this->recipient),
        'https://api.stripe.com/v1/balance_settings' => Http::sequence()->push($manual)->push($this->daily)->push($manual),
    ]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup);
    $service = app(MakerStripeOnboarding::class);
    expect($service->destination($this->maker->id))->toBe('acct_maker');
    $client = app(MarketplaceStripePlatform::class)->client();
    expect(fn () => $service->verifyDestination($client, $this->maker->id, 'acct_maker'))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($service->destination($this->maker->id))->toBeNull()
        ->and(Http::recorded(fn ($r) => $r->url() === 'https://api.stripe.com/v1/balance_settings' && $r->method() === 'POST'))->toHaveCount(1);
    Http::assertSent(fn ($r) => $r->url() === 'https://api.stripe.com/v1/balance_settings' && $r->method() === 'POST'
        && $r->hasHeader('Stripe-Account', 'acct_maker') && $r->data() === ['payouts' => ['schedule' => ['interval' => 'daily']]]);
});

it('offers an owner action if Stripe verifies the bank after the maker leaves onboarding', function () {
    $manual = ['object' => 'balance_settings', 'payouts' => ['schedule' => ['interval' => 'manual'], 'status' => 'enabled']];
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response($this->incomplete),
        'https://api.stripe.com/v2/core/account_links' => Http::response($this->link),
        'https://api.stripe.com/v2/core/accounts/acct_maker?*' => Http::response($this->recipient),
        'https://api.stripe.com/v1/balance_settings' => Http::sequence()->push($manual)->push($manual)->push($this->daily),
    ]);

    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->url);
    $onboarding = app(MakerStripeOnboarding::class);
    expect($onboarding->refreshPending())->toBe(1)
        ->and($onboarding->status($this->maker, $this->owner))->toBe('bank_schedule')
        ->and($onboarding->destination($this->maker->id))->toBeNull();
    Http::assertNotSent(fn ($request) => $request->url() === 'https://api.stripe.com/v1/balance_settings' && $request->method() === 'POST');
    $this->get($this->screen)->assertOk()->assertSeeText('Enable bank deposits')->assertSeeText('Check status');
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup);
    expect($onboarding->destination($this->maker->id))->toBe('acct_maker');
    $this->get($this->screen)->assertSeeText('Bank connected');
    expect(Http::recorded(fn ($r) => $r->url() === 'https://api.stripe.com/v2/core/accounts'))->toHaveCount(1)
        ->and(Http::recorded(fn ($r) => $r->url() === 'https://api.stripe.com/v1/balance_settings' && $r->method() === 'POST'))->toHaveCount(1);
});

it('refuses v2 recipients outside the agreed account, geography, capabilities and liability', function (string $path, mixed $invalid) {
    $recipient = $this->incomplete;
    data_set($recipient, $path, $invalid);
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response($recipient),
    ]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'unavailable')->assertSessionHasNoErrors();
    expect(app(MakerStripeOnboarding::class)->destination($this->maker->id))->toBeNull();
})->with([
    ['livemode', true],
    ['dashboard', 'full'],
    ['identity.country', 'ca'],
    ['applied_configurations', ['merchant', 'recipient']],
    ['defaults.responsibilities.losses_collector', 'stripe'],
    ['defaults.responsibilities.fees_collector', 'stripe'],
    ['defaults.currency', 'cad'],
]);

it('resolves pending verification in the background and never shares dashboard links with another owner', function () {
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v1/balance_settings' => Http::response($this->daily),
        'https://api.stripe.com/v2/core/accounts' => Http::response($this->incomplete),
        'https://api.stripe.com/v2/core/account_links' => Http::response($this->link),
        'https://api.stripe.com/v2/core/accounts/acct_maker?*' => Http::sequence()
            ->push(array_replace_recursive($this->incomplete, ['requirements' => ['entries' => [['awaiting_action_from' => 'stripe']]]]))->push($this->recipient),
    ]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->url);
    $service = app(MakerStripeOnboarding::class);
    expect($service->refreshPending())->toBe(1);
    $this->get($this->screen)->assertSeeText('Verification in progress');
    expect($service->refreshPending())->toBe(1)->and($service->destination($this->maker->id))->toBe('acct_maker');
    $other = Identity::create(['email' => 'other@studio.example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $other->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->post($this->start, ['action' => 'manage'])->assertForbidden();
    Http::assertNotSent(fn ($r) => data_get($r->data(), 'use_case.type') === 'account_dashboard');
});

it('requires verified transfers and automatic bank deposits before releasing the recipient', function (array $changes, string $label) {
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response(array_replace_recursive($this->recipient, $changes)),
        'https://api.stripe.com/v1/balance_settings' => Http::response(['object' => 'balance_settings', 'payouts' => ['status' => 'disabled']]),
    ]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup);
    $this->get($this->screen)->assertSeeText($label)->assertDontSeeText('Bank connected');
    expect(app(MakerStripeOnboarding::class)->destination($this->maker->id))->toBeNull();
})->with([
    'pending review' => [['requirements' => ['entries' => [['minimum_deadline' => ['status' => 'past_due'], 'awaiting_action_from' => 'stripe']]]], 'Verification in progress'],
    'inactive transfers' => [['configuration' => ['recipient' => ['capabilities' => ['stripe_balance' => ['stripe_transfers' => ['status' => 'pending']]]]]], 'Verification in progress'],
    'disabled payouts' => [[], 'Setup needs review'],
    'rejected account' => [['configuration' => ['recipient' => ['capabilities' => ['stripe_balance' => ['payouts' => ['status' => 'rejected']]]]]], 'Setup needs review'],
]);

it('explains a platform profile denial and lets only the original owner resume the frozen setup', function (string $stripeError, string $blockedReason) {
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::sequence()
            ->push(['error' => ['code' => $stripeError, 'message' => 'Private Stripe diagnostic']], 400)
            ->push($this->incomplete),
        'https://api.stripe.com/v2/core/account_links' => Http::response($this->link),
    ]);

    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'blocked')
        ->assertSessionHas('maker_payout_feedback.maker_id', $this->maker->id)->assertSessionHasNoErrors();
    $supportReference = session('maker_payout_feedback.reference');
    expect($supportReference)->toMatch('/^MM-[A-Z0-9]{10}$/');
    $supportUrl = route('marketplace.public.help', ['payout_reference' => $supportReference]);
    $this->get($this->screen)->assertOk()->assertSeeText('Payout setup paused')
        ->assertSeeText('Retry setup')->assertDontSeeText('Continue setup')
        ->assertDontSee('Private Stripe diagnostic')->assertDontSee($stripeError);
    $this->get($this->screen)->assertSeeText('Payout setup paused')
        ->assertSeeText($supportReference)->assertSee($supportUrl);
    $this->get($supportUrl)->assertOk()->assertSeeText('Payout setup reference: '.$supportReference)
        ->assertSeeText('Keep bank and identity details in Stripe.');
    $operation = Operation::where('kind', 'mm_maker_recipient')->sole();
    expect($operation->status)->toBe('reserved')
        ->and($operation->result)->toBe(['blocked' => $blockedReason, 'support_reference' => $supportReference])
        ->and(app(MakerStripeOnboarding::class)->destination($this->maker->id))->toBeNull();
    Http::assertNotSent(fn ($r) => $r->url() === 'https://api.stripe.com/v2/core/account_links');
    $other = Identity::create(['email' => 'other@studio.example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $other->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->post($this->start, ['action' => 'start'])->assertForbidden();

    $this->owner->update(['email' => 'updated@studio.example.test']);
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->start, ['action' => 'start'])->assertRedirect($this->url);
    $requests = Http::recorded(fn ($r) => $r->url() === 'https://api.stripe.com/v2/core/accounts')->values();
    expect($requests)->toHaveCount(2)
        ->and($requests[0][0]->header('Idempotency-Key'))->toBe([$operation->uuid])
        ->and($requests[1][0]->header('Idempotency-Key'))->toBe([$operation->uuid])
        ->and($requests[1][0]->data())->toBe($requests[0][0]->data())
        ->and($operation->fresh()->result)->toBe(['account' => 'acct_maker']);
    $this->get($this->screen)->assertSeeText('Continue setup')->assertDontSeeText('Payout setup paused');
})->with([
    'marketplace loss responsibility not accepted' => ['account_creation_losses_collector_unavailable', 'platform_profile'],
    'marketplace registration required' => ['platform_registration_required', 'connect_registration'],
]);

it('requires review when a platform profile denial outlives the original retry window', function () {
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response(['error' => ['code' => 'account_creation_losses_collector_unavailable']], 400),
    ]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup);
    $this->travel(29)->days();
    $this->get($this->screen)->assertSeeText('Setup needs review')->assertDontSeeText('Retry setup');
    $this->post($this->start, ['action' => 'start'])->assertForbidden();
    expect(Http::recorded(fn ($r) => $r->url() === 'https://api.stripe.com/v2/core/accounts'))->toHaveCount(1);
});

it('replays one frozen account request after an ambiguous result and stops before idempotency expires', function () {
    Http::fake(['https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response([], 503)]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'unavailable')->assertSessionHasNoErrors();
    $this->owner->update(['email' => 'changed@studio.example.test']);
    $this->travel(2)->days();
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'unavailable')->assertSessionHasNoErrors();
    $this->travel(28)->days();
    $this->post($this->start, ['action' => 'start'])->assertForbidden();
    $requests = Http::recorded(fn ($r) => $r->url() === 'https://api.stripe.com/v2/core/accounts')->values();
    expect($requests)->toHaveCount(2)
        ->and($requests[0][0]->header('Idempotency-Key'))->toBe($requests[1][0]->header('Idempotency-Key'))
        ->and($requests[0][0]->data())->toBe($requests[1][0]->data());
    $this->get($this->screen)->assertSeeText('Setup needs review');
});

it('fails closed on a foreign recipient or an unsafe hosted onboarding link', function (string $issue) {
    $recipient = $this->incomplete;
    if ($issue === 'wrong owner') {
        $recipient['metadata']['marketplace_maker_id'] = '1234567';
    } elseif ($issue !== 'unsafe link') {
        $recipient['id'] = $issue;
    }
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->platform),
        'https://api.stripe.com/v2/core/accounts' => Http::response($recipient),
        'https://api.stripe.com/v2/core/account_links' => Http::response([...$this->link, 'url' => 'https://accounts.stripe.com.example.test/r/acct_maker#test']),
    ]);
    $this->post($this->start, ['action' => 'start'])->assertRedirect($this->payoutSetup)
        ->assertSessionHas('maker_payout_feedback.kind', 'unavailable')->assertSessionHasNoErrors();
    expect(app(MakerStripeOnboarding::class)->destination($this->maker->id))->toBeNull();
    if ($issue !== 'unsafe link') {
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'account_links'));
    }
})->with(['wrong owner', 'acct_everbranch', 'acct_markets', 'unsafe link']);
