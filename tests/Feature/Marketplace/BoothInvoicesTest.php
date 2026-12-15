<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\BoothInvoice;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\StripeWebhookEvent;
use App\Models\Tenant;
use App\Models\TenantBillingReceipt;
use App\Models\User;
use App\Services\Marketplace\MarketPlan;
use App\Services\Marketplace\MarketProgramHq;
use App\Services\Marketplace\PilotPolicy;
use App\Services\Marketplace\VendorDesk;
use App\Services\Pos\PosStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->withoutVite();
    $staff = User::factory()->create();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->organizer = Identity::create(['email' => 'fair@example.test', 'active' => true]);
    $this->member = Identity::create(['email' => 'shop@example.test', 'active' => true]);
    $this->market = Market::create(['name' => 'Paper fair', 'slug' => 'paper-fair', 'status' => 'published', 'address' => '12 Test Lane',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => $staff->id, 'timezone' => 'America/New_York']);
    MarketOrganizer::create(['market_id' => $this->market->id, 'identity_id' => $this->organizer->id,
        'requested_name' => $this->market->name, 'status' => 'approved', 'reviewed_by' => $staff->id]);

    Http::preventStrayRequests();
    Queue::fake();
    config(['marketplace.booth_invoices' => true, 'pos_live.enabled' => true, 'pos_live.square_environment' => 'sandbox',
        'pos_live.runtime_id' => 'market_qa_2026', 'pos_live.square_application_id' => 'TEST-APP', 'marketplace.booth_signature_key' => 'fake-hook-key', 'enterprise.runtime' => false,
        'marketplace.booth_deposits' => true, 'marketplace_alerts.email_enabled' => false,
        'database.connections.booth_pos_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);

    // SquareClient enforces a real transaction boundary. Give the POS its own disposable database,
    // separate from the feature suite's wrapping transaction.
    $db = DB::connection('booth_pos_test');
    $db->getSchemaBuilder()->create('pos_live_connections', function (Blueprint $t) {
        $t->char('id', 32)->primary();
        $t->string('runtime_id');
        $t->unsignedBigInteger('tenant_id');
        $t->string('merchant_id');
        $t->string('provider_location_id');
        $t->string('environment');
        $t->longText('credentials');
        $t->boolean('active');
        $t->timestamp('verified_at');
    });
    $store = new PosStore($db, app('encrypter'));
    app()->instance(PosStore::class, $store);
    $tenant = Tenant::create(['name' => 'Soap test store', 'slug' => 'soap-market-test']);
    $staff->forceFill(['email' => $this->organizer->email, 'is_active' => true, 'email_verified_at' => now()])->save();
    $staff->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $connectionId = str_repeat('c', 32);
    $store->rows('connections', $tenant->id)->insert($store->values($tenant->id, [
        'id' => $connectionId, 'environment' => 'sandbox', 'active' => true, 'verified_at' => now(), 'merchant_id' => 'SHOP',
        'provider_location_id' => 'LOCATION', 'credentials' => $store->encrypt(['access_token' => 'fixture-token', 'expires_at' => now()->addMonth()->toIso8601String()]),
    ]));
    $this->binding = Operation::create(['actor_user_id' => $staff->id, 'kind' => 'booth_binding', 'uuid' => (string) Str::uuid(), 'status' => 'active', 'subject_id' => $this->market->id,
        'payload' => ['tenant_id' => $tenant->id, 'identity_id' => $this->organizer->id, 'connection_id' => $connectionId,
            'runtime' => $store->runtime(), 'merchant' => 'SHOP', 'location' => 'LOCATION']]);
    $this->host = 'https://marketsandmakers.test';
    $this->org = ['marketplace_identity' => $this->organizer->id];
    $this->base = $this->host.'/organizer/markets/'.$this->market->id;
    $this->payments = $this->base.'/payments';
    $this->hook = $this->host.'/webhooks/booth-invoices';
    $this->postHook = function (string $merchant = 'SHOP', bool $valid = true) {
        $json = json_encode(['type' => 'invoice.payment_made', 'merchant_id' => $merchant, 'data' => ['object' => ['invoice' => ['id' => 'I1']]]], JSON_THROW_ON_ERROR);
        $signature = base64_encode(hash_hmac('sha256', $this->hook.$json, config('marketplace.booth_signature_key'), true));

        return $this->call('POST', $this->hook, [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_SQUARE_HMACSHA256_SIGNATURE' => $valid ? $signature : 'invalid'], $json);
    };
    $desk = app(VendorDesk::class);
    $desk->configure($this->market->id, $this->organizer, ['revision' => 0, 'confirmation' => 'payment', 'overdue' => 'release', 'hold_hours' => 72]);
    $this->offer = function (string $name) use ($desk) {
        $vendor = $desk->invite($this->market->id, $this->organizer, ['revision' => 1, 'name' => $name, 'contact_email' => $name.'@example.test', 'fee' => '70.00']);
        $desk->respond($vendor, null, $vendor->invite_token, ['revision' => 1, 'action' => 'accept']);

        return $vendor->refresh();
    };
    $this->vendor = ($this->offer)('Soap');
    $this->issue = ['action' => 'issue', 'vendor_id' => $this->vendor->id, 'revision' => $this->vendor->revision, 'consent' => 1];
    $state = $this->provider = (object) ['status' => 'UNPAID', 'paid' => 0, 'refund' => 0, 'version' => 2, 'failed' => null, 'orderIntent' => null,
        'paymentLocation' => 'LOCATION', 'invoiceLocation' => 'LOCATION', 'paymentCurrency' => 'USD', 'calls' => []];
    Http::fake(['https://connect.squareupsandbox.com/*' => function ($request) use ($state) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        $data = $request->data();
        $state->calls[$path][] = $data;
        if ($path === $state->failed) {
            return Http::response([], 503);
        }
        if ($path === '/v2/orders') {
            $state->orderIntent = $data['order']['reference_id'];
        }
        if ($path === '/v2/invoices/I1/cancel') {
            $state->status = 'CANCELED';
            $state->version++;
        }
        $payload = match ($path) {
            '/oauth2/token/status' => ['merchant_id' => $state->merchant ?? 'SHOP', 'client_id' => $state->app ?? 'TEST-APP',
                'scopes' => $state->scopes ?? ['PAYMENTS_READ', 'PAYMENTS_WRITE', 'PAYMENTS_WRITE_ADDITIONAL_RECIPIENTS']],
            '/v2/payments' => ['payment' => ['id' => 'BOOKING']],
            '/v2/payments/BOOKING' => ['payment' => ['id' => 'BOOKING', 'status' => 'COMPLETED',
                'location_id' => $state->paymentLocation, 'reference_id' => $state->calls['/v2/payments'][0]['reference_id'],
                'application_details' => ['application_id' => $state->paymentApp ?? 'TEST-APP'], 'source_type' => 'CARD',
                'total_money' => ['amount' => $state->total ?? 7175, 'currency' => $state->paymentCurrency],
                'amount_money' => ['amount' => $state->total ?? 7175, 'currency' => $state->paymentCurrency],
                'app_fee_money' => ['amount' => $state->appFee ?? 175, 'currency' => 'USD']]],
            '/v2/refunds' => ['refund' => ['id' => 'CREDIT']],
            '/v2/refunds/CREDIT' => ['refund' => ['id' => 'CREDIT', 'payment_id' => 'BOOKING', 'status' => $state->refundState ?? 'COMPLETED',
                'location_id' => 'LOCATION', 'amount_money' => ['amount' => 75, 'currency' => 'USD'],
                'app_fee_money' => ['amount' => 75, 'currency' => 'USD']]],
            '/v2/locations/LOCATION' => ['location' => ['id' => 'LOCATION', 'merchant_id' => 'SHOP', 'status' => 'ACTIVE', 'currency' => 'USD',
                'country' => 'US', 'capabilities' => ['CREDIT_CARD_PROCESSING']]],
            '/v2/merchants/SHOP' => ['merchant' => ['id' => 'SHOP', 'status' => 'ACTIVE']],
            '/v2/customers' => ['customer' => ['id' => 'C1']],
            '/v2/orders' => ['order' => ['id' => 'O1', 'location_id' => 'LOCATION']],
            '/v2/invoices' => ['invoice' => ['id' => 'I1', 'version' => 1]],
            '/v2/invoices/I1/publish','/v2/invoices/I1/cancel' => ['ok' => true],
            '/v2/invoices/I1' => ['invoice' => ['id' => 'I1', 'order_id' => 'O1', 'location_id' => $state->invoiceLocation, 'primary_recipient' => ['customer_id' => 'C1'],
                'status' => $state->status, 'version' => $state->version, 'public_url' => 'https://square.link/fixture']],
            '/v2/orders/O1' => ['order' => ['id' => 'O1', 'reference_id' => $state->orderIntent, 'location_id' => 'LOCATION',
                'total_money' => ['amount' => 7000, 'currency' => 'USD'], 'tenders' => $state->paid > 2000 ? [['payment_id' => 'P1'], ['payment_id' => 'P2']] : ($state->paid ? [['payment_id' => 'P1']] : [])]],
            '/v2/payments/P1','/v2/payments/P2' => ['payment' => ['id' => basename($path), 'status' => 'COMPLETED', 'location_id' => $state->paymentLocation,
                'order_id' => 'O1', 'amount_money' => ['amount' => basename($path) === 'P1' ? 2000 : $state->paid - 2000, 'currency' => $state->paymentCurrency],
                'refunded_money' => ['amount' => basename($path) === 'P1' ? min(2000, $state->refund) : max(0, $state->refund - 2000), 'currency' => 'USD']]],
            default => throw new RuntimeException('Unexpected simulated payment request'),
        };

        return Http::response($payload);
    }]);
});

afterEach(function () {
    DB::purge('booth_pos_test');
});

it('issues an opted-in invoice and reconciles only verified payment and refund deltas once', function () {
    $this->withSession($this->org)->post($this->payments, [...$this->issue, 'consent' => 0])->assertSessionHasErrors('consent');
    Http::assertNothingSent();
    $this->post($this->payments, [...$this->issue, 'deposit' => '20.00'])->assertRedirect()->assertSessionHasNoErrors();
    $invoice = BoothInvoice::sole();
    $s = $this->provider;
    $details = $s->calls['/v2/invoices'][0]['invoice'];
    expect($invoice->state)->toBe('open')->and($invoice->amount_cents)->toBe(7000)
        ->and($details['delivery_method'])->toBe('SHARE_MANUALLY')
        ->and($details['payment_requests'][0]['fixed_amount_requested_money']['amount'])->toBe(2000)
        ->and(array_column($details['payment_requests'], 'automatic_payment_source'))->toBe(['NONE', 'NONE']);
    $this->get($this->vendor->privateUrl())->assertOk()->assertSee('https://square.link/fixture');
    $this->get($this->host.'/vendor-offer/'.$this->vendor->id)->assertNotFound()->assertDontSee('square.link');
    $this->get($this->base.'/vendors')->assertOk()->assertSee('View outstanding Square invoice');
    $update = $this->base.'/vendors/'.$this->vendor->id;
    foreach ([['action' => 'save', 'booth' => 'B2', 'fee' => '10'], ['action' => 'release'], ['action' => 'payment', 'method' => 'cash', 'amount' => '5']] as $action) {
        $this->post($update, [...$action, 'revision' => 2])->assertSessionHasErrors('invoice');
    }
    $this->post($this->payments, $this->issue)->assertSessionHasErrors('invoice');
    $count = count($s->calls['/v2/invoices/I1']);
    ($this->postHook)('SHOP', false)->assertForbidden();
    ($this->postHook)('OTHER')->assertNoContent();
    expect($s->calls['/v2/invoices/I1'])->toHaveCount($count);
    $s->version++;
    $s->status = 'PARTIALLY_PAID';
    $s->paid = 2000;
    ($this->postHook)()->assertNoContent();
    ($this->postHook)()->assertNoContent();
    expect($this->vendor->refresh()->paid_cents)->toBe(2000)->and($this->vendor->status)->toBe('invited');
    $s->version++;
    $s->status = 'PAID';
    $s->paid = 7000;
    $s->paymentLocation = 'UNRELATED';
    ($this->postHook)()->assertConflict();
    $s->paymentLocation = 'LOCATION';
    $s->paymentCurrency = 'CAD';
    ($this->postHook)()->assertConflict();
    expect($this->vendor->refresh()->paid_cents)->toBe(2000);
    $s->paymentCurrency = 'USD';
    ($this->postHook)()->assertNoContent();
    ($this->postHook)()->assertNoContent();
    expect($invoice->refresh()->state)->toBe('paid')->and($invoice->open_vendor)->toBeNull()
        ->and($this->vendor->refresh()->paid_cents)->toBe(7000)->and($this->vendor->status)->toBe('confirmed');
    $s->version++;
    $s->status = 'PARTIALLY_REFUNDED';
    $s->refund = 450;
    ($this->postHook)()->assertNoContent();
    ($this->postHook)()->assertNoContent();
    expect($this->vendor->refresh()->balanceCents())->toBe(450)->and($this->vendor->ledger)->toHaveCount(4)
        ->and($invoice->refresh()->refunded_cents)->toBe(450);
    $s->version--;
    $s->status = 'UNPAID';
    $s->paid = 0;
    ($this->postHook)()->assertNoContent();
    expect($invoice->refresh()->state)->toBe('part_refund')->and($this->vendor->refresh()->balanceCents())->toBe(450);
});

it('fails closed across markets, other merchants and runtime boundaries before payment calls', function () {
    $this->withSession(['marketplace_identity' => $this->member->id])->post($this->payments, $this->issue)->assertNotFound();
    $other = $this->market->replicate();
    $other->slug = 'unrelated-market';
    $other->save();
    MarketOrganizer::create(['market_id' => $other->id, 'identity_id' => $this->organizer->id, 'status' => 'approved', 'requested_name' => 'Unrelated']);
    $this->withSession($this->org)->post($this->host.'/organizer/markets/'.$other->id.'/payments', $this->issue)->assertNotFound();
    $this->post($this->payments, [...$this->issue, 'revision' => 1])->assertConflict();
    expect(BoothInvoice::count())->toBe(0);
    $original = $this->binding->payload;
    $this->binding->update(['payload' => [...$original, 'tenant_id' => $original['tenant_id'] + 1]]);
    $this->post($this->payments, $this->issue)->assertForbidden();
    $this->binding->update(['payload' => [...$original, 'connection_id' => 'no-such-connection']]);
    $this->post($this->payments, $this->issue)->assertSessionHasErrors('invoice');
    $this->binding->update(['payload' => $original]);
    config(['pos_live.runtime_id' => 'other_fixture']);
    $this->post($this->payments, $this->issue)->assertConflict();
    expect(BoothInvoice::count())->toBe(0);
    Http::assertNothingSent();
});

it('retains original intent after uncertain publishing and continues expiring other unpaid holds', function () {
    $s = $this->provider;
    $s->failed = '/v2/invoices/I1/publish';
    $this->withSession($this->org)->post($this->payments, $this->issue)->assertSessionHasErrors('invoice');
    $invoice = BoothInvoice::sole();
    expect($invoice->state)->toBe('review')->and($invoice->provider_invoice)->toBe('I1');
    $this->post($this->payments, $this->issue)->assertSessionHasErrors('invoice');
    $s->failed = null;
    $this->post($this->payments, ['action' => 'retry', 'invoice_id' => $invoice->id])->assertSessionHasNoErrors()->assertRedirect();
    expect($invoice->refresh()->state)->toBe('open')->and($s->calls['/v2/customers'])->toHaveCount(1)
        ->and($s->calls['/v2/orders'])->toHaveCount(1)->and($s->calls['/v2/invoices'])->toHaveCount(1)
        ->and($s->calls['/v2/invoices/I1/publish'])->toHaveCount(2)
        ->and($s->calls['/v2/invoices/I1/publish'][0]['idempotency_key'])->toBe($s->calls['/v2/invoices/I1/publish'][1]['idempotency_key']);
    $other = ($this->offer)('Fabric');
    $this->travel(73)->hours();
    $this->artisan('marketplace:vendor-reminders')->assertSuccessful();
    expect($this->vendor->refresh()->status)->toBe('invited')->and($other->refresh()->status)->toBe('expired');
    $this->post($this->payments, ['action' => 'cancel', 'invoice_id' => $invoice->id, 'cancel_invoice' => 1])->assertSessionHasNoErrors();
    expect($invoice->refresh()->state)->toBe('canceled');
    $this->artisan('marketplace:vendor-reminders')->assertSuccessful();
    expect($this->vendor->refresh()->status)->toBe('expired');
});

it('rejects late balances and frees a vendor after read-only provider verification fails', function () {
    $this->vendor->update(['due_on' => now()->addDays(5)->toDateString()]);
    $this->withSession($this->org)->post($this->payments, $this->issue)->assertSessionHasErrors('invoice');
    Http::assertNothingSent();
    expect(BoothInvoice::count())->toBe(0);
    $this->vendor->update(['due_on' => null]);
    $this->provider->failed = '/v2/locations/LOCATION';
    $this->post($this->payments, $this->issue)->assertSessionHasErrors('invoice');
    expect(BoothInvoice::sole()->state)->toBe('failed')->and(BoothInvoice::sole()->open_vendor)->toBeNull();
    $this->post($this->base.'/vendors/'.$this->vendor->id, ['action' => 'payment', 'revision' => 2, 'amount' => '10.00', 'method' => 'cash'])->assertSessionHasNoErrors();
    expect($this->vendor->refresh()->paid_cents)->toBe(1000);
});

it('suppresses links after workspace revocation but still records payment already made', function () {
    $this->withSession($this->org)->post($this->payments, $this->issue)->assertSessionHasNoErrors();
    $invoice = BoothInvoice::sole();
    $this->get($this->vendor->privateUrl())->assertSee('https://square.link/fixture');
    User::findOrFail($this->binding->actor_user_id)->tenants()->detach($invoice->tenant_id);
    $this->get($this->vendor->privateUrl())->assertOk()->assertDontSee('square.link');
    $this->post($this->payments, ['action' => 'cancel', 'invoice_id' => $invoice->id, 'cancel_invoice' => 1])->assertForbidden();
    $s = $this->provider;
    $s->version++;
    $s->status = 'PAID';
    $s->paid = 7000;
    ($this->postHook)()->assertNoContent();
    expect($this->vendor->refresh()->paid_cents)->toBe(7000);
});

it('locks the verified paid workspace rate to the enrolled event only', function () {
    $tenant = $this->binding->payload['tenant_id'];
    $actor = User::findOrFail($this->binding->actor_user_id);
    PilotPolicy::publish(['first_event_free' => false], 1, $actor);
    TenantBillingReceipt::create(['tenant_id' => $tenant, 'provider' => 'stripe', 'provider_receipt_id' => 'in_fixture',
        'invoice_number' => 'TEST-1', 'status' => 'paid', 'currency' => 'USD', 'source_event_id' => 'evt_fixture',
        'billing_period_starts_at' => now()->subDay(), 'billing_period_ends_at' => now()->addDay(),
        'subtotal_amount_cents' => 5000, 'tax_amount_cents' => 0, 'total_amount_cents' => 5000, 'paid_at' => now()]);
    $plans = app(MarketPlan::class);
    $quote = fn () => $plans->quote($this->market->id, $this->organizer->id);
    expect($quote())->toMatchArray(['discount' => false, 'bps' => 250, 'cap' => 7500, 'offline_cents' => 100]);
    StripeWebhookEvent::create(['event_id' => 'evt_fixture', 'event_type' => 'invoice.paid', 'status' => 'processed',
        'tenant_id' => $tenant, 'livemode' => true, 'processed_at' => now()]);
    expect($quote())->toMatchArray(['discount' => true, 'bps' => 200, 'cap' => 5000, 'offline_cents' => 75]);
    $plans->enroll($this->market->id, $this->organizer, 5000, $quote()['fingerprint'], 'organizer');
    $this->travel(2)->days();
    expect($quote())->toMatchArray(['payer' => 'organizer', 'discount' => true, 'bps' => 200, 'cap' => 5000, 'offline_cents' => 75]);
    Http::assertNothingSent();
});

it('rejects organizer-initiated payments, disabled paths, stale terms and the wrong sandbox shop or app', function () {
    $offer = $this->vendor->privateUrl();
    $request = ['action' => 'sandbox-pay', 'fee_consent' => 1, 'revision' => $this->vendor->revision, 'offer' => str_repeat('a', 64)];
    $this->withSession($this->org)->post($this->payments, $request)->assertForbidden();
    $this->post($offer, $request)->assertForbidden();
    config(['marketplace.booth_sandbox_fees' => true, 'pos_live.square_environment' => 'production']);
    $this->post($offer, $request)->assertForbidden();
    $this->post($this->payments, ['action' => 'sandbox-refund', 'credit_id' => 1, 'test' => 1])->assertForbidden();
    config(['pos_live.square_environment' => 'sandbox']);
    $this->post($this->payments, $request)->assertForbidden();
    $this->post($offer, $request)->assertConflict();
    Http::assertNothingSent();
    PilotPolicy::publish(['first_event_free' => false], 1, User::findOrFail($this->binding->actor_user_id));
    $plans = app(MarketPlan::class);
    $quote = $plans->quote($this->market->id, $this->organizer->id);
    $plans->enroll($this->market->id, $this->organizer, $quote['cap'], $quote['fingerprint'], 'vendor');
    $this->post($offer, $request)->assertConflict();
    $request['offer'] = $this->get($offer)->assertOk()->viewData('booking')['signature'];
    $this->post($this->host.'/vendor-offer/'.$this->vendor->id, $request)->assertNotFound();
    $this->post($offer, ['fee_consent' => 0] + $request)->assertSessionHasErrors('fee_consent');
    $this->post($offer, ['revision' => 1] + $request)->assertConflict();
    $this->post(($this->offer)('Other')->privateUrl(), $request)->assertConflict();
    $original = $this->binding->payload;
    $this->binding->update(['payload' => ['merchant' => 'CHANGED'] + $original]);
    $this->post($offer, $request)->assertConflict();
    $this->binding->update(['payload' => $original]);
    Http::assertNothingSent();
    $this->provider->merchant = 'UNRELATED';
    $this->post($offer, $request)->assertConflict();
    $this->provider->merchant = 'SHOP';
    $this->provider->app = 'UNRELATED';
    $this->post($offer, $request)->assertConflict();
    $this->provider->app = 'TEST-APP';
    $this->provider->scopes = ['PAYMENTS_WRITE', 'PAYMENTS_READ'];
    $this->post($offer, $request)->assertConflict();
    expect(Operation::where('kind', 'booth_sandbox_payment')->count())->toBe(0);
    expect($this->provider->calls)->not->toHaveKey('/v2/payments');
    expect($this->vendor->refresh()->paid_cents)->toBe(0);
});

it('verifies a sandbox application fee and refunds only the vendor excess once without reducing booth rent', function () {
    config(['marketplace.booth_sandbox_fees' => true]);
    PilotPolicy::publish(['first_event_free' => false, 'booth_cap_cents' => 100, 'booth_retail_cap_cents' => 100],
        1, User::findOrFail($this->binding->actor_user_id));
    $plans = app(MarketPlan::class);
    $quote = $plans->quote($this->market->id, $this->organizer->id);
    $plans->enroll($this->market->id, $this->organizer, 100, $quote['fingerprint'], 'vendor');
    $this->withSession($this->org)->get($this->payments)->assertOk()->assertSee('Square Sandbox')->assertSee('$1.75 vendor fee');
    $offer = $this->vendor->privateUrl();
    $booking = $this->get($offer)->assertOk()->assertSee('Booking fee $1.75')->assertSee('Test payment · $71.75')->viewData('booking');
    $request = ['action' => 'sandbox-pay', 'fee_consent' => 1, 'offer' => $booking['signature'], 'revision' => $this->vendor->revision,
        'source_id' => 'ignored', 'amount_money' => 1, 'location_id' => 'UNRELATED'];
    $provider = $this->provider;
    $provider->appFee = 99;
    $this->post($offer, $request)->assertConflict();
    expect($this->vendor->refresh()->paid_cents)->toBe(0);
    $this->post($this->payments, $this->issue)->assertSessionHasErrors('invoice');
    $provider->appFee = 175;
    $provider->paymentApp = 'WRONG';
    $this->post($offer, $request)->assertConflict();
    $provider->paymentApp = 'TEST-APP';
    $this->post($offer, $request)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($offer, $request)->assertConflict();
    expect(Audit::where('action', 'market.booking_consent')->count())->toBe(1)
        ->and(Operation::where('kind', 'booth_sandbox_payment')->sole()->result)->toMatchArray(['organizer_before_processing_cents' => 7000, 'app_fee_cents' => 175])
        ->and($provider->calls['/v2/payments'])->toHaveCount(1)
        ->and($provider->calls['/v2/payments/BOOKING'])->toHaveCount(3)
        ->and($provider->calls['/v2/payments'][0])->toMatchArray(['location_id' => 'LOCATION', 'source_id' => 'cnon:card-nonce-ok', 'amount_money' => ['amount' => 7175, 'currency' => 'USD'],
            'app_fee_money' => ['amount' => 175, 'currency' => 'USD']])
        ->and($this->vendor->refresh()->paid_cents)->toBe(7000)->and($this->vendor->status)->toBe('confirmed')
        ->and(BoothInvoice::count())->toBe(0);
    $this->travelTo($this->market->ends_at->copy()->addHour());
    $day = $this->market->ends_at->copy()->setTimezone('America/New_York')->toDateString();
    $close = ['day' => $day, 'complete' => 1, 'opening' => 0, 'counted' => 0, 'version' => 0, 'source' => 'report'];
    $this->post($this->base.'/closeout', $close)->assertRedirect()->assertSessionHasNoErrors();
    $close['version'] = Operation::where('kind', 'mm_closeout_organizer')->sole()->id;
    $this->post($this->base.'/closeout', $close)->assertRedirect()->assertSessionHasNoErrors();
    $credit = Operation::where('kind', 'booth_sandbox_credit')->sole();
    expect($credit->status)->toBe('queued')->and($credit->payload['cents'])->toBe(75)
        ->and($provider->calls)->not->toHaveKey('/v2/refunds')
        ->and(app(MarketProgramHq::class)->snapshot())->toMatchArray(['pilot_estimate' => 100, 'pilot_vendor_credits' => 75, 'pilot_collected' => null]);
    $refund = ['action' => 'sandbox-refund', 'credit_id' => $credit->id, 'test' => 1, 'amount' => 7000];
    $provider->refundState = 'PENDING';
    $this->post($this->payments, $refund)->assertConflict();
    expect($credit->refresh()->status)->toBe('review');
    $provider->refundState = 'COMPLETED';
    $this->post($this->payments, $refund)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->payments, $refund)->assertConflict();
    expect($provider->calls['/v2/refunds'])->toHaveCount(1)
        ->and($provider->calls['/v2/refunds/CREDIT'])->toHaveCount(2)
        ->and($provider->calls['/v2/refunds'][0])
        ->toMatchArray(['payment_id' => 'BOOKING', 'amount_money' => ['amount' => 75, 'currency' => 'USD'], 'app_fee_money' => ['amount' => 75, 'currency' => 'USD']])
        ->and($credit->refresh()->status)->toBe('refunded')->and($this->vendor->refresh()->balanceCents())->toBe(0);
});

it('routes the agreed shares to the original sandbox location and reuses one intent after a lost response', function (string $payer, int $total, int $merchant, int $credit) {
    config(['marketplace.booth_sandbox_fees' => true]);
    PilotPolicy::publish(['first_event_free' => false, 'booth_cap_cents' => 100, 'booth_retail_cap_cents' => 100], 1, User::findOrFail($this->binding->actor_user_id));
    $plans = app(MarketPlan::class);
    $terms = $plans->quote($this->market->id, $this->organizer->id);
    $plans->enroll($this->market->id, $this->organizer, $terms['cap'], $terms['fingerprint'], $payer);
    $offer = $this->vendor->privateUrl();
    $quote = $this->get($offer)->assertOk()->viewData('booking');
    expect($quote)->toMatchArray(['total' => $total, 'fee' => $total - 7000, 'location' => 'TION']);
    $body = ['action' => 'sandbox-pay', 'fee_consent' => 1, 'offer' => $quote['signature'], 'revision' => $this->vendor->revision];
    $this->provider->total = $total;
    $this->provider->failed = '/v2/payments';
    $this->post($offer, $body)->assertRedirect()->assertSessionHasErrors('payment');
    $this->get($offer)->assertOk()->assertSee('Check original test payment');
    $this->provider->failed = null;
    $this->post($offer, $body)->assertRedirect()->assertSessionHasNoErrors();
    $this->get($offer)->assertOk()->assertSee('Sandbox receipt')->assertDontSee('name="fee_consent"', false);
    $attempts = $this->provider->calls['/v2/payments'];
    expect($attempts)->toHaveCount(2)->and($attempts[0])->toBe($attempts[1])
        ->and($attempts[0])->toMatchArray(['location_id' => 'LOCATION', 'amount_money' => ['amount' => $total, 'currency' => 'USD'],
            'app_fee_money' => ['amount' => 175, 'currency' => 'USD']])
        ->and(Operation::where('kind', 'booth_sandbox_payment')->sole()->result['organizer_before_processing_cents'])->toBe($merchant)
        ->and($this->vendor->refresh()->paid_cents)->toBe(7000);
    $this->travelTo($this->market->ends_at->copy()->addHour());
    $day = $this->market->ends_at->copy()->setTimezone('America/New_York')->toDateString();
    $this->withSession($this->org)->post($this->base.'/closeout', ['day' => $day, 'complete' => 1, 'opening' => 0,
        'counted' => 0, 'version' => 0, 'source' => 'report'])->assertRedirect()->assertSessionHasNoErrors();
    expect(Operation::where('kind', 'booth_sandbox_organizer_credit')->sole()->payload['cents'])->toBe($credit)
        ->and(Operation::where('kind', 'booth_sandbox_credit')->first()?->payload['cents'] ?? 0)->toBe(75 - $credit);
    $this->get($this->payments)->assertOk()->assertSee('Organizer credit');
})->with([['split', 7087, 6912, 38], ['organizer', 7000, 6825, 75]]);
