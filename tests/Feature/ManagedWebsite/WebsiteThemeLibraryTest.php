<?php

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteThemeLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    Http::preventStrayRequests();
    $this->tenant = Tenant::query()->create(['name' => 'Fictional theme studio', 'slug' => 'fictional-theme-shop']);
    $this->owner = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->owner->tenants()->attach($this->tenant->id, ['role' => 'admin', 'membership_active' => true]);
    TenantModuleEntitlement::query()->create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.publishing_enabled' => true,
        'managed_website.public_render_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->tenant->id]]);
    $this->websites = app(ManagedWebsiteService::class);
    $this->site = $this->websites->createSite($this->tenant, $this->owner);
    $this->websites->applyTheme($this->site, 'starter-generic', $this->owner);
    $this->websites->publish($this->site->fresh(), $this->owner);
    $this->site->refresh();
    $this->library = app(WebsiteThemeLibrary::class);
    $this->url = fn (string $path) => 'https://app.theeverbranch.com/website'.$path.'?tenant='.$this->tenant->slug;
    $this->origin = 'https://'.$this->site->subdomain.'.theeverbranch.com';
    $this->actingAs($this->owner);
    $this->upload = function (array $files) {
        $zip = new ZipArchive;
        $file = tempnam(sys_get_temp_dir(), 'fixture-design');
        $zip->open($file, ZipArchive::OVERWRITE);
        foreach ($files as $name => $data) {
            $zip->addFromString($name, is_array($data) ? json_encode($data) : $data);
        }
        $zip->close();
        $upload = UploadedFile::fake()->createWithContent('design.zip', file_get_contents($file));
        unlink($file);

        return $upload;
    };
});

test('redirect search reaches every product and collection and preserves campaign attribution only', function () {
    $url = $this->url;
    $items = [];
    foreach (range(1, 101) as $i) {
        $items[] = [
            'tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id, 'status' => 'active',
            'title' => "Fictional mug $i", 'handle' => 'mug-'.$i,
            'seo' => json_encode(['handle_history' => ['retired-'.$i]]),
        ];
    }
    \App\Models\WebsiteCollection::insert($items);
    \App\Models\WebsiteProduct::insert(array_map(fn ($item) => $item + ['service_details' => $item['seo']], $items));
    $this->get($url('').'&redirect_search=retired-101')->assertOk()->assertSeeText('URL redirects (2)')
        ->assertSeeText('/products/retired-101')->assertSeeText('/shop?collection=retired-101')
        ->assertDontSeeText('/products/retired-88')->assertSee('#address', false);
    $this->get($url('').'&redirect_page=9')->assertOk()->assertSeeText('URL redirects (202)')->assertSeeText('/shop?collection=retired-101');
    $this->get($this->origin.'/collections/retired-101?utm_source=flyer&q=mug&token=private')
        ->assertStatus(301)->assertRedirect($this->origin.'/shop?collection=mug-101&utm_source=flyer&q=mug');
    $this->get($this->origin.'/products/retired-101?utm_source=flyer&token=private')
        ->assertStatus(301)->assertRedirect($this->origin.'/products/mug-101?utm_source=flyer');
});

test('legacy imports preview privately, publish together and never redirect reserved or unowned destinations', function () {
    $url = $this->url;
    $endpoint = $url('/redirects');
    $version = $this->site->draft_site_version_id;
    $this->post($endpoint, ['action' => 'preview', 'site_version' => $version,
        'csv' => UploadedFile::fake()->createWithContent('links.csv', "Redirect from,Redirect to\n/pages/our-story,/about\n/old-shop,/shop\n"),
    ])->assertOk()->assertSeeText('Review redirects')->assertSeeText('/pages/our-story');
    expect($this->site->fresh()->draft_site_version_id)->toBe($version);
    foreach ([['/checkout', '/about'], ['/account/orders/secret', '/'], ['/about', '/shop'],
        ['/old', 'https://elsewhere.example'], ['/missing', '/missing'], ['/old', '/products/another-store']] as [$from, $to]) {
        $this->post($endpoint, ['action' => 'import', 'site_version' => $version, 'rows' => [
            ['from' => '/other', 'to' => '/'], compact('from', 'to'),
        ]])->assertSessionHasErrors('redirects');
    }
    expect($this->site->fresh()->draft_site_version_id)->toBe($version);
    $this->post($endpoint, ['action' => 'import', 'site_version' => $version, 'rows' => [
        ['from' => '/pages/our-story', 'to' => '/about'], ['from' => '/old-shop', 'to' => '/shop'],
    ]])->assertSessionHasNoErrors()->assertRedirect();
    $this->post($endpoint, ['action' => 'remove', 'from' => '/old-shop', 'site_version' => $version])->assertConflict();
    $this->get($this->origin.'/pages/our-story')->assertNotFound();
    $this->websites->publish($this->site->fresh(), $this->owner);
    $this->get($this->origin.'/pages/our-story?utm_source=flyer&secret=hidden')->assertStatus(301)
        ->assertRedirect($this->origin.'/about?utm_source=flyer');
    $this->post($endpoint, ['action' => 'edit', 'site_version' => $this->site->fresh()->draft_site_version_id,
        'from' => '/old-shop', 'to' => '/about'])->assertSessionHasNoErrors();
    $this->post($endpoint, ['action' => 'remove', 'from' => '/pages/our-story',
        'site_version' => $this->site->fresh()->draft_site_version_id])->assertSessionHasNoErrors();
    $this->get($this->origin.'/old-shop')->assertRedirect($this->origin.'/shop');
    $this->websites->publish($this->site->fresh(), $this->owner);
    $this->get($this->origin.'/old-shop')->assertRedirect($this->origin.'/about');
    $this->get($this->origin.'/pages/our-story')->assertNotFound();
    Http::assertNothingSent();
});

test('imported links follow unpublished renames and keep only valid product variants', function () {
    $url = $this->url;
    $page = $this->site->pages()->where('slug', 'about')->firstOrFail();
    $product = \App\Models\WebsiteProduct::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id, 'status' => 'active', 'handle' => 'new-mug', 'title' => 'Mug']);
    $variant = $product->variants()->create(['tenant_id' => $this->tenant->id, 'price_cents' => 1500, 'title' => 'Blue']);
    $rename = fn ($slug) => $this->put($url('/pages/'.$page->id.'/address'), [
        'site_version' => $this->site->fresh()->draft_site_version_id, 'slug' => $slug,
    ])->assertSessionHasNoErrors();
    $rename('draft-story');
    $this->post($url('/redirects'), ['action' => 'import', 'site_version' => $this->site->fresh()->draft_site_version_id,
        'rows' => [['from' => '/pages/story', 'to' => '/draft-story'], ['from' => '/products/old', 'to' => '/products/new-mug']],
    ])->assertSessionHasNoErrors();
    $rename('final-story');
    $this->websites->publish($this->site->fresh(), $this->owner);
    $this->get($this->origin.'/pages/story')->assertRedirect($this->origin.'/final-story');
    $this->get($this->origin.'/products/old?variant='.$variant->id.'&utm_source=spring&private=hidden')
        ->assertStatus(301)->assertRedirect($this->origin.'/products/new-mug?variant='.$variant->id.'&utm_source=spring');
    $this->get($this->origin.'/products/old?variant=99999')->assertNotFound();
});

test('invalid page addresses reopen the right editor with the attempted path', function () {
    $url = $this->url;
    $page = $this->site->pages()->where('slug', 'about')->firstOrFail();
    $this->from($url(''))->put($url('/pages/'.$page->id.'/address'), [
        'site_version' => $this->site->draft_site_version_id, 'slug' => 'checkout', 'address_page' => $page->id,
    ])->assertSessionHasErrors('slug');
    $this->get($url(''))->assertOk()->assertSee('value="checkout" x-model="slug"', false)->assertSee('autofocus aria-invalid="true"', false);
    expect($page->fresh()->slug)->toBe('about');
});

test('downloaded theme can be edited and imported privately with photos and an automatic checkpoint', function () {
    $url = $this->url;
    $live = $this->site->published_site_version_id;
    $draft = $this->site->draft_site_version_id;
    $this->get($url(''))->assertOk()->assertSee('Download theme ZIP');
    $this->post($url('/themes/duplicate'), ['name' => 'My copy'])->assertRedirect()->assertSessionDoesntHaveErrors();
    $copy = $this->library->saved($this->site)->sole();
    $this->post($url('/themes/'.$copy->id.'/rename'), ['name' => 'Renamed copy'])->assertRedirect();
    $this->get($url(''))->assertOk()->assertSee('Renamed copy');
    $response = $this->get($url('/themes/download'))->assertOk()->assertDownload();
    $zip = new ZipArchive;
    expect($zip->open($response->baseResponse->getFile()->getPathname()))->toBeTrue();
    $manifest = json_decode($zip->getFromName('theme.json'), true);
    $zip->close();
    expect($manifest['version'])->toBe(1)->and($manifest['settings'])->not->toHaveKey('business_contact');
    $manifest['name'] = 'Updated design';
    $manifest['settings']['logo_url'] = 'asset:assets/header.png';
    $manifest['pages'][0]['title'] = 'New homepage';
    $upload = ($this->upload)(['theme.json' => $manifest, 'assets/header.png' => UploadedFile::fake()->image('icon.png', 10, 10)->get()]);
    $this->post($url('/themes/import'), ['theme' => $upload])->assertRedirect()->assertSessionDoesntHaveErrors();
    expect($this->site->fresh()->draft_site_version_id)->toBe($draft);
    $saved = $this->library->saved($this->site)->first();
    $this->postJson($url('/themes/'.$saved->id.'/restore'), ['revision' => str_repeat('0', 64), 'confirmed' => 1])->assertStatus(409);
    $this->post($url('/themes/'.$saved->id.'/restore'), ['revision' => $this->library->revision($this->site), 'confirmed' => 1])->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->site->refresh();
    expect($this->site->published_site_version_id)->toBe($live)
        ->and($this->site->draftSiteVersion->settings['logo_url'])->toStartWith('/website-media/')
        ->and($this->site->pages()->where('slug', '/')->first()->draftVersion->title)->toBe('New homepage')
        ->and($this->library->saved($this->site)->count())->toBe(3);
    $again = $this->get($url('/themes/download'))->assertDownload();
    $zip->open($again->baseResponse->getFile()->getPathname());
    expect($zip->numFiles)->toBe(2);
    $zip->close();
    $this->delete($url('/themes/'.$copy->id), ['confirmed' => 1])->assertRedirect();
    $this->delete($url('/themes/'.$live), ['confirmed' => 1])->assertNotFound();
    Http::assertNothingSent();
});

test('invalid theme links and unexpected section fields roll back package photos and leave no saved design', function () {
    $url = $this->url;
    $manifest = $this->library->snapshot($this->site);
    $manifest['settings']['logo_url'] = 'asset:assets/brand.png';
    $files = ['assets/brand.png' => UploadedFile::fake()->image('brand.png', 12, 12)->get()];
    $before = Storage::disk('local')->allFiles();
    foreach ([['cta_url' => '//untrusted.example'], ['cta_url' => 'javascript:alert(1)'], ['custom_script' => 'unsafe']] as $invalid) {
        $manifest['pages'][0]['blocks'][0] = ['type' => 'hero', ...$invalid];
        $this->postJson($url('/themes/import'), ['theme' => ($this->upload)(['theme.json' => $manifest] + $files)])->assertUnprocessable();
        expect($this->library->saved($this->site)->count())->toBe(0)
            ->and(Storage::disk('local')->allFiles())->toBe($before)
            ->and($this->site->media()->count())->toBe(0);
    }
    Http::assertNothingSent();
});

test('Shopify conversion reads only data and reports skipped apps; malformed packages change nothing', function () {
    $url = $this->url;
    $this->post($url('/themes/import'), ['theme' => ($this->upload)([
        'templates/index.json' => ['sections' => ['a' => ['type' => 'image-banner', 'settings' => ['heading' => 'Fictional hero']], 'b' => ['type' => 'apps']], 'order' => ['a', 'b']],
        'config/settings_data.json' => ['current' => ['type_body_font' => 'georgia_n4']],
        'layout/theme.liquid' => 'untrusted-liquid-fixture',
    ])])->assertRedirect()->assertSessionDoesntHaveErrors();
    $manifest = $this->library->saved($this->site)->sole()->settings['theme_bundle'];
    expect($manifest['pages'][0]['blocks'][0])->toBe(['type' => 'hero', 'heading' => 'Fictional hero'])
        ->and($manifest['settings']['typography'])->toBe('serif')
        ->and(implode(' ', $manifest['report']))->toContain('Skipped section apps')
        ->and(json_encode($manifest))->not->toContain('untrusted-liquid-fixture');
    foreach ([['../theme.json' => '{}'], ['theme.json' => ['version' => 7]], ['theme.json' => '{}', 'bad.php' => 'bad'], ['templates/index.json' => '{}']] as $files) {
        $this->postJson($url('/themes/import'), ['theme' => ($this->upload)($files)])->assertUnprocessable();
    }
    expect($this->library->saved($this->site)->count())->toBe(1)->and($this->site->fresh()->draft_site_version_id)->toBe($this->site->draft_site_version_id);
    Http::assertNothingSent();
});

test('Shopify page variants restore in section order and keep template-specific conversion notes through a ZIP round trip', function () {
    $url = $this->url;
    $draft = $this->site->draft_site_version_id;
    $live = $this->site->published_site_version_id;
    $home = $this->site->pages()->where('slug', '/')->sole();
    $files = [
        'templates/index.json' => ['sections' => ['main' => ['type' => 'rich-text', 'settings' => ['heading' => 'New home']]], 'order' => ['main']],
        'templates/page.our-process.json' => ['sections' => [
            'contact' => ['type' => 'contact-form'],
            'intro' => ['type' => 'rich-text', 'blocks' => [
                'one' => ['type' => 'heading', 'settings' => ['heading' => 'Second heading']],
                'two' => ['type' => 'heading', 'settings' => ['heading' => 'First heading']],
                'widget' => ['type' => 'shopify://apps/widget'],
            ], 'block_order' => ['two', 'one', 'widget']],
            'details' => ['type' => 'image-with-text', 'settings' => ['text' => '<p>About our process.</p>', 'image' => 'shopify://shop_images/sample.png']],
            'removed' => ['type' => 'slideshow', 'disabled' => true],
        ], 'order' => ['intro', 'removed', 'details', 'contact']],
        'templates/page.json' => ['sections' => ['main' => ['type' => 'main-page']], 'order' => ['main']],
        'templates/product.coffee.json' => ['sections' => ['main' => ['type' => 'main-product'], 'also' => ['type' => 'related-products']], 'order' => ['main', 'also']],
        'templates/collection.json' => ['sections' => ['grid' => ['type' => 'main-collection-product-grid']], 'order' => ['grid']],
        'templates/cart.json' => ['sections' => [], 'order' => []],
        'templates/product.manual.liquid' => 'do not execute',
        'config/settings_data.json' => ['current' => ['logo' => 'shopify://shop_images/sample.png', 'colors_button' => '#559900']],
        'assets/sample.png' => UploadedFile::fake()->image('sample.png', 10, 10)->get(),
    ];
    $this->post($url('/themes/import'), ['theme' => ($this->upload)($files)])->assertRedirect()->assertSessionDoesntHaveErrors();
    $saved = $this->library->saved($this->site)->sole();
    $bundle = $saved->settings['theme_bundle'];
    $report = implode("\n", $bundle['report']);
    expect($this->site->fresh()->draft_site_version_id)->toBe($draft)
        ->and($bundle['pages'])->toHaveCount(3)
        ->and($bundle['settings']['logo_url'])->toStartWith('/website-media/')
        ->and($bundle['settings']['theme_palette']['brand'])->toBe('#559900')
        ->and($report)->toContain('templates/product.coffee.json · Native product layout retained', 'main-product, related-products',
            'templates/collection.json · Native collection layout retained', 'main-collection-product-grid',
            'templates/product.manual.liquid', 'templates/cart.json', 'Add the Shopify page body', 'An app block', 'Skipped section slideshow');
    $this->get($url(''))->assertOk()->assertSeeText('Choose pages to restore')->assertSeeText('templates/product.coffee.json');
    $this->post($url('/themes/duplicate'), ['theme' => $saved->id, 'name' => 'Copy'])->assertRedirect()->assertSessionDoesntHaveErrors();
    $copy = $this->library->saved($this->site)->first();
    $this->post($url('/themes/'.$copy->id.'/rename'), ['name' => 'Private process'])->assertRedirect()->assertSessionDoesntHaveErrors();
    $response = $this->get($url('/themes/download').'&theme='.$copy->id)->assertOk()->assertDownload();
    $archive = UploadedFile::fake()->createWithContent('design.zip', file_get_contents($response->baseResponse->getFile()->getPathname()));
    $this->post($url('/themes/import'), ['theme' => $archive])->assertRedirect()->assertSessionDoesntHaveErrors();
    $import = $this->library->saved($this->site)->first();
    expect($import->settings['theme_bundle']['name'])->toBe('Private process')
        ->and($import->settings['theme_bundle']['report'])->toEqual($bundle['report'])
        ->and($this->site->media()->count())->toBe(1);
    $this->postJson($url('/themes/import'), ['theme' => ($this->upload)(['theme.json' => [
        'format' => 'everbranch.theme', 'version' => 1, 'source' => 'shopify-json', 'name' => 'Extra menu', 'settings' => [],
        'pages' => [$bundle['pages'][0]], 'navigation' => [['label' => 'Replace', 'url' => '/']],
    ]])])->assertUnprocessable()->assertJsonValidationErrors('theme');
    $restore = $url('/themes/'.$import->id.'/restore');
    $payload = ['confirmed' => 1, 'revision' => $this->library->revision($this->site), 'choose_pages' => 1];
    $this->postJson($restore, $payload)->assertUnprocessable();
    $this->postJson($restore, $payload + ['pages' => ['unrelated']])->assertUnprocessable();
    $this->post($restore, $payload + ['pages' => ['our-process']])->assertRedirect()->assertSessionDoesntHaveErrors();
    $page = $this->site->pages()->where('slug', 'our-process')->sole();
    expect(array_column($page->draftVersion->blocks, 'type'))->toBe(['text', 'image_with_text', 'contact_form'])
        ->and($page->draftVersion->blocks[0]['heading'])->toBe('First heading')
        ->and($page->draftVersion->blocks[1]['body'])->toBe('About our process.')
        ->and($page->draftVersion->blocks[1]['image_url'])->toStartWith('/website-media/')
        ->and($page->published_version_id)->toBeNull()
        ->and($home->fresh()->draft_version_id)->toBe($home->draft_version_id)
        ->and($this->site->fresh()->draftSiteVersion->navigation)->toBe($this->site->draftSiteVersion->navigation)
        ->and($this->site->fresh()->draftSiteVersion->settings['theme_palette']['ink'])->toBe($this->site->draftSiteVersion->settings['theme_palette']['ink'])
        ->and($this->site->fresh()->published_site_version_id)->toBe($live);
    $this->get($this->origin.'/our-process')->assertNotFound();
    Http::assertNothingSent();
});

test('a page-only package supports selected trial pages and rejects oversize restores atomically', function () {
    $url = $this->url;
    $template = ['sections' => ['intro' => ['type' => 'rich-text', 'settings' => ['heading' => 'Page intro']]], 'order' => ['intro']];
    $files = ['templates/page.hours.json' => $template, 'templates/page.returns.json' => $template];
    $this->post($url('/themes/import'), ['theme' => ($this->upload)($files)])->assertRedirect()->assertSessionDoesntHaveErrors();
    $saved = $this->library->saved($this->site)->sole();
    $draft = $this->site->draft_site_version_id;
    $count = $this->site->pages()->count();
    $policy = $this->mock(ManagedWebsiteSelfServicePolicy::class);
    $policy->shouldReceive('registered', 'draftEditable', 'unpaidTrial', 'draftViewable')->andReturn(true);
    $policy->shouldReceive('eligible')->andReturn(false);
    $policy->shouldReceive('trial')->andReturn(['registered_trial' => true, 'state' => 'active', 'limits' => ['website_pages' => $count + 1]]);
    $payload = ['revision' => $this->library->revision($this->site), 'confirmed' => 1];
    $restore = $url('/themes/'.$saved->id.'/restore');
    $this->postJson($restore, $payload)->assertUnprocessable()->assertJsonValidationErrors('title');
    expect($this->site->fresh()->draft_site_version_id)->toBe($draft)
        ->and($this->site->pages()->count())->toBe($count)->and($this->library->saved($this->site)->count())->toBe(1);
    $this->post($restore, $payload + ['choose_pages' => 1, 'pages' => ['hours']])->assertRedirect()->assertSessionDoesntHaveErrors();
    expect($this->site->pages()->where('slug', 'hours')->exists())->toBeTrue()
        ->and($this->site->pages()->where('slug', 'returns')->exists())->toBeFalse()
        ->and($this->site->pages()->count())->toBe($count + 1);
    Http::assertNothingSent();
});

test('unknown theme versions cannot enter the library, duplicate, download or replace a draft', function () {
    $url = $this->url;
    $manifest = $this->library->snapshot($this->site);
    $manifest['version'] = 999;
    $this->postJson($url('/themes/import'), ['theme' => ($this->upload)(['theme.json' => $manifest])])->assertUnprocessable()->assertJsonValidationErrors('theme');
    $this->post($url('/themes/duplicate'), ['name' => 'Future copy'])->assertRedirect();
    $saved = $this->library->saved($this->site)->sole();
    $saved->update(['settings' => ['theme_bundle' => $manifest]]);
    $this->getJson($url('/themes/download').'&theme='.$saved->id)->assertUnprocessable();
    $this->postJson($url('/themes/duplicate'), ['theme' => $saved->id, 'name' => 'Another copy'])->assertUnprocessable();
    $this->postJson($url('/themes/'.$saved->id.'/restore'), ['confirmed' => 1, 'revision' => $this->library->revision($this->site)])->assertUnprocessable();
    expect($this->library->saved($this->site)->count())->toBe(1)
        ->and($this->site->fresh()->draft_site_version_id)->toBe($this->site->draft_site_version_id);
    Http::assertNothingSent();
});

test('page renames and removals wait for publication and can be restored without losing history', function () {
    $url = $this->url;
    $page = $this->site->pages()->where('slug', 'about')->sole();
    $params = fn () => ['site_version' => $this->site->fresh()->draft_site_version_id];
    $base = '/pages/'.$page->id;
    $this->putJson($url($base.'/address'), $params() + ['slug' => 'shop'])->assertUnprocessable();
    $this->put($url($base.'/address'), $params() + ['slug' => 'our-story'])->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->get($this->origin.'/about')->assertOk();
    $this->get($this->origin.'/our-story')->assertNotFound();
    $this->websites->publish($this->site->fresh(), $this->owner);
    $this->get($this->origin.'/about')->assertStatus(301)->assertRedirect($this->origin.'/our-story');
    $this->get($this->origin.'/our-story')->assertOk();
    $this->delete($url($base), $params())->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->get($this->origin.'/our-story')->assertOk();
    $this->websites->publish($this->site->fresh(), $this->owner);
    $this->get($this->origin.'/our-story')->assertNotFound();
    $this->get($this->origin.'/about')->assertNotFound();
    expect($page->fresh()->versions()->count())->toBeGreaterThan(1);
    $this->post($url($base.'/restore'), $params())->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->websites->publish($this->site->fresh(), $this->owner);
    $this->get($this->origin.'/our-story')->assertOk();
    Http::assertNothingSent();
});

test('nested Shopify ZIP converts ordered FAQ rows and columns into editable blocks with portable photos', function () {
    $url = $this->url;
    $live = $this->site->published_site_version_id;
    $files = [
        '__MACOSX/Studio/._theme.json' => 'metadata', 'Studio/.DS_Store' => 'metadata',
        'Studio/templates/index.json' => ['order' => ['faq', 'values'], 'sections' => [
            'values' => ['type' => 'multicolumn', 'settings' => ['title' => 'Our values'], 'blocks' => [
                'a' => ['type' => 'column', 'settings' => ['title' => 'Repair', 'text' => '<p>Mend &amp; reuse</p><p>Local first.</p>', 'image' => 'shopify://shop_images/studio.png']],
                'b' => ['type' => 'column', 'settings' => ['title' => 'Reuse', 'link' => 'shopify://pages/reuse']],
                'app' => ['type' => 'shopify://apps/test', 'settings' => ['title' => 'Never imported']],
            ], 'block_order' => ['b', 'a', 'app']],
            'faq' => ['type' => 'collapsible-content', 'settings' => ['heading' => 'Visiting'], 'blocks' => [
                'a' => ['type' => 'collapsible_row', 'settings' => ['heading' => 'Hours?', 'row_content' => '<p>Weekdays</p>']],
                'b' => ['type' => 'collapsible_row', 'settings' => ['heading' => 'Parking?', 'row_content' => 'On the street.']],
                'c' => ['type' => 'collapsible_row', 'settings' => ['heading' => '{{ page.title }}', 'row_content' => 'Dynamic row']],
            ], 'block_order' => ['b', 'c', 'a']],
        ]],
        'Studio/assets/studio.png' => UploadedFile::fake()->image('studio.png', 12, 12)->get(),
    ];
    $this->post($url('/themes/import'), ['theme' => ($this->upload)($files)])->assertSessionHasNoErrors()->assertRedirect();
    $saved = $this->library->saved($this->site)->sole();
    $bundle = $saved->settings['theme_bundle'];
    $blocks = $bundle['pages'][0]['blocks'];
    expect(array_column($blocks, 'type'))->toBe(['faq_list', 'service_cards'])
        ->and(array_column($blocks[0]['items'], 'heading'))->toBe(['Parking?', 'Hours?'])
        ->and(array_column($blocks[1]['items'], 'heading'))->toBe(['Reuse', 'Repair'])
        ->and($blocks[1]['items'][1]['body'])->toBe("Mend & reuse\nLocal first.")
        ->and($blocks[1]['items'][1]['image_url'])->toStartWith('/website-media/')
        ->and(implode(' ', $bundle['report']))->toContain('Replace dynamic content', 'column links', 'An app block')
        ->and($this->site->fresh()->draft_site_version_id)->toBe($this->site->draft_site_version_id);
    $this->post($url('/themes/'.$saved->id.'/restore'), ['revision' => $this->library->revision($this->site), 'confirmed' => 1])
        ->assertSessionHasNoErrors()->assertRedirect();
    $home = $this->site->pages()->where('slug', '/')->sole();
    $this->get($url('/editor/'.$home->id.'/preview-site'))->assertOk()->assertSeeTextInOrder(['Parking?', 'Hours?', 'Reuse', 'Repair'])->assertDontSeeText('Dynamic row');
    $download = $this->get($url('/themes/download'))->assertDownload()->baseResponse->getFile()->getPathname();
    try {
        $zip = new ZipArchive;
        expect($zip->open($download))->toBeTrue();
        $repacked = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $repacked['Editable/'.$zip->getNameIndex($index)] = $zip->getFromIndex($index);
        }
        $zip->close();
        $this->post($url('/themes/import'), ['theme' => ($this->upload)($repacked)])->assertSessionHasNoErrors()->assertRedirect();
        expect($this->site->media()->count())->toBe(1)
            ->and($this->site->fresh()->published_site_version_id)->toBe($live)
            ->and($this->library->saved($this->site)->first()->settings['theme_bundle']['pages'][0]['blocks'])->toEqual($blocks);
        $this->postJson($url('/themes/import'), ['theme' => ($this->upload)($repacked + ['Other/theme.json' => '{}'])])->assertUnprocessable();
        $this->postJson($url('/themes/import'), ['theme' => ($this->upload)($repacked + ['Editable/../file.png' => 'bad'])])->assertUnprocessable();
    } finally {
        if (is_file($download)) {
            unlink($download);
        }
    }
    Http::assertNothingSent();
});

test('restoring a saved design and starter after renaming keeps current addresses, links and redirects', function () {
    $url = $this->url;
    $page = $this->site->pages()->where('slug', 'about')->sole();
    $home = $this->site->pages()->where('slug', '/')->sole();
    $count = $this->site->pages()->count();
    $links = [['label' => 'Visit', 'url' => '/about/#visit'], ['label' => 'Shop', 'url' => '/shop?collection=coffee&q=light%20roast&tenant=foreign&account=leak#results']];
    $this->websites->saveSiteDraft($this->site, ['navigation' => $links], $this->owner);
    $this->websites->saveDraft($this->site, $home, ['blocks' => [['type' => 'hero', 'heading' => 'Coffee', 'cta_url' => '/about?origin=button#visit', 'cta_label' => 'About']]], $this->owner);
    $this->post($url('/themes/duplicate'), ['name' => 'Coffee shop'])->assertSessionHasNoErrors();
    $saved = $this->library->saved($this->site)->sole();
    $rename = fn (string $slug) => $this->put($url('/pages/'.$page->id.'/address'), ['site_version' => $this->site->fresh()->draft_site_version_id, 'slug' => $slug]);
    $rename('studio')->assertSessionHasNoErrors();
    $this->get($url(''))->assertOk()->assertSeeText('Use live address');
    $restore = fn () => $this->post($url('/themes/'.$saved->id.'/restore'), [
        'revision' => $this->library->revision($this->site->fresh()), 'confirmed' => '1',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $restore();
    expect($this->site->fresh()->draftSiteVersion->navigation[0]['url'])->toBe('/studio/#visit')
        ->and($home->fresh()->draftVersion->blocks[0]['cta_url'])->toBe('/studio?origin=button#visit');
    $this->get($url('/editor/'.$home->id.'/preview-site'))->assertOk()
        ->assertSee('/preview/shop?tenant='.$this->tenant->slug.'&collection=coffee&q=light%20roast#results')
        ->assertDontSee('tenant=foreign')->assertDontSee('account=leak');
    $rename('about')->assertSessionHasNoErrors()->assertSessionHas('status', 'The draft uses your live address again.');
    expect($this->site->fresh()->draftSiteVersion->navigation[0]['url'])->toBe('/about/#visit');
    $rename('studio')->assertSessionHasNoErrors();
    $this->websites->publish($this->site->fresh(), $this->owner);
    $published = $this->site->fresh()->published_site_version_id;
    $this->websites->applyTheme($this->site->fresh(), 'starter-generic', $this->owner);
    expect(array_column($this->site->fresh()->draftSiteVersion->navigation, 'url'))->toContain('/studio')->not->toContain('/about');
    $restore();
    expect($this->site->pages()->count())->toBe($count)
        ->and($this->site->fresh()->published_site_version_id)->toBe($published)
        ->and($this->site->fresh()->draftSiteVersion->navigation[0]['url'])->toBe('/studio/#visit');
    $this->get($this->origin.'/about')->assertStatus(301)->assertRedirect($this->origin.'/studio');
    Http::assertNothingSent();
});
