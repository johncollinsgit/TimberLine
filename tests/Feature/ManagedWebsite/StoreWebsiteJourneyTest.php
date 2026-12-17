<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\User;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\ManagedWebsite\WebsiteThemeLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    if (! app()->environment('testing') || DB::getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
        $this->markTestSkipped('Run the disposable Store journey on in-memory SQLite.');
    }
    $this->withoutVite();
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    Queue::fake();
    $this->journeyDisk = Storage::fake('store-journey-'.Str::uuid());
    Storage::set('local', $this->journeyDisk);
    Storage::set('public', $this->journeyDisk);
    $this->journeyTables = ['users', 'tenants', 'tenant_user', 'tenant_access_profiles', 'tenant_module_entitlements', 'tenant_sites',
        'tenant_site_setups', 'tenant_site_pages', 'tenant_site_page_versions', 'tenant_site_versions', 'tenant_site_media',
        'tenant_site_redirects', 'tenant_site_publish_events'];
    $this->journeyCounts = collect($this->journeyTables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
    $this->journeyLevel = DB::transactionLevel();
    DB::beginTransaction();
    config(['managed_website.editor_enabled' => true, 'managed_website.publishing_enabled' => true,
        'managed_website.public_render_enabled' => true, 'managed_website.screenshot_enabled' => false,
        'managed_website.custom_domains_enabled' => false, 'managed_website.order_notifications_enabled' => false,
        'tenancy.domains.canonical.base_domain' => 'theeverbranch.com']);
    $this->journeyPaid = [];
    $this->mock(SelfServicePurchaseEligibility::class)->shouldReceive('paidForTenant', 'hasVerifiedPurchase')
        ->andReturnUsing(fn ($tenant) => in_array($tenant instanceof Tenant ? $tenant->id : $tenant, $this->journeyPaid, true));
    $this->merchant = function (string $slug): array {
        $tenant = Tenant::query()->create(['name' => Str::headline($slug), 'slug' => $slug]);
        $user = User::factory()->tenantAdmin()->create(['name' => 'Fictional '.Str::headline($slug),
            'email' => $slug.'@journey.example', 'approved_at' => now(), 'email_verified_at' => now()]);
        $user->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
        TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct',
            'source' => 'test', 'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store']]);
        foreach (config('module_catalog.offers.store.included_module_keys') as $module) {
            TenantModuleEntitlement::query()->create(['tenant_id' => $tenant->id, 'module_key' => $module,
                'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included',
                'entitlement_source' => 'self_service_purchase', 'price_source' => 'store_offer']);
        }
        $this->journeyPaid[] = $tenant->id;
        $admin = fn (string $path = '') => 'https://app.theeverbranch.com/website'.$path.'?tenant='.$slug;
        $public = 'https://'.$slug.'.theeverbranch.com';

        return [$tenant, $user, $admin, $public];
    };
    $this->signInAsMerchant = function (User $owner) {
        $response = $this->post('https://app.theeverbranch.com/login', ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($owner);

        return $response;
    };
    $this->signOutMerchant = function (): void {
        $this->post('https://app.theeverbranch.com/logout')->assertRedirect();
        $this->assertGuest();
    };
    $this->startDesign = function (Tenant $tenant, Closure $admin): TenantSite {
        $this->get($admin())->assertOk();
        $this->post($admin('/setup'), ['theme_key' => 'starter-generic', 'contact_name' => $tenant->name])
            ->assertRedirect()->assertSessionHasNoErrors();
        $site = TenantSite::withoutGlobalScopes()->where('tenant_id', $tenant->id)->sole();
        $this->postJson($admin('/editor/publish'))->assertUnprocessable();
        $this->putJson($admin('/editor/theme'), [
            'current_version_id' => $site->draft_site_version_id,
            'settings' => ['business_contact' => ['name' => $tenant->name, 'email' => 'help@journey.example']],
            'navigation' => [['label' => 'Home', 'url' => '/'], ['label' => 'About', 'url' => '/about']],
        ])->assertOk();

        return $site->refresh();
    };
    $this->package = function (array $files): UploadedFile {
        $path = tempnam(sys_get_temp_dir(), 'store-journey');
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::OVERWRITE);
            foreach ($files as $name => $value) {
                $zip->addFromString($name, is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value);
            }
            $zip->close();

            return UploadedFile::fake()->createWithContent('merchant.zip', file_get_contents($path));
        } finally {
            unlink($path);
        }
    };
});

afterEach(function (): void {
    if (! isset($this->journeyLevel)) {
        return;
    }
    DB::rollBack($this->journeyLevel);
    foreach ($this->journeyDisk->directories() as $folder) {
        $this->journeyDisk->deleteDirectory($folder);
    }
    foreach ($this->journeyDisk->files() as $file) {
        $this->journeyDisk->delete($file);
    }
    expect($this->journeyDisk->allFiles())->toBe([]);
    rmdir($this->journeyDisk->path(''));
    foreach ($this->journeyCounts as $table => $baseline) {
        expect(DB::table($table)->count())->toBe($baseline, $table);
    }
    expect(DB::table('users')->where('email', 'like', '%@journey.example')->exists())->toBeFalse();
    Http::assertNothingSent();
    Notification::assertNothingSent();
    Mail::assertNothingSent();
});

test('a merchant signs back in to a saved private edit, republishes and keeps earlier addresses working', function () {
    [$tenant, $owner, $admin, $public] = ($this->merchant)('journey-fern-shop');
    ($this->signInAsMerchant)($owner);
    $site = ($this->startDesign)($tenant, $admin);
    $page = $site->pages()->where('slug', 'about')->sole();
    $editor = '/editor/'.$page->id;
    $this->get($admin($editor))->assertOk();
    $data = ['current_version_id' => $page->draft_version_id, 'title' => 'About our fern shop',
        'blocks' => [['type' => 'text', 'heading' => 'The fern greenhouse', 'body' => 'Open by appointment.']]];
    $this->putJson($admin($editor), $data)->assertOk();
    $this->putJson($admin($editor), ['title' => 'Stale browser tab'] + $data)->assertConflict();
    $this->get($admin($editor.'/preview'))->assertOk()->assertSeeText('The fern greenhouse')->assertDontSee('Stale browser tab');
    $preview = $admin($editor.'/preview-site');
    $private = $this->get($preview)->assertOk()->assertSeeText('Open by appointment.');
    expect($private->headers->get('Cache-Control'))->toContain('no-store', 'private');
    ($this->signOutMerchant)();
    $this->get($preview)->assertRedirect()->assertDontSee('The fern greenhouse');
    $this->get($public.'/about')->assertNotFound();
    ($this->signInAsMerchant)($owner)->assertRedirect($preview);
    $this->get($preview)->assertOk()->assertSeeText('The fern greenhouse');
    $this->postJson($admin('/editor/publish'))->assertOk();
    $this->get($public.'/about')->assertOk()->assertSeeText('The fern greenhouse');
    $address = $admin('/pages/'.$page->id.'/address');
    $initial = $site->fresh()->draft_site_version_id;
    foreach (['shop', 'contact', 'checkout', '/root', 'https://host.example', 'our--shop', 'two words'] as $invalid) {
        $this->putJson($address, ['site_version' => $initial, 'slug' => $invalid])->assertUnprocessable();
    }
    $this->put($address, ['site_version' => $initial, 'slug' => 'fern-story'])->assertRedirect()->assertSessionHasNoErrors();
    $this->putJson($address, ['site_version' => $initial, 'slug' => 'lost-edit'])->assertConflict();
    $this->get($public.'/about')->assertOk();
    $this->get($public.'/fern-story')->assertNotFound();
    $this->postJson($admin('/editor/publish'))->assertOk();
    $this->get($public.'/about')->assertStatus(301)->assertRedirect($public.'/fern-story');
    $this->put($address, ['site_version' => $site->fresh()->draft_site_version_id, 'slug' => 'nursery'])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson($admin('/editor/publish'))->assertOk();
    foreach (['about', 'fern-story'] as $former) {
        $this->get($public.'/'.$former)->assertStatus(301)->assertRedirect($public.'/nursery');
    }
    $this->get($public.'/nursery')->assertOk()->assertSeeText('The fern greenhouse');
    ($this->signOutMerchant)();
});

test('two merchant logins keep imported Shopify designs, media, editor URLs and draft actions isolated', function () {
    [$tenant, $owner, $admin, $public] = ($this->merchant)('journey-river-studio');
    [$second, $other, $otherAdmin, $otherPublic] = ($this->merchant)('journey-willow-bakery');
    ($this->signInAsMerchant)($owner);
    $site = ($this->startDesign)($tenant, $admin);
    $this->postJson($admin('/editor/publish'))->assertOk();
    $this->get($public.'/')->assertOk()->assertDontSee('Riverside classes');
    $image = UploadedFile::fake()->image('river.png', 12, 9)->get();
    $files = [
        'templates/index.json' => ['sections' => ['a' => ['type' => 'image-banner', 'settings' => ['heading' => 'Riverside classes', 'image' => 'shopify://shop_images/river.png']]], 'order' => ['a']],
        'templates/page.workshops.json' => ['sections' => ['intro' => ['type' => 'rich-text', 'settings' => ['text' => '<p>After-school workshops</p>']]], 'order' => ['intro']],
        'templates/product.json' => ['sections' => ['main' => ['type' => 'main-product']], 'order' => ['main']],
        'assets/river.png' => $image,
    ];
    $this->post($admin('/themes/import'), ['theme' => ($this->package)($files)])->assertRedirect()->assertSessionHasNoErrors();
    $library = app(WebsiteThemeLibrary::class);
    $saved = $library->saved($site)->sole();
    $this->get($admin())->assertOk()->assertSeeText('Native product layout retained');
    $this->post($admin('/themes/'.$saved->id.'/rename'), ['name' => 'River studio redesign'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($admin('/themes/'.$saved->id.'/restore'), [
        'revision' => $library->revision($site->refresh()), 'confirmed' => 1, 'choose_pages' => 1, 'pages' => ['/', 'workshops'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $media = $site->media()->sole();
    $this->journeyDisk->assertExists($media->storage_path);
    $page = $site->pages()->where('slug', 'workshops')->sole();
    $this->get($admin('/editor/'.$page->id.'/preview-site'))->assertOk()->assertSeeText('After-school workshops');
    $this->get($public.'/workshops')->assertNotFound();
    $this->get($public.'/')->assertOk()->assertDontSee('Riverside classes');
    ($this->signOutMerchant)();
    $this->get($public.'/website-media/'.$media->id)->assertNotFound();
    ($this->signInAsMerchant)($other);
    $otherSite = ($this->startDesign)($second, $otherAdmin);
    $this->postJson($otherAdmin('/editor/publish'))->assertOk();
    $this->get($otherAdmin())->assertOk()->assertDontSee('River studio redesign');
    $pasted = $this->get($admin('/editor/'.$page->id.'/preview-site'))->assertDontSee('After-school workshops');
    expect($pasted->getStatusCode())->toBeIn([302, 403, 404]);
    foreach (['', '/preview', '/preview-site'] as $suffix) {
        $this->get($otherAdmin('/editor/'.$page->id.$suffix))->assertNotFound()->assertDontSee('After-school workshops');
    }
    $this->get($otherAdmin('/themes/download').'&theme='.$saved->id)->assertNotFound();
    expect(fn () => $library->apply($otherSite, $other, $saved))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
    $this->postJson($otherAdmin('/themes/'.$saved->id.'/restore'), ['confirmed' => 1, 'revision' => $library->revision($otherSite->refresh())])->assertNotFound();
    $this->postJson($otherAdmin('/themes/'.$saved->id.'/rename'), ['name' => 'Foreign overwrite'])->assertNotFound();
    $this->deleteJson($otherAdmin('/themes/'.$saved->id), ['confirmed' => 1])->assertNotFound();
    $this->putJson($otherAdmin('/pages/'.$page->id.'/address'), ['site_version' => $otherSite->draft_site_version_id, 'slug' => 'other-shop'])->assertNotFound();
    $this->get($otherPublic.'/website-media/'.$media->id)->assertNotFound();
    $this->get($otherPublic.'/workshops')->assertNotFound();
    expect($library->saved($otherSite)->count())->toBe(0);
    ($this->signOutMerchant)();
    ($this->signInAsMerchant)($owner);
    $this->get($admin())->assertOk()->assertSeeText('River studio redesign')->assertDontSee('Foreign overwrite');
    $this->postJson($admin('/editor/publish'))->assertOk();
    ($this->signOutMerchant)();
    $this->get($public.'/')->assertOk()->assertSeeText('Riverside classes');
    $this->get($public.'/workshops')->assertOk()->assertSeeText('After-school workshops');
    $this->get($public.'/website-media/'.$media->id)->assertOk();
    $this->get($otherPublic.'/website-media/'.$media->id)->assertNotFound();
    $this->get($otherPublic.'/')->assertOk()->assertDontSee('Riverside classes');
});

test('renaming a page updates draft buttons, announcements and menu links with queries and fragments', function () {
    [$tenant, $owner, $admin, $public] = ($this->merchant)('journey-clay-store');
    ($this->signInAsMerchant)($owner);
    $site = ($this->startDesign)($tenant, $admin);
    $about = $site->pages()->where('slug', 'about')->sole();
    $home = $site->pages()->where('slug', '/')->sole();
    $this->putJson($admin('/editor/theme'), [
        'current_version_id' => $site->draft_site_version_id,
        'settings' => ['announcement' => ['enabled' => true, 'text' => 'See our hours', 'url' => '/about?source=announcement#hours']],
        'navigation' => [['label' => 'Directions', 'url' => '/about#visit'], ['label' => 'More', 'url' => '/about-our-work'],
            ['label' => 'Retail', 'url' => '/about/?type=retail']],
    ])->assertOk();
    $this->putJson($admin('/editor/'.$home->id), ['current_version_id' => $home->draft_version_id, 'title' => 'Clay store',
        'blocks' => [['type' => 'hero', 'heading' => 'Meet the studio', 'cta_url' => '/about?source=hero#visit', 'cta_label' => 'Visit us']]])->assertOk();
    $this->put($admin('/pages/'.$about->id.'/address'), ['site_version' => $site->fresh()->draft_site_version_id, 'slug' => 'visit-us'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $draft = $site->fresh()->draftSiteVersion;
    expect($draft->navigation[0]['url'])->toBe('/visit-us#visit')
        ->and($draft->navigation[1]['url'])->toBe('/about-our-work')
        ->and($draft->navigation[2]['url'])->toBe('/visit-us/?type=retail')
        ->and($draft->settings['announcement']['url'])->toBe('/visit-us?source=announcement#hours')
        ->and($home->fresh()->draftVersion->blocks[0]['cta_url'])->toBe('/visit-us?source=hero#visit');
    $this->delete($admin('/pages/'.$about->id), ['site_version' => $draft->id])->assertRedirect()->assertSessionHasNoErrors();
    expect(array_column($site->fresh()->draftSiteVersion->navigation, 'url'))->toBe(['/about-our-work']);
    $this->post($admin('/pages/'.$about->id.'/restore'), ['site_version' => $site->fresh()->draft_site_version_id])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($site->fresh()->draftSiteVersion->navigation)->toEqual($draft->navigation);
    $this->postJson($admin('/editor/publish'))->assertOk();
    ($this->signOutMerchant)();
    $this->get($public.'/')->assertOk()->assertSee('/visit-us?source=hero#visit');
    $this->get($public.'/visit-us')->assertOk();
});

test('an invalid theme cannot keep private assets or introduce broken local image references', function () {
    [$tenant, $owner, $admin] = ($this->merchant)('journey-pine-coffee');
    ($this->signInAsMerchant)($owner);
    $site = ($this->startDesign)($tenant, $admin);
    $library = app(WebsiteThemeLibrary::class);
    $version = $library->revision($site);
    $bundle = $library->snapshot($site);
    $bundle['settings']['logo_url'] = 'asset:assets/logo.png';
    $logo = UploadedFile::fake()->image('logo.png', 13, 14)->get();
    foreach (['asset:assets/missing.png', 'https://untrusted.example/broken.png', '/website-media/99999', '/images/no-such-journey-photo.png'] as $badReference) {
        $bundle['pages'][0]['blocks'][0]['image_url'] = $badReference;
        $files = ['theme.json' => $bundle, 'assets/logo.png' => $logo];
        $response = $this->postJson($admin('/themes/import'), ['theme' => ($this->package)($files)]);
        expect($response->getStatusCode())->toBe(422, $badReference)
            ->and($library->saved($site)->count())->toBe(0)
            ->and($site->media()->count())->toBe(0)
            ->and($this->journeyDisk->allFiles())->toBe([])
            ->and($library->revision($site->refresh()))->toBe($version);
    }
    ($this->signOutMerchant)();
});

test('a ZIP restore and its checkpoint keep merchant settings and never expose a private design label', function () {
    [$tenant, $owner, $admin, $public] = ($this->merchant)('journey-holly-studio');
    ($this->signInAsMerchant)($owner);
    $site = ($this->startDesign)($tenant, $admin);
    $library = app(WebsiteThemeLibrary::class);
    $policy = ['mode' => 'test', 'services' => ['USPS:GroundAdvantage'], 'charge_mode' => 'calculated'];
    $site->update(['settings' => ['shipping' => $policy] + $site->settings]);
    $this->putJson($admin('/editor/theme'), [
        'current_version_id' => $site->draft_site_version_id,
        'settings' => ['theme_name' => 'Holly Studio', 'free_shipping_threshold_cents' => 8300], 'navigation' => $site->draftSiteVersion->navigation,
    ])->assertOk();
    $this->postJson($admin('/editor/publish'))->assertOk();
    $live = $site->fresh()->published_site_version_id;
    $file = $this->get($admin('/themes/download'))->assertDownload()->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    try {
        expect($zip->open($file))->toBeTrue();
        $bundle = json_decode($zip->getFromName('theme.json'), true, flags: JSON_THROW_ON_ERROR);
        $zip->close();
    } finally {
        unlink($file);
    }
    expect($bundle['settings'])->not->toHaveKey('shipping')
        ->not->toHaveKey('free_shipping_threshold_cents')
        ->not->toHaveKey('business_contact');
    $bundle['name'] = 'Internal photoshoot estimate';
    $bundle['settings']['typography'] = 'serif';
    $bundle['settings']['announcement'] = ['enabled' => true, 'text' => 'Visit the new studio', 'url' => '/about'];
    $bundle['pages'][0]['title'] = 'Fresh designs';
    $this->post($admin('/themes/import'), ['theme' => ($this->package)(['theme.json' => $bundle])])->assertRedirect()->assertSessionHasNoErrors();
    $restore = function ($saved) use ($admin, $site, $library) {
        $url = $admin('/themes/'.$saved->id.'/restore');
        $body = ['confirmed' => 1, 'revision' => $library->revision($site->fresh())];
        $this->post($url, $body)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($url, $body)->assertConflict();
    };
    $restore($library->saved($site)->sole());
    $draft = $site->fresh()->draftSiteVersion;
    expect($draft->settings['typography'])->toBe('serif')
        ->and($draft->settings['theme_name'])->toBe('Holly Studio')
        ->and($draft->settings['free_shipping_threshold_cents'])->toBe(8300)
        ->and($draft->settings['business_contact']['email'])->toBe('help@journey.example')
        ->and($site->fresh()->settings['shipping'])->toEqual($policy)
        ->and($site->fresh()->published_site_version_id)->toBe($live);
    $this->get($admin('/preview/shop'))->assertOk()->assertSee('Holly Studio')->assertDontSee('Internal photoshoot estimate');
    expect($draft->settings['announcement']['text'])->toBe('Visit the new studio');
    $restore($library->saved($site)->first());
    expect($site->fresh()->draftSiteVersion->settings['announcement']['text'])->not->toBe('Visit the new studio');
    $this->postJson($admin('/editor/publish'))->assertOk();
    $legacy = $library->saved($site)->first();
    $settings = $legacy->settings;
    $settings['theme_bundle']['settings']['shipping'] = $policy;
    $legacy->update(['settings' => $settings]);
    $this->getJson($admin('/themes/download').'&theme='.$legacy->id)->assertUnprocessable()->assertDontSee('USPS:GroundAdvantage');
    $this->postJson($admin('/themes/'.$legacy->id.'/restore'), ['confirmed' => 1, 'revision' => $library->revision($site->fresh())])
        ->assertUnprocessable();
    ($this->signOutMerchant)();
    $this->get($public.'/')->assertOk()->assertSee('Holly Studio')->assertDontSee('Internal photoshoot estimate');
});

test('restoring site history after a rate change keeps the active shipping policy', function () {
    [$tenant, $owner, $admin] = ($this->merchant)('journey-history-rates');
    ($this->signInAsMerchant)($owner);
    $site = ($this->startDesign)($tenant, $admin);
    $prior = $site->draft_site_version_id;
    $site->update(['settings' => ['shipping' => ['mode' => 'test']] + $site->settings]);
    $this->putJson($admin('/editor/theme'), [
        'current_version_id' => $prior, 'navigation' => $site->draftSiteVersion->navigation, 'settings' => ['free_shipping_threshold_cents' => 8300, 'theme_name' => 'New heading'],
    ])->assertOk();
    $this->postJson($admin('/history/site/'.$prior.'/restore'), ['current_version_id' => $site->fresh()->draft_site_version_id])->assertOk();
    $site->refresh();
    expect($site->draftSiteVersion->settings['theme_name'])->not->toBe('New heading')
        ->and($site->draftSiteVersion->settings['free_shipping_threshold_cents'])->toBe(8300)
        ->and($site->settings['shipping'])->toBe(['mode' => 'test']);
    ($this->signOutMerchant)();
});

test('a design saved between draft URL edits restores the same page without publishing the temporary address', function () {
    [$tenant, $owner, $admin, $public] = ($this->merchant)('journey-two-addresses');
    ($this->signInAsMerchant)($owner);
    $site = ($this->startDesign)($tenant, $admin);
    $page = $site->pages()->where('slug', 'about')->sole();
    $count = $site->pages()->count();
    $this->postJson($admin('/editor/publish'))->assertOk();
    $change = fn ($slug) => $this->put($admin('/pages/'.$page->id.'/address'), [
        'site_version' => $site->fresh()->draft_site_version_id, 'slug' => $slug,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $change('temporary-title');
    $this->post($admin('/themes/duplicate'), ['name' => 'Private copy'])->assertSessionHasNoErrors();
    $library = app(WebsiteThemeLibrary::class);
    $saved = $library->saved($site)->sole();
    $change('our-story');
    $this->postJson($admin('/editor/publish'))->assertOk();
    $this->post($admin('/themes/'.$saved->id.'/restore'), ['confirmed' => 1, 'revision' => $library->revision($site->fresh())])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($site->pages()->count())->toBe($count)
        ->and($site->fresh()->draftSiteVersion->navigation[1]['url'])->toBe('/our-story');
    $this->postJson($admin('/editor/publish'))->assertOk();
    ($this->signOutMerchant)();
    $this->get($public.'/about')->assertStatus(301)->assertRedirect($public.'/our-story');
    $this->get($public.'/our-story')->assertOk();
    $this->get($public.'/temporary-title')->assertNotFound();
});
