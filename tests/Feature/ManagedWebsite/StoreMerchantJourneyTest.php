<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WebsiteCartItem;
use App\Models\WebsiteCollection;
use App\Models\WebsiteInventoryMovement;
use App\Models\WebsiteProduct;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('two merchants can use identical handles and SKUs without sharing edits, photos, stock, collections or carts', function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    Queue::fake();
    $disk = Storage::fake('merchant-journey-'.Str::random(12));
    Storage::set('local', $disk);

    // Simulate the paid license only. Orders and payment providers stay disabled.
    $purchases = Mockery::mock(SelfServicePurchaseEligibility::class);
    $purchases->shouldReceive('paidForTenant')->andReturn(true);
    $purchases->shouldReceive('hasVerifiedPurchase')->andReturn(true);
    app()->instance(SelfServicePurchaseEligibility::class, $purchases);
    config()->set([
        'managed_website.editor_enabled' => true,
        'managed_website.publishing_enabled' => true,
        'managed_website.public_render_enabled' => true,
        'managed_website.commerce_enabled' => true,
        'managed_website.store_sales_enabled' => false,
        'tenancy.domains.canonical.base_domain' => 'theeverbranch.com',
    ]);

    $counts = fn () => collect([
        'tenants', 'users', 'tenant_sites', 'tenant_site_media', 'website_products', 'website_product_variants',
        'website_collections', 'website_collection_products', 'website_inventory_movements', 'website_carts', 'website_cart_items', 'website_orders', 'website_payments', 'website_inventory_reservations',
    ])->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
    $before = $counts();
    $level = DB::transactionLevel();
    DB::beginTransaction();

    $app = 'https://app.theeverbranch.com';
    $url = fn (Tenant $tenant, string $path) => $app.'/website/'.$path.'?tenant='.$tenant->slug;
    $login = function (User $owner, Tenant $tenant) use ($app, $url) {
        $this->post($app.'/login', ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($owner);
        $this->get($url($tenant, 'products'))->assertOk();
    };
    $logout = function () use ($app) {
        $this->post($app.'/logout')->assertRedirect();
        $this->assertGuest();
    };
    $upload = fn (string $csv) => ['catalog' => UploadedFile::fake()->createWithContent('catalog.csv', $csv)];
    $revision = fn (WebsiteProduct $item) => (int) data_get($item->fresh()->service_details, 'catalog_revision', 0);

    try {
        $websites = app(ManagedWebsiteService::class);
        $clients = [];
        $editorIds = [];
        foreach (['Fern Loom' => 'Stone linen shirt', 'Aspen Atelier' => 'Ocean linen shirt'] as $name => $title) {
            $tenant = Tenant::create(['name' => $name, 'slug' => Str::slug($name)]);
            $owner = User::factory()->tenantAdmin()->create([
                'email' => $tenant->slug.'@example.test', 'is_active' => true, 'email_verified_at' => now(), 'approved_at' => now(),
            ]);
            $owner->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
            foreach (['managed_website', 'customers'] as $key) {
                TenantModuleEntitlement::create([
                    'tenant_id' => $tenant->id, 'module_key' => $key, 'availability_status' => 'available',
                    'enabled_status' => 'enabled', 'billing_status' => 'included', 'price_source' => 'store_offer',
                    'entitlement_source' => 'self_service_purchase',
                ]);
            }
            $editorIds[] = $tenant->id;
            config()->set('managed_website.editor_tenant_ids', $editorIds);
            $site = $websites->createSite($tenant, $owner);
            $websites->applyTheme($site, 'sawyer-naturals', $owner);
            $websites->publish($site->fresh(), $owner);
            $origin = 'https://'.$site->refresh()->subdomain.'.theeverbranch.com';
            TenantAccessProfile::updateOrCreate(['tenant_id' => $tenant->id], [
                'plan_key' => 'base', 'operating_mode' => 'direct',
                'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store'],
            ]);

            $login($owner, $tenant);
            $this->post($url($tenant, 'products'), [
                'catalog_form' => 1, 'title' => $title, 'handle' => 'linen-shirt', 'status' => 'active',
                'tags' => 'Spring, Linen', 'track_inventory' => 1, 'product_type' => 'physical',
                'images' => [UploadedFile::fake()->image('front.png', 32, 32), UploadedFile::fake()->image('back.png', 40, 40)],
                'variants_json' => json_encode([
                    ['title' => 'Blue / Small', 'sku' => 'LIN-S', 'price' => '29.50', 'inventory_quantity' => 4, 'is_available' => true, 'shipping_weight_ounces' => 8],
                    ['title' => 'Blue / Large', 'sku' => 'LIN-L', 'price' => '39.50', 'inventory_quantity' => 2, 'is_available' => true, 'shipping_weight_ounces' => 12],
                ], JSON_THROW_ON_ERROR),
            ])->assertRedirect()->assertSessionHasNoErrors();
            $product = WebsiteProduct::query()->forTenant($tenant)->where('handle', 'linen-shirt')->sole();
            expect($product->media)->toHaveCount(2)
                ->and($product->variants->pluck('price_cents')->all())->toBe([2950, 3950]);
            $this->postJson($url($tenant, 'collections'), [
                'title' => 'Spring', 'membership' => 'tags', 'match' => 'Spring', 'status' => 'active',
            ])->assertRedirect();
            expect(WebsiteCollection::query()->forTenant($tenant)->where('handle', 'spring')->sole()->products->sole()->id)->toBe($product->id);
            $clients[] = [$tenant, $owner, $origin, $product];
            $logout();
        }

        [[$first, $owner, $shop, $shirt], [$second, , $otherShop, $foreign]] = $clients;
        expect($disk->allFiles())->toHaveCount(4);
        $login($owner, $first);
        $this->get($url($first, 'products').'&q=linen')->assertOk()->assertSeeText($shirt->title)->assertDontSeeText($foreign->title);
        $this->get($url($first, "products/{$foreign->id}/edit"))->assertNotFound();
        $this->postJson($url($first, 'collections'), [
            'title' => 'Forged', 'product_ids' => [$shirt->id, $foreign->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('product_ids.1');
        $this->postJson($url($first, 'products/bulk'), [
            'change' => 'price', 'new_price' => '1.25', 'ids' => [$shirt->id, $foreign->id],
            'revision' => [$shirt->id => $revision($shirt), $foreign->id => $revision($foreign)],
        ])->assertNotFound();

        $csv = $this->get($url($first, 'products/export'))->assertOk()->streamedContent();
        expect($csv)->toContain('LIN-S', 'LIN-L', $shirt->title)->not->toContain($foreign->title);
        $small = $shirt->variants->first();
        $large = $shirt->variants->last();
        $badId = $foreign->variants->last()->id;
        $badCsv = "handle,title,retail_price,variant_id\nlinen-shirt,Overwritten,1.00,{$small->id}\nlinen-shirt,Other,2.00,{$badId}\n";
        $this->postJson($url($first, 'products/import'), $upload($badCsv))->assertUnprocessable()->assertJsonValidationErrors('catalog');
        expect($shirt->fresh()->title)->toBe($shirt->title)->and($small->fresh()->price_cents)->toBe(2950);

        $this->postJson($url($first, 'products/import'), $upload($csv))->assertRedirect();
        $roundTrip = $shirt->fresh();
        expect($roundTrip->media)->toBe($shirt->media)
            ->and($roundTrip->variants->pluck('id')->all())->toBe([$small->id, $large->id])
            ->and($roundTrip->variants->pluck('inventory_quantity')->all())->toBe([4, 2])
            ->and($roundTrip->variants->pluck('shipping_weight_ounces')->all())->toBe([8, 12]);
        $mixed = "handle,title,retail_price,status,variant_id,inventory_quantity,track_inventory\nlinen-shirt,Stone linen shirt,31.50,active,{$small->id},7,1\ncanvas-bag,Canvas bag,20.00,active,,10,1\n";
        $this->postJson($url($first, 'products/import/preview'), $upload($mixed))
            ->assertOk()->assertJson(['created' => 1, 'updated' => 1, 'active' => 2]);
        expect($small->fresh()->price_cents)->toBe(2950)->and($small->fresh()->inventory_quantity)->toBe(4)
            ->and(WebsiteProduct::query()->forTenant($first)->where('handle', 'canvas-bag')->exists())->toBeFalse();
        $this->postJson($url($first, 'products/import'), $upload($mixed))->assertRedirect();
        $bag = WebsiteProduct::query()->forTenant($first)->where('handle', 'canvas-bag')->sole();
        expect($small->fresh()->inventory_quantity)->toBe(7)
            ->and($small->fresh()->price_cents)->toBe(3150)->and($large->fresh()->price_cents)->toBe(3950);
        $this->postJson($url($first, 'collections'), [
            'title' => 'Featured', 'status' => 'active', 'product_ids' => [$bag->id, $shirt->id],
        ])->assertRedirect();
        $price = [
            'change' => 'price', 'new_price' => '34.00', 'ids' => [$shirt->id, $bag->id],
            'revision' => [$shirt->id => $revision($shirt), $bag->id => $revision($bag)],
        ];
        $this->postJson($url($first, 'products/bulk'), $price)->assertRedirect();
        $this->postJson($url($first, 'products/bulk'), ['new_price' => '1.00'] + $price)->assertConflict();
        expect($shirt->fresh()->variants->pluck('price_cents')->all())->toBe([3400, 3400])
            ->and($bag->fresh()->variants->sole()->price_cents)->toBe(3400)
            ->and($foreign->fresh()->variants->pluck('price_cents')->all())->toBe([2950, 3950]);
        $logout();

        $this->get($shop.'/shop?collection=featured')->assertOk()->assertSeeTextInOrder(['Canvas bag', $shirt->title]);
        $this->get($shop.'/shop?collection=spring')->assertOk()->assertSeeText($shirt->title)->assertDontSeeText('Canvas bag');
        $this->get($shop.$shirt->media[0])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($shop.$foreign->media[0])->assertNotFound();
        $this->get($otherShop.'/products/linen-shirt')->assertOk()->assertSeeText($foreign->title)->assertDontSeeText($shirt->title);
        $this->get($shop.'/products/linen-shirt?variant='.$badId)->assertNotFound();
        $this->get($shop.'/products/linen-shirt?variant='.$large->id)->assertOk()
            ->assertViewHas('selectedVariant', fn ($selected) => $selected['id'] === $large->id && $selected['price'] === '$34.00' && $selected['maximum'] === 2);
        $this->post($shop.'/cart/items/'.$badId, ['quantity' => 1])->assertNotFound();
        $cartUrl = $shop.'/cart/items/'.$large->id;
        $this->post($cartUrl, ['product_id' => $bag->id, 'quantity' => 1])->assertNotFound();
        $this->post($cartUrl, ['product_id' => $shirt->id, 'quantity' => 2])->assertRedirect();
        $this->postJson($cartUrl, ['quantity' => 1])->assertUnprocessable();
        $cart = $this->get($shop.'/cart')->assertOk()->assertViewHas('checkoutReady', false)->assertSeeText($shirt->title)->viewData('cart');
        try {
            app(WebsiteCommerceService::class)->beginCheckout($cart, [
                'name' => 'Taylor', 'email' => 'buyer@example.test', 'fulfillment_method' => 'pickup',
            ], $shop.'/success', $shop.'/cancel');
            $this->fail('A paused store started checkout.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(423);
        }
        $this->get($otherShop.'/cart')->assertOk()->assertDontSeeText($shirt->title);
        expect(WebsiteCartItem::query()->forTenant($first)->sole()->quantity)->toBe(2)
            ->and(WebsiteCartItem::query()->forTenant($second)->count())->toBe(0)
            ->and($large->fresh()->inventory_quantity)->toBe(2);
        $this->assertDatabaseCount('website_orders', $before['website_orders']);
        $this->assertDatabaseCount('website_payments', $before['website_payments']);
        $this->assertDatabaseCount('website_inventory_reservations', $before['website_inventory_reservations']);

        $login($owner, $first);
        $this->get($url($first, "products/{$shirt->id}/edit"))->assertOk()->assertSee('34.00')->assertSee('LIN-S')->assertSee('LIN-L');
        $this->postJson($url($first, 'products/bulk'), [
            'change' => 'archived', 'ids' => [$shirt->id], 'revision' => [$shirt->id => $revision($shirt)],
        ])->assertRedirect();
        $logout();
        $this->get($shop.'/products/linen-shirt')->assertNotFound();
        $this->get($shop.$shirt->media[0])->assertNotFound();
        $this->get($otherShop.'/products/linen-shirt')->assertOk()->assertSeeText($foreign->title);

        $movements = fn ($variant) => WebsiteInventoryMovement::query()->forTenant($first)
            ->where('website_product_variant_id', $variant->id)->orderBy('id')->pluck('quantity_delta')->all();
        expect($movements($small))->toBe([4, 3])
            ->and($movements($bag->fresh()->variants->sole()))->toBe([10])
            ->and($movements($large))->toBe([2]);

        Http::assertNothingSent();
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    } finally {
        DB::rollBack($level);
        $disk->deleteDirectory('tenant-site-media');
    }

    expect($counts())->toBe($before)->and($disk->allFiles())->toBe([]);
});
