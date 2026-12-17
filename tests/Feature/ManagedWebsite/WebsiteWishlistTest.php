<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\TenantSiteDomain;
use App\Models\User;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteProduct;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->tenant = Tenant::create(['name' => 'Linen workshop', 'slug' => 'linen-workshop']);
    $this->actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->actor->tenants()->attach($this->tenant->id, ['role' => 'owner', 'membership_active' => true]);
    foreach (['managed_website', 'customers', 'wishlist'] as $key) {
        TenantModuleEntitlement::query()->create(['tenant_id' => $this->tenant->id, 'module_key' => $key,
            'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included', 'price_source' => 'store_offer', 'entitlement_source' => 'self_service_purchase']);
    }
    $this->paid = true;
    $purchases = Mockery::mock(SelfServicePurchaseEligibility::class);
    $purchases->shouldReceive('paidForTenant')->andReturnUsing(fn () => $this->paid);
    $purchases->shouldReceive('hasVerifiedPurchase')->andReturn(true);
    app()->instance(SelfServicePurchaseEligibility::class, $purchases);
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.publishing_enabled' => true,
        'managed_website.public_render_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->tenant->id],
        'managed_website.commerce_enabled' => true, 'mail.default' => 'array', 'tenancy.domains.canonical.base_domain' => 'theeverbranch.com']);
    $websites = app(ManagedWebsiteService::class);
    $this->site = $websites->createSite($this->tenant, $this->actor);
    $websites->applyTheme($this->site, 'hvac-service', $this->actor);
    $websites->publish($this->site->fresh(), $this->actor);
    $this->site->refresh();
    $this->access = TenantAccessProfile::updateOrCreate(['tenant_id' => $this->tenant->id], [
        'plan_key' => 'base', 'operating_mode' => 'direct', 'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store'],
    ]);
    $this->origin = 'https://'.$this->site->subdomain.'.theeverbranch.com';
    $this->product = WebsiteProduct::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'title' => 'Stone linen shirt', 'handle' => 'linen-shirt', 'status' => 'active', 'product_type' => 'physical']);
    $this->productUrl = $this->origin.'/products/linen-shirt';
    $this->account = $this->origin.'/account';
    $this->url = $this->account.'/wishlist/'.$this->product->id;
    $this->login = function (string $email = 'shopper@example.test'): void {
        $token = Str::random(64);
        Cache::put('website-shopper-link:'.hash('sha256', $token), [
            'tenant_id' => $this->tenant->id, 'site_id' => $this->site->id, 'email' => $email,
        ], now()->addMinutes(15));
        $this->post($this->account.'/verify/'.$token)->assertRedirect($this->account);
    };
});

test('a verified shopper returns to the product and can save, reopen and remove it without any marketing link', function () {
    $this->get($this->productUrl)->assertOk()->assertSeeText('Sign in to save to wishlist');
    $this->post($this->url)->assertForbidden();
    $this->get($this->account.'?product='.$this->product->id)->assertSee('name="product"', false);
    $this->post($this->account.'/link', ['email' => 'shopper@example.test', 'product' => $this->product->id])->assertRedirect();
    $body = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getTextBody();
    expect(preg_match('~/account/verify/([A-Za-z0-9]{64})~', $body, $token))->toBe(1);
    $this->post($this->account.'/verify/'.$token[1])->assertRedirect($this->productUrl);
    $this->get($this->productUrl)->assertSeeText('Save to wishlist');
    $this->assertDatabaseCount('website_wishlist_items', 0);
    $this->post($this->url, ['website_customer_id' => 999, 'tenant_id' => 999])->assertRedirect($this->productUrl.'#wishlist');
    $this->post($this->url)->assertRedirect();
    $this->assertDatabaseCount('website_wishlist_items', 1);
    expect(DB::table('website_wishlist_items')->sole()->website_customer_id)->toEqual(WebsiteCustomer::sole()->id);
    $this->get($this->productUrl)->assertSeeText('Remove from wishlist');
    $this->post($this->account.'/logout')->assertRedirect();
    $this->delete($this->url)->assertForbidden();
    ($this->login)('different@example.test');
    $this->get($this->account)->assertDontSeeText('Stone linen shirt');
    $this->delete($this->url)->assertRedirect();
    $this->assertDatabaseCount('website_wishlist_items', 1);
    ($this->login)();
    $this->product->update(['handle' => 'linen-shirt-2']);
    $this->get($this->account)->assertOk()->assertSeeText('Stone linen shirt')->assertSee('/products/linen-shirt-2');
    $this->delete($this->url, ['from' => 'account'])->assertRedirect($this->account.'#wishlist');
    $this->delete($this->url)->assertRedirect();
    $this->assertDatabaseCount('website_wishlist_items', 0);
    $this->assertDatabaseCount('marketing_profile_links', 0);
    Http::assertNothingSent();
});

test('merchant sees aggregate saves without customer identity or stale archive exposure', function () {
    ($this->login)();
    $this->post($this->url)->assertRedirect();
    ($this->login)('second@example.test');
    $this->post($this->url)->assertRedirect();
    WebsiteProduct::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'title' => 'Alpine trousers', 'handle' => 'trousers', 'status' => 'active', 'product_type' => 'physical']);
    $this->product->update(['status' => 'archived']);
    $this->get($this->account)->assertDontSeeText('Stone linen shirt');
    $this->post($this->url)->assertNotFound();
    $this->product->update(['status' => 'active']);
    $this->actingAs($this->actor)->get('https://app.theeverbranch.com/website/products?tenant='.$this->tenant->slug.'&sort=saved')
        ->assertOk()->assertSeeTextInOrder(['Stone linen shirt', '2 wishlist saves', 'Alpine trousers'])
        ->assertDontSeeText('0 wishlist saves')
        ->assertDontSee('shopper@example.test')->assertDontSee('second@example.test');
});

test('wishlist writes require a current verified session and the product in this active store', function () {
    $customer = WebsiteCustomer::create(['tenant_id' => $this->tenant->id, 'email' => 'shopper@example.test']);
    $this->withSession(['website_shopper_'.$this->site->id => $customer->id])->post($this->url)->assertForbidden();
    $this->get($this->account.'?product='.$this->product->id)->assertSeeText('Enter your email for a secure link back to this product.');
    ($this->login)();
    $other = Tenant::create(['name' => 'Other workshop', 'slug' => 'other-workshop']);
    $foreignSite = TenantSite::create(['tenant_id' => $other->id, 'subdomain' => $other->slug, 'status' => 'draft', 'settings' => []]);
    $foreign = WebsiteProduct::create(['tenant_id' => $other->id, 'tenant_site_id' => $foreignSite->id,
        'title' => 'Other shop product', 'handle' => 'other', 'status' => 'active', 'product_type' => 'physical']);
    $this->post($this->account.'/wishlist/'.$foreign->id)->assertNotFound();
    $this->product->update(['status' => 'draft']);
    $this->post($this->url)->assertNotFound();
    $this->product->update(['status' => 'active']);
    $customer->update(['email' => 'changed@example.test']);
    $this->get($this->account)->assertOk()->assertDontSeeText('changed@example.test')->assertDontSeeText('Order history');
    $this->post($this->account.'/profile', ['first_name' => 'Changed'])->assertForbidden();
    $this->get($this->account.'/orders/WEB-PRIVATE')->assertForbidden();
    expect($customer->fresh()->first_name)->not->toBe('Changed');
    $this->post($this->url)->assertForbidden();
    $this->assertDatabaseCount('website_wishlist_items', 0);
});

test('approved browsing domains do not expose shopper identity or accept saves', function () {
    ($this->login)();
    $host = 'shop.linen-fictional.example';
    config()->set(['managed_website.custom_domains_enabled' => true, 'managed_website.custom_domain_activation_enabled' => true,
        'managed_website.custom_domain_tenant_ids' => [$this->tenant->id]]);
    TenantSiteDomain::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'hostname' => $host, 'status' => 'active', 'is_primary' => true, 'verification_token' => 'fictional-proof',
        'verified_at' => now(), 'activated_at' => now()]);
    $this->get('https://'.$host.'/products/linen-shirt')->assertOk()->assertDontSee('/account/wishlist/')->assertDontSeeText('Sign in to save to wishlist');
    $this->post('https://'.$host.'/account/wishlist/'.$this->product->id)->assertNotFound();
    $this->assertDatabaseCount('website_wishlist_items', 0);
});

test('standard plans and expired or disabled stores cannot use wishlist', function (string $state) {
    if ($state === 'standard') {
        $this->access->update(['metadata' => ['self_service_registration' => true, 'self_service_offer' => 'standard']]);
    } elseif ($state === 'expired') {
        $this->paid = false;
    } else {
        TenantModuleEntitlement::query()->where('tenant_id', $this->tenant->id)->where('module_key', 'wishlist')->update(['enabled_status' => 'disabled']);
        app()->forgetInstance(\App\Services\Tenancy\TenantModuleAccessResolver::class);
    }
    $this->get($this->productUrl)->assertOk()->assertDontSeeText('Sign in to save to wishlist');
    $this->post($this->url)->assertNotFound();
    $this->assertDatabaseCount('website_wishlist_items', 0);
})->with(['standard', 'expired', 'disabled']);

test('wishlist edits cannot exhaust the five email link attempts for a second device', function () {
    ($this->login)();
    for ($i = 0; $i < 3; $i++) {
        $this->post($this->url)->assertRedirect();
        $this->delete($this->url)->assertRedirect();
    }
    $this->post($this->account.'/logout')->assertRedirect();
    $payload = ['email' => 'shopper@example.test'];
    for ($i = 0; $i < 5; $i++) {
        $this->post($this->account.'/link', $payload)->assertRedirect();
    }
    $this->post($this->account.'/link', $payload)->assertTooManyRequests();
    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(5);
});

test('shopper sign-in links stay out of global and named mail reroutes', function (string $key) {
    config()->set($key, ['address' => 'catchall@example.test', 'name' => 'Test recipient']);
    Mail::purge('array');
    $this->from($this->account)->post($this->account.'/link', ['email' => 'shopper@example.test'])
        ->assertRedirect($this->account)->assertSessionHasErrors('email');
    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toBeEmpty();
    $this->assertDatabaseCount('website_customers', 0);
})->with(['mail.to', 'mail.mailers.array.to']);

test('a second sign-in submission cannot reuse an account link another request is consuming', function () {
    $this->post($this->account.'/link', ['email' => 'shopper@example.test'])->assertRedirect();
    $body = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getTextBody();
    expect(preg_match('~/account/verify/([A-Za-z0-9]{64})~', $body, $matches))->toBe(1);
    $key = 'website-shopper-link:'.hash('sha256', $matches[1]);
    // The first consumer has claimed this token. It has not removed the payload yet.
    Cache::add($key.':claimed', true, now()->addMinutes(15));
    $this->post($this->account.'/verify/'.$matches[1])->assertNotFound();
    $this->assertDatabaseCount('website_customers', 0);
    expect(Cache::has($key))->toBeTrue();
});

test('private sign-in mail cannot fall through to a log transport', function (string $name) {
    config()->set(['mail.default' => $name,
        'mail.mailers.fallback' => ['transport' => 'failover', 'mailers' => ['array', 'log']]]);
    Mail::shouldReceive('raw')->never();
    $this->from($this->account)->post($this->account.'/link', ['email' => 'shopper@example.test'])
        ->assertRedirect($this->account)->assertSessionHasErrors('email');
})->with(['fallback', 'log']);

test('a cancelled sign-in message never leaves a usable link or reports success', function () {
    $token = null;
    Mail::shouldReceive('raw')->once()->andReturnUsing(function ($body) use (&$token) {
        preg_match('~/account/verify/([A-Za-z0-9]{64})~', $body, $matches);
        $token = $matches[1];

        return null;
    });
    $this->from($this->account)->post($this->account.'/link', ['email' => 'shopper@example.test'])
        ->assertRedirect($this->account)->assertSessionHasErrors('email')->assertSessionMissing('account_status');
    expect($token)->toBeString();
    $this->post($this->account.'/verify/'.$token)->assertNotFound();
});
