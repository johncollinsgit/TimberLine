<?php

use App\Livewire\Shipping\Orders;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Scent;
use App\Models\Size;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->workspace = Tenant::create(['name' => 'Shipping fixtures', 'slug' => 'shipping-fixtures']);
    $this->elsewhere = Tenant::create(['name' => 'Second fixtures', 'slug' => 'second-fixtures']);
    $this->manager = User::factory()->tenantAdmin()->create(['is_active' => true]);
    foreach ([$this->workspace, $this->elsewhere] as $tenant) {
        $this->manager->tenants()->attach($tenant->id, ['role' => 'manager', 'membership_active' => true]);
    }
    $this->actingAs($this->manager)->withSession(['tenant_id' => $this->workspace->id]);
});

it('finds source order numbers with or without the hash and ranks the exact number first', function () {
    $local = ['tenant_id' => $this->workspace->id, 'source' => 'shopify_retail', 'status' => 'new'];
    $exact = Order::factory()->create($local + ['order_number' => null, 'shopify_name' => '#42713', 'shopify_order_id' => 900001]);
    $prefix = Order::factory()->create($local + ['order_number' => '427130', 'shopify_order_id' => 900002]);
    Order::factory()->create(['tenant_id' => $this->elsewhere->id, 'order_number' => '42713']);
    Order::factory()->create(['tenant_id' => null, 'order_number' => '42713']);

    $page = Livewire::test(Orders::class)->set('sort', 'newest');
    foreach (['42713', '#42713', '# 42713'] as $query) {
        $page->set('search', $query)
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$exact->id, $prefix->id])
            ->assertSee('2 matching orders')->assertSee('Open packing');
    }
    $page->set('search', '900002')->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$prefix->id]);
    $page->set('search', '#42713')->set('status', 'complete')->assertSee('No matching orders.');
});

it('matches names and original item fields before mapping and treats wildcard characters literally', function () {
    $record = Order::factory()->create(['tenant_id' => $this->workspace->id, 'order_number' => 'MANUAL-42', 'customer_name' => 'Fern Buyer', 'shipping_name' => 'Alex Greenwood', 'source' => 'manual']);
    Order::factory()->create(['tenant_id' => $this->workspace->id, 'customer_name' => 'Adjacent Buyer']);
    OrderLine::factory()->create(['order_id' => $record->id, 'scent_name' => null, 'size_code' => null, 'raw_title' => 'Unmapped mountain candle', 'raw_variant' => 'Three pack', 'sku' => '7%_!B']);
    $page = Livewire::test(Orders::class);
    foreach (['greenwood alex', 'mountain Fern', 'three pack', '7%_!B', '%', '_', '!'] as $query) {
        $page->set('search', $query)->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$record->id]);
    }
    $scent = Scent::create(['name' => 'Juniper specimen']);
    $size = Size::create(['code' => 'TUMBLER', 'label' => 'Tapered glass']);
    OrderLine::factory()->create(['order_id' => $record->id, 'scent_id' => $scent->id, 'size_id' => $size->id, 'scent_name' => null, 'size_code' => null]);
    $page->set('search', 'Juniper tapered')->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$record->id]);
    $page->set('source', 'manual')->set('search', 'MANUAL-42')->assertSee('View in queue')
        ->call('openQueueResult', $record->id)->assertSet('view', 'list')
        ->assertSet('expanded.'.$record->id, true)->assertDispatched('shipping-order-opened');
});

it('rechecks access after a workspace change or revocation and protects manual result actions', function () {
    $record = Order::factory()->create(['tenant_id' => $this->workspace->id, 'order_number' => 'ONE-444']);
    $elsewhere = Order::factory()->create(['tenant_id' => $this->elsewhere->id, 'order_number' => 'TWO-444']);
    $page = Livewire::test(Orders::class)->set('search', '444')
        ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$record->id]);
    expect(fn () => $page->call('openQueueResult', $elsewhere->id))->toThrow(ModelNotFoundException::class);
    $page = Livewire::test(Orders::class);
    $this->manager->tenants()->updateExistingPivot($this->workspace->id, ['membership_active' => false]);
    $page->set('search', '444')->assertViewHas('orders', fn ($orders) => $orders->isEmpty());
});

it('mounts interactive search and result controls inside the Livewire DOM root', function () {
    $dom = new DOMDocument;
    @$dom->loadHTML($this->get(route('shipping.orders'))->assertOk()->getContent());
    $field = $dom->getElementById('shipping-queue-search');
    expect($field)->not->toBeNull();
    for ($ancestor = $field; $ancestor instanceof DOMElement; $ancestor = $ancestor->parentNode) {
        if ($ancestor->hasAttribute('wire:id')) {
            expect($ancestor->tagName)->toBe('div');

            return;
        }
    }
    $this->fail('The shipping search field must be a descendant of the hydrated Livewire component.');
});
