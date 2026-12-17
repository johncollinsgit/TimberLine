<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantModuleState;
use App\Models\User;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderLine;
use App\Models\WebsitePayment;
use App\Models\WebsiteProductReview;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsitePilotService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Http::preventStrayRequests();
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.publishing_enabled' => true,
        'managed_website.public_render_enabled' => true, 'managed_website.screenshot_enabled' => false,
        'tenancy.domains.canonical.base_domain' => 'theeverbranch.com']);
    $this->tenant = $tenant = Tenant::query()->create(['name' => 'Fictional Pottery', 'slug' => 'review-pottery']);
    $this->actor = $owner = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $owner->tenants()->attach($tenant, ['role' => 'owner', 'membership_active' => true]);
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct',
        'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store']]);
    foreach (['managed_website', 'customers', 'reviews'] as $key) {
        TenantModuleEntitlement::query()->create(['tenant_id' => $tenant->id, 'module_key' => $key,
            'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included',
            'entitlement_source' => 'self_service_purchase', 'price_source' => 'store_offer']);
    }
    $access = Mockery::mock(SelfServicePurchaseEligibility::class);
    $access->shouldReceive('paidForTenant', 'hasVerifiedPurchase')->andReturnUsing(
        fn ($subject) => ($subject instanceof Tenant ? $subject->id : $subject) === $tenant->id
    );
    app()->instance(SelfServicePurchaseEligibility::class, $access);
    $website = app(ManagedWebsiteService::class);
    $this->site = $site = $website->createSite($tenant, $owner);
    app(WebsitePilotService::class)->saveSetup($tenant, $site, ['contact_name' => $tenant->name, 'contact_email' => 'pottery@example.test'], $owner);
    $website->publish($site->fresh(), $owner);
    $this->product = $product = app(WebsiteCommerceService::class)->saveProduct($site, [
        'title' => 'Stoneware bowl', 'product_type' => 'physical', 'status' => 'active', 'price' => '18.00',
    ]);
    $this->host = 'https://'.$site->subdomain.'.theeverbranch.com';
    $this->url = $this->host.'/products/'.$product->handle;
    $this->admin = 'https://app.theeverbranch.com/website/store-reviews';
    $this->scope = '?tenant='.$tenant->slug;
    $this->payload = ['rating' => 4, 'body' => 'Glaze looks beautiful <b>by daylight</b>.'];
    $this->shopper = $shopper = WebsiteCustomer::query()->create([
        'tenant_id' => $tenant->id, 'email' => 'buyer@example.test', 'status' => 'active',
    ]);
    $this->login = function (string $email = 'buyer@example.test') use ($site, $tenant): void {
        $token = Str::random(64);
        Cache::put('website-shopper-link:'.hash('sha256', $token),
            ['tenant_id' => $tenant->id, 'site_id' => $site->id, 'email' => $email], now()->addMinutes(15));
        $this->post($this->host.'/account/verify/'.$token)->assertRedirect();
    };
    $this->order = $order = WebsiteOrder::query()->create([
        'tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'website_customer_id' => $shopper->id,
        'number' => 'WEB-PRIVATE', 'lookup_token' => Str::random(56), 'currency' => 'usd', 'source' => 'native',
        'payment_status' => 'paid', 'fulfillment_status' => 'fulfilled', 'paid_at' => now(), 'fulfilled_at' => now(),
        'subtotal_cents' => 1800, 'total_cents' => 1800, 'customer_snapshot' => ['email' => $shopper->email],
    ]);
    $this->line = WebsiteOrderLine::query()->create([
        'tenant_id' => $tenant->id, 'website_order_id' => $order->id, 'website_product_variant_id' => $product->variants()->sole()->id,
        'title' => $product->title, 'product_type' => 'physical', 'quantity' => 1, 'unit_price_cents' => 1800, 'line_total_cents' => 1800, 'snapshot' => [],
    ]);
    $this->payment = WebsitePayment::query()->create([
        'tenant_id' => $tenant->id, 'website_order_id' => $order->id, 'provider' => 'stripe', 'status' => 'paid',
        'provider_session_id' => 'cs_fixture_review', 'provider_payment_intent_id' => 'pi_fixture_review', 'amount_cents' => 1800,
        'metadata' => ['livemode' => true, 'inventory_committed' => true, 'paid_confirmed' => true],
    ]);
});

afterEach(function (): void {
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

test('a verified buyer submits once, the owner moderates and only published escaped text appears publicly', function (): void {
    $this->get($this->url)->assertOk()->assertSeeText('Sign in to review a purchase')->assertDontSeeText('Submit for review');
    ($this->login)();
    $this->get($this->url)->assertOk()->assertSeeText('Submit for review');
    $this->post($this->url.'/reviews', ['status' => 'published', 'website_customer_id' => 99999, 'website_order_id' => 99999] + $this->payload)
        ->assertRedirect();
    $review = WebsiteProductReview::query()->sole();
    expect($review->status)->toBe('pending')->and($review->website_order_id)->toBe($this->order->id)
        ->and($review->website_customer_id)->toBe($this->shopper->id)
        ->and(DB::table('website_product_reviews')->value('body'))->not->toContain('Glaze');
    $this->get($this->url)->assertOk()->assertSeeText('waiting for store approval')->assertDontSeeText('Glaze');
    $this->post($this->url.'/reviews', $this->payload)->assertSessionHasErrors('body', null, 'review');
    $this->post($this->host.'/account/logout')->assertRedirect();
    $this->get($this->url)->assertOk()->assertDontSeeText('Glaze');
    $this->actingAs($this->actor)->get($this->admin.$this->scope)->assertOk()->assertSeeText('Glaze')->assertSeeText('Publish review');
    $moderate = $this->admin.'/'.$review->id.$this->scope;
    $this->post($moderate, ['expected' => 'pending', 'decision' => 'published'])->assertRedirect();
    $this->post($moderate, ['expected' => 'pending', 'decision' => 'hidden'])->assertSessionHasErrors('decision');
    $this->get($this->url)->assertOk()->assertSee($this->payload['body'])->assertDontSee('<b>by daylight</b>', false)
        ->assertDontSeeText('buyer@example.test')->assertDontSeeText('WEB-PRIVATE');
    $this->post($moderate, ['expected' => 'published', 'decision' => 'hidden'])->assertRedirect();
    $this->get($this->url)->assertOk()->assertDontSeeText('Glaze');
    $this->post($moderate, ['expected' => 'hidden', 'decision' => 'published'])->assertRedirect();
    $this->order->update(['refunded_cents' => 1800, 'payment_status' => 'refunded']);
    $this->get($this->url)->assertOk()->assertDontSeeText('Glaze');
    expect(WebsiteProductReview::query()->count())->toBe(1)->and(App\Models\CandleCashTransaction::query()->count())->toBe(0);
});

test('a guessed shopper id, another buyer or an ineligible purchase cannot submit a review', function (string $reason): void {
    if ($reason === 'guessed') {
        $this->withSession(['website_shopper_'.$this->site->id => $this->shopper->id]);
    } else {
        ($this->login)($reason === 'other' ? 'other@example.test' : 'buyer@example.test');
    }
    match ($reason) {
        'refund' => $this->order->update(['refunded_cents' => 100]),
        'unpaid' => $this->order->update(['payment_status' => 'pending']),
        'unfulfilled' => $this->order->update(['fulfillment_status' => 'unfulfilled']),
        'changed address' => $this->shopper->update(['email' => 'replaced@example.test']),
        'test payment' => $this->payment->update(['metadata' => ['livemode' => false, 'inventory_committed' => true, 'paid_confirmed' => true]]),
        'wrong item' => $this->line->update(['website_product_variant_id' => null]),
        'simulation' => $this->order->update(['source' => 'pos_simulation']),
        default => null,
    };
    $this->post($this->url.'/reviews', $this->payload)->assertForbidden();
    expect(WebsiteProductReview::query()->count())->toBe(0);
})->with(['guessed', 'other', 'refund', 'unpaid', 'unfulfilled', 'changed address', 'test payment', 'wrong item', 'simulation']);

test('reviews require current Store access, strict moderation permissions and tenant boundaries', function (): void {
    ($this->login)();
    $this->post($this->url.'/reviews', ['rating' => 6, 'body' => ''])->assertSessionHasErrors(['rating', 'body'], null, 'review');
    $this->post($this->url.'/reviews', $this->payload)->assertRedirect();
    $review = WebsiteProductReview::query()->sole();
    $staff = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $staff->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($staff)->get($this->admin.$this->scope)->assertForbidden();
    $decision = ['expected' => 'pending', 'decision' => 'published'];
    $this->post($this->admin.'/'.$review->id.$this->scope, $decision)->assertForbidden();
    $foreign = Tenant::query()->create(['name' => 'Other Studio', 'slug' => 'other-review-studio']);
    $outside = $review->replicate();
    $outside->tenant_id = $foreign->id;
    $outside->save();
    $this->actingAs($this->actor)->post($this->admin.'/'.$outside->id.$this->scope, $decision)->assertNotFound();
    $this->order->update(['payment_status' => 'refunded']);
    $this->post($this->admin.'/'.$review->id.$this->scope, $decision)->assertSessionHasErrors('decision');
    TenantModuleState::query()->updateOrCreate(['tenant_id' => $this->tenant->id, 'module_key' => 'reviews'], ['enabled_override' => false]);
    app()->forgetInstance(App\Services\Tenancy\TenantModuleAccessResolver::class);
    $this->get($this->admin.$this->scope)->assertForbidden();
    $this->get($this->url)->assertOk()->assertDontSeeText('Customer reviews');
    $this->post($this->url.'/reviews', $this->payload)->assertNotFound();
    expect($review->fresh()->status)->toBe('pending');
});
