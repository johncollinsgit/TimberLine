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
