<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WebsiteCollection;
use App\Models\WebsiteProduct;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->tenant = Tenant::create(['name' => 'Fir Studio', 'slug' => 'fir-studio']);
    $this->admin = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->admin->tenants()->attach($this->tenant->id, ['role' => 'admin', 'membership_active' => true]);
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch',
        'app.url' => 'https://app.theeverbranch.test', 'managed_website.editor_enabled' => true, 'managed_website.publishing_enabled' => true,
        'managed_website.public_render_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->tenant->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    Store::create(['tenant_id' => Tenant::create(['name' => 'Marketplace', 'slug' => 'market-store'])->id,
        'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->maker = Maker::create(['name' => 'Fir Studio', 'slug' => 'fir-studio', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Small batches']);
    $this->owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available',
        'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    $websites = app(ManagedWebsiteService::class);
    $this->site = $websites->createSite($this->tenant, $this->admin);
    $websites->publish($this->site->fresh(), $this->admin);
    $this->site->refresh();
    $this->collection = WebsiteCollection::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'title' => 'Winter work', 'handle' => 'winter-work', 'status' => 'active']);
    $this->dashboard = 'https://marketsandmakers.test/maker/'.$this->maker->id;
    $this->workspace = 'https://app.theeverbranch.test/marketplace/workspaces/'.$this->maker->id;
    $this->profile = 'https://marketsandmakers.test/makers/'.$this->maker->slug.'?section=products';
});

it('connects a maker, previews and shares a collection, and follows product editor changes on the public shop', function () {
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->dashboard.'?tab=connection')->assertOk()->assertSeeText('Connect your Everbranch shop');
    $handoff = $this->post($this->dashboard.'/connect')->assertRedirect()->headers->get('Location');
    $this->actingAs($this->admin)->withSession(['active_tenant_id' => $this->tenant->id]);
    $this->get($handoff)->assertOk()->assertSeeText('Fir Studio');
    $this->post($handoff, ['tenant_id' => $this->tenant->id, 'consent' => 1])->assertRedirect();
    $this->get('https://app.theeverbranch.test'.route('managed-website.collections.index', ['tenant' => $this->tenant->slug], false))
        ->assertOk()->assertSeeText('Choose a collection for Fir Studio')->assertSee($this->workspace.'#shop-collection');
    $this->get($this->workspace)->assertOk()->assertSeeText('Choose a collection')->assertSeeText('Winter work');
    $this->get(route('managed-website.products.index', ['tenant' => $this->tenant->slug]))->assertOk();
    $data = ['catalog_form' => 1, 'title' => 'Birch bowl', 'handle' => 'birch-bowl', 'description' => 'Turned by hand',
        'status' => 'active', 'product_type' => 'physical', 'track_inventory' => true, 'collection_ids' => [$this->collection->id],
        'retained_media' => [], 'image_urls' => 'https://images.example.test/bowl.jpg',
        'variants' => [['title' => 'Natural', 'sku' => 'BOWL', 'price' => '30.00', 'inventory_quantity' => 2, 'is_available' => true]]];
    $this->postJson(route('managed-website.products.store'), $data)->assertRedirect();
    $product = WebsiteProduct::where('handle', 'birch-bowl')->firstOrFail();
    $this->get($this->workspace.'?collection='.$this->collection->id)->assertOk()->assertSeeText('Birch bowl')->assertSeeText('Share this collection');
    $this->get($this->profile)->assertOk()->assertDontSeeText('Birch bowl');
    $this->post($this->workspace.'/collection', ['collection_id' => $this->collection->id])->assertRedirect();
    $this->get($this->workspace)->assertOk()->assertSeeText('View my shop');
    $bring = $this->dashboard.'/bring';
    $this->post($bring.'/preview', ['source' => 'everbranch', 'collection' => $this->collection->id])->assertRedirect()->assertSessionHasNoErrors();
    $selection = \App\Models\Marketplace\Operation::where('kind', 'mm_bring_draft')->sole()->result;
    expect($selection['selected'])->toBe([(string) $product->variants()->sole()->id])->and($selection['future'])->toBeTrue();
    $this->get($this->profile)->assertOk()->assertSeeText('Winter work')->assertSeeText('Birch bowl')->assertSeeText('$30.00')
        ->assertSee('https://fir-studio.theeverbranch.com/products/birch-bowl')->assertSee('https://images.example.test/bowl.jpg');
    $data['revision'] = 1;
    $data['variants'][0] = [...$data['variants'][0], 'id' => $product->variants()->firstOrFail()->id, 'price' => '34.00', 'inventory_quantity' => 0];
    $data['title'] = 'Carved birch bowl';
    $data['image_urls'] = 'https://images.example.test/carved.jpg';
    $this->putJson('https://app.theeverbranch.test'.route('managed-website.products.update', ['product' => $product, 'tenant' => $this->tenant->slug], false), $data)->assertRedirect();
    $this->flushSession();
    auth()->forgetGuards();
    $this->get($this->profile)->assertOk()->assertSeeText('Carved birch bowl')->assertSeeText('$34.00')->assertSeeText('Currently unavailable')
        ->assertSee('https://images.example.test/carved.jpg')->assertDontSee('https://images.example.test/bowl.jpg')->assertDontSeeText('$30.00');
    $this->get('https://fir-studio.theeverbranch.com/products/birch-bowl')->assertOk()->assertSeeText('Carved birch bowl');
    $product->update(['status' => 'draft']);
    $this->get($this->profile)->assertOk()->assertDontSeeText('Carved birch bowl');
    $product->update(['status' => 'active']);
    $product->collections()->detach();
    $this->get($this->profile)->assertOk()->assertDontSeeText('Carved birch bowl');
    $product->collections()->attach($this->collection->id, ['tenant_id' => $this->tenant->id]);
    $this->get($this->profile)->assertOk()->assertSeeText('Carved birch bowl');
    expect(Listing::count())->toBe(0);
});

it('previews connected collections privately and keeps future options and unchosen prices off the maker page', function () {
    $this->maker->update(['tenant_id' => $this->tenant->id, 'connected_by' => $this->admin->id]);
    $product = WebsiteProduct::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'handle' => 'ash-spoon', 'title' => 'Ash spoon', 'status' => 'active', 'product_type' => 'physical', 'track_inventory' => false]);
    $product->collections()->attach($this->collection->id, ['tenant_id' => $this->tenant->id]);
    $add = fn ($title, $price) => $product->variants()->create(['tenant_id' => $this->tenant->id, 'title' => $title, 'price_cents' => $price, 'is_available' => true]);
    $add('Small', 1900);
    $picked = $add('Large', 3100);
    $url = $this->dashboard.'/bring';
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($url)->assertOk()->assertSeeText('Winter work');
    $this->post($url.'/preview', ['source' => 'everbranch', 'collection' => $this->collection->id])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($url)->assertOk()->assertSeeText('Ash spoon')->assertSeeText('Small')->assertSeeText('Large')->assertSeeText('0 chosen');
    $this->get($this->profile)->assertOk()->assertDontSeeText('Ash spoon');
    $draft = fn () => \App\Models\Marketplace\Operation::where('kind', 'mm_bring_draft')->sole();
    $this->post($url.'/save', ['revision' => $draft()->result['revision'], 'selected' => [(string) $picked->id]])->assertRedirect();
    $this->post($url.'/confirm', ['revision' => $draft()->result['revision'], 'confirm' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $add('Medium', 2000);
    $this->get($this->profile)->assertOk()->assertSeeText('Ash spoon')->assertSeeText('$31.00')->assertDontSeeText('$19.00')->assertDontSeeText('$20.00');
    $picked->update(['price_cents' => 3300]);
    $this->get($this->profile)->assertOk()->assertSeeText('$33.00');
    $this->post($url.'/preview', ['source' => 'everbranch', 'collection' => $this->collection->id])->assertRedirect()->assertSessionHasNoErrors();
    expect($draft()->result['selected'])->toBe([(string) $picked->id])->and($draft()->result['future'])->toBeFalse();
    $this->post($url.'/discard', ['revision' => $draft()->result['revision'], 'discard' => 1])->assertRedirect();
    $this->post($url.'/preview', ['source' => 'everbranch'])->assertRedirect();
    expect($draft()->result['selected'])->toBe([]);
    $this->post($url.'/save', ['revision' => $draft()->result['revision'], 'selected' => [(string) $picked->id], 'future' => 1])->assertRedirect();
    $this->post($url.'/confirm', ['revision' => $draft()->result['revision'], 'confirm' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $add('Rustic', 2100);
    $this->get($this->profile)->assertOk()->assertSeeText('$21.00')->assertDontSeeText('$19.00');
    $this->post($url.'/preview', ['source' => 'everbranch'])->assertRedirect();
    expect($draft()->result['selected'])->toHaveCount(2)->and($draft()->result['future'])->toBeTrue();
    $this->post($url.'/withdraw', ['withdraw' => 1, 'source' => 'everbranch'])->assertRedirect();
    $this->get($this->profile)->assertOk()->assertDontSeeText('Ash spoon');
    $this->admin->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => false]);
    $this->post($url.'/preview', ['source' => 'everbranch'])->assertForbidden();
});

it('shares the published connected renderer catalog with the source quote and visibility rules', function () {
    $this->tenant->update(['slug' => ConnectedWebsiteService::SLUG]);
    $this->maker->update(['tenant_id' => $this->tenant->id]);
    $settings = ['connected_renderer' => ConnectedWebsiteService::RENDERER];
    $this->site->update(['subdomain' => ConnectedWebsiteService::SLUG, 'settings' => $settings]);
    $this->site->publishedSiteVersion->update(['settings' => $settings]);
    $product = WebsiteProduct::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'handle' => 'barrel-chair', 'title' => 'Oak barrel chair', 'status' => 'active', 'product_type' => 'quote', 'track_inventory' => false]);
    $product->variants()->create(['tenant_id' => $this->tenant->id, 'title' => 'Oak', 'price_cents' => 29000, 'is_available' => true]);
    $product->collections()->attach($this->collection->id, ['tenant_id' => $this->tenant->id]);
    $this->actingAs($this->admin)->post($this->workspace.'/collection', ['collection_id' => $this->collection->id])->assertRedirect();
    $this->get($this->profile)->assertOk()->assertSeeText('Oak barrel chair')->assertSeeText('Request a quote')
        ->assertSee(ConnectedWebsiteService::ORIGIN.'/products/barrel-chair')->assertDontSeeText('$290.00');
    $product->update(['title' => 'Walnut barrel chair']);
    $this->get($this->profile)->assertOk()->assertSeeText('Walnut barrel chair')->assertDontSeeText('Oak barrel chair');
    $this->site->publishedSiteVersion->update(['status' => 'draft']);
    $this->get($this->profile)->assertOk()->assertDontSeeText('Winter work')->assertDontSeeText('Walnut barrel chair');
});

it('limits sharing to the linked workspace and honors withdrawal, publication and maker approval', function () {
    $this->maker->update(['tenant_id' => $this->tenant->id]);
    $this->actingAs($this->admin);
    $other = Tenant::create(['name' => 'Other store', 'slug' => 'other-store']);
    $otherSite = app(ManagedWebsiteService::class)->createSite($other, null);
    $private = WebsiteCollection::create(['tenant_id' => $other->id, 'tenant_site_id' => $otherSite->id,
        'title' => 'Private collection', 'handle' => 'private', 'status' => 'active']);
    $this->get($this->workspace)->assertOk()->assertDontSeeText('Private collection');
    $this->get($this->workspace.'?collection='.$private->id)->assertNotFound();
    $this->post($this->workspace.'/collection', ['collection_id' => $private->id])->assertNotFound();
    $this->post($this->workspace.'/collection', ['collection_id' => $this->collection->id])->assertRedirect();
    $this->maker->update(['status' => 'pending']);
    $this->get($this->profile)->assertNotFound();
    $this->maker->update(['status' => 'approved']);
    $this->get($this->profile)->assertOk()->assertSeeText('Winter work');
    $this->site->update(['public_enabled' => false]);
    $this->get($this->profile)->assertOk()->assertDontSeeText('Winter work');
    $this->site->update(['public_enabled' => true]);
    $this->collection->update(['status' => 'draft']);
    $this->get($this->profile)->assertOk()->assertDontSeeText('Winter work');
    $this->collection->update(['status' => 'active']);
    $this->maker->update(['tenant_id' => $other->id]);
    $this->get($this->profile)->assertOk()->assertDontSeeText('Winter work');
    $this->maker->update(['tenant_id' => $this->tenant->id]);
    $this->admin->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => false]);
    $this->delete($this->workspace.'/collection')->assertNotFound();
    $this->admin->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => true]);
    $this->delete($this->workspace.'/collection')->assertRedirect();
    $this->get($this->profile)->assertOk()->assertDontSeeText('Winter work');
});
