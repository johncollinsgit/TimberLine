<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\PickupLocation;
use App\Models\User;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MarketApplicationAlerts;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceEventAlerts;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->limitEmail = false;
    Http::fake(['api.sendgrid.com/*' => fn () => $this->limitEmail ? Http::response([], 429) : Http::response([], 202, ['X-Message-Id' => 'fixture']),
        'api.twilio.com/*' => Http::response(['sid' => 'SMfixture'], 201)]);
    $this->travelTo(now()->setDate(2027, 1, 6)->setTime(14, 0));
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test', 'marketplace.basket_design_preview' => true,
        'marketplace.support_phone' => '+12025550128', 'marketplace_alerts.from' => 'alerts@example.test',
        'marketplace_alerts.email_enabled' => true, 'marketplace_alerts.sms_enabled' => true,
        'marketplace_alerts.messaging_service' => 'MG'.str_repeat('a', 32), 'marketplace_alerts.account' => 'AC'.str_repeat('b', 32),
        'marketplace_alerts.token' => 'fixture', 'services.sendgrid.api_key' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $staff = User::factory()->create();
    $this->organizer = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    $this->member = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    $this->market = Market::create(['name' => 'The Winter Market', 'slug' => 'winter-market', 'kind' => 'market', 'status' => 'published',
        'address' => 'Market Square, Easley, SC', 'starts_at' => now()->addDays(10), 'ends_at' => now()->addDays(10)->addHours(4),
        'created_by' => $staff->id, 'timezone' => 'America/New_York']);
    MarketOrganizer::create(['market_id' => $this->market->id, 'identity_id' => $this->organizer->id,
        'requested_name' => $this->market->name, 'status' => 'approved', 'reviewed_by' => $staff->id]);
    $this->shop = Maker::create(['name' => 'Linwood Studio', 'slug' => 'linwood', 'city' => 'Easley',
        'story' => 'Handbound journals', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->member->id, 'role' => 'owner', 'active' => true]);
    DB::table('marketplace_alert_phones')->insert(['identity_id' => $this->member->id, 'phone' => Crypt::encryptString('+12025550122'),
        'consented_at' => now()->subDay(), 'events_at' => now()->subHour()]);
    $this->owner = ['marketplace_identity' => $this->member->id];
    $this->host = 'https://marketsandmakers.test';
    $this->event = $this->host.'/markets/'.$this->market->slug;
    $this->apply = $this->host.'/markets/'.$this->market->id.'/apply';
    $this->mine = $this->apply.'?maker='.$this->shop->id;
    $this->submit = $this->apply.'/'.$this->shop->id;
    $this->service = app(MarketApplications::class);
    $this->service->configure($this->market->id, $this->organizer, ['revision' => 0, 'mode' => 'hosted', 'fee' => '$45',
        'categories' => 'Paper, Ceramics', 'closes_at' => '2027-01-14T17:00', 'question' => 'Which tools will you bring?']);
    $this->settings = fn () => app(MarketApplicationAlerts::class)->settings($this->member, $this->market->id, $this->shop->id)['revision'];
    $this->form = ['action' => 'submit', 'revision' => 0, 'call_revision' => 1, 'category' => 'Paper', 'statement' => 'Handbound journals',
        'answer' => 'A tabletop press', 'agree' => '1', 'event_version' => $this->service->eventVersion($this->market)];
    $this->export = function ($response, $name) {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/'.$name.'.html', $response->getContent());
        }
    };
});

it('opens the right application from the actual claimed event, saves a draft, submits and handles the organizer response', function () {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->get($this->event)->assertOk()->assertSee('Apply as a maker')->assertSee('Booth fee · $45')->assertDontSee('Linwood Studio');
    $event = $this->withSession($this->owner)->get($this->event)->assertOk()->assertSee($this->mine)->assertSee('Apply as a maker')
        ->assertSee('Jan 14, 5:00 pm EST')->assertDontSee('id="show-vendor-applications"', false);
    expect($event->headers->get('Cache-Control'))->toContain('no-store');
    ($this->export)($event, 'event-apply');
    $form = $this->get($this->mine)->assertOk()->assertSee('Which tools will you bring?')->assertSee('Application updates')
        ->assertSee('Email me')->assertSee('0122')->assertDontSee('+12025550122')->assertSee('Send application');
    ($this->export)($form, 'application-form');
    ($this->export)($this->get($this->mine.'&popup=1')->assertOk()->assertSee('data-application-popup')->assertSee('alert_revision'), 'application-popup');
    $choices = ['alert_revision' => ($this->settings)(), 'alert_email' => '1', 'alert_text' => '1'];
    $this->post($this->submit, [...$this->form, ...$choices, 'action' => 'draft'])->assertRedirect($this->mine)->assertSessionHasNoErrors();
    $this->get($this->event)->assertOk()->assertSee('Continue draft')->assertDontSee('Apply as a maker');
    app(MarketplaceEventAlerts::class)->run();
    Http::assertNothingSent();
    $this->assertDatabaseCount('marketplace_application_alerts', 0);
    $this->post($this->submit, [...$this->form, ...$choices, 'revision' => 1])->assertRedirect($this->mine)->assertSessionHasNoErrors();
    $this->get($this->event)->assertOk()->assertSee('In review')->assertSee('View application')->assertDontSee('Continue draft');
    ($this->export)($this->get($this->mine)->assertOk()->assertSee('Save alerts'), 'application-review');
    expect(MakerApplication::sole()->status)->toBe('submitted');
    $this->assertDatabaseHas('marketplace_customer_notifications', ['kind' => 'application_review', 'identity_id' => $this->organizer->id]);
    app(MarketplaceEventAlerts::class)->run();
    app(MarketplaceEventAlerts::class)->run();
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => ($request['To'] ?? null) === '+12025550122' && str_contains($request['Body'], 'Maker & Basket: ')
        && str_contains($request['Body'], 'In review')
        && str_contains($request['Body'], '/markets/'.$this->market->id.'/apply?maker='.$this->shop->id));
    Http::assertSent(fn ($request) => ($request['personalizations'][0]['to'][0]['email'] ?? null) === $this->member->email
        && str_contains($request['content'][1]['value'], 'Linwood Studio') && str_contains($request['content'][1]['value'], 'View application'));
    $this->service->review($this->market->id, $this->shop->id, $this->organizer, ['action' => 'score', 'score' => 4, 'revision' => 2, 'note' => 'Private note']);
    app(MarketplaceEventAlerts::class)->run();
    Http::assertSentCount(2);
    $this->service->review($this->market->id, $this->shop->id, $this->organizer, ['action' => 'revision', 'revision' => 3, 'feedback' => 'A private question']);
    $this->get($this->event)->assertOk()->assertSee('Update application')->assertDontSee('A private question');
    $this->assertDatabaseHas('marketplace_customer_notifications', ['kind' => 'application_result', 'identity_id' => $this->member->id]);
    app(MarketplaceEventAlerts::class)->run();
    app(MarketplaceEventAlerts::class)->run();
    Http::assertSentCount(4);
    Http::assertNotSent(fn ($request) => str_contains($request->body(), 'private question') || str_contains($request->body(), 'Private note'));
    $this->flushSession();
    $this->get($this->event)->assertOk()->assertSee('Apply as a maker')->assertDontSee('Update application')->assertDontSee($this->mine);
});

it('links only the confirmed maker to pickup setup for the selected event', function () {
    $location = PickupLocation::create(['name' => 'Market square', 'address' => '1 Test Lane', 'instructions' => 'At your booth',
        'shopify_location_gid' => 'eb:market:booth', 'active' => true]);
    $this->market->update(['pickup_location_id' => $location->id]);
    $this->withSession($this->owner)->get($this->mine)->assertOk()->assertDontSeeText('Set up pickup');
    $this->market->makers()->attach($this->shop->id, ['status' => 'approved', 'booth' => 'B2']);
    $this->get($this->mine)->assertOk()->assertSeeText('Booth B2')->assertSeeText('Set up pickup')
        ->assertSee('/maker/'.$this->shop->id.'/event-pickup?market='.$this->market->id.'#offers', false);
    $this->market->update(['pickup_location_id' => null]);
    $this->get($this->mine)->assertOk()->assertDontSeeText('Set up pickup');
});

it('opens the exact application from the assigned organizer inbox', function () {
    $other = Maker::create(['name' => 'Thread House', 'slug' => 'thread-house', 'city' => 'Easley',
        'story' => 'Hand sewn goods', 'status' => 'approved']);
    $otherOwner = Identity::create(['email' => 'thread-owner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $other->id, 'identity_id' => $otherOwner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertRedirect($this->mine);
    $this->withSession(['marketplace_identity' => $otherOwner->id])
        ->post($this->apply.'/'.$other->id, [...$this->form, 'statement' => 'Hand sewn goods'])
        ->assertRedirect($this->apply.'?maker='.$other->id);
    $manage = $this->host.'/organizer/markets/'.$this->market->id.'/applications';
    $focus = $manage.'?application='.$this->shop->id;
    $fragment = 'application-'.$this->shop->id;
    $inbox = $this->host.'/account/notifications';

    // Older notices can still open the event's application desk.
    DB::table('marketplace_customer_notifications')->insert([
        'identity_id' => $this->organizer->id, 'event_key' => str_repeat('a', 64), 'kind' => 'application_review',
        'subject_id' => $this->market->id, 'maker_id' => null, 'message' => 'Earlier application received.', 'created_at' => now()->subHour(),
    ]);
    $this->withSession($this->owner)->get($inbox)->assertOk()->assertDontSee($focus.'#'.$fragment);
    $this->get($focus)->assertNotFound();

    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->withSession(['marketplace_identity' => $this->organizer->id]);
    ($this->export)($this->get($inbox)->assertOk()->assertSee('Linwood Studio applied')->assertSee('Thread House applied')
        ->assertSee($focus.'#'.$fragment)->assertSee($manage.'#review')->assertDontSee('A tabletop press'), 'organizer-application-notices');
    ($this->export)($this->get($focus)->assertOk()->assertSee('id="'.$fragment.'" open', false)
        ->assertDontSee('id="application-'.$other->id.'" open', false)->assertSee('Offer a space'), 'organizer-application-focused');
    $this->post($manage.'/'.$this->shop->id.'/review', ['revision' => 1, 'action' => 'offer', 'feedback' => 'You have a space.'])
        ->assertRedirect($focus.'#'.$fragment);
    $this->withSession($this->owner)->get($inbox)->assertOk()->assertSee($this->mine)->assertDontSee('You have a space.');
    $this->get($this->mine)->assertOk()->assertSee('You have a space.')->assertSee('Confirm my attendance');
    $this->post($this->submit, ['revision' => 2, 'action' => 'confirm'])->assertRedirect($this->mine);
    $this->withSession(['marketplace_identity' => $this->organizer->id])->get($inbox)->assertOk()
        ->assertSee('Linwood Studio confirmed for')->assertSee($focus.'#'.$fragment);
    $this->get($focus)->assertOk()->assertSee('id="'.$fragment.'" open', false)->assertSee('Assign booth');
    $this->post($manage.'/booths', ['revision' => 1, 'maker_id' => $this->shop->id, 'booth' => 'A1'])->assertRedirect();
    $this->withSession($this->owner)->get($this->mine)->assertOk()->assertSeeText('A1');

    MarketOrganizer::where('identity_id', $this->organizer->id)->where('market_id', $this->market->id)->update(['status' => 'pending']);
    $this->withSession(['marketplace_identity' => $this->organizer->id])->get($inbox)->assertOk()
        ->assertDontSee($focus.'#'.$fragment)->assertDontSee('Earlier application received.');
    $this->get($focus)->assertNotFound();
    Http::assertNothingSent();
});

it('does not enroll another shop, defaults both channels off and rejects stale or unauthorized choices', function () {
    $shop = Maker::create(['name' => 'Thread House', 'slug' => 'thread', 'city' => 'Easley', 'story' => 'Linen', 'status' => 'approved']);
    Membership::create(['maker_id' => $shop->id, 'identity_id' => $this->member->id, 'role' => 'owner', 'active' => true]);
    $this->withSession($this->owner)->get($this->event)->assertOk()->assertSee('Choose a shop')->assertSee($this->mine)->assertSee($this->apply.'?maker='.$shop->id);
    $this->post($this->submit, $this->form)->assertRedirect($this->mine)->assertSessionHasNoErrors();
    $this->get($this->event)->assertOk()->assertSee('In review')->assertSee('Apply as a maker');
    app(MarketplaceEventAlerts::class)->run();
    Http::assertNothingSent();
    $token = ($this->settings)();
    $this->post($this->submit.'/alerts', ['alert_revision' => $token, 'alert_email' => 1])->assertRedirect($this->mine)->assertSessionHasNoErrors();
    $this->post($this->submit.'/alerts', ['alert_revision' => $token, 'alert_text' => 1])->assertSessionHasErrors('alert_revision');
    $this->service->review($this->market->id, $this->shop->id, $this->organizer, ['action' => 'waitlist', 'revision' => 1]);
    app(MarketplaceEventAlerts::class)->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'api.sendgrid.com'));
    $this->withSession(['marketplace_identity' => $this->organizer->id])->post($this->submit.'/alerts',
        ['alert_revision' => ($this->settings)(), 'alert_text' => 1])->assertForbidden();
    $this->assertDatabaseCount('marketplace_application_alerts', 1);
});

it('respects a global email opt-out, disabled event texts and owner removal before delivery', function () {
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'alert_revision' => ($this->settings)(),
        'alert_email' => 1, 'alert_text' => 1])->assertSessionHasNoErrors();
    $this->post(URL::signedRoute('marketplace.public.plus.unsubscribe', ['member' => $this->member->id]))->assertOk();
    $plus = app(MakerPlus::class);
    $plus->updateTexts($this->member->id, $plus->textSettings($this->member->id)['revision'], []);
    $this->assertDatabaseHas('marketplace_application_alerts', ['identity_id' => $this->member->id, 'email_at' => null, 'text_at' => null]);
    $this->post($this->submit.'/alerts', ['alert_revision' => ($this->settings)(), 'alert_text' => 1])->assertSessionHasErrors('alert_revision');
    app(MarketplaceEventAlerts::class)->run();
    Http::assertNothingSent();
    $this->post($this->submit.'/alerts', ['alert_revision' => ($this->settings)(), 'alert_email' => 1])->assertRedirect($this->mine);
    $this->service->review($this->market->id, $this->shop->id, $this->organizer, ['action' => 'offer', 'revision' => 1]);
    $this->get($this->event)->assertOk()->assertSee('Review offer');
    Membership::query()->update(['active' => false]);
    app(MarketplaceEventAlerts::class)->run();
    Http::assertNothingSent();
    $this->get($this->event)->assertOk()->assertDontSee('Review offer')->assertDontSee($this->mine);
});

it('never suggests a second application for an invitation, nor a closed or unsafe form', function () {
    $this->market->makers()->attach($this->shop, ['status' => 'invited']);
    $this->withSession($this->owner)->get($this->event)->assertOk()->assertSee('Review invitation')
        ->assertSee('/maker/'.$this->shop->id.'?tab=markets#market-'.$this->market->id)->assertDontSee('Apply as a maker');
    $this->flushSession();
    $call = MarketCall::sole();
    $call->update(['closes_at' => now()->subMinute()]);
    $this->get($this->event)->assertOk()->assertSee('Applications closed')->assertDontSee('Apply as a maker');
    $call->update(['mode' => 'invite']);
    $this->get($this->event)->assertOk()->assertSee('By invitation only')->assertDontSee('Apply as a maker');
    $call->update(['mode' => 'external', 'details' => ['url' => 'https://events.example.com/application']]);
    $this->get($this->event)->assertOk()->assertSee('Apply on events.example.com')->assertSee('nofollow noopener noreferrer');
    $call->update(['details' => ['url' => 'https://invalid:password@example.test']]);
    $this->get($this->event)->assertOk()->assertDontSee('password@example.test')->assertDontSee('aria-label="Maker applications"', false);
});

it('keeps the existing guide and application intact outside the preview', function () {
    config(['marketplace.basket_design_preview' => false]);
    $this->withSession($this->owner)->get($this->event)->assertOk()->assertSee('Vendor applications')->assertDontSee('mb-event-apply');
    $this->get($this->mine)->assertOk()->assertDontSee('Application updates')->assertSee('Send application');
    $this->post($this->submit.'/alerts')->assertNotFound();
    $this->post($this->apply.'/sign-in')->assertNotFound();
    $this->post($this->submit, $this->form)->assertRedirect($this->mine);
    $this->assertDatabaseCount('marketplace_application_alerts', 0);
});

it('resumes a guest application after sign-in only for that shop owner and matching unexpired intent', function (string $intent) {
    IdentityFactor::create(['identity_id' => $this->member->id, 'version' => 1, 'password_hash' => Hash::make('local-only-fixture')]);
    $this->get($this->apply)->assertOk()->assertSee('Sign in to apply');
    $context = ['role' => 'maker', 'market' => $this->market->id];
    $signin = route('marketplace.public.account', $context);
    $this->post($this->apply.'/sign-in')->assertRedirect($signin);
    $this->get($signin)->assertOk()->assertSee('name="market" value="'.$this->market->id.'"', false);
    if ($intent === 'expired') {
        $this->travel(21)->minutes();
    } elseif ($intent === 'backed out') {
        unset($context['market']);
    } elseif ($intent === 'other destination') {
        $this->withSession(['url.intended' => '/checkout']);
    } elseif ($intent === 'different date') {
        $context['market']++;
    } elseif ($intent === 'other workspace') {
        $context['maker'] = $this->shop->slug;
    } elseif ($intent === 'removed owner') {
        Membership::query()->update(['active' => false]);
    }
    $target = match ($intent) {
        'matching' => $this->apply,
        'removed owner' => route('marketplace.public.sell'),
        default => route('marketplace.public.maker.dashboard', $this->shop->id),
    };
    $this->post($this->host.'/account/password', [...$context, 'email' => $this->member->email, 'password' => 'local-only-fixture'])
        ->assertRedirect($target)->assertSessionMissing('mm_application_return');
    if ($intent === 'matching') {
        $this->get($target)->assertOk()->assertSee('Send application')->assertSee('Linwood Studio');
    }
})->with(['matching', 'expired', 'backed out', 'different date', 'other destination', 'other workspace', 'removed owner']);

it('returns a first-time maker to the right application across email signup, shop review and a new session', function () {
    Mail::fake();
    $email = 'river-studio@example.test';
    $password = 'local-only-test-login';
    $join = $this->host.'/join/maker';
    $sell = $this->host.'/sell';
    $this->get($this->apply)->assertOk()->assertSee('Create a maker account');
    $this->post($this->apply.'/sign-in', ['signup' => 1])->assertRedirect($join.'?market='.$this->market->id);
    $this->get($join.'?market='.$this->market->id)->assertOk()->assertSee('name="market" value="'.$this->market->id.'"', false);
    $this->post($join, ['email' => $email, 'market' => $this->market->id, 'maker_guide' => 1])->assertRedirect($sell);
    $step = $this->get($sell)->assertOk()->assertSeeText('Use this browser to return to your market application.')
        ->assertSeeText('Send another link')->assertSee($join.'?market='.$this->market->id);
    expect(substr_count($step->getContent(), 'name="market" value="'.$this->market->id.'"'))->toBe(2);
    $this->post($join, ['email' => $email, 'market' => $this->market->id, 'maker_guide' => 1])->assertRedirect($sell);
    Mail::assertSentCount(2);
    $verify = Mail::sent(MarketplaceSignInMail::class)->last()->signInUrl;
    $this->get($verify)->assertOk();
    $this->post($verify)->assertRedirect($this->host.'/account/set-password');
    $this->post($this->host.'/account/set-password', ['password' => $password, 'password_confirmation' => $password])->assertRedirect($sell);
    $this->get($sell)->assertOk()->assertSee('name="application_market" value="'.$this->market->id.'"', false)->assertSee('The Winter Market');
    $setup = $this->post($sell, ['name' => 'River Studio', 'city' => 'Easley', 'story' => 'Journals', 'maker_promise' => 1,
        'application_market' => $this->market->id])->assertSessionHasNoErrors()->assertSessionMissing('mm_market_setup');
    $shop = Maker::where('name', 'River Studio')->sole();
    $home = $this->host.'/maker/'.$shop->id;
    $url = $this->apply.'?maker='.$shop->id;
    $setup->assertRedirect($url);
    $this->assertDatabaseCount('marketplace_maker_applications', 0);
    $this->get($url)->assertOk()->assertSee('Save draft')->assertDontSee('Send application')->assertDontSee('name="agree"', false);
    $this->post($this->apply.'/'.$shop->id, [...$this->form, 'action' => 'draft'])->assertSessionHasNoErrors();
    $this->get($home)->assertOk()->assertSee('Continue application')->assertSee($url);
    $this->flushSession();
    $this->travel(2)->hours();
    $shop->update(['status' => 'approved']);
    $this->post($this->host.'/account/password', compact('email', 'password') + ['role' => 'maker'])->assertRedirect($home);
    $this->get($home)->assertOk()->assertSee('Continue application')->assertSee($url);
    $this->get($url)->assertOk()->assertSee('A tabletop press')->assertSee('Send application');
    $this->post($this->apply.'/'.$shop->id, [...$this->form, 'revision' => 1])->assertSessionHasNoErrors();
    expect(MakerApplication::sole()->status)->toBe('submitted');
    $this->get($home)->assertOk()->assertDontSee('Continue application');
});

it('keeps the dated application available when Shopify setup is interrupted', function () {
    $owner = Identity::create(['email' => 'cedarshop@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $owner->id])->post($this->apply.'/sign-in')->assertRedirect($this->host.'/sell');
    $setup = $this->post($this->host.'/sell', ['name' => 'Cedar Shop', 'city' => 'Easley', 'story' => 'Woodwork', 'maker_promise' => 1,
        'application_market' => $this->market->id, 'connect_shopify' => 1])->assertSessionHasNoErrors();
    $shop = Maker::where('name', 'Cedar Shop')->sole();
    $path = $this->host.'/maker/'.$shop->id.'/shopify/setup';
    $setup->assertRedirect($path);
    $this->get($path)->assertOk()->assertSee('Continue application')->assertSee($this->apply.'?maker='.$shop->id);
    $this->get($this->host.'/maker/'.$shop->id)->assertOk()->assertSee('Continue application');
    $this->get($this->apply.'?maker='.$shop->id)->assertOk()->assertSee('Save draft');
    $this->assertDatabaseCount('marketplace_maker_applications', 0);
});

it('binds an event handoff to this owner, setup window and accepting date only', function (string $change) {
    $owner = Identity::create(['email' => 'oakshop@example.test', 'active' => true]);
    $sell = $this->host.'/sell';
    $this->withSession(['marketplace_identity' => $owner->id])->get($this->apply)->assertSee('Set up a shop');
    $this->post($this->apply.'/sign-in')->assertRedirect($sell);
    $this->get($sell)->assertSee('application_market');
    $date = $this->market->id;
    match ($change) {
        'expired' => $this->travel(21)->minutes(),
        'changed date' => $date++,
        'another owner' => $this->withSession($this->owner),
        'closed' => MarketCall::whereKey($date)->update(['closes_at' => now()->subMinute()]),
        'cancelled' => $this->market->update(['status' => 'cancelled']),
    };
    $this->post($sell, ['name' => 'Oak Shop', 'city' => 'Easley', 'story' => 'Woodwork', 'maker_promise' => 1,
        'application_market' => $date])->assertSessionHasNoErrors();
    $shop = Maker::where('name', 'Oak Shop')->sole();
    expect($shop->private_details['market_application'] ?? null)->toBeNull();
    $this->get($this->host.'/maker/'.$shop->id)->assertOk()->assertDontSee('Continue application');
})->with(['expired', 'changed date', 'another owner', 'closed', 'cancelled']);

it('blocks a cancelled event even if the application form was already open or a submission alert was pending', function () {
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'alert_revision' => ($this->settings)(), 'alert_email' => 1, 'alert_text' => 1])
        ->assertRedirect($this->mine);
    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));
    $this->get($this->event)->assertOk()->assertDontSee('aria-label="Maker applications"', false);
    $this->post($this->submit.'/alerts', ['alert_revision' => ($this->settings)(), 'alert_email' => 1])->assertStatus(409);
    app(MarketplaceEventAlerts::class)->run();
    Http::assertNothingSent();
});

it('retries just a refused channel and never sends private feedback or an earlier result to a replacement phone', function () {
    $this->limitEmail = true;
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'alert_revision' => ($this->settings)(), 'alert_email' => 1, 'alert_text' => 1])
        ->assertRedirect($this->mine)->assertSessionHasNoErrors();
    $alerts = app(MarketApplicationAlerts::class);
    $alerts->run();
    Http::assertSentCount(2);
    $this->assertDatabaseCount('marketplace_alert_deliveries', 1);
    $this->limitEmail = false;
    $alerts->run();
    $alerts->run();
    Http::assertSentCount(3);
    $this->assertDatabaseCount('marketplace_alert_deliveries', 2);
    $this->assertDatabaseHas('marketplace_application_alerts', ['identity_id' => $this->member->id, 'changed_at' => null]);
    $this->service->review($this->market->id, $this->shop->id, $this->organizer, ['action' => 'waitlist', 'revision' => 1]);
    $this->service->review($this->market->id, $this->shop->id, $this->organizer, ['action' => 'offer', 'revision' => 2]);
    DB::table('marketplace_alert_phones')->where('identity_id', $this->member->id)->update(['phone' => Crypt::encryptString('+12025550174')]);
    $alerts->run();
    Http::assertSentCount(4);
    Http::assertNotSent(fn ($request) => ($request['To'] ?? null) === '+12025550174' || str_contains($request->body(), 'waitlist'));
    Http::assertSent(fn ($request) => str_contains($request['subject'] ?? '', 'Accepted'));
    expect($alerts->settings($this->member, $this->market->id, $this->shop->id)['text'])->toBeFalse();
});
