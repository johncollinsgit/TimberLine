<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\ChannelPrivacy;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\ReturnReport;
use App\Services\Marketplace\ReturnStudy;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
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
    $this->base = 'https://feedback.market.test';
    $this->inbox = $this->base.'/account/notifications';
    $this->manage = $this->inbox.'/return-study';
    $this->hq = 'https://app.reviews.test/marketplace/operations/hq';
    $this->report = $this->hq.'/return-visits';
    $this->study = app(ReturnStudy::class);
    $this->invite = function () {
        config(['marketplace.return_study_members' => (string) $this->buyer->id]);
        $this->withSession(['marketplace_identity' => $this->buyer->id]);
    };
    $this->enroll = function () {
        ($this->invite)();
        $this->post($this->manage, ['enabled' => 1, 'version' => $this->study->choice($this->buyer)['version']])->assertRedirect($this->inbox);
    };
    $this->stats = fn () => app(ReturnReport::class)->summary()['counts'];
    $this->state = fn () => Operation::where('kind', ReturnStudy::KIND)->sole();
    $this->capture = function ($url, $name) {
        if (! getenv('RETURN_REPORT_FIXTURES')) {
            return;
        }
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        $this->withVite();
        file_put_contents("$dir/return-$name.html", $this->get($url)->assertOk()->getContent());
        $this->withoutVite();
    };
    config(['marketplace.return_study_members' => '']);
});

it('keeps research separate from notices, checks consent, rejects stale forms and erases the record on withdrawal', function () {
    $this->post($this->manage, ['enabled' => 1, 'version' => 'first'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($this->inbox)->assertDontSee('Shopping study');
    $this->post($this->manage, ['enabled' => 1, 'version' => 'first'])->assertForbidden();
    $this->actingAs($this->operator)->get($this->report)->assertNotFound();
    ($this->invite)();
    $this->get($this->base.'/stories')->assertOk();
    $this->get($this->inbox)->assertSee('Join the study');
    expect(Operation::where('kind', ReturnStudy::KIND)->count())->toBe(0);
    $initial = $this->study->choice($this->buyer)['version'];
    ($this->enroll)();
    $this->get($this->inbox)->assertSee('Leave and erase study data');
    $this->get($this->base.'/stories', ['Sec-GPC' => '1'])->assertOk();
    $this->get($this->base.'/stories', ['DNT' => '1'])->assertOk();
    $this->get($this->base.'/stories', ['Purpose' => 'prefetch'])->assertOk();
    $this->get($this->base.'/stories?feed=following', ['Accept' => 'application/json'])->assertOk();
    expect(($this->state)()->payload)->not->toHaveKey('visits');
    $this->get($this->base.'/stories')->assertOk();
    expect(($this->stats)()['visitors'])->toBe(1);
    $this->actingAs(User::factory()->create())->get($this->report)->assertForbidden();
    config(['marketplace.return_study_members' => '']);
    $this->get($this->inbox)->assertSee('Leave and erase study data');
    $this->post($this->manage, ['enabled' => 0, 'version' => $this->study->choice($this->buyer)['version']])->assertRedirect($this->inbox);
    expect(($this->state)()->payload)->toBe([])->and($this->buyer->refresh()->video_notices_muted_at)->toBeNull();
    ($this->invite)();
    $this->post($this->manage, ['enabled' => 1, 'version' => $initial])->assertStatus(409);
    expect(($this->stats)()['joined'])->toBe(0);
});

it('counts complete windows, ignores reloads and distinguishes no evidence from zero', function () {
    ($this->enroll)();
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $this->buyer->id, 'town' => 'Easley']);
    $this->maker->update(['approved_at' => now()]);
    $this->get($this->base.'/stories?feed=following')->assertOk()->assertSee('New nearby');
    $this->get($this->base.'/stories?feed=following')->assertOk();
    expect(($this->stats)())->toMatchArray(['slots' => 1, 'new' => 1, 'visitors' => 1, 'day7' => 0, 'day28' => 0]);
    $this->travel(8)->days();
    $this->get($this->base.'/stories')->assertOk();
    expect(($this->stats)())->toMatchArray(['day7' => 1, 'back7' => 0, 'day28' => 0]);
    $this->travel(21)->days();
    expect(($this->stats)())->toMatchArray(['day28' => 1, 'back28' => 1]);
    $this->travel(62)->days();
    $this->get($this->base.'/stories')->assertOk();
    expect(($this->state)()->payload['visits'])->toHaveCount(2);
});

it('counts a community return without recording feed or maker details', function () {
    $this->freezeSecond();
    ($this->enroll)();
    $this->get($this->base.'/community', ['Sec-GPC' => '1'])->assertOk();
    $this->get($this->base.'/community?maker=missing')->assertNotFound();
    expect(($this->state)()->payload)->not->toHaveKey('visits');

    $first = now('UTC')->toDateString();
    $this->get($this->base.'/stories?feed=following')->assertOk();
    $this->travel(3)->days();
    $returned = now('UTC')->toDateString();
    $this->get($this->base.'/community?maker='.$this->maker->slug)->assertOk();
    $this->get($this->base.'/community?page=1')->assertOk();
    $this->travel(5)->days();

    expect(($this->state)()->payload['visits'])->toBe([$first => true, $returned => true]);
    expect(($this->stats)())->toMatchArray(['visitors' => 1, 'day7' => 1, 'back7' => 1]);
});

it('attributes an actual focused reply only to the original shopper and drops hidden editions', function () {
    ($this->enroll)();
    Storage::fake('marketplace_video');
    Storage::disk('marketplace_video')->put('render.mp4', 'local fixture');
    $film = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Pottery demo', 'format' => 'short', 'theme' => 'behind-the-scenes',
        'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now(), 'revision' => 2]);
    $base = ['video_id' => $film->id, 'video_revision' => 2, 'status' => 'published', 'published_at' => now()];
    $question = CommunityEntry::create($base + ['identity_id' => $this->buyer->id, 'actor_kind' => 'customer', 'request_key' => Str::uuid(), 'public_name' => 'A', 'body' => 'Is this local?']);
    $reply = CommunityEntry::create($base + ['identity_id' => $this->vendor->id, 'actor_kind' => 'maker', 'maker_id' => $this->maker->id, 'parent_id' => $question->id, 'request_key' => Str::uuid(), 'public_name' => 'B', 'body' => 'Yes, from Easley.']);
    $this->travel(49)->hours();
    $this->get($this->base.'/watch/'.$film->id.'?comments='.$film->id.'&answer='.$question->id)->assertOk();
    expect(($this->stats)())->toMatchArray(['questions' => 1, 'answered' => 1, 'opened' => 0, 'helpful' => 0]);
    $this->followingRedirects()->get($this->base.'/watch/discussion/'.$reply->id)->assertOk()->assertSee('Yes, from Easley.');
    DB::table('marketplace_community_likes')->insert(['identity_id' => $this->buyer->id, 'entry_id' => $reply->id]);
    expect(($this->stats)())->toMatchArray(['opened' => 1, 'helpful' => 1]);
    $reply->update(['status' => 'hidden']);
    expect(($this->stats)())->toMatchArray(['opened' => 0, 'answered' => 0, 'questions' => 1]);
    $film->update(['revision' => 3]);
    expect(($this->stats)()['questions'])->toBe(0);
});

it('measures only opted-in product questions and the exact private replies opened by their shopper', function () {
    $this->freezeSecond();
    $manage = $this->manage;
    $panel = $this->inbox.'#return-study';
    ($this->invite)();
    $toggle = fn (bool $enabled) => ['enabled' => $enabled, 'scope' => 'private_replies', 'version' => $this->study->choice($this->buyer)['version']];
    $this->post($manage, $toggle(true))->assertForbidden();
    ($this->enroll)();
    $this->get($this->base.'/stories')->assertOk();
    $this->get($this->inbox)->assertSeeText('Count my private replies');
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'breakfast-bowl', 'title' => 'Breakfast bowl', 'category' => 'Pottery',
        'description' => 'Oatmeal glaze', 'images' => [], 'price_cents' => 2400, 'stock_quantity' => 4, 'status' => 'approved']);
    $shopper = $this->base.'/account/makers/'.$this->maker->id.'/messages';
    $this->post($this->base.'/makers/'.$this->maker->slug.'/follow', ['following' => 1])->assertRedirect();
    $product = 'listing:'.$listing->id;
    $draft = $this->get($shopper.'?product='.$product)->assertOk();
    $note = fn (string $body) => ['action' => 'product_send', 'body' => $body, 'request_id' => Str::uuid()->toString(),
        'product' => $product, 'stamp' => $draft->viewData('question')['stamp']];
    $ask = function (array $request, array $headers = []) use ($shopper) {
        $this->post($shopper, $request, $headers)->assertSessionHasNoErrors()->assertRedirect();

        return MakerMessage::where('request_id', $request['request_id'])->sole()->id;
    };
    $alreadySent = $note('Before the private study.');
    $ask($alreadySent);
    expect(($this->state)()->payload)->not->toHaveKey('private_replies');
    $enable = $toggle(true);
    $this->post($manage, $enable)->assertRedirect($panel);
    $this->post($manage, $enable)->assertConflict();
    ($this->capture)($this->inbox, 'private-joined');
    $ask($alreadySent);
    $ask($note('Skip this question.'), ['Sec-GPC' => '1']);
    $first = $note('Is the bowl dishwasher safe?');
    $question = $ask($first);
    $ask($first);
    $late = $ask($note('Can you make it in blue?'));
    $noAnswer = $ask($note('Is the base unglazed?'));
    expect(array_keys(($this->state)()->payload['private_replies']['questions']))->toBe([$question, $late, $noAnswer]);
    $thread = DB::table('marketplace_maker_conversations')->sole()->id;
    $room = $this->base.'/maker/'.$this->maker->id.'/messages/'.$thread;
    $answer = function (?int $id) use ($room) {
        $request = ['action' => 'send', 'reply_to' => $id, 'body' => 'Thanks for asking.', 'request_id' => Str::uuid()->toString()];
        $this->post($room, $request)->assertSessionHasNoErrors()->assertRedirect();

        return MakerMessage::where('request_id', $request['request_id'])->sole()->id;
    };
    $this->travel(2)->hours();
    $this->withSession(['marketplace_identity' => $this->vendor->id]);
    $reply = $answer($question);
    $answer($question);
    $ordinary = $answer(null);
    expect(($this->stats)()['privateQuestions'])->toBe(0);
    $this->travel(47)->hours();
    $lateReply = $answer($late);
    $this->get($room.'?message='.$reply)->assertOk();
    $this->withSession(['marketplace_identity' => $this->buyer->id]);
    $this->get($shopper)->assertOk();
    $this->get($shopper.'?message='.$ordinary)->assertOk();
    $this->get($shopper.'?reply='.$reply, ['DNT' => '1'])->assertOk();
    expect(($this->stats)())->toMatchArray(['privateQuestions' => 3, 'privateAnswered' => 1, 'privateOpened' => 0]);
    $this->get($shopper.'?reply='.$lateReply)->assertOk();
    expect(($this->stats)()['privateOpened'])->toBe(0);
    $this->get($shopper.'?reply='.$reply)->assertOk()->assertSeeText('Thanks for asking.');
    $this->get($shopper.'?reply='.$reply)->assertOk();
    expect(($this->stats)())->toMatchArray(['privateQuestions' => 3, 'privateAnswered' => 1, 'privateOpened' => 1]);
    $this->actingAs($this->operator)->get($this->report)->assertOk()
        ->assertSeeText('Private answer within 48 hours')->assertSeeText('1 of 3')->assertSeeText('1 of 1')
        ->assertDontSeeText('Thanks for asking.')->assertDontSee($this->buyer->email);
    ($this->capture)($this->report, 'private-report');

    $membership = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->buyer->id, 'role' => 'owner', 'active' => false]);
    expect(($this->stats)())->toMatchArray(['privateQuestions' => 0, 'privateAnswered' => 0, 'privateOpened' => 0]);
    $membership->delete();
    $this->post($manage, $toggle(false))->assertRedirect($panel);
    expect(($this->state)()->payload)->not->toHaveKey('private_replies')->toHaveKey('visits');
    expect(($this->stats)())->toMatchArray(['privateQuestions' => 0, 'privateAnswered' => 0, 'privateOpened' => 0]);
    $this->get($shopper.'?reply='.$reply)->assertOk()->assertSeeText('Thanks for asking.');
    $this->post($manage, $toggle(true))->assertRedirect($panel);
    $this->get($shopper.'?reply='.$reply)->assertOk();
    expect(($this->state)()->payload['private_replies'])->not->toHaveKey('opens');
    config(['marketplace.return_study_members' => '']);
    $this->post($manage, $toggle(false))->assertRedirect($panel);
    expect(($this->state)()->payload)->not->toHaveKey('private_replies');
});

it('uses the recorded market handoff for both the repeat deadline and the original study window', function () {
    $this->freezeSecond();
    ($this->enroll)();
    $start = now('UTC')->toImmutable();
    $purchase = $start->addDay();
    $deadline = $purchase->addDays(60);
    foreach ([1 => 'shipping', 2 => 'pickup:4'] as $n => $group) {
        $placed = $n === 1 ? $purchase : $purchase->addDays(50);
        $order = Order::create(['checkout_id' => $n, 'provider_order_gid' => 'test-'.$n, 'number' => 'MB-'.$n,
            'identity_id' => $this->buyer->id, 'customer' => ['email' => $this->buyer->email], 'email_hash' => hash('sha256', $this->buyer->email),
            'group_key' => $group, 'total_cents' => 1000, 'merchandise_cents' => 1000, 'status' => 'paid',
            'test_mode' => false, 'created_at' => $placed, 'shipping_allocated_at' => $placed]);
        $line = $order->lines()->create(['maker_id' => $this->maker->id, 'listing_id' => 1, 'provider_line_gid' => 'fixture-'.$n,
            'title' => 'Cup', 'quantity' => 1, 'unit_price_cents' => 1000, 'maker_unit_cents' => 925, 'rate_id' => 1,
            'fulfillment_status' => 'fulfilled', 'fulfilled_at' => $n === 1 ? $placed : $deadline]);
    }
    $pickup = $line->eventPickup()->create(['market_id' => 1, 'organizer_assignment_id' => 1, 'organizer_identity_id' => 8,
        'status' => 'collected', 'terms' => ['starts_at' => $deadline->subHour()->toIso8601String(), 'ends_at' => $deadline->addHour()->toIso8601String()],
        'collected_at' => $deadline->addSecond(), 'resolve_at' => $deadline->addDay(), 'reminder_at' => $deadline->subDay()]);
    Audit::create(['action' => 'native.fulfillment.ready', 'subject_id' => $line->id, 'details' => [], 'created_at' => $deadline->subHours(2)]);
    $this->travel(92)->days();
    expect(($this->stats)())->toMatchArray(['retained' => 2, 'fulfilled' => 2, 'repeatEligible' => 1, 'repeat' => 0,
        'marketPickups' => 1, 'timed' => 1, 'onTime' => 1, 'collectionTimed' => 1]);
    $pickup->update(['collected_at' => $deadline]);
    expect(($this->stats)())->toMatchArray(['repeat' => 1, 'fulfilled' => 2]);
    $pickup->update(['collected_at' => $start->addDays(90)->addSecond()]);
    expect(($this->stats)())->toMatchArray(['retained' => 2, 'fulfilled' => 1, 'repeat' => 0, 'marketPickups' => 0, 'timed' => 0, 'collectionTimed' => 0]);
});

it('shows a private HQ report without customer data and excludes reversed and test orders from repurchase', function () {
    $this->actingAs($this->operator);
    ($this->capture)($this->hq, 'before');
    ($this->invite)();
    ($this->capture)($this->inbox, 'choice');
    ($this->enroll)();
    ($this->capture)($this->inbox, 'joined');
    $this->get($this->base.'/stories?feed=following')->assertOk();
    $this->travel(1)->day();
    $this->get($this->base.'/stories')->assertOk();
    $tenant = Tenant::create(['name' => 'Study', 'slug' => 'study-qa']);
    Store::create(['tenant_id' => $tenant->id, 'host' => 'feedback.market.test', 'name' => 'Markets', 'verified_at' => now()]);
    $data = ['number' => 'MM-PRIVATE', 'identity_id' => $this->buyer->id, 'customer' => ['email' => $this->buyer->email], 'email_hash' => hash('sha256', $this->buyer->email),
        'group_key' => 'pickup:4', 'total_cents' => 2000, 'merchandise_cents' => 2000, 'status' => 'paid', 'test_mode' => false, 'shipping_allocated_at' => now()];
    foreach (range(1, 6) as $n) {
        $order = Order::create(['checkout_id' => $n, 'provider_order_gid' => 'test-'.$n, 'number' => 'MB-'.$n, 'test_mode' => $n === 4,
            'group_key' => in_array($n, [2, 5, 6]) ? 'shipping' : 'pickup:4', 'review_required' => $n === 6,
            'status' => $n === 6 ? 'partially_refunded' : 'paid'] + $data);
        $line = $order->lines()->create(['maker_id' => $this->maker->id, 'listing_id' => 1, 'provider_line_gid' => 'fixture-'.$n, 'title' => 'Cup',
            'quantity' => 2, 'unit_price_cents' => 1000, 'maker_unit_cents' => 925, 'rate_id' => 1, 'fulfillment_status' => $n === 5 ? 'unfulfilled' : 'fulfilled',
            'fulfilled_at' => $n === 5 ? null : now(), 'refunded_quantity' => match ($n) {
                3 => 2, 6 => 1, default => 0
            }]);
        if (in_array($n, [1, 6])) {
            $args = ['order_id' => $order->id, 'request_id' => Str::uuid()->toString(), 'topic' => 'Orders', 'message' => 'Private damaged parcel'];
            $this->postJson($this->base.'/help', $args)->assertCreated();
            $this->post($this->base.'/help', $args)->assertRedirect();
        }
        if ($n === 1) {
            $firstPurchase = $order->created_at->toImmutable();
            $pickup = EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => 1, 'organizer_assignment_id' => 1, 'organizer_identity_id' => 8,
                'status' => 'collected', 'terms' => ['starts_at' => now()->subHour()->toIso8601String(), 'ends_at' => now()->addHour()->toIso8601String()], 'collected_at' => now(),
                'resolve_at' => now()->addDay(), 'reminder_at' => now()->subDay()]);
            Audit::create(['action' => 'native.fulfillment.ready', 'subject_id' => $line->id, 'details' => [], 'created_at' => now()->subHours(2)]);
        }
        if ($n === 2) {
            $repeat = $line;
        }
        $this->travel(1)->day();
    }
    expect(($this->stats)())->toMatchArray(['paid' => 5, 'retained' => 3, 'issues' => 2, 'repeatEligible' => 0, 'timed' => 1, 'onTime' => 1,
        'collectionTimed' => 1, 'collectedOnTime' => 1]);
    $this->travel(61)->days();
    $this->buyer->update(['video_notices_muted_at' => now()]);
    expect(($this->stats)())->toMatchArray(['paid' => 5, 'retained' => 3, 'fulfilled' => 2, 'marketPickups' => 1, 'repeatEligible' => 1, 'repeat' => 1, 'refunded' => 2, 'muted' => 1]);
    $this->get($this->hq)->assertOk()->assertSee('Return visits');
    ($this->capture)($this->hq, 'hq');
    ($this->capture)($this->report, 'report');
    $this->get($this->report)->assertOk()->assertSee('Repeat order fulfilled within 60 days')->assertSee('2 of 5')->assertSee('2 of 3')
        ->assertSee('Verified fulfillment')
        ->assertSee('Collected in pickup window')->assertDontSee('Private damaged parcel')->assertDontSee($this->buyer->email)->assertDontSee('MB-1')->assertSee('Unknown');
    $originalCollection = $pickup->collected_at;
    $pickup->update(['collected_at' => null]);
    expect(($this->stats)())->toMatchArray(['marketPickups' => 1, 'collectionTimed' => 0, 'collectedOnTime' => 0, 'fulfilled' => 1]);
    ($this->capture)($this->report, 'pickup-missing-time');
    $pickup->update(['collected_at' => $originalCollection->copy()->addHours(2)]);
    expect(($this->stats)())->toMatchArray(['timed' => 1, 'onTime' => 1, 'collectionTimed' => 1, 'collectedOnTime' => 0]);
    $pickup->update(['collected_at' => $originalCollection, 'private_details' => ['alternative_terms' => ['window' => 'Agreed separately']]]);
    expect(($this->stats)())->toMatchArray(['marketPickups' => 1, 'collectionTimed' => 0, 'collectedOnTime' => 0]);
    $pickup->update(['private_details' => null]);
    $terms = $pickup->terms;
    $pickup->update(['terms' => ['starts_at' => $terms['starts_at']]]);
    expect(($this->stats)())->toMatchArray(['collectionTimed' => 0, 'collectedOnTime' => 0]);
    $pickup->update(['terms' => $terms]);
    $secondHandoff = $repeat->fulfilled_at;
    $repeat->update(['fulfilled_at' => $firstPurchase->addDays(60)->addSecond()]);
    expect(($this->stats)())->toMatchArray(['repeatEligible' => 1, 'repeat' => 0, 'fulfilled' => 2]);
    $repeat->order->update(['created_at' => $firstPurchase]);
    $repeat->update(['fulfilled_at' => $firstPurchase->addDays(60)]);
    expect(($this->stats)())->toMatchArray(['repeatEligible' => 1, 'repeat' => 1, 'fulfilled' => 2]);
    $repeat->update(['fulfilled_at' => $secondHandoff]);
    $partiallyRefunded = $repeat->order;
    $partiallyRefunded->update(['status' => 'partially_refunded']);
    $repeat->update(['refunded_quantity' => 1]);
    expect(($this->stats)())->toMatchArray(['repeat' => 1, 'retained' => 3, 'fulfilled' => 2, 'refunded' => 3]);
    $partiallyRefunded->update(['fulfillment_details' => ['unallocated_refunds' => ['fixture']]]);
    expect(($this->stats)())->toMatchArray(['repeat' => 0, 'retained' => 2, 'fulfilled' => 1, 'refunded' => 3]);
    $partiallyRefunded->update(['fulfillment_details' => []]);
    $repeat->update(['refunded_quantity' => 2]);
    expect(($this->stats)())->toMatchArray(['repeat' => 0, 'retained' => 2, 'fulfilled' => 1, 'refunded' => 3]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->buyer->id, 'active' => false, 'role' => 'owner']);
    expect(($this->stats)())->toMatchArray(['paid' => 0, 'repeatEligible' => 0]);
});

it('reports only confirmed Shopify handoffs in the study window without treating them as repeat marketplace purchases', function () {
    $this->freezeSecond();
    ($this->enroll)();
    $this->travel(3)->days();
    $snapshot = ['mode' => 'live', 'maker_id' => $this->maker->id, 'domain' => 'fixture-shop.myshopify.com'];
    $record = function (int $id, array $checkout = [], array $receipt = []) use ($snapshot) {
        return Checkout::create($checkout + [
            'uuid' => Str::uuid(), 'session_hash' => 'fixture', 'identity_id' => $this->buyer->id,
            'provider' => MarketplaceHostedShopify::PROVIDER, 'group_key' => 'shop:'.$this->maker->id,
            'status' => 'paid', 'paid_at' => now(), 'expires_at' => now()->addDay(), 'provider_order_gid' => 'gid://shopify/Order/'.$id,
            'snapshot' => $snapshot, 'provider_cart' => ['receipt' => $receipt + [
                'number' => 'PRIVATE-HANDOFF-'.$id, 'test' => false, 'fee_cents' => 75, 'gross_cents' => 1200,
                'refund_cents' => 0, 'merchandise_cents' => 1200, 'units' => 1, 'fulfillment' => 'FULFILLED',
            ]],
        ]);
    };
    $record(1);
    $record(1, ['provider_order_gid' => ChannelPrivacy::orderReferences('gid://shopify/Order/1')[0]]);
    $record(2, ['status' => 'partially_refunded'], ['refund_cents' => 500, 'merchandise_cents' => 700, 'fulfillment' => 'UNFULFILLED']);
    $record(3, ['status' => 'refunded'], ['refund_cents' => 1200, 'merchandise_cents' => 0, 'units' => 0]);
    $record(4, [], ['fulfillment' => null]);
    $record(5, [], ['test' => true]);
    $record(6, [], ['fee_cents' => null]);
    $record(7, ['paid_at' => now()->subDays(4)]);
    $record(8, ['paid_at' => now()->addDay()]);
    $record(9, ['identity_id' => $this->vendor->id]);
    $record(10, ['group_key' => 'shop:9999']);
    $record(11, ['snapshot' => ['mode' => 'test', ...\Illuminate\Support\Arr::except($snapshot, 'mode')]]);
    $staffShop = Maker::create(['name' => 'Staff Shop', 'slug' => 'staff-shop', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Internal fixture']);
    Membership::create(['maker_id' => $staffShop->id, 'identity_id' => $this->buyer->id, 'role' => 'owner', 'active' => false]);
    $record(12, ['group_key' => 'shop:'.$staffShop->id, 'snapshot' => [...$snapshot, 'maker_id' => $staffShop->id]]);
    expect(($this->stats)())->toMatchArray(['shopifyPaid' => 4, 'shopifyRefunded' => 2, 'shopifyRetained' => 3,
        'shopifyWithStatus' => 2, 'shopifyFulfilled' => 1, 'buyers' => 0, 'repeatEligible' => 0, 'repeat' => 0]);
    expect(($this->state)()->payload)->toHaveKeys(['since'])->and(count(($this->state)()->payload))->toBe(1);
    $this->actingAs($this->operator)->get($this->report)->assertOk()->assertSeeText('Shopify handoffs')->assertSeeText('0 marketplace buyers')
        ->assertSeeText('2 of 3')->assertSeeText('1 of 2')->assertDontSee('PRIVATE-HANDOFF')->assertDontSee('fixture-shop.myshopify.com')
        ->assertDontSee($this->buyer->email);
    ($this->capture)($this->report, 'shopify');
    $this->post($this->manage, ['enabled' => 0, 'version' => $this->study->choice($this->buyer)['version']])->assertRedirect($this->inbox);
    expect(($this->stats)())->toMatchArray(['shopifyPaid' => 0, 'shopifyFulfilled' => 0]);
    Http::assertNothingSent();
});

it('measures one invited cohort across different first visits, questions, mutes and orders', function () {
    // Fixture timestamps are shared across eight enrollments. Keep the clock still through those requests.
    $this->freezeSecond();
    $people = collect(range(1, 8))->map(fn ($id) => Identity::create(['email' => "study-$id@example.test", 'active' => true]));
    config(['marketplace.return_study_members' => $people->pluck('id')->implode(',')]);
    $this->maker->update(['approved_at' => now()]);
    $film = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Glazing a cup', 'format' => 'short', 'theme' => 'behind-the-scenes',
        'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now(), 'revision' => 2]);
    Storage::fake('marketplace_video');
    Storage::disk('marketplace_video')->put('render.mp4', 'local fixture');
    $base = ['video_id' => $film->id, 'video_revision' => 2, 'status' => 'published', 'published_at' => now()];
    foreach ($people as $index => $person) {
        $this->study->choose($person, true, $this->study->choice($person)['version']);
        DB::table('marketplace_customer_profiles')->insert(['identity_id' => $person->id, 'town' => $index < 5 ? 'Easley' : 'Greenville']);
        $this->withSession(['marketplace_identity' => $person->id])->get($this->base.'/stories?feed=following')->assertOk();
        $question = CommunityEntry::create($base + ['identity_id' => $person->id, 'actor_kind' => 'customer', 'request_key' => Str::uuid(), 'public_name' => 'Member', 'body' => 'Could this go in the dishwasher?']);
        if ($index < 6) {
            $reply = CommunityEntry::create($base + ['identity_id' => $this->vendor->id, 'actor_kind' => 'maker', 'maker_id' => $this->maker->id, 'parent_id' => $question->id, 'request_key' => Str::uuid(), 'public_name' => 'Sage', 'body' => 'Yes, on the top rack.']);
            if ($index < 5) {
                $this->get($this->base.'/watch/'.$film->id.'?comments='.$film->id.'&answer='.$reply->id)->assertOk();
            }
            if ($index < 4) {
                DB::table('marketplace_community_likes')->insert(['identity_id' => $person->id, 'entry_id' => $reply->id]);
            }
        }
    }
    $this->travel(2)->days();
    foreach ($people->take(4) as $person) {
        $this->withSession(['marketplace_identity' => $person->id])->get($this->base.'/stories')->assertOk();
    }
    $this->travel(10)->days();
    foreach ($people->take(6) as $person) {
        $this->withSession(['marketplace_identity' => $person->id])->get($this->base.'/stories')->assertOk();
    }
    $people[3]->update(['video_notices_muted_at' => now()]);
    $videoPreferences = app(\App\Services\Marketplace\VideoAlertPreferences::class);
    $videoPreferences->set($people[3], $film->id, false);
    $videoPreferences->set($people[4], $film->id, false);
    $videoPreferences->set($this->vendor, $film->id, false);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $people[0]->id, 'high_id' => $people[6]->id, 'high_blocked' => true]);
    $this->travel(20)->days();
    expect(($this->stats)())->toMatchArray(['joined' => 8, 'visitors' => 8, 'day7' => 8, 'back7' => 4, 'day28' => 8, 'back28' => 6,
        'questions' => 8, 'answered' => 6, 'helpful' => 4, 'opened' => 5, 'muted' => 2, 'blocked' => 1, 'new' => 5, 'slots' => 8]);
    $this->actingAs($this->operator)->get($this->report)->assertOk()->assertSee('83.3%')->assertSee('5 of 6')->assertDontSee('top rack');
    ($this->capture)($this->report, 'cohort');
});
