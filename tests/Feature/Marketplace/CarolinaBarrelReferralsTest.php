<?php

use App\Models\FormSubmission;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantForm;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsiteQuoteOrderService;
use App\Services\Marketplace\CarolinaBarrelReferrals;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test', 'managed_website.editor_enabled' => true, 'managed_website.publishing_enabled' => true,
        'managed_website.commerce_enabled' => true, 'managed_website.invoices_enabled' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $this->tenant = Tenant::create(['name' => 'Carolina Barrel Co.', 'slug' => ConnectedWebsiteService::SLUG]);
    $this->merchant = Tenant::create(['name' => 'Marketplace', 'slug' => 'market-referral-tests']);
    Store::create(['tenant_id' => $this->merchant->id, 'name' => 'Marketplace', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available',
        'enabled_status' => 'enabled', 'billing_status' => 'add_on_paid', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    config(['managed_website.editor_tenant_ids' => [$this->tenant->id], 'managed_website.invoice_tenant_ids' => [$this->tenant->id]]);
    $this->seller = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->seller->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->site = app(ManagedWebsiteService::class)->createSite($this->tenant, $this->seller);
    $this->site->update(['settings' => [...(array) $this->site->settings, 'connected_renderer' => ConnectedWebsiteService::RENDERER]]);
    $this->form = TenantForm::create(['tenant_id' => $this->tenant->id, 'slug' => 'connected-website-quote', 'name' => 'Website quote', 'status' => 'active', 'channel' => 'website']);
    $this->inquire = fn (array $values = []) => FormSubmission::create(array_replace_recursive([
        'tenant_id' => $this->tenant->id, 'tenant_form_id' => $this->form->id, 'source' => 'managed_website_quote',
        'source_key' => 'connected:'.Str::uuid(), 'status' => 'submitted', 'submitted_at' => now(),
        'submitter_email' => 'private-buyer@example.test', 'normalized_payload' => ['type' => 'quote', 'affiliateCode' => 'markets-and-makers',
            'quantity' => 7, 'productSlug' => 'convertible-lift-barrel-bar', 'notes' => 'PRIVATE BUYER NOTES'],
        'metadata' => ['site_id' => $this->site->id, 'renderer' => ConnectedWebsiteService::RENDERER],
    ], $values));
    $this->lead = ($this->inquire)();
    $product = app(WebsiteCommerceService::class)->saveProduct($this->site, ['title' => 'Convertible Lift Barrel Bar',
        'product_type' => 'physical', 'status' => 'active', 'price' => '2200.00', 'is_available' => true]);
    $this->quote = app(WebsiteQuoteOrderService::class);
    $this->input = ['request_id' => (string) Str::uuid(), 'workflow' => 'quote', 'customer_name' => 'Fictional buyer',
        'customer_email' => 'private-buyer@example.test', 'quote_request_id' => $this->lead->id, 'lines' => [
            ['website_product_variant_id' => $product->variants->first()->id, 'quantity' => 2],
            ['title' => 'Lift Barrel', 'quantity' => 4, 'unit_price_cents' => 500],
        ], 'tax_cents' => 0, 'manual_tax_confirmed' => true, 'tax_basis' => 'Fixture', 'shipping_cents' => 0, 'fulfillment_method' => 'pickup',
        'delivery_confirmed' => true, 'deposit_type' => 'none'];
    $this->report = fn () => app(CarolinaBarrelReferrals::class)->report()->getCollection()->sole();
    $this->terms = fn () => config(['marketplace_barrel_referrals.agreement_reference' => 'fixture-written-agreement',
        'marketplace_barrel_referrals.effective_on' => now()->subYear()->toDateString(), 'marketplace_barrel_referrals.return_window_days' => 30]);
});

it('reconciles distinct issued orders to confirmed quantities, live funds and the agreed return window', function () {
    $report = $this->report;
    expect($report()['estimate_cents'])->toBe(280000);
    $draft = $this->quote->create($this->site, $this->input, $this->seller);
    expect($report()['estimate_cents'])->toBe(280000);
    $order = $this->quote->issue($draft, $this->seller, 1);
    expect($report()['orders'][0]['state'])->toBe('Quote issued')->and($report()['estimate_cents'])->toBe(80000);
    // A later draft for the same inquiry overwrites the editable latest-draft pointer.
    $second = $this->quote->create($this->site, [...$this->input, 'request_id' => (string) Str::uuid()], $this->seller);
    expect($this->lead->fresh()->metadata['priced_quote_order_id'])->toBe($second->id);
    $order = $this->quote->accept($order, 1);
    expect($report()['orders'][0]['state'])->toBe('Awaiting full payment')->and($report()['estimate_cents'])->toBe(80000);
    $payment = $order->payments()->create(['tenant_id' => $this->tenant->id, 'provider' => 'stripe', 'status' => 'paid', 'currency' => 'usd',
        'provider_payment_intent_id' => 'pi_referral_fixture', 'amount_cents' => $order->total_cents,
        'metadata' => ['checkout_version' => 2, 'livemode' => false, 'paid_confirmed' => true]]);
    $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
    expect($report()['orders'][0]['state'])->toBe('Payment evidence under review');
    $payment->update(['metadata' => [...$payment->metadata, 'livemode' => true]]);
    expect($report()['orders'][0]['state'])->toBe('Awaiting fulfillment');
    $order->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    expect($report()['orders'][0]['state'])->toBe('Awaiting applicable agreement')->and($report()['payable_cents'])->toBe(0);
    ($this->terms)();
    expect($report()['orders'][0]['state'])->toBe('Return window open');
    $this->travel(31)->days();
    expect($report()['payable_cents'])->toBe(80000)->and($report()['payable_cents'])->toBe(80000);
    $payment->update(['metadata' => [...$payment->metadata, 'refunds' => [['status' => 'pending', 'amount_cents' => 100]]]]);
    expect($report()['orders'][0]['state'])->toBe('Refund under review')->and($report()['payable_cents'])->toBe(0);
    $payment->update(['metadata' => [...$payment->metadata, 'refunds' => [['status' => 'failed']]]]);
    expect($report()['payable_cents'])->toBe(80000);
    $order->update(['payment_status' => 'partially_refunded', 'refunded_cents' => 100]);
    expect($report()['estimate_cents'])->toBe(0)->and($report()['payable_cents'])->toBe(0);
    $order->update(['payment_status' => 'refunded', 'refunded_cents' => $order->total_cents]);
    expect($report()['orders'][0]['state'])->toBe('Refunded')->and($report()['payable_cents'])->toBe(0);
    $order->update(['cancelled_at' => now()]);
    expect($report()['orders'][0]['state'])->toBe('Cancelled');
    expect($order->payments()->count())->toBe(1);
    Http::assertNothingSent();
});

it('shows only explicitly referred inquiries on the seller site to verified marketplace operators', function () {
    ($this->inquire)(['normalized_payload' => ['affiliateCode' => 'another-partner']]);
    ($this->inquire)(['normalized_payload' => ['productSlug' => 'chair']]);
    ($this->inquire)(['metadata' => ['site_id' => $this->site->id + 10]]);
    ($this->inquire)(['source' => 'managed_website']);
    ($this->inquire)(['tenant_id' => $this->merchant->id]);
    $unlinked = $this->quote->create($this->site, [...$this->input, 'quote_request_id' => null], $this->seller);
    $this->lead->update(['metadata' => [...$this->lead->metadata, 'priced_quote_order_id' => $unlinked->id]]);
    expect(($this->report)()['orders'])->toBe([]);
    $url = 'https://app.theeverbranch.test/marketplace/operations/barrel-referrals';
    $this->get($url)->assertRedirect();
    $this->actingAs($this->seller)->get($url)->assertForbidden();
    $operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $operator->tenants()->attach($this->merchant, ['role' => 'admin', 'membership_active' => true]);
    $response = $this->actingAs($operator)->get($url.'?tenant_id='.$this->tenant->id)->assertOk()
        ->assertSeeText('The rate is provisional')->assertSeeText('$2,800.00')->assertSeeText('$0.00')
        ->assertDontSee('private-buyer@example.test')->assertDontSee('PRIVATE BUYER NOTES')->assertDontSee($unlinked->number);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->get('https://marketsandmakers.test/marketplace/operations/barrel-referrals')->assertNotFound();
    Http::assertNothingSent();
});
