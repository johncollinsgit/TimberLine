<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\EventPickupLine;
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

test('a private alert opens the exact moderated review and marks only that alert read', function () {
    if (getenv('REVIEW_ALERT_CAPTURE') || getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $capture = function ($page, string $step) {
        $folder = storage_path('framework/testing/basket-review');
        if ($variant = getenv('REVIEW_ALERT_CAPTURE')) {
            File::ensureDirectoryExists($folder);
            File::put($folder.'/review-alert-'.$variant.'-'.$step.'.html', $page->getContent());
        }
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            File::ensureDirectoryExists($folder);
            File::put($folder.'/review-journey-'.$step.'.html', $page->getContent());
        }
    };
    $notifications = app(\App\Services\Marketplace\MarketplaceNotifications::class);
    $alerts = $this->base.'/account/notifications';
    $this->withSession($this->asBuyer)->post($this->url.'/draft', ['draft_action' => 'save', ...$this->payload])->assertRedirect($this->url);
    $draft = Operation::where('kind', 'mm_product_review_draft')->sole();
    $capture($this->get($this->receipt)->assertOk()->assertSeeText('Continue review'), 'draft-receipt');
    $capture($this->get($this->url)->assertOk()->assertSeeText('Private draft'), 'draft');
    $this->assertDatabaseCount('marketplace_product_reviews', 0);
    expect($notifications->inbox($this->buyer)->count())->toBe(0);
    $this->post($this->url, $this->payload + ['draft_version' => $draft->payload['version']])->assertRedirect($this->url);
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    session()->forget('status');
    $page = $this->get($alerts)->assertOk();
    $capture($page, 'inbox');
    $notice = $notifications->inbox($this->buyer)->where('kind', 'product_review')->sole();
    $this->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertConflict();
    expect($notifications->inbox($this->buyer)->where('kind', 'product_review')->count())->toBe(1);
    $otherKey = hash('sha256', 'another-notice');
    DB::table('marketplace_customer_notifications')->insert(['identity_id' => $this->buyer->id, 'event_key' => $otherKey,
        'kind' => 'community_review', 'subject_id' => 1, 'message' => 'Another notification', 'created_at' => now()]);
    $page->assertSeeText('Your review is live')->assertSeeText($this->line->title)->assertSeeText('View review')
        ->assertDontSee($this->payload['body'])->assertDontSee($this->buyer->email)->assertDontSee($this->order->number);
    $action = $alerts.'/'.$notice->event_key.'/review';
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($alerts)->assertOk()->assertDontSeeText('Your review is live');
    $this->post($action)->assertStatus(303)->assertRedirect($alerts);
    expect($notifications->inbox($this->buyer)->whereNotNull('read_at')->count())->toBe(0);
    $this->withSession($this->asBuyer)->post($action, ['page' => 2])->assertStatus(303)->assertRedirect($this->url);
    $review = $this->get($this->url)->assertOk()->assertSee($this->payload['body'])->assertSee('Back to alerts')
        ->assertSee('?page=2#review-notice-'.$notice->event_key);
    $capture($review, 'review');
    expect($notifications->inbox($this->buyer)->whereNotNull('read_at')->sole()->event_key)->toBe($notice->event_key);
    $capture($this->get($alerts)->assertOk(), 'inbox-read');
    $history = $this->base.'/account/reviews';
    $this->get($history)->assertOk()->assertSeeText('Stamp earned');
    $this->line->update(['refunded_quantity' => $this->line->quantity]);
    $this->get($this->url)->assertOk()->assertSeeText('No stamp for a fully refunded item');
    $this->get($history)->assertOk()->assertSeeText('Stamp removed after full refund')->assertDontSeeText('Stamp earned');
    $this->get($this->shop)->assertOk()->assertSeeText($this->payload['body']);
    $this->post(($this->decide)(), ['action' => 'hide', 'reason' => 'privacy'] + ($this->revision)())->assertRedirect();
    $replacement = $notifications->inbox($this->buyer)->where('kind', 'product_review')->sole();
    expect($replacement->read_at)->toBeNull()->and($replacement->event_key)->not->toBe($notice->event_key);
    $this->post($action)->assertStatus(303)->assertRedirect($alerts);
    $this->get($alerts)->assertOk()->assertSeeText('Your review was removed from the shop')->assertDontSeeText($this->payload['body']);
    $this->delete($this->url)->assertRedirect($this->receipt);
    $this->get($alerts)->assertOk()->assertDontSeeText('Your review was removed from the shop');
    expect($notifications->inbox($this->buyer)->where('kind', 'product_review')->count())->toBe(0);
});

test('rejection details stay in the private review and stale purchase access removes the inbox alert', function () {
    $alerts = $this->base.'/account/notifications';
    $notifications = app(\App\Services\Marketplace\MarketplaceNotifications::class);
    $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect($this->url);
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'reject', 'reason' => 'privacy'] + ($this->revision)())->assertRedirect();
    $notice = $notifications->inbox($this->buyer)->where('kind', 'product_review')->sole();
    $action = $alerts.'/'.$notice->event_key.'/review';
    $this->get($alerts)->assertOk()->assertSee('Your review wasn’t published', false)->assertDontSeeText('Personal information');
    $this->post($action)->assertStatus(303)->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSeeText('Personal information')->assertDontSeeText('Review stamp earned');
    $this->get($this->shop)->assertOk()->assertDontSeeText($this->payload['body']);
    config(['marketplace.product_reviews' => false]);
    $this->post($action)->assertNotFound();
    $this->get($alerts)->assertOk()->assertDontSee('Your review wasn’t published', false);
    config(['marketplace.product_reviews' => true]);
    $this->order->update(['email_hash' => hash('sha256', 'changed@example.test')]);
    $this->get($alerts)->assertOk()->assertDontSee('Your review wasn’t published', false);
    $this->post($action)->assertRedirect($alerts);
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
    $history = $this->base.'/account/reviews';
    $this->get($history)->assertNotFound();
    $this->post($this->url, $this->payload)->assertNotFound();
    config(['marketplace.product_reviews' => true]);
    $pickup = EventPickupLine::create(['order_line_id' => $this->line->id, 'market_id' => 4,
        'organizer_assignment_id' => 1, 'organizer_identity_id' => $this->vendor->id, 'status' => 'reserved',
        'terms' => ['market' => 'Spring Market', 'terms' => 'Collect at the booth.', 'kind' => 'resellable', 'timezone' => 'America/New_York'],
        'reminder_at' => now(), 'resolve_at' => now()->addDay()]);
    $this->get($history)->assertOk()->assertSeeText('No reviews yet.');
    $this->get($this->receipt)->assertOk()->assertDontSeeText('Review item');
    $this->postJson($this->url, $this->payload)->assertUnprocessable();
    $pickup->update(['status' => 'collected', 'collected_at' => now()]);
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
    $this->get($history)->assertOk()->assertSeeText('Awaiting moderation')->assertSee($this->url)->assertDontSeeText('Stamp earned');
    $this->get($this->shop)->assertOk()->assertDontSee($review->body);
    $this->actingAs($this->operator)->get($this->queue)->assertOk()->assertSee($review->body);
    $this->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertConflict();
    $this->withSession($this->asBuyer);
    $save('published', $this->get($this->url)->assertOk()->assertSee('Review stamp earned')->assertSee('View my public review')->assertSee('?review='.$review->id.'#product-review-'.$review->id));
    $historyPage = $this->get($history)->assertOk()
        ->assertSeeText('Stamp earned')->assertSee($this->url)->assertDontSeeText($review->body);
    $save('history-published', $historyPage);
    expect($historyPage->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $save('passport', $this->get($this->base.'/account')->assertSeeText('Review stamps')->assertSee($history));
    $page = $this->get($this->receipt)->assertOk()->assertSee('Your review')->assertSee('Remove answer');
    expect(substr_count($page->getContent(), 'Review stamp earned'))->toBe(1);
    $save('product', $this->get($this->shop)->assertOk()->assertSee($review->body)->assertSee('1 out of 5 stars')
        ->assertSee('Reviews earn a private stamp for any rating')->assertDontSee('Would you buy again?'));
    $manage = $this->base.'/account/reviews/'.$review->id;
    $this->get($manage)->assertRedirect($this->url);
    $this->post($this->base.'/product-reviews/'.$review->id.'/report', ['reason' => 'spam'])->assertNotFound();
    $network = $this->base.'/community/network';
    $this->post($network.'/preferences', ['public_name' => 'Local collector', 'discoverable' => 1, 'share_passport' => 1])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->vendor->id]);
    $this->get($manage)->assertNotFound();
    $this->get($history)->assertOk()->assertSeeText('No reviews yet.')->assertDontSee($this->url);
    $this->get($network.'/profiles/person/'.$this->buyer->id)->assertOk()
        ->assertSeeText('Market regular')->assertDontSeeText('Review stamps')->assertDontSee($history);
    $save('other', $this->get($this->shop)->assertOk()->assertSee('Report review')->assertDontSee('Manage my review'));
    $this->flushSession();
    $this->getJson($manage)->assertForbidden();
    $login = $this->base.'/account?role=customer&return_to=reviews';
    $this->get($history)->assertRedirect($login);
    $this->get($login)->assertOk()->assertSeeText('Sign in to see your reviews.')->assertDontSeeText($this->line->title);
    $this->get($this->shop)->assertOk()->assertSee($review->body)->assertDontSee('Manage my review')->assertDontSee('MB-1042')->assertDontSee($this->buyer->email);
    IdentityFactor::create(['identity_id' => $this->buyer->id, 'version' => 1, 'password_hash' => Hash::make('local-only-example')]);
    $this->post($this->base.'/account/password', ['role' => 'customer', 'return_to' => 'reviews',
        'email' => $this->buyer->email, 'password' => 'local-only-example'])->assertRedirect($history);
    $this->get($history)->assertOk()->assertSeeText('Stamp earned')->assertSee($this->url);
    $this->line->update(['refunded_quantity' => 2]);
    $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()->assertDontSee('Review stamp earned')->assertSee('Your review');
    $save('history-refunded', $this->get($history)->assertOk()->assertSeeText('Stamp removed after full refund')->assertDontSeeText('Stamp earned'));
    $this->get($this->shop)->assertOk()->assertSee($review->body);
    $save('refunded', $this->get($this->url)->assertOk()->assertDontSee('Review stamp earned')->assertSee('No stamp for a fully refunded item'));
    $this->get($this->shop)->assertDontSee('fully refunded')->assertDontSee('MB-1042')->assertSee('Manage my review')->assertDontSee('Report review');
    $this->delete($this->url)->assertRedirect($this->receipt);
    $this->get($manage)->assertNotFound();
    $this->get($history)->assertOk()->assertSeeText('No reviews yet.')->assertDontSee($this->url);
    $this->get($this->shop)->assertOk()->assertDontSee($review->body);
    expect($review->fresh()->body)->toBeNull()->and(Operation::where('kind', 'mm_order_feedback')->sole()->payload['answer'])->toBe('no');
});

test('a signed out review link restores only the selected item after sign in', function (string $destination, string $method) {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    Mail::fake();
    $existing = $destination === 'published';
    if ($existing) {
        $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect($this->url);
        $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    }
    $this->flushSession();
    $account = $this->base.'/account';
    $reference = $existing ? 'myreview-'.ProductReview::sole()->id : 'review-'.$this->order->id.'-'.$this->line->id;
    $path = $existing ? $account.'/reviews/'.ProductReview::sole()->id : $this->url;
    $context = ['role' => 'customer', 'return_to' => $reference];
    $login = $account.'?'.http_build_query($context);

    $this->post($this->url, $this->payload)->assertForbidden();
    if ($method === 'password' && $destination === 'compose' && getenv('BASKET_PREVIEW_FIXTURES')) {
        $middleware = \App\Http\Middleware\MarketplaceReviewSignIn::class;
        $this->withoutMiddleware($middleware);
        try {
            $forbidden = $this->get($path)->assertForbidden();
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/review-signed-out.html', $forbidden->getContent());
        } finally {
            $this->app->forgetInstance($middleware);
        }
    }
    $this->get($path.'?body=DoNotCarry&public_review=1')->assertRedirect($login)->assertHeader('Referrer-Policy', 'no-referrer');
    $view = $this->get($login)->assertOk()->assertSee('Sign in to return to your review.')
        ->assertSee('name="return_to" value="'.$reference.'"', false)
        ->assertDontSee($this->buyer->email)->assertDontSee($this->line->title)->assertDontSee($this->order->number);
    if ($method === 'password') {
        IdentityFactor::create(['identity_id' => $this->buyer->id, 'version' => 1, 'password_hash' => Hash::make('review-local-example')]);
        $this->from($login)->post($account.'/password', [...$context, 'email' => $this->buyer->email, 'password' => 'misspelled'])
            ->assertRedirect($login);
        $result = $this->post($account.'/password', [...$context, 'email' => $this->buyer->email, 'password' => 'review-local-example']);
    } else {
        $this->post($account.'/link', [...$context, 'email' => $this->buyer->email, 'entry' => 'signin'])->assertRedirect($login);
        $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
        $this->flushSession();
        $this->get($link)->assertOk()->assertSee('name="return_to" value="'.$reference.'"', false);
        parse_str(parse_url($link, PHP_URL_QUERY), $fields);
        $result = $this->post(strtok($link, '?'), ['role' => 'customer', ...$fields]);
    }
    $result->assertRedirect($this->url);
    $restored = $this->get($this->url)->assertOk()->assertSee($this->line->title)
        ->assertDontSee('DoNotCarry')->assertSee($existing ? 'Review stamp earned' : 'Submit public review');
    expect(ProductReview::count())->toBe((int) $existing)
        ->and(Operation::where('kind', 'mm_order_feedback')->count())->toBe(0);

    if ($method === 'password' && getenv('BASKET_PREVIEW_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/review-login-'.$destination.'.html', $view->getContent());
        file_put_contents($dir.'/review-resumed-'.$destination.'.html', $restored->getContent());
    }
})->with(['compose', 'published'])->with(['password', 'email']);

test('review sign in does not disclose another purchase or a review that became unavailable', function (string $case) {
    $account = $this->base.'/account';
    $reference = 'review-'.$this->order->id.'-'.$this->line->id;
    $member = $case === 'wrong shopper' ? $this->vendor : $this->buyer;
    if ($case === 'wrong item') {
        $reference = 'review-'.$this->order->id.'-9999';
    } elseif ($case === 'guest purchase') {
        $this->order->update(['identity_id' => null]);
    } elseif ($case === 'reviews disabled') {
        config(['marketplace.product_reviews' => false]);
        $this->get($this->url)->assertNotFound();
    } elseif ($case === 'withdrawn review') {
        $this->withSession($this->asBuyer)->post($this->url, $this->payload)->assertRedirect($this->url);
        $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
        $reference = 'myreview-'.ProductReview::sole()->id;
        $this->withSession($this->asBuyer)->delete($this->url)->assertRedirect($this->receipt);
        $this->flushSession();
    }
    IdentityFactor::create(['identity_id' => $member->id, 'version' => 1, 'password_hash' => Hash::make('review-local-example')]);
    $context = ['role' => 'customer', 'return_to' => $reference];
    $this->post($account.'/password', [...$context, 'email' => $member->email, 'password' => 'review-local-example'])
        ->assertRedirect($account.'/orders')->assertSessionHas('status', 'That review isn’t available on this account.');
    if ($case === 'wrong shopper') {
        $this->get($account.'/orders')->assertOk()->assertDontSee($this->line->title)->assertDontSee($this->order->number);
        $this->get($this->url)->assertNotFound();
    }
})->with(['wrong shopper', 'wrong item', 'guest purchase', 'reviews disabled', 'withdrawn review']);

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

test('all ratings receive identical recognition, including after partial refunds', function (int $rating): void {
    $this->withSession($this->asBuyer)->post($this->url, ['rating' => $rating] + $this->payload)->assertRedirect();
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->line->update(['refunded_quantity' => 1]);
    $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()->assertSee('Review stamp earned');
    $this->get($this->base.'/account/reviews')->assertOk()->assertSeeText('Stamp earned');
    $this->post($this->url, ['rating' => $rating] + $this->payload)->assertRedirect();
    expect(ProductReview::count())->toBe(1);
})->with([1, 3, 5]);

test('only the member on the order can submit or remove a review', function (): void {
    $this->post($this->url, $this->payload)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($this->url)->assertNotFound();
    $this->post($this->url, $this->payload)->assertNotFound();
    $this->delete($this->url)->assertNotFound();
    $this->withSession($this->asBuyer)->post($this->receipt.'/lines/9999/review', $this->payload)->assertNotFound();
    $this->order->update(['identity_id' => null]);
    $this->get($this->receipt)->assertOk()->assertDontSee('Review item');
    $this->post($this->url, $this->payload)->assertNotFound();
    expect(ProductReview::count())->toBe(0);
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
    $history = $this->base.'/account/reviews';
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($edit)->assertNotFound();
    $this->postJson($this->url, $edited)->assertNotFound();
    $this->withSession($this->asBuyer);
    $save('history', $this->get($history)->assertOk()->assertSee($edit)
        ->assertSeeText('Edit and resubmit')->assertDontSeeText($this->payload['body']));
    $save('status', $this->get($this->url)->assertOk()->assertSee('Edit and resubmit')->assertDontSee('Review stamp earned'));
    $save('edit', $this->get($edit)->assertOk()->assertSee('Personal information')->assertSee('Resubmit review')
        ->assertSee($this->payload['body'])->assertSee('name="revision" value="'.$moderated['revision'].'"', false));
    $this->post($this->url, array_diff_key($edited, ['public_review' => true]))->assertRedirect($edit)->assertSessionHasErrors('public_review');
    $this->get($edit)->assertOk()->assertSee($edited['body']);

    $this->line->update(['refunded_quantity' => $action === 'hide' ? 0 : 2]);
    $this->product->update(['status' => 'archived']);
    $this->get($history)->assertOk()->assertSeeText('View review')->assertDontSee($edit);
    $this->postJson($this->url, $edited)->assertUnprocessable()->assertJsonValidationErrors('review');
    $this->product->update(['status' => 'approved']);
    $this->post($this->url, $edited)->assertRedirect($this->url);
    $this->post($this->url, $edited)->assertRedirect($this->url);
    expect(ProductReview::sole()->only(['id', 'rating', 'status', 'body']))->toBe([
        'id' => $id, 'rating' => 1, 'status' => 'pending', 'body' => $edited['body'],
    ]);
    $save('pending', $this->get($this->url)->assertOk()->assertSee('Awaiting moderation')->assertDontSee('Review stamp earned'));
    $save('history-pending', $this->get($history)->assertOk()->assertSeeText('Awaiting moderation')->assertDontSeeText('Edit and resubmit'));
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
    $this->postJson($help, $report + $this->payload)->assertCreated()->assertDontSee($report['message']);
    $ticket = \App\Models\Marketplace\SupportMessage::sole();
    expect($ticket->body)->toContain('Order MB-1042', 'Item '.$this->line->id.' · Speckled stoneware cup', $report['message'])
        ->not->toContain($this->payload['body']);
    $this->postJson($help, $report)->assertOk()->assertExactJson(['reference' => 'MM-'.$ticket->id]);
    $this->postJson($help, ['message' => 'Different private report'] + $report)->assertConflict();
    $this->from($this->url)->post($help, ['message' => 'Revised report'] + $report)->assertSessionHasErrors('message');
    $this->get($this->url)->assertSee('Revised report')->assertDontSee($report['request_id']);
    expect(\App\Models\Marketplace\SupportMessage::count())->toBe(1)
        ->and(Operation::where('kind', 'mm_support_alert')->count())->toBe(1)
        ->and(ProductReview::count())->toBe(0);
    $this->post($this->url, $this->payload + $report)->assertRedirect($this->url);
    $this->get($this->url)->assertSeeText('Awaiting moderation')->assertSeeText('Report a problem privately')->assertDontSee($report['message']);
    $this->actingAs($this->operator)->post(($this->decide)(), ['action' => 'publish'] + ($this->revision)())->assertRedirect();
    $this->get($this->shop)->assertOk()->assertSeeText($this->payload['body'])->assertDontSee($report['message'])->assertDontSee('MB-1042');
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
    $this->get($this->url)->assertOk()->assertSeeText('This purchase isn’t eligible for a review.')
        ->assertSeeText('Discard draft')->assertDontSeeText('Revised after a second look');
    $this->postJson($url, [...$change, 'draft_version' => $current])->assertUnprocessable()->assertJsonValidationErrors('review');
    $this->post($url, ['draft_action' => 'discard', 'draft_version' => $current])->assertRedirect($this->url);
    $this->assertDatabaseMissing('marketplace_operations', ['id' => $record->id]);
});
