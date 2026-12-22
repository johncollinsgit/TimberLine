<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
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

    $reply = ['action' => 'send', 'body' => 'Yes, it is food safe.', 'request_id' => (string) Str::uuid(), 'reply_to' => $message->id];
    $ordinary = MakerMessage::where('id', '!=', $message->id)->sole();
    $this->get($room.'?reply_to='.$message->id)->assertSeeText('Replying about')->assertSeeText('River bowl (Blue)');
    $this->post($room, [...$reply, 'reply_to' => $ordinary->id])->assertSessionHasErrors('body');
    $this->assertDatabaseCount('marketplace_maker_messages', 2);
    $this->post($room, $reply)->assertSessionHasNoErrors()->assertRedirect($room);
    $this->post($room, $reply)->assertRedirect($room);
    $this->assertDatabaseCount('marketplace_maker_messages', 3);

    ($this->asMember)($this->buyer)->post($this->account, $reply)->assertSessionHasErrors('reply_to');
    $questionUrl = $this->account.'?question='.$message->id;
    $this->get($this->account)->assertSeeText('View question')->assertSee($questionUrl.'#message-'.$message->id);
    ($this->asMember)($this->other)->get($questionUrl)->assertNotFound();
    foreach (range(1, 31) as $number) {
        MakerMessage::create([
            'conversation_id' => $message->conversation_id, 'from_maker' => true,
            'request_id' => (string) Str::uuid(), 'body' => 'Follow-up '.$number, 'created_at' => now(),
        ]);
    }
    ($this->asMember)($this->buyer)->get($this->account)->assertDontSeeText('Is this food safe?');
    $this->get($questionUrl)->assertOk()->assertSeeText('Original question')->assertSeeText('Is this food safe?')
        ->assertSeeText('River bowl (Blue)')->assertDontSeeText('From your alerts')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($this->account.'?question='.$ordinary->id)->assertDontSeeText('Original question');

    ($this->asMember)($this->other)->post($this->host.'/makers/'.$this->shop->slug.'/follow', ['following' => 1])->assertRedirect();
    $this->post($this->account, ['action' => 'send', 'body' => 'A different conversation', 'request_id' => (string) Str::uuid()])->assertRedirect();
    $this->get($questionUrl)->assertOk()->assertDontSeeText('Is this food safe?')->assertDontSeeText('Original question');
    $otherRoom = $this->host.'/maker/'.$this->shop->id.'/messages/'.MakerMessage::latest('id')->firstOrFail()->conversation_id;
    ($this->asMember)($this->owner)->post($otherRoom, $reply)->assertSessionHasErrors('body');
    Mail::assertNothingOutgoing();
});

it('opens the latest linked answer from each private product question across older pages', function () {
    config(['marketplace.basket_design_preview' => true]);
    if (getenv('MARKETPLACE_LINKED_REPLY_FIXTURES')) {
        $this->withVite();
    }
    $capture = function ($response, string $name): void {
        if (getenv('MARKETPLACE_LINKED_REPLY_FIXTURES')) {
            $directory = storage_path('framework/testing/marketplace-messages');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/linked-'.$name.'.html', $response->getContent());
        }
    };
    Store::create(['tenant_id' => Tenant::create(['name' => 'Test market', 'slug' => 'marketplace-test'])->id,
        'name' => 'Test market', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->listing->update(['images' => ['/images/marketplace/categories/ceramics.jpg']]);
    Storage::fake('marketplace_video')->put('renders/river.mp4', 'isolated render');
    $video = MakerVideo::create(['maker_id' => $this->shop->id, 'title' => 'Glazing a River Bowl', 'format' => 'short',
        'theme' => 'behind-the-scenes', 'source_path' => 'private/river.mp4', 'source_type' => 'video/mp4',
        'render_path' => 'renders/river.mp4', 'duration' => 20, 'status' => 'approved', 'publish_at' => now()->subHour(), 'revision' => 1]);
    $tag = $video->tags()->create(['product_key' => 'marketplace:'.$this->listing->id, 'label' => 'River bowl',
        'start_seconds' => 0, 'end_seconds' => 10]);
    $source = $video->id.':'.$video->revision.':'.$tag->id;
    $watch = $this->host.'/watch/'.$video->id;
    $watchUrl = $watch.'#clip-'.$video->id;
    $product = ['product' => $this->item['bring_item']];
    $previewUrl = $this->account.'?'.http_build_query($product);
    $ask = function (Identity $shopper, string $body, ?string $clip = null) use ($product, $previewUrl): MakerMessage {
        ($this->asMember)($shopper)->post($this->account, ['action' => 'follow_to_chat'] + $product)->assertRedirect($previewUrl);
        $stamp = $this->get($previewUrl)->assertOk()->viewData('question')['stamp'];
        $requestId = (string) Str::uuid();
        $this->post($this->account, ['action' => 'product_send', 'stamp' => $stamp, 'body' => $body, 'request_id' => $requestId, 'clip_source' => $clip] + $product)
            ->assertSessionHasNoErrors()->assertRedirect($this->account);

        return MakerMessage::where('request_id', $requestId)->sole();
    };
    $first = $ask($this->buyer, 'Is the blue glaze food safe?', $source);
    $second = $ask($this->buyer, 'How wide is the bowl?', $video->id.':1:999999');
    $questionUrl = fn (MakerMessage $question) => $this->account.'?question='.$question->id;
    $answerUrl = fn (MakerMessage $answer) => $this->account.'?reply='.$answer->id;
    $capture($this->get($questionUrl($first))->assertOk()->assertSeeText('Original question')->assertDontSeeText('View latest reply'), 'before');

    $answer = function (MakerMessage $question, string $body): MakerMessage {
        $room = $this->host.'/maker/'.$this->shop->id.'/messages/'.$question->conversation_id;
        $requestId = (string) Str::uuid();
        ($this->asMember)($this->owner)->post($room, ['action' => 'send', 'reply_to' => $question->id, 'request_id' => $requestId, 'body' => $body])
            ->assertSessionHasNoErrors()->assertRedirect($room);

        return MakerMessage::where('request_id', $requestId)->sole();
    };
    $earlier = $answer($first, 'Yes, the blue glaze is food safe.');
    $size = $answer($second, 'The bowl is seven inches wide.');
    $latest = $answer($first, 'The blue glaze is food safe and dishwasher safe.');
    $unrelated = $answer($ask($this->other, 'Is this available?'), 'A different shopper’s answer.');
    foreach (range(1, 31) as $number) {
        MakerMessage::create(['conversation_id' => $first->conversation_id, 'from_maker' => true,
            'request_id' => (string) Str::uuid(), 'body' => 'Later note '.$number, 'created_at' => now()]);
    }

    $unread = fn () => app(MarketplaceNotifications::class)->inbox($this->buyer)->where('kind', 'shopper_chat')->whereNull('read_at')->count();
    expect($unread())->toBe(3);
    ($this->asMember)($this->buyer);
    $this->get($answerUrl($unrelated))->assertOk()->assertSeeText('That reply is no longer available.')->assertDontSeeText('A different shopper’s answer.');
    expect($unread())->toBe(3);
    $question = $this->get($questionUrl($first))->assertOk()->assertSee($answerUrl($latest).'#message-'.$latest->id, false)
        ->assertSee($answerUrl($size).'#message-'.$size->id, false)->assertDontSee($answerUrl($earlier).'#message-'.$earlier->id, false);
    expect($question->viewData('latestReplies'))->toBe([$first->id => $latest->id, $second->id => $size->id]);
    expect($question->viewData('messages')->currentPage())->toBeGreaterThan(1);
    $capture($question, 'question');
    expect($unread())->toBe(3);

    $reply = $this->get($answerUrl($latest))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSeeText('Reply to your question')->assertSeeText($latest->body)->assertDontSeeText('Back to alerts')
        ->assertSee($watchUrl)->assertSeeText('Watch original Short');
    expect($reply->viewData('focused'))->toBe($latest->id);
    expect($unread())->toBe(2);
    $capture($reply, 'answer');
    $alert = $this->host.'/account/notifications/'.hash('sha256', 'shopper_chat:'.$latest->id).'/message';
    $alertDestination = $this->post($alert, ['messages' => 1, 'page' => 2])->assertStatus(303)->headers->get('Location');
    $capture($this->get($alertDestination)->assertOk()->assertSeeText('Back to alerts')->assertSee($watchUrl), 'alert-answer');
    $capture($this->get($watch)->assertOk()->assertSeeText('Glazing a River Bowl')->assertDontSeeText($latest->body), 'watch');
    $this->get($answerUrl($size))->assertOk()->assertSeeText($size->body)->assertSee($questionUrl($second).'#message-'.$second->id, false)
        ->assertDontSeeText('Watch original Short');
    expect($unread())->toBe(1);

    $title = $this->listing->title;
    $this->listing->update(['title' => 'Renamed river bowl']);
    $renamed = $this->get($alertDestination)->assertOk()->assertSeeText('River bowl (Blue)')
        ->assertDontSeeText('Renamed river bowl')->assertSee($watchUrl, false);
    $capture($renamed, 'renamed-item');
    $this->listing->update(['status' => 'draft']);
    $this->get($alertDestination)->assertOk()->assertSeeText($latest->body)->assertDontSeeText('Watch original Short');
    $this->listing->update(['title' => $title, 'status' => 'active']);

    $video->update(['revision' => 2]);
    $capture($this->get($alertDestination)->assertOk()->assertSeeText($latest->body)->assertDontSeeText('Watch original Short'), 'answer-without-video');
    $video->update(['revision' => 1]);
    $tag->update(['active' => false]);
    $this->get($alertDestination)->assertOk()->assertSeeText($latest->body)->assertDontSeeText('Watch original Short');
    $tag->update(['active' => true]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id,
        'high_id' => $this->buyer->id, 'low_blocked' => true]);
    $this->get($alertDestination)->assertOk()->assertDontSeeText('Watch original Short');
    DB::table('marketplace_friendships')->delete();
    ($this->asMember)($this->owner)->get($this->host.'/maker/'.$this->shop->id.'/messages/'.$first->conversation_id)
        ->assertOk()->assertDontSeeText('Watch original Short');
    ($this->asMember)($this->buyer);

    $latest->delete();
    $this->get($answerUrl($latest))->assertOk()->assertSeeText('That reply is no longer available.');
    $this->get($questionUrl($first))->assertOk()->assertSee($answerUrl($earlier).'#message-'.$earlier->id, false);
    expect($unread())->toBe(1);
    Mail::assertNothingOutgoing();
    Http::assertNothingSent();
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
