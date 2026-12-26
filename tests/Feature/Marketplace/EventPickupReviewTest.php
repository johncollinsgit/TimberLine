<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use App\Models\User;
use App\Services\Marketplace\EventPickupReview;
use App\Services\Marketplace\EventPickupSettlement;
use App\Services\Marketplace\MarketplaceRates;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.host' => 'pickup.test', 'marketplace.checkout_provider' => 'shopify',
        'marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets',
        'app.url' => 'https://app.pickup.test', 'marketplace.operator_user_ids' => [$this->staff->id]]);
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
    $this->buyer = Identity::create(['email' => 'private-buyer@example.test', 'active' => true]);
    $this->vendor = Identity::create(['email' => 'private-vendor@example.test', 'active' => true]);
    $this->other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $this->shop = Maker::create(['name' => 'Garden Studio', 'slug' => 'garden', 'status' => 'approved', 'story' => 'Pottery', 'city' => 'Easley']);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->vendor->id, 'role' => 'owner', 'active' => true]);
    $market = Market::create(['slug' => 'spring', 'name' => 'Spring Market', 'address' => 'Market Square', 'kind' => 'market',
        'timezone' => 'America/New_York', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(4),
        'status' => 'published', 'created_by' => $this->staff->id]);
    $terms = ['kind' => 'personalized', 'terms' => 'Initials applied after approval.', 'market' => $market->name,
        'timezone' => $market->timezone, 'market_id' => $market->id, 'agreed_by' => $this->buyer->id,
        'agreement' => hash('sha256', 'test agreement'), 'ask_id' => 1,
        'starts_at' => $market->starts_at->toIso8601String(), 'ends_at' => $market->ends_at->toIso8601String()];
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
        'group_key' => 'pickup:1', 'status' => 'paid', 'snapshot' => ['lines' => [], 'merchant' => []], 'expires_at' => now()->addHour()]);
    $this->sale = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'cs_'.Str::random(16),
        'number' => 'MM-2145', 'identity_id' => $this->buyer->id, 'customer' => ['email' => $this->buyer->email],
        'email_hash' => hash('sha256', $this->buyer->email), 'group_key' => 'pickup:1', 'merchandise_cents' => 3200,
        'discount_cents' => 0, 'shipping_cents' => 0, 'tax_cents' => 0, 'total_cents' => 3200, 'status' => 'paid', 'test_mode' => false]);
    $line = $this->sale->lines()->create(['maker_id' => $this->shop->id, 'listing_id' => 1, 'provider_line_gid' => 'li_'.Str::random(10),
        'title' => 'Monogram cup', 'quantity' => 1, 'unit_price_cents' => 3200, 'maker_unit_cents' => 2600,
        'rate_id' => app(MarketplaceRates::class)->global()->id]);
    $this->record = EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $market->id, 'terms' => $terms,
        'organizer_assignment_id' => 1, 'organizer_identity_id' => $this->other->id, 'status' => 'reserved',
        'reminder_at' => now()->addDay(), 'resolve_at' => now()->addDays(4)]);
    $this->makerUrl = 'https://pickup.test/maker/'.$this->shop->id.'/event-pickup';
    $this->makerAction = $this->makerUrl.'/'.$line->id;
    $this->buyerAction = 'https://pickup.test/account/event-pickup/'.$line->id.'/review';
    $this->orderUrl = 'https://pickup.test/account/orders/'.$this->sale->id;
    $this->staffUrl = 'https://app.pickup.test/marketplace/operations/event-pickup/disputes';
    $this->capture = function (string $name, $response): void {
        if (getenv('PICKUP_REVIEW_FIXTURES') === '1') {
            $directory = storage_path('framework/testing/pickup-review');
            File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/'.$name.'.html', $response->getContent());
        }
    };
    if (getenv('PICKUP_REVIEW_FIXTURES') === '1') {
        $this->withVite();
    }
});

test('only the owning maker records work on an agreed custom order before cancellation', function (string $kind) {
    $this->record->update(['terms' => ['kind' => $kind] + $this->record->terms]);
    $url = $this->makerAction.'/work';
    $this->withSession(['marketplace_identity' => $this->other->id])->post($url, ['action' => 'start'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->vendor->id]);
    ($this->capture)('maker-work', $this->get($this->makerUrl)->assertOk()->assertSee('Start work'));
    $this->post($url, ['action' => 'complete'])->assertConflict();
    $this->post($url, ['action' => 'start', 'work_started_at' => '1990-10-10'])->assertRedirect();
    $start = $this->record->fresh()->private_details['work_started_at'];
    expect($start)->not->toContain('1990');
    $this->travel(2)->minutes();
    $this->post($url, ['action' => 'start'])->assertRedirect();
    $this->post($url, ['action' => 'complete'])->assertRedirect();
    $details = $this->record->fresh()->private_details;
    expect($details['work_started_at'])->toBe($start)->and($details['work_completed_at'])->not->toBe($start);
    $this->assertDatabaseCount('marketplace_customer_notifications', 2);
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($this->orderUrl)
        ->assertOk()->assertSee('Work completed')->assertDontSee('Start work');
    Http::assertNothingSent();
})->with(['personalized', 'perishable']);

test('ordinary, unsigned, canceled or fulfilled goods never acquire a work timestamp', function () {
    $url = $this->makerAction.'/work';
    $this->withSession(['marketplace_identity' => $this->vendor->id]);
    $terms = $this->record->terms;
    foreach ([['kind' => 'resellable'], ['agreement' => ''], ['ask_id' => null], ['agreed_by' => $this->other->id]] as $change) {
        $this->record->update(['terms' => $change + $terms]);
        $this->post($url, ['action' => 'start'])->assertConflict();
    }
    $this->record->update(['terms' => $terms, 'private_details' => ['cancelled_at' => now()->toIso8601String()]]);
    $this->post($url, ['action' => 'start'])->assertConflict();
    $this->record->update(['private_details' => []]);
    $this->record->line->update(['fulfilled_at' => now()]);
    $this->post($url, ['action' => 'start'])->assertConflict();
    expect($this->record->fresh()->private_details)->not->toHaveKey('work_started_at');
    Http::assertNothingSent();
});

test('a pickup review keeps reasons private and requires current staff approval before a separate remedy', function (string $decision) {
    $maker = $this->makerAction.'/review';
    $note = ['message' => 'Private shopper reason', 'revision' => 0];
    $this->withSession(['marketplace_identity' => $this->buyer->id])->post($this->buyerAction, $note)->assertConflict();
    $this->record->update(['private_details' => ['cancelled_at' => now()->toIso8601String()]]);
    $this->sale->update(['review_required' => true, 'review_reason' => Order::PICKUP_CHANGED]);
    $this->withSession(['marketplace_identity' => $this->other->id])->post($this->buyerAction, $note)->assertNotFound();
    $this->post($maker, $note)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->post($this->buyerAction, $note)->assertRedirect();
    $this->post($this->buyerAction, $note)->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->vendor->id])->post($maker, ['revision' => 1, 'message' => 'Private maker reason'])->assertRedirect();
    ($this->capture)('maker-notes', $this->get($this->makerUrl)->assertOk()->assertSee('Private maker reason')->assertDontSee('Private shopper reason'));
    $this->withSession(['marketplace_identity' => $this->buyer->id]);
    ($this->capture)('shopper-notes', $this->get($this->orderUrl)->assertOk()->assertSee('Private shopper reason')->assertDontSee('Private maker reason'));
    $this->assertDatabaseCount('marketplace_customer_notifications', 2);
    $this->actingAs(User::factory()->create())->get($this->staffUrl)->assertForbidden();
    $this->actingAs($this->staff);
    ($this->capture)('staff', $this->get($this->staffUrl)->assertOk()->assertSee('Private maker reason')->assertSee('Private shopper reason'));
    $action = $this->staffUrl.'/'.$this->record->order_line_id;
    $data = ['revision' => 2, 'decision' => $decision, 'decision_note' => 'Shared decision and next steps.'];
    $this->post($action, ['revision' => 1] + $data)->assertConflict();
    $this->post($action, $data)->assertRedirect();
    $this->post($action, $data)->assertRedirect();
    $this->post($action, ['decision_note' => 'Stale attempt'] + $data)->assertConflict();
    $this->assertDatabaseCount('marketplace_customer_notifications', 4);
    $this->get($this->staffUrl.'?resolved=1')->assertSee('Shared decision and next steps.');
    $this->get($this->orderUrl)->assertSee('Shared decision and next steps.')->assertDontSee('Private maker reason');
    $this->get($this->staffUrl)->assertDontSee('Private shopper reason');
    $current = $this->record->fresh();
    expect($current->private_details['dispute']['decision'])->toBe($decision)
        ->and($current->private_details['dispute']['status'])->toBe('resolved')
        ->and($current->refund_key)->toBeNull()->and($current->status)->toBe('reserved')
        ->and($this->sale->fresh()->heldForPickupChange())->toBeTrue()
        ->and(EventPickupReview::messages($current))->toHaveCount(2)
        ->and(DB::table('marketplace_customer_notifications')->where('message', 'like', '%Private%reason%')->exists())->toBeFalse();
    Http::assertNothingSent();
})->with(['refund', 'arrange']);

test('a replacement pickup review belongs only to a verified buyer and the assigned maker', function () {
    $this->record->update(['status' => 'alternative_offered']);
    $this->sale->update(['identity_id' => $this->other->id]);
    $note = ['revision' => 0, 'message' => 'I need a different replacement pickup.'];
    $this->withSession(['marketplace_identity' => $this->buyer->id])->post($this->buyerAction, $note)->assertNotFound();
    $this->sale->update(['identity_id' => $this->buyer->id]);
    $this->post($this->buyerAction, $note)->assertRedirect();
    expect(fn () => app(EventPickupSettlement::class)->beginCollection($this->record->line, [
        'maker_identity_id' => $this->vendor->id, 'collector_name' => 'Test Shopper',
    ], (string) Str::uuid()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'Wait for the marketplace team');
    expect($this->record->fresh()->status)->toBe('alternative_offered')
        ->and($this->record->fresh()->private_details)->not->toHaveKey('collector');
    Membership::query()->update(['active' => false]);
    $this->withSession(['marketplace_identity' => $this->vendor->id])->post($this->makerAction.'/review', [
        'revision' => 1, 'message' => 'Stale response after removal.',
    ])->assertForbidden();
    expect(EventPickupReview::messages($this->record))->toHaveCount(1);
    Http::assertNothingSent();
});
