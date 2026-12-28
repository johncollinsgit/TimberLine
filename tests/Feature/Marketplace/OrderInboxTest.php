<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\OrderCorrespondence;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->freezeSecond();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'everbranch']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortByDesc(fn ($route) => $route->named('marketplace.public.*')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->chat = app(OrderCorrespondence::class);
    $this->buyer = Identity::create(['email' => 'buyer@example.test', 'active' => true, 'name' => 'Private shopper']);
    $this->seller = Identity::create(['email' => 'seller@example.test', 'active' => true]);
    $this->other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $this->shops = collect(['Clay Studio', 'Ink Studio'])->map(function ($name) {
        $maker = Maker::create(['name' => $name, 'slug' => Str::slug($name), 'status' => 'approved', 'city' => 'Easley', 'story' => 'Studio']);
        $maker->memberships()->create(['identity_id' => $this->seller->id, 'role' => 'owner', 'active' => true]);

        return $maker;
    });
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'provider' => 'stripe', 'session_hash' => hash('sha256', 'test'),
        'expires_at' => now()->addHour(), 'group_key' => 'shipping', 'status' => 'paid', 'snapshot' => []]);
    $this->sale = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'pi_fixture',
        'number' => 'MM-1042', 'identity_id' => $this->buyer->id, 'customer' => ['email' => $this->buyer->email],
        'email_hash' => hash('sha256', $this->buyer->email), 'group_key' => 'shipping', 'status' => 'paid',
        'test_mode' => false, 'merchandise_cents' => 3000, 'total_cents' => 3000]);
    foreach ([$this->shops[0], $this->shops[0], $this->shops[1]] as $index => $shop) {
        $this->sale->lines()->create(['maker_id' => $shop->id, 'listing_id' => $index + 1, 'rate_id' => 1, 'provider_line_gid' => 'li_'.$index,
            'title' => 'Private item', 'quantity' => 1, 'unit_price_cents' => 1000, 'maker_unit_cents' => 800]);
    }
    $this->append = fn (Maker $shop, bool $owner, string $action, array $extra = []) => $this->chat->append(
        $this->sale->id, $shop->id, $owner ? $this->seller : $this->buyer, $owner,
        $extra + ['request_id' => (string) Str::uuid(), 'action' => $action, 'body' => 'Private text']
    );
});

test('order inbox groups by shop, preserves read snapshots and isolates both roles on a single receipt', function (): void {
    [$first, $second] = $this->shops;
    foreach ($this->shops as $shop) {
        ($this->append)($shop, false, 'allow');
        ($this->append)($shop, false, 'message');
        ($this->append)($shop, true, 'message');
        $this->travel(1)->minute();
    }
    $context = $this->chat->read($this->sale->id, $first->id, $this->buyer, false);
    ($this->append)($first, true, 'message');
    DB::enableQueryLog();
    $rows = $this->chat->inbox($this->buyer);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(count($queries))->toBeLessThanOrEqual(6)
        ->and($rows->pluck('detail')->all())->toBe(['Clay Studio', 'Ink Studio'])
        ->and($rows->pluck('unread')->all())->toBe([2, 1])
        ->and($rows[0])->toMatchArray(['key' => 'order-'.$this->sale->id.'-'.$first->id, 'name' => 'Order MM-1042', 'tag' => 'Shipping',
            'url' => route('marketplace.public.account.order-contact', [$this->sale->id, $first->id, 'inbox' => 1])])
        ->and($rows->toJson())->not->toContain('Private', '@example.test')
        ->and($this->chat->inbox($this->other))->toBeEmpty()
        ->and($this->chat->inbox($this->other, $first))->toBeEmpty();
    expect(fn () => $this->chat->markInboxRead($this->other, $context, false))->toThrow(HttpException::class);
    $this->chat->markInboxRead($this->buyer, $context, false);
    expect($this->chat->inbox($this->buyer)->pluck('unread')->all())->toBe([1, 1]);
    $this->chat->markInboxRead($this->buyer, $this->chat->read($this->sale->id, $first->id, $this->buyer, false), false);
    $shopRow = $this->chat->inbox($this->seller, $first)->sole();
    expect($shopRow)->toMatchArray(['detail' => 'Shopper', 'unread' => 1,
        'url' => route('marketplace.public.maker.order-contact', [$this->sale->id, $first->id, 'inbox' => 1])])
        ->and(json_encode($shopRow))->not->toContain('Private', '@example.test');
    $this->chat->markInboxRead($this->seller, $this->chat->read($this->sale->id, $first->id, $this->seller, true), true);
    expect($this->chat->inbox($this->seller, $first)->sole()['unread'])->toBe(0)
        ->and($this->chat->inbox($this->seller, $second)->sole()['unread'])->toBe(1)
        ->and($this->chat->inbox($this->buyer)->pluck('unread')->all())->toBe([0, 1]);
    Http::assertNothingSent();
});

test('only opening an authorized inbox order marks its recipient’s messages as read', function (): void {
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $shop = $this->shops[0];
    ($this->append)($shop, false, 'allow');
    ($this->append)($shop, false, 'message');
    ($this->append)($shop, true, 'message');
    $url = $this->chat->inbox($this->buyer)->sole()['url'];
    $ownerUrl = $this->chat->inbox($this->seller, $shop)->sole()['url'];
    $this->withSession(['marketplace_identity' => $this->other->id])->get($url)->assertNotFound();
    $this->get($ownerUrl)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get(strtok($url, '?'))->assertOk();
    $this->get($url.'&inline=1')->assertOk();
    $this->get($url, ['Purpose' => 'prefetch'])->assertOk();
    expect($this->chat->inbox($this->buyer)->sole()['unread'])->toBe(1);
    $this->get($url)->assertOk()->assertSeeText('Private text')->assertSee('data-inbox-row="Orders"', false);
    expect($this->chat->inbox($this->buyer)->sole()['unread'])->toBe(0)
        ->and($this->chat->inbox($this->seller, $shop)->sole()['unread'])->toBe(1);
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($ownerUrl)->assertOk()->assertSeeText('Private text');
    expect($this->chat->inbox($this->seller, $shop)->sole()['unread'])->toBe(0);
});

test('private notes, consent changes and collector messages never start, bump or clear a shared conversation', function (): void {
    [$shop, $other] = $this->shops;
    $this->sale->update(['group_key' => 'pickup:1']);
    ($this->append)($other, true, 'note');
    ($this->append)($shop, false, 'allow');
    expect($this->chat->inbox($this->buyer))->toBeEmpty()
        ->and($this->chat->inbox($this->seller, $other))->toBeEmpty();
    ($this->append)($shop, false, 'message');
    $last = now()->toIso8601String();
    $this->travel(10)->minutes();
    ($this->append)($shop, true, 'call');
    ($this->append)($shop, false, 'contact', ['invite' => true, 'name' => 'Private collector', 'email' => $this->other->email]);
    $entry = Operation::where('kind', OrderCorrespondence::KIND)->latest('id')->firstOrFail();
    $recipient = $entry->payload['contact']['key'];
    foreach (['accept', 'message'] as $action) {
        $this->chat->pickupChat($entry->id, $this->other, compact('action', 'recipient') + ['request_id' => (string) Str::uuid(), 'body' => 'Private arrival']);
    }
    ($this->append)($shop, false, 'stop');
    expect(fn () => ($this->append)($shop, true, 'message'))->toThrow(HttpException::class);
    $journal = $entry->fresh()->payload;
    $journal['requests'] = array_fill_keys(array_keys($journal['requests']), true);
    $entry->update(['payload' => $journal]);
    $buyer = $this->chat->inbox($this->buyer)->sole();
    $owner = $this->chat->inbox($this->seller, $shop)->sole();
    expect($buyer['time']->toIso8601String())->toBe($last)->and($owner['time']->toIso8601String())->toBe($last)
        ->and($owner['tag'])->toBe('Pickup')->and($owner['unread'])->toBe(1)
        ->and($this->chat->inbox($this->other))->toBeEmpty()
        ->and(json_encode([$buyer, $owner]))->not->toContain('Private', '@example.test');
    $this->chat->markInboxRead($this->seller, $this->chat->read($this->sale->id, $shop->id, $this->seller, true), true);
    expect(DB::table('marketplace_customer_notifications')->whereNull('read_at')->where('kind', 'maker_order_message')->count())->toBe(1)
        ->and($this->chat->inbox($this->seller, $shop)->sole()['unread'])->toBe(0);
});

test('a journal cannot grant access after an order hold, conflicting identity, shop removal or owner revocation', function (): void {
    $shop = $this->shops[0];
    $this->sale->update(['identity_id' => null]);
    ($this->append)($shop, false, 'allow');
    ($this->append)($shop, true, 'message');
    expect($this->chat->inbox($this->buyer))->toHaveCount(1);
    foreach ([['test_mode' => true], ['review_required' => true], ['status' => 'pending'], ['identity_id' => $this->other->id],
        ['customer' => ['email' => $this->other->email]], ['email_hash' => hash('sha256', $this->other->email)]] as $change) {
        $before = $this->sale->fresh()->only(array_keys($change));
        $this->sale->update($change);
        expect($this->chat->inbox($this->buyer))->toBeEmpty()->and($this->chat->inbox($this->seller, $shop))->toBeEmpty();
        $this->sale->update($before);
    }
    $entry = Operation::where('kind', OrderCorrespondence::KIND)->sole();
    $journal = $entry->payload;
    foreach ([['buyer' => $this->other->id], ['maker' => $this->shops[1]->id], ['hash' => hash('sha256', $this->other->email)]] as $change) {
        $entry->update(['payload' => $change + $journal]);
        expect($this->chat->inbox($this->buyer))->toBeEmpty()->and($this->chat->inbox($this->seller, $shop))->toBeEmpty();
    }
    $entry->update(['payload' => $journal]);
    $this->buyer->update(['active' => false]);
    expect($this->chat->inbox($this->buyer))->toBeEmpty()->and($this->chat->inbox($this->seller, $shop))->toBeEmpty();
    $this->buyer->update(['active' => true]);
    $shop->memberships()->update(['active' => false]);
    expect($this->chat->inbox($this->seller, $shop))->toBeEmpty()->and($this->chat->inbox($this->buyer))->toHaveCount(1);
    $shop->update(['status' => 'pending']);
    expect($this->chat->inbox($this->buyer))->toBeEmpty();
});

test('a maker, shopper and organizer can distinguish shared order, market and private threads', function (): void {
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $export = getenv('MARKETPLACE_INBOX_RETURN_FIXTURES') === '1';
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    if ($export) {
        $this->withVite();
    }
    $save = function ($response, $name) use ($export) {
        if ($export) {
            $dir = storage_path('framework/testing/marketplace-messages');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/desk-'.$name.'.html', $response->getContent());
        }
    };
    \Illuminate\Support\Facades\Mail::fake();
    $site = 'https://marketsandmakers.test';
    $shop = $this->shops[0];
    $shop->update(['image_url' => '/images/marketplace/categories/ceramics.jpg']);
    ($this->append)($shop, false, 'allow');
    ($this->append)($shop, false, 'message', ['body' => 'Can I update my shipping address?']);
    $as = fn ($member) => $this->withSession(['marketplace_identity' => $member->id]);
    $market = \App\Models\Marketplace\Market::create(['name' => 'Travelers Rest Market', 'slug' => 'tr-fixture', 'status' => 'published', 'address' => 'Square', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3), 'created_by' => 1]);
    \App\Models\Marketplace\MarketOrganizer::create(['market_id' => $market->id, 'requested_name' => $market->name, 'status' => 'approved', 'identity_id' => $this->seller->id]);
    $note = fn ($body) => ['request_id' => (string) Str::uuid(), 'body' => $body];
    $as($this->buyer)->post($site.'/account/markets/'.$market->id.'/contact', $note('Which entrance is best for strollers?'))->assertRedirect()->assertSessionHasNoErrors();
    $eventId = Operation::where('kind', 'mm_inquiry_message')->sole()->subject_id;
    $url = $site.'/account/makers/'.$shop->id.'/messages';
    $this->post($url, ['action' => 'follow_to_chat'])->assertRedirect();
    $this->post($url, ['action' => 'send'] + $note('Will you have the blue glaze on Saturday?'))->assertRedirect()->assertSessionHasNoErrors();
    $thread = DB::table('marketplace_maker_conversations')->sole()->id;
    $path = $site.'/maker/'.$shop->id;
    $as($this->seller)->post($path.'/messages/'.$thread, ['action' => 'send'] + $note('Yes! I’ll have a fresh batch of mugs at booth 12.'))->assertRedirect()->assertSessionHasNoErrors();
    $as($this->buyer)->post($url, ['action' => 'send'] + $note('Could you bring the matching pitcher too?'))->assertRedirect();
    $index = $site.'/account/messages';
    $save($this->get($index)->assertOk()->assertSeeText('Travelers Rest Market')->assertSeeText('Shipping')->assertSeeText('Clay Studio')
        ->assertDontSee('Can I update my shipping address?')->assertDontSee('matching pitcher'), 'personal');
    $save($this->get($url)->assertOk()->assertSee('matching pitcher'), 'buyer');
    $save($as($this->seller)->get($path.'/audience')->assertOk()->assertSee('Order MM-1042')->assertSee('Shipping')
        ->assertSee('Private shopper')->assertDontSee('matching pitcher')->assertDontSee($this->buyer->email), 'maker');
    $save($this->get($path.'/messages/'.$thread)->assertOk()->assertSee('matching pitcher'), 'room');
    $save($this->get($site.'/maker/orders/'.$this->sale->id.'/shops/'.$shop->id.'/contact?inbox=1')->assertOk()->assertSee('shipping address'), 'order');
    $save($this->get($index.'?inquiries='.$market->id)->assertOk()->assertSeeText('Travelers Rest Market')->assertDontSee('MM-1042'), 'organizer');
    $save($this->get($site.'/account/market-messages/'.$eventId)->assertOk()->assertSeeText('strollers')->assertDontSee('matching pitcher'), 'event');
});
