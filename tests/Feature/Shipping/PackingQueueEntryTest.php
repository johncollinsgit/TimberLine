<?php

use App\Livewire\Shipping\Orders;
use App\Models\Order;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Models\User;
use Livewire\Livewire;

it('opens the tenant packing desk from the searchable shipping list and table', function () {
    $this->withoutVite();
    $tenant = Tenant::create(['name' => 'Packing studio', 'slug' => 'packing-queue']);
    $actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'approved_at' => now(), 'email_verified_at' => now()]);
    $actor->tenants()->attach($tenant->id, ['role' => 'manager', 'membership_active' => true]);
    $this->actingAs($actor)->withSession(['tenant_id' => $tenant->id]);
    ShopifyStore::create(['tenant_id' => $tenant->id, 'store_key' => 'retail', 'shop_domain' => 'packing-queue.myshopify.com', 'access_token' => 'unused-fixture', 'installed_at' => now()]);
    $record = Order::factory()->create(['tenant_id' => $tenant->id, 'order_number' => 'TEST-427', 'source' => 'shopify_retail', 'shopify_order_id' => '94017']);
    $manual = Order::factory()->create(['tenant_id' => $tenant->id, 'source' => 'manual']);

    $url = route('operations-orders.show', ['source' => 'shopify', 'order' => $record, 'tenant' => $tenant->id]);
    $manualUrl = route('operations-orders.show', ['source' => 'shopify', 'order' => $manual, 'tenant' => $tenant->id]);
    $this->get(route('shipping.orders'))->assertOk()->assertSee('Shipping orders')->assertSee($url)
        ->assertSee('https://admin.shopify.com/store/packing-queue/draft_orders/new')->assertDontSee('Create website draft');
    Livewire::test(Orders::class)->call('setViewMode', 'list')->set('search', 'TEST-427')
        ->assertSee('Packing &amp; shipping', false)->assertSee($url)->assertDontSee($manualUrl);
    $actor->tenants()->updateExistingPivot($tenant->id, ['role' => 'pouring']);
    Livewire::test(Orders::class)->assertDontSee($url)->assertDontSee('Create Shopify draft');
});
