<?php

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;
use App\Models\Marketplace\SupportMessage;
use App\Models\Tenant;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'feedback.market.test']);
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
    $this->question = 'Would you buy again?';
    $this->asBuyer = ['marketplace_identity' => $this->buyer->id];
});

test('one private answer per maker and order survives retries, changes and removal', function (): void {
    $other = Maker::create(['name' => 'Thread Studio', 'slug' => 'threads', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Local textiles']);
    $this->line->replicate()->fill(['provider_line_gid' => 'fixture-2'])->save();
    $this->line->replicate()->fill(['provider_line_gid' => 'fixture-3', 'maker_id' => $other->id])->save();
    $page = $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()->assertSee('Report a problem');
    expect(substr_count($page->getContent(), $this->question))->toBe(2)
        ->and($page->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $this->post($this->answer, ['answer' => 'maybe'])->assertUnprocessable();
    $this->post($this->answer, ['answer' => ['yes']])->assertUnprocessable();
    $this->post($this->answer)->assertUnprocessable();
    $this->post($this->receipt.'/feedback/99999', ['answer' => 'no'])->assertNotFound();
    foreach (['yes', 'yes', 'no'] as $choice) {
        $this->post($this->answer, ['answer' => $choice, 'identity_id' => $this->vendor->id, 'maker_id' => $other->id])
            ->assertRedirect($this->receipt.'#feedback-'.$this->maker->id);
        $saved = Operation::where('kind', 'mm_order_feedback')->sole();
        expect($saved->payload)->toBe(['identity_id' => $this->buyer->id, 'maker_id' => $this->maker->id, 'answer' => $choice])
            ->and($saved->status)->toBe('saved')
            ->and($saved->getRawOriginal('payload'))->not->toContain('"answer"', 'identity_id');
        $this->get($this->receipt)->assertOk()->assertSee('value="'.$choice.'" aria-pressed="true"', false)
            ->assertSee('Remove answer')->assertSee('Report a problem');
    }
    $this->post($this->receipt.'/feedback/'.$other->id, ['answer' => 'yes'])->assertRedirect();
    expect(Operation::where('kind', 'mm_order_feedback')->count())->toBe(2);
    $this->delete($this->answer)->assertRedirect();
    $this->delete($this->answer)->assertRedirect();
    expect(Operation::where('kind', 'mm_order_feedback')->sole()->payload['maker_id'])->toBe($other->id);
    $this->get($this->receipt)->assertDontSee('value="no" aria-pressed="true"', false)->assertSee('Report a problem');
    Queue::assertNothingPushed();
});

test('only the verified buyer can see and change their answer, including guest orders', function (): void {
    $this->post($this->answer, ['answer' => 'yes'])->assertForbidden();
    $this->delete($this->answer)->assertForbidden();
    $this->order->update(['identity_id' => null]);
    $this->withSession($this->asBuyer)->post($this->answer, ['answer' => 'no'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($this->receipt)->assertNotFound();
    $this->post($this->answer, ['answer' => 'yes'])->assertNotFound();
    $this->delete($this->answer)->assertNotFound();
    $this->get($this->base.'/makers/sage-studio')->assertOk()->assertDontSee($this->question)
        ->assertDontSee('mm_order_feedback')->assertDontSee('Remove answer')->assertDontSee($this->buyer->email);
    $this->get($this->base.'/maker/'.$this->maker->id)->assertOk()->assertDontSee($this->question)
        ->assertDontSee('mm_order_feedback')->assertDontSee('Remove answer');
    $this->order->update(['identity_id' => $this->vendor->id]);
    $this->withSession($this->asBuyer)->post($this->answer, ['answer' => 'yes'])->assertNotFound();
    $this->delete($this->answer)->assertNotFound();
    $this->order->update(['identity_id' => null, 'email_hash' => hash('sha256', $this->vendor->email)]);
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($this->receipt)->assertOk()->assertDontSee('Remove answer');
    $this->post($this->answer, ['answer' => 'yes'])->assertNotFound();
    $this->delete($this->answer)->assertNotFound();
    expect(Operation::where('kind', 'mm_order_feedback')->sole()->payload['answer'])->toBe('no');
});

test('only retained and fulfilled purchases qualify, with a fresh check on every write', function (): void {
    $this->withSession($this->asBuyer);
    $reject = function (): void {
        $this->get($this->receipt)->assertOk()->assertDontSee($this->question)->assertSee('Report a problem');
        $this->post($this->answer, ['answer' => 'yes'])->assertConflict();
    };
    foreach ([
        [$this->order, 'test_mode', true], [$this->order, 'review_required', true], [$this->order, 'status', 'cancelled'],
        [$this->order, 'total_cents', 0], [$this->order, 'fulfillment_details', ['stripe_disputes' => ['pending']]],
        [$this->order, 'fulfillment_details', ['unallocated_refunds' => ['pending']]],
        [$this->line, 'fulfilled_at', null], [$this->line, 'fulfilled_at', now()->addHour()],
        [$this->line, 'fulfillment_status', 'ready'], [$this->line, 'refunded_quantity', 2], [$this->line, 'discount_cents', 2000],
    ] as [$model, $field, $value]) {
        $original = $model->refresh()->$field;
        $model->update([$field => $value]);
        $reject();
        $model->update([$field => $original]);
    }
    $refund = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'native_refund', 'status' => 'sending', 'subject_id' => $this->line->id, 'payload' => []]);
    $reject();
    $refund->delete();
    $membership = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->buyer->id, 'role' => 'owner', 'active' => true]);
    $reject();
    $membership->delete();
    $case = $this->line->returns()->create(['request_key' => (string) Str::uuid(), 'quantity' => 1, 'buyer_message' => 'Packing damage.', 'status' => 'requested']);
    $reject();
    $case->update(['status' => 'declined']);
    $this->line->update(['refunded_quantity' => 1]);
    $this->get($this->receipt)->assertSee($this->question);
    $this->post($this->answer, ['answer' => 'yes'])->assertRedirect();
    $this->line->update(['refunded_quantity' => 2]);
    $reject();
    $this->get($this->receipt)->assertSee('Remove answer');
    $this->delete($this->answer)->assertRedirect();
    expect(Operation::where('kind', 'mm_order_feedback')->count())->toBe(0);
});

test('event pickup must be collected or shipped and free from pending refund claims', function (): void {
    $this->withSession($this->asBuyer);
    $this->order->update(['group_key' => 'pickup:4', 'fulfillment_details' => ['pickup' => ['name' => 'Market', 'address' => 'Main St', 'instructions' => 'Meet at booth 2']]]);
    $pickup = EventPickupLine::create(['order_line_id' => $this->line->id, 'market_id' => 1, 'organizer_assignment_id' => 1,
        'organizer_identity_id' => 2, 'status' => 'reserved', 'terms' => ['market' => 'Saturday market', 'terms' => 'Collect today.', 'kind' => 'resellable'],
        'reminder_at' => now(), 'resolve_at' => now()->addDay()]);
    $this->get($this->receipt)->assertOk()->assertDontSee($this->question);
    $this->post($this->answer, ['answer' => 'no'])->assertConflict();
    $pickup->update(['status' => 'collected']);
    $this->post($this->answer, ['answer' => 'no'])->assertConflict();
    $pickup->update(['collected_at' => now()->addHour()]);
    $this->post($this->answer, ['answer' => 'no'])->assertConflict();
    $this->get($this->receipt)->assertDontSee('pickup-progress');
    $pickup->update(['collected_at' => now()]);
    $this->get($this->receipt)->assertSee($this->question)->assertSee('1 pickup');
    $this->post($this->answer, ['answer' => 'no'])->assertRedirect();
    $pickup->update(['refund_key' => (string) Str::uuid()]);
    $this->post($this->answer, ['answer' => 'yes'])->assertConflict();
    $this->get($this->receipt)->assertDontSee('pickup-progress');
    $pickup->update(['status' => 'shipped', 'refund_key' => null, 'collected_at' => null]);
    $this->get($this->receipt)->assertDontSee('pickup-progress')->assertDontSee('>Collected</strong>', false);
    $this->post($this->answer, ['answer' => 'yes'])->assertRedirect();
});

test('the buyer can report an issue privately without answering or disclosing feedback', function (): void {
    $tenant = Tenant::create(['name' => 'Support', 'slug' => 'support-order']);
    Store::create(['tenant_id' => $tenant->id, 'host' => 'feedback.market.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->line->update(['fulfilled_at' => null]);
    $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()->assertDontSee($this->question)
        ->assertSee('Report a problem')->assertSee('action="'.$this->base.'/help"', false);
    $report = ['order_id' => $this->order->id, 'request_id' => (string) Str::uuid(), 'topic' => 'Orders', 'message' => 'Where is my package?'];
    $this->withSession(['marketplace_identity' => $this->vendor->id])->post($this->base.'/help', $report)->assertNotFound();
    $this->withSession($this->asBuyer)->post($this->base.'/help', $report)
        ->assertStatus(303)->assertRedirect($this->receipt.'#order-help-receipt');
    expect(SupportMessage::sole()->body)->toBe("Orders\n\nOrder MM-PRIVATE\n\nWhere is my package?")
        ->and(Operation::where('kind', 'mm_order_feedback')->count())->toBe(0);
    $this->get($this->receipt)->assertOk()->assertSee('Private report received')
        ->assertSee('MM-'.SupportMessage::sole()->id)->assertDontSee($report['message']);
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($this->receipt)->assertNotFound();
});

test('the receipt retains its newest private report through retries and a return visit', function (): void {
    $tenant = Tenant::create(['name' => 'Support', 'slug' => 'support-receipt']);
    $store = Store::create(['tenant_id' => $tenant->id, 'host' => 'feedback.market.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->withSession($this->asBuyer);
    $report = ['order_id' => $this->order->id, 'request_id' => (string) Str::uuid(), 'topic' => 'Orders', 'message' => 'A first private order question.'];
    $first = $this->postJson($this->base.'/help', $report)->assertCreated()->json('reference');
    $new = ['request_id' => (string) Str::uuid(), 'message' => 'A new private report about the same order.'] + $report;
    $last = $this->postJson($this->base.'/help', $new)->assertCreated()->json('reference');
    $this->postJson($this->base.'/help', $report)->assertOk()->assertExactJson(['reference' => $first]);
    $this->flushSession();
    $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()
        ->assertSee('Private report received')->assertSee($last)->assertDontSee($first)
        ->assertDontSee($report['message'])->assertDontSee($new['message']);
    expect(SupportMessage::count())->toBe(2)
        ->and(Operation::where('kind', 'mm_order_support_receipt')->count())->toBe(1);

    $other = Tenant::create(['name' => 'Other support', 'slug' => 'other-support']);
    $store->update(['tenant_id' => $other->id]);
    $this->get($this->receipt)->assertOk()->assertDontSee('Private report received')->assertDontSee($last);
    Http::assertNothingSent();
});

test('a signed-in shopper can reopen a collected pottery order', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'stoneware-cup', 'title' => 'Speckled stoneware cup',
        'variant_label' => 'Oat glaze · 10 oz', 'category' => 'Pottery', 'description' => 'Made by hand',
        'images' => [], 'price_cents' => 1000, 'status' => 'approved']);
    $this->order->update(['group_key' => 'pickup:4', 'number' => 'MB-1042', 'fulfillment_details' => ['pickup' => ['name' => 'Spring Market', 'address' => 'Downtown Easley']]]);
    $this->line->update(['title' => $listing->title, 'listing_id' => $listing->id]);
    $checkout = \App\Models\Marketplace\Checkout::create([
        'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
        'group_key' => 'pickup:4', 'status' => 'paid', 'snapshot' => ['lines' => [[
            'listing_id' => $listing->id, 'maker_id' => $this->maker->id, 'images' => ['/images/marketplace/categories/ceramics.jpg'],
            'receipt_option' => $listing->receiptOption(),
        ]]], 'expires_at' => now()->addDay(),
    ]);
    $this->order->update(['checkout_id' => $checkout->id]);
    $listing->update(['variant_label' => 'Moss glaze · 14 oz', 'price_cents' => 1500]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $page = $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()
        ->assertSee('Collected')->assertSee('Speckled stoneware cup')->assertSee('Oat glaze · 10 oz')
        ->assertDontSee('Moss glaze · 14 oz')->assertSee('$20.00')->assertSee('Report a problem');
    $history = $this->get($this->base.'/account/orders')->assertOk()->assertSee('MB-1042')->assertSee('Oat glaze · 10 oz')
        ->assertDontSee('Moss glaze · 14 oz');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/pickup.html', $page->getContent());
        file_put_contents($dir.'/history.html', $history->getContent());
        $tenant = Tenant::create(['name' => 'Support', 'slug' => 'pickup-support-capture']);
        Store::create(['tenant_id' => $tenant->id, 'host' => 'feedback.market.test', 'name' => 'Markets', 'verified_at' => now()]);
        $this->postJson($this->base.'/help', [
            'request_id' => (string) Str::uuid(), 'order_id' => $this->order->id,
            'topic' => 'Orders', 'message' => 'A private question about my purchase.',
        ])->assertCreated();
        file_put_contents($dir.'/pickup-reported.html', $this->get($this->receipt)->assertSee('Private report received')->getContent());
    }
    $page->assertSee('Shop Sage Studio again')->assertSee('1 pickup');
    config(['marketplace.product_reviews' => true]);
    $this->get($this->receipt.'/lines/'.$this->line->id.'/review')->assertOk()
        ->assertSee('Oat glaze · 10 oz')->assertDontSee('Moss glaze · 14 oz')->assertSee('Submit public review');
    config(['marketplace.product_reviews' => false]);
    $shop = $this->get($this->base.'/makers/sage-studio')->assertOk()->assertSee('Sage Studio');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        file_put_contents($dir.'/pickup-shop.html', $shop->getContent());
    }

    $this->line->update(['refunded_quantity' => 1]);
    $this->get($this->receipt)->assertOk()->assertSee('1 refunded')->assertSee('Collected')->assertSee('1 pickup');
    $this->line->update(['refunded_quantity' => 2]);
    $refundPage = $this->get($this->receipt)->assertOk()->assertSee('>Refunded</strong>', false)
        ->assertSee('Original total')->assertSee('$20.00')->assertSee('Oat glaze · 10 oz')->assertSee('Report a problem')
        ->assertDontSee('Collected')->assertDontSee('pickup-progress')->assertDontSee('Request a return');
    $refundHistory = $this->get($this->base.'/account/orders')->assertOk()->assertSee('>Refunded</span>', false)
        ->assertSee('Oat glaze · 10 oz')->assertDontSee('Collected');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        file_put_contents($dir.'/pickup-refunded.html', $refundPage->getContent());
        file_put_contents($dir.'/history-refunded.html', $refundHistory->getContent());
    }
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($this->receipt)->assertNotFound();
});

test('an older receipt does not borrow option names from the current catalog or another maker', function (): void {
    $checkout = \App\Models\Marketplace\Checkout::create([
        'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
        'group_key' => 'shipping', 'status' => 'paid', 'snapshot' => ['lines' => [
            ['listing_id' => $this->line->listing_id, 'maker_id' => $this->maker->id + 1,
                'receipt_option' => ['label' => 'Other maker’s selection']],
            ['listing_id' => $this->line->listing_id, 'maker_id' => $this->maker->id],
        ]], 'expires_at' => now()->addDay(),
    ]);
    $this->order->update(['checkout_id' => $checkout->id]);
    $this->withSession($this->asBuyer)->get($this->receipt)->assertOk()->assertSee('Green mug')
        ->assertDontSee('Other maker’s selection')->assertDontSee('Default Title');
    $this->get($this->base.'/account/orders')->assertOk()->assertDontSee('Other maker’s selection');
});

test('one retained pickup earns one personal stamp across retries and resets after the last refund', function (): void {
    $this->order->update(['group_key' => 'pickup:4']);
    $second = $this->line->replicate()->fill(['provider_line_gid' => 'fixture-2']);
    $second->save();
    $this->withSession($this->asBuyer);
    foreach (range(1, 2) as $_) {
        $page = $this->get($this->receipt)->assertOk()->assertSee('1 pickup')->assertSee('Next stamp at 3')
            ->assertSee('Shop Sage Studio again')->assertDontSee('MarketPerks')->assertSee('Report a problem privately');
        expect(substr_count($page->getContent(), 'class="pickup-progress"'))->toBe(1);
    }
    $second->update(['refunded_quantity' => 2]);
    $this->line->update(['refunded_quantity' => 1]);
    $this->get($this->receipt)->assertSee('1 pickup');
    $this->maker->update(['status' => 'pending']);
    $this->get($this->receipt)->assertDontSee('Shop Sage Studio again')->assertSee('View my Passport');
    $this->line->update(['refunded_quantity' => 2]);
    $this->get($this->receipt)->assertDontSee('pickup-progress');
});

test('no pickup stamps for shipping, guest matches, self-purchases, tests or unconfirmed handoffs', function (): void {
    $this->withSession($this->asBuyer);
    $reject = function (): void {
        $this->get($this->receipt)->assertOk()->assertDontSee('pickup-progress');
        $passport = app(\App\Services\Marketplace\MarketPassport::class)->forMember($this->buyer);
        expect($passport['stamps']->firstWhere('icon', 'pickup')['count'])->toBe(0);
    };
    $reject();
    $this->order->update(['group_key' => 'pickup:4']);
    $this->order->refresh();
    foreach (['identity_id' => null, 'test_mode' => true, 'review_required' => true, 'status' => 'cancelled', 'total_cents' => 0] as $key => $value) {
        $original = $this->order->$key;
        $this->order->update([$key => $value]);
        $reject();
        $this->order->update([$key => $original]);
    }
    foreach ([null, now()->addHour()] as $time) {
        $this->line->update(['fulfilled_at' => $time]);
        $reject();
    }
    $this->line->update(['fulfilled_at' => now()]);
    $this->get($this->receipt)->assertSee('1 pickup');
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->buyer->id, 'role' => 'owner', 'active' => true]);
    $reject();
});

test('a collected receipt and Passport pause recognition until its refund or return is resolved', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $this->withSession($this->asBuyer);
    $this->order->update(['group_key' => 'pickup:4']);
    $account = $this->base.'/account';
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    }
    $verified = $this->get($this->receipt)->assertOk()->assertSee('1 pickup');
    $this->get($account)->assertOk()->assertSee('1 verified pickup');
    $refund = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'native_refund', 'status' => 'sending',
        'subject_id' => $this->line->id, 'payload' => []]);
    $held = $this->get($this->receipt)->assertOk()->assertSee('Report a problem')->assertSee('Total paid')
        ->assertSee('mb-receipt')->assertDontSee('class="pickup-progress"', false);
    $this->get($account)->assertOk()->assertSee('0 verified pickups');
    if (isset($directory)) {
        file_put_contents($directory.'/pickup-verified.html', $verified->getContent());
        file_put_contents($directory.'/pickup-held.html', $held->getContent());
    }

    $refund->update(['status' => 'failed']);
    $return = $this->line->returns()->create(['request_key' => (string) Str::uuid(), 'quantity' => 1,
        'buyer_message' => 'A cup was chipped.', 'status' => 'requested']);
    $this->get($this->receipt)->assertOk()->assertDontSee('class="pickup-progress"', false);
    $return->update(['status' => 'declined']);
    $this->order->update(['status' => 'partially_refunded']);
    $this->line->update(['refunded_quantity' => 1]);
    $this->get($this->receipt)->assertOk()->assertSee('1 pickup');
    $this->get($account)->assertOk()->assertSee('1 verified pickup');
});
