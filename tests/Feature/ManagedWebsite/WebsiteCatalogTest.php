<?php

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSiteMedia;
use App\Models\User;
use App\Models\WebsiteCollection;
use App\Models\WebsiteInventoryMovement;
use App\Models\WebsiteInventoryReservation;
use App\Models\WebsiteOrder;
use App\Models\WebsiteProduct;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCatalogService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    $this->tenant = Tenant::query()->create(['name' => 'Catalog shop', 'slug' => 'catalog-shop']);
    $this->actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->actor->tenants()->attach($this->tenant->id, ['role' => 'admin', 'membership_active' => true]);
    TenantModuleEntitlement::query()->create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    config()->set('managed_website.editor_enabled', true);
    config()->set('managed_website.publishing_enabled', true);
    config()->set('managed_website.public_render_enabled', true);
    config()->set('managed_website.editor_tenant_ids', [$this->tenant->id]);
    $this->site = app(ManagedWebsiteService::class)->createSite($this->tenant, $this->actor);
    $this->actingAs($this->actor)->withSession(['active_tenant_id' => $this->tenant->id]);
    $this->get(route('managed-website.products.index', ['tenant' => $this->tenant->slug]))->assertOk();
    $this->catalog = app(WebsiteCatalogService::class);
    $this->data = ['catalog_form' => 1, 'title' => 'Oak chair', 'handle' => 'oak-chair', 'description' => 'Solid oak', 'status' => 'active', 'product_type' => 'physical', 'track_inventory' => true, 'media' => ['https://example.test/chair.jpg'], 'retained_media' => ['https://example.test/chair.jpg'], 'collection_ids' => [], 'variants' => [['title' => 'Natural', 'sku' => 'OAK-N', 'price' => '123.45', 'inventory_quantity' => 5, 'is_available' => true]], 'details' => "Handmade\nOak", 'image_alt' => 'Oak chair photo'];
});

test('all eligible tenants get separate lists and a product editor with photographs', function () {
    $product = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    foreach (['products', 'collections', 'customers', 'orders'] as $entity) {
        $this->get(route('managed-website.'.$entity.'.index'))->assertOk()->assertSeeText(ucfirst($entity))->assertDontSeeText('Edit your live design.');
    }
    $this->get(route('managed-website.products.index'))->assertSee('https://example.test/chair.jpg')->assertSee(route('managed-website.products.edit', $product), false);
    $this->get(route('managed-website.products.edit', $product))->assertOk()->assertSeeText('Pricing & variants', false)->assertSeeText('Media')->assertSeeText('Save product');
    $this->get(route('managed-website.products.create'))->assertOk();
    $this->get(route('managed-website.collections.create'))->assertOk();
});

test('catalog editors expose full public addresses by title and focus rejected endings', function () {
    $tenant = ['tenant' => $this->tenant->slug];
    $product = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    $this->post(route('managed-website.collections.store', $tenant), ['title' => 'Furniture'])->assertSessionHasNoErrors()->assertRedirect();
    $collection = WebsiteCollection::forTenant($this->tenant)->where('handle', 'furniture')->sole();
    foreach ([
        ['products', $product, '/products/oak-chair'],
        ['collections', $collection, '/shop?collection=furniture'],
    ] as [$kind, $record, $path]) {
        $edit = route('managed-website.'.$kind.'.edit', [$record] + $tenant);
        $this->get($edit)->assertOk()->assertSeeInOrder(['name="title"', 'id="address" name="handle"', 'https://catalog-shop.theeverbranch.com'.$path, 'name="description"'], false);
        $create = route('managed-website.'.$kind.'.create', $tenant);
        $this->from($create)->post(route('managed-website.'.$kind.'.store', $tenant), ['title' => 'Different name', 'handle' => $record->handle])
            ->assertRedirect($create)->assertSessionHasErrors('handle');
        $this->get($create)->assertOk()->assertSee('name="handle" value="'.$record->handle.'"', false)
            ->assertSee('aria-invalid="true" autofocus', false)->assertSeeText('That address is taken. Try a different ending.');
    }
});

test('inventory counts and history use the latest locked quantity and reject replay, stale forms and foreign IDs', function () {
    $item = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    $variant = $item->variants->sole();
    $url = route('managed-website.products.inventory');
    $this->get(route('managed-website.products.index'))->assertSee($url, false);
    $this->get($url.'?q=OAK-N&stock=low')->assertOk()->assertSeeText('Oak chair')->assertSeeText('On hand')->assertSeeText('Catalog Adjustment');
    $this->get($url.'?stock=out')->assertOk()->assertDontSeeText('Oak chair');
    $input = ['product_id' => $item->id, 'variant_id' => $variant->id, 'revision' => 1, 'on_hand' => 5,
        'reason' => 'stock_received', 'quantity' => 10];
    $this->postJson($url, $input)->assertRedirect();
    expect($variant->fresh()->inventory_quantity)->toBe(15)
        ->and($item->fresh()->service_details['catalog_revision'])->toBe(2);
    $this->postJson($url, $input)->assertUnprocessable()->assertJsonValidationErrors('quantity');
    $this->get($url.'?stock=low')->assertDontSeeText('Oak chair');
    $this->get($url)->assertSeeText('Stock Received')->assertSeeText('+10');

    $input = [...$input, 'revision' => 2, 'on_hand' => 15, 'reason' => 'damaged', 'quantity' => 2];
    $other = Tenant::create(['name' => 'Fictional kiln', 'slug' => 'fictional-kiln']);
    $foreignSite = $this->site->replicate();
    $foreignSite->forceFill(['tenant_id' => $other->id, 'subdomain' => $other->slug])->save();
    $foreign = WebsiteProduct::create(['tenant_id' => $other->id, 'tenant_site_id' => $foreignSite->id,
        'title' => 'Private kiln shelf', 'handle' => 'shelf', 'product_type' => 'physical', 'status' => 'active', 'track_inventory' => true]);
    $otherOption = $foreign->variants()->create(['title' => 'Natural', 'tenant_id' => $other->id, 'inventory_quantity' => 15, 'price_cents' => 700]);
    $this->get($url)->assertDontSeeText('Private kiln shelf');
    $this->postJson($url, ['variant_id' => $otherOption->id] + $input)->assertNotFound();
    $this->postJson($url, ['variant_id' => $otherOption->id, 'product_id' => $foreign->id] + $input)->assertNotFound();
    expect($otherOption->fresh()->inventory_quantity)->toBe(15);
    config()->set('managed_website.publishing_enabled', false);
    $this->postJson($url, $input)->assertStatus(423);
    config()->set('managed_website.publishing_enabled', true);
    $this->postJson($url, $input)->assertRedirect();
    $this->postJson($url, [...$input, 'revision' => 3, 'on_hand' => 13, 'reason' => 'stock_count', 'quantity' => 0])->assertRedirect();
    expect($variant->fresh()->inventory_quantity)->toBe(0)
        ->and(WebsiteInventoryMovement::query()->orderBy('id')->pluck('quantity_delta')->all())->toBe([5, 10, -2, -13]);
    $this->get($url.'?stock=out')->assertSeeText('Oak chair');
});

test('catalog, CSV and inventory adjustments preserve active holds and sales that changed stock outside the editor', function () {
    config()->set('managed_website.commerce_enabled', true);
    $product = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    $variant = $product->variants->sole();
    $csv = $this->get(route('managed-website.products.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('original_quantity');
    $order = WebsiteOrder::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'number' => 'HOLD-DEMO', 'lookup_token' => 'hold-testing']);
    $hold = WebsiteInventoryReservation::create(['tenant_id' => $this->tenant->id, 'website_product_variant_id' => $variant->id,
        'website_order_id' => $order->id, 'quantity' => 4, 'status' => 'active', 'expires_at' => now()->addMinutes(15)]);
    $url = route('managed-website.products.inventory');
    $this->get($url.'?stock=reserved')->assertOk()->assertSeeText('Oak chair');
    $adjustment = ['product_id' => $product->id, 'variant_id' => $variant->id,
        'revision' => 1, 'on_hand' => 5, 'reason' => 'stock_count', 'quantity' => 3];
    $this->postJson($url, $adjustment)->assertUnprocessable()->assertJsonValidationErrors('quantity');
    $edit = route('managed-website.products.update', $product);
    $data = $this->data;
    $data['variants'][0] += ['id' => $variant->id, 'original_quantity' => 5];
    $this->putJson($edit, ['track_inventory' => false] + $data)->assertUnprocessable()->assertJsonValidationErrors('variants');
    $blocked = "handle,title,retail_price,inventory_quantity\noak-chair,Oak chair,10,3\n";
    $file = fn ($body) => ['catalog' => UploadedFile::fake()->createWithContent('stock.csv', $body)];
    $this->postJson(route('managed-website.products.import.preview'), $file($blocked))->assertUnprocessable()->assertJsonValidationErrors('catalog');
    $this->postJson(route('managed-website.products.import'), $file($blocked))->assertUnprocessable()->assertJsonValidationErrors('catalog');
    expect($variant->fresh()->inventory_quantity)->toBe(5);
    $hold->update(['status' => 'confirmed']);
    $variant->decrement('inventory_quantity', 4);
    $this->putJson($edit, $data)->assertUnprocessable()->assertJsonValidationErrors('variants');
    $this->postJson($url, $adjustment)->assertUnprocessable()->assertJsonValidationErrors('quantity');
    $this->postJson(route('managed-website.products.import'), $file($csv))->assertUnprocessable()->assertJsonValidationErrors('catalog');
    expect($variant->fresh()->inventory_quantity)->toBe(1)->and($variant->fresh()->sku)->toBe('OAK-N')
        ->and(WebsiteInventoryMovement::count())->toBe(1);
});

test('CSV never guesses the first option and reports duplicate SKUs before writing', function () {
    config()->set('managed_website.commerce_enabled', true);
    $data = $this->data;
    $data['variants'][] = ['title' => 'Dark', 'sku' => 'OAK-D', 'price' => '19.00', 'inventory_quantity' => 3, 'is_available' => true];
    $item = $this->catalog->saveProduct($this->site, null, $data, $this->actor);
    $file = fn ($body) => ['catalog' => UploadedFile::fake()->createWithContent('stock.csv', $body)];
    foreach (["handle,title,retail_price\noak-chair,Oak chair,4.50\n",
        "handle,title,retail_price,variant_title,sku\nseat,Seat,5.00,S,ELM\nseat,Seat,7.00,L,ELM\n"] as $invalid) {
        foreach (['import.preview', 'import'] as $endpoint) {
            $this->postJson(route('managed-website.products.'.$endpoint), $file($invalid))->assertUnprocessable()->assertJsonValidationErrors('catalog');
        }
    }
    $this->postJson(route('managed-website.products.import'), $file("handle,title,retail_price,sku\noak-chair,Oak chair,6.50,OAK-D\n"))->assertRedirect();
    expect(WebsiteProduct::query()->count())->toBe(1)
        ->and($item->fresh()->variants->pluck('price_cents')->all())->toBe([12345, 650]);
});

test('duplicate creates a new draft without copying SKU or stock and bulk updates check revisions', function (): void {
    $product = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    $this->post(route('managed-website.products.duplicate', $product))->assertRedirect()->assertSessionHasNoErrors();
    $copy = WebsiteProduct::query()->whereKeyNot($product->id)->sole();
    expect($copy->status)->toBe('draft')->and($copy->variants->sole()->sku)->toBeNull()
        ->and($copy->variants->sole()->inventory_quantity)->toBe(0)->and($copy->media)->toBe($product->media);
    $payload = ['ids' => [$product->id, $copy->id], 'revision' => [$product->id => 1, $copy->id => 0], 'change' => 'price', 'new_price' => '47.50'];
    $this->postJson(route('managed-website.products.bulk'), $payload)->assertStatus(409);
    expect($product->fresh()->variants->sole()->price_cents)->toBe(12345);
    $payload['revision'][$copy->id] = 1;
    $this->postJson(route('managed-website.products.bulk'), $payload)->assertRedirect();
    expect($product->fresh()->variants->sole()->price_cents)->toBe(4750)->and($copy->fresh()->variants->sole()->price_cents)->toBe(4750);
    $payload['revision'] = [$product->id => 2, $copy->id => 2];
    $payload['change'] = 'archived';
    $this->postJson(route('managed-website.products.bulk'), $payload)->assertRedirect();
    expect($copy->fresh()->status)->toBe('archived')->and($product->fresh()->variants->sole()->is_available)->toBeFalse();
    $payload['revision'] = [$product->id => 3, $copy->id => 3];
    $payload['change'] = 'draft';
    $this->postJson(route('managed-website.products.bulk'), $payload)->assertRedirect();
    expect($product->fresh()->status)->toBe('draft')->and($product->fresh()->variants->sole()->is_available)->toBeFalse();
});

test('automatic collections follow saved tags and reserve previous product and collection addresses', function (): void {
    $this->postJson(route('managed-website.collections.store'), [
        'title' => 'Seating', 'membership' => 'tags', 'match' => 'seats',
    ])->assertRedirect();
    $group = WebsiteCollection::query()->sole();
    $data = $this->data + ['tags' => 'Home, Seats'];
    $product = $this->catalog->saveProduct($this->site, null, $data, $this->actor);
    expect($group->fresh()->products->sole()->id)->toBe($product->id);
    $data['variants'][0]['id'] = $product->variants->sole()->id;
    $data['tags'] = 'Home';
    $data['handle'] = 'wood-chair';
    $data['revision'] = 1;
    $this->putJson(route('managed-website.products.update', $product), $data)->assertRedirect();
    expect($group->fresh()->products)->toBeEmpty()->and($product->fresh()->service_details['handle_history'])->toBe(['oak-chair']);
    $this->postJson(route('managed-website.products.store'), ['title' => 'Oak chair'])->assertUnprocessable()->assertJsonValidationErrors('handle');
    $this->putJson(route('managed-website.collections.update', $group), [
        'title' => 'Chairs', 'handle' => 'chairs', 'revision' => $group->fresh()->seo['catalog_revision'],
    ])->assertRedirect();
    expect($group->fresh()->seo['handle_history'])->toBe(['seating']);
    $this->postJson(route('managed-website.collections.store'), ['title' => 'Seating'])->assertUnprocessable()->assertJsonValidationErrors('handle');
});

test('manual collection order and all options survive a compact form POST', function (): void {
    $options = collect(range(1, 100))->map(fn ($i) => ['title' => 'Option '.$i, 'sku' => '', 'price' => '5.95',
        'compare_at_price' => '', 'is_available' => '1', 'shipping_weight' => '', 'shipping_length_inches' => '', 'shipping_separately' => false]);
    $this->postJson(route('managed-website.products.store'), ['catalog_form' => 1, 'title' => 'Coffee cups', 'variants_json' => $options->toJson()])->assertRedirect();
    $first = WebsiteProduct::query()->sole();
    expect($first->variants->count())->toBe(100)->and($first->variants->last()->price_cents)->toBe(595);
    $second = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    $this->postJson(route('managed-website.collections.store'), ['title' => 'Display', 'product_ids' => [$second->id, $first->id]])->assertRedirect();
    $this->get(route('managed-website.preview.shop', ['collection' => 'display']))->assertOk()->assertSeeTextInOrder(['Oak chair', 'Coffee cups']);
});

test('CSV preview never applies updates and a partial import preserves stock and catalog photos', function (): void {
    config()->set('managed_website.commerce_enabled', true);
    Storage::fake('local');
    $this->post(route('managed-website.products.store'), [
        ...$this->data, 'retained_media' => [], 'images' => [UploadedFile::fake()->image('chair.png', 16, 16)],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $product = WebsiteProduct::query()->sole();
    $csv = "handle,title,retail_price\noak-chair,Oak chair,10.25\nnew-chair,New chair,2.50\n";
    $this->postJson(route('managed-website.products.import.preview'), ['catalog' => UploadedFile::fake()->createWithContent('catalog.csv', $csv)])
        ->assertOk()->assertJson(['created' => 1, 'updated' => 1, 'active' => 1]);
    expect(WebsiteProduct::query()->count())->toBe(1)->and($product->fresh()->variants->sole()->price_cents)->toBe(12345);
    $this->postJson(route('managed-website.products.import'), ['catalog' => UploadedFile::fake()->createWithContent('catalog.csv', $csv)])->assertRedirect();
    $saved = $product->fresh();
    expect($saved->status)->toBe('active')->and($saved->media)->toBe($product->media)->and($saved->variants->sole()->price_cents)->toBe(1025)
        ->and($saved->track_inventory)->toBeTrue()->and($saved->variants->sole()->inventory_quantity)->toBe(5);
});

test('public shop and product keep the published design while a different private design is saved', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $websites = app(ManagedWebsiteService::class);
    $product = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    $websites->applyTheme($this->site, 'sawyer-naturals', $this->actor);
    $websites->publish($this->site->fresh(), $this->actor);
    $published = $this->site->fresh()->published_site_version_id;
    auth()->forgetGuards();
    $this->flushSession();
    $shop = 'https://'.$this->tenant->slug.'.theeverbranch.com/shop';
    $item = 'https://'.$this->tenant->slug.'.theeverbranch.com/products/'.$product->handle;
    $this->get($shop)->assertOk()->assertSee('class="sn-logo"', false)->assertSee('Oak chair');
    $this->get($item)->assertOk()->assertSee('class="sn-logo"', false);
    $websites->applyTheme($this->site->fresh(), 'collins-electric', $this->actor);
    expect(data_get($this->site->fresh()->settings, 'theme_key'))->toBe('collins-electric')
        ->and($this->site->fresh()->published_site_version_id)->toBe($published);
    $this->get($shop)->assertOk()->assertSee('class="sn-logo"', false)->assertSee('Oak chair');
    $this->get($item)->assertOk()->assertSee('class="sn-logo"', false);
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

test('product saves preserve variant identities and update collection membership and inventory', function () {
    $collection = WebsiteCollection::query()->create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id, 'title' => 'Seating', 'handle' => 'seating', 'status' => 'active']);
    $this->postJson(route('managed-website.products.store'), $this->data)->assertRedirect();
    $product = WebsiteProduct::query()->where('handle', 'oak-chair')->firstOrFail();
    $id = $product->variants->first()->id;
    $data = $this->data;
    $data['revision'] = 1;
    $data['variants'][0]['id'] = $id;
    $data['variants'][0]['price'] = '246.78';
    $data['variants'][] = ['title' => 'Dark', 'sku' => 'OAK-D', 'price' => '250.00', 'inventory_quantity' => 0, 'is_available' => true];
    $data['collection_ids'] = [$collection->id];
    $this->putJson(route('managed-website.products.update', $product), $data)->assertRedirect();
    expect($product->fresh()->variants->first()->id)->toBe($id)->and($product->fresh()->variants->first()->price_cents)->toBe(24678);
    $public = $this->catalog->publicCatalog($this->site)[0];
    expect($public['collections'])->toBe(['seating'])->and($public['variants'][1]['available'])->toBeFalse()->and($public['details'])->toBe(['Handmade', 'Oak']);
    $this->putJson(route('managed-website.products.update', $product), $data)->assertStatus(409);
    $data['revision'] = 2;
    $this->putJson(route('managed-website.products.update', $product), $data)->assertUnprocessable(); // Cannot silently drop the second stable variant.
    $this->delete(route('managed-website.products.destroy', $product))->assertRedirect();
    expect($this->catalog->publicCatalog($this->site))->toBe([])->and($product->fresh()->variants)->toHaveCount(2);
});

test('foreign products variants and collection memberships are rejected', function () {
    $other = Tenant::query()->create(['name' => 'Other', 'slug' => 'foreign-catalog']);
    $foreign = WebsiteProduct::query()->create(['tenant_id' => $other->id, 'tenant_site_id' => $this->site->id, 'title' => 'Foreign', 'handle' => 'foreign', 'status' => 'active', 'product_type' => 'physical']);
    $variant = $foreign->variants()->create(['tenant_id' => $other->id, 'title' => 'Default', 'price_cents' => 100]);
    $collection = WebsiteCollection::query()->create(['tenant_id' => $other->id, 'tenant_site_id' => $this->site->id, 'title' => 'Private collection', 'handle' => 'private', 'status' => 'active']);
    $this->get(route('managed-website.products.edit', $foreign))->assertNotFound();
    $this->get(route('managed-website.collections.edit', $collection))->assertNotFound();
    $data = $this->data;
    $data['collection_ids'] = [$collection->id];
    $this->postJson(route('managed-website.products.store'), $data)->assertUnprocessable();
    $data['collection_ids'] = [];
    $data['variants'][0]['id'] = $variant->id;
    $this->postJson(route('managed-website.products.store'), $data)->assertUnprocessable();
    $this->get(route('managed-website.products.index'))->assertDontSeeText('Foreign');
});

test('large collection picker pages by scoped SKU and title, preserves off-page selections and previews exact automatic matches', function () {
    $attributes = ['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id, 'product_type' => 'physical'];
    $items = collect(range(1, 62))->map(fn ($i) => WebsiteProduct::create($attributes + [
        'title' => sprintf('Linen %03d', $i), 'handle' => 'linen-'.$i, 'status' => $i === 62 ? 'archived' : 'draft',
        'service_details' => ['tags' => $i === 61 ? 'winter, orangeade' : 'winter, Orange'],
    ]));
    $items[58]->variants()->create(['tenant_id' => $this->tenant->id, 'title' => 'Yellow', 'price_cents' => 325, 'sku' => 'SKU%_59']);
    $other = Tenant::create(['name' => 'Other catalog', 'slug' => 'other-catalog']);
    WebsiteProduct::create(['tenant_id' => $other->id, 'title' => 'Linen foreign', 'handle' => 'other', 'status' => 'active'] + $attributes);
    $scope = ['tenant' => $this->tenant->id];
    $picker = fn ($query) => $this->getJson(route('managed-website.collections.create', $query + $scope + ['picker' => 1]));
    $this->get(route('managed-website.collections.create', $scope))->assertOk()->assertSee('Linen 025')->assertDontSee('Linen 026')->assertDontSee('SKU%_59');
    $picker([])->assertOk()->assertJsonPath('tenant', $this->tenant->id)->assertJsonPath('pages', 3)
        ->assertJsonPath('total', 62)->assertJsonCount(25, 'items')->assertJsonMissingPath('items.0.service_details');
    $picker(['page' => 3, 'term' => 'Linen'])->assertOk()->assertJsonCount(12, 'items')->assertJsonPath('items.0.title', 'Linen 051');
    $picker(['term' => '%_'])->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $items[58]->id);
    $picker(['membership' => 'tags', 'term' => 'orange', 'page' => 3])->assertOk()->assertJsonPath('total', 60)->assertJsonCount(10, 'items');
    $picker(['membership' => 'invalid'])->assertUnprocessable();
    $picker(['page' => 0])->assertUnprocessable();
    $chosen = [$items[58]->id, $items[1]->id, $items[42]->id];
    $this->post(route('managed-website.collections.store', $scope), ['title' => 'Seasonal', 'product_ids' => $chosen])
        ->assertRedirect()->assertSessionHasNoErrors();
    $group = WebsiteCollection::forTenant($this->tenant)->where('handle', 'seasonal')->sole();
    expect($group->products()->pluck('website_products.id')->all())->toBe($chosen);
    $edit = route('managed-website.collections.edit', [$group] + $scope);
    $this->get($edit)->assertOk()->assertSeeTextInOrder(['Linen 059', 'Linen 002', 'Linen 043'])->assertDontSee('Linen 026');
    $this->from($edit)->put(route('managed-website.collections.update', [$group] + $scope), [
        'title' => 'Seasonal', 'handle' => 'not valid', 'manual_selection' => '1', 'revision' => 1,
    ])->assertSessionHasErrors('handle');
    $this->get($edit)->assertOk()->assertDontSee('Linen 059');
    expect($group->products()->pluck('website_products.id')->all())->toBe($chosen);
});

test('collection editing manages membership and rejects stale updates', function () {
    $product = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    $data = ['title' => 'Seating', 'handle' => 'seating', 'status' => 'active', 'product_ids' => [$product->id]];
    $this->postJson(route('managed-website.collections.store'), $data)->assertRedirect();
    $collection = WebsiteCollection::query()->firstOrFail();
    $this->get(route('managed-website.collections.edit', $collection))->assertOk()->assertSeeText('Oak chair');
    $data['revision'] = 1;
    $data['product_ids'] = [];
    $this->putJson(route('managed-website.collections.update', $collection), $data)->assertRedirect();
    expect($collection->fresh()->products)->toHaveCount(0);
    $this->putJson(route('managed-website.collections.update', $collection), $data)->assertStatus(409);
});

test('image uploads roll back on invalid products and draft photos remain private', function () {
    Storage::fake('local');
    $data = $this->data;
    $data['images'] = [UploadedFile::fake()->image('chair.jpg')];
    $data['title'] = '';
    $this->postJson('https://app.theeverbranch.com'.route('managed-website.products.store', [], false), $data)->assertUnprocessable();
    expect(TenantSiteMedia::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
    $data['title'] = 'Draft chair';
    $data['status'] = 'draft';
    $this->postJson('https://app.theeverbranch.com'.route('managed-website.products.store', [], false), $data)->assertRedirect();
    $media = TenantSiteMedia::query()->firstOrFail();
    $this->get('https://app.theeverbranch.com/website-catalog-media/'.$media->id)->assertOk();
    auth()->forgetGuards();
    $this->get(route('managed-website.catalog.media', $media))->assertNotFound();
    $this->site->update(['public_enabled' => true, 'status' => 'published']);
    WebsiteProduct::query()->where('handle', 'oak-chair')->update(['status' => 'active']);
    $this->get('https://catalog-shop.theeverbranch.com/website-catalog-media/'.$media->id)->assertOk();
    config()->set('managed_website.public_render_enabled', false);
    $this->get(route('managed-website.catalog.media', $media))->assertNotFound();
});

test('catalog gates freeze active edits and customer editing does not require checkout', function () {
    $product = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    config()->set('managed_website.publishing_enabled', false);
    $data = $this->data;
    $data['variants'][0]['id'] = $product->variants->first()->id;
    $this->putJson(route('managed-website.products.update', $product), $data)->assertStatus(423);
    config()->set('managed_website.commerce_enabled', false);
    $this->get(route('managed-website.customers.create'))->assertOk();
    $this->postJson(route('managed-website.customers.store'), ['first_name' => 'Avery', 'email' => 'avery@example.test'])->assertRedirect();
    $customer = \App\Models\WebsiteCustomer::query()->firstOrFail();
    $this->get(route('managed-website.customers.show', $customer))->assertOk()->assertSeeText('Avery');
    $this->putJson(route('managed-website.customers.update', $customer), ['first_name' => 'Avery updated'])->assertRedirect();
    config()->set('managed_website.editor_enabled', false);
    $this->get(route('managed-website.products.edit', $product))->assertStatus(423);
    $this->putJson(route('managed-website.customers.update', $customer), ['first_name' => 'Blocked'])->assertStatus(423);
});

test('orders remain browsable with commerce disabled and unavailable actions are hidden', function () {
    $product = $this->catalog->saveProduct($this->site, null, $this->data, $this->actor);
    $order = app(\App\Services\ManagedWebsite\WebsiteCommerceService::class)->createDraftOrder($this->site, ['customer_name' => 'Local test', 'website_product_variant_id' => $product->variants->first()->id, 'quantity' => 1, 'fulfillment_method' => 'pickup'], $this->actor);
    config()->set('managed_website.commerce_enabled', false);
    $this->get(route('managed-website.orders.index'))->assertOk()->assertSeeText($order->number)->assertDontSeeText('Create draft order');
    $this->get(route('managed-website.orders.show', $order))->assertOk()->assertSeeText('Oak chair')->assertDontSeeText('Staff actions');
    $this->postJson(route('managed-website.orders.drafts.store'), [])->assertStatus(423);
});
