<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'shopify']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Mail::fake();
    Http::preventStrayRequests();
    $this->host = 'https://marketsandmakers.test';
    $this->shop = Maker::create(['name' => 'River Studio', 'slug' => 'river-studio', 'status' => 'approved', 'city' => 'Greenville', 'story' => 'Studio pottery']);
    $member = fn ($name) => Identity::create(['email' => $name.'@example.test', 'name' => 'Private '.$name, 'active' => true]);
    $this->owner = $member('owner');
    $this->buyer = $member('buyer');
    $this->other = $member('other');
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->asMember = fn ($who) => $this->withSession(['marketplace_identity' => $who->id]);
    $this->listing = Listing::create(['maker_id' => $this->shop->id, 'slug' => 'river-bowl', 'title' => 'River bowl', 'variant_label' => 'Blue', 'category' => 'Pottery', 'description' => 'Hand thrown', 'images' => [], 'price_cents' => 1500, 'stock_quantity' => 3, 'status' => 'approved']);
    $this->market = Market::create(['name' => 'River Fair', 'slug' => 'river-fair', 'address' => 'Fair Road', 'created_by' => 1, 'timezone' => 'America/New_York', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'status' => 'published']);
    $this->market->makers()->attach($this->shop, ['status' => 'approved']);
    $this->item = ['bring_item' => 'listing:'.$this->listing->id, 'bring_market' => $this->market->id];
    $this->account = $this->host.'/account/makers/'.$this->shop->id.'/messages';
    $this->review = $this->account.'?'.http_build_query($this->item);
    $this->product = $this->host.'/products/'.$this->listing->slug;
    $this->draft = function () {
        ($this->asMember)($this->buyer)->post($this->account, ['action' => 'market_follow', ...$this->item])
            ->assertSessionHasNoErrors()->assertRedirect($this->review);
        $review = $this->get($this->review)->assertOk()->assertSeeText('Review your request')->assertSeeText('Send private request');

        return ['action' => 'market_send', 'request_id' => (string) Str::uuid(), 'stamp' => $review->viewData('marketRequest')['stamp'], ...$this->item];
    };
});

it('requires explicit review and send, and delivers one private question without an order', function () {
    $this->get($this->product)->assertOk()->assertSeeText('Bring it to market')->assertSeeText('return here and refresh')->assertDontSee('name="bring_market"', false);
    $this->get($this->review)->assertForbidden();
    ($this->asMember)($this->buyer)->get($this->product)->assertOk()->assertSeeText('Follow and review request');
    $this->get($this->review)->assertNotFound();
    $request = ($this->draft)();
    $this->get($this->product)->assertSeeText('Review request')->assertDontSeeText('Follow and review request');
    $this->assertDatabaseCount('marketplace_maker_conversations', 0);
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $request += ['note' => 'Can I see the glaze?', 'body' => 'Ignore this forged message'];
    $this->post($this->account, $request)->assertSessionHasNoErrors()->assertRedirect($this->account);
    $this->post($this->account, $request)->assertSessionHasNoErrors()->assertRedirect($this->account);
    $text = MakerMessage::sole()->body;
    expect($text)->toContain('River bowl (Blue)', 'River Fair', $this->market->dateLabel(), $request['note'])->not->toContain($request['body'])
        ->and($this->listing->fresh()->stock_quantity)->toBe(3)
        ->and(DB::table('marketplace_maker_messages')->value('body'))->not->toContain($request['note']);
    $id = DB::table('marketplace_maker_conversations')->sole()->id;
    $room = $this->host.'/maker/'.$this->shop->id.'/messages/'.$id;
    ($this->asMember)($this->other)->get($room)->assertForbidden();
    ($this->asMember)($this->owner)->get($room)->assertOk()->assertSeeText($request['note'])->assertDontSeeText($this->buyer->email)->assertDontSeeText('Private buyer')
        ->assertSee($this->product)->assertSeeText('View product')->assertSee('15.00');
    $this->assertDatabaseCount('marketplace_orders', 0);
    $this->assertDatabaseCount('marketplace_checkouts', 0);
    Mail::assertNothingSent();
});

it('lets a follower choose among confirmed events without mixing makers or substituting another event', function () {
    $second = $this->market->replicate()->fill(['name' => 'Pine Fair', 'slug' => 'pine-fair', 'starts_at' => now()->addDays(5), 'ends_at' => now()->addDays(6)]);
    $second->save();
    $second->makers()->attach($this->shop, ['status' => 'approved']);
    $other = $this->shop->replicate()->fill(['name' => 'The other shop', 'slug' => 'other-shop']);
    $other->save();
    $second->makers()->attach($other, ['status' => 'approved']);
    ($this->asMember)($this->buyer)->post($this->host.'/account/makers/'.$other->id.'/messages', [
        ...$this->item, 'action' => 'market_follow', 'bring_market' => $second->id,
    ])->assertSessionHasErrors('bring_market');
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    $request = ($this->draft)();
    $this->get($this->product)->assertSeeTextInOrder(['Where would you like to meet?', 'River Fair', 'Pine Fair', 'Review request']);
    $this->post($this->account, [...$request, 'bring_market' => $second->id])->assertSessionHasErrors('bring_market');
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $review = $this->get($this->account.'?'.http_build_query([...$this->item, 'bring_market' => $second->id]))
        ->assertOk()->assertSeeText('Pine Fair')->assertDontSeeText('River Fair');
    $this->post($this->account, [...$request, 'bring_market' => $second->id, 'stamp' => $review->viewData('marketRequest')['stamp']])
        ->assertSessionHasNoErrors();
    expect(MakerMessage::sole()->body)->toContain('Pine Fair')->not->toContain('River Fair');
});

it('only offers future published appearances with confirmed attendance to people outside the shop', function () {
    ($this->asMember)($this->owner)->get($this->product)->assertDontSeeText('Bring it to market');
    $this->post($this->account, ['action' => 'market_follow', ...$this->item])->assertSessionHasErrors('bring_market');
    ($this->asMember)($this->buyer);
    foreach ([
        ['starts_at' => now()->subDay()],
        ['status' => 'draft'],
        ['superseded_by_market_id' => $this->market->id],
        ['ends_at' => now()],
    ] as $attributes) {
        $this->market->update($attributes);
        $this->get($this->product)->assertOk()->assertDontSeeText('Bring it to market');
        $this->post($this->account, ['action' => 'market_follow', ...$this->item])->assertSessionHasErrors('bring_market');
        $this->market->update(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'status' => 'published', 'superseded_by_market_id' => null]);
    }
    $this->market->makers()->updateExistingPivot($this->shop->id, ['status' => 'pending']);
    $this->get($this->product)->assertDontSeeText('Bring it to market');
    $this->post($this->account, ['action' => 'market_follow', ...$this->item])->assertSessionHasErrors('bring_market');
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
});

it('rechecks eligibility, shopper, exact product and schedule after review', function () {
    $request = ($this->draft)();
    ($this->asMember)($this->other)->post($this->account, $request)->assertSessionHasErrors('bring_market');
    ($this->asMember)($this->buyer)->post($this->account, [...$request, 'stamp' => ''])->assertSessionHasErrors('stamp');
    $this->post($this->account, ['note' => str_repeat('a', 601), ...$request])->assertSessionHasErrors('note');
    $this->market->update(['address' => 'A different street']);
    $this->post($this->account, $request)->assertSessionHasErrors('bring_market');
    $this->market->update(['address' => 'Fair Road']);
    $this->listing->update(['variant_label' => 'Pink']);
    $this->post($this->account, $request)->assertSessionHasErrors('bring_market');
    $this->listing->update(['variant_label' => 'Blue', 'status' => 'draft']);
    $this->post($this->account, $request)->assertSessionHasErrors('bring_market');
    $this->listing->update(['status' => 'approved']);
    $this->market->makers()->detach($this->shop);
    $this->post($this->account, $request)->assertSessionHasErrors('bring_market');
    $this->get($this->review)->assertSeeText('This item or market is no longer available.')->assertDontSeeText('Send private request');
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
});

it('respects a stopped conversation on both the product page and previously reviewed form', function () {
    $request = ($this->draft)();
    $this->post($this->account, ['action' => 'send', 'body' => 'First question', 'request_id' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $this->post($this->account, ['action' => 'stop'])->assertSessionHasNoErrors();
    $this->get($this->product)->assertSeeText('This conversation is closed.')->assertDontSeeText('Review request');
    $this->post($this->account, $request)->assertSessionHasErrors('body');
    $this->assertDatabaseCount('marketplace_maker_messages', 1);
});

it('also lets a shopper review a maker’s eligible editorial product without automatically sending anything', function () {
    $this->shop->update(['slug' => 'modern-forestry-nmeiji']);
    $this->item['bring_item'] = 'good:christmas-garland';
    $this->review = $this->account.'?'.http_build_query($this->item);
    ($this->asMember)($this->buyer)->get($this->host.'/shop/goods/modern-forestry-nmeiji/christmas-garland')->assertOk()
        ->assertSee('good:christmas-garland')->assertSeeText('Bring it to market');
    ($this->draft)();
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
});

it('keeps the selected product and price on the exact question after reload without inferring from ordinary text', function () {
    $directory = storage_path('framework/testing/marketplace-messages');
    if (getenv('MARKETPLACE_MESSAGE_FIXTURES') === '1') {
        $this->withVite();
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    }
    Store::create(['tenant_id' => Tenant::create(['name' => 'Test market', 'slug' => 'marketplace-test'])->id, 'name' => 'Test market', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $photo = '/images/marketplace/categories/ceramics.jpg';
    $this->listing->update(['images' => [$photo]]);
    $this->market->makers()->detach();
    $query = ['product' => $this->item['bring_item']];
    $link = $this->account.'?'.http_build_query($query);
    ($this->asMember)($this->buyer)->get($this->product)->assertOk()->assertSee('Follow &amp; ask about this item', false);
    $this->post($this->account, ['action' => 'follow_to_chat', ...$query])->assertRedirect($link);
    $preview = $this->get($link)->assertOk()->assertSeeText('River bowl (Blue)')->assertSee($photo)->assertSee('15.00')->assertSeeText('Send question');
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $request = [...$query, 'stamp' => $preview->viewData('question')['stamp'], 'action' => 'product_send', 'request_id' => (string) Str::uuid(),
        'body' => 'Is this food safe?', 'quantity' => 3, 'price_cents' => 1, 'image_url' => 'https://example.test/private.png'];
    $this->post($this->account, [...$request, 'quantity' => 0])->assertSessionHasErrors('quantity');
    $this->post($this->account, $request)->assertSessionHasNoErrors()->assertRedirect($this->account);
    $this->post($this->account, $request)->assertSessionHasNoErrors();
    $message = MakerMessage::sole();
    $this->assertDatabaseCount('marketplace_orders', 0);
    expect(DB::table('marketplace_operations')->where('kind', 'maker_message_product')->sole()->payload)->not->toContain('River bowl', $query['product']);
    $this->post($this->account, ['action' => 'send', 'request_id' => (string) Str::uuid(), 'body' => 'River bowl (Blue)', ...$query])->assertRedirect();
    $this->listing->update(['price_cents' => 2400]);
    $response = $this->get($this->account)->assertOk()->assertSee($photo)->assertSee('15.00')->assertDontSee('24.00')
        ->assertSeeText('Asking about 3')->assertDontSee('private.png')->assertSee('message-'.$message->id);
    expect(substr_count($response->getContent(), 'View product'))->toBe(1);
    $room = $this->host.'/maker/'.$this->shop->id.'/messages/'.$message->conversation_id;
    ($this->asMember)($this->other)->get($room)->assertForbidden();
    ($this->asMember)($this->owner);
    if (getenv('MARKETPLACE_MESSAGE_FIXTURES') === '1') {
        file_put_contents($directory.'/ask.html', $preview->getContent());
        file_put_contents($directory.'/shopper.html', $response->getContent());
        file_put_contents($directory.'/notifications.html', $this->get($this->host.'/account/notifications')->assertOk()->getContent());
    }
    $shop = $this->get($room)->assertOk()->assertSee($photo)->assertSeeText('Is this food safe?')->assertDontSee($this->buyer->email);
    if (getenv('MARKETPLACE_MESSAGE_FIXTURES') === '1') {
        file_put_contents($directory.'/owner.html', $shop->getContent());
    }
    $this->listing->update(['status' => 'pending']);
    $this->get($room)->assertOk()->assertSeeText('River bowl (Blue)')->assertDontSee($photo)->assertDontSeeText('View product');
    Mail::assertNothingOutgoing();
});

it('rejects swapped makers, changed prices, closed threads and stale product forms', function () {
    $copy = $this->listing->replicate();
    $copy->maker_id = Maker::create(['name' => 'Other shop', 'slug' => 'other-shop', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Other pottery'])->id;
    $copy->slug = 'another-bowl';
    $copy->save();
    $query = ['product' => $this->item['bring_item']];
    $link = $this->account.'?'.http_build_query($query);
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'follow_to_chat', 'product' => 'listing:'.$copy->id])->assertNotFound();
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    $this->post($this->account, ['action' => 'follow_to_chat', ...$query])->assertRedirect();
    $request = [...$query, 'stamp' => $this->get($link)->viewData('question')['stamp'], 'action' => 'product_send', 'request_id' => (string) Str::uuid(), 'body' => 'Is this available?'];
    ($this->asMember)($this->other)->post($this->account, $request)->assertSessionHasErrors('product');
    ($this->asMember)($this->buyer)->post($this->account, [...$request, 'product' => 'listing:'.$copy->id])->assertSessionHasErrors('product');
    $this->listing->update(['price_cents' => 3100]);
    $this->post($this->account, $request)->assertSessionHasErrors('product');
    $this->listing->update(['price_cents' => 1500]);
    $this->post($this->account, ['action' => 'invite'])->assertRedirect();
    $this->post($this->account, ['action' => 'stop'])->assertRedirect();
    $this->get($link)->assertNotFound();
    $this->post($this->account, $request)->assertSessionHasErrors('body');
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    Mail::assertNothingOutgoing();
});

it('keeps a private Shopify question on the chosen finish and returns both people to the notified message', function () {
    $tenant = Tenant::create(['name' => 'River shop', 'slug' => 'river-shop']);
    $this->shop->update(['tenant_id' => $tenant->id]);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Test market', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $store = \App\Models\ShopifyStore::create(['tenant_id' => $tenant->id, 'shop_domain' => 'river.myshopify.com',
        'store_key' => 'river', 'store_role' => 'retail', 'installed_at' => now(), 'access_token' => 'synthetic']);
    $make = function ($finish, $id, $price) use ($store) {
        return \App\Models\Marketplace\ChannelVariant::create(['maker_id' => $this->shop->id, 'shopify_store_id' => $store->id,
            'shop_domain' => $store->shop_domain, 'product_id' => '100024', 'variant_id' => (string) $id, 'inventory_item_id' => '7'.$id,
            'title' => 'Stoneware cup', 'checked_at' => now(), 'visible' => true,
            'snapshot' => ['option' => $finish, 'price_cents' => $price, 'available' => true,
                'stock' => 73381, 'photo' => '/images/marketplace/categories/ceramics.jpg']]);
    };
    $oat = $make('Oat', 926171, 2400);
    $moss = $make('Moss', 926172, 2800);
    $this->mock(\App\Services\Marketplace\ShopifySelectedCatalog::class)->shouldReceive('refresh');
    $url = $this->host.'/shop/store/';
    $product = $url.$moss->id;
    $key = 'selection:'.$moss->id;
    $link = $this->account.'?'.http_build_query(['product' => $key]);
    $capture = function ($response, $name) {
        if (getenv('OPTION_CHAT_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/option-chat-'.$name.'.html', $response->getContent());
        }
    };
    if (getenv('OPTION_CHAT_FIXTURES')) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
    ($this->asMember)($this->owner)->get($product)->assertDontSee('follow_to_chat');
    ($this->asMember)($this->buyer);
    $capture($this->get($url.$oat->id)->assertOk(), 'oat');
    $page = $this->get($product)->assertOk();
    $capture($page, 'moss');
    $page->assertSee('follow_to_chat')->assertSee('value="'.$key.'"', false);
    $follow = ['action' => 'follow_to_chat', 'product' => $key];
    $moss->update(['checked_at' => now()->subHours(2)]);
    $this->post($this->account, $follow)->assertRedirect($this->host.'/makers/river-studio?section=products');
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    $moss->update(['checked_at' => now()]);
    $this->post($this->account, $follow)->assertRedirect($link);
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $capture($this->get($product)->assertSeeText('Ask privately')->assertSee('value="'.$key.'"', false), 'following');
    $preview = $this->get($link)->assertOk()->assertSeeText('Stoneware cup (Moss)')->assertSee('28.00')->assertSee($product)
        ->assertDontSee('926172')->assertDontSee('73381')->assertDontSee('river.myshopify.com');
    $capture($preview, 'ask');
    $question = ['product' => $key, 'stamp' => $preview->viewData('question')['stamp'], 'action' => 'product_send',
        'request_id' => (string) Str::uuid(), 'body' => 'Is the Moss glaze dishwasher safe?', 'quantity' => 2];
    $this->post($this->account, [...$question, 'product' => 'selection:'.$oat->id])->assertSessionHasErrors('product');
    $moss->update(['snapshot' => [...$moss->snapshot, 'price_cents' => 2900]]);
    $this->from($link)->post($this->account, $question)->assertSessionHasErrors('product');
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $updated = $this->get($link)->assertSee('29.00')->assertSeeText($question['body']);
    $capture($updated, 'updated');
    $question['stamp'] = $updated->viewData('question')['stamp'];
    $this->post($this->account, $question)->assertRedirect($this->account);
    $this->post($this->account, $question)->assertRedirect($this->account);
    $message = MakerMessage::sole();
    $room = $this->host.'/maker/'.$this->shop->id.'/messages/'.$message->conversation_id;
    $notices = $this->host.'/account/notifications';
    ($this->asMember)($this->other)->get($room.'?message='.$message->id)->assertForbidden();
    ($this->asMember)($this->owner)->get($notices)->assertSee($room.'?message='.$message->id.'#message-'.$message->id)
        ->assertDontSeeText($question['body']);
    $capture($this->get($room.'?message='.$message->id)->assertSeeText($question['body'])->assertSeeText('Stoneware cup (Moss)')
        ->assertSee($product)->assertDontSeeText('Private buyer')->assertDontSee($this->buyer->email), 'owner');
    $answer = 'Yes, both cups can go on the top rack.';
    $this->post($room, ['action' => 'send', 'request_id' => (string) Str::uuid(), 'body' => $answer])->assertRedirect($room);
    $reply = MakerMessage::where('from_maker', true)->sole();
    $target = $this->account.'?message='.$reply->id;
    ($this->asMember)($this->buyer);
    $capture($this->get($notices)->assertSee($target.'#message-'.$reply->id)->assertDontSeeText($answer), 'notices');
    foreach (range(1, 31) as $i) {
        MakerMessage::create(['conversation_id' => $message->conversation_id, 'from_maker' => false,
            'request_id' => (string) Str::uuid(), 'body' => 'Later question '.$i, 'created_at' => now()]);
    }
    $this->get($this->account)->assertDontSeeText($answer);
    $this->get($this->account.'?message=99999')->assertOk()->assertDontSeeText($answer);
    $this->get($this->account.'?message='.$message->id)->assertOk()->assertSeeText($question['body']);
    $capture($this->get($target)->assertOk()->assertSeeText($answer)->assertSeeText($question['body'])->assertSeeText('Newer messages')
        ->assertSee('message-'.$reply->id)->assertSee('29.00'), 'reply');
    $moss->update(['snapshot' => [...$moss->snapshot, 'available' => false]]);
    $this->get($target)->assertSeeText($answer)->assertSeeText('Stoneware cup (Moss)')->assertDontSee($product);
    $this->get($link)->assertOk()->assertSeeText('Shop River Studio')->assertDontSeeText('Send question');
    $this->post($this->account, ['action' => 'stop'])->assertRedirect();
    $this->get($link)->assertNotFound();
    $this->get($url.$oat->id)->assertDontSeeText('Ask privately')->assertDontSee('follow_to_chat');
    $this->assertDatabaseCount('marketplace_orders', 0);
    Mail::assertNothingOutgoing();
    Http::assertNothingSent();
});
