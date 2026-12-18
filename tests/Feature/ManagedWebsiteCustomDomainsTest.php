<?php

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\TenantSiteDomain;
use App\Models\TenantSitePage;
use App\Models\TenantSitePageVersion;
use App\Models\TenantSiteVersion;
use App\Models\User;
use App\Services\ManagedWebsite\CloudflareWebsiteDomains;
use App\Services\ManagedWebsite\ManagedWebsiteDomainService;
use App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy;
use App\Services\ManagedWebsite\WebsiteDomainMove;
use App\Services\ManagedWebsite\WebsiteIncludedAddress;
use App\Services\Tenancy\PreAuthTenantContextResolver;
use App\Support\Tenancy\TenantHostBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

function customDomainPolicyFixture(): ManagedWebsiteSelfServicePolicy
{
    $policy = Mockery::mock(ManagedWebsiteSelfServicePolicy::class);
    $policy->shouldReceive('registered')->byDefault()->andReturn(false);
    $policy->shouldReceive('trial')->byDefault()->andReturn(['registered_trial' => false, 'state' => 'none']);
    $policy->shouldReceive('unpaidTrial')->byDefault()->andReturn(false);

    return $policy;
}

beforeEach(function (): void {
    config()->set('managed_website.editor_enabled', true);
    config()->set('managed_website.publishing_enabled', true);
    config()->set('managed_website.public_render_enabled', true);
    config()->set('managed_website.custom_domains_enabled', true);
    config()->set('managed_website.custom_domain_activation_enabled', true);
    config()->set('managed_website.custom_domain_target', 'sites.theeverbranch.com');
    $policy = customDomainPolicyFixture();
    $policy->shouldReceive('eligible')->andReturn(false);
    $policy->shouldReceive('registered')->andReturn(false);
    $policy->shouldReceive('publicAccessAllowed')->andReturn(true);
    app()->instance(ManagedWebsiteSelfServicePolicy::class, $policy);
    $edge = Mockery::mock(CloudflareWebsiteDomains::class);
    $edge->shouldReceive('check')->andReturn(['ready' => true, 'message' => 'Ready']);
    app()->instance(CloudflareWebsiteDomains::class, $edge);
    app()->bind(ManagedWebsiteDomainService::class, fn () => new class(app(TenantHostBuilder::class), app(CloudflareWebsiteDomains::class)) extends ManagedWebsiteDomainService
    {
        protected function txtRecords(string $name): array
        {
            if (config('managed_website.test_missing_proof')) {
                return [];
            }
            if (config('managed_website.test_move_proof')) {
                return [config('managed_website.test_move_proof')];
            }
            $hostname = substr($name, strlen('_everbranch-verify.'));
            $domain = TenantSiteDomain::withoutGlobalScopes()->where('hostname', $hostname)->first();

            return $domain ? [$this->verificationValue($domain)] : [];
        }

        protected function cnameRecords(string $name): array
        {
            return config('managed_website.test_wrong_routing') ? ['unrelated.example'] : ['sites.theeverbranch.com'];
        }
    });

    // The legacy test bootstrap schema predates the additive Website pilot
    // migrations. Load this small chain explicitly so this regression remains
    // runnable until the shared SQLite snapshot is refreshed.
    foreach ([
        '2026_07_27_120000_create_managed_website_tables.php',
        '2026_07_27_200000_add_versioned_theme_and_media_to_tenant_sites.php',
        '2026_07_27_230000_create_tenant_site_domains_table.php',
    ] as $migration) {
        if (! Schema::hasTable('tenant_sites') || ($migration !== '2026_07_27_120000_create_managed_website_tables.php' && ! Schema::hasTable($migration === '2026_07_27_200000_add_versioned_theme_and_media_to_tenant_sites.php' ? 'tenant_site_versions' : 'tenant_site_domains'))) {
            (require dirname(__DIR__, 2).'/database/migrations/'.$migration)->up();
        }
    }
});

function customDomainPilot(string $name = 'Domain Pilot', string $slug = 'domain-pilot'): array
{
    $tenant = Tenant::query()->create(['name' => $name, 'slug' => $slug]);
    $actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $actor->tenants()->attach($tenant->id, ['role' => 'admin']);
    TenantModuleEntitlement::query()->create([
        'tenant_id' => $tenant->id,
        'module_key' => 'managed_website',
        'availability_status' => 'available',
        'enabled_status' => 'enabled',
        'billing_status' => 'add_on_paid',
        'entitlement_source' => 'test',
        'price_source' => 'catalog',
    ]);
    config()->set('managed_website.editor_tenant_ids', [$tenant->id]);
    config()->set('managed_website.custom_domain_tenant_ids', [$tenant->id]);
    $site = TenantSite::query()->create(['tenant_id' => $tenant->id, 'status' => 'published', 'public_enabled' => true, 'subdomain' => $slug]);
    $siteVersion = TenantSiteVersion::query()->create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'version_number' => 1, 'status' => 'published', 'settings' => ['theme_name' => $name], 'navigation' => [], 'seo' => [], 'published_at' => now()]);
    $page = TenantSitePage::query()->create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'slug' => '/', 'page_type' => 'home', 'title' => $name]);
    $pageVersion = TenantSitePageVersion::query()->create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'tenant_site_page_id' => $page->id, 'version_number' => 1, 'status' => 'published', 'title' => $name, 'blocks' => [['type' => 'hero', 'heading' => $name]], 'seo' => [], 'published_at' => now()]);
    $site->forceFill(['published_site_version_id' => $siteVersion->id])->save();
    $page->forceFill(['published_version_id' => $pageVersion->id])->save();

    return [$tenant, $actor, $site->fresh()];
}

function publishedCustomDomainPage(Tenant $tenant, TenantSite $site, string $slug, string $title): TenantSitePage
{
    $page = TenantSitePage::query()->create([
        'tenant_id' => $tenant->id,
        'tenant_site_id' => $site->id,
        'slug' => $slug,
        'page_type' => 'standard',
        'title' => $title,
        'is_navigation_visible' => true,
    ]);
    $version = TenantSitePageVersion::query()->create([
        'tenant_id' => $tenant->id,
        'tenant_site_id' => $site->id,
        'tenant_site_page_id' => $page->id,
        'version_number' => 1,
        'status' => 'published',
        'title' => $title,
        'blocks' => [['type' => 'hero', 'heading' => $title]],
        'seo' => [],
        'published_at' => now(),
    ]);
    $page->forceFill(['published_version_id' => $version->id])->save();

    return $page;
}

function addressOwnerPair(): array
{
    [$tenant, $actor, $source] = customDomainPilot('Dahlia Gallery', 'dahlia-gallery');
    [$other, , $target] = customDomainPilot('Elm Pottery', 'elm-pottery');
    $actor->tenants()->updateExistingPivot($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $actor->tenants()->attach($other->id, ['role' => 'owner', 'membership_active' => true]);
    config()->set('managed_website.editor_tenant_ids', [$tenant->id, $other->id]);
    config()->set('managed_website.custom_domain_tenant_ids', [$tenant->id, $other->id]);

    return [$actor, $source, $target];
}

test('an owner checks and changes the included address without changing the workspace or losing old links', function (): void {
    [$actor, $source, $target] = addressOwnerPair();
    $addresses = app(WebsiteIncludedAddress::class);
    $rename = route('managed-website.domains.rename', ['tenant' => $source->tenant_id]);
    $this->actingAs($actor)->withSession(['tenant_id' => $target->tenant_id])
        ->getJson(route('managed-website.domains.availability', ['tenant' => $source->tenant_id, 'address' => 'dahlia-arts']))
        ->assertOk()->assertJson(['available' => true, 'url' => 'https://dahlia-arts.theeverbranch.com']);
    $this->post($rename, [
        'address' => 'Dahlia-Arts', 'current_address' => 'dahlia-gallery.theeverbranch.com',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($addresses->current($source->fresh()))->toBe('dahlia-arts.theeverbranch.com')
        ->and($addresses->current($target->fresh()))->toBe('elm-pottery.theeverbranch.com')
        ->and($source->fresh()->subdomain)->toBe('dahlia-gallery')
        ->and($source->tenant->slug)->toBe('dahlia-gallery')
        ->and($addresses->suggest('Dahlia Arts'))->toBe('dahlia-arts-2');
    $this->get(route('managed-website.index', ['tenant' => $source->tenant_id]))
        ->assertOk()->assertSee('dahlia-arts.theeverbranch.com')->assertSeeText('Change')->assertSee('data-address-check', false);
    $this->get('https://dahlia-gallery.theeverbranch.com/?utm_campaign=spring&other=ignore')
        ->assertRedirect('https://dahlia-arts.theeverbranch.com/?utm_campaign=spring')->assertStatus(301);
    $this->get('https://dahlia-arts.theeverbranch.com/')->assertOk()->assertSee('Dahlia Gallery');
    $this->get('https://dahlia-arts.theeverbranch.com/login')->assertNotFound();
    $this->get('https://dahlia-arts.theeverbranch.com/dashboard')->assertNotFound();
    publishedCustomDomainPage($source->tenant, $source, 'pottery-classes', 'Pottery classes');
    $this->get('https://dahlia-gallery.theeverbranch.com/pottery-classes')->assertRedirect('https://dahlia-arts.theeverbranch.com/pottery-classes');
    $this->get('https://dahlia-arts.theeverbranch.com/pottery-classes')->assertOk()->assertSee('Pottery classes');
    $this->get('https://dahlia-arts.theeverbranch.com/classes')->assertNotFound();
    $this->get('https://dahlia-gallery.theeverbranch.com/not-a-public-page')->assertNotFound();

    $addresses->rename($source, $actor, 'dahlia-second', 'dahlia-arts.theeverbranch.com');
    foreach (['dahlia-arts', 'dahlia-gallery'] as $old) {
        $this->get('https://'.$old.'.theeverbranch.com/products/art?variant=5&utm_source=email')
            ->assertStatus(301)->assertRedirect('https://dahlia-second.theeverbranch.com/products/art?variant=5&utm_source=email');
    }
    $this->get('https://dahlia-arts.theeverbranch.com/invoices/private-token')->assertNotFound();
    $this->post('https://dahlia-arts.theeverbranch.com/cart/items/1')->assertNotFound();
    $this->post($rename, [
        'address' => 'unsaved-name', 'current_address' => 'dahlia-arts.theeverbranch.com',
    ])->assertSessionHasErrors('address');
    foreach (['dahlia-gallery', 'dahlia-arts', 'dahlia-second', 'app', 'www', 'sites', 'two.words', '0002', 'xn--abc', '-bad'] as $taken) {
        expect($addresses->available($taken, $target))->toBeFalse();
    }
    expect(fn () => Tenant::query()->create(['name' => 'Another owner', 'slug' => 'dahlia-arts']))->toThrow(Illuminate\Validation\ValidationException::class);
    $addresses->rename($source, $actor, 'dahlia-gallery', 'dahlia-second.theeverbranch.com');
    $this->get('https://dahlia-second.theeverbranch.com/')->assertRedirect('https://dahlia-gallery.theeverbranch.com/');
    $this->get('https://dahlia-gallery.theeverbranch.com/')->assertOk();
});

test('a draft may reserve a private address and only the active owner can change it', function (): void {
    [$actor, $source] = addressOwnerPair();
    $source->forceFill(['public_enabled' => false, 'status' => 'draft'])->save();
    $addresses = app(WebsiteIncludedAddress::class);
    $addresses->rename($source, $actor, 'my-private-store', 'dahlia-gallery.theeverbranch.com');
    $rename = route('managed-website.domains.rename', ['tenant' => $source->tenant_id]);
    $this->get('https://my-private-store.theeverbranch.com/')->assertNotFound();
    $actor->tenants()->updateExistingPivot($source->tenant_id, ['role' => 'admin']);
    $this->actingAs($actor)->post($rename, [
        'address' => 'changed-by-admin', 'current_address' => 'my-private-store.theeverbranch.com',
    ])->assertForbidden();
    expect($addresses->current($source->fresh()))->toBe('my-private-store.theeverbranch.com');
});

test('move requires a new proof and rechecks permissions, routing and provider readiness before cutover', function (string $status): void {
    [$actor, $source, $target] = addressOwnerPair();
    $moves = app(WebsiteDomainMove::class);
    $domains = app(ManagedWebsiteDomainService::class);
    $row = $domains->request($source, 'www.dahlia-art.example', $actor);
    $row->forceFill(['status' => $status, 'is_primary' => $status === 'active'])->save();
    $original = $row->verification_token;
    $url = route('managed-website.domains.move', ['tenant' => $source->tenant_id, 'domain' => $row]);
    $this->actingAs($actor)->withSession(['tenant_id' => $target->tenant_id])
        ->post($url, ['action' => 'start', 'destination' => $target->id])->assertRedirect()->assertSessionHasNoErrors();
    $pending = $moves->pending($row, $actor);
    expect($pending['value'])->not->toBe($domains->verificationValue($row));
    $this->get(route('managed-website.index', ['tenant' => $source->tenant_id]))
        ->assertOk()->assertSee('Verify and move')->assertSee($pending['value']);
    $input = ['action' => 'complete', 'move_id' => $pending['id']];
    $this->post($url, $input)->assertSessionHasErrors('domain');
    config()->set('managed_website.test_move_proof', $pending['value']);
    config()->set('managed_website.test_wrong_routing', true);
    $this->post($url, $input)->assertSessionHasErrors('domain');
    expect($row->fresh()->status)->toBe($status)
        ->and($row->fresh()->tenant_id)->toBe($source->tenant_id)
        ->and($domains->tenantForActiveHost($row->hostname)?->id)->toBe($status === 'active' ? $source->tenant_id : null);
    config()->set('managed_website.test_wrong_routing', false);
    $actor->tenants()->updateExistingPivot($target->tenant_id, ['membership_active' => false]);
    $this->post($url, $input)->assertStatus(409);
    $actor->tenants()->updateExistingPivot($target->tenant_id, ['membership_active' => true]);
    $this->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
    expect($domains->tenantForActiveHost($row->hostname)?->id)->toBe($target->tenant_id)
        ->and($row->fresh()->verification_token)->not->toBe($original)
        ->and($domains->publicUrl($source->fresh()))->toBe('https://dahlia-gallery.theeverbranch.com/')
        ->and($domains->publicUrl($target->fresh()))->toBe('https://www.dahlia-art.example')
        ->and($source->publishEvents()->where('event_type', 'domain.moved_out')->count())->toBe(1)
        ->and($target->publishEvents()->where('event_type', 'domain.moved_in')->count())->toBe(1);
    $this->post($url, $input)->assertNotFound();
    expect(fn () => $domains->deactivate($row, $actor))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $this->get('https://www.dahlia-art.example/')->assertOk()->assertSee('Elm Pottery')->assertDontSee('Dahlia Gallery');
})->with(['active', 'disabled', 'pending']);

test('a move checks the exact provider hostname and certificate, then preserves the original host on a failed or stale check', function (): void {
    [$actor, $source, $target] = addressOwnerPair();
    config()->set('managed_website.cloudflare', ['enabled' => true, 'zone_id' => str_repeat('a', 32), 'api_token' => 'fixture-token']);
    app()->instance(CloudflareWebsiteDomains::class, new CloudflareWebsiteDomains);
    Http::preventStrayRequests();
    $domains = app(ManagedWebsiteDomainService::class);
    $row = $domains->request($source, 'www.live-move.example', $actor);
    $row->forceFill(['status' => 'active', 'is_primary' => true])->save();
    $moves = app(WebsiteDomainMove::class);
    $moves->begin($row, $target->id, $actor);
    $pending = $moves->pending($row, $actor);
    config()->set('managed_website.test_move_proof', $pending['value']);
    $ready = ['hostname' => $row->hostname, 'status' => 'active', 'ssl' => ['status' => 'active']];
    Http::fakeSequence('api.cloudflare.com/*')
        ->push(['success' => true, 'result' => [['hostname' => 'www.someone-else.example'] + $ready]])
        ->push(['success' => true, 'result' => [['status' => 'pending'] + $ready]])
        ->push(['success' => true, 'result' => [['ssl' => ['status' => 'pending_validation']] + $ready]])
        ->push(['success' => true, 'result' => [$ready]]);
    foreach (range(1, 3) as $attempt) {
        expect(fn () => $moves->complete($row, $pending['id'], $actor))->toThrow(Illuminate\Validation\ValidationException::class);
        expect($domains->tenantForActiveHost($row->hostname)?->id)->toBe($source->tenant_id);
    }
    $moves->complete($row, $pending['id'], $actor);
    Http::assertSentCount(4);
    Http::assertNotSent(fn ($request) => $request->method() !== 'GET' || $request['hostname'] !== $row->hostname);
    expect($domains->tenantForActiveHost($row->hostname)?->id)->toBe($target->tenant_id);
    expect(fn () => $moves->complete($row, $pending['id'], $actor))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertSentCount(4);
});

test('a stale setup job cannot verify an old domain after it has moved to another business', function (): void {
    [$actor, $source, $target] = addressOwnerPair();
    $domains = app(ManagedWebsiteDomainService::class);
    $row = $domains->request($source, 'www.delayed.example', $actor);
    $moves = app(WebsiteDomainMove::class);
    $moves->begin($row, $target->id, $actor);
    $pending = $moves->pending($row, $actor);
    config()->set('managed_website.test_move_proof', $pending['value']);
    $moves->complete($row, $pending['id'], $actor);
    expect(fn () => $domains->verify($row, null))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect($domains->tenantForActiveHost($row->hostname)?->id)->toBe($target->tenant_id)
        ->and($row->fresh()->status)->toBe('active')
        ->and($row->fresh()->last_error)->toBeNull();
});

test('failed final routing checks roll back both the move and the prior primary address', function (): void {
    [$actor, $source, $target] = addressOwnerPair();
    $domains = app(ManagedWebsiteDomainService::class);
    $row = $domains->request($source, 'www.before.example', $actor);
    $row->forceFill(['status' => 'active', 'is_primary' => true])->save();
    $prior = $domains->request($target, 'www.after.example', $actor);
    $prior->forceFill(['status' => 'active', 'is_primary' => true])->save();
    $moves = app(WebsiteDomainMove::class);
    $moves->begin($row, $target->id, $actor);
    $pending = $moves->pending($row, $actor);
    config()->set('managed_website.test_move_proof', $pending['value']);
    $routing = Mockery::mock(ManagedWebsiteDomainService::class);
    $routing->shouldReceive('activationEnabledFor')->andReturn(true);
    $routing->shouldReceive('verificationRecordName')->andReturn($pending['name']);
    $routing->shouldReceive('connectionTarget')->andReturn($pending['routing']);
    $routing->shouldReceive('isPlatformHost')->andReturn(false);
    $routing->shouldReceive('checkProof')->once();
    $routing->shouldReceive('tenantForActiveHost')->once()->andReturn(null);
    $failed = new WebsiteDomainMove($routing, app(\App\Services\ManagedWebsite\ManagedWebsiteService::class), app(WebsiteIncludedAddress::class));
    expect(fn () => $failed->complete($row, $pending['id'], $actor))->toThrow(Illuminate\Validation\ValidationException::class);
    expect($row->fresh()->tenant_id)->toBe($source->tenant_id)
        ->and($prior->fresh()->is_primary)->toBeTrue()
        ->and($domains->publicUrl($source->fresh()))->toBe('https://www.before.example')
        ->and($domains->publicUrl($target->fresh()))->toBe('https://www.after.example')
        ->and($source->publishEvents()->where('event_type', 'domain.moved_out')->exists())->toBeFalse();
});

test('canceled expired and superseded moves do not change the live site', function (): void {
    [$actor, $source, $target] = addressOwnerPair();
    $domains = app(ManagedWebsiteDomainService::class);
    $row = $domains->request($source, 'www.shared-name.example', $actor);
    $row->forceFill(['status' => 'active'])->save();
    $moves = app(WebsiteDomainMove::class);
    $moves->begin($row, $target->id, $actor);
    $first = $moves->pending($row, $actor);
    $moves->begin($row, $target->id, $actor);
    $second = $moves->pending($row, $actor);
    expect($first['value'])->not->toBe($second['value']);
    $moves->cancel($row, $second['id'], $actor);
    expect($moves->pending($row, $actor))->toBeNull();
    $moves->begin($row, $target->id, $actor);
    $this->travel(25)->hours();
    expect($moves->pending($row, $actor))->toBeNull()
        ->and($domains->tenantForActiveHost($row->hostname)?->id)->toBe($source->tenant_id);
});

test('a custom domain stays pending until verified and is bound to one site', function (): void {
    [, $actor, $site] = customDomainPilot();
    $service = app(ManagedWebsiteDomainService::class);
    $domain = $service->request($site, 'https://CollinsElectricSC.com/', $actor);

    expect($domain->hostname)->toBe('collinselectricsc.com')
        ->and($domain->status)->toBe('pending')
        ->and($domain->verification_token)->not->toBeEmpty()
        ->and($service->verificationRecordName($domain->hostname))->toBe('_everbranch-verify.collinselectricsc.com')
        ->and($service->verificationValue($domain))->toStartWith('everbranch-site=');
});

test('every site has an immediate platform address and one-visit custom domain records', function (): void {
    [, $actor, $site] = customDomainPilot('Immediate Site', 'immediate-site');
    config()->set('managed_website.custom_domain_target', 'sites.theeverbranch.com');

    $service = app(ManagedWebsiteDomainService::class);
    $domain = $service->request($site, 'www.immediate-site.example', $actor);

    expect($service->platformUrl($site))->toBe('https://immediate-site.theeverbranch.com/')
        ->and($service->publicUrl($site))->toBe('https://immediate-site.theeverbranch.com/')
        ->and($service->connectionRecords($domain))->toBe([
            [
                'type' => 'TXT',
                'name' => '_everbranch-verify.www.immediate-site.example',
                'value' => 'everbranch-site='.$domain->verification_token,
                'label' => 'Ownership verification',
            ],
            [
                'type' => 'CNAME',
                'name' => 'www.immediate-site.example',
                'value' => 'sites.theeverbranch.com',
                'label' => 'Website routing',
            ],
        ]);
});

test('only an active custom domain resolves a public tenant host', function (): void {
    [$tenant, $actor, $site] = customDomainPilot();
    $domain = app(ManagedWebsiteDomainService::class)->request($site, 'collinselectricsc.com', $actor);
    $domain->forceFill(['status' => 'verified', 'verified_at' => now()])->save();
    app(ManagedWebsiteDomainService::class)->activate($domain, $actor);

    $context = app(PreAuthTenantContextResolver::class)->resolveForRequest(Request::create('https://collinselectricsc.com/'));

    expect($context->tenant?->id)->toBe($tenant->id)
        ->and($context->strategy)->toBe('managed_website_custom_domain');

    $this->get('https://collinselectricsc.com/login')->assertNotFound();
});

test('an active custom domain renders its published child pages without becoming a platform catch-all', function (): void {
    [$tenant, $actor, $site] = customDomainPilot();
    publishedCustomDomainPage($tenant, $site, 'residential', 'Residential electrical services');
    publishedCustomDomainPage($tenant, $site, 'api', 'Never a platform API page');

    $domain = app(ManagedWebsiteDomainService::class)->request($site, 'collinselectricsc.com', $actor);
    $domain->forceFill(['status' => 'verified', 'verified_at' => now()])->save();
    app(ManagedWebsiteDomainService::class)->activate($domain, $actor);

    $this->get('https://collinselectricsc.com/residential')
        ->assertOk()
        ->assertSeeText('Residential electrical services');

    $this->get('https://collinselectricsc.com/not-a-page')->assertNotFound();
    $this->post('https://collinselectricsc.com/not-a-page')->assertNotFound();
    $this->withHeaders(['Accept' => 'application/json'])
        ->get('https://collinselectricsc.com/residential')
        ->assertNotFound();
    $this->get('https://collinselectricsc.com/api')->assertNotFound();
    $this->get('https://collinselectricsc.com/login')->assertNotFound();
    $this->get('https://theeverbranch.com/residential')->assertNotFound();
});

test('active custom domains resolve only their own immutable published pages', function (): void {
    [$firstTenant, $firstActor, $firstSite] = customDomainPilot('First Electrical', 'first-electrical');
    [$secondTenant, $secondActor, $secondSite] = customDomainPilot('Second Electrical', 'second-electrical');
    config()->set('managed_website.custom_domain_tenant_ids', [$firstTenant->id, $secondTenant->id]);

    publishedCustomDomainPage($firstTenant, $firstSite, 'residential', 'First tenant residential service');
    publishedCustomDomainPage($secondTenant, $secondSite, 'residential', 'Second tenant residential service');

    $domains = app(ManagedWebsiteDomainService::class);
    foreach ([
        [$firstSite, 'first-electric.example', $firstActor],
        [$secondSite, 'second-electric.example', $secondActor],
    ] as [$site, $hostname, $actor]) {
        $domain = $domains->request($site, $hostname, $actor);
        $domain->forceFill(['status' => 'verified', 'verified_at' => now()])->save();
        $domains->activate($domain, $actor);
    }

    $this->get('https://first-electric.example/residential')
        ->assertOk()
        ->assertSeeText('First tenant residential service')
        ->assertDontSeeText('Second tenant residential service');
    $this->get('https://second-electric.example/residential')
        ->assertOk()
        ->assertSeeText('Second tenant residential service')
        ->assertDontSeeText('First tenant residential service');
    $this->get('https://unknown-electric.example/residential')->assertNotFound();
});

test('the everbranch public home cannot render a published modern forestry website', function (): void {
    customDomainPilot('Modern Forestry', 'modern-forestry');

    $this->get('https://theeverbranch.com/')
        ->assertOk()
        ->assertDontSee('data-testid="managed-site"', false);
});

test('platform domains cannot be claimed by a customer website', function (): void {
    [, $actor, $site] = customDomainPilot();

    expect(fn () => app(ManagedWebsiteDomainService::class)->request($site, 'theeverbranch.com', $actor))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

test('an attempted custom domain can be removed without deleting audit-safe state', function (): void {
    [, $actor, $site] = customDomainPilot();
    $service = app(ManagedWebsiteDomainService::class);
    $domain = $service->request($site, 'wrong-address.example', $actor);

    $service->cancel($domain, $actor);

    expect($domain->fresh())
        ->status->toBe('disabled')
        ->is_primary->toBeFalse();

    $replacement = $service->request($site, 'collinselectricsc.com', $actor);

    expect($replacement->hostname)->toBe('collinselectricsc.com')
        ->and($replacement->status)->toBe('pending');
});

test('a tenant cannot cancel another tenant’s attempted domain', function (): void {
    [$tenant, $actor, $site] = customDomainPilot();
    $domain = app(ManagedWebsiteDomainService::class)->request($site, 'collinselectricsc.com', $actor);
    [$otherTenant, $otherActor] = customDomainPilot('Other Pilot', 'other-pilot');

    config()->set('managed_website.custom_domain_tenant_ids', [$tenant->id, $otherTenant->id]);

    $this->actingAs($otherActor)->withSession(['tenant_id' => $otherTenant->id])
        ->post(route('managed-website.domains.cancel', ['domain' => $domain]))
        ->assertNotFound();

    expect($domain->fresh()->status)->toBe('pending');
});

test('domain retries retain the proof and never reset a live connection', function (): void {
    [, $actor, $site] = customDomainPilot();
    $service = app(ManagedWebsiteDomainService::class);
    $domain = $service->request($site, 'www.retry.example', $actor);
    $token = $domain->verification_token;
    expect($service->request($site, $domain->hostname, $actor)->verification_token)->toBe($token);
    $domain->forceFill(['status' => 'verified'])->save();
    $service->activate($domain, $actor);
    expect($service->request($site, $domain->hostname, $actor)->status)->toBe('active');
});

test('activation rechecks ownership and rejects a removed record', function (): void {
    [, $actor, $site] = customDomainPilot();
    $service = app(ManagedWebsiteDomainService::class);
    $domain = $service->request($site, 'www.proof.example', $actor);
    $domain->forceFill(['status' => 'verified'])->save();
    config()->set('managed_website.test_missing_proof', true);
    expect(fn () => $service->activate($domain, $actor))->toThrow(Illuminate\Validation\ValidationException::class);
    expect($domain->fresh()->status)->toBe('verified');
});

test('activation rejects incorrect routing and pending certificates', function (): void {
    [, $actor, $site] = customDomainPilot();
    $service = app(ManagedWebsiteDomainService::class);
    $domain = $service->request($site, 'www.routing.example', $actor);
    $domain->forceFill(['status' => 'verified'])->save();
    config()->set('managed_website.test_wrong_routing', true);
    expect(fn () => $service->activate($domain, $actor))->toThrow(Illuminate\Validation\ValidationException::class);
    config()->set('managed_website.test_wrong_routing', false);
    $edge = Mockery::mock(CloudflareWebsiteDomains::class);
    $edge->shouldReceive('check')->once()->andReturn(['ready' => false, 'message' => 'Certificate pending.']);
    app()->instance(CloudflareWebsiteDomains::class, $edge);
    expect(fn () => app(ManagedWebsiteDomainService::class)->activate($domain, $actor))->toThrow(Illuminate\Validation\ValidationException::class);
    expect($domain->fresh()->status)->toBe('verified')->and($domain->fresh()->last_error)->toBe('Certificate pending.');
});

test('domain URLs cannot contain a port login fragment or query', function (): void {
    $service = app(ManagedWebsiteDomainService::class);
    foreach (['https://example.com:8443', 'https://example.com?token=secret', 'https://example.com#fragment', 'https://user@example.com'] as $value) {
        expect($service->normalizeHostname($value, false))->toBeNull();
    }
});

test('the website overview offers guided domain connection and human assistance', function (): void {
    [$tenant, $actor] = customDomainPilot();
    $this->actingAs($actor)->withSession(['tenant_id' => $tenant->id])
        ->get(route('managed-website.index'))
        ->assertOk()
        ->assertSeeText('Connect my domain')
        ->assertSeeText('Handle this for me')
        ->assertSee('www.yourbusiness.com')
        ->assertSee(route('managed-website.products.index'), false);
});

test('paid domains connect automatically after DNS and TLS are ready without a tenant allowlist', function (): void {
    [$tenant, $actor, $site] = customDomainPilot();
    $policy = customDomainPolicyFixture();
    $policy->shouldReceive('eligible')->with(Mockery::on(fn ($candidate) => $candidate->id === $tenant->id))->andReturn(true);
    $policy->shouldReceive('publicAccessAllowed')->andReturn(true);
    app()->instance(ManagedWebsiteSelfServicePolicy::class, $policy);
    config()->set('managed_website.custom_domain_tenant_ids', []);
    $domains = app(ManagedWebsiteDomainService::class);
    $domain = $domains->request($site, 'www.automatic.example', $actor);

    expect($domains->reconcile($domain)->status)->toBe('active')
        ->and($domains->publicUrl($site->fresh()))->toBe('https://www.automatic.example');
});

test('background domain recovery leaves unpaid and frozen connections unactivated', function (): void {
    [$tenant, $actor, $site] = customDomainPilot();
    $domains = app(ManagedWebsiteDomainService::class);
    $domain = $domains->request($site, 'www.unpaid.example', $actor);
    expect($domains->reconcile($domain)->status)->toBe('pending');

    $policy = customDomainPolicyFixture();
    $policy->shouldReceive('eligible')->andReturn(true);
    app()->instance(ManagedWebsiteSelfServicePolicy::class, $policy);
    config()->set('managed_website.custom_domain_activation_enabled', false);
    expect($domains->reconcile($domain)->status)->toBe('verified');
});

test('a verified domain is not activated before website publication', function (): void {
    [, $actor, $site] = customDomainPilot();
    $policy = customDomainPolicyFixture();
    $policy->shouldReceive('eligible')->andReturn(true);
    app()->instance(ManagedWebsiteSelfServicePolicy::class, $policy);
    $site->forceFill(['status' => 'draft', 'public_enabled' => false])->save();
    $domains = app(ManagedWebsiteDomainService::class);
    $domain = $domains->request($site, 'www.draft.example', $actor);
    expect($domains->reconcile($domain)->status)->toBe('verified');
});

test('domain status is read-only and cannot reveal another tenant connection', function (): void {
    [$tenant, $actor, $site] = customDomainPilot();
    $domain = app(ManagedWebsiteDomainService::class)->request($site, 'www.status.example', $actor);
    $this->actingAs($actor)->withSession(['tenant_id' => $tenant->id])
        ->getJson(route('managed-website.domains.status', $domain))->assertOk()->assertJsonPath('status', 'pending')->assertDontSee($domain->verification_token);
    [$otherTenant, $otherActor] = customDomainPilot('Other Status', 'other-status');
    config()->set('managed_website.custom_domain_tenant_ids', [$tenant->id, $otherTenant->id]);
    $this->actingAs($otherActor)->withSession(['tenant_id' => $otherTenant->id])
        ->getJson(route('managed-website.domains.status', $domain))->assertNotFound();
});

test('scheduled recovery finishes a paid pending domain without browser actions', function (): void {
    [, $actor, $site] = customDomainPilot();
    $policy = customDomainPolicyFixture();
    $policy->shouldReceive('eligible')->andReturn(true);
    app()->instance(ManagedWebsiteSelfServicePolicy::class, $policy);
    $edge = Mockery::mock(CloudflareWebsiteDomains::class);
    $edge->shouldReceive('ready')->andReturn(true);
    $edge->shouldReceive('check')->andReturn(['ready' => true, 'message' => 'Ready']);
    app()->instance(CloudflareWebsiteDomains::class, $edge);
    $domain = app(ManagedWebsiteDomainService::class)->request($site, 'www.recover.example', $actor);
    $this->artisan('website:reconcile-domains', ['--limit' => 20])->assertSuccessful();
    expect($domain->fresh()->status)->toBe('active')->and($domain->fresh()->is_primary)->toBeTrue();
    $this->artisan('website:reconcile-domains', ['--limit' => 20])->assertSuccessful();
    expect($domain->fresh()->status)->toBe('active');
});

test('automatic paid domain connection honors website operational freezes before provider work', function (string $gate): void {
    [, $actor, $site] = customDomainPilot();
    $policy = customDomainPolicyFixture();
    $policy->shouldReceive('eligible')->andReturn(true);
    app()->instance(ManagedWebsiteSelfServicePolicy::class, $policy);
    $edge = Mockery::mock(CloudflareWebsiteDomains::class);
    $edge->shouldNotReceive('check');
    app()->instance(CloudflareWebsiteDomains::class, $edge);
    $domains = app(ManagedWebsiteDomainService::class);
    $domain = $domains->request($site, 'www.frozen.example', $actor);
    config()->set('managed_website.'.$gate, false);

    expect($domains->reconcile($domain)->status)->toBe('pending')
        ->and($domain->fresh()->verified_at)->toBeNull()
        ->and($site->fresh()->public_enabled)->toBeTrue();
})->with(['editor_enabled', 'publishing_enabled', 'public_render_enabled']);

test('operational editor and publication freezes retain already connected domain snapshots', function (): void {
    [, $actor, $site] = customDomainPilot();
    $domains = app(ManagedWebsiteDomainService::class);
    $domain = $domains->request($site, 'www.already-live.example', $actor);
    $domain->forceFill(['status' => 'verified'])->save();
    $domain = $domains->activate($domain, $actor);
    $publishedVersion = $site->published_site_version_id;
    config()->set('managed_website.editor_enabled', false);
    config()->set('managed_website.publishing_enabled', false);

    expect($domains->reconcile($domain)->status)->toBe('active')
        ->and($site->fresh()->public_enabled)->toBeTrue()
        ->and($site->fresh()->published_site_version_id)->toBe($publishedVersion);
    $this->get('https://www.already-live.example/')->assertOk()->assertSee('data-testid="managed-site"', false);
});

test('scheduled verification cannot resurrect a canceled or restarted domain connection', function (bool $restart): void {
    [$tenant, $actor, $site] = customDomainPilot();
    $policy = customDomainPolicyFixture();
    $policy->shouldReceive('eligible')->andReturn(true);
    app()->instance(ManagedWebsiteSelfServicePolicy::class, $policy);
    $service = null;
    $domain = null;
    $edge = Mockery::mock(CloudflareWebsiteDomains::class);
    $edge->shouldReceive('ready')->andReturn(true);
    $edge->shouldReceive('check')->once()->with('www.cancel-race.example', true)->andReturnUsing(function () use (&$service, &$domain, $actor, $site, $restart): array {
        // Simulate the owner changing setup while the DNS/provider request is in flight.
        $service->cancel($domain->fresh(), $actor);
        if ($restart) {
            $service->request($site, $domain->hostname, $actor);
        }

        return ['ready' => true, 'message' => 'Ready'];
    });
    app()->instance(CloudflareWebsiteDomains::class, $edge);
    $service = app(ManagedWebsiteDomainService::class);
    $domain = $service->request($site, 'www.cancel-race.example', $actor);
    $originalToken = $domain->verification_token;
    $this->artisan('website:reconcile-domains')->assertSuccessful();
    $current = $domain->fresh();
    expect($current->status)->toBe($restart ? 'pending' : 'disabled')
        ->and($current->activated_at)->toBeNull()
        ->and($current->verified_at)->toBeNull()
        ->and(TenantSiteDomain::withoutGlobalScopes()->where('status', 'active')->count())->toBe(0);
    if ($restart) {
        expect($current->verification_token)->not->toBe($originalToken);
    }
})->with([false, true]);
