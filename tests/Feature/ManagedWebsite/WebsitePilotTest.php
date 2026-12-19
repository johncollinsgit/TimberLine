<?php

use App\Models\FieldServiceJob;
use App\Models\FormSubmission;
use App\Models\MarketingProfile;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteOrder;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsitePilotService;

beforeEach(function (): void {
    $this->withoutVite();
    config()->set('managed_website.editor_enabled', true);
    config()->set('managed_website.publishing_enabled', true);
    config()->set('managed_website.public_render_enabled', true);
    config()->set('managed_website.commerce_enabled', false);
});

function websitePilotTenant(string $slug = 'electrician-pilot'): Tenant
{
    $tenant = Tenant::query()->create(['name' => 'Electrician Pilot', 'slug' => $slug]);
    TenantModuleEntitlement::query()->create(['tenant_id' => $tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'trial', 'entitlement_source' => 'test']);

    return $tenant;
}

function websitePilotUser(Tenant $tenant, string $membershipRole = 'admin'): User
{
    $user = User::factory()->create(['role' => $membershipRole === 'manager' ? 'manager' : 'admin', 'is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $user->tenants()->attach($tenant->id, ['role' => $membershipRole, 'membership_active' => true]);

    return $user;
}

function completedWebsitePilot(Tenant $tenant, User $actor, bool $reviewed = true): array
{
    config()->set('managed_website.editor_tenant_ids', [$tenant->id]);
    $websites = app(ManagedWebsiteService::class);
    $site = $websites->createSite($tenant, $actor);
    $websites->applyTheme($site, 'collins-electric', $actor);
    app(WebsitePilotService::class)->saveSetup($tenant, $site, ['contact_name' => 'Pilot Electric', 'contact_email' => 'hello@pilot.test', 'contact_phone' => '555-0100', 'hours' => 'Mon–Fri, 8am–5pm', 'service_area' => 'Albany and nearby towns'], $actor);
    $product = app(WebsiteCommerceService::class)->saveProduct($site, ['title' => 'Panel upgrade', 'product_type' => 'quote', 'status' => 'active', 'price' => '0', 'description' => 'A clear quote for a panel upgrade.', 'track_inventory' => false, 'is_available' => true]);
    if ($reviewed) {
        app(WebsitePilotService::class)->markMobilePreviewed($tenant, $actor);
    }

    return [$site->fresh('setup'), $product];
}

test('quote-first setup stays within its active tenant and has a truthful checklist', function (): void {
    $tenant = websitePilotTenant();
    $other = websitePilotTenant('electrician-other');
    $actor = websitePilotUser($tenant);
    [$site] = completedWebsitePilot($tenant, $actor);
    $checklist = app(WebsitePilotService::class)->checklist($site, $site->setup);

    expect($site->setup->tenant_id)->toBe($tenant->id)
        ->and($site->setup->business_mode)->toBe('trades')
        ->and($site->setup->visitor_actions)->toBe(['request_quote', 'call_business'])
        ->and(collect($checklist)->firstWhere('key', 'publish')['complete'])->toBeFalse()
        ->and($other->managedSiteSetup)->toBeNull();
});

test('website admin leads with the live preview and keeps domain details secondary', function (): void {
    $tenant = websitePilotTenant('website-admin-layout');
    $actor = websitePilotUser($tenant);
    completedWebsitePilot($tenant, $actor);

    $response = $this->actingAs($actor)
        ->get('https://website-admin-layout.theeverbranch.com/website')
        ->assertOk()
        ->assertSee('eb-admin-page-header', false)
        ->assertSee('eb-site-theme-card', false)
        ->assertSee('eb-site-browser-frame', false)
        ->assertSee('eb-admin-panel eb-admin-disclosure', false)
        ->assertSeeText('Edit website')
        ->assertSeeText('Pages')
        ->assertSeeText('Domains')
        ->assertDontSeeText('How this stays safe');

    $html = $response->getContent();

    expect(strpos($html, 'eb-site-theme-card'))
        ->toBeLessThan(strpos($html, 'id="website-domains"'));
});

test('the legacy publishing checklist offers a mobile preview and waits for explicit review', function (): void {
    $tenant = websitePilotTenant('mobile-pilot');
    $actor = websitePilotUser($tenant);
    [$site] = completedWebsitePilot($tenant, $actor, reviewed: false);
    $home = $site->pages()->where('slug', '/')->firstOrFail();
    $url = 'https://mobile-pilot.theeverbranch.com/website';
    $preview = $url.'/editor/'.$home->id.'/preview';

    $this->actingAs($actor)->get($url)->assertOk()
        ->assertSeeText('Check mobile preview')->assertSee('mobile_review=1', false)
        ->assertSee('name="reviewed" value="1" disabled', false)
        ->assertDontSeeText('Publish all drafts');
    $this->get($preview.'?overview=1')->assertOk()->assertDontSee('mobile-review-token');
    $this->postJson($url.'/mobile-previewed', ['reviewed' => 1])->assertUnprocessable();
    $response = $this->get($preview.'?mobile_review=1')->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertSee('data-preview-mode="mobile"', false);
    $token = $response->viewData('mobileReviewToken');
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $response->assertSee('name="mobile-review-token" content="'.$token.'"', false);
    $this->postJson($url.'/mobile-previewed', ['preview_token' => $token])->assertUnprocessable();
    $this->post($url.'/publish')->assertUnprocessable();
    expect($site->setup->fresh()->completed_steps)->not->toContain('mobile_preview');

    $this->from($url)->post($url.'/mobile-previewed', ['reviewed' => 1, 'preview_token' => $token])
        ->assertRedirect($url)->assertSessionHasNoErrors();
    expect($site->setup->fresh()->completed_steps)->toContain('mobile_preview')
        ->and($site->fresh()->public_enabled)->toBeFalse();
    $this->get($url)->assertOk()->assertSeeText('Publish all drafts')->assertDontSeeText('Check mobile preview');
    $this->post($url.'/publish')->assertRedirect();
    expect($site->fresh()->public_enabled)->toBeTrue();
});

test('mobile review cannot confirm a different editor, workspace or changed homepage', function (): void {
    $tenant = websitePilotTenant('review-home');
    $other = websitePilotTenant('review-other');
    $actor = websitePilotUser($tenant);
    $actor->tenants()->attach($other->id, ['role' => 'admin', 'membership_active' => true]);
    $manager = websitePilotUser($tenant, 'manager');
    [$site] = completedWebsitePilot($tenant, $actor, reviewed: false);
    [$otherSite] = completedWebsitePilot($other, $actor, reviewed: false);
    config()->set('managed_website.editor_tenant_ids', [$tenant->id, $other->id]);
    $home = $site->pages()->where('slug', '/')->firstOrFail();
    $url = 'https://app.theeverbranch.com/website';
    $token = $this->actingAs($actor)->get($url.'/editor/'.$home->id.'/preview?tenant=review-home&mobile_review=1')
        ->assertOk()->viewData('mobileReviewToken');
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $payload = ['reviewed' => 1, 'preview_token' => $token];

    $this->postJson($url.'/mobile-previewed?tenant=review-other', $payload)->assertUnprocessable();
    $this->actingAs($manager)->postJson($url.'/mobile-previewed?tenant=review-home', $payload)->assertUnprocessable();
    app(ManagedWebsiteService::class)->saveDraft($site, $home, [
        'title' => 'Revised homepage', 'blocks' => [['type' => 'hero', 'heading' => 'Revised copy']],
    ], $actor);
    $this->actingAs($actor)->postJson($url.'/mobile-previewed?tenant=review-home', $payload)->assertUnprocessable();
    expect($site->setup->fresh()->completed_steps)->not->toContain('mobile_preview')
        ->and($otherSite->setup->fresh()->completed_steps)->not->toContain('mobile_preview');
});

test('an allowlisted workspace can open first-time website setup before a draft exists', function (): void {
    $tenant = websitePilotTenant('website-first-setup');
    $actor = websitePilotUser($tenant);
    config()->set('managed_website.editor_tenant_ids', [$tenant->id]);

    $this->actingAs($actor)
        ->get('https://website-first-setup.theeverbranch.com/website')
        ->assertOk()
        ->assertSeeText('Build your first private draft')
        ->assertSeeText('Choose a starting design')
        ->assertSee('name="theme_key"', false)
        ->assertDontSee('eb-site-theme-card', false);
});

test('first-time website setup applies the selected starter theme as a private draft', function (): void {
    $tenant = websitePilotTenant('website-theme-choice');
    $actor = websitePilotUser($tenant);
    config()->set('managed_website.editor_tenant_ids', [$tenant->id]);

    $this->actingAs($actor)
        ->post('https://website-theme-choice.theeverbranch.com/website/setup', [
            'theme_key' => 'outdoor-elements',
            'contact_name' => 'Outdoor Workshop',
        ])
        ->assertRedirect(route('managed-website.index'))
        ->assertSessionHasNoErrors();

    $site = $tenant->fresh()->managedSite()->with(['draftSiteVersion', 'setup'])->firstOrFail();

    expect($site->status)->toBe('draft')
        ->and($site->public_enabled)->toBeFalse()
        ->and($site->setup?->design_key)->toBe('outdoor-elements')
        ->and($site->draftSiteVersion?->settings['theme_key'] ?? null)->toBe('outdoor-elements');
});

test('only tenant owner or admin can publish while a manager can still save a draft', function (): void {
    $tenant = websitePilotTenant('publish-pilot');
    $admin = websitePilotUser($tenant, 'admin');
    [$site] = completedWebsitePilot($tenant, $admin);
    $manager = websitePilotUser($tenant, 'manager');
    $page = $site->pages()->where('slug', '/')->firstOrFail();

    $this->actingAs($manager)->putJson('https://publish-pilot.theeverbranch.com/website/editor/'.$page->id, ['current_version_id' => $page->draft_version_id, 'title' => 'Manager draft', 'blocks' => [['type' => 'hero', 'heading' => 'Manager draft', 'body' => 'Safe draft only.']]])->assertOk();
    $this->actingAs($manager)->post('https://publish-pilot.theeverbranch.com/website/publish')->assertForbidden();
    $this->actingAs($admin)->post('https://publish-pilot.theeverbranch.com/website/publish')->assertRedirect();
    expect($site->fresh()->public_enabled)->toBeTrue();
    $published = $page->fresh()->publishedVersion;
    $this->actingAs($manager)->post('https://publish-pilot.theeverbranch.com/website/pages/'.$page->id.'/versions/'.$published->id.'/rollback')->assertForbidden();
});

test('customer rollback honors a publishing freeze and preserves the live snapshot until reopened', function (): void {
    $tenant = websitePilotTenant('rollback-freeze');
    $owner = websitePilotUser($tenant, 'owner');
    [$site] = completedWebsitePilot($tenant, $owner);
    $websites = app(ManagedWebsiteService::class);
    $page = $site->pages()->where('slug', '/')->firstOrFail();
    $websites->publish($site, $owner);
    $original = $page->fresh()->publishedVersion;
    $websites->saveDraft($site, $page, ['title' => 'Second live version', 'blocks' => [['type' => 'hero', 'heading' => 'Second live version']]], $owner);
    $websites->publish($site, $owner);
    $current = $page->fresh()->published_version_id;
    $count = $page->versions()->count();
    config()->set('managed_website.publishing_enabled', false);
    $url = 'https://rollback-freeze.theeverbranch.com/website/pages/'.$page->id.'/versions/'.$original->id.'/rollback';
    $this->actingAs($owner)->post($url)->assertStatus(423);
    expect($page->fresh()->published_version_id)->toBe($current)->and($page->versions()->count())->toBe($count);
    config()->set('managed_website.publishing_enabled', true);
    $this->post($url)->assertRedirect();
    expect($page->fresh()->publishedVersion->title)->toBe($original->title)
        ->and($page->fresh()->published_version_id)->not->toBe($original->id)
        ->and($page->versions()->count())->toBe($count + 1);
});

test('public quote validates all six fields, scopes the lead, and never writes legacy systems', function (): void {
    $tenant = websitePilotTenant('quote-pilot');
    $actor = websitePilotUser($tenant);
    [$site, $product] = completedWebsitePilot($tenant, $actor);
    app(ManagedWebsiteService::class)->publish($site, $actor);
    $before = [Order::query()->count(), WebsiteOrder::query()->count(), WebsiteCustomer::query()->count(), FieldServiceJob::query()->count(), MarketingProfile::query()->count()];
    $url = 'https://quote-pilot.theeverbranch.com/products/'.$product->handle.'/quote';

    $this->post($url, ['name' => 'Pat Customer', 'email' => 'pat@gmail.com', 'phone' => '555-0123', 'service_address' => '1 Main St', 'service_needed' => 'Panel upgrade', 'message' => 'Please call after noon.'])->assertRedirect()->assertSessionHasNoErrors();
    $submission = FormSubmission::query()->where('source', 'managed_website_quote')->firstOrFail();
    expect($submission->tenant_id)->toBe($tenant->id)
        ->and(data_get($submission->normalized_payload, 'tenant_site_id'))->toBe($site->id)
        ->and(data_get($submission->normalized_payload, 'website_product_id'))->toBe($product->id)
        ->and(data_get($submission->payload, 'service_address'))->toBe('1 Main St')
        ->and([Order::query()->count(), WebsiteOrder::query()->count(), WebsiteCustomer::query()->count(), FieldServiceJob::query()->count(), MarketingProfile::query()->count()])->toBe($before);
    $this->from($url)->post($url, ['name' => 'Pat', 'email' => 'pat@gmail.com', 'service_address' => '1 Main St', 'service_needed' => 'Panel upgrade', 'message' => 'Missing phone'])->assertSessionHasErrors(['phone']);
    $this->from($url)->post($url, ['name' => 'Spam', 'email' => 'spam@gmail.com', 'phone' => '555-0123', 'service_address' => '1 Main St', 'service_needed' => 'Panel upgrade', 'message' => 'Spam', 'website' => 'filled'])->assertSessionHasErrors(['website']);
});

test('a host may only render the subdomain stored on the published pilot site', function (): void {
    $tenant = websitePilotTenant('wrong-host-pilot');
    $actor = websitePilotUser($tenant);
    [$site] = completedWebsitePilot($tenant, $actor);
    $site->update(['subdomain' => 'verified-pilot']);
    app(ManagedWebsiteService::class)->publish($site->fresh('setup'), $actor);

    $this->get('https://wrong-host-pilot.theeverbranch.com/')->assertNotFound();
    $this->get('https://wrong-host-pilot.theeverbranch.com/about')->assertNotFound();
    $this->get('https://verified-pilot.theeverbranch.com/')->assertNotFound();
    $this->get('https://verified-pilot.theeverbranch.com/about')->assertNotFound();
});
