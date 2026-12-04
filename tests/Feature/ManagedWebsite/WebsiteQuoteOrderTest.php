<?php

use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantForm;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WebsiteInventoryReservation;
use App\Models\WebsiteOrder;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsiteDiscountService;
use App\Services\ManagedWebsite\WebsiteQuoteOrderService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.publishing_enabled' => true, 'managed_website.commerce_enabled' => true, 'managed_website.invoices_enabled' => true]);
    $this->tenant = Tenant::create(['name' => 'Fictional Maker', 'slug' => 'invoice-test']);
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_paid', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    config()->set(['managed_website.editor_tenant_ids' => [$this->tenant->id], 'managed_website.invoice_tenant_ids' => [$this->tenant->id]]);
    $this->actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->actor->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->site = app(ManagedWebsiteService::class)->createSite($this->tenant, $this->actor);
    $this->quotes = app(WebsiteQuoteOrderService::class);
    $this->catalog = app(WebsiteCommerceService::class);
    $this->product = $this->catalog->saveProduct($this->site, ['title' => 'Finished barrel', 'product_type' => 'physical', 'status' => 'active', 'price' => '100.00', 'track_inventory' => true, 'inventory_quantity' => 10, 'is_available' => true]);
    $this->variant = $this->product->variants->first();
    $this->input = ['request_id' => (string) Str::uuid(), 'workflow' => 'quote', 'customer_name' => 'Fictional Buyer', 'customer_email' => 'buyer@example.test', 'customer_phone' => '555-0100', 'lines' => [['website_product_variant_id' => $this->variant->id, 'quantity' => 2, 'unit_price_cents' => 1], ['title' => 'Custom engraving', 'quantity' => 1, 'unit_price_cents' => 2500]], 'tax_cents' => 1000, 'manual_tax_confirmed' => true, 'tax_basis' => 'Fictional staff-verified calculation', 'shipping_cents' => 0, 'fulfillment_method' => 'pickup', 'delivery_confirmed' => true, 'deposit_type' => 'percent', 'deposit_value' => 25];
});

it('prices multi-line quotes on the server, snapshots tracked inventory, and creates only a reviewable native draft', function () {
    $legacy = Order::count();
    $order = $this->quotes->create($this->site, $this->input, $this->actor);
    expect($order->source)->toBe('staff_quote')->and($order->order_status)->toBe('draft')->and($order->subtotal_cents)->toBe(22500)->and($order->total_cents)->toBe(23500)
        ->and(data_get($order->service_request, 'invoice.deposit_cents'))->toBe(5875)
        ->and($order->lines[0]->unit_price_cents)->toBe(10000)->and(data_get($order->lines[0]->snapshot, 'track_inventory'))->toBeTrue()
        ->and(data_get($order->lines[1]->snapshot, 'track_inventory'))->toBeFalse()
        ->and(WebsiteInventoryReservation::count())->toBe(0)->and($this->variant->fresh()->inventory_quantity)->toBe(10)->and(Order::count())->toBe($legacy);
    expect($this->quotes->create($this->site, $this->input, $this->actor)->id)->toBe($order->id)->and(WebsiteOrder::count())->toBe(1);
    Http::assertNothingSent();
});

it('invalidates unbooked freight on draft revision and preserves its prior evidence', function () {
    $order = $this->quotes->create($this->site, $this->input, $this->actor);
    $request = $order->service_request;
    $request['freight'] = ['version' => 3, 'specification' => ['weight_pounds' => 250], 'quotes' => [['reference' => 'Original broker quote']], 'approved' => ['amount_cents' => 25000]];
    $request['other_evidence'] = 'Retained source reference';
    $order->update(['service_request' => $request]);
    $revised = $this->quotes->revise($order, $this->input, $this->actor, 1);
    expect(data_get($revised->service_request, 'freight.version'))->toBe(4)
        ->and(data_get($revised->service_request, 'freight.specification'))->toBeNull()
        ->and(data_get($revised->service_request, 'freight.quotes'))->toBe([])
        ->and(data_get($revised->service_request, 'other_evidence'))->toBe('Retained source reference');
    $history = $revised->events->firstWhere('event_type', 'invoice_version_replaced');
    expect(data_get($history->data, 'snapshot.service_request.freight.quotes.0.reference'))->toBe('Original broker quote');
    $request = $revised->service_request;
    $request['freight']['booking'] = ['reference' => 'Original carrier booking'];
    $revised->update(['service_request' => $request]);
    expect(fn () => $this->quotes->revise($revised, $this->input, $this->actor, 2))->toThrow(HttpException::class, 'original freight booking');
});

it('retains prior versions, freezes issued terms, and accepts exactly the issued quote once', function () {
    $order = $this->quotes->create($this->site, $this->input, $this->actor);
    $revised = [...$this->input, 'lines' => [['title' => 'Custom large barrel', 'quantity' => 1, 'unit_price_cents' => 50001]]];
    $order = $this->quotes->revise($order, $revised, $this->actor, 1);
    expect(data_get($order->service_request, 'invoice.version'))->toBe(2)->and($order->events->where('event_type', 'invoice_version_replaced'))->toHaveCount(1);
    $history = $order->events->firstWhere('event_type', 'invoice_version_replaced');
    expect(data_get($history->data, 'snapshot.total_cents'))->toBe(23500);
    expect(fn () => $this->quotes->issue($order, $this->actor, 1))->toThrow(HttpException::class);
    $order = $this->quotes->issue($order, $this->actor, 2);
    expect($order->order_status)->toBe('quote')->and(data_get($order->service_request, 'invoice.accepted_at'))->toBeNull();
    expect(fn () => $this->quotes->revise($order, $revised, $this->actor, 2))->toThrow(HttpException::class);
    expect(fn () => $this->quotes->accept($order, 1))->toThrow(HttpException::class);
    $order = $this->quotes->accept($order, 2);
    $order = $this->quotes->accept($order, 2);
    expect($order->order_status)->toBe('open')->and($order->events->where('event_type', 'quote_accepted'))->toHaveCount(1)->and($order->payments)->toHaveCount(0);
    Http::assertNothingSent();
});

it('supports fixed deposits and one staff discount, with an exact undiscouted remaining balance', function () {
    $input = [...$this->input, 'workflow' => 'draft', 'manual_discount' => ['type' => 'percent', 'value' => 10, 'reason' => 'Fictional preferred customer'], 'deposit_type' => 'fixed', 'deposit_value' => 4001];
    $order = $this->quotes->create($this->site, $input, $this->actor);
    expect($order->discount_cents)->toBe(2250)->and($order->total_cents)->toBe(21250)->and(data_get($order->service_request, 'invoice.deposit_cents'))->toBe(4001)->and($order->total_cents - data_get($order->service_request, 'invoice.deposit_cents'))->toBe(17249);
    $order = $this->quotes->issue($order, $this->actor, 1);
    expect($order->order_status)->toBe('open')->and($order->source)->toBe('staff_draft_invoice');
});

it('enforces eligible items, nonstacking, expiration and locked per-invoice code issue limits', function () {
    $discounts = app(WebsiteDiscountService::class);
    $discount = $discounts->save($this->site, ['code' => 'launch10', 'type' => 'percent', 'value' => 10, 'enabled' => true, 'maximum_issues' => 1, 'eligible_variant_ids' => [$this->variant->id]], $this->actor);
    $input = [...$this->input, 'discount_code' => 'launch10'];
    $first = $this->quotes->create($this->site, $input, $this->actor);
    $second = $this->quotes->create($this->site, [...$input, 'request_id' => (string) Str::uuid()], $this->actor);
    expect($first->discount_cents)->toBe(2000);
    $this->quotes->issue($first, $this->actor, 1);
    $this->quotes->issue($first, $this->actor, 1);
    expect($discount->fresh()->issued_count)->toBe(1);
    expect(fn () => $this->quotes->issue($second, $this->actor, 1))->toThrow(HttpException::class, 'limit');
    expect(fn () => $this->quotes->create($this->site, [...$this->input, 'request_id' => (string) Str::uuid(), 'discount_code' => 'launch10', 'manual_discount' => ['type' => 'fixed', 'value' => 1, 'reason' => 'No stacking']], $this->actor))->toThrow(HttpException::class, 'cannot be combined');
    $expired = $discounts->save($this->site, ['code' => 'OLD', 'type' => 'fixed', 'value' => 100, 'enabled' => true, 'expires_at' => now()->subMinute()->toIso8601String()], $this->actor);
    expect(fn () => $this->quotes->create($this->site, [...$this->input, 'request_id' => (string) Str::uuid(), 'discount_code' => $expired->code], $this->actor))->toThrow(HttpException::class, 'expired');
});

it('rejects duplicate catalog lines, unconfirmed tax, out-of-scope actors and disabled invoice gates', function () {
    $duplicate = [...$this->input, 'lines' => [$this->input['lines'][0], $this->input['lines'][0]]];
    expect(fn () => $this->quotes->create($this->site, $duplicate, $this->actor))->toThrow(HttpException::class, 'repeated');
    $order = $this->quotes->create($this->site, [...$this->input, 'manual_tax_confirmed' => false], $this->actor);
    expect(fn () => $this->quotes->issue($order, $this->actor, 1))->toThrow(HttpException::class, 'tax');
    $stranger = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now()]);
    expect(fn () => $this->quotes->create($this->site, $this->input, $stranger))->toThrow(HttpException::class);
    config()->set('managed_website.invoice_tenant_ids', []);
    expect(fn () => $this->quotes->create($this->site, $this->input, $this->actor))->toThrow(HttpException::class);
    Http::assertNothingSent();
});

it('renders usable quote admin screens and converts dollar inputs without floating point pricing', function () {
    $this->actingAs($this->actor)->get(route('managed-website.invoices.create', ['tenant' => $this->tenant->slug]))->assertOk()->assertSee('Save and review draft')->assertSee('Agreed custom / quote unit price');
    $form = [...$this->input, 'lines' => [['title' => 'Handmade fixture', 'quantity' => 3, 'unit_price' => '123.45']], 'tax' => '12.34', 'delivery_charge' => '0.00', 'deposit_type' => 'fixed', 'deposit_value' => '50.01'];
    $this->post(route('managed-website.invoices.store', ['tenant' => $this->tenant->slug]), $form)->assertRedirect();
    $order = WebsiteOrder::query()->sole();
    expect($order->subtotal_cents)->toBe(37035)->and($order->tax_cents)->toBe(1234)->and(data_get($order->service_request, 'invoice.deposit_cents'))->toBe(5001);
    $this->get(route('managed-website.invoices.show', ['order' => $order, 'tenant' => $this->tenant->slug]))->assertOk()->assertSee('Issue final quote');
    $this->get(route('managed-website.invoices.discounts', ['tenant' => $this->tenant->slug]))->assertOk()->assertSee('Maximum issued invoices');
});

it('prefills the precise inquiry option and keeps freight requirements in a manually reviewed draft', function (string $finish) {
    $this->variant->update(['title' => 'Natural', 'options' => ['shipping_mode' => 'ltl']]);
    $choice = $this->product->variants()->create(['tenant_id' => $this->tenant->id, 'title' => $finish, 'price_cents' => 219900, 'is_available' => true, 'options' => ['shipping_mode' => 'ltl']]);
    $form = TenantForm::create(['tenant_id' => $this->tenant->id, 'slug' => 'connected-website-quote', 'name' => 'Website quote', 'status' => 'active', 'channel' => 'website']);
    $notes = "Delivery: 10 Example Road, NC 27000\nLocation: Residence. Unloading: Liftgate needed. Site access: Limited access. Appointment requested.\n".str_repeat('Extra room for the carrier. ', 43);
    $request = FormSubmission::create(['tenant_id' => $this->tenant->id, 'tenant_form_id' => $form->id, 'source' => 'managed_website_quote', 'source_key' => (string) Str::uuid(),
        'status' => 'submitted', 'submitter_name' => 'Fictional Buyer', 'submitter_email' => $this->input['customer_email'],
        'payload' => ['productSlug' => $this->product->handle, 'variantId' => $choice->id, 'variant_title' => $finish, 'finish' => $finish, 'quantity' => 3, 'notes' => trim($notes)],
        'metadata' => ['site_id' => $this->site->id]]);
    $entry = route('managed-website.invoices.create', ['tenant' => $this->tenant->slug, 'quote_request_id' => $request->id]);
    $this->actingAs($this->actor)->get($entry)->assertOk()->assertViewHas('quoteVariant', fn ($v) => $v->id === $choice->id)
        ->assertViewHas('freightInquiry', true)->assertSee(trim($notes))->assertSee('value="ltl_freight" selected', false);
    $input = [...$this->input, 'quote_request_id' => $request->id, 'fulfillment_method' => 'ltl_freight', 'delivery_details' => trim($notes),
        'delivery_confirmed' => false, 'manual_tax_confirmed' => false, 'lines' => [['website_product_variant_id' => $choice->id, 'quantity' => 3]]];
    $draft = $this->quotes->create($this->site, $input, $this->actor);
    expect($draft->order_status)->toBe('draft')->and($draft->lines->sole()->website_product_variant_id)->toBe($choice->id)
        ->and($draft->lines->sole()->quantity)->toBe(3)->and($draft->lines->sole()->product_type)->toBe('physical')
        ->and($draft->lines->sole()->invoiceTitle())->toContain($finish)->and(data_get($draft->service_request, 'invoice.delivery_details'))->toBe(trim($notes));
    expect(fn () => $this->quotes->issue($draft, $this->actor, 1))->toThrow(HttpException::class, 'tax');
    $reviewedTax = $this->quotes->revise($draft, [...$input, 'manual_tax_confirmed' => true], $this->actor, 1);
    expect(fn () => $this->quotes->issue($reviewedTax, $this->actor, 2))->toThrow(HttpException::class, 'delivery');
    $choice->update(['is_available' => false]);
    $this->get($entry)->assertOk()->assertViewHas('quoteVariant', fn ($v) => $v === null)->assertSee('could not be matched')->assertSee($finish);
    $request->update(['payload' => collect($request->payload)->except(['variantId', 'variant_title'])->all()]);
    $this->get($entry)->assertOk()->assertViewHas('quoteVariant', fn ($v) => $v === null);
    $request->update(['payload' => [...$request->payload, 'variantId' => $this->variant->id, 'productSlug' => 'a-different-product']]);
    $this->get($entry)->assertOk()->assertViewHas('quoteVariant', fn ($v) => $v === null);
    $request->update(['metadata' => ['site_id' => $this->site->id + 1]]);
    $this->get($entry)->assertNotFound();
    Http::assertNothingSent();
})->with(['Dark walnut with antique bands', 'Burnt wood with black bands']);
