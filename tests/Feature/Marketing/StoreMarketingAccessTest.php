<?php

use App\Models\MarketingCampaign;
use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantModuleState;
use App\Models\TenantSite;
use App\Models\User;
use App\Services\Billing\SelfServicePurchaseEligibility;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
    $tenant = $this->tenant = Tenant::query()->create(['name' => 'Fictional Books', 'slug' => 'fictional-books']);
    $owner = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $owner->tenants()->attach($tenant, ['role' => 'owner', 'membership_active' => true]);
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct',
        'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store']]);
    $this->grant = static function (string ...$keys) use ($tenant): void {
        foreach ($keys as $key) {
            TenantModuleEntitlement::query()->create(['tenant_id' => $tenant->id, 'module_key' => $key,
                'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included',
                'entitlement_source' => 'self_service_purchase', 'price_source' => 'store_offer']);
        }
    };
    ($this->grant)('customers', 'messaging', 'managed_website', 'wishlist', 'reviews', 'rewards');
    $purchase = Mockery::mock(SelfServicePurchaseEligibility::class);
    $purchase->shouldReceive('paidForTenant', 'hasVerifiedPurchase')->andReturn(true);
    app()->instance(SelfServicePurchaseEligibility::class, $purchase);
    $this->customer = MarketingProfile::query()->create(['tenant_id' => $tenant->id, 'first_name' => 'Fictional',
        'last_name' => 'Reader', 'email' => 'reader@example.test', 'phone' => '+12025550100']);
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id]);
});

test('paid Store direct replies do not grant marketing actions or accept forged marketing posts', function (): void {
    TenantSite::query()->create(['tenant_id' => $this->tenant->id, 'status' => 'draft', 'subdomain' => $this->tenant->slug, 'public_enabled' => false]);
    $this->get(route('managed-website.inbox.index', ['tenant' => $this->tenant->slug]))->assertOk();
    $this->get(route('marketing.customers'))->assertOk()->assertSee('data-message-customer-url=""', false);
    $this->get(route('marketing.customers.show', $this->customer))->assertOk()
        ->assertSeeText('Email customer')->assertDontSeeText('Text customer')
        ->assertDontSeeText('Open Prefilled SMS Draft')->assertDontSeeText('Open Prefilled Email Draft')
        ->assertDontSeeText('Add Profile To Selected Campaign')->assertDontSeeText('Create One-Off Recommendation');
    foreach (['marketing.messages.send', 'marketing.campaigns', 'marketing.send.all-opted-in'] as $route) {
        $this->get(route($route))->assertForbidden();
    }
    foreach (['sms', 'email'] as $channel) {
        $this->get(route('marketing.message-templates.create', ['channel' => $channel]))->assertForbidden();
        $this->post(route('marketing.message-templates.store'), ['channel' => $channel])->assertForbidden();
    }
    foreach (['marketing.messages.execute', 'marketing.messages.send-test', 'marketing.campaigns.store', 'marketing.send.all-opted-in.submit'] as $route) {
        $this->post(route($route), ['channel' => 'both'])->assertForbidden();
    }
    Mail::assertNothingSent();
    Http::assertNothingSent();
});

test('Store SMS grants permit texting without email marketing or campaign creation', function (): void {
    ($this->grant)('integrations', 'sms');
    $this->get(route('marketing.customers'))->assertOk()->assertSee('data-message-customer-url="'.route('marketing.messages.send').'"', false);
    $this->get(route('marketing.customers.show', $this->customer))->assertOk()
        ->assertSeeText('Text customer')->assertSeeText('Open Prefilled SMS Draft')
        ->assertDontSeeText('Open Prefilled Email Draft')->assertDontSeeText('Add Profile To Selected Campaign');
    $this->get(route('marketing.messages.send'))->assertOk();
    $this->get(route('marketing.message-templates.create', ['channel' => 'sms']))->assertOk();
    $this->get(route('marketing.message-templates.create', ['channel' => 'email']))->assertForbidden();
    $this->post(route('marketing.campaigns.store'))->assertForbidden();
});

test('Store campaigns and mailbox need separate channel grants for outbound marketing', function (bool $bulk): void {
    ($this->grant)('integrations', 'email', 'campaigns');
    if ($bulk) {
        ($this->grant)('bulk_email_marketing');
    }
    $page = $this->get(route('marketing.customers.show', $this->customer))->assertOk()
        ->assertSeeText('Add Profile To Selected Campaign')->assertDontSeeText('Text customer');
    $draft = $this->get(route('marketing.message-templates.create', ['channel' => 'email']));
    if ($bulk) {
        $page->assertSeeText('Open Prefilled Email Draft');
        $draft->assertOk();
    } else {
        $page->assertDontSeeText('Open Prefilled Email Draft');
        $draft->assertForbidden();
        $this->post(route('marketing.send.all-opted-in.submit'), ['channel' => 'email'])->assertForbidden();
    }
    $this->post(route('marketing.send.all-opted-in.submit'), ['channel' => 'both'])->assertForbidden();
    $this->post(route('marketing.messages.send-test'))->assertForbidden();
    $campaign = MarketingCampaign::query()->create(['tenant_id' => $this->tenant->id,
        'name' => 'Fictional campaign', 'status' => 'draft', 'channel' => 'sms']);
    $this->post(route('marketing.campaigns.send-approved-sms', $campaign))->assertForbidden();
    if (! $bulk) {
        $this->post(route('marketing.campaigns.send-smoke-test-email', $campaign))->assertForbidden();
    }
})->with(['mailbox only' => false, 'bulk email enabled' => true]);

test('a disabled Store text channel cannot be reopened from a saved link', function (): void {
    ($this->grant)('integrations', 'sms');
    TenantModuleState::query()->updateOrCreate(['tenant_id' => $this->tenant->id, 'module_key' => 'sms'], ['enabled_override' => false]);
    $this->get(route('marketing.messages.send'))->assertForbidden();
    $this->post(route('marketing.messages.execute'))->assertForbidden();
    $this->get(route('marketing.customers.show', $this->customer))->assertOk()->assertDontSeeText('Text customer');
});

test('legacy Standard marketing actions retain the existing role checks', function (): void {
    $this->tenant->accessProfile->update(['metadata' => ['self_service_registration' => true]]);
    $this->get(route('marketing.customers.show', $this->customer))->assertOk()
        ->assertSeeText('Text customer')->assertSeeText('Open Prefilled Email Draft')->assertSeeText('Add Profile To Selected Campaign');
    $this->get(route('marketing.messages.send'))->assertOk();
});

test('Store owner adds a customer in one step, reviews duplicates and restores their history after login', function () {
    $owner = auth()->user();
    $this->get(route('marketing.customers.create'))->assertOk()->assertSeeText('Save customer')->assertDontSeeText('Next step');
    $contact = ['first_name' => 'Ada', 'last_name' => 'Rivera', 'email' => 'ada@example.test', 'phone' => '(312) 555-0102',
        'notes' => 'Pickup on Fridays', 'accepts_email_marketing' => true, 'accepts_sms_marketing' => true];
    $this->post(route('marketing.customers.store-create'), $contact)->assertSessionHasNoErrors()->assertRedirect();
    $ada = MarketingProfile::where('tenant_id', $this->tenant->id)->where('email', 'ada@example.test')->sole();
    expect($ada->accepts_email_marketing)->toBeFalse()->and($ada->accepts_sms_marketing)->toBeFalse();
    $this->postJson(route('marketing.customers.store-create'), ['phone' => '0'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    $this->post(route('marketing.customers.store-create'), ['email' => 'ADA@example.test'])->assertOk()->assertSeeText('This contact matches an existing customer');
    $this->post(route('marketing.customers.store-create'), ['phone' => '+13125550102'])->assertOk()->assertSeeText('Ada Rivera');
    $this->get(route('marketing.customers', ['search' => 'Ada Rivera']))->assertOk()->assertSeeText('Ada Rivera')->assertDontSeeText('Fictional Reader');
    $this->get(route('marketing.customers', ['search' => '3125550102']))->assertOk()->assertSeeText('Ada Rivera');
    $this->post(route('marketing.customers.bulk-archive'), ['profile_ids' => [$ada->id], 'action' => 'archive'])->assertRedirect();
    $this->flushSession();
    $this->actingAs($owner->fresh())->withSession(['tenant_id' => $this->tenant->id]);
    $this->get(route('marketing.customers'))->assertOk()->assertDontSeeText('Ada Rivera');
    $this->get(route('marketing.customers', ['status' => 'archived']))->assertOk()->assertSeeText('Ada Rivera');
    $this->post(route('marketing.customers.store-create'), ['email' => $ada->email])->assertOk()->assertSeeText('(archived)');
    $this->post(route('marketing.customers.bulk-archive'), ['profile_ids' => [$ada->id], 'action' => 'restore'])->assertRedirect();
    $this->get(route('marketing.customers.show', $ada))->assertOk()->assertSee('Pickup on Fridays');
    expect($ada->fresh()->archived_at)->toBeNull()->and(MarketingProfile::where('tenant_id', $this->tenant->id)->count())->toBe(2);
    Mail::assertNothingSent();
    Http::assertNothingSent();
});

test('Store contact CSV preview isolates businesses, excludes invalid and repeated rows, and is single use', function () {
    $foreign = Tenant::create(['name' => 'Other Books', 'slug' => 'other-fictional-books']);
    $hidden = MarketingProfile::create(['tenant_id' => $foreign->id, 'first_name' => 'Outside',
        'notes' => 'Restricted note', 'email' => 'ada@example.test', 'normalized_email' => 'ada@example.test']);
    $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('contacts.csv',
        "\xEF\xBB\xBFFirst Name,Last Name,Email,Phone,Notes,Accepts Email Marketing\nAda,Rivera,ada@example.test,3125550102,\"=2+2\",yes\nAgain,,aDA@example.test,,,yes\nBad,,oops,,,\nExisting,,reader@example.test,,,\n");
    $page = $this->post(route('marketing.customers.import.preview'), ['file' => $file])->assertOk()
        ->assertSeeText('1 ready')->assertSeeText('3 skipped')->assertSeeText('Matches row 2.')->assertSeeText('Existing customer')
        ->assertDontSeeText('Outside')->assertDontSeeText('Restricted note');
    expect(MarketingProfile::where('tenant_id', $this->tenant->id)->count())->toBe(1);
    $token = $page->viewData('preview')['token'];
    $this->postJson(route('marketing.customers.import'), ['token' => $token])->assertUnprocessable();
    $payload = ['token' => $token, 'confirmed' => '1', 'email' => 'override@example.test'];
    $this->post(route('marketing.customers.import'), $payload)->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('marketing.customers.import'), $payload)->assertSessionHasErrors('file');
    $ada = MarketingProfile::where('tenant_id', $this->tenant->id)->where('email', 'ada@example.test')->sole();
    expect($ada->accepts_email_marketing)->toBeFalse()->and($ada->accepts_sms_marketing)->toBeFalse();
    $csv = $this->get(route('marketing.customers.export', ['search' => 'rivera']))->assertOk()->streamedContent();
    expect($csv)->toContain('ada@example.test', "'=2+2")->not->toContain('Outside', 'Restricted note', 'reader@example.test');
    $this->postJson(route('marketing.customers.bulk-archive'), ['profile_ids' => [$hidden->id], 'action' => 'archive'])->assertOk()->assertJsonPath('affected', 0);
    expect($hidden->fresh()->archived_at)->toBeNull();
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

test('Store import rolls back earlier rows when a match appears between review and save', function () {
    $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('contacts.csv', "Email\nfirst@example.test\nsecond@example.test\n");
    $token = $this->post(route('marketing.customers.import.preview'), ['file' => $file])->assertOk()->viewData('preview')['token'];
    $this->post(route('marketing.customers.store-create'), ['email' => 'second@example.test'])->assertRedirect();
    $this->post(route('marketing.customers.import'), ['token' => $token, 'confirmed' => true])->assertSessionHasErrors('file');
    expect(MarketingProfile::where('tenant_id', $this->tenant->id)->where('email', 'first@example.test')->exists())->toBeFalse();
    $this->post(route('marketing.customers.import.preview'), ['file' => \Illuminate\Http\UploadedFile::fake()
        ->createWithContent('contacts.csv', "First Name,Last Name\nAda,Rivera\n")])->assertSessionHasErrors('file');
    Mail::assertNothingSent();
});

test('Store edits preserve omitted fields and keep consent and duplicate contacts separate', function () {
    $other = MarketingProfile::create(['tenant_id' => $this->tenant->id, 'email' => 'other@example.test', 'first_name' => 'Another']);
    $customer = $this->customer;
    $customer->update(['notes' => 'Original', 'accepts_email_marketing' => true, 'accepts_sms_marketing' => true]);
    $uri = route('marketing.customers.update', $customer);
    $this->patch($uri, ['first_name' => 'Updated'])->assertSessionDoesntHaveErrors();
    expect($customer->refresh()->notes)->toBe('Original')->and($customer->email)->toBe('reader@example.test');
    $this->patchJson($uri, ['phone' => '0'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    $this->patchJson($uri, ['email' => strtoupper($other->email)])->assertUnprocessable();
    expect($customer->fresh()->email)->toBe('reader@example.test');
    $this->patch($uri, ['email' => 'newaddress@example.test', 'accepts_email_marketing' => true])->assertSessionDoesntHaveErrors();
    expect($customer->refresh()->accepts_email_marketing)->toBeFalse()->and($customer->accepts_sms_marketing)->toBeTrue();
    Mail::assertNothingSent();
});

test('Store conversation view separates self-reported senders from reviewed order links', function () {
    $tenant = $this->tenant;
    $site = TenantSite::create(['tenant_id' => $tenant->id, 'status' => 'draft', 'subdomain' => $tenant->slug, 'public_enabled' => false]);
    $form = \App\Models\TenantForm::create(['tenant_id' => $tenant->id, 'slug' => 'contact', 'name' => 'Contact', 'status' => 'active', 'channel' => 'website']);
    foreach (['reader@example.test' => 'Exact sender', 'other-reader@example.test' => 'Different sender'] as $email => $name) {
        \App\Models\FormSubmission::create(['tenant_id' => $tenant->id, 'tenant_form_id' => $form->id,
            'source' => 'managed_website', 'source_key' => (string) \Illuminate\Support\Str::uuid(), 'submitted_at' => now(),
            'submitter_email' => $email, 'submitter_name' => $name, 'status' => 'submitted', 'payload' => ['message' => 'Hello']]);
    }
    $order = \App\Models\WebsiteOrder::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'number' => 'WEB-BOOK-218',
        'lookup_token' => \Illuminate\Support\Str::random(56), 'currency' => 'usd', 'source' => 'native', 'payment_status' => 'paid',
        'paid_at' => now(), 'fulfillment_status' => 'unfulfilled', 'fulfillment_method' => 'ship', 'subtotal_cents' => 1500,
        'shipping_cents' => 200, 'tax_cents' => 99, 'total_cents' => 1799, 'customer_snapshot' => ['email' => 'reader@example.test']]);
    \App\Models\WebsiteOrderNotification::create(['tenant_id' => $tenant->id, 'website_order_id' => $order->id,
        'transition_key' => hash('sha256', 'book-fixture'), 'kind' => 'confirmed', 'snapshot' => ['order_number' => $order->number], 'status' => 'accepted']);
    $customer = $this->customer;
    $inbox = fn ($id) => route('managed-website.inbox.index', ['customer' => $id, 'tenant' => $tenant->slug]);
    $this->get(route('marketing.customers.show', $customer))->assertOk()->assertSeeText('View conversations');
    $this->get($inbox($customer->id))->assertOk()->assertSeeText('Exact sender')->assertDontSeeText('Different sender')->assertDontSeeText($order->number);
    $this->get($inbox(999999))->assertNotFound();
    \App\Models\MarketingProfileLink::create(['tenant_id' => $tenant->id, 'marketing_profile_id' => $customer->id,
        'source_type' => 'website_order', 'source_id' => (string) $order->id, 'confidence' => 1, 'match_method' => 'manual']);
    $this->flushSession();
    $this->actingAs($tenant->users()->first())->withSession(['tenant_id' => $tenant->id]);
    $this->get($inbox($customer->id))->assertOk()->assertSeeText($order->number)->assertDontSeeText('Different sender');
    $this->get(route('marketing.customers.show', $customer))->assertOk()->assertSeeText($order->number);
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

test('a disabled Customers Branch blocks direct paid Store links and writes', function () {
    TenantModuleEntitlement::query()->where('tenant_id', $this->tenant->id)
        ->where('module_key', 'customers')->update(['enabled_status' => 'disabled']);

    foreach (['marketing.customers', 'marketing.customers.create', 'marketing.customers.data', 'marketing.customers.export'] as $route) {
        $this->getJson(route($route))->assertForbidden();
    }

    $this->get(route('marketing.customers.show', $this->customer))->assertForbidden();
    $this->postJson(route('marketing.customers.store-create'), ['email' => 'blocked@example.test'])->assertForbidden();
    $this->patchJson(route('marketing.customers.update', $this->customer), ['first_name' => 'Blocked'])->assertForbidden();
    expect($this->customer->fresh()->first_name)->toBe('Fictional');
    $this->assertDatabaseMissing('marketing_profiles', ['tenant_id' => $this->tenant->id, 'email' => 'blocked@example.test']);
});
