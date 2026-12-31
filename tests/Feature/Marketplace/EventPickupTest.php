<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Connection;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrganizerPickupStatement;
use App\Models\Marketplace\PickupAsk;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\PickupOffer;
use App\Models\User;
use App\Services\Marketplace\EventPickupOffers;
use App\Services\Marketplace\EventPickupPolicy;
use App\Services\Marketplace\EventPickupSettlement;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceFulfillment;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplaceRates;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-10 13:00:00', 'UTC'));
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.host' => 'pickup.test', 'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.pickup.test', 'marketplace.operator_user_ids' => [$this->staff->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->shopper = Identity::create(['email' => 'buyer-private@example.test', 'active' => true]);
    $this->host = Identity::create(['email' => 'organizer-private@example.test', 'active' => true]);
    $this->seller = Identity::create(['email' => 'seller@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Test maker', 'slug' => 'test-maker', 'status' => 'approved', 'story' => 'Prints', 'city' => 'Easley']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->seller->id, 'role' => 'owner', 'active' => true]);
    $this->location = PickupLocation::create(['name' => 'Winter market', 'address' => 'Market street', 'instructions' => 'Tent 4', 'shopify_location_gid' => 'eb:market:test', 'active' => true]);
    $this->market = Market::create(['slug' => 'winter', 'name' => 'Winter market', 'address' => 'Market street', 'kind' => 'market', 'timezone' => 'America/New_York',
        'starts_at' => '2026-12-12 15:00:00', 'ends_at' => '2026-12-12 21:00:00', 'pickup_location_id' => $this->location->id, 'status' => 'published', 'created_by' => $this->staff->id]);
    $this->claim = MarketOrganizer::create(['identity_id' => $this->host->id, 'market_id' => $this->market->id, 'requested_name' => 'Winter market', 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $this->market->makers()->attach($this->maker->id, ['status' => 'approved']);
    $this->listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'print', 'title' => 'Woodblock print', 'category' => 'Art', 'description' => 'A studio print', 'images' => [], 'price_cents' => 3000, 'shipping' => true, 'status' => 'approved', 'pickup_location_ids' => [$this->location->id]]);
    $this->base = 'https://pickup.test';
    $this->ops = 'https://app.pickup.test/marketplace/operations/event-pickup';
    $this->sellerPage = $this->base.'/maker/'.$this->maker->id.'/event-pickup';
    $this->enable = $this->base.'/organizer/markets/'.$this->market->id.'/pickup';
});

function enrolledPickup($test, string $kind = 'resellable'): PickupOffer
{
    $test->withSession(['marketplace_identity' => $test->host->id])->post($test->enable, ['enabled' => 1])->assertRedirect();
    $test->withSession(['marketplace_identity' => $test->seller->id])->post($test->sellerPage.'/offers',
        ['enabled' => 1, 'kind' => $kind, 'terms' => 'Refrigerate and collect by closing.', 'market_id' => $test->market->id, 'listing_id' => $test->listing->id])->assertRedirect();

    return PickupOffer::sole();
}

function paidPickup($test, PickupOffer $offer, bool $mode = false): EventPickupLine
{
    $group = 'pickup:'.$test->location->id;
    $terms = app(EventPickupOffers::class)->snapshot($offer);
    $snapshot = ['listing_id' => $offer->listing_id, 'quantity' => 3, 'lead_time' => $offer->listing->lead_time, 'pickup_terms' => $terms, 'fees' => ['marketplace_cents' => 585]];
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe', 'group_key' => $group, 'status' => 'paid', 'snapshot' => ['lines' => [$snapshot], 'merchant' => []], 'expires_at' => now()->addHour()]);
    $order = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'cs_'.Str::random(16), 'number' => 'MM-'.Str::random(8), 'customer' => ['email' => $test->shopper->email], 'email_hash' => hash('sha256', $test->shopper->email), 'group_key' => $group, 'merchandise_cents' => 9000, 'discount_cents' => 0, 'shipping_cents' => 0, 'tax_cents' => 0, 'total_cents' => 9000, 'status' => 'paid', 'test_mode' => $mode, 'shipping_allocated_at' => now()]);
    $line = $order->lines()->create(['maker_id' => $offer->maker_id, 'listing_id' => $offer->listing_id, 'provider_line_gid' => 'li_'.Str::random(10), 'title' => $offer->listing->title, 'quantity' => 3, 'unit_price_cents' => 3000, 'maker_unit_cents' => 2600, 'rate_id' => app(MarketplaceRates::class)->global()->id]);
    app(EventPickupSettlement::class)->register($line, $snapshot);

    return EventPickupLine::findOrFail($line->id);
}

test('a shop policy invalidates unsigned or stale choices and paid reservations keep their accepted options', function () {
    $offer = enrolledPickup($this);
    $offers = app(EventPickupOffers::class);
    $previous = $offers->agreement($offer);
    $policy = ['version' => 1, 'hours' => 72, 'alternative' => 1];
    $this->withSession(['marketplace_identity' => $this->host->id])->post($this->sellerPage.'/policy', $policy)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->seller->id])->post($this->sellerPage.'/policy', $policy)->assertSessionHasNoErrors();
    $this->post($this->sellerPage.'/policy', $policy)->assertConflict();
    $group = 'pickup:'.$this->location->id;
    expect(fn () => $offers->termsFor($this->listing, $group, 1, $this->shopper, ['agreement' => $previous]))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $offer->refresh();
    $agreed = $offers->termsFor($this->listing, $group, 1, $this->shopper, ['agreement' => $offers->agreement($offer)])['pickup_terms'];
    expect($agreed['policy'])->toBe(['version' => 2, 'hours' => 72, 'alternative' => true, 'shipping' => false])
        ->and($agreed['agreed_by'])->toBe($this->shopper->id);
    $record = paidPickup($this, $offer);
    $this->post($this->sellerPage.'/policy', ['version' => 2, 'hours' => 24, 'shipping' => 1])->assertSessionHasNoErrors();
    expect($record->fresh()->resolve_at->format('Y-m-d H:i'))->toBe('2026-12-15 21:00');
    $this->get($this->sellerPage)->assertOk()->assertSee('Pack for pickup')->assertSee($record->line->order->number)->assertSee('Mark ready for collection');
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/orders/'.$record->line->order_id)
        ->assertOk()->assertSee('72 hours')->assertSee('Arrange another pickup')->assertDontSee('Get a paid shipping quote');
    $url = $this->base.'/account/event-pickup/'.$record->order_line_id.'/options';
    $this->post($url, ['choice' => 'shipping', 'details' => 'A street'])->assertConflict();
    $this->post($url, ['choice' => 'alternative', 'details' => 'Come back on Saturday'])->assertRedirect();
    Http::assertNothingSent();
});

test('maker packing reminders are private and idempotent and a maker withdrawal suspends no show rules', function () {
    $offer = enrolledPickup($this);
    $this->post($this->sellerPage.'/policy', ['version' => 1, 'hours' => 24])->assertSessionHasNoErrors();
    $record = paidPickup($this, $offer->fresh());
    $this->travelTo(Carbon::parse('2026-12-11 15:01:00', 'UTC'));
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect(DB::table('marketplace_customer_notifications')->where('kind', 'maker_packing')->sole()->identity_id)->toBe($this->seller->id);
    $this->get($this->base.'/account/notifications')->assertSee('Pack 3 × Woodblock print')->assertSee('Open handoff list');
    $this->post($this->base.'/maker/'.$this->maker->id.'/markets', ['market_id' => $this->market->id, 'action' => 'withdraw'])->assertRedirect();
    expect($record->line->order->fresh()->heldForPickupChange())->toBeTrue();
    $this->travelTo(Carbon::parse('2026-12-16 15:01:00', 'UTC'));
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($record->fresh()->status)->toBe('reserved');
    $this->get($this->sellerPage)->assertOk()->assertSee('Propose another pickup')->assertDontSee('Mark ready for collection');
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/orders/'.$record->line->order_id)
        ->assertSee('Missed collection rules are paused')->assertSee('Arrange another pickup')->assertDontSee('Pack 3 × Woodblock print');
    Http::assertNothingSent();
});

test('only the invited shop can join an upcoming roster and repeated responses preserve booth and attendance', function () {
    $url = $this->base.'/maker/'.$this->maker->id.'/markets';
    $card = $this->base.'/maker/'.$this->maker->id.'?tab=markets';
    $fields = ['market_id' => $this->market->id, 'action' => 'accept'];
    $roster = $this->market->makers();
    $roster->detach($this->maker->id);
    $this->withSession(['marketplace_identity' => $this->seller->id])->post($url, $fields)->assertConflict();
    $roster->attach($this->maker->id, ['status' => 'invited', 'booth' => 'QA-B7']);
    $this->get($card)->assertOk()->assertSee('Accept invitation')->assertSee('Decline invitation')->assertDontSee('Withdraw participation');
    $this->withSession(['marketplace_identity' => $this->host->id])->post($url, $fields)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->seller->id])->post($url, $fields)->assertRedirect();
    $this->post($url, $fields)->assertRedirect();
    expect($roster->firstOrFail()->pivot->status)->toBe('approved')->and($roster->firstOrFail()->pivot->booth)->toBe('QA-B7');
    $this->get($this->base.'/markets/winter')->assertOk()->assertSee('QA-B7')->assertSee($this->maker->name);
    $this->post($url, [...$fields, 'action' => 'decline'])->assertConflict();
    $roster->updateExistingPivot($this->maker->id, ['status' => 'invited']);
    $this->maker->update(['status' => 'pending']);
    $this->get($card)->assertOk()->assertDontSee('Accept invitation')->assertSee('Decline invitation');
    $this->post($url, $fields)->assertConflict();
    $this->post($url, [...$fields, 'action' => 'decline'])->assertRedirect();
    $this->post($url, [...$fields, 'action' => 'decline'])->assertRedirect();
    expect($roster->firstOrFail()->pivot->status)->toBe('declined');
    $this->market->update(['status' => 'cancelled']);
    $this->post($url, $fields)->assertNotFound();
});

test('a cancelled paid pickup gives each shop a private independent remedy while a shipping order and financial hold are preserved', function () {
    $offer = enrolledPickup($this);
    $first = paidPickup($this, $offer, true);
    $shipping = paidPickup($this, $offer, true);
    $shipping->line->order->update(['group_key' => 'shipping']);
    $shipping->delete();
    $converted = paidPickup($this, $offer, true);
    $converted->update(['status' => 'shipping_paid', 'private_details' => ['customer_request' => 'QA test shipping address']]);
    $financial = paidPickup($this, $offer, true);
    $financial->line->order->update(['review_required' => true, 'review_reason' => 'Original-provider dispute.']);
    $secondMaker = Maker::create(['name' => 'Paper Garden', 'slug' => 'paper-garden', 'city' => 'Greenville', 'story' => 'Paper goods', 'status' => 'approved']);
    $secondSeller = Identity::create(['email' => 'paper-owner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $secondMaker->id, 'identity_id' => $secondSeller->id, 'role' => 'owner', 'active' => true]);
    $this->market->makers()->attach($secondMaker->id, ['status' => 'approved']);
    $paper = $this->listing->replicate()->fill(['maker_id' => $secondMaker->id, 'slug' => 'garden-card', 'title' => 'Garden card']);
    $paper->save();
    $this->withSession(['marketplace_identity' => $secondSeller->id])->post($this->base.'/maker/'.$secondMaker->id.'/event-pickup/offers', [
        'enabled' => 1, 'kind' => 'resellable', 'market_id' => $this->market->id, 'listing_id' => $paper->id])->assertRedirect();
    $second = paidPickup($this, PickupOffer::where('maker_id', $secondMaker->id)->sole(), true);
    $terms = $first->terms;
    $snapshot = $second->line->order->checkout->snapshot;
    $marketFields = ['market_id' => $this->market->id, 'name' => 'Winter market', 'kind' => 'market', 'status' => 'cancelled',
        'address' => $this->market->address, 'timezone' => $this->market->timezone, 'starts_at' => '2026-12-12T10:00', 'ends_at' => '2026-12-12T16:00'];
    $marketUrl = 'https://app.pickup.test/marketplace/operations/markets';
    $this->actingAs($this->staff)->post($marketUrl, $marketFields)->assertRedirect();
    $this->post($marketUrl, $marketFields)->assertRedirect();
    expect($first->line->order->fresh()->heldForPickupChange())->toBeTrue()
        ->and($second->line->order->fresh()->heldForPickupChange())->toBeTrue()
        ->and($shipping->line->order->fresh()->review_required)->toBeFalse()
        ->and($converted->line->order->fresh()->review_required)->toBeFalse()
        ->and($financial->line->order->fresh()->review_reason)->toBe('Original-provider dispute.');
    expect(DB::table('marketplace_customer_notifications')->where('identity_id', $this->shopper->id)->where('message', 'like', '%market was cancelled%')->count())->toBe(3);
    $firstMakerUrl = $this->sellerPage.'/'.$first->order_line_id;
    $secondMakerPage = $this->base.'/maker/'.$secondMaker->id.'/event-pickup';
    $secondMakerUrl = $secondMakerPage.'/'.$second->order_line_id;
    $customerUrl = $this->base.'/account/event-pickup/'.$first->order_line_id;
    $receipt = $this->base.'/account/orders/'.$first->line->order_id;
    // Cancellation choices close 48 hours after cancellation, regardless of the former no-show date.
    $this->travel(47)->hours();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($receipt)->assertOk()->assertSee('The market date, location or availability changed')->assertSee('Send request')->assertDontSee('Resolve by');
    $choice = ['choice' => 'alternative', 'details' => 'Friday at the studio'];
    $this->post($customerUrl.'/options', $choice)->assertRedirect();
    $this->post($customerUrl.'/options', $choice)->assertRedirect();
    $this->post($this->base.'/account/event-pickup/'.$financial->order_line_id.'/options', $choice)->assertConflict();
    $this->get($this->base.'/account/orders/'.$financial->line->order_id)->assertDontSee('Send request');
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($this->sellerPage)->assertOk()->assertSee('Friday at the studio')->assertSee('Request refund review')->assertDontSee($second->line->order->number);
    $this->get($this->base.'/account/notifications')->assertOk()->assertSee('The buyer requested another pickup')->assertSee('Review pickup arrangements');
    $this->post($this->sellerPage.'/'.$second->order_line_id.'/remedy', ['choice' => 'refund', 'previous_status' => 'reserved'])->assertNotFound();
    $alternative = ['details' => 'Studio desk, door 3', 'collect_at' => '2026-12-18T16:30'];
    $this->post($firstMakerUrl.'/alternative', $alternative)->assertRedirect();
    $this->post($firstMakerUrl.'/alternative', $alternative)->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($receipt)->assertSee('Confirm this pickup');
    $confirmation = ['accepted' => 1, 'quote' => $first->fresh()->quoteKey()];
    $this->post($customerUrl.'/confirm', [...$confirmation, 'quote' => str_repeat('0', 64)])->assertConflict();
    $this->post($customerUrl.'/confirm', $confirmation)->assertRedirect();
    $this->post($customerUrl.'/confirm', $confirmation)->assertRedirect();
    expect($first->fresh()->status)->toBe('alternative_confirmed')->and($second->fresh()->status)->toBe('reserved');
    $refund = ['choice' => 'refund', 'previous_status' => 'reserved'];
    $this->withSession(['marketplace_identity' => $secondSeller->id])->post($secondMakerUrl.'/remedy', [...$refund, 'previous_status' => 'shipping_requested'])->assertConflict();
    $this->post($secondMakerUrl.'/remedy', $refund)->assertRedirect();
    $this->post($secondMakerUrl.'/remedy', $refund)->assertRedirect();
    $this->get($this->ops)->assertOk()->assertSee('The maker requested a refund')->assertSee($second->line->order->number);
    expect(DB::table('marketplace_customer_notifications')->where('message', 'like', 'Your maker requested a refund review%')->count())->toBe(1);
    expect($first->fresh()->terms)->toBe($terms)->and($first->line->fresh()->fulfilled_at)->toBeNull()
        ->and($second->line->fresh()->refunded_quantity)->toBe(0)->and($second->fresh()->status)->toBe('refund_review')
        ->and($second->line->order->checkout->fresh()->snapshot)->toBe($snapshot)->and($second->line->order->fresh()->total_cents)->toBe(9000);
    Http::assertNothingSent();
});

test('a maker can offer shipping for a changed market and payment stays closed while the order has a hold', function () {
    $record = paidPickup($this, enrolledPickup($this), true);
    $order = $record->line->order;
    $order->update(['review_required' => true, 'review_reason' => Order::PICKUP_CHANGED]);
    $url = $this->base.'/account/event-pickup/'.$record->order_line_id;
    $remedy = $this->sellerPage.'/'.$record->order_line_id.'/remedy';
    $suggest = ['choice' => 'shipping', 'previous_status' => 'reserved'];
    $this->get($this->sellerPage)->assertSee('Offer a shipping quote');
    $this->post($remedy, $suggest)->assertRedirect();
    $this->post($remedy, $suggest)->assertRedirect();
    $address = ['choice' => 'shipping', 'details' => '23 Example Lane, Greenville'];
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/orders/'.$order->id)->assertSee('Send your address');
    $this->post($url.'/options', $address)->assertRedirect();
    $key = $record->fresh()->private_details['shipping_key'];
    $this->post($url.'/options', $address)->assertRedirect();
    expect($record->fresh()->private_details['shipping_key'])->toBe($key);
    $this->withSession(['marketplace_identity' => $this->seller->id])->post($remedy, $suggest)->assertConflict();
    $reader = Mockery::mock(\App\Services\Marketplace\EventPickupShipping::class);
    $reader->shouldReceive('invoice')->once()->andReturn(['id' => 'in_QA', 'cents' => 750, 'paid' => false, 'url' => 'https://invoice.stripe.com/example']);
    $this->app->instance(\App\Services\Marketplace\EventPickupShipping::class, $reader);
    $this->actingAs($this->staff)->post($this->ops.'/lines/'.$record->order_line_id.'/shipping-quote', ['invoice_id' => 'in_QA'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/orders/'.$order->id)->assertSee('$7.50')->assertDontSee('Review shipping payment');
    $this->post($url.'/confirm', ['accepted' => 1, 'quote' => $record->fresh()->quoteKey()])->assertConflict();
    expect($record->fresh()->status)->toBe('shipping_offered')->and($order->fresh()->review_required)->toBeTrue();
    $order->update(['review_required' => false, 'review_reason' => null]);
    $this->get($this->base.'/account/orders/'.$order->id)->assertSee('Review shipping payment');
    Http::assertNothingSent();
});

test('an expired alternative on a held order can be requested again without accepting stale pickup details', function () {
    $record = paidPickup($this, enrolledPickup($this), true);
    $record->line->order->update(['review_required' => true, 'review_reason' => Order::PICKUP_CHANGED]);
    $this->post($this->sellerPage.'/'.$record->order_line_id.'/alternative', ['details' => 'Studio A', 'collect_at' => '2026-12-11T08:00'])->assertRedirect();
    $this->travelTo(Carbon::parse('2026-12-11 13:00:00', 'UTC'));
    $endpoint = $this->base.'/account/event-pickup/'.$record->order_line_id;
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/orders/'.$record->line->order_id)
        ->assertOk()->assertSee('The proposed time has passed')->assertSee('Send request')->assertDontSee('Confirm this pickup');
    $this->post($endpoint.'/confirm', ['quote' => $record->fresh()->quoteKey(), 'accepted' => 1])->assertConflict();
    $this->post($endpoint.'/options', ['choice' => 'alternative', 'details' => 'Another time at Studio A'])->assertRedirect();
    Http::assertNothingSent();
});

test('a personalized estimate needs a current quantity and event commitment and each paid receipt keeps its own estimate', function () {
    $offer = enrolledPickup($this, 'personalized');
    $this->listing->update(['lead_time' => 'Ready in 2 business days']);
    $firstPaid = paidPickup($this, $offer->fresh(), true);
    $this->listing->update(['lead_time' => 'Ready in 15 to 20 business days']);
    InventoryLevel::create(['listing_id' => $this->listing->id, 'shopify_location_gid' => $this->location->shopify_location_gid, 'quantity' => 10]);
    $requestUrl = $this->base.'/event-pickup/'.$offer->id.'/ask';
    $this->withSession(['marketplace_identity' => $this->shopper->id])->post($requestUrl, ['quantity' => 3, 'request_key' => (string) Str::uuid()])->assertRedirect();
    $this->post($requestUrl, ['quantity' => 2, 'request_key' => (string) Str::uuid()])->assertRedirect();
    [$three, $two] = PickupAsk::orderBy('id')->get()->all();
    $reviewUrl = $this->sellerPage.'/requests/'.$three->id;
    $screen = $this->withSession(['marketplace_identity' => $this->seller->id])->get($this->sellerPage)->assertOk()
        ->assertSee('Ready in 15 to 20 business days')->assertSee('I can have all 3 ready at Winter market by Dec 12, 2026 · 10:00 am EST');
    $key = $three->approvalHash($offer->fresh(), $three->terms_hash);
    $screen->assertSee($key);
    $this->post($reviewUrl, ['decision' => 'approved'])->assertUnprocessable();
    $this->post($reviewUrl, ['decision' => 'approved', 'ready_confirmation' => $two->approvalHash($offer->fresh(), $two->terms_hash)])->assertUnprocessable();
    $this->post($this->sellerPage.'/requests/'.$two->id, ['decision' => 'declined'])->assertRedirect();
    $this->listing->update(['lead_time' => 'Ready in 4 business days']);
    $this->post($reviewUrl, ['decision' => 'approved', 'ready_confirmation' => $key])->assertUnprocessable();
    $current = $three->approvalHash($offer->fresh(), $three->terms_hash);
    $this->post($reviewUrl, ['decision' => 'approved', 'ready_confirmation' => $current])->assertRedirect();
    $this->post($reviewUrl, ['decision' => 'approved', 'ready_confirmation' => $current])->assertConflict();
    $confirmation = \App\Models\Marketplace\Audit::where('action', 'pickup.readiness_confirmed')->sole();
    expect($confirmation->subject_id)->toBe($three->id)->and($confirmation->details['quantity'])->toBe(3)
        ->and($confirmation->details['estimate'])->toBe('Ready in 4 business days')->and($confirmation->details['market_id'])->toBe($this->market->id);
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/pickup-requests')->assertSee('Review and reserve');
    $agreement = app(EventPickupOffers::class)->agreement($offer->fresh());
    $this->post($this->base.'/cart/add', ['listing_id' => $this->listing->id, 'quantity' => 3, 'group' => 'pickup:'.$this->location->id, 'agreement' => $agreement, 'ask_id' => $three->id])->assertRedirect('/cart');
    $secondPaid = paidPickup($this, $offer->fresh(), true);
    $this->listing->update(['lead_time' => 'New estimate after both sales']);
    $this->get($this->base.'/account/pickup-requests')->assertSee('Request a new approval')->assertDontSee('Review and reserve');
    $this->get($this->base.'/products/print')->assertSee('Ask maker first')->assertDontSee('Add event pickup to your bag');
    $this->post($this->base.'/cart/add', ['listing_id' => $this->listing->id, 'quantity' => 1, 'group' => 'pickup:'.$this->location->id, 'agreement' => $agreement, 'ask_id' => $three->id])->assertUnprocessable();
    $this->get($this->base.'/account/orders/'.$firstPaid->line->order_id)->assertSee('Ready in 2 business days');
    $this->get($this->base.'/account/orders/'.$secondPaid->line->order_id)->assertSee('Ready in 4 business days');
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($this->base.'/maker/'.$this->maker->id.'?tab=orders')
        ->assertOk()->assertSee('Maker’s estimate at checkout')->assertSee('Ready in 2 business days')->assertSee('Ready in 4 business days');
    Http::assertNothingSent();
});

test('a booth link keeps its date and offers only approved products that can be prepared there', function () {
    $link = $this->sellerPage.'?market='.$this->market->id;
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($link)
        ->assertOk()->assertSeeText('Set up products')->assertDontSeeText('Opt in and save terms');
    $this->withSession(['marketplace_identity' => $this->host->id])->from($this->base.'/organizer')
        ->post($this->enable, ['enabled' => 1])->assertRedirect($this->base.'/organizer#event-pickups');

    $this->withSession(['marketplace_identity' => $this->seller->id]);
    $this->get($this->sellerPage.'?market=99999')->assertOk()
        ->assertSeeText('See open dates')->assertDontSeeText('Opt in and save terms');
    $this->get($link)->assertOk()->assertSeeText('Woodblock print')
        ->assertSee('name="market_id" value="'.$this->market->id.'"', false)->assertSeeText('Opt in and save terms');
    $this->maker->update(['private_details' => ['delivery' => ['processing_days' => 5]]]);
    $this->get($link)->assertOk()->assertSeeText('Set up products')->assertDontSeeText('Opt in and save terms');
    $this->maker->update(['private_details' => []]);
    $this->listing->update(['pickup_location_ids' => []]);
    $this->get($link)->assertOk()->assertSeeText('Set up products')->assertDontSeeText('Opt in and save terms');
    $this->listing->update(['pickup_location_ids' => [$this->location->id], 'status' => 'draft']);
    $this->get($link)->assertOk()->assertDontSeeText('Opt in and save terms');
    $this->listing->update(['status' => 'approved']);
    $this->location->update(['active' => false]);
    $this->get($link)->assertOk()->assertDontSeeText('Opt in and save terms');
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($link)->assertForbidden();
});

test('the organizer sees one reservation action and its cutoff while paid pickups retain their terms', function () {
    $dashboard = $this->base.'/organizer';
    $this->withSession(['marketplace_identity' => $this->host->id])->get($dashboard)
        ->assertOk()->assertSeeText('New reservations closed')->assertSeeText('Dec 11, 2026 · 4:15 pm EST')
        ->assertSeeText('Open event pickup reservations')->assertDontSeeText('Close new reservations');
    $pickup = paidPickup($this, enrolledPickup($this));
    $terms = $pickup->getRawOriginal();
    $this->withSession(['marketplace_identity' => $this->host->id])->get($dashboard)
        ->assertOk()->assertSeeText('New reservations open')->assertSeeText('Close new reservations')->assertDontSeeText('Open event pickup reservations');
    $this->post($this->enable, ['enabled' => 0])->assertRedirect();
    $this->get($dashboard)->assertOk()->assertSeeText('New reservations closed')->assertSeeText('Open event pickup reservations');
    expect($pickup->fresh()->getRawOriginal())->toBe($terms);
    expect($pickup->line->order->review_required)->toBeFalse();
    $this->travelTo(Carbon::parse('2026-12-11 22:01:00', 'UTC'));
    $this->get($dashboard)->assertOk()->assertSeeText('New reservations closed')->assertDontSeeText('Open event pickup reservations');
    $this->post($this->enable, ['enabled' => 1])->assertConflict();
});

test('event and maker opt in separately, stock gates payment, and approvals belong to one buyer and expire without an order', function () {
    $this->withSession(['marketplace_identity' => $this->shopper->id])->post($this->enable, ['enabled' => 1])->assertForbidden();
    $offer = enrolledPickup($this, 'personalized');
    $offers = app(EventPickupOffers::class);
    expect($offers->cutoff($this->market)->format('Y-m-d H:i'))->toBe('2026-12-11 21:15');
    $this->market->update(['pickup_cutoff_at' => '2026-12-11 19:30:00']);
    expect($offers->cutoff($this->market)->format('Y-m-d H:i'))->toBe('2026-12-11 18:45');
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/products/print')->assertOk()->assertSee('Ask maker first');
    $cart = ['listing_id' => $this->listing->id, 'quantity' => 1, 'group' => 'pickup:'.$this->location->id, 'agreement' => $offers->agreement($offer)];
    $this->post($this->base.'/cart/add', $cart)->assertUnprocessable();
    $fields = ['quantity' => '2', 'request_key' => (string) Str::uuid()];
    $this->post($this->base.'/event-pickup/'.$offer->id.'/ask', $fields)->assertRedirect();
    $this->post($this->base.'/event-pickup/'.$offer->id.'/ask', $fields)->assertRedirect();
    $ask = PickupAsk::sole();
    $this->withSession(['marketplace_identity' => $this->seller->id])->post($this->sellerPage.'/requests/'.$ask->id, ['decision' => 'approved'])->assertUnprocessable();
    InventoryLevel::create(['listing_id' => $offer->listing_id, 'shopify_location_gid' => $this->location->shopify_location_gid, 'quantity' => 3]);
    $this->post($this->sellerPage.'/requests/'.$ask->id, ['decision' => 'approved'])->assertRedirect();
    $this->get($this->sellerPage)->assertOk()->assertDontSee($this->shopper->email);
    $this->post($this->base.'/cart/add', [...$cart, 'ask_id' => $ask->id])->assertUnprocessable();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/notifications')->assertSee('approved');
    $this->get($this->base.'/products/print')->assertSee('I agree to these pickup terms.');
    $this->post($this->base.'/cart/add', [...$cart, 'ask_id' => $ask->id])->assertRedirect('/cart');
    $this->travelTo(Carbon::parse('2026-12-11 20:00:00', 'UTC'));
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($ask->fresh()->status)->toBe('expired')->and(Order::count())->toBe(0)->and(Checkout::count())->toBe(0);
    Http::assertNothingSent();
});

test('shoppers can distinguish an order at a confirmed pickup from a free market request', function () {
    $offer = enrolledPickup($this);
    $inventory = InventoryLevel::create(['listing_id' => $offer->listing_id, 'shopify_location_gid' => $this->location->shopify_location_gid, 'quantity' => 3]);
    $studio = PickupLocation::create(['name' => 'Fern Paper Studio', 'address' => '12 Paper Mill Road', 'instructions' => 'Wait for your ready email.', 'shopify_location_gid' => 'eb:studio:fixture', 'active' => true]);
    $this->maker->update(['name' => 'Fern Paper Co.']);
    $this->listing->update(['stock_quantity' => 3, 'shipping' => false, 'pickup_location_ids' => [$studio->id, $this->location->id],
        'images' => ['/images/marketplace/categories/art-prints.jpg'], 'description' => 'A hand-pulled woodblock print on cotton paper.']);
    $this->market->makers()->updateExistingPivot($this->maker->id, ['booth' => 'A4']);
    config(['marketplace.checkout_enabled' => true, 'marketplace.basket_design_preview' => true]);
    $connection = Connection::create(['uuid' => (string) Str::uuid(), 'shop_domain' => 'pickup-fixture.myshopify.com', 'shop_gid' => 'gid://shopify/Shop/100', 'publication_gid' => 'gid://shopify/Publication/200',
        'credentials' => ['webhook_secret' => 'fixture'], 'test_mode' => true, 'verified_at' => now(), 'created_by' => $this->staff->id]);
    app(MarketplaceAccess::class)->settings()->update(['connection_id' => $connection->id, 'checkout_enabled' => true, 'support_email' => 'support@example.test',
        'shipping_policy' => 'US delivery.', 'return_policy' => 'Contact support.', 'privacy_policy' => 'Order data is used for pickup.',
        'readiness' => array_fill_keys(['merchant_setup', 'shipping', 'tax', 'guest_checkout', 'policies'], true)]);
    $rates = app(MarketplaceRates::class);
    $rates->accept($this->maker, $this->seller, $rates->global());
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    session()->forget('status');
    $product = $this->base.'/products/print';
    $phase = getenv('BASKET_PICKUP_FIXTURES');
    $capture = function ($page, string $name) use ($phase): void {
        if ($phase) {
            $directory = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/pickup-options-'.$name.'.html', $page->getContent());
        }
    };
    if ($phase) {
        $this->withVite();
    }
    $page = $this->get($product)->assertOk();
    $page->assertSeeTextInOrder(['Pick up at Fern Paper Studio', 'Pickup at Winter market', 'Booth A4', 'Start checkout by', 'Ask to see it at a market', 'Request only', 'A hand-pulled woodblock print']);
    $capture($page, 'after');

    $selection = ['listing_id' => $this->listing->id, 'quantity' => 1, 'group' => 'pickup:'.$this->location->id, 'agreement' => $page->viewData('eventChoices')[0]['agreement']];
    $this->post($this->base.'/cart/add', \Illuminate\Support\Arr::except($selection, ['agreement']))->assertUnprocessable();
    $this->post($this->base.'/cart/add', $selection)->assertRedirect('/cart');
    $bag = $this->get($this->base.'/cart')->assertOk()->assertSeeText('Pickup · Winter market')->assertSeeText('Woodblock print');
    $capture($bag, 'bag');

    $item = ['bring_item' => 'listing:'.$this->listing->id, 'bring_market' => $this->market->id];
    $inbox = $this->base.'/account/makers/'.$this->maker->id.'/messages';
    $reviewUrl = $inbox.'?'.http_build_query($item);
    $this->post($inbox, ['action' => 'market_follow', ...$item])->assertRedirect($reviewUrl);
    $review = $this->get($reviewUrl)->assertOk()->assertSeeText('Send private request');
    $capture($review, 'review');
    $request = [...$item, 'action' => 'market_send', 'request_id' => (string) Str::uuid(), 'stamp' => $review->viewData('marketRequest')['stamp'], 'note' => 'Can I see the paper in person?'];
    $this->post($inbox, $request)->assertRedirect($inbox);
    $this->post($inbox, $request)->assertRedirect($inbox);
    $this->assertDatabaseCount('marketplace_maker_messages', 1);

    $inventory->update(['quantity' => 0]);
    $requestOnly = $this->get($product)->assertOk()->assertSeeTextInOrder(['Pick up at Fern Paper Studio', 'Pickup at Winter market', 'Request only', 'Ask by', 'Ask maker first']);
    $capture($requestOnly, 'request-only');
    $this->travelTo(app(EventPickupOffers::class)->offerCutoff($offer)->addSecond());
    $closed = $this->get($product)->assertOk()->assertDontSee('event-pickup-'.$offer->id)->assertSeeText('Ask to see it at a market');
    $capture($closed, 'closed');
    $this->post($this->base.'/cart/add', $selection)->assertUnprocessable();
    $this->assertDatabaseCount('marketplace_orders', 0);
    $this->assertDatabaseCount('marketplace_checkouts', 0);
    Http::assertNothingSent();
});

test('native quantity changes preserve the buyer’s original event agreement and never exceed a maker approval', function () {
    $tenant = \App\Models\Tenant::create(['name' => 'Pickup test', 'slug' => 'pickup-test']);
    \App\Models\Marketplace\Store::create(['tenant_id' => $tenant->id, 'name' => 'Pickup test', 'host' => 'pickup.test', 'verified_at' => now()]);
    config(['marketplace.checkout_provider' => 'everbranch']);
    $offer = enrolledPickup($this, 'personalized');
    $group = 'pickup:'.$this->location->id;
    InventoryLevel::create(['listing_id' => $this->listing->id, 'shopify_location_gid' => 'eb:'.$group, 'quantity' => 4]);
    $this->withSession(['marketplace_identity' => $this->shopper->id])->post($this->base.'/event-pickup/'.$offer->id.'/ask',
        ['quantity' => 2, 'request_key' => (string) Str::uuid()])->assertRedirect();
    $ask = PickupAsk::sole();
    $this->withSession(['marketplace_identity' => $this->seller->id])->post($this->sellerPage.'/requests/'.$ask->id, ['decision' => 'approved'])->assertRedirect();
    $cart = ['listing_id' => $this->listing->id, 'quantity' => 1, 'group' => $group, 'agreement' => app(EventPickupOffers::class)->agreement($offer), 'ask_id' => $ask->id];
    $this->withSession(['marketplace_identity' => $this->shopper->id])->post($this->base.'/cart/add', $cart)->assertRedirect('/cart');
    $key = $this->listing->id.':'.$group;
    $path = $this->base.'/cart/quantity';
    $this->post($path, ['key' => $key, 'previous' => 1, 'quantity' => 2, 'ask_id' => 999])->assertRedirect('/cart')->assertSessionHasNoErrors();
    $this->post($path, ['key' => $key, 'previous' => 2, 'quantity' => 3])->assertSessionHasErrors('quantity');
    $offer->update(['terms' => 'New pickup instructions.']);
    $this->post($path, ['key' => $key, 'previous' => 2, 'quantity' => 1])->assertSessionHasErrors('quantity');
    expect(session('marketplace_cart')[$key])->toMatchArray([...$cart, 'quantity' => 2]);
    Http::assertNothingSent();
});

test('the pickup reminder is private and an uncollected resellable item receives one original-provider refund after 48 hours', function () {
    $record = paidPickup($this, enrolledPickup($this));
    expect($record->resolve_at->format('Y-m-d H:i'))->toBe('2026-12-14 21:00');
    $this->travelTo(Carbon::parse('2026-12-12 10:00:00', 'UTC'));
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect(DB::table('marketplace_customer_notifications')->where('kind', 'pickup_reminder')->count())->toBe(1);
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/notifications')->assertSee('Pickup reminder for Woodblock print');
    $this->withSession(['marketplace_identity' => $this->host->id])->get($this->base.'/account/notifications')->assertDontSee('Pickup reminder for Woodblock print');
    $this->travelTo(Carbon::parse('2026-12-14 21:01:00', 'UTC'));
    $fake = Mockery::mock(MarketplaceFulfillment::class);
    $fake->shouldReceive('refundPreview')->once()->andReturn(['amount_cents' => 9000]);
    $fake->shouldReceive('refund')->once()->andReturnUsing(function ($line, $quantity, $ship, $cents, $key, $actor) {
        expect($quantity)->toBe(3)->and($ship)->toBe(0)->and($cents)->toBe(9000)->and(Str::isUuid($key))->toBeTrue()->and($actor)->toBeNull();
        $line->update(['refunded_quantity' => $quantity]);
    });
    $this->app->instance(MarketplaceFulfillment::class, $fake);
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($record->fresh()->status)->toBe('refunded')->and(DB::table('marketplace_pickup_organizer_entries')->count())->toBe(0);
    Http::assertNothingSent();
});

test('confirmed collected lines accrue an organizer share, proportionately reverse returns and require weekly payment review', function () {
    $record = paidPickup($this, enrolledPickup($this));
    $service = app(EventPickupSettlement::class);
    $line = $record->line;
    $service->sync($line);
    expect($record->fresh()->organizer_accrued_cents)->toBe(0);
    $service->beginCollection($line, ['collector_name' => 'Pickup delegate', 'maker_identity_id' => $this->seller->id], (string) Str::uuid());
    $service->sync($line);
    expect($record->fresh()->organizer_accrued_cents)->toBe(0);
    $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $service->sync($line);
    $service->sync($line);
    expect($record->fresh()->organizer_accrued_cents)->toBe(180);
    $line->update(['refunded_quantity' => 1]);
    $service->sync($line);
    expect($record->fresh()->organizer_accrued_cents)->toBe(120)->and(DB::table('marketplace_pickup_organizer_entries')->pluck('amount_cents')->all())->toBe([180, -60]);
    $this->travelTo(Carbon::parse('2026-12-14 15:00:00', 'UTC'));
    $this->actingAs($this->staff)->get($this->ops)->assertOk();
    $this->post($this->ops.'/statements', ['identity_id' => $this->host->id, 'week_ending' => '2026-12-13'])->assertRedirect();
    $statement = OrganizerPickupStatement::sole();
    expect($statement->amount_cents)->toBe(120)->and($statement->status)->toBe('approved');
    $payment = ['reference' => 'External settlement 563', 'amount_cents' => 120];
    \App\Models\Marketplace\Statement::create(['uuid' => (string) Str::uuid(), 'maker_id' => $this->maker->id,
        'status' => 'paid', 'paid_at' => now(), 'bank_reference' => 'Supplier-345', 'amount_cents' => 120]);
    $this->post($this->ops.'/statements/'.$statement->id.'/paid', ['reference' => 'supplier-345', 'amount_cents' => 120])->assertConflict();
    expect($statement->fresh()->status)->toBe('approved');
    $line->update(['refunded_quantity' => 2]);
    $service->sync($line);
    $url = $this->ops.'/statements/'.$statement->id;
    $this->post($url.'/paid', $payment)->assertConflict();
    $this->post($url.'/refresh')->assertRedirect();
    expect($statement->fresh()->amount_cents)->toBe(60);
    $this->post($url.'/paid', $payment)->assertConflict();
    $payment['amount_cents'] = 60;
    $this->post($url.'/paid', $payment)->assertRedirect();
    $this->post($url.'/paid', $payment)->assertRedirect();
    $this->post($url.'/paid', [...$payment, 'reference' => 'Different reference'])->assertConflict();
    expect($statement->fresh()->status)->toBe('paid');
    $this->withSession(['marketplace_identity' => $this->host->id])->get($this->base.'/organizer')->assertOk()->assertDontSee('Pickup delegate')->assertDontSee($this->shopper->email);
    Http::assertNothingSent();
});

test('only the buyer confirms a maker-proposed collection date and previous paid orders retain their terms', function () {
    $offer = enrolledPickup($this);
    $record = paidPickup($this, $offer);
    $line = $record->line;
    $url = $this->base.'/account/event-pickup/'.$line->id;
    $orderUrl = $this->base.'/account/orders/'.$line->order_id;
    $this->withSession(['marketplace_identity' => $this->host->id])->post($url.'/options', ['choice' => 'alternative', 'details' => 'Meet me next Friday'])->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($orderUrl)->assertOk()->assertSee('48 hours');
    $this->post($url.'/options', ['choice' => 'alternative', 'details' => 'Meet me next Friday'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->seller->id])->post($this->sellerPage.'/'.$line->id.'/alternative', ['details' => 'Studio desk, signed handoff', 'collect_at' => '2026-12-18T16:30'])->assertRedirect();
    expect($record->fresh()->status)->toBe('alternative_offered');
    $this->post($url.'/confirm', ['accepted' => 1, 'quote' => $record->fresh()->quoteKey()])->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($orderUrl)->assertSee('Studio desk, signed handoff');
    $this->post($url.'/confirm', ['accepted' => 1, 'quote' => str_repeat('a', 64)])->assertConflict();
    $this->post($url.'/confirm', ['accepted' => 1, 'quote' => $record->fresh()->quoteKey()])->assertRedirect();
    expect($record->fresh()->resolve_at->format('Y-m-d H:i'))->toBe('2026-12-20 21:30');
    $offer->update(['terms' => 'Changed future agreement', 'active' => false]);
    expect($record->fresh()->terms['terms'])->toContain('48 hours');
    $line->eventPickup()->delete();
    app(EventPickupSettlement::class)->register($line, ['quantity' => 3, 'listing_id' => $this->listing->id]);
    expect($line->fresh()->eventPickup)->toBeNull();
    Http::assertNothingSent();
});

test('paid shipping requires a matched original-merchant invoice, explicit customer acceptance and provider payment', function () {
    $record = paidPickup($this, enrolledPickup($this));
    $url = $this->base.'/account/event-pickup/'.$record->order_line_id;
    $this->withSession(['marketplace_identity' => $this->shopper->id])->post($url.'/options', ['choice' => 'shipping', 'details' => '12 Test Road, Easley SC 29640'])->assertRedirect();
    $quoteUrl = $this->ops.'/lines/'.$record->order_line_id.'/shipping-quote';
    $key = $record->fresh()->private_details['shipping_key'];
    $paid = false;
    $wrong = true;
    $this->partialMock(MarketplaceNativeCheckout::class, function ($mock) {
        $mock->shouldReceive('client')->andReturnUsing(fn () => Http::asJson()->withoutRedirecting());
    });
    Http::fake(function ($request) use (&$paid, &$wrong, $key) {
        expect($request->method())->toBe('GET')->and(strtok($request->url(), '?'))->toBe('https://api.stripe.com/v1/invoices/in_pickupfixture');

        return Http::response(['id' => 'in_pickupfixture', 'metadata' => ['mm_pickup_reference' => $wrong ? 'foreign' : $key], 'livemode' => true, 'currency' => 'usd',
            'collection_method' => 'send_invoice', 'customer_email' => $this->shopper->email, 'total' => 850, 'amount_paid' => $paid ? 850 : 0, 'amount_remaining' => $paid ? 0 : 850,
            'payments' => ['data' => $paid ? [['status' => 'paid', 'currency' => 'usd', 'payment' => ['type' => 'payment_intent'], 'amount_paid' => 850]] : []],
            'status' => $paid ? 'paid' : 'open', 'hosted_invoice_url' => 'https://invoice.stripe.com/i/testcase']);
    });
    $this->actingAs($this->staff)->post($quoteUrl, ['invoice_id' => 'in_pickupfixture'])->assertUnprocessable();
    $wrong = false;
    $this->post($quoteUrl, ['invoice_id' => 'in_pickupfixture'])->assertRedirect();
    expect($record->fresh()->status)->toBe('shipping_offered');
    $this->get($this->base.'/account/orders/'.$record->line->order_id)->assertSee('$8.50')->assertDontSee('invoice.stripe.com');
    $this->post($url.'/confirm', ['accepted' => 1, 'quote' => $record->fresh()->quoteKey()])->assertRedirect('https://invoice.stripe.com/i/testcase');
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($record->fresh()->status)->toBe('shipping_accepted');
    $paid = true;
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($record->fresh()->status)->toBe('shipping_paid')->and($record->fresh()->organizer_accrued_cents)->toBe(0);
    $this->get($this->base.'/account/notifications')->assertSee('Your shipping payment was confirmed.');
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($this->sellerPage)->assertSee('12 Test Road');
    $this->withSession(['marketplace_identity' => $this->host->id])->get($this->base.'/organizer')->assertDontSee('12 Test Road');
});

test('perishable no-shows retain their explicit maker terms and require review without an automatic refund', function () {
    $offer = enrolledPickup($this, 'perishable');
    $record = paidPickup($this, $offer);
    $this->travelTo(Carbon::parse('2026-12-14 21:01:00', 'UTC'));
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($record->fresh()->status)->toBe('maker_review')->and($record->terms['terms'])->toBe('Refrigerate and collect by closing.');
    Http::assertNothingSent();
});

test('PayPal and Shopify shipping invoices require the matching buyer and a provider-settled nonmanual payment', function (string $provider): void {
    $record = paidPickup($this, enrolledPickup($this));
    $order = $record->line->order;
    $key = 'fixture-shipping-key';
    $record->update(['private_details' => ['shipping_key' => $key]]);
    $actualPayment = false;
    $id = $provider === 'paypal' ? 'INV2-ABCD-EFGH-IJKL' : '55221';
    if ($provider === 'paypal') {
        $checkout = $order->checkout;
        $checkout->update(['snapshot' => [...$checkout->snapshot, 'paypal' => ['environment' => 'live', 'merchant_id' => 'fixture']]]);
        $order->update(['provider' => 'paypal']);
        $this->partialMock(\App\Services\Marketplace\MarketplacePayPal::class, function ($mock) {
            $mock->shouldReceive('client')->andReturnUsing(fn () => Http::asJson()->withoutRedirecting());
            $mock->shouldReceive('base')->andReturn('https://api-m.paypal.com');
        });
        Http::fake(function ($request) use ($id, $key, &$actualPayment) {
            expect($request->method())->toBe('GET')->and($request->url())->toBe('https://api-m.paypal.com/v2/invoicing/invoices/'.$id);

            return Http::response(['id' => $id, 'detail' => ['reference' => $key, 'metadata' => ['recipient_view_url' => 'https://www.paypal.com/invoice/view/test']],
                'amount' => ['currency_code' => 'USD', 'value' => '8.00'], 'status' => 'PAID',
                'primary_recipients' => [['billing_info' => ['email_address' => $this->shopper->email]]],
                'payments' => ['paid_amount' => ['currency_code' => 'USD', 'value' => '8.00'], 'transactions' => [['type' => $actualPayment ? 'PAYPAL' : 'EXTERNAL', 'payment_id' => 'T000001', 'amount' => ['currency_code' => 'USD', 'value' => '8.00']]]]]);
        });
    } else {
        $connection = \App\Models\Marketplace\Connection::create(['uuid' => (string) Str::uuid(), 'shop_domain' => 'pickup-fixture.myshopify.com', 'shop_gid' => 'gid://shopify/Shop/132',
            'publication_gid' => 'gid://shopify/Publication/35', 'credentials' => ['admin_token' => 'fixture'], 'test_mode' => false, 'verified_at' => now(), 'created_by' => $this->staff->id]);
        $order->update(['provider' => $provider, 'connection_id' => $connection->id]);
        Http::fake(function ($request) use ($id, $key, &$actualPayment) {
            expect($request->method())->toBe('POST')->and($request['query'])->toContain('query PickupShippingInvoice');

            return Http::response(['data' => ['draftOrder' => ['id' => 'gid://shopify/DraftOrder/'.$id, 'email' => $this->shopper->email, 'invoiceUrl' => 'https://pickup-fixture.myshopify.com/invoice/1',
                'status' => 'COMPLETED', 'customAttributes' => [['key' => 'mm_pickup_reference', 'value' => $key]],
                'totalPriceSet' => ['shopMoney' => ['currencyCode' => 'USD', 'amount' => '8.00']],
                'order' => ['displayFinancialStatus' => 'PAID', 'totalReceivedSet' => ['shopMoney' => ['currencyCode' => 'USD', 'amount' => '8.00']],
                    'transactions' => [['kind' => 'SALE', 'status' => 'SUCCESS', 'manualPaymentGateway' => ! $actualPayment, 'test' => false, 'amountSet' => ['shopMoney' => ['currencyCode' => 'USD', 'amount' => '8.00']]]]]]]]);
        });
    }
    $reader = app(\App\Services\Marketplace\EventPickupShipping::class);
    expect(fn () => $reader->invoice($record->fresh(), $id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $actualPayment = true;
    expect($reader->invoice($record->fresh(), $id)['paid'])->toBeTrue();
    $order->update(['email_hash' => hash('sha256', 'different@example.test')]);
    expect(fn () => $reader->invoice($record->fresh(), $id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
})->with(['paypal', 'shopify', 'shop_pay']);

test('customer orders show the purchased item and link the exact pickup event and maker per line', function () {
    $this->listing->update(['images' => ['/images/fixture-print.webp']]);
    $record = paidPickup($this, enrolledPickup($this));
    $id = $record->line->order_id;
    $url = $this->base.'/account/orders';
    $another = Maker::create(['name' => 'Other Studio', 'slug' => 'other-studio', 'status' => 'approved', 'story' => 'Cards', 'city' => 'Easley']);
    $record->line->order->lines()->create(['maker_id' => $another->id, 'listing_id' => 99,
        'provider_line_gid' => 'li_other', 'title' => 'Pressed card', 'quantity' => 1,
        'unit_price_cents' => 400, 'maker_unit_cents' => 300, 'rate_id' => $record->line->rate_id]);
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($url)->assertOk()
        ->assertSee('/images/fixture-print.webp')->assertSee('/products/print')->assertSeeText('Woodblock print')
        ->assertSeeText('× 3')->assertSee('/makers/test-maker')->assertSeeText('Winter market')->assertSee('/markets/winter')
        ->assertSeeText('Pressed card')->assertSee('/makers/other-studio')->assertSee($url.'/'.$id);
    $detail = $this->get($url.'/'.$id)->assertOk()->assertSee('/markets/winter')->assertSee('/makers/test-maker')->assertSee($url);
    expect($detail->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->market->update(['status' => 'cancelled']);
    $this->listing->update(['status' => 'paused']);
    $this->get($url)->assertOk()->assertSeeText('Winter market')->assertDontSee('/markets/winter')
        ->assertDontSee('/products/print')->assertDontSee('/images/fixture-print.webp');
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($url)->assertOk()->assertDontSeeText('Woodblock print');
    Http::assertNothingSent();
});

test('synthetic order history keeps the exact maker and market on previous visits', function () {
    $this->maker->update(['name' => 'Laurel Press']);
    $this->listing->update(['title' => 'Blue Ridge woodblock print', 'images' => ['/images/marketplace/categories/art-prints.jpg']]);
    $this->market->update(['name' => 'Fern Hollow Winter Market']);
    $offer = enrolledPickup($this);
    $print = paidPickup($this, $offer)->line;
    $print->order->update(['number' => 'MM-1042']);
    $print->update(['fulfillment_status' => 'ready']);
    foreach ([['Clay Creek Studio', 'Stoneware mug', 'ceramics', 2400], ['Willow & Wick', 'Cedar soy candle', 'candles', 1600]] as $n => [$maker, $title, $slug, $price]) {
        $shop = Maker::create(['name' => $maker, 'slug' => $slug, 'status' => 'approved', 'story' => $title, 'city' => 'Easley']);
        $listing = Listing::create(['maker_id' => $shop->id, 'title' => $title, 'slug' => $slug, 'status' => 'approved', 'price_cents' => $price,
            'description' => $title, 'category' => $slug, 'images' => ['/images/marketplace/categories/'.$slug.'.jpg']]);
        $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
            'group_key' => 'shipping', 'status' => 'paid', 'snapshot' => ['lines' => []], 'expires_at' => now()->addHour()]);
        $order = Order::create(['checkout_id' => $checkout->id, 'number' => 'MM-'.(1027 - 7 * $n), 'provider' => 'stripe',
            'provider_order_gid' => 'cs_fixture_'.$n, 'identity_id' => $this->shopper->id, 'email_hash' => hash('sha256', $this->shopper->email),
            'customer' => ['email' => $this->shopper->email], 'group_key' => 'shipping', 'merchandise_cents' => $price, 'total_cents' => $price,
            'status' => 'paid', 'test_mode' => false, 'created_at' => now()->subDays(7 + 9 * $n)]);
        $order->lines()->create(['maker_id' => $shop->id, 'listing_id' => $listing->id, 'title' => $title, 'quantity' => 1,
            'provider_line_gid' => 'li_fixture_'.$n, 'rate_id' => $print->rate_id, 'unit_price_cents' => $price, 'maker_unit_cents' => $price - 200,
            'fulfillment_status' => 'fulfilled']);
    }
    if (getenv('MARKETPLACE_ORDER_FIXTURES')) {
        $this->withVite();
    }
    $this->flushSession();
    $response = $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/orders')->assertOk()
        ->assertDontSeeText('Product pickup terms saved')
        ->assertSeeTextInOrder(['Blue Ridge woodblock print', 'Laurel Press', 'Fern Hollow Winter Market', 'Stoneware mug', 'Clay Creek Studio', 'Cedar soy candle'])
        ->assertDontSee($this->shopper->email);
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    if (getenv('MARKETPLACE_ORDER_FIXTURES')) {
        $directory = storage_path('framework/testing/marketplace-console');
        Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/customer-orders.html', $response->getContent());
    }
});

test('the event pickup QR is only available alongside the ready buyer code and never on the packing list', function () {
    $record = paidPickup($this, enrolledPickup($this));
    $line = $record->line;
    $service = app(MarketplaceFulfillment::class);
    $code = $service->pickupCode($line);
    $url = $this->base.'/account/orders/'.$line->order_id;
    $this->get($this->sellerPage)->assertOk()->assertDontSee('data-pickup-scanner');
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($url)->assertOk()->assertDontSee('data-pickup-qr')->assertDontSee($code);
    $line->update(['fulfillment_status' => 'ready']);
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($url)->assertNotFound();
    $this->get($this->sellerPage)->assertOk()->assertSee('data-pickup-scanner')->assertSee('Scan pickup QR')
        ->assertSee('name="pickup_code"', false)->assertSee('Confirm collection')->assertDontSee($code)->assertDontSee('data-pickup-qr');
    $writer = new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(
        new \BaconQrCode\Renderer\RendererStyle\RendererStyle(174, 4), new \BaconQrCode\Renderer\Image\SvgImageBackEnd));
    $image = 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($code));
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($url)->assertOk()->assertSee('data-pickup-qr')
        ->assertSee($image, false)->assertSee($code);
    $line->order->update(['review_required' => true]);
    $this->get($url)->assertOk()->assertDontSee($code)->assertDontSee('data-pickup-qr');
    $line->order->update(['review_required' => false]);
    $line->update(['fulfillment_status' => 'fulfilled']);
    $this->get($url)->assertOk()->assertDontSee($code)->assertDontSee('data-pickup-qr');
    Http::assertNothingSent();
});

test('pickup reservation deadlines require a valid pair and older forms preserve the saved deadline until explicitly cleared', function () {
    $offer = enrolledPickup($this);
    $url = $this->sellerPage.'/policy';
    $policy = ['version' => 1, 'hours' => 48, 'alternative' => 1, 'shipping' => 1];
    $offers = app(EventPickupOffers::class);
    $legacy = $offers->agreement($offer);
    foreach ([
        ['order_days_before' => 1],
        ['order_time' => '09:30'],
        ['order_days_before' => 0, 'order_time' => '09:30'],
        ['order_days_before' => 91, 'order_time' => '09:30'],
        ['order_days_before' => 1.5, 'order_time' => '09:30'],
        ['order_days_before' => 1, 'order_time' => '24:00'],
        ['order_days_before' => 1, 'order_time' => '09:60'],
    ] as $invalid) {
        $this->postJson($url, $policy + $invalid)->assertUnprocessable();
    }
    $this->post($url, $policy)->assertRedirect()->assertSessionHasNoErrors();
    expect($offers->agreement($offer->fresh()))->toBe($legacy);

    $this->post($url, $policy + ['order_days_before' => '90', 'order_time' => '09:30'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, [...$policy, 'version' => 2, 'hours' => 72])->assertRedirect()->assertSessionHasNoErrors();
    expect(EventPickupPolicy::forMaker($this->maker->fresh()))->toMatchArray([
        'version' => 3, 'hours' => 72, 'order_days_before' => 90, 'order_time' => '09:30',
    ]);
    $this->post($url, [...$policy, 'version' => 3, 'hours' => 72, 'order_days_before' => '', 'order_time' => ''])
        ->assertRedirect()->assertSessionHasNoErrors();
    $cleared = EventPickupPolicy::forMaker($this->maker->fresh());
    expect($cleared['version'])->toBe(4)->and($cleared['order_days_before'] ?? null)->toBeNull()
        ->and($cleared['order_time'] ?? null)->toBeNull()
        ->and($offers->offerCutoff($offer->fresh())->equalTo($offers->cutoff($this->market)))->toBeTrue();
    Http::assertNothingSent();
});

test('each maker gets final counts on time and existing holds survive the first cutoff', function () {
    $offer = enrolledPickup($this);
    $offers = app(EventPickupOffers::class);
    $group = 'pickup:'.$this->location->id;
    $policy = ['version' => 1, 'hours' => 48, 'alternative' => 1, 'shipping' => 1, 'order_days_before' => 2, 'order_time' => '10:00'];
    $this->post($this->sellerPage.'/policy', $policy)->assertRedirect()->assertSessionHasNoErrors();
    $prior = $offers->agreement($offer->fresh());
    $paid = paidPickup($this, $offer->fresh());
    $this->post($this->sellerPage.'/policy', [...$policy, 'version' => 2, 'order_time' => '09:15'])->assertRedirect()->assertSessionHasNoErrors();
    expect(fn () => $offers->termsFor($this->listing, $group, 1, $this->shopper, ['agreement' => $prior]))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'Review the current event pickup terms');

    $maker = Maker::create(['name' => 'Oak Studio', 'slug' => 'oak-studio', 'story' => 'Prints', 'city' => 'Easley', 'status' => 'approved']);
    $seller = Identity::create(['email' => 'oak-owner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $seller->id, 'role' => 'owner', 'active' => true]);
    $this->market->makers()->attach($maker->id, ['status' => 'approved']);
    $other = $this->listing->replicate()->fill(['slug' => 'oak-card', 'maker_id' => $maker->id]);
    $other->save();
    $offer->replicate()->fill(['listing_id' => $other->id, 'maker_id' => $maker->id])->save();
    $otherUrl = $this->base.'/maker/'.$maker->id.'/event-pickup/policy';
    $this->post($otherUrl, $policy)->assertForbidden();
    $this->withSession(['marketplace_identity' => $seller->id])->post($otherUrl, [...$policy, 'order_days_before' => 1, 'order_time' => '13:00'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $first = $offers->productChoices($this->listing, $this->shopper)[0];
    $second = $offers->productChoices($other, $this->shopper)[0];
    expect($first['cutoff']->toDateTimeString())->toBe('2026-12-10 13:30:00')
        ->and($second['cutoff']->toDateTimeString())->toBe('2026-12-11 17:15:00')
        ->and($paid->fresh()->terms['policy']['order_time'])->toBe('10:00');
    $lines = [$offers->termsFor($other, $group, 1, $this->shopper, $second), $offers->termsFor($this->listing, $group, 1, $this->shopper, $first)];
    $this->travelTo(Carbon::parse('2026-12-10 13:29:59', 'UTC'));
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
        'group_key' => $group, 'status' => 'creating', 'snapshot' => ['manual_card' => true, 'lines' => $lines], 'expires_at' => now()->addMinutes(45)]);
    $offers->bindApprovals($checkout);
    expect($checkout->fresh()->expires_at->toDateTimeString())->toBe('2026-12-10 13:44:59');
    expect($offers->productChoices($this->listing, $this->shopper))->toHaveCount(1);
    $this->travelTo(Carbon::parse('2026-12-10 13:30:00', 'UTC'));
    expect($checkout->fresh()->expires_at->isFuture())->toBeTrue()
        ->and(fn () => $offers->bindApprovals($checkout))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($offers->productChoices($this->listing, $this->shopper))->toBeEmpty()
        ->and(fn () => $offers->termsFor($this->listing, $group, 1, $this->shopper, $first))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($offers->productChoices($other, $this->shopper))->toHaveCount(1);
    Http::assertNothingSent();
});

test('a pickup countdown uses the first valid local minute at a daylight saving boundary', function (string $starts, string $time, string $expected) {
    $offer = enrolledPickup($this);
    $this->market->update(['starts_at' => $starts, 'ends_at' => Carbon::parse($starts)->addHours(4)]);
    $this->post($this->sellerPage.'/policy', ['version' => 1, 'hours' => 48, 'order_days_before' => 1, 'order_time' => $time])
        ->assertRedirect()->assertSessionHasNoErrors();
    $offers = app(EventPickupOffers::class);
    expect($offers->finalCutoff($offer->fresh())->toDateTimeString())->toBe($expected)
        ->and($offers->offerCutoff($offer->fresh())->toDateTimeString())->toBe(Carbon::parse($expected, 'UTC')->subMinutes(45)->toDateTimeString());
})->with([
    ['2027-03-15 14:00:00', '02:30', '2027-03-14 07:00:00'],
    ['2027-11-08 15:00:00', '01:30', '2027-11-07 05:30:00'],
]);

test('a cancellation notice closes existing pickup links and rejects a stale bag selection', function () {
    $offer = enrolledPickup($this);
    $service = app(EventPickupOffers::class);
    $selection = ['agreement' => $service->agreement($offer)];
    DB::transaction(fn () => app(\App\Services\Marketplace\MarketNotices::class)->save('market:'.$this->market->id, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));
    expect($service->productChoices($this->listing, $this->shopper))->toBeEmpty()
        ->and(fn () => $service->termsFor($this->listing, 'pickup:'.$this->location->id, 1, $this->shopper, $selection))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertNothingSent();
});

test('a maker deadline counts local calendar days across DST without extending prep or market deadlines', function () {
    $offer = enrolledPickup($this);
    $offers = app(EventPickupOffers::class);
    $this->market->update(['starts_at' => '2027-03-15 14:00:00', 'ends_at' => '2027-03-15 20:00:00']);
    $this->post($this->sellerPage.'/policy', ['version' => 1, 'hours' => 48, 'order_days_before' => 2, 'order_time' => '10:00'])
        ->assertRedirect()->assertSessionHasNoErrors();
    // Monday opens in EDT. Two calendar days earlier is Saturday in EST, and one business day earlier is Friday.
    expect($offers->finalCutoff($offer->fresh())->toDateTimeString())->toBe('2027-03-13 15:00:00');
    $this->maker->refresh()->update(['private_details' => [...$this->maker->private_details, 'delivery' => ['processing_days' => 1]]]);
    expect($offers->finalCutoff($offer->fresh())->toDateTimeString())->toBe('2027-03-12 15:00:00');
    $this->market->update(['pickup_cutoff_at' => '2027-03-11 21:00:00']);
    expect($offers->finalCutoff($offer->fresh())->toDateTimeString())->toBe('2027-03-11 21:00:00');
});

test('variant prep closes a market choice and its checkout without changing paid terms', function () {
    $offer = enrolledPickup($this);
    $offers = app(EventPickupOffers::class);
    expect($offers->snapshot($offer))->not->toHaveKey('processing_days');
    $this->maker->update(['private_details' => ['delivery' => ['processing_days' => 1, 'processing_days_by_listing' => [$this->listing->id => 2]]]]);
    $offer = $offer->fresh();
    $choice = $offers->productChoices($this->listing, $this->shopper)[0];
    expect($choice['cutoff']->toDateTimeString())->toBe('2026-12-10 14:15:00');
    $group = 'pickup:'.$this->location->id;
    $line = $offers->termsFor($this->listing, $group, 1, $this->shopper, ['agreement' => $choice['agreement']]);
    expect($line['pickup_terms']['processing_days'])->toBe(2);
    $paid = paidPickup($this, $offer);
    $this->travelTo(Carbon::parse('2026-12-10 14:14:00', 'UTC'));
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
        'group_key' => $group, 'status' => 'creating', 'snapshot' => ['manual_card' => true, 'lines' => [$line]], 'expires_at' => now()->addMinutes(45)]);
    $offers->bindApprovals($checkout);
    expect($checkout->fresh()->expires_at->toDateTimeString())->toBe('2026-12-10 14:29:00');
    $this->travelTo(Carbon::parse('2026-12-10 15:00:00', 'UTC'));
    expect($offers->productChoices($this->listing, $this->shopper))->toBeEmpty()
        ->and(fn () => $offers->termsFor($this->listing, $group, 1, $this->shopper, $choice))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->maker->update(['private_details' => ['delivery' => ['processing_days' => 1, 'processing_days_by_listing' => [$this->listing->id => 0]]]]);
    expect($offers->offerCutoff($offer->fresh())->equalTo($offers->cutoff($this->market)))->toBeTrue()
        ->and($paid->fresh()->terms['processing_days'])->toBe(2)
        ->and($paid->fresh()->terms['cutoff_at'])->toBe($line['pickup_terms']['cutoff_at']);
});

test('shop prep skips weekends at the local event hour across DST and respects earlier market cutoffs', function () {
    $offer = enrolledPickup($this, 'personalized');
    $offers = app(EventPickupOffers::class);
    $this->maker->update(['private_details' => ['delivery' => ['processing_days' => 1]]]);
    $this->market->update(['starts_at' => '2027-03-15 14:00:00', 'ends_at' => '2027-03-15 20:00:00']);
    expect($offers->finalCutoff($offer->fresh())->toDateTimeString())->toBe('2027-03-12 15:00:00');
    $this->withSession(['marketplace_identity' => $this->shopper->id])->post($this->base.'/event-pickup/'.$offer->id.'/ask',
        ['quantity' => 1, 'request_key' => (string) Str::uuid()])->assertRedirect();
    expect(PickupAsk::sole()->expires_at->toDateTimeString())->toBe('2027-03-12 14:15:00');
    $this->market->update(['pickup_cutoff_at' => '2027-03-11 21:00:00']);
    expect($offers->finalCutoff($offer->fresh())->toDateTimeString())->toBe('2027-03-11 21:00:00');
});

test('bag combines two makers at one event only after both qualify and accepts each policy together', function () {
    $offer = enrolledPickup($this);
    $maker = Maker::create(['name' => 'Oak Studio', 'slug' => 'oak-studio', 'story' => 'Prints', 'city' => 'Easley', 'status' => 'approved']);
    $this->market->makers()->attach($maker->id, ['status' => 'approved']);
    $other = $this->listing->replicate()->forceFill(['slug' => 'postcard', 'title' => 'Postcard', 'maker_id' => $maker->id, 'lead_time' => 'One business day']);
    $other->save();
    $second = $offer->replicate()->forceFill(['listing_id' => $other->id, 'maker_id' => $maker->id]);
    $second->save();
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    foreach ([$this->listing, $other] as $listing) {
        InventoryLevel::create(['listing_id' => $listing->id, 'shopify_location_gid' => $this->location->shopify_location_gid, 'quantity' => 2]);
        $this->post($this->base.'/cart/add', ['listing_id' => $listing->id, 'group' => 'shipping', 'quantity' => 2])->assertRedirect('/cart');
    }
    if (getenv('MARKETPLACE_DELIVERY_FIXTURES')) {
        $this->withVite();
    }
    $shop = $this->base.'/markets/winter/shop';
    $this->get($shop)->assertOk()->assertSee('Woodblock print')->assertSee('Postcard')->assertSee('#event-pickup-'.$second->id)
        ->assertSee('/account/orders')->assertSee('/cart')->assertDontSee('myshopify.com');
    $this->get($shop.'?maker='.$maker->id)->assertOk()->assertSee('Postcard')->assertDontSee('Woodblock print');
    $this->get($shop.'?maker=999999')->assertNotFound();
    $page = $this->get($this->base.'/cart')->assertOk()->assertSeeText('Pick up everything at one market')->assertSeeText('One business day');
    if (getenv('MARKETPLACE_DELIVERY_FIXTURES')) {
        file_put_contents(storage_path('framework/testing/marketplace-console/bag-together.html'), $page->getContent());
    }
    $page->assertDontSee('#event-pickup-', false);
    $choice = $page->viewData('delivery')['together'][0];
    expect($choice['lines'])->toHaveCount(2);
    $url = $this->base.'/cart/delivery';
    $this->post($url, ['choice' => $choice['token']])->assertSessionHasErrors('accept');
    $change = ['choice' => $choice['token'], 'accept' => 1];
    $second->update(['active' => false]);
    $this->get($shop)->assertOk()->assertDontSee('Postcard');
    $this->post($url, $change)->assertSessionHasErrors('choice');
    $cart = $this->get($this->base.'/cart')->assertOk()->assertDontSeeText('Pick up everything at one market')->viewData('groups');
    expect(array_keys($cart))->toBe(['shipping']);
    $second->update(['active' => true]);
    $this->post($url, $change)->assertRedirect('/cart');
    $page = $this->get($this->base.'/cart')->assertOk()->assertSeeText('Pickup · Winter market')->assertSeeText('Start checkout by')->assertSee($shop, false);
    $page->assertSee('href="/products/print#event-pickup-'.$offer->id.'"', false)
        ->assertSee('href="/products/postcard#event-pickup-'.$second->id.'"', false);
    $this->get($this->base.'/products/postcard')->assertOk()->assertSee('id="event-pickup-'.$second->id.'"', false);
    $second->update(['active' => false]);
    $review = $this->get($this->base.'/cart')->assertOk()->assertSee('href="/products/postcard"', false)
        ->assertDontSee('#event-pickup-'.$second->id, false)
        ->assertSee('<p role="alert">Your pickup option is unavailable.</p>', false)
        ->assertSeeText('Ship this item');
    expect($review->viewData('delivery')['blocked'])->toHaveKey('pickup:'.$this->location->id);
    $second->update(['active' => true]);
    $group = 'pickup:'.$this->location->id;
    $entries = $page->viewData('groups')[$group]['lines'];
    expect($entries)->toHaveCount(2)->and($entries[0]['agreement'])->not->toEqual($entries[1]['agreement']);
    $this->post($url, $change)->assertSessionHasErrors('choice');
    $token = $page->viewData('delivery')['items'][$entries[0]['key']]['options'][0]['token'];
    $this->post($url, ['choice' => $token])->assertRedirect('/cart');
    $page = $this->get($this->base.'/cart')->assertOk()->assertSeeText('2 checkout groups');
    expect($page->viewData('groups')['shipping']['lines'][0])->not->toHaveKey('agreement');
    expect($page->viewData('groups')[$group]['lines'][0]['quantity'])->toBe(2);
});

test('bag offers the later of two markets if this variant cannot be made before the first', function () {
    $first = enrolledPickup($this);
    $place = $this->location->replicate()->forceFill(['name' => 'River market', 'shopify_location_gid' => 'eb:market:river']);
    $place->save();
    $market = $this->market->replicate()->forceFill(['slug' => 'river', 'name' => 'River market', 'pickup_location_id' => $place->id,
        'starts_at' => '2026-12-19 15:00:00', 'ends_at' => '2026-12-19 21:00:00']);
    $market->save();
    $claim = $this->claim->replicate()->forceFill(['market_id' => $market->id]);
    $claim->save();
    $market->makers()->attach($this->maker->id, ['status' => 'approved']);
    $first->program->replicate()->forceFill(['market_id' => $market->id, 'organizer_assignment_id' => $claim->id])->save();
    $this->listing->update(['pickup_location_ids' => [$this->location->id, $place->id]]);
    $first->replicate()->forceFill(['market_id' => $market->id])->save();
    foreach ([$this->location, $place] as $spot) {
        InventoryLevel::create(['listing_id' => $this->listing->id, 'shopify_location_gid' => $spot->shopify_location_gid, 'quantity' => 5]);
    }
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->post($this->base.'/cart/add', ['listing_id' => $this->listing->id, 'group' => 'shipping', 'quantity' => 1])->assertRedirect('/cart');
    $page = $this->get($this->base.'/cart')->assertOk()->assertSeeText('Winter market')->assertSeeText('River market');
    $choices = $page->viewData('delivery')['items'][$this->listing->id.':shipping']['options'];
    expect($choices)->toHaveCount(2);
    $this->maker->update(['private_details' => ['delivery' => ['processing_days' => 0, 'processing_days_by_listing' => [$this->listing->id => 3]]]]);
    $page = $this->get($this->base.'/cart')->assertOk()->assertDontSeeText('Winter market')->assertSeeText('River market')->assertSeeText('3 business days');
    $this->post($this->base.'/cart/delivery', ['choice' => $choices[0]['token'], 'accept' => 1])->assertSessionHasErrors('choice');
    $valid = $page->viewData('delivery')['items'][$this->listing->id.':shipping']['options'];
    expect($valid)->toHaveCount(1);
    $this->post($this->base.'/cart/delivery', ['choice' => $valid[0]['token'], 'accept' => 1])->assertRedirect('/cart');
    $this->get($this->base.'/cart')->assertOk()->assertSeeText('Pickup · River market')->assertDontSeeText('Winter market');
});

test('a pickup uses the organizer share frozen at checkout and older snapshots retain their original share', function () {
    $offer = enrolledPickup($this);
    $legacy = paidPickup($this, $offer);
    $rates = app(MarketplaceRates::class);
    \App\Services\Marketplace\PilotPolicy::publish(['pickup_reward_bps' => 350], 1, $this->staff);
    $line = ['listing_id' => $this->listing->id, 'maker_id' => $this->maker->id, 'quantity' => 3,
        'pickup_terms' => app(EventPickupOffers::class)->snapshot($offer), ...$rates->checkoutAmounts($this->listing, $rates->global())];
    $snapshot = $rates->allocateOrderFees([$line])[0];
    \App\Services\Marketplace\PilotPolicy::publish(['pickup_reward_bps' => 0], 2, $this->staff);
    $next = $legacy->line->replicate()->fill(['provider_line_gid' => 'li_'.Str::random(10)]);
    $next->save();
    app(EventPickupSettlement::class)->register($next, $snapshot);
    expect($legacy->fresh()->terms['organizer_total_cents'])->toBe(180)
        ->and(EventPickupLine::findOrFail($next->id)->terms['organizer_total_cents'])->toBe(315)
        ->and($rates->allocateOrderFees([$line])[0]['pickup_reward_bps'])->toBe(0);
});

test('a hundred dollar verified handoff earns two dollars once and canceled events cannot earn new shares', function () {
    $offer = enrolledPickup($this);
    $service = app(EventPickupSettlement::class);
    foreach (['published', 'cancelled'] as $status) {
        $record = paidPickup($this, $offer);
        $line = $record->line;
        $line->update(['unit_price_cents' => 10000, 'maker_unit_cents' => 9000, 'quantity' => 1]);
        $line->order->update(['total_cents' => 10000, 'merchandise_cents' => 10000]);
        $terms = $record->terms;
        $record->delete();
        $service->register($line, ['pickup_terms' => $terms, 'pickup_reward_bps' => 200, 'fees' => ['marketplace_cents' => 1000]]);
        $this->market->update(['status' => $status]);
        $service->sync($line);
        expect($line->eventPickup->organizer_accrued_cents)->toBe(0);
        $key = (string) Str::uuid();
        $handoff = ['collector_name' => 'Customer', 'maker_identity_id' => $this->seller->id];
        $service->beginCollection($line, $handoff, $key);
        $service->beginCollection($line, $handoff, $key);
        $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
        $service->sync($line);
        $service->sync($line);
        expect($line->eventPickup->fresh()->organizer_accrued_cents)->toBe($status === 'published' ? 200 : 0);
        $line->update(['refunded_quantity' => 1]);
        $service->sync($line);
        $service->sync($line);
    }
    expect(DB::table('marketplace_pickup_organizer_entries')->pluck('amount_cents')->all())->toBe([200, -200]);
    Http::assertNothingSent();
});

test('a return after a paid organizer week offsets the next week and references cannot be reused', function () {
    $offer = enrolledPickup($this);
    $service = app(EventPickupSettlement::class);
    $records = [paidPickup($this, $offer), paidPickup($this, $offer)];
    $this->actingAs($this->staff);
    foreach ($records as $i => $record) {
        $line = $record->line;
        $service->beginCollection($line, ['collector_name' => 'Customer', 'maker_identity_id' => $this->seller->id], (string) Str::uuid());
        $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
        $service->sync($line);
        if (! $i) {
            // Issue the first statement after Sunday. The second pickup gets its own extended pickup window.
            $records[1]->update(['resolve_at' => now()->addDays(5)]);
            $this->travelTo(Carbon::parse('2026-12-14 15:00:00', 'UTC'));
        } else {
            $this->travelTo(Carbon::parse('2026-12-21 15:00:00', 'UTC'));
        }
        $this->post($this->ops.'/statements', ['identity_id' => $this->host->id, 'week_ending' => $i ? '2026-12-20' : '2026-12-13'])->assertRedirect();
        $statement = OrganizerPickupStatement::latest('id')->firstOrFail();
        expect($statement->amount_cents)->toBe(180);
        $url = $this->ops.'/statements/'.$statement->id;
        if (! $i) {
            $this->post($url.'/paid', ['reference' => 'Bank-07', 'amount_cents' => 180])->assertRedirect();

            continue;
        }
        $this->post($url.'/paid', ['reference' => ' bank-07 ', 'amount_cents' => 180])->assertConflict();
        $records[0]->line->update(['refunded_quantity' => 1]);
        $service->sync($records[0]->line);
        $this->post($url.'/paid', ['reference' => 'Bank-08', 'amount_cents' => 180])->assertConflict();
        $this->post($url.'/refresh')->assertRedirect();
        expect($statement->fresh()->amount_cents)->toBe(120);
        $this->post($url.'/paid', ['reference' => 'Bank-08', 'amount_cents' => 180])->assertConflict();
        $this->post($url.'/paid', ['reference' => 'Bank-08', 'amount_cents' => 120])->assertRedirect();
        $this->post($url.'/paid', ['reference' => 'Bank-08', 'amount_cents' => 120])->assertRedirect();
    }
    expect((string) OrganizerPickupStatement::where('status', 'paid')->sum('amount_cents'))->toBe('300')
        ->and(\App\Models\Marketplace\Audit::where('action', 'pickup.payment_recorded')->count())->toBe(2);
    Http::assertNothingSent();
});

function cancelFixtureMarket($test): void
{
    $test->actingAs($test->staff)->post('https://app.pickup.test/marketplace/operations/markets', [
        'market_id' => $test->market->id, 'name' => 'Winter market', 'kind' => 'market', 'status' => 'cancelled',
        'address' => $test->market->address, 'timezone' => $test->market->timezone,
        'starts_at' => '2026-12-12T10:00', 'ends_at' => '2026-12-12T16:00',
    ])->assertSessionHasNoErrors()->assertRedirect();
}

test('a cancelled date refunds one remaining standard pickup once, without touching a shipment or a protected order', function () {
    $offer = enrolledPickup($this);
    $record = paidPickup($this, $offer, true);
    $record->line->update(['refunded_quantity' => 1]);
    $shipment = paidPickup($this, $offer, true);
    $shipment->update(['status' => 'shipping_paid']);
    $hold = paidPickup($this, $offer, true);
    $hold->line->order->update(['review_required' => true, 'review_reason' => 'Financial dispute']);
    $other = paidPickup($this, $offer, true);
    $other->update(['private_details' => ['dispute' => ['status' => 'open']]]);
    $accepted = paidPickup($this, $offer, true);
    $accepted->update(['status' => 'alternative_confirmed', 'private_details' => ['accepted_at' => now()->toIso8601String()]]);
    cancelFixtureMarket($this);
    $deadline = $record->fresh()->cancellationDeadline();
    expect($deadline?->equalTo(now()->addHours(48)))->toBeTrue();
    $this->travel(2)->hours();
    cancelFixtureMarket($this);
    $this->travel(46 * 60 - 1)->minutes();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($record->fresh()->refund_key)->toBeNull();
    $fake = Mockery::mock(MarketplaceFulfillment::class);
    $fake->shouldReceive('refundPreview')->once()->andReturn(['amount_cents' => 6000]);
    $fake->shouldReceive('refund')->once()->andReturnUsing(function ($line, $quantity, $ship, $cents, $key) use ($record) {
        expect($line->id)->toBe($record->order_line_id)->and($quantity)->toBe(2)->and($ship)->toBe(0)
            ->and($cents)->toBe(6000)->and($key)->toBe($record->fresh()->refund_key);
        $line->update(['refunded_quantity' => 3]);
    });
    $this->app->instance(MarketplaceFulfillment::class, $fake);
    $this->travel(1)->minute();
    $this->withSession(['marketplace_identity' => $this->shopper->id])
        ->post($this->base.'/account/event-pickup/'.$record->order_line_id.'/options',
            ['choice' => 'alternative', 'details' => 'After the 48-hour deadline'])->assertConflict();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($record->fresh()->status)->toBe('refunded')
        ->and($record->fresh()->private_details)->not->toHaveKey('no_show_units')
        ->and($shipment->fresh()->status)->toBe('shipping_paid')
        ->and($hold->fresh()->refund_key)->toBeNull()
        ->and($other->fresh()->refund_key)->toBeNull()
        ->and($accepted->fresh()->status)->toBe('alternative_confirmed');
    Http::assertNothingSent();
});

test('only the original shopper can request an early cancellation refund and a live line stays in review by default', function () {
    $record = paidPickup($this, enrolledPickup($this));
    cancelFixtureMarket($this);
    $url = $this->base.'/account/event-pickup/'.$record->order_line_id.'/refund';
    $data = ['confirm' => 1, 'quote' => $record->fresh()->quoteKey()];
    $this->withSession(['marketplace_identity' => $this->seller->id])->post($url, $data)->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->base.'/account/orders/'.$record->line->order_id)
        ->assertOk()->assertSee('Request refund now')->assertSee('Market cancelled');
    $this->post($url, ['quote' => str_repeat('0', 64)] + $data)->assertConflict();
    $this->post($url, $data)->assertRedirect();
    $this->post($url, $data)->assertRedirect();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($record->fresh()->status)->toBe('refund_review')->and($record->line->fresh()->refunded_quantity)->toBe(0);
    Http::assertNothingSent();
});

test('a cancelled date immediately refunds unstarted work and protects work already started', function (string $kind) {
    $offer = enrolledPickup($this, $kind);
    $unstarted = paidPickup($this, $offer, true);
    $working = paidPickup($this, $offer, true);
    $working->update(['private_details' => ['work_started_at' => now()->subHour()->toIso8601String()]]);
    cancelFixtureMarket($this);
    $fake = Mockery::mock(MarketplaceFulfillment::class);
    $fake->shouldReceive('refundPreview')->once()->andReturn(['amount_cents' => 9000]);
    $fake->shouldReceive('refund')->once()->andReturnUsing(function ($line) use ($unstarted) {
        expect($line->id)->toBe($unstarted->order_line_id);
        $line->update(['refunded_quantity' => 3]);
    });
    $this->app->instance(MarketplaceFulfillment::class, $fake);
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->travel(49)->hours();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($unstarted->fresh()->status)->toBe('refunded')->and($working->fresh()->status)->toBe('reserved')
        ->and($working->fresh()->cancellationDeadline())->toBeNull();
    Http::assertNothingSent();
})->with(['perishable', 'personalized']);

test('an existing pickup hold without a cancellation clock keeps remedies after the old no-show window', function () {
    $record = paidPickup($this, enrolledPickup($this), true);
    $order = $record->line->order;
    $order->update(['review_required' => true, 'review_reason' => Order::PICKUP_CHANGED]);
    $this->travelTo(Carbon::parse('2026-12-16 13:00:00', 'UTC'));
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->withSession(['marketplace_identity' => $this->shopper->id])
        ->get($this->base.'/account/orders/'.$order->id)->assertOk()->assertSee('Send request')->assertDontSee('Resolve by');
    $this->post($this->base.'/account/event-pickup/'.$record->order_line_id.'/options',
        ['choice' => 'alternative', 'details' => 'Friday at the studio'])->assertRedirect();
    expect($record->fresh()->status)->toBe('alternative_requested')->and($record->fresh()->refund_key)->toBeNull();
    Http::assertNothingSent();
});

test('market day separates confirmed attendance from pickup stock and enforces maker deadlines', function () {
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $offer = enrolledPickup($this);
    $inventory = InventoryLevel::create(['listing_id' => $offer->listing_id, 'shopify_location_gid' => $this->location->shopify_location_gid, 'quantity' => 3]);
    $this->listing->update(['stock_quantity' => 3, 'images' => ['/images/marketplace/categories/art-prints.jpg']]);
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $shop = $this->base.'/shop';
    $this->get($shop)->assertOk()->assertSee('Shop for pickup')->assertSee('See lineup')
        ->assertSee('#event-pickup-'.$offer->id)->assertSee('Review pickup')->assertDontSee('Add for shipping')
        ->assertDontSee($this->seller->email)->assertDontSee('Sponsored');
    $this->post($this->base.'/products/'.$this->listing->slug.'/preferences/saved', ['selected' => 1, 'from' => 'shop', 'market' => 'winter'])
        ->assertRedirect($shop.'?market=winter#shop-listing-'.$this->listing->id);
    $this->get($shop)->assertOk()->assertSee('day-saved');
    $inventory->update(['quantity' => 0]);
    $this->get($shop)->assertOk()->assertSee('See lineup')->assertDontSee('Shop for pickup');
    $inventory->update(['quantity' => 1]);
    $this->travelTo(app(EventPickupOffers::class)->offerCutoff($offer));
    $this->get($shop)->assertOk()->assertSee('See lineup')->assertDontSee('Shop for pickup');
    $this->market->makers()->updateExistingPivot($this->maker->id, ['status' => 'invited']);
    $this->get($shop)->assertOk()->assertDontSee('See lineup');
});

test('market day remembers only opted in dates and skips cancelled, expired and unpublished markets', function () {
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $next = $this->market->replicate()->fill(['slug' => 'spring', 'name' => 'Spring Market', 'pickup_location_id' => null, 'starts_at' => now()->addWeek(), 'ends_at' => now()->addDays(8)]);
    $next->save();
    $shop = $this->base.'/shop';
    $this->post($shop.'/market', ['market' => 'spring'])->assertRedirect($shop.'?market=spring')->assertCookieMissing('mm_preferred_market');
    $this->post($shop.'/market', ['market' => 'spring', 'remember' => 'save'])->assertCookie('mm_preferred_market', 'spring');
    $this->withCookie('mm_preferred_market', 'spring')->get($shop)->assertOk()->assertViewHas('day', fn ($day) => $day['market']->is($next));
    $this->get($shop.'?market=winter')->assertViewHas('day', fn ($day) => $day['market']->is($this->market));
    $this->post($shop.'/market', ['market' => 'spring', 'remember' => 'clear'])->assertCookieExpired('mm_preferred_market');
    cancelFixtureMarket($this);
    $this->get($shop.'?market=winter')->assertOk()->assertDontSee('Winter market')->assertSee('Spring Market');
    $next->update(['status' => 'draft']);
    $this->get($shop)->assertOk()->assertDontSee('Spring Market');
    $this->post($shop.'/market', ['market' => 'spring', 'remember' => 'save'])->assertSessionHasErrors('market');
    $next->update(['status' => $this->market->status]);
    $this->travel(10)->days();
    $this->get($shop)->assertOk()->assertSee('Shop local makers')->assertDontSee('Winter market');
});

it('renders the new shop with current public goods, guest entry and private personalization', function () {
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets', 'marketplace.checkout_enabled' => false]);
    $this->market->update(['address' => 'Market Square, Greenville, SC 29601', 'name' => 'Greenville Saturday Market']);
    $this->maker->update(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Powdersville']);
    foreach (range(1, 6) as $i) {
        $row = $this->market->replicate()->fill(['name' => 'Travelers Rest Farmers Market', 'address' => 'Travelers Rest, SC', 'slug' => 'rest-'.$i, 'pickup_location_id' => null, 'starts_at' => now()->addWeeks($i), 'ends_at' => now()->addWeeks($i)->addHours(4)]);
        $row->save();
    }
    $this->listing->update(['images' => ['/images/marketplace/categories/art-prints.jpg'], 'stock_quantity' => 4]);
    $this->withSession(['marketplace_identity' => null]);
    $url = $this->base.'/shop';
    if (getenv('DAY_CAPTURE')) {
        $this->withVite();
    }
    $capture = function ($page, $name) {
        if ($dir = getenv('DAY_CAPTURE')) {
            file_put_contents($dir.'/'.$name.'.html', $page->getContent());
        }
    };
    $home = $this->get($this->base.'/')->assertOk()->assertSee('landPin', false)->assertSee('Travelers Rest, SC');
    $capture($home, 'home');
    $guest = $this->get($url)->assertOk()->assertSee('Shop by collection')->assertSee('Modern Forestry')->assertSee('day-welcome')->assertSee('data-day-autostart', false)
        ->assertSee('data-day-trees', false)->assertDontSee('Sponsored')->assertDontSee('Shop for pickup')->assertDontSee('Add for shipping')
        ->assertDontSee('data-day-follow', false)->assertDontSee('For you');
    $guest->assertSeeInOrder(['shop-menu-button', 'shop-categories', 'shop-heroes', 'Featured maker', 'Upcoming markets'])
        ->assertDontSee('class="day-scene"', false)
        ->assertViewHas('day', fn ($day) => $day['selectedMarket'] === null && $day['weekend']->isNotEmpty());
    $guest->assertSee('Markets in Upstate SC')->assertDontSee('Save Greenville Saturday Market');
    $capture($guest, 'shop');
    $north = Market::where('slug', 'rest-6')->firstOrFail();
    $north->update(['address' => 'Asheville, NC', 'name' => 'Mountain Market']);
    $this->get($url.'?area=NC')->assertOk()->assertSee('Markets in Western NC')
        ->assertViewHas('day', fn ($day) => $day['nearby']->pluck('id')->all() === [$north->id] && ! $day['selectedMarket']);
    $this->get($url.'?area=unknown')->assertOk()->assertSee('Markets in Upstate SC');
    $capture($this->get($url.'?all=1')->assertOk()->assertSee('All products')->assertDontSee('shop-heroes'), 'all');
    $capture($this->get($url.'?budget=25')->assertOk()->assertSee('Remove budget filter')->assertDontSee('shop-heroes'), 'gift');
    $capture($this->get($url.'?market=rest-1')->assertOk()->assertSee('day-scene')->assertDontSee('shop-heroes'), 'other');
    $capture($this->get($url.'?q=garland')->assertOk()->assertDontSee('day-welcome'), 'search');
    $capture($this->get($url.'/category/candles')->assertOk()->assertDontSee('day-welcome')->assertSee('shop-categories')->assertDontSee('shop-heroes')->assertDontSee('Featured maker'), 'category');
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->postJson($this->base.'/makers/modern-forestry-nmeiji/follow', ['following' => true])->assertOk();
    $page = $this->get($url)->assertOk()->assertSee('data-day-autostart', false)->assertSee('1 maker you follow')->assertSee('day-following')->assertSee('For you')->assertSee('data-day-follow', false);
    $page->assertSee('Save Greenville Saturday Market');
    $capture($page, 'member');
    foreach ([$this->seller, $this->host] as $member) {
        $this->withSession(['marketplace_identity' => $member->id])->get($url)->assertOk()
            ->assertSee('first=1', false)->assertDontSee('data-day-autostart', false)->assertSee('Replay welcome');
    }
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->maker->update(['status' => 'suspended']);
    $this->get($url)->assertOk()->assertDontSee('data-day-trees', false)->assertDontSee('Modern Forestry')->assertDontSee('1 maker you follow');
});
