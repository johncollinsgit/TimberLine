<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test', 'marketplace.operator_user_ids' => [$this->staff->id]]);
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
    $this->host = 'https://marketsandmakers.test';
    $this->organizer = Identity::create(['email' => 'private-host@example.test', 'active' => true]);
    $this->other = Identity::create(['email' => 'other-host@example.test', 'active' => true]);
});

test('weekly proposals retain the local opening time across daylight saving, require review and deduplicate replays', function () {
    $url = $this->host.'/organizer/date-requests';
    $fields = ['request_id' => (string) Str::uuid(), 'name' => 'QA Sunday Paper Market', 'address' => '42 Paper Lane', 'timezone' => 'America/New_York',
        'starts_at' => '2040-03-04T09:00', 'ends_at' => '2040-03-04T14:00', 'context' => 'I coordinate this fictional fair.', 'occurrences' => 3, 'weeks' => 1];
    $this->withSession(['marketplace_identity' => $this->organizer->id])->get($this->host.'/organizer/setup?action=propose')
        ->assertOk()->assertSee('Repeat this market')->assertSee('data-optional-pin')
        ->assertSee('<select name="timezone" required>', false)->assertSee('value="America/New_York" selected', false);
    $this->postJson($url, [...$fields, 'starts_at' => '2040-03-04T02:30'])->assertUnprocessable();
    $this->postJson($url, [...$fields, 'market_id' => 1])->assertUnprocessable();
    $this->postJson($url, [...$fields, 'occurrences' => 13])->assertUnprocessable();
    $this->post($url, $fields)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, $fields)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, [...$fields, 'weeks' => 2])->assertConflict();
    $dates = \App\Models\Marketplace\Operation::where('kind', 'market_date_request')->where('status', 'requested')->orderBy('id')->get();
    expect(\App\Models\Marketplace\Audit::where('action', 'market.date_requested')->sole()->subject_id)->toEqual($dates->first()->id);
    expect($dates->pluck('payload.starts_at')->all())->toBe(['2040-03-04T14:00:00+00:00', '2040-03-11T13:00:00+00:00', '2040-03-18T13:00:00+00:00'])
        ->and(Market::count())->toBe(0);
});

test('an incomplete entrance pin reopens on the new date form with the chosen time zone', function () {
    $form = $this->host.'/organizer/setup?action=propose';
    $this->withSession(['marketplace_identity' => $this->organizer->id])->from($form)
        ->post($this->host.'/organizer/date-requests', [
            'request_id' => (string) Str::uuid(), 'name' => 'Winter Fair', 'address' => '8 Bay Lane',
            'starts_at' => '2040-02-10T09:00', 'ends_at' => '2040-02-10T12:00',
            'timezone' => 'America/Chicago', 'latitude' => '34.5', 'context' => 'Fair coordinator',
        ])->assertRedirect($form)->assertSessionHasErrors('longitude');
    $page = $this->get($form)->assertOk()
        ->assertSee('value="34.5"', false)->assertSee('value="America/Chicago" selected', false);
    expect($page->getContent())->toMatch('/data-optional-pin\s+open\b/');
    $this->assertDatabaseMissing('marketplace_operations', ['kind' => 'market_date_request']);
});

test('an organizer proposes one private date and staff create a draft before granting access or publishing', function () {
    $url = $this->host.'/organizer/date-requests';
    $fields = ['request_id' => (string) Str::uuid(), 'name' => 'QA Saturday Paper Market', 'address' => '42 Paper Lane', 'timezone' => 'America/New_York',
        'starts_at' => now()->addDays(8)->format('Y-m-d').'T10:00', 'ends_at' => now()->addDays(8)->format('Y-m-d').'T14:00', 'context' => 'I coordinate this fictional fair.'];
    $this->post($url, $fields)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->organizer->id])->post($url, $fields)->assertRedirect($this->host.'/organizer/setup?view=requests#requests');
    $this->post($url, $fields)->assertRedirect();
    $this->post($url, [...$fields, 'address' => 'Conflicting replay'])->assertConflict();
    $proposal = \App\Models\Marketplace\Operation::where('kind', 'market_date_request')->sole();
    expect(Market::count())->toBe(0);
    $this->get($this->host.'/organizer/setup')->assertOk()->assertSee('QA Saturday Paper Market')->assertSee('Awaiting review')
        ->assertSeeText('10:00 am – 2:00 pm')->assertSeeText('Once we approve your organizer access')
        ->assertDontSeeText('Open market dashboard');
    $this->withSession(['marketplace_identity' => $this->other->id])->get($this->host.'/organizer/setup')->assertDontSee('QA Saturday Paper Market');
    $ops = 'https://app.theeverbranch.test/marketplace/operations';
    $this->actingAs(User::factory()->create())->get($ops.'/date-requests/'.$proposal->id)->assertForbidden()->assertDontSee($this->organizer->email);
    $this->actingAs($this->staff)->get($ops.'/date-requests')->assertOk()->assertSee('QA Saturday Paper Market');
    $this->get($ops.'/date-requests/'.$proposal->id)->assertOk()->assertSee('42 Paper Lane')->assertSee($this->organizer->email)->assertDontSee('Current schedule');
    $save = [...$fields, 'kind' => 'market', 'status' => 'draft', 'proposal_id' => $proposal->id];
    $this->post($ops.'/markets', $save)->assertRedirect(route('marketplace.operator.markets.date-requests'));
    $this->post($ops.'/markets', $save)->assertRedirect();
    $draft = Market::sole();
    expect($draft->status)->toBe('draft')->and($proposal->fresh()->status)->toBe('applied')
        ->and(MarketOrganizer::sole()->status)->toBe('requested');
    $this->get($this->host.'/markets/'.$draft->slug)->assertNotFound();
    $this->post($ops.'/date-requests/'.$proposal->id.'/decline')->assertConflict();
    $change = [...$fields, 'request_id' => (string) Str::uuid(), 'market_id' => $draft->id, 'address' => '84 Paper Lane',
        'starts_at' => now()->addDays(8)->format('Y-m-d').'T11:00'];
    $this->post($url, $change)->assertForbidden();
    $this->post($ops.'/market-organizers/'.MarketOrganizer::sole()->id, ['decision' => 'approve'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->organizer->id])->get($this->host.'/organizer/setup?change_market='.$draft->id)->assertOk()->assertSee('42 Paper Lane');
    $this->post($url, $change)->assertRedirect();
    $queued = \App\Models\Marketplace\Operation::where('kind', 'market_date_request')->where('status', 'requested')->sole();
    $this->get($ops.'/date-requests/'.$queued->id)->assertOk()->assertSee('Current schedule')->assertSee('10:00 am')
        ->assertSee('42 Paper Lane')->assertSee('84 Paper Lane')->assertSee($change['starts_at']);
    expect($draft->fresh()->address)->toBe('42 Paper Lane');
    $this->post($ops.'/markets', [...$save, 'proposal_id' => $queued->id])->assertConflict();
    $this->post($ops.'/markets', [...$save, 'proposal_id' => $queued->id, 'market_id' => $draft->id, 'address' => '84 Paper Lane'])->assertRedirect();
    expect($draft->fresh()->address)->toBe('84 Paper Lane');
});

function organizerMarket(string $name, string $status = 'published', ?int $pickup = null): Market
{
    return Market::create(['name' => $name, 'slug' => Str::slug($name), 'status' => $status, 'address' => '12 Test Lane',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => 1, 'pickup_location_id' => $pickup]);
}

function organizerGrant(Identity $identity, Market $market, User $staff): void
{
    MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $identity->id,
        'requested_name' => $market->name, 'status' => 'approved', 'reviewed_by' => $staff->id]);
}

test('one selected date carries its own roster and can preview only another authorized layout', function () {
    $first = organizerMarket('First market');
    $second = organizerMarket('Second market');
    $private = organizerMarket('Other organizer market');
    organizerGrant($this->organizer, $first, $this->staff);
    organizerGrant($this->organizer, $second, $this->staff);
    organizerGrant($this->other, $private, $this->staff);
    $maker = Maker::create(['name' => 'Sunday Studio', 'slug' => 'sunday-studio', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Clay']);
    $first->makers()->attach($maker->id, ['status' => 'approved', 'booth' => 'Door']);
    $base = $this->host.'/organizer/markets/';
    $cells = [['x' => 2, 'y' => 3, 'kind' => 'booth', 'label' => 'Door']];
    $this->withSession(['marketplace_identity' => $this->organizer->id])->postJson($base.$first->id.'/layout', ['revision' => 0, 'cells' => $cells])->assertOk();
    $this->get($this->host.'/organizer?date='.$second->id)->assertOk()->assertSee($base.$second->id.'/layout')->assertDontSee($maker->name);
    $this->get($this->host.'/organizer?date='.$private->id)->assertNotFound();
    $this->get($base.$second->id.'/layout?copy='.$first->id)->assertOk()->assertViewHas('preview', $cells)->assertDontSee($maker->name);
    $this->get($base.$second->id.'/layout?copy='.$private->id)->assertNotFound();
    expect(\App\Models\Marketplace\MarketCall::count())->toBe(1);
});

function organizerPickupOrder(int $pickup, Maker $maker, int $quantity, bool $test = false): Order
{
    $key = 'pickup:'.$pickup;
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()),
        'provider' => 'stripe', 'group_key' => $key, 'status' => 'paid', 'snapshot' => [], 'expires_at' => now()->addHour()]);
    $order = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => Str::uuid()->toString(),
        'number' => 'PRIVATE-ORDER', 'customer' => ['email' => 'private-buyer@example.test'], 'email_hash' => hash('sha256', 'private-buyer@example.test'),
        'group_key' => $key, 'merchandise_cents' => 5000, 'total_cents' => 5000, 'test_mode' => $test]);
    OrderLine::create(['order_id' => $order->id, 'maker_id' => $maker->id, 'listing_id' => 1, 'provider_line_gid' => Str::uuid()->toString(),
        'title' => 'Private purchase title', 'quantity' => $quantity, 'unit_price_cents' => 500, 'maker_unit_cents' => 400, 'rate_id' => 1]);

    return $order;
}

test('the hosting owner confirms organizer claims from HQ independently of workspace admins', function (): void {
    config(['marketplace.checkout_provider' => 'everbranch']);
    $tenant = \App\Models\Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    \App\Models\Marketplace\Store::create(['tenant_id' => $tenant->id, 'name' => 'Markets and Makers', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->staff->tenants()->attach($tenant->id, ['role' => 'admin', 'membership_active' => true]);
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $owner->tenants()->attach($tenant->id, ['role' => 'tenant_owner', 'membership_active' => true]);
    $event = organizerMarket('Town Summer Market');
    $this->get($this->host.'/join?role=market')->assertOk()->assertSee('Claim a market or propose a date');
    $this->withSession(['marketplace_identity' => $this->organizer->id])->get($this->host.'/organizer')->assertRedirect($this->host.'/organizer/setup');
    $this->post($this->host.'/organizer/setup', ['market_id' => $event->id, 'context' => 'Our official site names me as coordinator.'])->assertRedirect();
    $claim = MarketOrganizer::sole();
    $base = 'https://app.theeverbranch.test/marketplace/operations';
    $path = $base.'/market-organizers/'.$claim->id;
    $this->actingAs($this->staff)->post($path, ['decision' => 'approve'])->assertForbidden();
    expect($claim->fresh()->status)->toBe('requested');
    $view = $this->actingAs($owner)->get($base.'/hq')->assertOk()->assertSee('Organizer claims awaiting owner approval')->assertSee('#organizer-access');
    expect(collect($view->viewData('attention'))->firstWhere(0, 'Organizer claims awaiting owner approval')[1])->toBe(1);
    $this->post($path, ['decision' => 'approve'])->assertRedirect();
    expect($claim->fresh()->reviewed_by)->toBe($owner->id);
    $this->get($this->host.'/organizer')->assertOk()->assertSeeText($event->name);
    $this->post($path, ['decision' => 'revoke'])->assertRedirect();
    $this->get($this->host.'/organizer')->assertRedirect($this->host.'/organizer/setup');
});

test('market access requires a verified request and a separate operator decision for the specified event', function (): void {
    $event = organizerMarket('Upcoming Spring Market');
    $draft = organizerMarket('Unpublished private event', 'draft');
    $setup = $this->host.'/organizer/setup';
    $dashboard = $this->host.'/organizer';
    $this->get($dashboard)->assertRedirect(route('marketplace.public.join', ['role' => 'market']));
    $this->post($setup, ['market_id' => $event->id, 'context' => 'I organize this event.'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->organizer->id]);
    $this->get($setup)->assertOk()->assertSeeText($event->name)->assertDontSeeText($draft->name);
    $this->post($setup, ['market_id' => $draft->id, 'context' => 'A guessed ID'])->assertNotFound();
    $data = ['market_id' => $event->id, 'identity_id' => $this->other->id, 'status' => 'approved', 'context' => 'Check my private festival contract'];
    $this->post($setup, $data)->assertRedirect($setup.'?view=requests#requests');
    $this->post($setup, $data)->assertRedirect($setup.'?view=requests#requests');
    $claim = MarketOrganizer::sole();
    expect($claim->identity_id)->toBe($this->organizer->id)->and($claim->status)->toBe('requested');
    expect(DB::table('marketplace_market_organizers')->value('context'))->not->toContain('private festival contract');
    $this->get($dashboard)->assertRedirect($setup);
    $this->get($this->host.'/markets')->assertDontSee($this->organizer->email)->assertDontSee('private festival contract');
    $review = 'https://app.theeverbranch.test/marketplace/operations/market-organizers/'.$claim->id;
    $this->actingAs(User::factory()->create())->post($review, ['decision' => 'approve'])->assertForbidden();
    $this->actingAs($this->staff)->post($review, ['decision' => 'approve', 'market_id' => $draft->id])->assertUnprocessable();
    $this->post($review, ['decision' => 'approve'])->assertRedirect();
    $this->get($dashboard)->assertOk()->assertSeeText($event->name)->assertDontSeeText($draft->name);
    $this->withSession(['marketplace_identity' => $this->other->id])->get($dashboard)->assertRedirect($setup);
    $this->post($setup, ['requested_name' => 'Unlisted festival', 'context' => 'I run the festival.'])->assertRedirect();
    $unlisted = MarketOrganizer::where('identity_id', $this->other->id)->sole();
    $this->post('https://app.theeverbranch.test/marketplace/operations/market-organizers/'.$unlisted->id, ['decision' => 'approve', 'market_id' => $draft->id])->assertRedirect();
    $this->get($dashboard)->assertOk()->assertSeeText($draft->name)->assertDontSeeText($event->name);
    $this->post($review, ['decision' => 'revoke'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->organizer->id])->get($dashboard)->assertRedirect($setup);
    $this->assertDatabaseHas('marketplace_audits', ['actor_user_id' => $this->staff->id, 'action' => 'market.organizer_revoked']);

    $this->post($setup, ['requested_name' => 'Spring fair alternate name', 'context' => 'Confirm my renewed organizer contract.'])->assertRedirect();
    $again = MarketOrganizer::where('status', 'requested')->sole();
    $this->post('https://app.theeverbranch.test/marketplace/operations/market-organizers/'.$again->id, ['decision' => 'approve', 'market_id' => $event->id])->assertRedirect();
    expect($claim->fresh()->status)->toBe('approved')->and($again->fresh()->status)->toBe('matched');
    $this->get($dashboard)->assertOk()->assertSeeText($event->name);
});

test('unlisted claims can be matched to the nearest date beyond the 100 newest rows and never to a past date', function (): void {
    $soon = organizerMarket('Morning craft market', 'draft');
    $past = organizerMarket('Earlier market');
    $past->update(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
    $later = [];
    for ($i = 0; $i < 101; $i++) {
        $later[] = ['name' => 'Later '.$i, 'slug' => 'later-'.$i, 'status' => 'published', 'address' => '13 Test Lane',
            'starts_at' => now()->addDays(9 + $i), 'ends_at' => now()->addDays(9 + $i)->addHours(4), 'created_by' => 1];
    }
    Market::insert($later);
    $this->withSession(['marketplace_identity' => $this->organizer->id])->post($this->host.'/organizer/setup',
        ['requested_name' => 'Morning fair', 'context' => 'The town site lists my name.'])->assertRedirect();
    $base = 'https://app.theeverbranch.test/marketplace/operations';
    $path = $base.'/market-organizers/'.MarketOrganizer::sole()->id;
    $view = $this->actingAs($this->staff)->get($base.'?tab=markets')->assertOk()->assertSeeText('Morning craft market');
    $choices = $view->viewData('claimDates')->pluck('id');
    expect($choices)->toHaveCount(102)->and($choices->first())->toBe($soon->id)->and($choices)->not->toContain($past->id);
    $this->post($path, ['decision' => 'approve'])->assertUnprocessable();
    $this->post($path, ['decision' => 'approve', 'market_id' => $past->id])->assertConflict();
    $this->post($path, ['decision' => 'approve', 'market_id' => $soon->id])->assertRedirect();
    expect(MarketOrganizer::sole()->market_id)->toBe($soon->id);
});

test('organizer setup separates search, private evidence and the saved request', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $event = organizerMarket('Paper & Print Fair');
    $event->update(['address' => '42 Paper Lane, Easley, SC']);
    $other = organizerMarket('River Art Weekend');
    $other->update(['address' => '11 River Trail, Greenville, SC']);
    organizerMarket('Private draft event', 'draft');
    $setup = $this->host.'/organizer/setup';
    $selected = $setup.'?claim_market='.$event->id;
    $requests = $setup.'?view=requests';
    $phase = getenv('BASKET_ORGANIZER_SETUP_FIXTURES');
    $capture = function ($page, string $name) use ($phase): void {
        if ($phase) {
            $directory = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/organizer-setup-'.$name.'.html', $page->getContent());
        }
    };
    if ($phase) {
        $this->withVite();
    }
    $this->withSession(['marketplace_identity' => $this->organizer->id]);
    $capture($this->get($setup)->assertOk()->assertSeeText('Find your market')->assertSeeText('New market')->assertDontSee('name="context"', false), 'search');
    $match = $this->get($setup.'?view=claim&q=Easley')->assertOk()
        ->assertSeeText('Paper & Print Fair')->assertDontSeeText('River Art Weekend')->assertDontSeeText('Private draft event');
    $capture($match, 'matches');
    $this->get($setup.'?view=claim&q=Paper+Easley')->assertOk()->assertSeeText('Paper & Print Fair')->assertDontSeeText('River Art Weekend');
    $this->get($setup.'?view=claim&q=Not+a+result')->assertOk()->assertSeeText('No markets found')->assertSeeText('My market isn’t listed');
    $unlisted = $this->get($setup.'?view=unlisted&q=Easley')->assertOk()->assertSee('name="requested_name"', false)
        ->assertSeeText('Start a new market')->assertSee($setup.'?action=propose');
    $capture($unlisted, 'unlisted');
    $form = $this->get($selected.'&q=Easley')->assertOk()->assertSeeText('Paper & Print Fair')->assertSeeText('42 Paper Lane')->assertSeeText('Change market')
        ->assertSee('name="market_id" value="'.$event->id.'"', false)->assertDontSee('name="requested_name"', false);
    $capture($form, 'selected');
    $this->from($selected)->post($setup, ['market_id' => $event->id, 'context' => ''])->assertRedirect($selected)->assertSessionHasErrors('context');
    $this->get($selected)->assertOk()->assertSeeText('The context field is required.')->assertSee('name="market_id" value="'.$event->id.'"', false);
    $this->post($setup, ['market_id' => $event->id, 'context' => 'I coordinate this fictional fair.'])->assertRedirect($requests.'#requests');
    $this->post($setup, ['market_id' => $event->id, 'context' => 'A duplicate attempt.'])->assertRedirect($requests.'#requests');
    $claim = MarketOrganizer::sole();
    expect($claim->status)->toBe('requested');
    $receipt = $this->get($requests)->assertOk()->assertSeeTextInOrder(['Your requests', 'Paper & Print Fair', 'Awaiting review'])
        ->assertDontSee('name="context"', false)->assertDontSeeText('Open market dashboard')->assertSeeText('Once we approve your organizer access');
    $capture($receipt, 'receipt');
    $this->get($setup)->assertOk()->assertSeeText('Awaiting review')->assertDontSee('name="context"', false);
    $this->withSession(['marketplace_identity' => $this->other->id])->get($requests)->assertOk()->assertDontSeeText('Paper & Print Fair');
    $this->withSession(['marketplace_identity' => $this->organizer->id]);
    $this->actingAs($this->staff)->post('https://app.theeverbranch.test/marketplace/operations/market-organizers/'.$claim->id, ['decision' => 'approve'])->assertRedirect();
    $approved = $this->get($requests)->assertOk()->assertSeeText('Approved')->assertSeeText('Open market dashboard')
        ->assertDontSeeText('Once we approve your organizer access');
    $capture($approved, 'approved');
    $this->get($this->host.'/organizer?date='.$event->id)->assertOk()->assertSeeText('Paper & Print Fair');
});

test('claiming a public occurrence carries its date through email verification without granting access', function (): void {
    Mail::fake();
    $event = organizerMarket('Neighborhood Market');
    organizerMarket('Another date')->update(['name' => $event->name]);
    $setup = $this->host.'/organizer/setup?claim_market='.$event->id;
    $join = $this->host.'/join?role=market&claim_market='.$event->id;
    $this->get($this->host.'/markets/'.$event->slug)->assertOk()->assertSee('Claim this market')->assertSee($setup);
    $this->get($setup)->assertRedirect($join);
    $this->get($join)->assertOk()->assertSee('name="claim_market" value="'.$event->id.'"', false);
    $this->post(route('marketplace.public.account.link'), ['email' => 'claim@example.test', 'role' => 'market', 'claim_market' => $event->id])->assertRedirect();
    $mail = Mail::sent(\App\Mail\MarketplaceSignInMail::class)->sole();
    parse_str(parse_url($mail->signInUrl, PHP_URL_QUERY), $intent);
    expect($intent)->toMatchArray(['role' => 'market', 'claim_market' => (string) $event->id]);
    $this->app['session']->flush();
    $this->get($mail->signInUrl)->assertOk()->assertSee('name="claim_market" value="'.$event->id.'"', false);
    $this->post(strtok($mail->signInUrl, '?'), $intent)->assertRedirect($setup);
    $html = $this->get($setup)->assertOk()->getContent();
    $document = new DOMDocument;
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $selected = (new DOMXPath($document))->query('//input[@type="hidden"][@name="market_id"]');
    expect($selected->length)->toBe(1)
        ->and($selected->item(0)->getAttribute('value'))->toBe((string) $event->id);
    $this->assertDatabaseCount('marketplace_market_organizers', 0);
    $event->update(['status' => 'cancelled']);
    $this->get($setup)->assertOk()->assertSeeText('This date is no longer available to claim.');
    $this->post($this->host.'/organizer/setup', ['market_id' => $event->id, 'context' => 'I organize this date.'])->assertNotFound();
});

test('organizers manage only their own roster and see only their event’s live pickup counts', function (): void {
    $event = organizerMarket('My event', 'published', 51);
    $otherEvent = organizerMarket('Another organizer event', 'published', 52);
    organizerGrant($this->organizer, $event, $this->staff);
    organizerGrant($this->other, $otherEvent, $this->staff);
    $maker = Maker::create(['name' => 'Linwood Studio', 'slug' => 'linwood', 'city' => 'Easley', 'story' => 'Fibres', 'status' => 'approved']);
    $pending = Maker::create(['name' => 'Pending studio', 'slug' => 'pending', 'city' => 'Easley', 'story' => 'Fibres', 'status' => 'pending']);
    $otherEvent->makers()->attach($maker->id, ['status' => 'applied']);
    $dashboard = $this->host.'/organizer';
    $path = fn ($market) => $dashboard.'/markets/'.$market->id.'/makers';
    $this->withSession(['marketplace_identity' => $this->organizer->id]);
    $this->post($path($otherEvent), ['maker_id' => $maker->id, 'action' => 'approve'])->assertNotFound();
    $this->post($path($event), ['maker_id' => $pending->id, 'action' => 'invite'])->assertNotFound();
    $this->get($dashboard.'?search=Linwood')->assertOk()->assertSeeText('Linwood Studio')->assertDontSee($otherEvent->name);
    $this->post($path($event), ['maker_id' => $maker->id, 'action' => 'invite'])->assertRedirect();
    $this->post($path($event), ['maker_id' => $maker->id, 'action' => 'approve'])->assertConflict();
    $event->makers()->updateExistingPivot($maker->id, ['status' => 'applied', 'notes' => 'Private staff-only note']);
    $this->get($dashboard)->assertOk()->assertSeeText('Maker requests (1)')->assertDontSee('Private staff-only note');
    $this->post($path($event), ['maker_id' => $maker->id, 'action' => 'approve', 'booth' => 'B4'])->assertRedirect();
    $this->post($path($event), ['maker_id' => $maker->id, 'action' => 'booth', 'booth' => 'B7', 'notes' => 'attempt to overwrite'])->assertRedirect();
    $this->assertDatabaseHas('marketplace_market_makers', ['market_id' => $event->id, 'status' => 'approved', 'booth' => 'B7', 'notes' => 'Private staff-only note']);
    $sale = organizerPickupOrder(51, $maker, 4);
    $sale->lines()->update(['refunded_quantity' => 1, 'fulfillment_status' => 'ready']);
    organizerPickupOrder(51, $maker, 22, true);
    $otherSale = organizerPickupOrder(52, $maker, 33);
    $this->get($dashboard)->assertOk()->assertSeeText('Approved roster (1)')->assertSeeText('Booth B7')
        ->assertDontSee('Private purchase title')->assertDontSee('private-buyer@example.test')->assertDontSee('PRIVATE-ORDER')
        ->assertViewHas('pickups', fn ($rows) => $rows->count() === 1 && (int) $rows['pickup:51']->ready === 3 && (int) $rows['pickup:51']->waiting === 0);
    $this->post($path($event), ['maker_id' => $maker->id, 'action' => 'decline'])->assertRedirect();
    expect($sale->fresh()->review_required)->toBeTrue()->and($otherSale->fresh()->review_required)->toBeFalse();
    $this->get($dashboard)->assertViewHas('pickups', fn ($rows) => (int) $rows['pickup:51']->held === 3);
    $otherEvent->update(['pickup_location_id' => 51]);
    $this->get($dashboard)->assertOk()->assertSeeText('shared location')->assertViewHas('pickups', fn ($rows) => $rows->isEmpty());
    $this->organizer->update(['active' => false]);
    $this->post($path($event), ['maker_id' => $maker->id, 'action' => 'invite'])->assertForbidden();
});

test('approved hosts edit a market pin once and HQ reviews moves affecting vendors', function () {
    config(['marketplace.google_maps.key' => 'qa-browser-key', 'marketplace.google_maps.map_id' => 'qa-id']);
    $market = organizerMarket('Summer Pin Market');
    $market->update(['timezone' => 'America/New_York']);
    $market->refresh();
    organizerGrant($this->organizer, $market, $this->staff);
    $url = $this->host.'/organizer/date-requests';
    $fields = ['market_id' => $market->id, 'request_id' => (string) Str::uuid(), 'name' => $market->name,
        'revision' => \App\Services\Marketplace\MarketLocation::version($market), 'address' => '33 East Street', 'timezone' => $market->timezone,
        'starts_at' => $market->starts_at->copy()->tz($market->timezone)->format('Y-m-d\TH:i'),
        'ends_at' => $market->ends_at->copy()->tz($market->timezone)->format('Y-m-d\TH:i'), 'latitude' => '34.95123', 'longitude' => '-82.4321'];
    $this->withSession(['marketplace_identity' => $this->other->id])->post($url, $fields)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->organizer->id])->get($this->host.'/organizer/setup?change_market='.$market->id)
        ->assertOk()->assertSee('qa-browser-key')->assertSee('data-location-editor')->assertDontSee('data-optional-pin')->assertSee($fields['revision']);
    $this->post($url, [...$fields, 'latitude' => ''])->assertSessionHasErrors('latitude');
    $this->post($url, [...$fields, 'longitude' => '200'])->assertSessionHasErrors('longitude');
    $this->post($url, $fields)->assertRedirect($this->host.'/organizer');
    $this->post($url, $fields)->assertRedirect($this->host.'/organizer');
    $this->post($url, [...$fields, 'request_id' => (string) Str::uuid()])->assertSessionHasErrors('revision');
    $market->refresh();
    expect($market->address)->toBe('33 East Street')->and($market->source->external())->toBeFalse()
        ->and((float) $market->source->latitude)->toBe(34.95123);
    $this->get($this->host.'/markets?south=34&north=35&west=-83&east=-82')->assertOk()->assertSee($market->name)->assertSee('34.95123');
    $maker = Maker::create(['name' => 'Potter', 'slug' => 'qa-booth', 'city' => 'Easley', 'story' => 'Pots', 'status' => 'approved']);
    $market->makers()->attach($maker->id, ['status' => 'approved']);
    \App\Models\Marketplace\Membership::create(['maker_id' => $maker->id, 'identity_id' => $this->other->id, 'active' => true, 'role' => 'owner']);
    $entrance = [...$fields, 'request_id' => (string) Str::uuid(), 'latitude' => '34.9515',
        'revision' => \App\Services\Marketplace\MarketLocation::version($market)];
    $this->post($url, $entrance)->assertRedirect($this->host.'/organizer');
    $market->refresh();
    expect((float) $market->source->latitude)->toBe(34.9515);
    $move = [...$fields, 'request_id' => (string) Str::uuid(), 'address' => '84 Paper Lane', 'latitude' => '35.1',
        'revision' => \App\Services\Marketplace\MarketLocation::version($market)];
    $this->post($url, $move)->assertRedirect();
    expect($market->fresh()->address)->toBe('33 East Street');
    $this->assertDatabaseMissing('marketplace_customer_notifications', ['kind' => 'market_change']);
    $queued = \App\Models\Marketplace\Operation::where('kind', 'market_date_request')->where('status', 'requested')->sole();
    $this->actingAs($this->staff)->get('https://app.theeverbranch.test/marketplace/operations/date-requests/'.$queued->id)
        ->assertOk()->assertSee('33 East Street')->assertSee('84 Paper Lane')->assertSee('35.1');
    $this->post('https://app.theeverbranch.test/marketplace/operations/markets',
        [...$move, 'kind' => 'market', 'status' => 'published', 'proposal_id' => $queued->id])->assertRedirect();
    expect($market->fresh()->address)->toBe('84 Paper Lane')->and((float) $market->fresh()->source->latitude)->toBe(35.1);
    $this->assertDatabaseHas('marketplace_customer_notifications', ['kind' => 'market_change', 'identity_id' => $this->other->id, 'subject_id' => $market->id]);
    $this->post($url, [...$move, 'request_id' => (string) Str::uuid(), 'latitude' => '33.42',
        'revision' => \App\Services\Marketplace\MarketLocation::version($market->fresh())])->assertRedirect();
    expect((float) $market->fresh()->source->latitude)->toBe(35.1);
    $this->assertDatabaseHas('marketplace_operations', ['kind' => 'market_date_request', 'status' => 'requested']);
});
