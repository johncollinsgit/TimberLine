<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Services\Marketplace\MarketplaceLabels;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\MarketRoleTexts;
use App\Services\Marketplace\OrderUpdateTexts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-16 16:00:00 UTC'));
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.support_phone' => '+18645550100',
        'marketplace_alerts.sms_enabled' => true, 'marketplace_alerts.messaging_service' => 'MG'.str_repeat('a', 32),
        'marketplace_alerts.account' => 'AC'.str_repeat('a', 32), 'marketplace_alerts.token' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();
    Http::preventStrayRequests();
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM'.str_repeat('f', 32)], 201)]);
    foreach (['buyer', 'owner', 'other'] as $n => $role) {
        $this->$role = Identity::create(['email' => $role.'@example.test', 'active' => true]);
        $number = '+1864555011'.$n;
        DB::table('marketplace_alert_phones')->insert(['identity_id' => $this->$role->id, 'phone' => Crypt::encryptString($number),
            'phone_hash' => hash_hmac('sha256', $number, config('app.key')), 'consented_at' => now()->subDay(),
            'pickups_at' => now()->subDay(), 'deliveries_at' => now()->subDay(), 'cancellations_at' => now()->subDay()]);
    }
    $this->maker = Maker::create(['slug' => 'maker', 'name' => 'Maker', 'city' => 'Easley', 'story' => 'Studio', 'status' => 'approved']);
    $this->membership = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'active' => true, 'role' => 'owner']);
    $this->order = fn (array $data = []) => Order::create($data + ['checkout_id' => Order::count() + 1, 'provider_order_gid' => Str::uuid(),
        'number' => 'MM-PRIVATE', 'provider' => 'stripe', 'identity_id' => $this->buyer->id, 'customer' => ['email' => $this->buyer->email],
        'email_hash' => hash('sha256', $this->buyer->email), 'group_key' => 'pickup:1', 'status' => 'paid', 'test_mode' => false,
        'merchandise_cents' => 500, 'total_cents' => 500]);
    $this->item = fn (Order $order, array $data = []) => $order->lines()->create($data + ['maker_id' => $this->maker->id, 'listing_id' => 1,
        'title' => 'Private birthday gift', 'provider_line_gid' => Str::uuid(), 'quantity' => 1, 'unit_price_cents' => 500,
        'maker_unit_cents' => 460, 'rate_id' => 1]);
    $this->texts = app(OrderUpdateTexts::class);
});

it('groups items for the buyer and active owner, uses the chosen topic and never sends private details', function () {
    $order = ($this->order)();
    ($this->item)($order);
    ($this->item)($order);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->other->id, 'active' => true, 'role' => 'staff']);
    $this->texts->run();
    $this->texts->run();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => $r['To'] === '+18645550110' && str_contains($r['Body'], 'pickup order is confirmed'));
    Http::assertSent(fn ($r) => $r['To'] === '+18645550111' && str_contains($r['Body'], 'new pickup order'));
    Http::assertNotSent(fn ($r) => preg_match('/birthday|MM-PRIVATE|@example/i', $r['Body']));
    DB::table('marketplace_alert_phones')->where('identity_id', $this->buyer->id)->update(['deliveries_at' => null]);
    ($this->item)(($this->order)(['group_key' => 'shipping']));
    $this->texts->run();
    Http::assertSentCount(3);
    Http::assertSent(fn ($r) => $r['To'] === '+18645550111' && str_contains($r['Body'], 'needs shipping'));
});

it('checks the current buyer and shop assignment, test mode, holds, freshness and consent at handoff', function () {
    foreach ([['test_mode' => true], ['review_required' => true], ['status' => 'pending'], ['identity_id' => $this->other->id],
        ['created_at' => now()->subHours(2)], ['email_hash' => hash('sha256', 'changed@example.test')]] as $attributes) {
        ($this->item)(($this->order)($attributes));
    }
    $this->membership->update(['active' => false]);
    $this->texts->run();
    Http::assertNothingSent();
    ($this->item)(($this->order)());
    $this->travel(1)->minute();
    DB::table('marketplace_alert_phones')->where('identity_id', $this->buyer->id)->update(['pickups_at' => now()]);
    $this->texts->run();
    Http::assertNothingSent();
});

it('reminds both sides, then suppresses ready texts after collection and excludes the organizer', function () {
    $market = Market::create(['slug' => 'spring', 'name' => 'Spring Market', 'status' => 'published',
        'address' => 'Town hall', 'created_by' => 1, 'timezone' => 'America/New_York',
        'starts_at' => now()->addDay()->subMinute(), 'ends_at' => now()->addDay()->addHours(4)]);
    $line = ($this->item)(($this->order)(['identity_id' => null, 'created_at' => now()->subDays(2)]));
    $pickup = EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $market->id, 'organizer_assignment_id' => 1,
        'organizer_identity_id' => $this->other->id, 'status' => 'reserved', 'terms' => [], 'reminder_at' => now()->subMinute(), 'resolve_at' => now()->addDay()]);
    $this->membership->update(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
    $this->texts->run();
    Http::assertSentCount(2);
    $url = 'https://marketsandmakers.test/account/orders/'.$line->order_id;
    Http::assertSent(fn ($r) => $r['To'] === '+18645550110'
        && str_contains($r['Body'], $url.'#market-pickup-'.$line->id.' Reply STOP')
        && strlen($r['Body']) <= 160);
    Http::assertSent(fn ($r) => $r['To'] === '+18645550111'
        && str_contains($r['Body'], 'https://marketsandmakers.test/maker/'.$line->maker_id.'?tab=orders&detail=line-'.$line->id));
    Http::assertNotSent(fn ($r) => preg_match('/birthday|MM-PRIVATE|@example|Town hall/i', $r['Body']));
    $line->update(['fulfillment_status' => 'ready']);
    app(MarketplaceNotifications::class)->pickupMilestone($line, 'ready');
    $this->texts->run();
    Http::assertSent(fn ($r) => $r['To'] === '+18645550110' && str_contains($r['Body'], 'ready for pickup')
        && str_contains($r['Body'], $url.'?pickup='.$line->id.'#pickup-item-'.$line->id.' Reply STOP'));
    $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $pickup->update(['status' => 'collected', 'collected_at' => now()]);
    $this->texts->run();
    $this->texts->run();
    Http::assertSentCount(4);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'marked collected'));
    Http::assertNotSent(fn ($r) => $r['To'] === '+18645550112');
});

it('isolates pickup alerts from general texts and checks the topic again at dispatch', function () {
    config(['marketplace_alerts.sms_enabled' => false, 'marketplace_alerts.pickup_reminders' => true]);
    expect(app(\App\Services\Marketplace\MarketplaceAlertTransport::class)->smsReady())->toBeFalse();
    ($this->item)(($this->order)());
    ($this->item)(($this->order)(['group_key' => 'shipping']));
    $this->texts->run();
    Http::assertNothingSent();
    $line = ($this->item)(($this->order)(['created_at' => now()->subDays(2)]), ['fulfillment_status' => 'ready']);
    app(MarketplaceNotifications::class)->pickupMilestone($line, 'ready');
    DB::table('marketplace_alert_phones')->where('identity_id', $this->buyer->id)->update(['pickups_at' => null]);
    $this->texts->run();
    Http::assertNothingSent();
});

it('checks the market date before sending shopper and maker reminders across channels', function (string $change) {
    config(['marketplace_alerts.sms_enabled' => false, 'marketplace_alerts.pickup_reminders' => true]);
    $market = Market::create(['slug' => 'spring', 'name' => 'Spring Market', 'status' => 'published',
        'address' => 'Town hall', 'created_by' => 1, 'timezone' => 'America/New_York',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(4)]);
    $line = ($this->item)(($this->order)(['created_at' => now()->subDays(2)]));
    EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $market->id, 'organizer_assignment_id' => 1,
        'organizer_identity_id' => $this->other->id, 'status' => $change === 'replacement' ? 'alternative_confirmed' : 'reserved',
        'terms' => ['market' => $market->name], 'reminder_at' => now(), 'resolve_at' => now()->addDays(3)]);
    config(['marketplace.market_reminders' => true]);
    if ($change === 'moved') {
        $market->update(['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(4)]);
    } elseif ($change !== 'unchanged') {
        $market->update(['status' => 'cancelled']);
    }
    for ($i = 0; $i < 2; $i++) {
        $this->artisan('marketplace:event-pickups')->assertSuccessful();
        $this->texts->run();
    }
    $notify = in_array($change, ['unchanged', 'replacement'], true);
    Http::assertSentCount($notify ? 2 : 0);
    foreach (['pickup_reminder', 'maker_packing'] as $kind) {
        expect(DB::table('marketplace_customer_notifications')->where('kind', $kind)->count())->toBe($notify ? 1 : 0);
    }
    if (! $notify || $change === 'replacement') {
        expect(Operation::where('kind', \App\Services\Marketplace\OrderUpdateEmails::KIND)->count())->toBe(0);
    }
})->with(['unchanged', 'moved', 'cancelled', 'replacement']);

it('routes pickup requests to the owner and a current counteroffer to the buyer without copying the request', function () {
    $order = ($this->order)(['created_at' => now()->subDays(2)]);
    $line = ($this->item)($order);
    $notices = app(MarketplaceNotifications::class);
    $pickup = EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => 1, 'organizer_assignment_id' => 1,
        'organizer_identity_id' => $this->other->id, 'status' => 'alternative_requested', 'terms' => [], 'private_details' => ['shipping_key' => 'request'],
        'reminder_at' => now()->subDay(), 'resolve_at' => now()->addDay()]);
    $notices->makerPickupArrangement($line, 'request', 'Private note');
    $this->texts->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['To'] === '+18645550111' && str_contains($r['Body'], 'buyer requested'));
    $pickup->update(['status' => 'alternative_offered']);
    $notices->pickupOrderNotice($line, 'pickup_option', $line->id.':alternative_offered:'.$pickup->updated_at->timestamp, 'Private offer');
    $this->texts->run();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => $r['To'] === '+18645550110' && str_contains($r['Body'], 'maker proposed'));
    $pickup->update(['status' => 'alternative_confirmed']);
    Audit::create(['subject_id' => $order->id, 'action' => 'order.pickup_updated', 'details' => []]);
    $this->texts->run();
    $this->texts->run();
    Http::assertSentCount(4);
    Http::assertNotSent(fn ($r) => str_contains($r['Body'], 'Private'));
});

it('distinguishes shipment from delivery and checks the carrier proof against this line', function () {
    $order = ($this->order)(['group_key' => 'shipping']);
    $line = ($this->item)($order, ['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $this->texts->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'marked an item shipped'));
    $label = Operation::create(['uuid' => Str::uuid(), 'kind' => MarketplaceLabels::KIND, 'subject_id' => $line->id,
        'payload' => [], 'status' => 'delivered', 'result' => ['tracking' => 'DIFFERENT', 'status' => 'delivered']]);
    $order->update(['fulfillment_details' => ['fedex_tracking' => [$line->id => [MarketplaceLabels::tracking('PRIVATE', 'delivered')]]]]);
    $this->texts->run();
    Http::assertSentCount(1);
    $label->update(['result' => ['tracking' => 'PRIVATE', 'status' => 'delivered']]);
    $this->texts->run();
    Http::assertSentCount(1);
    Audit::create(['action' => MarketplaceLabels::DELIVERY_CONFIRMED, 'subject_id' => $label->id]);
    $this->texts->run();
    $this->travel(3)->minutes();
    $label->touch();
    $this->texts->run();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => $r['To'] === '+18645550110' && str_contains($r['Body'], 'package delivered') && ! str_contains($r['Body'], 'PRIVATE'));
});

it('never turns a carrier refresh into a delivery after the buyer opts in', function () {
    $order = ($this->order)(['group_key' => 'shipping']);
    $line = ($this->item)($order, ['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()->subHours(2)]);
    $label = Operation::create(['uuid' => Str::uuid(), 'kind' => MarketplaceLabels::KIND, 'subject_id' => $line->id,
        'payload' => [], 'status' => 'delivered', 'result' => ['tracking' => 'MATCH', 'status' => 'delivered']]);
    $order->update(['fulfillment_details' => ['fedex_tracking' => [$line->id => [MarketplaceLabels::tracking('MATCH', 'delivered')]]]]);
    Audit::create(['action' => MarketplaceLabels::DELIVERY_CONFIRMED, 'subject_id' => $label->id]);
    $this->travel(3)->minutes();
    DB::table('marketplace_alert_phones')->where('identity_id', $this->buyer->id)->update(['deliveries_at' => now()]);
    $label->touch();
    $this->texts->run();
    Http::assertNothingSent();
});

it('sends a held pickup change only with its exact notice and never duplicates a market RSVP', function (string $mode) {
    $market = Market::create(['slug' => 'winter', 'name' => 'Winter market', 'status' => 'published',
        'address' => 'Town hall', 'created_by' => 1, 'timezone' => 'America/New_York', 'pickup_location_id' => 1,
        'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(2)]);
    if (str_starts_with($mode, 'rsvp')) {
        DB::table('marketplace_market_rsvps')->insert(['identity_id' => $this->buyer->id, 'market_id' => $market->id, 'going_at' => now()]);
    }
    $market->update($mode === 'move' ? ['address' => 'New hall'] : ['status' => 'cancelled']);
    $audit = Audit::create(['action' => 'market.saved', 'subject_id' => $market->id, 'details' => ['status' => $market->status]]);
    $order = ($this->order)(['review_required' => true, 'review_reason' => Order::PICKUP_CHANGED, 'created_at' => now()->subDays(2)]);
    $line = ($this->item)($order);
    EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $market->id, 'organizer_assignment_id' => 1,
        'organizer_identity_id' => $this->other->id, 'status' => 'reserved', 'terms' => [], 'reminder_at' => now(), 'resolve_at' => now()->addDays(4)]);
    $notices = app(MarketplaceNotifications::class);
    $notices->pickupOrderNotice($line, 'pickup_option', 'unrelated', 'A different notice');
    $this->texts->run();
    Http::assertNothingSent();
    $event = 'market-change:'.$audit->id;
    $notices->pickupOrderNotice($line, 'pickup_option', $event.':'.$line->id, 'Private buyer note');
    $notices->makerPickupArrangement($line, $event, 'Private maker note');
    $order->update(['review_reason' => 'Financial review']);
    $this->texts->run();
    Http::assertNothingSent();
    $order->update(['review_reason' => Order::PICKUP_CHANGED]);
    if ($mode === 'rsvp first') {
        app(MarketRoleTexts::class)->run();
    }
    $this->texts->run();
    app(MarketRoleTexts::class)->run();
    $this->texts->run();
    Http::assertSentCount(2);
    $status = $mode === 'move' ? 'changed time or location' : 'was cancelled';
    Http::assertSent(fn ($r) => $r['To'] === '+18645550110' && str_contains($r['Body'], $status));
    Http::assertSent(fn ($r) => $r['To'] === '+18645550111' && str_contains($r['Body'], 'Maker orders'));
    Http::assertNotSent(fn ($r) => str_contains($r['Body'], 'Private') || str_contains($r['Body'], 'coming up'));
})->with(['cancel', 'move', 'rsvp first', 'rsvp second']);

it('requires a confirmed item refund before notifying both sides of a cancellation', function () {
    $line = ($this->item)(($this->order)(), ['refunded_quantity' => 1]);
    $this->texts->run();
    Http::assertNothingSent();
    LedgerEntry::create(['kind' => 'refund', 'source_key' => 'refund:fixture:1', 'order_line_id' => $line->id,
        'maker_id' => $this->maker->id, 'amount_cents' => -460]);
    $this->texts->run();
    $this->texts->run();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => $r['To'] === '+18645550110' && str_contains($r['Body'], 'was refunded'));
    Http::assertSent(fn ($r) => $r['To'] === '+18645550111' && str_contains($r['Body'], 'before packing'));
});
