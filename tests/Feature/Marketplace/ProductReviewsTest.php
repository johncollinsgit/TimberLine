<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\ProductReview;
use App\Models\Marketplace\ProductReviewReport;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['app.url' => 'https://app.reviews.test', 'marketplace.operator_user_ids' => [$this->operator->id],
        'marketplace.basket_design_preview' => true, 'marketplace.product_reviews' => true, 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'feedback.market.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
    Queue::fake();

    $this->buyer = Identity::create(['email' => 'private-buyer@example.test', 'active' => true]);
    $this->vendor = Identity::create(['email' => 'vendor@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Sage Studio', 'slug' => 'sage-studio', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Local pottery']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->vendor->id, 'role' => 'owner', 'active' => true]);
    $this->order = Order::create(['checkout_id' => 1, 'identity_id' => $this->buyer->id, 'number' => 'MM-PRIVATE',
        'provider_order_gid' => 'fixture-123', 'customer' => ['email' => $this->buyer->email], 'email_hash' => hash('sha256', $this->buyer->email),
        'group_key' => 'shipping', 'total_cents' => 2000, 'merchandise_cents' => 2000, 'status' => 'paid', 'test_mode' => false, 'shipping_allocated_at' => now()]);
    $this->line = $this->order->lines()->create(['maker_id' => $this->maker->id, 'listing_id' => 1, 'provider_line_gid' => 'fixture-1', 'title' => 'Green mug',
        'quantity' => 2, 'unit_price_cents' => 1000, 'maker_unit_cents' => 925, 'rate_id' => 1, 'fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $this->base = 'https://feedback.market.test';
    $this->receipt = $this->base.'/account/orders/'.$this->order->id;
    $this->answer = $this->receipt.'/feedback/'.$this->maker->id;
    $this->product = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'cup', 'title' => 'Speckled stoneware cup',
        'category' => 'Pottery', 'status' => 'approved', 'stock_quantity' => 8, 'price_cents' => 1000, 'description' => 'Thrown by hand in Easley.',
        'images' => ['/images/marketplace/categories/ceramics.jpg'], 'shipping' => true]);
    $this->line->update(['listing_id' => $this->product->id, 'title' => $this->product->title]);
    $checkout = \App\Models\Marketplace\Checkout::create([
        'uuid' => Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
        'group_key' => 'pickup:4', 'status' => 'paid', 'snapshot' => ['lines' => [[
            'listing_id' => $this->product->id, 'maker_id' => $this->maker->id, 'images' => $this->product->images,
        ]]], 'expires_at' => now()->addDay(),
    ]);
    $this->order->update(['checkout_id' => $checkout->id, 'group_key' => 'pickup:4', 'number' => 'MB-1042',
        'fulfillment_details' => ['pickup' => ['name' => 'Spring Market', 'address' => 'Downtown Easley']]]);
    $this->url = $this->receipt.'/lines/'.$this->line->id.'/review';
    $this->shop = $this->base.'/products/cup';
    $this->queue = 'https://app.reviews.test/marketplace/operations/community';
    $this->decide = fn () => $this->queue.'/product-reviews/'.ProductReview::sole()->id;
    $this->revision = fn () => ['revision' => ProductReview::sole()->latestDecision?->id ?? 0];
    $this->payload = ['rating' => 1, 'body' => 'The handle was too small for me.', 'public_review' => '1'];
    $this->asBuyer = ['marketplace_identity' => $this->buyer->id];
});

test('a shopper can review a collected item separately from private feedback and withdraw it', function (): void {
    $save = function ($key, $response) {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/review-'.$key.'.html', $response->getContent());
        }
    };
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->withSession($this->asBuyer);
    config(['marketplace.product_reviews' => false]);
    $save('before', $this->get($this->receipt)->assertOk()->assertDontSee('Review item'));
    $this->get($this->url)->assertNotFound();
    $this->post($this->url, $this->payload)->assertNotFound();
    config(['marketplace.product_reviews' => true]);
    $save('receipt', $this->get($this->receipt)->assertOk()->assertSee('Review item')->assertSee('Report a problem'));
    $save('form', $this->get($this->url)->assertOk()->assertSee('Any rating earns one private stamp')->assertSee('Submit public review'));
    $this->post($this->answer, ['answer' => 'no'])->assertRedirect();
    expect(ProductReview::count())->toBe(0);
    foreach (range(1, 2) as $attempt) {
        $this->post($this->url, $this->payload + ['status' => 'published', 'identity_id' => $this->vendor->id])
            ->assertRedirect($this->url);
    }
    $review = ProductReview::sole();
    expect($review->identity_id)->toBe($this->buyer->id)->and($review->status)->toBe('pending');
    $this->postJson($this->url, ['rating' => 5] + $this->payload)->assertUnprocessable();
    $save('pending', $this->get($this->url)->assertOk()->assertSee('Awaiting moderation')->assertDontSee('stamp earned'));
    $this->get($this->shop)->assertOk()->assertDontSee($review->body);
    $this->actingAs($this->operator)->get($this->queue)->assertOk()->assertSee($review->body);
    $this->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertConflict();
    $this->withSession($this->asBuyer);
    $save('published', $this->get($this->url)->assertOk()->assertSee('Review stamp earned')->assertSee('View my public review')->assertSee('?review='.$review->id.'#product-review-'.$review->id));
    $page = $this->get($this->receipt)->assertOk()->assertSee('Your review')->assertSee('Remove answer');
    expect(substr_count($page->getContent(), 'Review stamp earned'))->toBe(1);
    $save('product', $this->get($this->shop)->assertOk()->assertSee($review->body)->assertSee('1 out of 5 stars')
        ->assertSee('Reviews earn a private stamp for any rating')->assertDontSee('Would you buy again?'));
    $manage = $this->base.'/account/reviews/'.$review->id;
    $this->get($manage)->assertRedirect($this->url);
    $this->post($this->base.'/product-reviews/'.$review->id.'/report', ['reason' => 'spam'])->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->vendor->id]);
    $this->get($manage)->assertNotFound();
    $save('other', $this->get($this->shop)->assertOk()->assertSee('Report review')->assertDontSee('Manage my review'));
    $this->flushSession();
    $this->get($manage)->assertRedirect($this->base.'/account?role=customer&return_to=reviewed-'.$review->id);
    $this->getJson($manage)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->vendor->id])
        ->get($this->base.'/account?role=customer&return_to=reviewed-'.$review->id)->assertRedirect($this->base.'/account/orders');
    $this->withSession($this->asBuyer)
        ->get($this->base.'/account?role=customer&return_to=reviewed-'.$review->id)->assertRedirect($this->url);
    $this->flushSession();
    $this->get($this->shop)->assertOk()->assertSee($review->body)->assertDontSee('Manage my review')->assertDontSee('MB-1042')->assertDontSee($this->buyer->email);
    $this->line->update(['refunded_quantity' => 2]);
    $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()->assertDontSee('Review stamp earned')->assertSee('Your review');
    $this->get($this->shop)->assertOk()->assertSee($review->body);
    $save('refunded', $this->get($this->url)->assertOk()->assertDontSee('Review stamp earned')->assertSee('No stamp for a fully refunded item'));
    $this->get($this->shop)->assertDontSee('fully refunded')->assertDontSee('MB-1042')->assertSee('Manage my review')->assertDontSee('Report review');
    $this->delete($this->url)->assertRedirect($this->receipt);
    $this->get($manage)->assertNotFound();
    $this->get($this->shop)->assertOk()->assertDontSee($review->body);
    expect($review->fresh()->body)->toBeNull()->and(Operation::where('kind', 'mm_order_feedback')->sole()->payload['answer'])->toBe('no');
});

test('review decision notices return the verified buyer to the exact purchase', function (): void {
    Mail::fake();
    if (getenv('REVIEW_DECISION_FIXTURES')) {
        $this->withVite();
    }
    $save = function (string $name, $response): void {
        if (getenv('REVIEW_DECISION_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/review-decision-'.$name.'.html', $response->getContent());
        }
    };

    $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect($this->url);
    $notices = DB::table('marketplace_customer_notifications')->where('kind', 'product_review_decision');
    expect($notices->count())->toBe(0);
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertConflict();
    $review = ProductReview::sole();
    $notice = $notices->sole();
    expect($notice->identity_id)->toBe($this->buyer->id)->and($notice->subject_id)->toBe($review->id)
        ->and($notice->maker_id)->toBeNull()->and($notice->read_at)->toBeNull();
    $notifications = $this->base.'/account/notifications';
    $open = $notifications.'/'.$notice->event_key.'/review';
    // Export the shopper’s inbox independently of the operator’s confirmation flash.
    session()->forget('status');
    config(['marketplace.product_reviews' => false]);
    $save('before', $this->get($notifications)->assertOk()->assertDontSee($open));
    config(['marketplace.product_reviews' => true]);
    $save('notifications', $this->get($notifications)->assertOk()->assertSeeText('Your review was approved.')
        ->assertSeeText($this->product->title)->assertSee('/images/marketplace/categories/ceramics.jpg')->assertSee($open)
        ->assertDontSee($review->body)->assertDontSee($this->order->number)->assertDontSee($this->buyer->email));
    $this->get($notifications.'?messages=1')->assertOk()->assertDontSeeText('View my review');
    $this->getJson($notifications.'/counts')->assertJson(['total' => 1, 'chats' => 0]);

    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($notifications)->assertOk()->assertDontSee($open);
    $this->post($open)->assertRedirect($notifications);
    expect($notices->sole()->read_at)->toBeNull();
    $this->withSession($this->asBuyer);
    $this->order->update(['email_hash' => hash('sha256', 'changed@example.test')]);
    $this->get($notifications)->assertOk()->assertDontSee($open);
    $this->post($open)->assertRedirect($notifications);
    $this->order->update(['email_hash' => hash('sha256', $this->buyer->email)]);
    config(['marketplace.product_reviews' => false]);
    $this->get($notifications)->assertOk()->assertDontSee($open);
    $this->post($open)->assertRedirect($notifications);
    config(['marketplace.product_reviews' => true]);
    expect($notices->sole()->read_at)->toBeNull();

    $this->post($open, ['line' => 999, 'order' => 999])->assertStatus(303)->assertRedirect($this->url);
    expect($notices->sole()->read_at)->not->toBeNull();
    $this->getJson($notifications.'/counts')->assertJson(['total' => 0]);
    $this->post($open, ['page' => 0])->assertSessionHasErrors('page');
    $this->post($open, ['page' => 3])->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSee($notifications.'?page=3#review-notice-'.$notice->event_key);
    $this->get($this->url)->assertOk()->assertDontSeeText('Back to alerts');
    $this->post($open, ['page' => 1])->assertRedirect($this->url);
    $save('review', $this->get($this->url)->assertOk()->assertSeeText('Review stamp earned')
        ->assertSee($notifications.'?page=1#review-notice-'.$notice->event_key)->assertSeeText('View order')
        ->assertSeeText($review->body)->assertSeeText('Report a problem privately'));

    $this->withSession(['marketplace_identity' => $this->vendor->id])
        ->post($this->base.'/product-reviews/'.$review->id.'/report', ['reason' => 'unrelated'])->assertRedirect();
    $this->post(($this->decide)(), ['action' => 'dismiss'] + ($this->revision)())->assertRedirect();
    expect($notices->sole()->event_key)->toBe($notice->event_key);
    $this->post(($this->decide)(), ['action' => 'hide', 'reason' => 'privacy'] + ($this->revision)())->assertRedirect();
    $this->withSession($this->asBuyer);
    $latest = $notifications.'/'.$notices->sole()->event_key.'/review';
    $this->get($notifications)->assertOk()->assertSeeText('Your review was taken down.')->assertSee($latest)->assertDontSee($open);
    $this->post($open)->assertRedirect($notifications);
    $this->post($latest)->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSeeText('Personal information')->assertDontSeeText('Review stamp earned');
    $this->delete($this->url)->assertRedirect($this->receipt);
    expect($notices->count())->toBe(0);
    $this->post($latest)->assertRedirect($notifications);
    Http::assertNothingSent();
    Mail::assertNothingOutgoing();
    Queue::assertNothingPushed();
});

test('a declined review sends one decision with the private reason on the review page', function (): void {
    $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect();
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'reject', 'reason' => 'spam'] + ($this->revision)())->assertRedirect();
    $notice = DB::table('marketplace_customer_notifications')->where('kind', 'product_review_decision')->sole();
    $this->get($this->base.'/account/notifications')->assertOk()->assertSeeText('Your review wasn’t published.')
        ->assertDontSeeText('Spam or advertising');
    $this->post($this->base.'/account/notifications/'.$notice->event_key.'/review')->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSeeText('Spam or advertising')->assertDontSeeText('Review stamp earned');
});

test('the published review link follows its author to the right page after new reviews and blocks', function () {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect();
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $review = ProductReview::sole();
    $focused = $this->shop.'?review='.$review->id;
    $peer = Identity::create(['email' => 'peer@example.test', 'active' => true]);
    foreach (range(1, 6) as $n) {
        $other = $review->replicate();
        $other->fill(['order_line_id' => 100 + $n, 'identity_id' => $n < 3 ? $peer->id : $this->vendor->id,
            'body' => 'Newer buyer '.$n, 'rating' => 4])->save();
    }
    $this->withSession($this->asBuyer)->get($this->shop)->assertOk()->assertDontSee($review->body);
    $target = $this->get($focused)->assertOk()->assertSee($review->body)->assertSee('Manage my review')
        ->assertSee('id="product-review-'.$review->id.'"', false)->assertSee('Newer reviews')
        ->assertDontSee('review='.$review->id)->assertDontSee('MB-1042')->assertDontSee($this->url);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/review-focused.html', $target->getContent());
    }
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->buyer->id,
        'high_id' => $peer->id, 'low_blocked' => true]);
    $this->get($focused)->assertOk()->assertSee($review->body)->assertDontSee('Newer reviews')->assertDontSee('Newer buyer 1');
    $this->flushSession();
    $this->get($focused)->assertOk()->assertDontSee($review->body)->assertDontSee('Manage my review');
    $this->get($this->shop.'?reviews=2')->assertOk()->assertSee($review->body)->assertDontSee('Manage my review');
});

test('shoppers can see the verified rating and find critical reviews without exposing other reviews', function (): void {
    $fixture = getenv('REVIEW_DISCOVERY_FIXTURES');
    if ($fixture) {
        $this->withVite();
    }
    $capture = function (string $stage, $response) use ($fixture): void {
        if ($fixture) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/review-discovery-'.$stage.'.html', $response->getContent());
        }
    };
    $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect();
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $original = ProductReview::sole();
    $peers = [];
    foreach ([5, 5, 4, 4, 4, 2] as $index => $rating) {
        $peer = Identity::create(['email' => 'reviewer-'.$index.'@example.test', 'active' => true]);
        $peers[] = $peer;
        $original->replicate()->fill([
            'order_line_id' => 100 + $index, 'identity_id' => $peer->id, 'rating' => $rating,
            'body' => 'Verified feedback '.$index, 'published_at' => now()->subSeconds(6 - $index),
        ])->save();
    }
    $different = $this->product->replicate();
    $different->fill(['slug' => 'other-cup', 'title' => 'Different cup'])->save();
    foreach (['pending', 'hidden', 'different', 'inactive'] as $index => $state) {
        $author = Identity::create(['email' => 'excluded-'.$index.'@example.test', 'active' => $state !== 'inactive']);
        $original->replicate()->fill([
            'order_line_id' => 120 + $index, 'identity_id' => $author->id, 'rating' => 1, 'body' => 'Excluded '.$state,
            'status' => in_array($state, ['pending', 'hidden'], true) ? $state : 'published',
            'listing_id' => $state === 'different' ? $different->id : $this->product->id,
        ])->save();
    }
    $this->flushSession();
    $page = $this->get($this->shop)->assertOk();
    $capture('product', $page->assertSee('3.6 out of 5 from 7 verified buyer reviews')->assertSee('href="#product-reviews"', false)
        ->assertDontSeeText('Excluded pending')->assertDontSeeText('Excluded hidden')->assertDontSeeText('Excluded different')->assertDontSeeText('Excluded inactive'));
    $capture('filtered', $this->get($this->shop.'?review_rating=1')->assertOk()->assertSeeText($original->body)
        ->assertDontSeeText('Verified feedback')->assertSeeText('1 star (1)')->assertSee('3.6 out of 5 from 7 verified buyer reviews'));
    $this->get($this->shop.'?review_rating=3')->assertOk()->assertSeeText('No reviews with this rating.');
    $this->get($this->shop.'?review_rating[]=1')->assertOk()->assertSee('3.6 out of 5 from 7 verified buyer reviews')->assertSeeText('Verified feedback');
    $counts = $this->withSession($this->asBuyer)->get($this->shop.'?review_rating=5&review='.$original->id)->assertSeeText($original->body)
        ->assertSeeText('Manage my review')->assertSee('3.6 out of 5 from 7 verified buyer reviews');
    expect($counts->viewData('productReviewRating'))->toBeNull();
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->buyer->id,
        'high_id' => $peers[0]->id, 'high_blocked' => true]);
    $this->get($this->shop.'?review_rating=5')->assertOk()->assertSee('3.3 out of 5 from 6 verified buyer reviews')
        ->assertSeeText('5 stars (1)')->assertSeeText('Verified feedback 1')->assertDontSeeText('Verified feedback 0');
    $this->get($this->base.'/products/other-cup')->assertOk()->assertSee('1.0 out of 5 from 1 verified buyer review')
        ->assertDontSeeText('Verified feedback');
    config(['marketplace.product_reviews' => false]);
    $this->get($this->shop)->assertOk()->assertDontSee('review-jump')->assertDontSeeText('Verified buyer reviews');
    Http::assertNothingSent();
});

test('a collected item stays reviewable after a partial refund', function (): void {
    Mail::fake();
    $fixture = getenv('RETAINED_REVIEW_FIXTURES');
    if ($fixture) {
        $this->withVite();
    }
    $capture = function (string $stage, $response) use ($fixture): void {
        if ($fixture) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/retained-review-'.$stage.'.html', $response->getContent());
        }
    };
    $this->withSession($this->asBuyer);
    $returnedProduct = $this->product->replicate();
    $returnedProduct->fill(['slug' => 'returned-dish', 'title' => 'Returned trinket dish'])->save();
    $returnedLine = $this->line->replicate();
    $returnedLine->fill(['provider_line_gid' => 'fixture-2', 'listing_id' => $returnedProduct->id,
        'title' => $returnedProduct->title, 'quantity' => 1, 'refunded_quantity' => 1])->save();
    $refunded = $this->receipt.'/lines/'.$returnedLine->id.'/review';
    $this->line->update(['refunded_quantity' => 1]);
    $this->order->update(['status' => 'partially_refunded', 'total_cents' => 3000, 'merchandise_cents' => 3000]);

    $receipt = $this->get($this->receipt)->assertOk();
    $capture('receipt', $receipt);
    $receipt->assertSee($this->url, false)->assertDontSee($refunded, false)->assertSeeText('Return item');
    expect(substr_count($receipt->getContent(), '<summary>Return item</summary>'))->toBe(1);
    expect(substr_count($receipt->getContent(), 'Returns with Sage Studio'))->toBeLessThanOrEqual(1);
    $this->get($refunded)->assertOk()->assertSeeText('This item was fully refunded.')->assertDontSeeText('Submit public review');
    $this->postJson($refunded, $this->payload)->assertUnprocessable()->assertJsonValidationErrors('review');
    $this->order->update(['review_required' => true]);
    $this->postJson($this->url, $this->payload)->assertUnprocessable()->assertJsonValidationErrors('review');
    $this->order->update(['review_required' => false]);

    $capture('form', $this->get($this->url)->assertOk()->assertSeeText('Submit public review'));
    $this->post($this->url, $this->payload)->assertRedirect($this->url);
    $capture('pending', $this->get($this->url)->assertOk()->assertSeeText('Awaiting moderation'));
    $review = ProductReview::sole();
    expect($review->order_line_id)->toBe($this->line->id)->and($review->rating)->toBe(1);
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $page = $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()->assertSeeText('Review stamp earned');
    expect(substr_count($page->getContent(), 'Review stamp earned'))->toBe(1);
    $capture('approved', $this->get($this->url)->assertOk()->assertSeeText('Review stamp earned'));

    $this->line->update(['refunded_quantity' => 2]);
    $this->get($this->url)->assertOk()->assertDontSeeText('Review stamp earned')->assertSeeText('No stamp for a fully refunded item');
    $this->get($this->shop)->assertOk()->assertSeeText($this->payload['body']);
    Mail::assertNothingOutgoing();
    Http::assertNothingSent();
});

test('all ratings receive identical recognition, including after partial refunds', function (int $rating): void {
    $this->withSession($this->asBuyer)->post($this->url, ['rating' => $rating] + $this->payload)->assertRedirect();
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->line->update(['refunded_quantity' => 1]);
    $this->order->update(['status' => 'partially_refunded']);
    $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()->assertSee('Review stamp earned');
    $this->post($this->url, ['rating' => $rating] + $this->payload)->assertRedirect();
    expect(ProductReview::count())->toBe(1);
})->with([1, 3, 5]);

test('only the member on the order can submit or remove a review', function (): void {
    $this->postJson($this->url, $this->payload)->assertForbidden();
    $this->post($this->url, $this->payload)->assertStatus(303)
        ->assertRedirect($this->base.'/account?role=customer&return_to=review-'.$this->order->id.'-'.$this->line->id);
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($this->url)->assertNotFound();
    $this->post($this->url, $this->payload)->assertNotFound();
    $this->delete($this->url)->assertNotFound();
    $this->withSession($this->asBuyer)->post($this->receipt.'/lines/9999/review', $this->payload)->assertNotFound();
    $this->order->update(['identity_id' => null]);
    $this->get($this->receipt)->assertOk()->assertDontSee('Review item');
    $this->post($this->url, $this->payload)->assertNotFound();
    expect(ProductReview::count())->toBe(0);
});

test('the exact review reopens after sign-in and requires a new submission', function (string $method): void {
    config(['marketplace.shop_again' => true]);
    $fixture = getenv('BASKET_PREVIEW_FIXTURES');
    if ($fixture) {
        $this->withVite();
    }
    Mail::fake();
    $account = $this->base.'/account';
    $context = ['role' => 'customer', 'return_to' => 'review-'.$this->order->id.'-'.$this->line->id];
    $login = $account.'?'.http_build_query($context);
    $this->get($this->url)->assertRedirect($login);
    $this->getJson($this->url)->assertForbidden();
    $page = $this->get($login)->assertOk()->assertSee('Sign in to return to your review.')
        ->assertSee('name="return_to" value="'.$context['return_to'].'"', false)
        ->assertDontSee($this->order->number)->assertDontSee($this->line->title)->assertDontSee($this->buyer->email);
    if ($fixture && $method === 'password') {
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/review-signed-out-after.html', $page->getContent());
    }
    if ($method === 'password') {
        IdentityFactor::create(['identity_id' => $this->buyer->id, 'version' => 1, 'password_hash' => Hash::make('fixture-password')]);
        $fields = [...$context, 'email' => $this->buyer->email, 'password' => 'fixture-password'];
        $this->from($login)->post($account.'/password', ['password' => 'try again'] + $fields)->assertRedirect($login);
        $result = $this->post($account.'/password', $fields);
    } else {
        $this->post($account.'/link', [...$context, 'email' => $this->buyer->email, 'entry' => 'signin'])->assertRedirect($login);
        $link = Mail::sent(\App\Mail\MarketplaceSignInMail::class)->sole()->signInUrl;
        $this->flushSession();
        $this->get($link)->assertOk()->assertSee('name="return_to" value="'.$context['return_to'].'"', false);
        parse_str(parse_url($link, PHP_URL_QUERY), $fields);
        $result = $this->post(strtok($link, '?'), ['role' => 'customer', ...$fields]);
    }
    $result->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSee($this->line->title)->assertSee('Submit public review');
    expect(ProductReview::count())->toBe(0);
    $this->postJson($this->url, $this->payload + ['unrelated' => 1])->assertRedirect($this->url);
    expect(ProductReview::sole()->status)->toBe('pending');
})->with(['password', 'email']);

test('returning to a review rechecks the member, order line and review availability', function (): void {
    $account = $this->base.'/account?role=customer&return_to=';
    $target = 'review-'.$this->order->id.'-'.$this->line->id;
    $this->withSession(['marketplace_identity' => $this->vendor->id])
        ->get($account.$target)->assertRedirect($this->base.'/account/orders');
    $this->get($this->base.'/account/orders')->assertOk()->assertDontSee($this->order->number)->assertDontSee($this->line->title);
    $this->withSession($this->asBuyer)->get($account.'review-'.$this->order->id.'-9999')->assertRedirect($this->receipt);
    $this->line->update(['refunded_quantity' => $this->line->quantity]);
    $this->get($account.$target)->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSee('This item was fully refunded.')->assertDontSee('Submit public review');
    $this->order->update(['identity_id' => null]);
    $this->get($account.$target)->assertRedirect($this->receipt);
    config(['marketplace.product_reviews' => false]);
    $this->get($this->url)->assertNotFound();
    expect(ProductReview::count())->toBe(0);
});

test('an expired review submission returns a fresh GET without saving the body or consent', function (): void {
    app()->instance('env', 'local');
    try {
        $this->withSession($this->asBuyer)->post($this->url, $this->payload + ['_token' => 'expired'])
            ->assertStatus(303)->assertRedirect($this->url)->assertSessionMissing('_old_input');
        $this->postJson($this->url, $this->payload + ['_token' => 'expired'])->assertStatus(419);
        $this->post($this->url, $this->payload + ['_token' => 'expired', 'revision' => 1])
            ->assertStatus(303)->assertRedirect($this->url.'?edit=1')->assertSessionMissing('_old_input');
        $this->post($this->url.'/draft', $this->payload + ['_token' => 'expired', 'draft_action' => 'save'])
            ->assertStatus(303)->assertRedirect($this->url)->assertSessionMissing('_old_input');
        $this->postJson($this->url.'/draft', ['_token' => 'expired', 'draft_action' => 'save'])->assertStatus(419);
        expect(Operation::where('kind', 'mm_product_review_draft')->count())->toBe(0);
    } finally {
        app()->instance('env', 'testing');
    }
    expect(ProductReview::count())->toBe(0);
    $this->get($this->url)->assertOk()->assertSee('Submit public review')->assertDontSee($this->payload['body']);
});

test('a stale form cannot submit after a change in purchase or shop eligibility', function (): void {
    $this->withSession($this->asBuyer)->get($this->url)->assertOk()->assertSee('Submit public review');
    foreach ([
        [$this->order, 'test_mode', true], [$this->order, 'review_required', true], [$this->order, 'status', 'cancelled'],
        [$this->order, 'fulfillment_details', ['stripe_disputes' => ['pending']]],
        [$this->line, 'refunded_quantity', 2], [$this->line, 'fulfillment_status', 'ready'], [$this->line, 'fulfilled_at', now()->addHour()],
        [$this->product, 'status', 'pending'], [$this->product, 'maker_id', 9999],
    ] as [$model, $field, $invalid]) {
        $original = $model->refresh()->$field;
        $model->update([$field => $invalid]);
        $this->postJson($this->url, $this->payload)->assertUnprocessable()->assertJsonValidationErrors('review');
        $model->update([$field => $original]);
    }
    $self = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->buyer->id, 'role' => 'owner', 'active' => true]);
    $this->postJson($this->url, $this->payload)->assertUnprocessable();
    $self->update(['active' => false]);
    $this->postJson($this->url, $this->payload)->assertUnprocessable();
    expect(ProductReview::count())->toBe(0);
});

test('reviews require explicit consent, a rating and text', function (): void {
    $this->withSession($this->asBuyer);
    foreach (['rating' => 6, 'body' => '  ', 'public_review' => '0'] as $key => $value) {
        $this->postJson($this->url, [$key => $value] + $this->payload)->assertUnprocessable()->assertJsonValidationErrors($key);
    }
    expect(ProductReview::count())->toBe(0);
});

test('a maker report cannot suppress a critical review and only an operator can decide', function (): void {
    $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect();
    $decision = ($this->decide)();
    $report = $this->base.'/product-reviews/'.ProductReview::sole()->id.'/report';
    $this->actingAs(User::factory()->create(['is_active' => true, 'email_verified_at' => now()]))
        ->post($decision, ['action' => 'publish'] + ($this->revision)())->assertForbidden();
    $this->post($report, ['reason' => 'spam'])->assertNotFound();
    $this->actingAs($this->operator)->postJson($decision, ['action' => 'reject', 'reason' => 'low_rating'] + ($this->revision)())->assertUnprocessable();
    $this->post($decision, ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->vendor->id]);
    $this->postJson($report, ['reason' => 'low_rating'])->assertUnprocessable();
    $this->post($report, ['reason' => 'spam'])->assertRedirect();
    $this->post($report, ['reason' => 'abuse'])->assertRedirect();
    expect(ProductReviewReport::sole()->reason)->toBe('spam');
    $this->get($this->shop)->assertOk()->assertSee($this->payload['body']);
    $this->get($this->queue.'?filter=reported')->assertOk()->assertSee('Dismiss reports')->assertSee($this->payload['body']);
    $this->post($decision, ['action' => 'dismiss'] + ($this->revision)())->assertRedirect();
    expect(ProductReviewReport::sole()->resolved_at)->not->toBeNull();
    $this->postJson($decision, ['action' => 'hide'] + ($this->revision)())->assertUnprocessable();
    $this->post($decision, ['action' => 'hide', 'reason' => 'privacy'] + ($this->revision)())->assertRedirect();
    $this->get($this->shop)->assertDontSee($this->payload['body']);
    $this->withSession($this->asBuyer)->get($this->url)->assertSee('Personal information')->assertDontSee('Review stamp earned');
    $this->post($decision, ['action' => 'publish'] + ($this->revision)())->assertConflict();
    expect(DB::table('marketplace_audits')->where('action', 'like', 'product_review.%')->count())->toBe(3);
});

test('published reviews are scoped to the item, author and visible viewer relationships', function (): void {
    $this->withSession($this->asBuyer)->post($this->url, ['body' => 'Great <b>glaze</b>'] + $this->payload)->assertRedirect();
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->product->replicate()->fill(['slug' => 'other'])->save();
    $this->get($this->base.'/products/other')->assertOk()->assertDontSee('Verified buyer reviews');
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($this->shop)->assertOk()
        ->assertSee('Great <b>glaze</b>')->assertDontSee('<b>glaze</b>', false);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->buyer->id,
        'high_id' => $this->vendor->id, 'low_blocked' => true]);
    $this->get($this->shop)->assertDontSee('Verified buyer reviews');
    $this->post($this->base.'/product-reviews/'.ProductReview::sole()->id.'/report', ['reason' => 'privacy'])->assertNotFound();
    $this->buyer->update(['active' => false]);
    $this->flushSession();
    $this->get($this->shop)->assertOk()->assertDontSee('Verified buyer reviews');
});

test('the original shopper can correct a moderated review without duplicating it or bypassing moderation', function (string $action) {
    $captures = getenv('BASKET_PREVIEW_FIXTURES') && $action === 'hide';
    $save = function (string $key, $response) use ($captures) {
        if ($captures) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/review-correction-'.$key.'.html', $response->getContent());
        }
    };
    if ($captures) {
        $this->withVite();
    }
    $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect();
    $id = ProductReview::sole()->id;
    $decision = ($this->decide)();
    $first = ($this->revision)();
    $this->actingAs($this->operator);
    if ($action === 'hide') {
        $this->post($decision, ['action' => 'publish'] + $first)->assertRedirect();
    }
    $this->post($decision, ['action' => $action, 'reason' => 'privacy'] + ($this->revision)())->assertRedirect();
    $moderated = ($this->revision)();
    $edited = ['body' => 'I found the handle too small for everyday use.'] + $moderated + $this->payload;

    $edit = $this->url.'?edit=1';
    $returnTo = $this->base.'/account?role=customer&return_to=review-'.$this->order->id.'-'.$this->line->id.'-edit';
    $this->withSession(['marketplace_identity' => null])->get($edit)->assertRedirect($returnTo);
    $this->post($this->url, $edited)->assertStatus(303)->assertRedirect($returnTo);
    expect(ProductReview::sole()->status)->toBe($action === 'hide' ? 'hidden' : 'rejected');
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($edit)->assertNotFound();
    $this->postJson($this->url, $edited)->assertNotFound();
    $this->withSession($this->asBuyer);
    $this->get($returnTo)->assertRedirect($edit);
    $this->get($this->base.'/account/reviews')->assertOk()->assertSee($edit)->assertSeeText('Edit and resubmit');
    $save('status', $this->get($this->url)->assertOk()->assertSee('Edit and resubmit')->assertDontSee('Review stamp earned'));
    $save('edit', $this->get($edit)->assertOk()->assertSee('Personal information')->assertSee('Resubmit review')
        ->assertSee($this->payload['body'])->assertSee('name="revision" value="'.$moderated['revision'].'"', false));
    $this->post($this->url, array_diff_key($edited, ['public_review' => true]))->assertRedirect($edit)->assertSessionHasErrors('public_review');
    $this->get($edit)->assertOk()->assertSee($edited['body'])->assertSee('data-review-retry')->assertDontSee('name="public_review" value="1" checked', false);

    $this->line->update(['refunded_quantity' => $action === 'hide' ? 0 : 2]);
    $this->product->update(['status' => 'archived']);
    $this->postJson($this->url, $edited)->assertUnprocessable()->assertJsonValidationErrors('review');
    $this->product->update(['status' => 'approved']);
    $this->post($this->url, $edited)->assertRedirect($this->url);
    $this->post($this->url, $edited)->assertRedirect($this->url);
    expect(ProductReview::sole()->only(['id', 'rating', 'status', 'body']))->toBe([
        'id' => $id, 'rating' => 1, 'status' => 'pending', 'body' => $edited['body'],
    ]);
    $this->get($this->base.'/account/reviews')->assertOk()->assertSeeText('Awaiting moderation')->assertDontSee($edit);
    $this->assertDatabaseMissing('marketplace_customer_notifications', ['identity_id' => $this->buyer->id, 'kind' => 'product_review_decision', 'subject_id' => $id]);
    $save('pending', $this->get($this->url)->assertOk()->assertSee('Awaiting moderation')->assertDontSee('Review stamp earned'));
    $this->get($this->shop)->assertDontSee($edited['body'])->assertDontSee($this->payload['body']);
    $this->post($decision, ['action' => 'publish'] + $first)->assertConflict();
    $this->get($this->queue)->assertOk()->assertSee('Revised by shopper')->assertSee($edited['body'])->assertDontSee($this->payload['body']);
    $this->post($decision, ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->get($this->shop)->assertSee($edited['body'])->assertDontSee($this->payload['body']);
    expect(substr_count($this->get($this->receipt)->getContent(), 'Review stamp earned'))->toBe($action === 'hide' ? 1 : 0);
})->with(['hide', 'reject']);

test('withdrawal before moderation cannot be undone by a stale publish or duplicate submit', function (): void {
    $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect();
    $this->delete($this->url)->assertRedirect();
    $this->delete($this->url)->assertRedirect();
    $this->postJson($this->url, $this->payload)->assertUnprocessable();
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertConflict();
    expect(ProductReview::sole()->status)->toBe('withdrawn');
});

test('a later refund leaves the decision on an already submitted review independent', function (): void {
    $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect();
    $this->line->update(['refunded_quantity' => 2]);
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->get($this->shop)->assertOk()->assertSee($this->payload['body']);
    $this->withSession($this->asBuyer)->get($this->url)->assertOk()->assertDontSee('stamp earned');
});

test('private reports reject unowned orders, unrelated items and missing fields', function (): void {
    $help = $this->base.'/help';
    $report = ['request_id' => (string) Str::uuid(), 'order_id' => $this->order->id,
        'order_line_id' => $this->line->id, 'topic' => 'Orders', 'message' => 'A private broken handle report.'];
    $this->withSession(['marketplace_identity' => $this->vendor->id])->postJson($help, $report)->assertNotFound();
    $this->withSession($this->asBuyer)->get($this->url)->assertOk()->assertSee('Report a problem privately')
        ->assertSee('name="order_line_id"', false)->assertDontSee('#order-messages');
    $this->postJson($help, ['order_line_id' => 999999] + $report)->assertNotFound();
    $this->postJson($help, ['order_id' => null] + $report)->assertUnprocessable();
    $this->postJson($help, ['message' => '  '] + $report)->assertUnprocessable();
    expect(\App\Models\Marketplace\SupportMessage::count())->toBe(0);
});

test('a private line report and a one-star review have separate recipients and independent retries', function (): void {
    $tenant = \App\Models\Tenant::create(['name' => 'Support', 'slug' => 'support-review']);
    \App\Models\Marketplace\Store::create(['tenant_id' => $tenant->id, 'host' => 'feedback.market.test', 'name' => 'Markets', 'verified_at' => now()]);
    $help = $this->base.'/help';
    $report = ['request_id' => (string) Str::uuid(), 'order_id' => $this->order->id,
        'order_line_id' => $this->line->id, 'topic' => 'Orders', 'message' => 'A private broken handle report.'];
    $this->withSession($this->asBuyer);
    $this->post($help, $report + $this->payload)->assertStatus(303)
        ->assertRedirect($this->url.'#order-help-receipt')->assertDontSee($report['message']);
    $ticket = \App\Models\Marketplace\SupportMessage::sole();
    expect($ticket->body)->toContain('Order MB-1042', 'Item '.$this->line->id.' · Speckled stoneware cup', $report['message'])
        ->not->toContain($this->payload['body']);
    $this->postJson($help, $report)->assertOk()->assertExactJson(['reference' => 'MM-'.$ticket->id]);
    $this->get($this->url)->assertOk()->assertSee('Private report received')->assertSee('MM-'.$ticket->id)
        ->assertDontSee($report['message']);
    $otherLine = $this->line->replicate()->fill(['provider_line_gid' => 'fixture-other-line']);
    $otherLine->save();
    $this->get(route('marketplace.public.reviews.show', [$this->order->id, $otherLine->id]))
        ->assertOk()->assertDontSee('Private report received')->assertDontSee($report['message']);
    $this->postJson($help, ['message' => 'Different private report'] + $report)->assertConflict();
    $this->from($this->url)->post($help, ['message' => 'Revised report'] + $report)->assertSessionHasErrors('message');
    $this->get($this->url)->assertSee('Revised report')->assertDontSee($report['request_id']);
    expect(\App\Models\Marketplace\SupportMessage::count())->toBe(1)
        ->and(Operation::where('kind', 'mm_support_alert')->count())->toBe(1)
        ->and(ProductReview::count())->toBe(0);
    $this->post($this->url, $this->payload + $report)->assertRedirect($this->url);
    $this->get($this->url)->assertSeeText('Awaiting moderation')->assertSeeText('Report a problem privately')->assertDontSee($report['message']);
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->get($this->shop)->assertOk()->assertSeeText($this->payload['body'])->assertDontSee($report['message'])
        ->assertDontSee('Private report received')->assertDontSee('MB-1042');
    $this->get($this->url)->assertSee('Review stamp earned')->assertDontSee($report['message']);
    Http::assertNothingSent();
});

test('only a failed review for this purchase restores its text and publication always needs consent', function (): void {
    $this->withSession($this->asBuyer + ['_old_input' => ['body' => 'Private note from a different form', 'rating' => 5]])
        ->get($this->url)->assertOk()->assertDontSeeText('Private note from a different form');
    $this->from($this->url)->post($this->url, ['public_review' => '0'] + $this->payload)->assertSessionHasErrors('public_review');
    $this->get($this->url)->assertOk()->assertSeeText($this->payload['body'])
        ->assertSee('value="1" required checked', false)->assertDontSee('name="public_review" value="1" checked', false);
    expect(ProductReview::count())->toBe(0);
});

test('a private review draft resumes for its shopper without publishing or remembering consent', function (): void {
    $draftUrl = $this->url.'/draft';
    $save = ['draft_action' => 'save', ...$this->payload];
    $this->withSession($this->asBuyer)->post($draftUrl, $save)->assertRedirect($this->url);
    $draft = Operation::where('kind', 'mm_product_review_draft')->sole();
    $version = $draft->payload['version'];
    expect($draft->payload)->toMatchArray(['rating' => 1, 'body' => $this->payload['body']])
        ->not->toHaveKey('public_review');
    expect($draft->getRawOriginal('payload'))->not->toContain($this->payload['body']);
    $this->assertDatabaseCount('marketplace_product_reviews', 0);
    $this->get($this->shop)->assertOk()->assertDontSeeText($this->payload['body']);
    $this->get($this->receipt)->assertOk()->assertSeeText('Continue review')->assertDontSeeText($this->payload['body']);

    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($this->url)->assertNotFound();
    $this->post($draftUrl, ['draft_action' => 'discard', 'draft_version' => $version])->assertNotFound();
    $this->withSession($this->asBuyer)->get($this->url)->assertOk()->assertSeeText('Private draft')
        ->assertSeeText($this->payload['body'])->assertSee('value="1" required checked', false)
        ->assertDontSee('name="public_review" value="1" checked', false);
    $this->postJson($this->url, [...$this->payload, 'draft_version' => $version, 'public_review' => '0'])
        ->assertUnprocessable()->assertJsonValidationErrors('public_review');

    $this->post($this->url, $this->payload + ['draft_version' => $version])->assertRedirect($this->url);
    expect(ProductReview::sole()->status)->toBe('pending');
    expect(Operation::where('kind', 'mm_product_review_draft')->count())->toBe(0);
    $this->get($this->shop)->assertOk()->assertDontSeeText($this->payload['body']);
    Http::assertNothingSent();
});

test('a stale tab cannot replace, discard or submit a newer draft and an ineligible purchase permits discarding', function (): void {
    $url = $this->url.'/draft';
    $this->withSession($this->asBuyer)->post($url, ['draft_action' => 'save', 'body' => 'One draft paragraph'])->assertRedirect($this->url);
    $record = Operation::where('kind', 'mm_product_review_draft')->sole();
    $version = $record->payload['version'];
    $change = ['draft_action' => 'save', 'draft_version' => $version, 'body' => 'Revised after a second look'];
    $this->post($url, $change)->assertRedirect($this->url);
    $current = $record->fresh()->payload['version'];
    expect($current)->not->toBe($version);
    $this->post($url, $change)->assertRedirect($this->url);
    expect($record->fresh()->payload['version'])->toBe($current);

    $this->postJson($url, [...$change, 'body' => 'Old tab'])->assertUnprocessable()->assertJsonValidationErrors('draft_version');
    $this->postJson($url, ['draft_action' => 'discard', 'draft_version' => $version])->assertUnprocessable()->assertJsonValidationErrors('draft_version');
    $this->postJson($this->url, $this->payload + ['draft_version' => $version])->assertUnprocessable()->assertJsonValidationErrors('draft_version');
    $this->assertDatabaseCount('marketplace_product_reviews', 0);

    $this->line->update(['refunded_quantity' => $this->line->quantity]);
    $this->get($this->receipt)->assertOk()->assertSeeText('Manage draft')->assertDontSeeText('Revised after a second look');
    $this->get($this->url)->assertOk()->assertSeeText('This item was fully refunded.')
        ->assertSeeText('Discard draft')->assertDontSeeText('Revised after a second look');
    $this->postJson($url, [...$change, 'draft_version' => $current])->assertUnprocessable()->assertJsonValidationErrors('review');
    $this->post($url, ['draft_action' => 'discard', 'draft_version' => $current])->assertRedirect($this->url);
    $this->assertDatabaseMissing('marketplace_operations', ['id' => $record->id]);
});

test('review history follows the signed-in buyer and retains only eligible private stamps', function (): void {
    $history = $this->base.'/account/reviews';
    $login = $this->base.'/account?role=customer&return_to=reviews';
    $capture = function (string $name, $response): void {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/review-history-'.$name.'.html', $response->getContent());
        }
    };
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    config(['marketplace.product_reviews' => false]);
    $this->get($history)->assertNotFound();
    config(['marketplace.product_reviews' => true]);
    $this->get($history)->assertRedirect($login);
    $this->get($login)->assertOk()->assertSeeText('Sign in to see your reviews.')->assertDontSeeText($this->line->title);
    IdentityFactor::create(['identity_id' => $this->buyer->id, 'version' => 1, 'password_hash' => Hash::make('local-only-example')]);
    $this->post($this->base.'/account/password', ['role' => 'customer', 'return_to' => 'reviews',
        'email' => $this->buyer->email, 'password' => 'local-only-example'])->assertRedirect($history);
    $this->get($history)->assertOk()->assertSeeText('No reviews yet.');
    $this->post($this->url.'/draft', ['draft_action' => 'save', ...$this->payload])->assertRedirect($this->url);
    $capture('draft', $this->get($this->url)->assertOk()->assertSeeText('Private draft'));
    $capture('receipt', $this->get($this->receipt)->assertOk()->assertSeeText('Continue review'));
    $this->get($history)->assertOk()->assertSeeText('No reviews yet.')->assertDontSeeText($this->payload['body']);
    $version = Operation::where('kind', 'mm_product_review_draft')->sole()->payload['version'];
    $this->post($this->url, $this->payload + ['draft_version' => $version])->assertRedirect($this->url);
    $this->get($history)->assertOk()->assertSeeText('Awaiting moderation')->assertSee($this->url)->assertDontSeeText('Stamp earned');
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->withSession($this->asBuyer);
    $this->order->update(['status' => 'partially_refunded']);
    $this->line->update(['refunded_quantity' => 1]);
    $page = $this->get($history)->assertOk()->assertSeeText('Stamp earned')->assertSee($this->url)
        ->assertDontSeeText($this->payload['body'])->assertDontSeeText($this->buyer->email);
    expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $capture('published', $page);
    $capture('passport', $this->get($this->base.'/account')->assertOk()->assertSeeText('Review stamps')->assertSee($history));
    $this->withSession(['marketplace_identity' => $this->vendor->id, 'marketplace_factor_version' => 0])->get($history)->assertOk()
        ->assertSeeText('No reviews yet.')->assertDontSee($this->url);
    $this->withSession($this->asBuyer + ['marketplace_factor_version' => 1]);
    $this->order->update(['review_required' => true]);
    $this->get($history)->assertOk()->assertDontSeeText('Stamp earned');
    $this->order->update(['review_required' => false]);
    $this->line->update(['refunded_quantity' => 2]);
    $capture('refunded', $this->get($history)->assertOk()->assertSeeText('Stamp removed after full refund')->assertDontSeeText('Stamp earned'));
    $this->line->update(['refunded_quantity' => 1]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->buyer->id, 'role' => 'owner', 'active' => true]);
    $this->get($history)->assertOk()->assertDontSeeText('Stamp earned');
    $this->delete($this->url)->assertRedirect($this->receipt);
    $this->get($history)->assertOk()->assertSeeText('No reviews yet.')->assertDontSee($this->url);
    Http::assertNothingSent();
});
