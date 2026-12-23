<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\VendorDesk;
use App\Services\Marketplace\VendorNotices;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    $this->withoutVite();
    $staff = User::factory()->create();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test']);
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
    $this->organizer = Identity::create(['email' => 'fair@example.test', 'active' => true]);
    $this->member = Identity::create(['email' => 'shop@example.test', 'active' => true]);
    $this->market = Market::create(['name' => 'Paper fair', 'slug' => 'paper-fair', 'status' => 'published', 'address' => '12 Test Lane',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => $staff->id, 'timezone' => 'America/New_York']);
    MarketOrganizer::create(['market_id' => $this->market->id, 'identity_id' => $this->organizer->id,
        'requested_name' => $this->market->name, 'status' => 'approved', 'reviewed_by' => $staff->id]);
    $this->shop = Maker::create(['name' => 'Linwood Studio', 'slug' => 'linwood', 'city' => 'Easley', 'story' => 'Fibres', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->member->id, 'role' => 'owner', 'active' => true]);
    $this->org = ['marketplace_identity' => $this->organizer->id];
    $this->owner = ['marketplace_identity' => $this->member->id];
    $this->host = 'https://marketsandmakers.test';
    $this->url = $this->host.'/organizer/markets/'.$this->market->id.'/vendors';
    $this->guest = ['name' => 'River Soap', 'contact_name' => 'Avery', 'contact_email' => 'river@example.test', 'revision' => 0, 'fee' => '75.15', 'booth' => 'A1'];
    $this->policy = ['revision' => 0, 'confirmation' => 'payment', 'hold_hours' => 72, 'overdue' => 'manual'];
    $this->accept = ['action' => 'accept', 'agreement' => '1', 'revision' => 1];
    $this->participant = $this->host.'/organizer/markets/'.$this->market->id.'/makers';
    config(['marketplace_alerts.email_enabled' => false, 'marketplace.booth_invoices' => false]);
    Http::preventStrayRequests();
    Queue::fake();
});

it('keeps organizer maps private, revisioned and consistent with the public and outside rosters', function () {
    $url = dirname($this->url).'/layout';
    $cells = [
        ['label' => 'A1', 'x' => 0, 'y' => 1, 'kind' => 'booth'],
        ['label' => 'Oak 2', 'x' => 2, 'y' => 1, 'kind' => 'booth'],
        ['label' => 'Entrance', 'x' => 1, 'y' => 0, 'kind' => 'landmark'],
    ];
    $save = ['revision' => 0, 'cells' => $cells];
    $this->get($url)->assertForbidden();
    $this->withSession($this->owner)->get($url)->assertNotFound();
    $this->postJson($url, $save)->assertNotFound();
    $this->withSession($this->org)->post($this->url, $this->guest)->assertSessionHasNoErrors();
    $this->postJson($url, ['revision' => 0, 'cells' => [$cells[1]]])->assertConflict();
    foreach ([['label' => 'a1'], ['x' => 0], ['y' => -1], ['kind' => 'car']] as $change) {
        $this->postJson($url, ['revision' => 0, 'cells' => [$cells[0], [...$cells[1], ...$change]]])->assertUnprocessable();
    }
    $this->postJson($url, $save)->assertOk();
    $this->postJson($url, $save)->assertConflict();
    expect(Operation::where('kind', 'market_booth_layout')->sole()->getRawOriginal('payload'))->not->toContain('Entrance');
    $this->get($url)->assertOk()->assertViewHas('cells', $cells)->assertSee('River Soap')->assertDontSee('river@example.test')
        ->assertDontSee(VendorAccount::sole()->invite_token)->assertSee('Unconfirmed');
    $this->post(dirname($this->url).'/applications/settings', ['mode' => 'listing', 'revision' => 1])->assertSessionHasNoErrors();
    expect(MarketCall::sole()->booths())->toBe(['A1', 'Oak 2']);
    $this->post($this->participant, ['action' => 'invite', 'maker_id' => $this->shop->id, 'booth' => 'Entrance'])->assertConflict();
    $this->market->makers()->attach($this->shop->id, ['status' => 'approved']);
    $assignment = ['key' => 'm'.$this->shop->id, 'revision' => 2, 'booth' => 'Oak 2'];
    $this->post($url.'/assign', [...$assignment, 'booth' => 'A1'])->assertConflict();
    $this->post($url.'/assign', $assignment)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url.'/assign', $assignment)->assertConflict();
    expect($this->market->makers()->first()->pivot->booth)->toBe('Oak 2');
    $this->postJson($url, ['revision' => 2, 'cells' => [$cells[0]]])->assertConflict();
    $this->get($this->host.'/organizer?date='.$this->market->id)->assertOk()->assertSee($url)->assertSee('0 of 1 here');
    $row = $this->get($url)->viewData('roster')[$assignment['key']];
    $check = ['key' => $assignment['key'], 'version' => $row['version'], 'admission' => $row['admission'], 'present' => 1];
    $this->post($url.'/check-in', $check)->assertRedirect();
    $this->get($url)->assertSee('1 of 1 here');
    $this->post($this->participant, ['maker_id' => $this->shop->id, 'action' => 'decline'])->assertRedirect();
    $this->market->makers()->updateExistingPivot($this->shop->id, ['status' => 'approved']);
    $this->get($url)->assertSee('0 of 1 here');
    $this->post($url.'/check-in', $check)->assertConflict();
});

it('allows a date organizer to place and check in confirmed guests without publishing them or moving money', function () {
    $url = dirname($this->url).'/layout';
    $this->withSession($this->org)->post($this->url, [...$this->guest, 'fee' => '0'])->assertSessionHasNoErrors();
    $guest = VendorAccount::sole();
    $check = ['key' => 'v'.$guest->id, 'version' => 0, 'present' => 1];
    $admission = fn () => $this->get($url)->assertOk()->viewData('roster')[$check['key']]['admission'];
    $this->post($url.'/check-in', [...$check, 'admission' => $admission()])->assertConflict();
    $this->post($guest->privateUrl(), $this->accept)->assertSessionHasNoErrors()->assertRedirect();
    $this->post($url.'/assign', ['key' => $check['key'], 'revision' => 0, 'vendor_revision' => $guest->refresh()->revision,
        'previous' => 'A1', 'booth' => 'B3'])->assertRedirect()->assertSessionHasNoErrors();
    expect($guest->refresh()->booth)->toBe('B3')->and($guest->paid_cents)->toBe(0);
    $check['admission'] = $admission();
    $this->post($url.'/check-in', $check)->assertSessionHasNoErrors()->assertRedirect();
    $this->post($url.'/check-in', $check)->assertConflict();
    $this->get($url)->assertSee('1 of 1 here')->assertSee('Undo check-in');
    $this->get($this->host.'/markets/'.$this->market->slug)->assertDontSee($guest->name);
    $undo = [...$check, 'version' => 1, 'present' => 0];
    $this->withSession($this->owner)->post($url.'/check-in', $undo)->assertNotFound();
    $this->withSession($this->org)->post($url.'/check-in', $undo)->assertRedirect();
    $this->get($url)->assertSee('0 of 1 here');
    $this->market->update(['ends_at' => now()->subMinute()]);
    $this->post($url.'/check-in', [...$check, 'version' => 2])->assertConflict();
});

it('keeps a canceled layout and check-in history read-only across the dashboard, map and outside vendor desk', function () {
    config(['marketplace.basket_design_preview' => true]);
    $url = dirname($this->url).'/layout';
    $this->withSession($this->org)->post($this->url, [...$this->guest, 'fee' => '0'])->assertSessionHasNoErrors();
    $guest = VendorAccount::sole();
    $this->post($guest->privateUrl(), $this->accept)->assertSessionHasNoErrors();
    $key = 'v'.$guest->id;
    $row = $this->get($url)->assertOk()->assertSeeText('Change booth')->viewData('roster')[$key];
    $check = ['key' => $key, 'version' => $row['version'], 'admission' => $row['admission'], 'present' => 1];
    $assign = ['key' => $key, 'revision' => 0, 'vendor_revision' => $guest->refresh()->revision, 'previous' => 'A1', 'booth' => 'B3'];
    $cells = [['x' => 1, 'y' => 1, 'kind' => 'booth', 'label' => 'A1']];
    $notice = 'market:'.$this->market->id;
    DB::transaction(fn () => app(MarketNotices::class)->save($notice, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));

    $this->get($this->host.'/organizer')->assertOk()->assertSeeText('Canceled')->assertSeeText('Market records')
        ->assertDontSee('data-panel="Invite"', false)->assertDontSeeText('Set up applications')->assertSeeText('Customize page');
    $this->get($url)->assertOk()->assertSeeText('Date canceled')->assertSeeText('River Soap')->assertSeeText('Booth A1')
        ->assertDontSeeText('Change booth')->assertDontSeeText('Edit layout')->assertDontSee('name="present"', false);
    $this->get($this->url)->assertOk()->assertSeeText('Payment ledger')->assertDontSeeText('Add a vendor')
        ->assertDontSeeText('Send private booth details')->assertDontSee('name="booth"', false);
    $this->postJson($url, ['revision' => 0, 'cells' => $cells])->assertUnprocessable()->assertJsonValidationErrors('market');
    $this->postJson($url.'/check-in', $check)->assertUnprocessable()->assertJsonValidationErrors('market');
    $this->postJson($url.'/assign', $assign)->assertUnprocessable()->assertJsonValidationErrors('market');
    $this->postJson($this->url.'/'.$guest->id, ['action' => 'save', 'revision' => $guest->revision, 'booth' => 'B3'])
        ->assertUnprocessable()->assertJsonValidationErrors('market');
    expect($guest->refresh()->booth)->toBe('A1')->and(MarketCall::count())->toBe(0);
    $this->get($url)->assertSeeText('0 of 1 here');
    DB::transaction(fn () => app(MarketNotices::class)->save($notice, $this->market->id, [], true));
    $this->post($url.'/check-in', $check)->assertSessionHasNoErrors()->assertRedirect();
    $this->get($url)->assertOk()->assertSeeText('1 of 1 here')->assertSeeText('Undo check-in');
    Http::assertNothingSent();
});

it('keeps guest offers off the public roster and isolates each date and invitation', function () {
    $this->get($this->url)->assertForbidden();
    $this->withSession($this->owner)->get($this->url)->assertNotFound();
    $this->withSession($this->owner)->post($this->url, $this->guest)->assertNotFound();
    $this->withSession($this->org)->get($this->url)->assertOk()->assertSee('Create private offer');
    $this->post($this->url, $this->guest)->assertSessionHasNoErrors()->assertRedirect();
    $vendor = VendorAccount::sole();
    expect($vendor->billingEmail())->toBe('river@example.test')
        ->and($vendor->getRawOriginal('contact_email'))->not->toContain('river')
        ->and($vendor->getRawOriginal('invite_token'))->not->toContain($vendor->invite_token)
        ->and($vendor->getRawOriginal('ledger'))->not->toContain('7515')
        ->and($vendor->balanceCents())->toBe(7515)
        ->and($vendor->hold_until)->toBeNull()
        ->and(Maker::count())->toBe(1)
        ->and(MarketCall::count())->toBe(0);
    $this->get($this->url)->assertOk()->assertSee('River Soap')->assertSee('75.15');
    $this->post($this->url, $this->guest)->assertSessionHasErrors('contact_email');
    $this->post($this->participant, ['action' => 'invite', 'maker_id' => $this->shop->id, 'booth' => 'a1'])->assertConflict();
    $this->get($this->host.'/organizer/markets/'.$this->market->id.'/applications')->assertOk()->assertSee('River Soap');
    $this->get($this->host.'/markets/'.$this->market->slug)->assertOk()->assertDontSee('River Soap')->assertDontSee('river@example.test');
    $this->flushSession();
    $this->get($this->host.'/vendor-offer/'.$vendor->id)->assertNotFound();
    $this->post($vendor->privateUrl().'oops', $this->accept)->assertNotFound();
    $this->get($vendor->privateUrl())->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('River Soap')->assertDontSee('river@example.test');
    $this->post($vendor->privateUrl(), $this->accept)->assertRedirect();
    expect($vendor->refresh()->hold_until->equalTo($vendor->accepted_at->copy()->addHours(72)))->toBeTrue()
        ->and($vendor->status)->toBe('invited')->and($this->market->makers()->count())->toBe(0);
    $this->post($vendor->privateUrl(), $this->accept)->assertConflict();
    $link = $vendor->privateUrl();
    $this->withSession($this->org)->post($this->url.'/'.$vendor->id, ['revision' => 2, 'action' => 'rotate'])->assertRedirect();
    $this->get($link)->assertNotFound();
    $this->get($vendor->refresh()->privateUrl())->assertOk();
});

it('keeps a linked maker on hold until fully paid and prevents duplicate ledger or roster changes', function () {
    $this->withSession($this->org)->post($this->participant, ['action' => 'invite', 'maker_id' => $this->shop->id, 'booth' => 'A1'])->assertRedirect();
    $this->get($this->url)->assertOk()->assertSee('Linwood Studio');
    $this->post($this->url, ['maker_id' => $this->shop->id, 'revision' => 0, 'fee' => '75.15'])->assertRedirect()->assertSessionHasNoErrors();
    $vendor = VendorAccount::sole();
    $update = $this->url.'/'.$vendor->id;
    expect($vendor->billingEmail())->toBe('shop@example.test')->and($vendor->booth)->toBe('A1');
    $this->get($vendor->privateUrl())->assertNotFound();
    $this->withSession($this->owner)->get($vendor->privateUrl())->assertOk();
    $this->post($this->host.'/maker/'.$this->shop->id.'/markets', ['market_id' => $this->market->id, 'action' => 'accept'])->assertConflict();
    $this->post($vendor->privateUrl(), $this->accept)->assertRedirect();
    $this->post($update, ['action' => 'payment', 'amount' => '50', 'method' => 'cash', 'revision' => 2])->assertNotFound();
    $this->withSession($this->org)->post($update, ['action' => 'payment', 'amount' => '50', 'method' => 'cash', 'revision' => 2])->assertRedirect();
    $this->post($update, ['action' => 'payment', 'amount' => '50', 'method' => 'cash', 'revision' => 2])->assertConflict();
    $this->post($update, ['action' => 'payment', 'amount' => '25.16', 'method' => 'cash', 'revision' => 3])->assertSessionHasErrors('amount');
    $this->post($update, ['action' => 'save', 'fee' => '0', 'revision' => 3])->assertSessionHasErrors('fee');
    expect($vendor->refresh()->balanceCents())->toBe(2515)->and($vendor->paymentStatus())->toBe('Part paid')
        ->and($this->market->makers()->first()->pivot->status)->toBe('invited');
    $this->post($update, ['action' => 'release', 'revision' => 3])->assertConflict();
    $desk = app(VendorDesk::class);
    $desk->recordSquarePayment($vendor, 'payment-demo', 2515);
    $desk->recordSquarePayment($vendor, 'payment-demo', 2515);
    expect($vendor->status)->toBe('confirmed')->and($vendor->paid_cents)->toBe(7515)
        ->and($this->market->makers()->first()->pivot->status)->toBe('approved')->and($vendor->ledger)->toHaveCount(3);
    $this->post($update, ['action' => 'refund', 'amount' => '50.01', 'method' => 'cash', 'revision' => 4])->assertSessionHasErrors('amount');
    $this->post($update, ['action' => 'refund', 'amount' => '10', 'method' => 'cash', 'revision' => 4])->assertRedirect();
    $desk->recordSquarePayment($vendor, 'refund-demo', 300, true);
    $desk->recordSquarePayment($vendor, 'refund-demo', 300, true);
    expect($vendor->status)->toBe('confirmed')->and($vendor->balanceCents())->toBe(1300);
    $this->post($this->participant, ['action' => 'booth', 'maker_id' => $this->shop->id, 'booth' => 'B2'])->assertRedirect();
    expect($vendor->refresh()->booth)->toBe('B2');
});

it('holds outside capacity and releases or waitlists only where authorized', function (string $policy, string $expected) {
    $this->withSession($this->org)->post($this->url.'/settings', [...$this->policy, 'overdue' => $policy, 'hold_hours' => 4])->assertSessionHasNoErrors();
    $this->post($this->url, [...$this->guest, 'revision' => 1])->assertSessionHasNoErrors();
    MarketCall::create(['owner_id' => $this->organizer->id, 'market_id' => $this->market->id, 'revision' => 1, 'mode' => 'external', 'capacity' => 1, 'details' => []]);
    $vendor = VendorAccount::sole();
    $this->post($this->participant, ['action' => 'invite', 'maker_id' => $this->shop->id])->assertConflict();
    $this->post($vendor->privateUrl(), $this->accept)->assertRedirect();
    $this->travel(5)->hours();
    $this->artisan('marketplace:vendor-reminders')->assertSuccessful();
    $this->artisan('marketplace:vendor-reminders')->assertSuccessful();
    expect($vendor->refresh()->status)->toBe($expected)
        ->and(app(MarketApplications::class)->reserved($this->market->id))->toBe($expected === 'invited' ? 1 : 0);
    Queue::assertNothingPushed();
})->with([['manual', 'invited'], ['release', 'expired'], ['waitlist', 'waitlisted']]);

it('selects outstanding items and schedules inbox reminders once without sending on closed forms', function () {
    $this->withSession($this->org)->post($this->url.'/settings', [...$this->policy, 'forms' => ['license'], 'links' => ['license' => 'https://forms.example.test/permit'],
        'channels' => ['inbox'], 'schedule' => ['due']])->assertSessionHasNoErrors();
    $this->post($this->participant, ['action' => 'invite', 'maker_id' => $this->shop->id])->assertRedirect();
    $this->post($this->url, ['maker_id' => $this->shop->id, 'revision' => 1, 'due_on' => now()->addDay()->format('Y-m-d')])->assertSessionHasNoErrors();
    $vendor = VendorAccount::sole();
    $update = $this->url.'/'.$vendor->id;
    $this->withSession($this->owner)->get($vendor->privateUrl())->assertSee('https://forms.example.test/permit');
    $this->withSession($this->org)->post($update, ['revision' => 1, 'action' => 'remind', 'items' => ['license']])->assertSessionHasErrors('channels');
    $this->post($update, ['revision' => 1, 'action' => 'remind', 'items' => ['permit'], 'channels' => ['inbox']])->assertSessionHasErrors('items');
    $this->post($update, ['revision' => 1, 'action' => 'remind', 'items' => ['license'], 'channels' => ['inbox']])->assertSessionHasNoErrors();
    $this->travelTo($vendor->due_on->copy()->addHours(15));
    $this->artisan('marketplace:vendor-reminders')->assertSuccessful();
    $this->artisan('marketplace:vendor-reminders')->assertSuccessful();
    $rows = DB::table('marketplace_customer_notifications')->where('kind', 'vendor_reminder')->get();
    expect($rows)->toHaveCount(2)->and($rows->first()->message)->toContain('Business license')->and($rows->first()->identity_id)->toBe($this->member->id);
    $this->post($update, ['revision' => 3, 'action' => 'save', 'forms' => ['license' => 'received'], 'fee' => '0'])->assertSessionHasNoErrors();
    expect($vendor->refresh()->outstanding())->toBe([])->and($vendor->paymentStatus())->toBe('Waived');
    Queue::assertNothingPushed();
});

it('rechecks queued notice authorization and uses only the enabled event transport once', function () {
    $input = [...$this->guest, 'channels' => ['email']];
    $this->withSession($this->org)->post($this->url, $input)->assertSessionHasErrors('channels');
    expect(VendorAccount::count())->toBe(0);
    config(['marketplace_alerts.email_enabled' => true, 'services.sendgrid.api_key' => 'fake']);
    Http::fake(['https://api.sendgrid.com/*' => Http::response('', 202)]);
    $this->post($this->url, $input)->assertSessionHasNoErrors();
    $mail = Operation::where('kind', VendorNotices::MAIL)->sole();
    $job = new \App\Jobs\DeliverVendorNotice($mail->id);
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);
    Http::assertSentCount(1);
    expect($mail->refresh()->status)->toBe('submitted');
    $this->travel(2)->hours();
    $vendor = VendorAccount::sole();
    $this->post($this->url.'/'.$vendor->id, ['revision' => 2, 'action' => 'remind', 'items' => ['balance'], 'channels' => ['email']])->assertSessionHasNoErrors();
    MarketOrganizer::query()->update(['status' => 'revoked']);
    $next = Operation::where('kind', VendorNotices::MAIL)->where('status', 'queued')->sole();
    app()->call([new \App\Jobs\DeliverVendorNotice($next->id), 'handle']);
    expect($next->refresh()->status)->toBe('cancelled');
    Http::assertSentCount(1);
});

it('suppresses queued booth email and new invitations for a canceled date', function () {
    config(['marketplace_alerts.email_enabled' => true, 'services.sendgrid.api_key' => 'fixture']);
    Http::fake(['https://api.sendgrid.com/*' => Http::response('', 202)]);
    $this->withSession($this->org)->post($this->url, [...$this->guest, 'channels' => ['email']])->assertSessionHasNoErrors();
    $notice = Operation::where('kind', VendorNotices::MAIL)->where('status', 'queued')->sole();
    $vendor = VendorAccount::sole();
    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));

    app()->call([new \App\Jobs\DeliverVendorNotice($notice->id), 'handle']);
    expect($notice->fresh()->status)->toBe('cancelled');
    $this->postJson($this->url.'/'.$vendor->id, [
        'revision' => $vendor->revision, 'action' => 'offer', 'channels' => ['email'],
    ])->assertUnprocessable()->assertJsonValidationErrors('channels');
    $this->postJson($this->url, [...$this->guest, 'contact_email' => 'new@example.test'])->assertConflict();
    expect(VendorAccount::count())->toBe(1);
    Http::assertNothingSent();
});

it('records an already paid booth after cancellation without confirming the maker', function () {
    $this->withSession($this->org)->post($this->participant, [
        'action' => 'invite', 'maker_id' => $this->shop->id, 'booth' => 'A1',
    ])->assertRedirect();
    $this->post($this->url, ['maker_id' => $this->shop->id, 'revision' => 0, 'fee' => '75.15'])->assertSessionHasNoErrors();
    $vendor = VendorAccount::sole();
    $this->withSession($this->owner)->post($vendor->privateUrl(), $this->accept)->assertRedirect();
    expect($vendor->refresh()->accepted_at)->not->toBeNull();

    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));
    app(VendorDesk::class)->recordSquarePayment($vendor, 'cancelled-market-payment-fixture', 7515);
    expect($vendor->refresh()->paid_cents)->toBe(7515)
        ->and($vendor->status)->toBe('invited')
        ->and($this->market->makers()->sole()->pivot->status)->toBe('invited');
    $this->withSession($this->org)->get($this->url)->assertOk()->assertSeeText('Payment ledger')
        ->assertSeeText('Record refund')->assertDontSeeText('Send private booth details');
});

it('uses one hosted application space and checks the current agreement before confirming on acceptance', function () {
    $apps = app(MarketApplications::class);
    $id = $this->market->id;
    $maker = $this->shop->id;
    $apps->configure($id, $this->organizer, ['revision' => 0, 'mode' => 'hosted', 'terms' => 'Handmade only', 'capacity' => 1]);
    $entry = $apps->submit($id, $maker, $this->member, ['action' => 'submit', 'revision' => 0, 'call_revision' => 1, 'category' => 'Paper', 'statement' => 'Cards',
        'agree' => '1', 'event_version' => $apps->eventVersion($this->market)]);
    $apps->review($id, $maker, $this->organizer, ['revision' => $entry->revision, 'action' => 'offer']);
    $this->withSession($this->org)->post($this->url.'/settings', [...$this->policy, 'confirmation' => 'acceptance'])->assertSessionHasNoErrors();
    $this->post($this->url, ['maker_id' => $maker, 'revision' => 1, 'fee' => '50', 'booth' => 'A3'])->assertSessionHasNoErrors();
    $vendor = VendorAccount::sole();
    expect($apps->reserved($id))->toBe(1);
    $this->post($this->url, [...$this->guest, 'revision' => 1])->assertConflict();
    $this->withSession($this->owner)->get($this->host.'/markets/'.$id.'/apply?maker='.$maker)->assertOk()->assertSee('Review booth offer');
    $this->post($this->host.'/markets/'.$id.'/apply/'.$maker, ['action' => 'confirm', 'revision' => $entry->refresh()->revision])->assertConflict();
    $this->get($vendor->privateUrl())->assertOk()->assertSee('Handmade only');
    $this->post($vendor->privateUrl(), ['action' => 'accept', 'revision' => 1])->assertSessionHasErrors('agreement');
    $this->post($vendor->privateUrl(), $this->accept)->assertSessionHasNoErrors();
    expect($entry->refresh()->status)->toBe('confirmed')->and($vendor->refresh()->status)->toBe('confirmed')
        ->and($vendor->balanceCents())->toBe(5000)->and($apps->reserved($id))->toBe(1)
        ->and($this->market->makers()->first()->pivot->booth)->toBe('A3');
});

it('blocks stale booth acceptance after a date cancellation and still lets the maker decline', function () {
    $this->withSession($this->org)->post($this->participant, ['action' => 'invite', 'maker_id' => $this->shop->id, 'booth' => 'A1'])->assertRedirect();
    $this->post($this->url, ['maker_id' => $this->shop->id, 'revision' => 0, 'fee' => '0'])->assertRedirect()->assertSessionHasNoErrors();
    $vendor = VendorAccount::sole();
    $offer = $vendor->privateUrl();
    $this->withSession($this->owner)->get($offer)->assertOk()->assertSee('Accept booth offer');

    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));
    $this->get($offer)->assertOk()->assertSee('The organizer cancelled this date.')->assertSee('Decline and release')
        ->assertDontSee('Accept booth offer')->assertDontSee('I accept this date')->assertDontSee('Your place confirms when you accept.');
    $this->post($offer, $this->accept)->assertConflict();
    expect($vendor->refresh()->status)->toBe('invited')->and($vendor->accepted_at)->toBeNull()
        ->and($vendor->hold_until)->toBeNull()->and($vendor->revision)->toBe(1)
        ->and($this->market->makers()->first()->pivot->status)->toBe('invited');

    $this->post($offer, ['action' => 'decline', 'revision' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect($vendor->refresh()->status)->toBe('declined')->and($this->market->makers()->first()->pivot->status)->toBe('declined');
});

it('rejects nonpublic form links, stale dates and unapproved organizers', function () {
    $this->withSession($this->org)->post($this->url.'/settings', [...$this->policy, 'links' => ['agreement' => 'https://user:password@example.test/form']])
        ->assertSessionHasErrors('links.agreement');
    $this->post($this->url.'/settings', [...$this->policy, 'links' => ['agreement' => 'https://127.0.0.1/form']])->assertSessionHasErrors('links.agreement');
    $this->post($this->url, $this->guest)->assertSessionHasNoErrors();
    $vendor = VendorAccount::sole();
    $this->market->update(['address' => 'New Place']);
    $this->post($vendor->privateUrl(), $this->accept)->assertConflict();
    MarketOrganizer::query()->update(['status' => 'revoked']);
    $this->get($this->url)->assertNotFound();
    $this->get($vendor->privateUrl())->assertNotFound();
});

it('preserves fees while filing paperwork and can release a private confirmed space after refund', function () {
    $this->withSession($this->org)->post($this->url, $this->guest)->assertSessionHasNoErrors();
    $vendor = VendorAccount::sole();
    $url = $this->url.'/'.$vendor->id;
    $this->get($this->host.'/vendor-offer/'.$vendor->id.'?key[]=bad')->assertNotFound();
    $this->post($vendor->privateUrl(), $this->accept)->assertSessionHasNoErrors();
    $this->post($url, ['revision' => 2, 'action' => 'save', 'forms' => ['license' => 'received']])->assertSessionHasNoErrors();
    expect($vendor->refresh()->booth)->toBe('A1')->and($vendor->balanceCents())->toBe(7515);
    $this->post($url, ['revision' => 3, 'action' => 'payment', 'amount' => '75.15', 'method' => 'check'])->assertSessionHasNoErrors();
    expect($vendor->refresh()->status)->toBe('confirmed');
    $this->post($url, ['revision' => 4, 'action' => 'release'])->assertConflict();
    $this->post($url, ['revision' => 4, 'action' => 'refund', 'amount' => '75.15', 'method' => 'check'])->assertSessionHasNoErrors();
    $this->post($url, ['revision' => 5, 'action' => 'release'])->assertSessionHasNoErrors();
    expect($vendor->refresh()->status)->toBe('expired')->and($vendor->invite_token)->toBeNull()
        ->and(app(MarketApplications::class)->reserved($this->market->id))->toBe(0);
});
