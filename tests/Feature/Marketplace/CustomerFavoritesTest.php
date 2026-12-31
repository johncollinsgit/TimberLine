<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\CustomerTopEight;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Services\Marketplace\CustomerFavorites;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\MemberSession;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'marketplace.public.')) {
            $routes->add($route);
        }
    }
    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'marketplace.public.')) {
            $routes->add($route);
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->market = 'https://marketsandmakers.test';
    $this->shopper = Identity::create(['name' => 'Private Shopper', 'email' => 'private@example.test', 'active' => true]);
});

function favoriteMaker(int $number): Maker
{
    return Maker::create(['name' => 'Studio '.$number, 'slug' => 'studio-'.$number, 'city' => 'Easley', 'story' => 'Local textiles', 'status' => 'approved']);
}

test('an empty bag leads the signed-in shopper back to their current saves and most recent fulfilled maker', function (): void {
    $fixture = getenv('EMPTY_BAG_FIXTURES');
    if ($fixture) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    }
    $capture = function (string $stage, $response) use ($fixture): void {
        if ($fixture) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/empty-bag-'.$stage.'.html', $response->getContent());
        }
    };
    Http::fake();
    $maker = favoriteMaker(71);
    $maker->update(['name' => 'Juniper Studio']);
    $otherMaker = favoriteMaker(72);
    $buyer = $this->shopper;
    $other = Identity::create(['email' => 'other-bag@example.test', 'active' => true]);
    foreach (['saved-mug' => ['Blue stoneware mug', 3, $buyer], 'saved-candle' => ['Cedar candle', 2, $buyer],
        'sold-out' => ['Sold out item', 0, $buyer], 'private-test' => ['Another shopper’s save', 3, $other]] as $slug => [$title, $quantity, $shopper]) {
        $listing = Listing::create(['maker_id' => $maker->id, 'title' => $title, 'slug' => $slug, 'status' => 'approved',
            'price_cents' => 1800, 'stock_quantity' => $quantity, 'category' => 'Home', 'description' => $title,
            'images' => [str_contains($slug, 'candle') ? '/images/marketplace/categories/candles.jpg' : '/images/marketplace/categories/ceramics.jpg']]);
        app(CustomerFavorites::class)->setPreference($shopper, $listing, 'saved', true);
    }
    $tenant = Tenant::create(['name' => 'Fern Paper Co.', 'slug' => 'fern-paper']);
    $paper = favoriteMaker(73);
    $paper->update(['name' => 'Fern Paper Co.', 'tenant_id' => $tenant->id]);
    $domain = 'fern-paper-fixture.myshopify.com';
    $store = ShopifyStore::create(['tenant_id' => $tenant->id, 'shop_domain' => $domain, 'store_key' => 'fern-paper', 'store_role' => 'retail',
        'access_token' => 'fixture', 'installed_at' => now()]);
    foreach (['101' => ['Botanical art print', true, now()], '102' => ['Sold out print', false, now()],
        '103' => ['Stale print', true, now()->subHours(2)]] as $id => [$title, $available, $checked]) {
        $option = ChannelVariant::create(['maker_id' => $paper->id, 'shopify_store_id' => $store->id, 'shop_domain' => $domain,
            'product_id' => '99', 'variant_id' => (string) $id, 'title' => $title, 'visible' => true, 'checked_at' => $checked,
            'snapshot' => ['available' => $available, 'option' => '8 × 10 in', 'photo' => '/images/marketplace/categories/art-prints.jpg', 'price_cents' => 2700]]);
        app(CustomerFavorites::class)->saveSelection($buyer, $option->id, true);
    }
    $addOrder = function (int $checkout, Maker $shop, Identity $shopper, bool $test = false, int $refunded = 0): void {
        $reference = Str::random(8);
        $order = Order::create(['checkout_id' => $checkout, 'connection_id' => 1, 'provider_order_gid' => $reference,
            'number' => 'MB-'.$reference, 'identity_id' => $shopper->id, 'email_hash' => hash('sha256', $shopper->email),
            'customer' => ['email' => $shopper->email], 'currency' => 'USD',
            'status' => 'paid', 'group_key' => 'pickup:6', 'test_mode' => $test, 'review_required' => false,
            'merchandise_cents' => 1800, 'shipping_cents' => 0, 'tax_cents' => 0, 'total_cents' => 1800]);
        OrderLine::create(['order_id' => $order->id, 'maker_id' => $shop->id, 'listing_id' => 0, 'provider_line_gid' => $reference, 'title' => 'Purchased item',
            'quantity' => 1, 'refunded_quantity' => $refunded, 'unit_price_cents' => 1800, 'maker_unit_cents' => 1500, 'rate_id' => 1,
            'fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    };
    $addOrder(1, $maker, $buyer);
    $addOrder(2, $otherMaker, $buyer, test: true);
    $addOrder(3, $otherMaker, $buyer, refunded: 1);
    $addOrder(4, $otherMaker, $other);
    $signedIn = ['marketplace_identity' => $buyer->id];
    $this->withSession($signedIn);
    $page = $this->get($this->market.'/cart')->assertOk();
    $print = ChannelVariant::where('variant_id', '101')->sole();
    $capture('after', $page->assertHeaderContains('Cache-Control', 'no-store')->assertHeaderContains('Cache-Control', 'private')->assertSeeText('Saved for later')
        ->assertSeeText('Blue stoneware mug')->assertSee('/products/saved-mug')->assertSeeText('Cedar candle')
        ->assertSeeText('Botanical art print')->assertSeeText('8 × 10 in')->assertSee(route('marketplace.public.selected-catalog.visit', $print->id))
        ->assertDontSeeText('Sold out print')->assertDontSeeText('Stale print')
        ->assertSeeText('Shop Juniper Studio again')->assertSee('/makers/studio-71')
        ->assertDontSeeText('Sold out item')->assertDontSeeText('Another shopper’s save')
        ->assertDontSeeText('Shop Studio 72 again')->assertDontSeeText('Secure checkout'));
    $capture('product', $this->get($this->market.'/products/saved-mug')->assertOk()->assertSeeText('Blue stoneware mug'));
    $capture('maker', $this->get($this->market.'/makers/studio-71')->assertOk()->assertSeeText('Juniper Studio'));
    $capture('saved', $this->get($this->market.'/account/favorites?view=saved')->assertOk()->assertSeeText('Blue stoneware mug'));
    expect(session('marketplace_cart', []))->toBe([]);
    $mug = Listing::where('slug', 'saved-mug')->value('id');
    $this->withSession(['marketplace_cart' => [$mug.':shipping' => ['listing_id' => $mug, 'quantity' => 1, 'group' => 'shipping']]])
        ->get($this->market.'/cart')->assertOk()->assertDontSeeText('Saved for later')->assertDontSeeText('Shop Juniper Studio again');
    $this->flushSession();
    $capture('guest', $this->get($this->market.'/cart')->assertOk()->assertSeeText('Explore the goods')
        ->assertSee('/shop/category/home')->assertDontSee('/shop/category/candles')->assertDontSee('/shop/category/ceramics')
        ->assertDontSeeText('Saved for later')->assertDontSeeText('Juniper Studio'));
    $this->withSession(['marketplace_identity' => $other->id])->get($this->market.'/cart')->assertOk()
        ->assertDontSeeText('Blue stoneware mug')->assertDontSeeText('Shop Juniper Studio again');
    $maker->update(['status' => 'pending']);
    $this->withSession($signedIn)->get($this->market.'/cart')->assertOk()->assertDontSeeText('Blue stoneware mug')
        ->assertDontSeeText('Shop Juniper Studio again');
    Http::assertNothingSent();
});

test('a shopper saves an exact reviewed referral privately, independently of native listings and shop filters', function (): void {
    $items = collect(config('marketplace_editorial_shop.products'));
    expect($items->pluck('preference_id')->unique()->count())->toBe($items->count())
        ->and($items->every(fn ($item) => is_int($item['preference_id']) && $item['preference_id'] > 0))->toBeTrue();
    $item = $items->first();
    $maker = favoriteMaker(1);
    $maker->update(['slug' => $item['maker_slug']]);
    $listing = Listing::create(['id' => $item['preference_id'], 'maker_id' => $maker->id, 'slug' => 'native-towel', 'title' => 'Native woven towel', 'category' => 'Textiles',
        'description' => 'Woven locally', 'images' => [], 'price_cents' => 2100, 'shipping' => true, 'status' => 'approved']);
    $save = $this->market.'/shop/goods/'.$item['maker_slug'].'/'.$item['slug'].'/save';
    $shop = $this->market.'/shop/category/candles?q=Garland';
    $favorites = $this->market.'/account/favorites';
    $other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $this->get($shop)->assertSee('Sign in to save '.$item['title']);
    $this->post($save, ['from' => 'shop', 'selected' => 1])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->get($shop)->assertOk()->assertSee('aria-pressed="false"', false);
    foreach ([1, 1] as $selected) {
        $this->post($save, ['from' => 'shop', 'selected' => $selected, 'identity_id' => $other->id, 'category_slug' => 'candles', 'filters' => ['q' => 'Garland']])
            ->assertRedirect($shop.'#shop-good-'.$item['preference_id']);
    }
    $this->get($shop)->assertOk()->assertSee('Saved · Remove');
    $page = $this->get($favorites)->assertOk()->assertSee($item['title'])->assertSee('/shop/goods/'.$item['maker_slug'].'/'.$item['slug'])->assertDontSee('Preview and save')->assertDontSee($item['product_url']);
    expect($page->viewData('saved')->total())->toBe(0)->and($page->viewData('liked')->total())->toBe(0)
        ->and($page->viewData('savedReferrals')->count())->toBe(1)->and(DB::table('marketplace_product_preferences')->count())->toBe(1);
    $this->post($this->market.'/products/'.$listing->slug.'/preferences/saved', ['selected' => 1])->assertRedirect();
    $this->get($favorites)->assertSee($item['title'])->assertSee('Native woven towel');
    $this->withSession(['marketplace_identity' => $other->id])->get($favorites)->assertDontSee($item['title'])->assertDontSee('Native woven towel');
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->post($save, ['from' => 'favorites', 'selected' => 0])->assertRedirect($favorites.'?view=saved#saved-products');
    $this->get($favorites)->assertDontSee($item['title'])->assertSee('Native woven towel');
    $this->post($save, ['from' => 'product', 'selected' => 1])->assertRedirect();
    $maker->update(['status' => 'pending']);
    $this->post($save, ['from' => 'shop', 'selected' => 1])->assertNotFound();
    $this->get($favorites)->assertDontSee($item['title'])->assertViewHas('unavailable',
        fn ($rows) => $rows->getCollection()->contains(fn ($row) => $row->kind === 'referral'));
    $this->delete($favorites.'/referral/'.$item['preference_id'])->assertStatus(303);
    $this->assertDatabaseHas('marketplace_product_preferences', ['kind' => 'saved', 'listing_id' => $listing->id]);
});

test('removed, unreviewed or ambiguous referral catalog entries cannot surface a saved product', function (): void {
    $item = config('marketplace_editorial_shop.products.0');
    favoriteMaker(1)->update(['slug' => $item['maker_slug']]);
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $save = $this->market.'/shop/goods/'.$item['maker_slug'].'/'.$item['slug'].'/save';
    $favorites = $this->market.'/account/favorites';
    $this->post($save, ['from' => 'shop', 'selected' => 1])->assertRedirect();
    $this->get($favorites)->assertSee($item['title']);
    foreach ([[], [[...$item, 'product_url' => 'https://unreviewed.example.test/product']], [$item, [...$item, 'slug' => 'another-product']]] as $catalog) {
        config(['marketplace_editorial_shop.products' => $catalog]);
        $this->post($save, ['from' => 'shop', 'selected' => 1])->assertNotFound();
        $this->get($favorites)->assertDontSee($item['title']);
    }
    config(['marketplace_editorial_shop.products' => [$item]]);
    $this->shopper->update(['active' => false]);
    $this->post($save, ['from' => 'shop', 'selected' => 0])->assertForbidden();
});

test('real follows, public top eight additions and invitations notify the current maker owner privately', function (): void {
    $maker = favoriteMaker(1);
    $owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    $membership = Membership::create(['maker_id' => $maker->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $shop = $this->market.'/makers/'.$maker->slug;
    $inbox = $this->market.'/account/notifications';
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->post($shop.'/follow', ['following' => 1])->assertRedirect();
    $this->post($shop.'/follow', ['following' => 1])->assertRedirect();
    $this->post($shop.'/top-eight', ['action' => 'add'])->assertRedirect();
    expect(DB::table('marketplace_customer_notifications')->count())->toBe(1);
    $this->post($this->market.'/account/top-eight/sharing', ['enabled' => 1])->assertRedirect();
    $market = new Market(['name' => 'Summer street market', 'timezone' => 'America/New_York',
        'starts_at' => now()->addWeek()->startOfDay()->addHours(14), 'ends_at' => now()->addWeek()->startOfDay()->addHours(18)]);
    $market->id = 211;
    app(MarketplaceNotifications::class)->makerInvited($maker, $market, 321);
    app(MarketplaceNotifications::class)->makerInvited($maker, $market, 321);
    $key = DB::table('marketplace_customer_notifications')->where('kind', 'follow')->value('event_key');
    $this->post($inbox.'/'.$key.'/read')->assertNotFound();
    $this->get($inbox)->assertOk()->assertDontSee('A customer followed');
    $this->withSession(['marketplace_identity' => $owner->id]);
    $this->get($inbox)->assertOk()->assertSee('Notifications, 3 unread')->assertSee('A customer followed Studio 1')
        ->assertSee('a shared Top 8')->assertSee('Summer street market')->assertSee($market->dateLabel())
        ->assertSee('/maker/'.$maker->id.'?tab=markets#market-211', false)->assertDontSee('private@example.test')->assertDontSee('Private Shopper');
    $this->post($inbox.'/'.$key.'/read')->assertRedirect($inbox);
    $this->get($inbox)->assertSee('Notifications, 2 unread');
    $this->post($inbox.'/read')->assertRedirect($inbox);
    $this->get($inbox)->assertDontSee(' unread')->assertSee('Summer street market');
    // A replay must not append a second alert or turn a legacy shop ID into a market date.
    $legacy = DB::table('marketplace_customer_notifications')->where('identity_id', $owner->id)
        ->where('event_key', hash('sha256', 'invitation:321'));
    expect($legacy->update(['kind' => 'invitation', 'subject_id' => $maker->id]))->toBe(1);
    app(MarketplaceNotifications::class)->makerInvited($maker, $market, 321);
    $this->get($inbox)->assertSee('Open market invitations')->assertDontSee('?tab=markets#market-', false)
        ->assertDontSee(' unread');
    $membership->update(['active' => false]);
    $this->get($inbox)->assertDontSee('Summer street market')->assertDontSee('A customer followed');
});

test('order conversations show only the current recipient’s merchandise in message notifications', function () {
    $maker = favoriteMaker(1);
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $access = Membership::create(['maker_id' => $maker->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $order = Order::create(['checkout_id' => 1, 'connection_id' => 1, 'provider_order_gid' => 'fixture-item', 'number' => 'MM-9',
        'customer' => ['email' => $this->shopper->email], 'email_hash' => hash('sha256', $this->shopper->email),
        'identity_id' => $this->shopper->id, 'status' => 'paid', 'test_mode' => false, 'currency' => 'USD',
        'group_key' => 'pickup:1', 'merchandise_cents' => 2200, 'total_cents' => 2200]);
    $line = OrderLine::create(['order_id' => $order->id, 'maker_id' => $maker->id, 'listing_id' => 7, 'provider_line_gid' => 'line-a',
        'title' => 'Juniper bowl', 'quantity' => 2, 'unit_price_cents' => 1200, 'discount_cents' => 200, 'maker_unit_cents' => 900, 'rate_id' => 1]);
    $notices = app(MarketplaceNotifications::class);
    $notices->orderMessage($this->shopper, $maker, $order->id, true, 'reply');
    $notices->orderMessage($this->shopper, $maker, $order->id, false, 'question');
    $url = $this->market.'/account/notifications?messages=1';
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($url)->assertOk()
        ->assertSeeText('Juniper bowl')->assertSeeText('Qty 2')->assertSeeText('$22.00')->assertSee('#order-messages', false);
    $this->getJson($this->market.'/account/notifications/counts')->assertJson(['chats' => 1]);
    $second = $line->replicate();
    $second->fill(['maker_id' => favoriteMaker(2)->id, 'title' => 'Separate studio print', 'provider_line_gid' => 'line-b'])->save();
    $this->get($url)->assertOk()->assertDontSeeText('Juniper bowl')->assertDontSeeText('Separate studio print')->assertSeeText('Open order messages');
    $this->post($this->market.'/account/notifications/read', ['messages' => 1])->assertRedirect();
    $this->getJson($this->market.'/account/notifications/counts')->assertJson(['chats' => 0]);
    $this->withSession(['marketplace_identity' => $owner->id])->get($url)->assertOk()->assertSeeText('Juniper bowl')
        ->assertSeeText('$22.00')->assertDontSeeText('Separate studio print')->assertDontSeeText($this->shopper->email);
    $access->update(['active' => false]);
    $this->get($url)->assertDontSeeText('Juniper bowl')->assertDontSeeText('$22.00');
});

test('pickup updates notify only the order email owner after a confirmed item milestone', function (): void {
    $order = Order::create(['checkout_id' => 1, 'connection_id' => 1, 'provider_order_gid' => 'fixture-order', 'number' => 'MM-1',
        'customer' => ['email' => $this->shopper->email], 'email_hash' => hash('sha256', $this->shopper->email),
        'group_key' => 'pickup:1', 'merchandise_cents' => 2000, 'total_cents' => 2000]);
    $line = OrderLine::create(['order_id' => $order->id, 'maker_id' => 1, 'listing_id' => 7, 'provider_line_gid' => 'fixture-line',
        'title' => 'Handwoven cloth', 'quantity' => 1, 'unit_price_cents' => 2000, 'maker_unit_cents' => 1700, 'rate_id' => 1]);
    $notifications = app(MarketplaceNotifications::class);
    $notifications->pickupMilestone($line, 'ready');
    expect($notifications->inbox($this->shopper)->count())->toBe(0);
    $line->update(['fulfillment_status' => 'ready']);
    $notifications->pickupMilestone($line, 'ready');
    $notifications->pickupMilestone($line, 'ready');
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->get($this->market.'/account/notifications')->assertSee('Handwoven cloth is ready for pickup.')->assertSee('/account/orders/'.$order->id, false);
    $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $notifications->pickupMilestone($line, 'collected');
    expect($notifications->inbox($this->shopper)->count())->toBe(2);
    $this->shopper->update(['email' => 'changed@example.test']);
    $this->get($this->market.'/account/notifications')->assertDontSee('Handwoven cloth');
});

test('liking and saving are independent private choices for an active shopper and an approved product', function (): void {
    $maker = favoriteMaker(1);
    $listing = Listing::create(['maker_id' => $maker->id, 'slug' => 'woven-towel', 'title' => 'Woven hand towel', 'category' => 'Textiles', 'description' => 'Woven locally', 'images' => [], 'price_cents' => 2000, 'shipping' => true, 'status' => 'approved']);
    $product = $this->market.'/products/woven-towel';
    $favorites = $this->market.'/account/favorites';
    $other = Identity::create(['email' => 'other@example.test', 'active' => true]);

    $this->get($favorites)->assertRedirect($this->market.'/account?role=customer&return_to=favorites');
    $this->post($product.'/preferences/liked', ['selected' => 1])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->get($product)->assertOk()->assertSee('data-product-choice')->assertSeeText('Like product')->assertSeeText('Save product');
    foreach (['liked', 'saved', 'liked'] as $kind) {
        $this->post($product.'/preferences/'.$kind, ['selected' => 1, 'identity_id' => $other->id])->assertRedirect($product);
    }
    $this->get($product)->assertOk()->assertSeeText('Unlike product')->assertSeeText('Unsave product');
    foreach (['liked', 'saved'] as $kind) {
        foreach ([false, true] as $selected) {
            $this->postJson($product.'/preferences/'.$kind, compact('selected'))->assertOk()->assertExactJson(compact('selected'));
        }
    }
    $page = $this->get($favorites)->assertOk();
    expect($page->viewData('liked')->total())->toBe(1)->and($page->viewData('saved')->total())->toBe(1);
    $this->post($product.'/preferences/liked', ['selected' => 0, 'from' => 'favorites'])->assertRedirect($favorites.'?view=liked');
    expect($this->get($favorites)->viewData('liked')->total())->toBe(0);
    $this->withSession(['marketplace_identity' => $other->id])->get($favorites)->assertOk()->assertDontSee('Woven hand towel');

    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $listing->update(['status' => 'pending']);
    $this->post($product.'/preferences/liked', ['selected' => 1])->assertNotFound();
    $this->get($favorites)->assertDontSee('Woven hand towel');
    $listing->update(['status' => 'approved']);
    $maker->update(['status' => 'pending']);
    $this->post($product.'/preferences/liked', ['selected' => 1])->assertNotFound();
    $this->get($favorites)->assertDontSee('Woven hand towel');
    $maker->update(['status' => 'approved']);
    $this->post($product.'/preferences/saved', ['selected' => 0])->assertRedirect($product);
    expect(DB::table('marketplace_product_preferences')->count())->toBe(0);
    $this->shopper->update(['active' => false]);
    $this->post($product.'/preferences/saved', ['selected' => 1])->assertForbidden();
});

test('a shopper can curate and rerank eight distinct public makers from their shop pages', function (): void {
    $makers = collect(range(1, 9))->map(fn (int $number) => favoriteMaker($number));
    $path = fn (int $number) => $this->market.'/makers/studio-'.$number.'/top-eight';
    $this->post($path(1), ['action' => 'add'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->get($this->market.'/makers/studio-1')->assertOk()->assertSee('Add to Top 8');

    foreach (range(1, 8) as $number) {
        $this->post($path($number), ['action' => 'add'])->assertRedirect();
    }
    $this->post($path(1), ['action' => 'add'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($path(9), ['action' => 'add'])->assertSessionHasErrors('maker');
    $this->post($path(8), ['action' => 'rank', 'position' => 1, 'from' => 'favorites'])->assertRedirect($this->market.'/account/favorites?view=makers');
    $this->get($this->market.'/account/favorites?view=makers&add=1')->assertSeeText('Your Top 8 makers')->assertDontSeeText('Add makers');
    $this->get($this->market.'/account/favorites')->assertOk()->assertSeeInOrder(['Studio 8', 'Studio 1', 'Studio 2']);
    $this->get($this->market.'/makers/studio-1')->assertSee('Remove from Top 8');
    $this->post($path(2), ['action' => 'remove'])->assertRedirect();
    $this->post($path(9), ['action' => 'add'])->assertRedirect();
    $rankedIds = collect([8, 1, 3, 4, 5, 6, 7, 9])->map(fn (int $number) => $makers[$number - 1]->id)->all();
    expect(CustomerTopEight::find($this->shopper->id)->maker_ids)->toBe($rankedIds);
    $makers[2]->update(['status' => 'pending']);
    $this->get($this->market.'/account/favorites')->assertOk()->assertDontSee('Studio 3');
    $this->post($path(3), ['action' => 'add'])->assertNotFound();
});

test('sharing a Top 8 is optional, conceals private details and revokes the old URL when switched off', function (): void {
    $maker = favoriteMaker(1);
    $other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $share = $this->market.'/account/top-eight/sharing';
    $dashboard = $this->market.'/account/favorites';
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->post($share, ['enabled' => 1])->assertSessionHasErrors('sharing');
    $this->post($this->market.'/makers/'.$maker->slug.'/top-eight', ['action' => 'add'])->assertRedirect();
    expect(CustomerTopEight::find($this->shopper->id)->share_key)->toBeNull();
    $this->post($share, ['enabled' => 1])->assertRedirect($dashboard.'?view=makers');
    $key = CustomerTopEight::find($this->shopper->id)->share_key;
    $this->post($share, ['enabled' => 1])->assertRedirect($dashboard.'?view=makers');
    expect(CustomerTopEight::find($this->shopper->id)->share_key)->toBe($key);
    $url = $this->market.'/top-eight/'.$key;

    $this->withSession(['marketplace_identity' => null])->get($url)->assertOk()->assertSee('Studio 1')
        ->assertDontSee('Private Shopper')->assertDontSee('private@example.test')->assertDontSee('Saved products')
        ->assertDontSee('Turn off sharing')->assertHeader('X-Robots-Tag', 'noindex');
    $this->withSession(['marketplace_identity' => $other->id])->get($dashboard)->assertDontSee('Studio 1');
    $this->post($share, ['enabled' => 0, 'identity_id' => $this->shopper->id])->assertRedirect();
    $this->get($url)->assertOk();
    $maker->update(['status' => 'pending']);
    $this->get($url)->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($dashboard.'?view=makers')
        ->assertSeeText('Turn off sharing')->assertDontSeeText('View shared list')->assertDontSee($key);
    $maker->update(['status' => 'approved']);
    $this->shopper->update(['active' => false]);
    $this->get($url)->assertNotFound();
    $this->shopper->update(['active' => true]);
    $this->withSession(['marketplace_identity' => $this->shopper->id])->post($share, ['enabled' => 0])->assertRedirect();
    $this->get($url)->assertNotFound();
    $this->post($share, ['enabled' => 1])->assertRedirect();
    expect(CustomerTopEight::find($this->shopper->id)->share_key)->not->toBe($key);
    $this->get($this->market.'/top-eight/'.Str::uuid())->assertNotFound();
});

test('product sign-in goes back to the current public option and requires a separate save', function (string $method) {
    Mail::fake();
    $maker = favoriteMaker(1);
    $listing = $maker->listings()->create(['slug' => 'towel', 'title' => 'Woven towel', 'category' => 'Textiles', 'description' => 'Linen', 'images' => [], 'price_cents' => 2000, 'shipping' => true, 'status' => 'approved']);
    $context = ['role' => 'customer', 'return_item' => $listing->id];
    $account = $this->market.'/account';
    $this->get($account.'?'.http_build_query($context))->assertOk()->assertSee('name="return_item"', false);
    $product = $this->market.'/products/linen';
    $password = 'local-only-example';
    $email = $this->shopper->email;
    if ($method === 'password') {
        IdentityFactor::create(['identity_id' => $this->shopper->id, 'version' => 1, 'password_hash' => Hash::make($password)]);
        $listing->update(['slug' => 'linen']);
        $result = $this->post($account.'/password', [...$context, 'email' => $email, 'password' => $password]);
    } else {
        $signup = $method === 'signup';
        $this->post($signup ? $this->market.'/join/shopper' : $account.'/link',
            [...$context, 'email' => $signup ? 'new@example.test' : $email, 'entry' => 'signin', 'password_setup' => $signup ? 1 : 0])->assertRedirect();
        $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
        $this->get($link)->assertOk()->assertSee('name="return_item" value="'.$listing->id.'"', false);
        parse_str(parse_url($link, PHP_URL_QUERY), $fields);
        $listing->update(['slug' => 'linen']);
        if ($method === 'withdrawn') {
            $maker->update(['status' => 'pending']);
        }
        $result = $this->post(strtok($link, '?'), ['role' => 'customer', ...$fields]);
        if ($signup) {
            $result->assertRedirect($account.'/set-password');
            $result = $this->post($account.'/set-password', ['password' => $password, 'password_confirmation' => $password]);
        }
    }
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
    if ($method === 'withdrawn') {
        $result->assertRedirect($this->market.'/shop')->assertSessionHas('status', 'That item is no longer available.');

        return;
    }
    $result->assertRedirect($product.'#product-actions');
    $this->get($account.'?'.http_build_query($context))->assertRedirect($product.'#product-actions');
    $this->get($product)->assertOk()->assertSeeText('Save product');
    $this->postJson($product.'/preferences/saved', ['selected' => 1])->assertOk();
    $this->assertDatabaseCount('marketplace_product_preferences', 1);
    $this->assertDatabaseCount('marketplace_community_entries', 0);
})->with(['password', 'email', 'signup', 'withdrawn']);

test('shopper handoff accepts one positive identifier and preserves market attendance precedence', function () {
    foreach (['https://example.test/', [], -1, '0', '1.5', true] as $invalid) {
        expect(MemberSession::shopperIntent(['return_item' => $invalid]))->toBe([]);
    }
    expect(MemberSession::shopperIntent(['return_item' => 1, 'market' => 2]))->toBe(['market' => 2]);
});

test('an unsuccessful password attempt preserves the selected item through a required second factor', function () {
    $password = 'local-only-example';
    IdentityFactor::create(['identity_id' => $this->shopper->id, 'version' => 1, 'password_hash' => Hash::make($password), 'secret' => 'fixture-secret']);
    $account = $this->market.'/account';
    $url = $account.'?role=customer&return_item=7';
    $intent = ['role' => 'customer', 'email' => $this->shopper->email, 'return_item' => '7'];
    $this->from($url)->post($account.'/password', [...$intent, 'password' => 'wrong'])
        ->assertRedirect($url)->assertSessionHasErrors('email')->assertSessionMissing('marketplace_identity');
    $this->get($url)->assertOk()->assertSee('name="return_item" value="7"', false);
    $this->post($account.'/password', [...$intent, 'password' => $password])
        ->assertRedirect($account.'/challenge')->assertSessionHas('marketplace_challenge.destination.return_item', 7)
        ->assertSessionMissing('marketplace_identity');
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
});

test('Following survives shopper sign-in without automatically following anyone', function (string $method) {
    Mail::fake();
    $context = ['role' => 'customer', 'return_to' => 'following'];
    $account = $this->market.'/account';
    $this->withSession(['mm_directory_return' => ['target' => 42, 'expires' => now()->addMinute()->timestamp]]);
    $email = $this->shopper->email;
    $password = 'local-only-example';
    if ($method === 'password') {
        IdentityFactor::create(['identity_id' => $this->shopper->id, 'version' => 1, 'password_hash' => Hash::make($password)]);
        $result = $this->post($account.'/password', [...$context, 'email' => $email, 'password' => $password]);
    } else {
        $signup = $method === 'signup';
        $this->post($signup ? $this->market.'/join/shopper' : $account.'/link',
            [...$context, 'email' => $signup ? 'new@example.test' : $email, 'entry' => 'signin', 'password_setup' => $signup ? 1 : 0])->assertRedirect();
        $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
        $this->get($link)->assertOk()->assertSee('name="return_to" value="following"', false);
        parse_str(parse_url($link, PHP_URL_QUERY), $fields);
        $result = $this->post(strtok($link, '?'), ['role' => 'customer', ...$fields]);
        if ($signup) {
            $result->assertRedirect($account.'/set-password');
            $result = $this->post($account.'/set-password', ['password' => $password, 'password_confirmation' => $password]);
        }
    }
    $result->assertRedirect($this->market.'/stories?feed=following');
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    expect(\App\Services\Marketplace\MemberSession::shopperIntent(['return_to' => 'https://example.test']))->toBe([]);
})->with(['password', 'signup', 'email']);

test('saved finds, likes and ranked makers have separate return paths and revocable sharing', function () {
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $capture = getenv('FAVORITES_FIXTURES');
    if ($capture) {
        $this->withVite();
    }
    $record = function (string $name, $response) use ($capture) {
        $response->assertOk();
        if ($capture) {
            $dir = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/favorites-'.$name.'.html', $response->getContent());
        }

        return $response;
    };
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $base = $this->market.'/account/favorites';
    $share = $this->market.'/account/top-eight/sharing';
    $record('empty', $this->get($base));
    foreach (['ceramics' => 'Sage Studio', 'flowers' => 'Petal Row', 'handwoven' => 'Willow Lane'] as $subject => $name) {
        $maker = Maker::create(['slug' => $subject, 'name' => $name, 'city' => 'Easley', 'story' => 'Handmade in Easley',
            'image_url' => '/images/marketplace/categories/'.$subject.'.jpg', 'status' => 'approved']);
        $this->post($this->market.'/makers/'.$subject.'/top-eight', ['action' => 'add'])->assertRedirect();
        $title = ['ceramics' => 'Stoneware cup', 'flowers' => 'Garden bouquet', 'handwoven' => 'Woven basket'][$subject];
        $maker->listings()->create(['title' => $title, 'slug' => $subject, 'category' => 'Home', 'description' => $title, 'shipping' => true,
            'price_cents' => $subject === 'ceramics' ? 2800 : 1600, 'status' => 'approved', 'images' => ['/images/marketplace/categories/'.$subject.'.jpg']]);
        $kind = $subject === 'flowers' ? 'liked' : 'saved';
        $this->post($this->market.'/products/'.$subject.'/preferences/'.$kind, ['selected' => 1])->assertRedirect();
    }
    $makers = $base.'?view=makers';
    $record('saved', $this->get($base))->assertSee('Stoneware cup')->assertSee('Woven basket')->assertDontSee('Garden bouquet')
        ->assertDontSee('Create share link')->assertViewHas('savedCount', 2);
    $record('liked', $this->get($base.'?view=liked'))->assertSee('Garden bouquet')->assertDontSee('Stoneware cup');
    $record('makers', $this->get($makers))->assertSee('Private list')->assertDontSee('Garden bouquet')->assertDontSee('Stoneware cup');
    $this->post($this->market.'/products/flowers/preferences/liked', ['from' => 'favorites', 'view' => 'liked', 'selected' => 0])
        ->assertRedirect($base.'?view=liked');
    $this->post($this->market.'/products/flowers/preferences/liked', ['selected' => 1])->assertRedirect();
    $this->post($this->market.'/makers/handwoven/top-eight', ['action' => 'rank', 'position' => 1, 'from' => 'favorites', 'view' => 'makers'])
        ->assertRedirect($makers);
    $this->get($makers)->assertSeeInOrder(['Willow Lane', 'Sage Studio', 'Petal Row']);
    $this->post($share, ['enabled' => 1, 'view' => 'makers'])->assertRedirect($makers);
    $record('share', $this->get($makers))->assertSee('Link sharing is on');
    $other = favoriteMaker(4);
    $profile = $this->market.'/makers/'.$other->slug;
    $this->get($profile)->assertOk()->assertSeeText('Add to shared Top 8');
    $this->post($profile.'/top-eight', ['action' => 'add', 'shared' => 0])->assertSessionHasErrors('maker');
    $this->post($profile.'/top-eight', ['action' => 'add'])->assertSessionHasErrors('maker');
    $this->get($makers)->assertDontSee('Studio 4');
    $this->post($profile.'/top-eight', ['action' => 'add', 'shared' => 1])->assertSessionHasNoErrors();
    $this->get($makers)->assertSee('Studio 4');
    $key = CustomerTopEight::find($this->shopper->id)->share_key;
    $url = $this->market.'/top-eight/'.$key;
    $record('public', $this->get($url))->assertDontSee('Garden bouquet')->assertDontSee('Stoneware cup')->assertDontSee('Private Shopper');
    $this->post($share, ['enabled' => 0, 'view' => 'makers'])->assertRedirect($makers);
    $this->get($url)->assertNotFound();
    $this->get($makers)->assertSee('Private list')->assertDontSee($key);
    $this->get($base)->assertSee('Stoneware cup')->assertDontSee('Garden bouquet');
});

test('a bookmarked tab reopens after sign-in without modifying the list', function (string $view, string $method) {
    Mail::fake();
    config(['marketplace.basket_design_preview' => true]);
    $account = $this->market.'/account';
    $destination = $this->market.'/account/favorites?view='.$view;
    $intent = ['role' => 'customer', 'return_to' => 'favorites-'.$view];
    $url = $account.'?'.http_build_query($intent);
    $this->get($destination)->assertRedirect($url);
    if (getenv('FAVORITES_FIXTURES') && $view === 'saved') {
        $this->withVite();
    }
    $page = $this->get($url)->assertOk()->assertSee('Sign in to see your favorites.')
        ->assertSee('name="return_to" value="'.$intent['return_to'].'"', false);
    if (getenv('FAVORITES_FIXTURES') && $view === 'saved') {
        $dir = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/favorites-return.html', $page->getContent());
    }
    if ($method === 'password') {
        IdentityFactor::create(['identity_id' => $this->shopper->id, 'version' => 1, 'password_hash' => Hash::make('local-favorites-test')]);
        $response = $this->post($account.'/password', $intent + ['email' => $this->shopper->email, 'password' => 'local-favorites-test']);
    } else {
        $this->post($account.'/link', $intent + ['email' => $this->shopper->email, 'entry' => 'signin'])->assertRedirect();
        $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
        $response = $this->post($link);
    }
    $response->assertRedirect($destination);
    $this->get($destination)->assertOk()->assertViewHas('view', $view);
    $this->get($url)->assertRedirect($destination);
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
})->with([['saved', 'password'], ['liked', 'email'], ['makers', 'password']]);

test('unavailable saves stay removable without exposing unpublished product data', function () {
    config(['marketplace.basket_design_preview' => true]);
    $maker = favoriteMaker(1);
    $listing = fn (array $data) => $maker->listings()->create($data + ['category' => 'Textiles', 'description' => 'Woven locally',
        'images' => ['/images/marketplace/categories/handwoven.jpg'], 'price_cents' => 2100, 'shipping' => true, 'status' => 'approved']);
    $current = $listing(['slug' => 'woven-basket', 'title' => 'Woven basket']);
    $retired = $listing(['slug' => 'archived-place-mat', 'title' => 'Olive place mat']);
    $base = $this->market.'/account/favorites';
    $remove = $base.'/saved/'.$retired->id;
    $this->delete($remove)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    foreach ([$current, $retired] as $item) {
        $this->post($this->market.'/products/'.$item->slug.'/preferences/saved', ['selected' => 1])->assertRedirect();
    }
    $this->get($base)->assertOk()->assertSee('Olive place mat')->assertSee('action="'.$remove.'"', false)->assertViewHas('savedCount', 2);
    $current->update(['price_cents' => 2400]);
    $retired->update(['status' => 'archived', 'title' => 'Private replacement sample']);
    $key = ['identity_id' => $this->shopper->id, 'kind' => 'saved', 'listing_id' => $retired->id];
    $other = Identity::create(['email' => 'other-favorites@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->delete($remove)->assertStatus(303);
    $this->get($base)->assertDontSee('Unavailable saves')->assertDontSee('Woven basket');
    $this->assertDatabaseHas('marketplace_product_preferences', $key);
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    if (getenv('FAVORITES_FIXTURES')) {
        $this->withVite();
    }
    $page = $this->get($base.'?view=saved')->assertOk()->assertSee('Unavailable saves')->assertSee('$24.00')
        ->assertViewHas('savedCount', 2)->assertDontSee('Private replacement sample')->assertDontSee('archived-place-mat');
    $retired->update(['status' => 'approved', 'title' => 'Olive place mat']);
    $this->get($base)->assertSee('Olive place mat')->assertDontSee('Unavailable saves')->assertViewHas('savedCount', 2);
    $retired->update(['status' => 'archived']);
    $this->delete($remove)->assertRedirect($base.'?view=saved#saved-products')->assertStatus(303);
    $this->delete($remove)->assertStatus(303);
    $this->assertDatabaseMissing('marketplace_product_preferences', $key);
    $after = $this->get($base.'?view=saved')->assertOk()->assertDontSee('Unavailable saves')->assertSee('Woven basket')->assertViewHas('savedCount', 1);
    if (getenv('FAVORITES_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/favorites-unavailable.html', $page->getContent());
        file_put_contents($dir.'/favorites-removed.html', $after->getContent());
    }
});

test('opens Top 8 from the community and adds exact approved makers without leaving the list', function () {
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $capture = getenv('FAVORITES_FIXTURES');
    $record = function (string $name, $page) use ($capture) {
        if ($capture) {
            $dir = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/favorites-'.$name.'.html', $page->getContent());
        }

        return $page;
    };
    if ($capture) {
        $this->withVite();
    }
    $base = $this->market.'/account/favorites';
    $list = $base.'?view=makers';
    $picker = $list.'&add=1';
    $signin = $this->market.'/account?role=customer&return_to=top-eight-add';
    $maker = favoriteMaker(1);
    $maker->update(['name' => 'Sage Studio', 'image_url' => '/images/marketplace/categories/ceramics.jpg']);
    $second = favoriteMaker(2);
    $second->update(['name' => 'Willow Lane', 'city' => 'Greenville', 'image_url' => '/images/marketplace/categories/handwoven.jpg']);
    $third = favoriteMaker(3);
    $third->update(['name' => 'Petal Row', 'image_url' => '/images/marketplace/categories/flowers.jpg']);
    $archived = favoriteMaker(4);
    $archived->update(['name' => 'Hidden shop', 'status' => 'suspended']);
    $send = $this->market.'/makers/'.$second->slug.'/top-eight';
    $add = ['action' => 'add', 'shared' => '0', 'from' => 'picker', 'maker_q' => 'Greenville'];
    $this->get($picker)->assertRedirect($signin);
    $this->post($send, $add)->assertForbidden();
    $this->assertDatabaseCount('marketplace_customer_top_eights', 0);
    IdentityFactor::create(['identity_id' => $this->shopper->id, 'version' => 1, 'password_hash' => Hash::make('picker-fixture-password')]);
    $this->get($signin)->assertOk()->assertSeeText('Sign in to get back to your Top 8.');
    $this->post($this->market.'/account/password', ['role' => 'customer', 'return_to' => 'top-eight-add',
        'email' => $this->shopper->email, 'password' => 'picker-fixture-password'])->assertRedirect($picker);
    $this->assertDatabaseCount('marketplace_customer_top_eights', 0);
    $this->post($this->market.'/makers/'.$maker->slug.'/top-eight', ['action' => 'add'])->assertRedirect();
    $listing = $maker->listings()->create(['title' => 'Breakfast bowl', 'slug' => 'breakfast-bowl', 'category' => 'Pottery',
        'description' => 'Oatmeal glaze', 'images' => [], 'price_cents' => 2400, 'status' => 'approved']);
    $this->post($this->market.'/products/'.$listing->slug.'/preferences/saved', ['selected' => true])->assertRedirect();
    $record('picker-network', $this->get($this->market.'/community/network')->assertOk()->assertSee($list));
    $this->get($base)->assertSeeText('Saved products')->assertDontSeeText('Your Top 8 makers');
    $page = $this->get($list)->assertOk()->assertSee($picker)->assertSeeText('Sage Studio');
    if ($capture && ($baseline = getenv('FAVORITES_BASELINE_VIEW'))) {
        $dir = storage_path('framework/testing/basket-review');
        $html = view()->file($baseline, $page->baseResponse->original->getData())->render();
        file_put_contents($dir.'/favorites-picker-before.html', $html);
    }
    $record('picker-list', $page);
    $this->post($this->market.'/makers/'.$second->slug.'/follow', ['following' => 1])->assertRedirect();
    $record('picker', $this->get($picker)->assertOk()->assertSeeInOrder(['Willow Lane', 'Petal Row'])
        ->assertDontSeeText('Sage Studio')->assertDontSeeText('Hidden shop'));
    $search = $picker.'&maker_q=Greenville';
    $record('picker-search', $this->get($search)->assertOk()->assertSeeText('Willow Lane')->assertDontSeeText('Petal Row'));
    $this->get($picker.'&maker_q=unknown')->assertOk()->assertSeeText('No makers match your search.');
    $this->post($this->market.'/makers/'.$archived->slug.'/top-eight', $add)->assertNotFound();
    $this->post($send, $add)->assertRedirect($search);
    $record('picker-added', $this->get($search)->assertOk()->assertSeeText('Added Willow Lane to your Top 8.')
        ->assertSeeText('No makers match your search.'));
    $record('picker-ranked', $this->get($list)->assertOk()->assertSeeInOrder(['Sage Studio', 'Willow Lane']));
    $this->post($send, $add)->assertRedirect($search);
    expect(CustomerTopEight::find($this->shopper->id)->maker_ids)->toBe([$maker->id, $second->id]);
    $this->post($this->market.'/account/top-eight/sharing', ['enabled' => true, 'view' => 'makers'])->assertRedirect($list);
    $record('picker-shared', $this->get($picker)->assertOk()->assertSeeText('Add to shared list')->assertSeeText('can notify the shop'));
    $sharedAdd = $this->market.'/makers/'.$third->slug.'/top-eight';
    $this->from($picker)->post($sharedAdd, [...$add, 'maker_q' => null])->assertSessionHasErrors('maker');
    $this->post($sharedAdd, [...$add, 'shared' => '1', 'maker_q' => null])->assertRedirect($picker);
    expect(CustomerTopEight::find($this->shopper->id)->maker_ids)->toBe([$maker->id, $second->id, $third->id]);

    foreach (range(5, 14) as $number) {
        favoriteMaker($number);
    }
    $firstPage = $picker.'&maker_q=Studio';
    $nextPage = $firstPage.'&makers_page=2';
    $this->get($firstPage)->assertOk()->assertSee($nextPage)->assertSeeText('Studio 10');
    $this->get($nextPage)->assertOk()->assertSeeText('Studio 9')->assertDontSeeText('Studio 10');
});

test('empty favorites offer public stocked finds without adding them until a shopper chooses', function () {
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $capture = getenv('FAVORITES_FIXTURES');
    if ($capture) {
        $this->withVite();
    }
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $base = $this->market.'/account/favorites';
    $samples = [
        'jewelry' => ['Bright Studio', 'Hammered earrings', 3600],
        'flowers' => ['Petal Row', 'Market bouquet', 1600],
        'handwoven' => ['Willow Lane', 'Woven basket', 2400],
        'ceramics' => ['Sage Studio', 'Speckled stoneware', 2800],
    ];
    foreach ($samples as $slug => [$name, $title, $price]) {
        $photo = '/images/marketplace/categories/'.$slug.'.jpg';
        $maker = Maker::create(['name' => $name, 'slug' => $slug, 'city' => 'Easley', 'story' => 'Handmade', 'status' => 'approved', 'image_url' => $photo]);
        $maker->listings()->create(['title' => $title, 'slug' => $slug, 'category' => 'Home', 'description' => $title, 'shipping' => true,
            'price_cents' => $price, 'stock_quantity' => 3, 'status' => 'approved', 'images' => [$photo]]);
    }
    foreach (['draft', 'sold', 'suspended'] as $i => $reason) {
        $other = favoriteMaker(9 + $i);
        if ($reason === 'suspended') {
            $other->update(['status' => 'suspended']);
        }
        $other->listings()->create(['title' => 'Hidden '.$reason, 'slug' => 'hidden-'.$reason, 'category' => 'Home', 'description' => 'Unavailable', 'shipping' => true,
            'price_cents' => 500, 'stock_quantity' => $reason === 'sold' ? 0 : 2, 'status' => $reason === 'draft' ? 'draft' : 'approved', 'images' => [$photo]]);
    }
    $page = $this->get($base)->assertOk()->assertSee('Speckled stoneware')->assertDontSee('Hidden sold')->assertDontSee('Hidden suspended')
        ->assertDontSee('Hidden draft')->assertViewHas('savedCount', 0)->assertViewHas('suggestions', fn ($items) => $items->count() === 4);
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
    if ($capture) {
        $dir = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/favorites-discover.html', $page->getContent());
        file_put_contents($dir.'/favorites-first-eight.html', $this->get($base.'?view=makers')->assertOk()->getContent());
    }
    $this->post($this->market.'/products/ceramics/preferences/saved', ['from' => 'favorites', 'selected' => 1])->assertRedirect($base.'?view=saved');
    $this->get($base)->assertOk()->assertViewHas('savedCount', 1)->assertSee('Speckled stoneware')->assertDontSee('Market bouquet');
    $this->get($base.'?view=liked')->assertOk()->assertSee('Like your first find');
    $this->post($this->market.'/products/flowers/preferences/liked', ['from' => 'favorites', 'selected' => 1])->assertRedirect($base.'?view=liked');
    $this->get($base.'?view=liked')->assertOk()->assertSee('Market bouquet')->assertDontSee('Speckled stoneware');
});
