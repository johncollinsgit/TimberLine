<?php

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WebsiteProduct;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\StoreReadiness;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsitePilotService;

beforeEach(function (): void {
    $this->withoutVite();
    config([
        'managed_website.editor_enabled' => true,
        'managed_website.publishing_enabled' => true,
        'managed_website.public_render_enabled' => true,
        'managed_website.commerce_enabled' => false,
        'managed_website.commerce_operations_enabled' => true,
        'managed_website.retail_publication_pilot_tenant_id' => '',
    ]);
});

function retailPublicationFixture(string $slug): array
{
    $tenant = Tenant::query()->create(['name' => 'Fictional Retail Pilot', 'slug' => $slug]);
    $owner = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $owner->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    TenantModuleEntitlement::query()->create(['tenant_id' => $tenant->id, 'module_key' => 'managed_website',
        'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped',
        'entitlement_source' => 'override']);

    return [$tenant, $owner, 'https://'.$slug.'.theeverbranch.com'];
}

test('the approved comped pilot prepares a real retail website privately before publication on its included address', function (): void {
    [$tenant, $owner, $host] = retailPublicationFixture('pilot-retail');
    config([
        'managed_website.retail_publication_pilot_tenant_id' => (string) $tenant->id,
        'managed_website.editor_tenant_ids' => [$tenant->id],
        'managed_website.commerce_operations_tenant_ids' => [$tenant->id],
        'managed_website.commerce_preview_tenant_ids' => [$tenant->id],
    ]);
    $site = app(ManagedWebsiteService::class)->createSite($tenant, $owner);
    $original = $site->draft_site_version_id;
    $this->actingAs($owner)->get("$host/website")->assertOk()
        ->assertSeeText('Retail & apparel')->assertSeeText('Business name and email')
        ->assertDontSee('name="service_title"', false);
    expect($site->fresh()->draft_site_version_id)->toBe($original);

    $this->postJson("$host/website/setup", [
        'theme_key' => 'starter-apparel', 'site_version' => $original, 'service_title' => 'Invented quote',
    ])->assertUnprocessable()->assertJsonValidationErrors('service_title');
    $products = WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id);
    expect($products->exists())->toBeFalse();

    $this->post("$host/website/themes", ['theme_key' => 'starter-apparel', 'replace_confirmed' => '1'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $site->refresh();
    expect($site->draftSiteVersion->settings['theme_key'])->toBe('starter-apparel')
        ->and($site->draft_site_version_id)->not->toBe($original);
    $this->postJson("$host/website/setup", [
        'theme_key' => 'starter-apparel', 'site_version' => $site->draft_site_version_id,
        'contact_name' => $tenant->name,
    ])->assertOk();
    $site->refresh();
    expect($site->setup->business_mode)->toBe('retail')
        ->and($site->setup->offering_mode)->toBe('products')
        ->and($site->setup->domain_choice)->toBe('everbranch_subdomain')
        ->and($site->draftSiteVersion->settings)->not->toHaveKey('domain_choice');
    $this->postJson("$host/website/editor/publish")->assertUnprocessable();

    $this->putJson("$host/website/editor/theme", [
        'current_version_id' => $site->draft_site_version_id,
        'settings' => ['business_contact' => ['name' => $tenant->name, 'email' => 'pilot@example.test']],
        'navigation' => $site->draftSiteVersion->navigation,
    ])->assertOk();
    $this->get("$host/")->assertDontSee('data-testid="managed-site"', false);
    $this->get("$host/shop")->assertNotFound();

    $this->postJson("$host/website/editor/publish")->assertOk()->assertJsonPath('status', 'published');
    $site->refresh();
    expect($site->public_enabled)->toBeTrue()
        ->and($site->subdomain)->toBe($tenant->slug)
        ->and($products->exists())->toBeFalse()
        ->and($site->publishedSiteVersion->settings)->not->toHaveKey('domain_choice')
        ->and(app(StoreReadiness::class)->isStore($tenant))->toBeFalse()
        ->and(app(WebsiteCommerceService::class)->checkoutReadiness($tenant)['ready'])->toBeFalse();
    $this->get("$host/")->assertOk()->assertSee('data-testid="managed-site"', false)->assertSeeText($tenant->name);
    $this->get("$host/shop")->assertOk()->assertDontSeeText('Finish checkout');
});

test('a comped workspace outside the exact active retail pilot keeps its quote-first publishing requirements', function (string $target): void {
    [$tenant, $owner, $host] = retailPublicationFixture('other-retail');
    config([
        'managed_website.retail_publication_pilot_tenant_id' => $target === 'different' ? (string) ($tenant->id + 1) : $target,
        'managed_website.editor_tenant_ids' => [$tenant->id],
        'managed_website.commerce_operations_tenant_ids' => [$tenant->id],
    ]);
    $site = app(ManagedWebsiteService::class)->createSite($tenant, $owner);
    app(WebsitePilotService::class)->saveSetup($tenant, $site, ['contact_name' => $tenant->name, 'contact_email' => 'other@example.test'], $owner);
    $this->actingAs($owner)->get("$host/website")->assertOk()->assertSee('name="service_title"', false);
    $this->postJson("$host/website/editor/publish")->assertUnprocessable();
    expect($site->fresh()->public_enabled)->toBeFalse();
})->with(['', 'different', 'all']);

test('an explicitly scoped workspace with a trusted quote-only draft keeps its quote-first setup and policy', function (): void {
    [$tenant, $owner, $host] = retailPublicationFixture('legacy-quote-retail');
    config([
        'managed_website.retail_publication_pilot_tenant_id' => (string) $tenant->id,
        'managed_website.editor_tenant_ids' => [$tenant->id],
        'managed_website.commerce_operations_tenant_ids' => [$tenant->id],
    ]);
    $site = app(ManagedWebsiteService::class)->createSite($tenant, $owner);
    $version = $site->draftSiteVersion;
    $version->update(['settings' => $version->settings + ['domain_choice' => 'everbranch_subdomain']]);
    app(WebsitePilotService::class)->saveSetup($tenant, $site, ['contact_name' => $tenant->name, 'contact_email' => 'legacy@example.test'], $owner);
    $this->actingAs($owner)->get("$host/website")->assertOk()->assertSee('name="service_title"', false);
    $this->postJson("$host/website/editor/publish")->assertUnprocessable();
    $site->refresh();
    expect($site->setup->business_mode)->toBe('trades')
        ->and($site->public_enabled)->toBeFalse()
        ->and($site->draftSiteVersion->settings['domain_choice'])->toBe('everbranch_subdomain');
});
