<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\User;
use App\Services\Marketplace\MakerQuality;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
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
    $this->ownerSession = ['marketplace_identity' => $this->vendor->id];
    $this->tools = $this->base.'/maker/'.$this->maker->id.'?tab=more';
    $this->url = $this->base.'/maker/'.$this->maker->id.'/quality';
    $this->queue = 'https://app.reviews.test/marketplace/operations/quality';
    $this->payload = ['request_key' => (string) Str::uuid(), 'reason' => 'ready', 'note' => 'Can you check the ready time for MB-1042?'];
    $this->snapshot = fn () => app(MakerQuality::class)->snapshot($this->maker);
    $this->fixture = function ($url, $name) {
        if (! getenv('MAKER_QUALITY_FIXTURES')) {
            return;
        }
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        $this->withVite();
        file_put_contents("$dir/quality-$name.html", $this->get($url)->assertOk()->getContent());
        $this->withoutVite();
    };
    config(['marketplace.top_maker_preview' => true]);
});

function qualityPickup($line, $minutes = 0)
{
    $opening = now()->subHours(2);
    EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => 1, 'organizer_assignment_id' => 1, 'organizer_identity_id' => 8,
        'status' => 'collected', 'terms' => ['starts_at' => $opening->toIso8601String()], 'collected_at' => now(),
        'resolve_at' => now()->addDay(), 'reminder_at' => now()->subDay()]);
    Audit::create(['action' => 'native.fulfillment.ready', 'subject_id' => $line->id, 'details' => [], 'created_at' => $opening->addMinutes($minutes)]);
}

function qualityReply($buyer, $maker, $vendor, $days)
{
    $base = ['status' => 'published', 'published_at' => now()->subDays($days)];
    $parent = CommunityEntry::create($base + ['request_key' => Str::uuid(), 'actor_kind' => 'customer', 'identity_id' => $buyer->id, 'public_name' => 'Alex', 'body' => 'Is the glaze food safe?']);
    $answer = CommunityEntry::create($base + ['request_key' => Str::uuid(), 'actor_kind' => 'maker', 'maker_id' => $maker->id,
        'identity_id' => $vendor->id, 'public_name' => $maker->name, 'parent_id' => $parent->id, 'body' => 'Yes, and it is dishwasher safe.']);
    DB::table('marketplace_community_likes')->insert(['entry_id' => $answer->id, 'identity_id' => $buyer->id]);

    return $answer;
}

it('requires complete timing and independent activity, then recalculates after a report or refund', function () {
    expect(($this->snapshot)())->toMatchArray(['orders' => 1, 'shoppers' => 1, 'timed' => 0, 'meets' => false]);
    qualityPickup($this->line);
    $buyers = [$this->buyer];
    for ($i = 1; $i < 10; $i++) {
        if ($i < 5) {
            $buyers[] = Identity::create(['email' => "shopper$i@shops.test", 'active' => true]);
        }
        $buyer = $buyers[$i % 5];
        $order = $this->order->replicate()->fill(['checkout_id' => 10 + $i, 'number' => "MM-$i", 'provider_order_gid' => "purchase-$i",
            'identity_id' => $buyer->id, 'email_hash' => hash('sha256', $buyer->email)]);
        $order->save();
        $line = $this->line->replicate()->fill(['order_id' => $order->id, 'provider_line_gid' => "pickup-$i"]);
        $line->save();
        qualityPickup($line, -5);
    }
    foreach ([0, 7, 14, 14, 92] as $days) {
        qualityReply($this->buyer, $this->maker, $this->vendor, $days);
    }
    qualityReply($this->vendor, $this->maker, $this->vendor, 21);
    expect(($this->snapshot)())->toMatchArray(['orders' => 10, 'shoppers' => 5, 'weeks' => 3, 'timed' => 10, 'onTime' => 10, 'meets' => true]);
    CommunityEntry::where('actor_kind', 'maker')->first()->update(['reported_at' => now()]);
    Audit::where('subject_id', $line->id)->update(['created_at' => now()->subHour()]);
    expect(($this->snapshot)())->toMatchArray(['weeks' => 2, 'onTime' => 9, 'meets' => false]);
    $line->update(['refunded_quantity' => 2]);
    expect(($this->snapshot)()['orders'])->toBe(9);
});

it('excludes missing evidence, internal activity, review holds and unfinished lines', function () {
    foreach ([['test_mode' => true], ['review_required' => true], ['identity_id' => null], ['email_hash' => hash('sha256', 'no')], ['status' => 'pending'],
        ['identity_id' => $this->vendor->id, 'email_hash' => hash('sha256', $this->vendor->email)]] as $patch) {
        $original = $this->order->refresh()->only(array_keys($patch));
        $this->order->update($patch);
        expect(($this->snapshot)()['orders'])->toBe(0);
        $this->order->update($original);
    }
    $other = $this->line->replicate()->fill(['maker_id' => 999, 'provider_line_gid' => 'second', 'fulfilled_at' => null]);
    $other->save();
    expect(($this->snapshot)()['orders'])->toBe(1);
    $other->update(['maker_id' => $this->maker->id]);
    expect(($this->snapshot)()['orders'])->toBe(0);
    $other->update(['fulfilled_at' => now()]);
    qualityPickup($this->line);
    expect(($this->snapshot)())->toMatchArray(['orders' => 1, 'timed' => 0]);
    qualityPickup($other, 3);
    expect(($this->snapshot)())->toMatchArray(['orders' => 1, 'timed' => 1, 'onTime' => 0]);
    $other->eventPickup->update(['private_details' => ['alternative_terms' => ['starts_at' => now()]]]);
    expect(($this->snapshot)()['timed'])->toBe(0);
});

it('restricts access and preserves a private human review across refreshes and retries', function () {
    config(['marketplace.top_maker_preview' => false]);
    $this->withSession($this->ownerSession)->get($this->url)->assertNotFound();
    ($this->fixture)($this->tools, 'before');
    config(['marketplace.top_maker_preview' => true]);
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($this->url)->assertForbidden();
    $this->get($this->url.'/timing/'.$this->order->id)->assertForbidden();
    $this->post($this->url, $this->payload)->assertForbidden();
    $this->withSession($this->ownerSession)->get($this->tools)->assertOk()->assertSee('Top Maker');
    $this->get($this->url)->assertSee('Timing unavailable for 1 order')->assertDontSee('0 of 0');
    $this->post($this->url, ['note' => ''] + $this->payload)->assertSessionHasErrors('note');
    qualityPickup($this->line, 5);
    qualityReply($this->buyer, $this->maker, $this->vendor, 3);
    ($this->fixture)($this->tools, 'tools');
    ($this->fixture)($this->url, 'score');
    $this->get($this->url)->assertOk()->assertSee('What counts?')->assertDontSee($this->buyer->email);
    $timingUrl = $this->url.'/timing';
    $detail = $timingUrl.'/'.$this->order->id;
    $selected = $this->url.'?order='.$this->order->id;
    $filteredDetail = $detail.'?number=MM-PRIVATE';
    $timing = $this->get($timingUrl.'?number=MM-PRIVATE')->assertOk()->assertSee($filteredDetail);
    expect($timing->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    $this->get($timingUrl.'?number=MM-P')->assertOk()->assertDontSee('MM-PRIVATE');
    $this->get($detail)->assertOk()->assertSee('Ready after market opening')->assertDontSee($this->buyer->email);
    $this->get($filteredDetail)->assertOk()->assertSee($timingUrl.'?number=MM-PRIVATE')->assertSee('Back to results');
    $this->get($selected)->assertOk()->assertSee('name="order_id" value="'.$this->order->id.'"', false);
    ($this->fixture)($timingUrl, 'timing-list');
    ($this->fixture)($timingUrl.'?number=MM-PRIVATE', 'timing-results');
    ($this->fixture)($filteredDetail, 'timing-detail');
    ($this->fixture)($selected, 'timing-appeal');
    $this->post($this->url, $this->payload + ['order_id' => $this->order->id])->assertRedirect($this->url);
    $this->post($this->url, ['request_key' => Str::uuid()->toString()] + $this->payload)->assertRedirect();
    $appeal = Operation::where('kind', MakerQuality::APPEAL)->sole();
    expect($appeal->payload['score']['onTime'])->toBe(0);
    expect($appeal->payload['timing_order'])->toMatchArray(['number' => 'MM-PRIVATE', 'result' => 'Late']);
    expect($appeal->payload['timing_order']['lines'][0])->toMatchArray(['title' => 'Green mug', 'state' => 'late']);
    $this->get($this->url)->assertSee('Review requested')->assertDontSee('Send for review');
    $this->get($detail)->assertOk()->assertSee($this->url.'#quality-review')->assertSee('View review status')->assertDontSee('Request a review');
    ($this->fixture)($this->url, 'pending');
    $answer = ['answer' => 'We confirmed the first ready time was five minutes after opening.'];
    $reply = $this->queue.'/'.$appeal->id;
    $this->actingAs(User::factory()->create())->post($reply, $answer)->assertForbidden();
    $this->actingAs($this->operator)->get($this->queue)->assertOk()->assertSee($this->payload['note'])->assertSee('Ready after market opening');
    ($this->fixture)($this->queue, 'queue');
    $this->post($reply, $answer)->assertRedirect();
    $this->post($reply, ['answer' => 'Overwrite'])->assertRedirect();
    $this->get($this->queue)->assertDontSee($this->payload['note']);
    $this->withSession($this->ownerSession)->post($this->url, $this->payload)->assertRedirect();
    $this->get($this->url)->assertSee('Review complete')->assertSee($answer['answer'])->assertDontSee('Overwrite');
    ($this->fixture)($this->url, 'answered');
    expect(Operation::where('kind', MakerQuality::APPEAL)->count())->toBe(1);
    Membership::create(['identity_id' => $this->buyer->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($this->url)->assertDontSee($answer['answer'])->assertDontSee($this->payload['note'])->assertDontSee('MM-PRIVATE');
});

it('shows unavailable timing reasons and keeps an order from being attached outside the maker’s eligible records', function () {
    $other = $this->line->replicate()->fill(['maker_id' => 999, 'provider_line_gid' => 'other-maker-line', 'title' => 'Other maker item']);
    $other->save();
    $detail = $this->url.'/timing/'.$this->order->id;
    $this->withSession($this->ownerSession)->get($detail)->assertOk()->assertSee('No estimated ship date saved at checkout')->assertDontSee('Other maker item');
    $this->order->update(['group_key' => 'pickup:studio']);
    $this->get($detail)->assertOk()->assertSee('Shop pickup timing is outside this preview');
    qualityPickup($this->line);
    $this->line->eventPickup->update(['private_details' => ['alternative_terms' => ['starts_at' => now()]]]);
    $this->get($detail)->assertOk()->assertSee('Pickup arrangements changed');
    $this->line->update(['refunded_quantity' => 2]);
    $this->get($detail)->assertNotFound();
    $this->from($this->url.'?order='.$this->order->id)->post($this->url, $this->payload + ['order_id' => $this->order->id])->assertSessionHasErrors('order_id');
    expect(Operation::where('kind', MakerQuality::APPEAL)->exists())->toBeFalse();
});

it('credits the question author’s like only for a visible reply on the current video edition', function () {
    $video = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Glazing pottery', 'format' => 'short', 'theme' => 'behind-the-scenes',
        'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now(), 'revision' => 2]);
    $reply = qualityReply($this->buyer, $this->maker, $this->vendor, 0);
    CommunityEntry::whereIn('id', [$reply->id, $reply->parent_id])->update(['video_id' => $video->id, 'video_revision' => 2]);
    expect(($this->snapshot)()['weeks'])->toBe(1);
    $likes = DB::table('marketplace_community_likes')->where('entry_id', $reply->id);
    $likes->update(['identity_id' => $this->vendor->id]);
    expect(($this->snapshot)()['weeks'])->toBe(0);
    $likes->update(['identity_id' => $this->buyer->id]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->buyer->id, 'high_id' => $this->vendor->id, 'low_blocked' => true]);
    expect(($this->snapshot)()['weeks'])->toBe(0);
    DB::table('marketplace_friendships')->where('low_id', $this->buyer->id)->update(['low_blocked' => false]);
    $video->update(['revision' => 3]);
    expect(($this->snapshot)()['weeks'])->toBe(0);
});

it('opens the exact answered review from a private alert after a newer request', function () {
    $this->withSession($this->ownerSession)->post($this->url, $this->payload)->assertRedirect($this->url);
    $older = Operation::where('kind', MakerQuality::APPEAL)->sole();
    $answer = ['answer' => 'The team verified the original pickup time.'];
    $this->actingAs($this->operator)->post($this->queue.'/'.$older->id, $answer)->assertRedirect();
    $this->post($this->queue.'/'.$older->id, ['answer' => 'Duplicate reply'])->assertRedirect();
    $this->post($this->url, ['request_key' => (string) Str::uuid(), 'note' => 'Check the newest order.'] + $this->payload)
        ->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSee('Review requested')->assertDontSee($answer['answer']);

    $review = $this->url.'?review='.$older->id;
    $alerts = $this->base.'/account/notifications';
    $this->get($alerts)->assertOk()->assertSee('Read reply')
        ->assertSee($review.'#quality-review')->assertDontSee($answer['answer'])->assertDontSee($this->payload['note']);
    $this->get($review)->assertOk()->assertSee('Review complete')->assertSee($answer['answer'])
        ->assertDontSee('Duplicate reply')->assertDontSee('Check the newest order.')->assertDontSee('Send for review');
    $row = DB::table('marketplace_customer_notifications')->where('kind', MarketplaceNotifications::QUALITY_REVIEW)->sole();
    expect($row->identity_id)->toBe($this->vendor->id);
    ($this->fixture)($alerts, 'alerts');
    ($this->fixture)($review, 'older');

    Membership::create(['identity_id' => $this->buyer->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($review)->assertNotFound();
    $this->get($alerts)->assertOk()->assertDontSee('Read reply')->assertDontSee($answer['answer']);
    config(['marketplace.top_maker_preview' => false]);
    $this->withSession($this->ownerSession)->get($alerts)->assertOk()->assertDontSee('Read reply');
    $this->get($review)->assertNotFound();
    Http::assertNothingSent();
});

it('uses only confirmed Shopify ready operations and never edits a payment operation through a review', function () {
    qualityPickup($this->line);
    Audit::where('action', 'native.fulfillment.ready')->delete();
    $op = Operation::create(['kind' => 'pickup_ready', 'status' => 'sending', 'uuid' => Str::uuid(),
        'payload' => [], 'subject_id' => $this->line->id, 'updated_at' => now()->subHours(3)]);
    expect(($this->snapshot)()['timed'])->toBe(0);
    $op->update(['status' => 'completed', 'updated_at' => now()->subHours(4)]);
    expect(($this->snapshot)()['onTime'])->toBe(1);
    $this->actingAs($this->operator)->post($this->queue.'/'.$op->id, ['answer' => 'Wrong operation'])->assertNotFound();
    expect($op->fresh()->status)->toBe('completed');
});

it('uses the original ship date and a verified scan for every retained package before scoring timing', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-22 15:00 UTC'));
    $checkout = Checkout::create(['uuid' => Str::uuid(), 'session_hash' => hash('sha256', 'shipping-quality'), 'provider' => 'stripe',
        'group_key' => 'shipping', 'status' => 'paid', 'expires_at' => now(),
        'paid_at' => '2026-12-17 22:00:00', 'snapshot' => ['lines' => []]]);
    $this->order->update(['group_key' => 'shipping', 'checkout_id' => $checkout->id]);
    $this->line->update(['tracking_number' => 'MAKER123', 'fulfilled_at' => now()->subHour()]);
    expect(($this->snapshot)())->toMatchArray(['shipped' => 1, 'carrierScanned' => 0, 'timed' => 0]);
    $this->withSession($this->ownerSession)->get($this->url)->assertOk()->assertSeeText('Orders with tracking scans')->assertSeeText('0 of 1');
    ($this->fixture)($this->url, 'scan-before');

    $packages = [$this->line->id => [
        ['number' => '1234567890', 'status' => 'delivered', 'first_carrier_scan_at' => '2026-12-18T19:00:00+00:00'],
        ['number' => '1234567892', 'status' => 'in_transit'],
    ]];
    $this->order->update(['fulfillment_details' => ['fedex_tracking' => $packages]]);
    expect(($this->snapshot)())->toMatchArray(['shipped' => 1, 'carrierScanned' => 0, 'timed' => 0]);
    $packages[$this->line->id][1]['first_carrier_scan_at'] = '2026-12-19T04:59:00+00:00';
    $this->order->update(['fulfillment_details' => ['fedex_tracking' => $packages]]);
    expect(($this->snapshot)())->toMatchArray(['shipped' => 1, 'carrierScanned' => 1, 'timed' => 0]);
    $detail = $this->url.'/timing/'.$this->order->id;
    $this->get($detail)->assertOk()->assertSeeText('No estimated ship date saved at checkout');
    $estimate = ['version' => 1, 'weekdays' => 1, 'timezone' => 'America/New_York'];
    $checkout->update(['snapshot' => ['lines' => [
        ['maker_id' => $this->maker->id + 100, 'listing_id' => $this->line->listing_id, 'shipping_estimate' => ['weekdays' => 0] + $estimate],
        ['maker_id' => $this->maker->id, 'listing_id' => $this->line->listing_id, 'shipping_estimate' => $estimate],
    ]]]);
    expect(($this->snapshot)())->toMatchArray(['shipped' => 1, 'carrierScanned' => 1, 'timed' => 1, 'onTime' => 1]);
    $this->get($detail)->assertOk()->assertSeeText('Estimated ship date')->assertSeeText('Fri, Dec 18 EST')
        ->assertSeeText('Last package scanned')->assertSeeText('Carrier scans confirm it shipped on time')
        ->assertDontSee($this->buyer->email)->assertDontSee('1234567890');
    ($this->fixture)($this->url, 'scan-after');
    ($this->fixture)($this->url.'/timing', 'scan-orders');
    ($this->fixture)($detail, 'scan-detail');
    $asOf = \Carbon\CarbonImmutable::parse('2026-12-18 23:00 UTC');
    expect(app(MakerQuality::class)->orderTiming($this->order->fresh(), collect([$this->line]), $asOf))->toBeNull();

    $packages[$this->line->id][1]['first_carrier_scan_at'] = '2026-12-19T05:00:00+00:00';
    $this->order->update(['fulfillment_details' => ['fedex_tracking' => $packages]]);
    expect(($this->snapshot)())->toMatchArray(['timed' => 1, 'onTime' => 0]);
    $this->get($detail)->assertOk()->assertSeeText('Carrier scanned a package after the estimated ship date');
    $this->post($this->url, $this->payload + ['order_id' => $this->order->id])->assertRedirect($this->url);
    $evidence = Operation::where('kind', MakerQuality::APPEAL)->sole()->payload['timing_order'];
    expect($evidence['result'])->toBe('Late')->and($evidence['lines'][0]['state'])->toBe('shipping_late');
    $packages[$this->line->id][1]['first_carrier_scan_at'] = '2026-12-17T21:59:59+00:00';
    $this->order->update(['fulfillment_details' => ['fedex_tracking' => $packages]]);
    expect(($this->snapshot)())->toMatchArray(['carrierScanned' => 0, 'timed' => 0, 'onTime' => 0]);
});

it('keeps review replies private when a shop changes owners before the answer', function () {
    $this->withSession($this->ownerSession)->post($this->url, $this->payload)->assertRedirect($this->url);
    $appeal = Operation::where('kind', MakerQuality::APPEAL)->sole();
    Membership::where('identity_id', $this->vendor->id)->where('maker_id', $this->maker->id)->update(['active' => false]);
    Membership::create(['identity_id' => $this->buyer->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $answer = 'This answer belongs to the previous owner.';
    $this->actingAs($this->operator)->post($this->queue.'/'.$appeal->id, ['answer' => $answer])->assertRedirect($this->queue);
    expect($appeal->refresh()->result['answer'])->toBe($answer);
    $this->assertDatabaseMissing('marketplace_customer_notifications', ['kind' => MarketplaceNotifications::QUALITY_REVIEW]);
    $this->get($this->url.'?review='.$appeal->id)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($this->url.'?review='.$appeal->id)->assertNotFound();
    $this->get($this->url)->assertOk()->assertDontSeeText($answer);
});
