<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\MarketplaceHostedShopify;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch',
        'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    Store::create(['tenant_id' => Tenant::create(['name' => 'Marketplace', 'slug' => 'market-store'])->id,
        'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->maker = Maker::create(['name' => 'Ash Studio', 'slug' => 'ash-studio', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Small batches']);
    $this->owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->buyer = Identity::create(['email' => 'buyer@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->url = 'https://marketsandmakers.test/account/purchases';
    $this->review = 'https://marketsandmakers.test/maker/'.$this->maker->id.'/receipts';
    $this->data = ['maker' => $this->maker->id, 'product' => 'Copper kettle', 'source' => 'wix', 'reference' => 'AB-421', 'purchased' => now()->subDay()->toDateString(), 'consent' => 1];
    $this->withSession(['marketplace_identity' => $this->buyer->id]);
});

it('shows only the customer’s genuine paid orders and active paid Shopify receipts on a private page', function () {
    $order = Order::create(['checkout_id' => 1, 'connection_id' => 1, 'identity_id' => $this->buyer->id, 'provider_order_gid' => 'fixture-paid', 'number' => 'MM-1', 'status' => 'paid', 'test_mode' => false,
        'customer' => ['email' => $this->buyer->email], 'email_hash' => hash('sha256', $this->buyer->email), 'group_key' => 'pickup:4', 'merchandise_cents' => 1500, 'total_cents' => 1500]);
    $line = OrderLine::create(['order_id' => $order->id, 'maker_id' => $this->maker->id, 'listing_id' => 1, 'provider_line_gid' => 'fixture-line', 'title' => 'Ash mug', 'quantity' => 1, 'unit_price_cents' => 1500, 'maker_unit_cents' => 1300, 'rate_id' => 1]);
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => 'guest', 'identity_id' => $this->buyer->id,
        'provider' => MarketplaceHostedShopify::PROVIDER, 'group_key' => 'shop:'.$this->maker->id, 'status' => 'paid', 'paid_at' => now(), 'provider_order_gid' => 'gid://shopify/Order/42',
        'snapshot' => ['maker_id' => $this->maker->id, 'title' => 'Fir cup'], 'provider_cart' => ['receipt' => ['test' => false, 'fee_cents' => 80, 'merchandise_cents' => 1500, 'units' => 1]], 'expires_at' => now()->addDay()]);
    $this->get($this->url)->assertOk()->assertSeeText('Ash mug')->assertSeeText('Market pickup')->assertSeeText('Fir cup')->assertSee('Shop again')->assertDontSee($this->buyer->email);
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->url)->assertOk()->assertDontSeeText('Ash mug')->assertDontSeeText('Fir cup');
    $order->update(['test_mode' => true]);
    $checkout->update(['status' => 'refunded']);
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($this->url)->assertOk()->assertDontSeeText('Ash mug')->assertDontSeeText('Fir cup');
    $order->update(['test_mode' => false]);
    $line->update(['refunded_quantity' => 1]);
    $this->get($this->url)->assertOk()->assertDontSeeText('Ash mug');
});

it('keeps external receipt notes private until the correct maker confirms and never generates an order', function () {
    $this->get($this->url.'?find=Ash')->assertOk()->assertSeeText('Ash Studio');
    $this->get($this->url.'?maker='.$this->maker->id)->assertOk()->assertSeeText('Wix')->assertSeeText('Everbranch')->assertSeeText('Squarespace');
    $this->post($this->url, [...$this->data, 'consent' => 0])->assertSessionHasErrors('consent');
    $this->post($this->url, $this->data)->assertSessionHasNoErrors()->assertRedirect($this->url);
    $this->post($this->url, $this->data)->assertRedirect($this->url);
    $claim = Operation::where('status', 'pending')->sole();
    expect($claim->getRawOriginal('payload'))->not->toContain('AB-421');
    $this->get($this->url)->assertOk()->assertSeeText('Waiting for maker confirmation')->assertDontSeeText('Maker confirmed');
    $this->get($this->review)->assertForbidden();
    $this->post($this->review.'/'.$claim->uuid, ['decision' => 'confirm', 'checked' => 1])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->review)->assertOk()->assertSeeText('AB-421')->assertSeeText($this->buyer->email);
    $this->delete($this->url.'/'.$claim->uuid)->assertNotFound();
    $this->post($this->url, $this->data)->assertForbidden();
    $this->post($this->review.'/'.$claim->uuid, ['decision' => 'confirm'])->assertSessionHasErrors('checked');
    $this->post($this->review.'/'.$claim->uuid, ['decision' => 'confirm', 'checked' => 1])->assertRedirect($this->review);
    $this->post($this->review.'/'.$claim->uuid, ['decision' => 'decline'])->assertNotFound();
    $this->get($this->review)->assertDontSeeText('AB-421')->assertDontSeeText($this->buyer->email);
    expect($claim->fresh()->payload)->not->toHaveKey('reference')->and(Order::count())->toBe(0)->and(Checkout::count())->toBe(0);
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($this->url)->assertOk()->assertSeeText('Wix · Maker confirmed')->assertSeeText('Copper kettle');
    $this->delete($this->url.'/'.$claim->uuid)->assertRedirect($this->url);
    $this->get($this->url)->assertDontSeeText('Copper kettle');
});

it('lets the customer withdraw consent and handles maker declines without exposing unrelated claims', function () {
    $this->post($this->url, $this->data)->assertRedirect();
    $claim = Operation::where('status', 'pending')->sole();
    $this->delete($this->url.'/'.$claim->uuid)->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->review.'/'.$claim->uuid, ['decision' => 'confirm', 'checked' => 1])->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->post($this->url, $this->data)->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->review.'/'.$claim->uuid, ['decision' => 'decline'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($this->url)->assertOk()->assertSeeText('The maker couldn’t confirm')->assertDontSeeText('Shop again');
    $this->withSession(['marketplace_identity' => null])->get($this->url)->assertForbidden()
        ->assertSeeText('Sign in')->assertDontSee($this->buyer->email)->assertDontSee('Copper kettle');
    $this->getJson($this->url)->assertForbidden();
});

it('keeps the order timeline private and separates maker-confirmed purchases from unverified requests', function () {
    $url = 'https://marketsandmakers.test/account/orders';
    $this->get('https://marketsandmakers.test/account')->assertOk()->assertSee('id="orders"', false)->assertSee($url);
    $this->post($this->url, $this->data)->assertRedirect();
    $note = Operation::where('status', 'pending')->sole();
    $this->get($url)->assertOk()->assertSeeText('No orders yet')->assertDontSeeText('Copper kettle');
    $this->withSession(['marketplace_identity' => $this->owner->id])
        ->post($this->review.'/'.$note->uuid, ['decision' => 'confirm', 'checked' => 1])->assertRedirect();
    $this->get($url)->assertOk()->assertDontSeeText('Copper kettle');
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => 'guest', 'identity_id' => $this->buyer->id,
        'provider' => MarketplaceHostedShopify::PROVIDER, 'group_key' => 'shop:'.$this->maker->id, 'status' => 'paid', 'paid_at' => now(), 'provider_order_gid' => 'gid://shopify/Order/52',
        'snapshot' => ['maker_id' => $this->maker->id, 'lines' => [['title' => 'Fir cup', 'quantity' => 2], ['title' => 'Pine tray', 'option' => 'Walnut', 'quantity' => 1]]],
        'provider_cart' => ['receipt' => ['test' => false, 'gross_cents' => 3600, 'fee_cents' => 80, 'merchandise_cents' => 3500, 'units' => 3]], 'expires_at' => now()->addDay()]);
    $this->get($url)->assertOk()->assertDontSeeText('Fir cup');
    $response = $this->withSession(['marketplace_identity' => $this->buyer->id])->get($url)
        ->assertOk()->assertSeeTextInOrder(['Fir cup', 'Pine tray', 'Walnut', 'Wix · Maker confirmed', 'Copper kettle'])
        ->assertSeeText('× 2')->assertSeeText('$36.00')->assertSee($checkout->uuid)
        ->assertSee('/makers/ash-studio')->assertDontSee('AB-421')->assertDontSee('order-market-link');
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $checkout->update(['status' => 'refunded']);
    $this->get($url)->assertDontSeeText('Fir cup');
    $this->withSession(['marketplace_identity' => null])->get($url)
        ->assertRedirect('https://marketsandmakers.test/account?role=customer&return_to=orders')
        ->assertDontSee('Fir cup');
    Http::assertNothingSent();
});

it('paginates real orders without attaching a market from a pickup location or showing another buyer’s order', function () {
    $url = 'https://marketsandmakers.test/account/orders';
    for ($i = 1; $i <= 15; $i++) {
        $order = Order::create(['checkout_id' => $i, 'connection_id' => 1, 'identity_id' => $i === 15 ? $this->owner->id : null,
            'provider_order_gid' => 'fixture-'.$i, 'number' => 'HISTORY-'.$i, 'status' => 'paid', 'test_mode' => $i === 14,
            'customer' => ['email' => $this->buyer->email], 'email_hash' => hash('sha256', $this->buyer->email),
            'group_key' => 'pickup:4', 'fulfillment_details' => ['pickup' => ['name' => 'Main Street Hall']],
            'merchandise_cents' => 1500, 'total_cents' => 1500, 'created_at' => now()->subDays(30 - $i)]);
        $order->lines()->create(['maker_id' => $this->maker->id, 'listing_id' => 42, 'provider_line_gid' => 'fixture-line-'.$i,
            'title' => 'Vase no. '.$i, 'quantity' => 1, 'unit_price_cents' => 1500, 'maker_unit_cents' => 1300, 'rate_id' => 1]);
    }
    $this->get($url)->assertOk()->assertSeeText('Vase no. 13')->assertSee('Older orders')->assertSeeText('Pickup at Main Street Hall')
        ->assertDontSeeText('HISTORY-14')->assertDontSeeText('HISTORY-15')->assertDontSee('order-market-link');
    $this->get($url.'?page=2')->assertOk()->assertSeeText('Vase no. 1')->assertSeeText('Newer orders')->assertDontSeeText('Vase no. 13');
    $this->get($url.'/'.$order->id)->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($url)->assertOk()->assertSeeText('No orders yet');
});

it('reopens a maker with each Shopify item, option and quantity behind one private receipt', function () {
    $capture = getenv('MAKER_HISTORY_FIXTURES');
    config(['marketplace.basket_design_preview' => true]);
    if ($capture) {
        $this->withVite();
    }
    $save = function ($name, $response) use ($capture) {
        $response->assertOk();
        if ($capture) {
            $path = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
            file_put_contents($path.'/history-'.$name.'.html', $response->getContent());
        }
    };
    $this->maker->update(['image_url' => '/images/marketplace/categories/ceramics.jpg']);
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => 'guest', 'identity_id' => $this->buyer->id,
        'provider' => MarketplaceHostedShopify::PROVIDER, 'group_key' => 'shop:'.$this->maker->id,
        'status' => 'paid', 'paid_at' => '2026-12-21 00:10:00', 'provider_order_gid' => 'gid://shopify/Order/81',
        'snapshot' => ['maker_id' => $this->maker->id, 'maker' => 'Ash Studio', 'title' => 'Ash Studio shop order', 'quantity' => 3, 'lines' => [
            ['title' => 'Speckled cup', 'quantity' => 2, 'option' => 'Sage'],
            ['title' => 'Stoneware saucer', 'quantity' => 1, 'option' => 'Ivory'],
        ]],
        'provider_cart' => ['receipt' => ['test' => false, 'number' => '#1042', 'payment' => 'paid', 'fulfillment' => 'fulfilled', 'refund_cents' => 0,
            'gross_cents' => 4800, 'fee_cents' => 80, 'merchandise_cents' => 4500, 'units' => 3]], 'expires_at' => now()->addDay()]);
    $this->post($this->url, $this->data)->assertRedirect();
    $page = $this->get($this->url);
    $save('shops', $page);
    $save('search', $this->get($this->url.'?find=Ash'));
    $save('claim', $this->get($this->url.'?maker='.$this->maker->id));
    Listing::create(['maker_id' => $this->maker->id, 'slug' => 'clay-mug', 'title' => 'Clay mug', 'category' => 'Ceramics',
        'description' => 'Tall mug', 'images' => ['/images/marketplace/categories/ceramics.jpg'], 'price_cents' => 2600, 'status' => 'approved']);
    $save('profile', $this->get('https://marketsandmakers.test/makers/ash-studio?section=products')->assertSeeText('Clay mug'));
    $save('receipt', $this->get(route('marketplace.public.channel.receipt', $checkout->uuid)));
    $page->assertSeeTextInOrder(['Ash Studio', 'Speckled cup', 'Sage', 'Stoneware saucer', 'Ivory'])
        ->assertSeeText('× 2')->assertSeeText('Dec 20, 2026')->assertDontSeeText('Store order')
        ->assertDontSee($this->buyer->email)->assertDontSee('AB-421')->assertDontSee('gid://shopify/')
        ->assertSee('/makers/ash-studio?section=products#maker-goods', false);
    expect(substr_count($page->getContent(), $checkout->uuid))->toBe(1);
    expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->url)
        ->assertOk()->assertDontSeeText('Speckled cup')->assertDontSeeText('Copper kettle');
    $checkout->update(['status' => 'partially_refunded']);
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($this->url)->assertSeeText('Partial refund');
    $checkout->update(['status' => 'refunded']);
    $this->get($this->url)->assertDontSee('Speckled cup')->assertDontSee($checkout->uuid);
    Http::assertNothingSent();
});

it('groups paid lines by maker and order and omits returned quantities and unavailable shop links', function () {
    $other = Maker::create(['name' => 'Clay Studio', 'slug' => 'clay-studio', 'city' => 'Easley', 'story' => 'Handmade pottery', 'status' => 'approved']);
    $order = Order::create(['checkout_id' => 3, 'connection_id' => 1, 'identity_id' => $this->buyer->id, 'provider_order_gid' => 'fixture-3',
        'number' => 'MM-3', 'status' => 'paid', 'test_mode' => false, 'group_key' => 'shipping',
        'customer' => ['email' => $this->buyer->email], 'email_hash' => hash('sha256', $this->buyer->email),
        'merchandise_cents' => 9000, 'total_cents' => 9000]);
    foreach ([['Tall cup', 3, 1], ['Blue dish', 1, 0], ['Returned cup', 1, 1], ['Clay vase', 1, 0]] as $i => [$name, $units, $returned]) {
        $order->lines()->create(['maker_id' => $i === 3 ? $other->id : $this->maker->id, 'listing_id' => $i + 1,
            'provider_line_gid' => 'line-'.$i, 'title' => $name, 'quantity' => $units, 'refunded_quantity' => $returned,
            'unit_price_cents' => 1500, 'maker_unit_cents' => 1300, 'rate_id' => 1]);
    }
    $page = $this->get($this->url)->assertOk()->assertSeeText('Tall cup')->assertSeeText('× 2')->assertSeeText('Blue dish')
        ->assertSeeText('Clay vase')->assertDontSeeText('Returned cup')->assertSee('Shop again at Clay Studio');
    expect(substr_count($page->getContent(), route('marketplace.public.account.order', $order->id)))->toBe(2);
    $other->update(['status' => 'pending']);
    $this->get($this->url)->assertOk()->assertSeeText('Shop unavailable')->assertSeeText('Clay vase')
        ->assertDontSee('/makers/clay-studio')->assertSee('Shop again at Ash Studio');
    Http::assertNothingSent();
});
