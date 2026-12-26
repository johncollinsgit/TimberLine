<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Store;
use App\Models\Marketplace\VendorAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MakerPromise;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\MarketplaceHq;
use App\Services\Marketplace\OrganizerInvites;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->site = 'https://marketsandmakers.test';
    $this->hq = 'https://app.theeverbranch.test/marketplace/operations/hq';
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.operator_user_ids' => [$this->owner->id], 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->shop = Maker::create(['name' => 'Meadow Ceramics', 'slug' => 'meadow', 'city' => 'Seneca', 'status' => 'approved', 'story' => 'Clay cups']);
});

it('serves a session-free invite, a distinct booth code and only records invitation opens once per session', function () {
    $this->withVite();
    $card = $this->get($this->site.'/invite')->assertOk()->assertHeader('X-Marketplace-Card', 'public')->assertSee('data:image/svg+xml;base64,', false)->assertSee('join/maker?via=invite', false)->assertDontSee('csrf-token');
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $directory = storage_path('framework/testing/marketplace-console');
        Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/invite-maker.html', $card->getContent());
        file_put_contents($directory.'/invite-market.html', $this->get($this->site.'/invite/market')->assertOk()->getContent());
        file_put_contents($directory.'/organizer-invite.html', $this->get($this->site.'/join?role=market&via=invite')->assertOk()->getContent());
    }
    $this->withoutVite();
    $this->get($this->site.'/mm-worker.js')->assertOk()->assertSee('self.basketBrand = false;', false);
    config(['marketplace.basket_design_preview' => true]);
    $this->get($this->site.'/mm-worker.js')->assertOk()->assertSee('self.basketBrand = true;', false);
    $this->get($this->site.'/get-app')->assertOk()->assertSee('data-brand="Maker &amp; Basket"', false)->assertSee('basket/app.webmanifest');
    $this->get($this->site.'/invite')->assertOk()->assertSee('basket/invite.webmanifest')->assertSee('basket/ink.svg');
    $this->get($this->site.'/invite/market')->assertOk()->assertSee('basket/invite-market.webmanifest');
    config(['marketplace.basket_design_preview' => false]);
    $this->get($this->site.'/invite/booth/'.$this->shop->id)->assertOk()->assertSee('/makers/meadow')->assertDontSee('role=maker');
    $this->shop->update(['status' => 'pending']);
    $this->get($this->site.'/invite/booth/'.$this->shop->id)->assertNotFound();
    $this->get($this->site.'/invite?market=999')->assertNotFound();
    $this->get($this->site.'/get-app')->assertOk()->assertSee('/images/marketplace/app.webmanifest')->assertDontSee('invite.webmanifest');
    $this->assertDatabaseCount('marketplace_invite_visits', 0);
    $this->get($this->site.'/join?role=maker&via=invite')->assertOk()
        ->assertSeeText('Start your maker page')->assertSeeText('Email me a link')->assertSee('community-access')
        ->assertSee('/get-app')->assertSeeText('Browse first')->assertDontSeeText('Add to Home Screen');
    $this->get($this->site.'/join?role=maker&via=invite')->assertOk();
    $this->get($this->site.'/join?role=maker')->assertOk()->assertSee('community-access')
        ->assertSee('name="role" value="maker"', false)->assertDontSee('Add to Home Screen');
    $this->get($this->site.'/join?role=market&via=invite')->assertOk()
        ->assertSee('Run your market')->assertSee('Try the market demo')->assertSee('/demo/market')
        ->assertSee('Claim or create a market')->assertSee('/join/organizer')
        ->assertDontSee('rel="manifest"', false)->assertDontSee('Add to Home Screen')->assertDontSee('community-access');
    $this->get($this->site.'/join?role=market')->assertOk()->assertSee('name="role" value="market"', false)->assertSee('/demo/market')->assertDontSee('/demo/soap')
        ->assertSee('/images/marketplace/app.webmanifest')->assertDontSee('Market Desk')->assertDontSeeText('Organizer app');
    $this->get($this->site.'/invite/market')->assertOk()->assertHeader('X-Marketplace-Card', 'public')
        ->assertSee('join/organizer?via=invite', false)->assertSee('Set up a market')->assertDontSee('Open the organizer app')->assertDontSee('csrf-token');
    $this->get($this->site.'/organizer/app')->assertRedirect($this->site.'/account?role=market');
    $this->get($this->site.'/join?role=market&via=invite&claim_market=42')->assertSee('community-access');
    $this->get($this->site.'/join?role=maker&via=invite&provider=google')->assertOk()->assertSee('community-access');
    $this->get('https://app.theeverbranch.test/get-app')->assertNotFound();
    expect(DB::table('marketplace_invite_visits')->count())->toBe(1)
        ->and(DB::table('marketplace_memberships')->count())->toBe(0);
});

it('opens organizer signup directly from the QR while preserving the legacy landing and verified attribution', function () {
    Mail::fake();
    $invite = $this->site.'/join/organizer?via=invite';
    $opened = DB::table('marketplace_audits')->where('action', OrganizerInvites::OPENED);
    $joined = DB::table('marketplace_audits')->where('action', OrganizerInvites::JOINED);
    $this->call('HEAD', $invite)->assertOk();
    expect($opened->count())->toBe(0);
    $this->get($invite)->assertOk()->assertViewIs('marketplace.account')
        ->assertSee('id="community-access"', false)->assertSee('action="'.$this->site.'/join/organizer"', false)
        ->assertSee('name="role" value="market"', false)->assertSee('type="email"', false)
        ->assertSee('/demo/market')->assertSee('/account?role=market');
    $visit = $opened->sole();
    $this->get($invite)->assertOk();
    $this->get($this->site.'/join?role=market&via=invite')->assertOk()->assertViewIs('marketplace.get-app')
        ->assertSee('Claim or create a market')->assertDontSee('community-access');
    $this->post($this->site.'/join/organizer', ['email' => 'new-organizer@fixture.test'])->assertRedirect();
    expect($opened->count())->toBe(1)->and($joined->count())->toBe(0);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)->assertRedirect($this->site.'/account/set-password');
    expect($joined->sole()->subject_id)->toBe($visit->id);
    $this->assertDatabaseCount('marketplace_market_organizers', 0);
});

it('signs up an invited maker from the QR link and continues to their private shop setup', function () {
    Mail::fake();
    $market = Market::create(['name' => 'Paper Market', 'slug' => 'paper-market', 'status' => 'published', 'address' => '12 Test Lane',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => $this->owner->id]);
    $invite = $this->site.'/join/maker?via=invite&event='.$market->id;
    $this->get($this->site.'/invite?market='.$market->id)->assertOk()->assertSee($invite);
    $this->call('HEAD', $invite)->assertOk();
    $this->assertDatabaseCount('marketplace_invite_visits', 0);
    $this->get($invite)->assertOk()->assertSee('pottery-workbench.webp')
        ->assertSee('name="role" value="maker"', false)->assertSeeText('Email me a link');

    $this->from($invite)->post($this->site.'/join/maker', ['email' => 'invalid'])->assertRedirect($invite)->assertSessionHasErrors('email');
    $this->get($invite)->assertOk()->assertSeeText('Start your maker page')->assertSeeText('Email me a link');
    $email = 'invited@fixture.test';
    $this->post($this->site.'/join/maker', ['email' => $email, 'maker_guide' => 1])->assertRedirect($this->site.'/sell');
    $this->get($this->site.'/sell')->assertOk()->assertSeeText('Check your email.');
    $verify = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    $this->get($verify)->assertOk();
    expect(DB::table('marketplace_invite_visits')->sole()->joined_at)->toBeNull();
    $this->post($verify)->assertRedirect($this->site.'/account/set-password');
    $password = 'test-only-first-maker-342';
    $this->post($this->site.'/account/set-password', ['password' => $password, 'password_confirmation' => $password])
        ->assertRedirect($this->site.'/sell');

    $this->post($this->site.'/sell', ['name' => 'Paper & Thread', 'city' => 'Easley', 'story' => 'Hand-bound journals.', 'maker_promise' => 1])
        ->assertRedirect();
    $maker = Maker::where('name', 'Paper & Thread')->sole();
    $member = Identity::where('email', $email)->sole();
    $visit = DB::table('marketplace_invite_visits')->sole();
    expect($maker->status)->toBe('pending')->and($visit->market_id)->toBe($market->id)
        ->and($visit->identity_id)->toBe($member->id)->and($visit->joined_at)->not->toBeNull();
    $this->get($invite)->assertRedirect($this->site.'/maker/'.$maker->id);
    $this->assertDatabaseCount('marketplace_invite_visits', 1);
    $this->get($this->site.'/maker/'.$maker->id.'/launch')->assertOk()->assertSeeText('Shop setup');
});

it('reopens each public invitation on its own QR without installing the private organizer desk', function () {
    foreach (['/invite' => 'invite', '/invite/market' => 'invite-market'] as $path => $file) {
        $manifest = '/images/marketplace/'.$file.'.webmanifest';
        $this->get($this->site.$path)->assertOk()->assertHeader('X-Marketplace-Card', 'public')
            ->assertSee('property="og:title" content="'.($path === '/invite' ? 'Start your maker page' : 'Organize a market').' · Markets &amp; Makers"', false)
            ->assertSee('name="apple-mobile-web-app-title" content="'.($path === '/invite' ? 'Maker QR' : 'Market QR').'"', false)
            ->assertSee('rel="manifest" href="'.$manifest.'"', false)->assertDontSee('/organizer/app/manifest');
        $data = json_decode(file_get_contents(public_path($manifest)), true, flags: JSON_THROW_ON_ERROR);
        expect($data['start_url'])->toBe($path)->and($data['id'])->toBe($path)->and($data['display'])->toBe('standalone');
    }
    $this->get($this->site.'/invite/booth/'.$this->shop->id)->assertHeader('X-Marketplace-Card', 'personalized')
        ->assertDontSee('rel="manifest"', false);
    $this->get($this->site.'/organizer/app/manifest')->assertForbidden();
});

it('only offers the organizer app and its manifest to active members with an approved market', function () {
    $app = $this->site.'/organizer/app';
    $manifest = $app.'/manifest';
    $invite = $this->site.'/join?role=market&via=invite';
    $this->assertFileDoesNotExist(public_path('images/marketplace/organizer.webmanifest'));
    $this->get($manifest)->assertForbidden();
    $member = Identity::create(['email' => 'organizer@fixture.test', 'active' => true]);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $member->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $member->id])->get($app)->assertRedirect($this->site.'/organizer/setup');
    $this->get($manifest)->assertForbidden();
    $market = Market::create(['name' => 'Paper Market', 'slug' => 'paper-market', 'status' => 'published', 'address' => '12 Test Lane',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => $this->owner->id]);
    $grant = MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $member->id,
        'requested_name' => $market->name, 'status' => 'requested']);
    $this->get($invite)->assertOk()->assertSee('/organizer/setup')->assertDontSee('Add to Home Screen');
    $this->get($app)->assertRedirect($this->site.'/organizer/setup');
    $this->get($this->site.'/organizer/setup')->assertOk()->assertDontSee($manifest, false)->assertDontSeeText('Organizer app');
    $this->get($manifest)->assertForbidden();

    $grant->update(['status' => 'approved', 'reviewed_by' => $this->owner->id]);
    $this->get($invite)->assertRedirect($app);
    $this->get($this->site.'/join/organizer?via=invite')->assertRedirect($app);
    $this->get($app)->assertOk()->assertSee('Add to Home Screen')->assertSee('Open my market dashboard')
        ->assertSee($manifest, false)->assertSee('crossorigin="use-credentials"', false);
    $this->get($this->site.'/organizer')->assertOk()->assertSee($manifest, false)->assertSeeText('Organizer app');
    $response = $this->get($manifest)->assertOk()->assertHeader('Content-Type', 'application/manifest+json');
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $data = json_decode(file_get_contents($response->baseResponse->getFile()->getPathname()), true, flags: JSON_THROW_ON_ERROR);
    expect($data['start_url'])->toBe('/organizer')->and($data['short_name'])->toBe('Market Desk');

    $grant->update(['status' => 'revoked']);
    $this->get($app)->assertRedirect($this->site.'/organizer/setup');
    $this->get($manifest)->assertForbidden();
    $grant->update(['status' => 'approved']);
    IdentityFactor::create(['identity_id' => $member->id, 'secret' => 'test-secret', 'version' => 1]);
    $this->get($manifest)->assertForbidden();
    expect(session()->has('marketplace_identity'))->toBeFalse();
    $member->update(['active' => false]);
    $this->withSession(['marketplace_identity' => $member->id, 'marketplace_factor_version' => 1])
        ->get($app)->assertRedirect($this->site.'/account?role=market');
    $this->get($manifest)->assertForbidden();
});

it('credits an organizer invitation once only after verified sign-in and keeps maker metrics separate', function () {
    Mail::fake();
    $link = $this->site.'/join?role=market&via=invite';
    $this->get($this->site.'/invite/market')->assertOk();
    $this->call('HEAD', $link)->assertOk();
    $this->get($link.'&claim_market=42')->assertOk();
    $this->get($this->site.'/join?role=market')->assertOk();
    $visits = DB::table('marketplace_audits')->where('action', OrganizerInvites::OPENED);
    $joins = DB::table('marketplace_audits')->where('action', OrganizerInvites::JOINED);
    expect($visits->count())->toBe(0);
    $this->get($link)->assertOk();
    $this->get($link)->assertOk();
    $this->get($this->site.'/join?role=market&via=organizer_invite')->assertOk();
    expect($visits->count())->toBe(1);
    $this->post($this->site.'/account/link', ['email' => 'fair@example.test', 'role' => 'market'])->assertRedirect();
    $verify = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    $this->get($verify)->assertOk();
    expect($joins->count())->toBe(0);
    $this->post($verify)->assertRedirect(route('marketplace.public.organizer.dashboard'));
    $member = Identity::where('email', 'fair@example.test')->sole();
    $this->get($link)->assertOk();
    expect($visits->count())->toBe(1)->and($joins->sole()->identity_id)->toBe($member->id)
        ->and($joins->sole()->subject_id)->toBe($visits->sole()->id);
    $this->assertDatabaseCount('marketplace_invite_visits', 0);
    $this->actingAs($this->owner)->get($this->hq)->assertOk()
        ->assertViewHas('organizerFunnel', ['Organizer link visits' => 1, 'Organizer sign-ins' => 1])
        ->assertViewHas('funnel', fn ($counts) => $counts['Signed in'] === 0 && $counts['QR link visits'] === 0);
});

it('never credits an expired organizer opening, another browser, another role or an incomplete challenge', function (string $case) {
    Mail::fake();
    $this->get($this->site.'/join?role=market&via=invite')->assertOk();
    if ($case === 'expired') {
        $this->travel(25)->hours();
    } elseif ($case === 'challenge') {
        $member = Identity::create(['email' => 'fair@example.test', 'active' => true]);
        IdentityFactor::create(['identity_id' => $member->id, 'secret' => 'test-secret', 'version' => 1]);
    }
    $this->post($this->site.'/account/link', ['email' => 'fair@example.test', 'role' => $case === 'other role' ? 'maker' : 'market'])->assertRedirect();
    if ($case === 'other browser') {
        $this->flushSession();
    }
    $response = $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)->assertRedirect();
    if ($case === 'challenge') {
        $response->assertRedirect(route('marketplace.public.account.challenge'));
    }
    expect(DB::table('marketplace_audits')->where('action', OrganizerInvites::JOINED)->count())->toBe(0);
})->with(['expired', 'other browser', 'other role', 'challenge']);

it('requires an active shop owner for a versioned community promise', function () {
    $member = Identity::create(['email' => 'artist@example.test', 'active' => true]);
    $path = $this->site.'/maker/'.$this->shop->id.'/promise';
    $this->withSession(['marketplace_identity' => $member->id])->post($path, ['maker_promise' => 1])->assertForbidden();
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $member->id, 'role' => 'owner', 'active' => true]);
    $this->post($path)->assertSessionHasErrors('maker_promise');
    foreach ([1, 2] as $_) {
        $this->post($path, ['maker_promise' => 1])->assertRedirect();
    }
    expect(DB::table('marketplace_audits')->where('action', MakerPromise::ACTION)->count())->toBe(1);
    $this->actingAs($this->owner)->get($this->hq)->assertOk()->assertDontSee('Meadow Ceramics');
});

it('separates receivables, partial refunds and direct contribution in the protected HQ', function () {
    $this->actingAs(User::factory()->create())->get($this->hq)->assertForbidden();
    $this->actingAs($this->owner)->get($this->site.'/marketplace/operations/hq')->assertNotFound();
    foreach ([1, 2, 3] as $n) {
        $order = Order::create(['checkout_id' => $n, 'provider_order_gid' => 'order'.$n, 'number' => '#'.$n, 'customer' => ['email' => 'internal-example@test.test'], 'email_hash' => hash('sha256', 'internal-example@test.test'), 'group_key' => 'shipping', 'merchandise_cents' => 6000, 'total_cents' => 6000, 'currency' => 'USD', 'status' => 'paid', 'test_mode' => $n === 2, 'review_required' => $n === 3, 'processing_cost_cents' => 125, 'shipping_subsidy_cents' => 50, 'shipping_allocated_at' => now()]);
        OrderLine::create(['order_id' => $order->id, 'maker_id' => $this->shop->id, 'listing_id' => 1, 'provider_line_gid' => 'L'.$n, 'title' => 'Clay mug', 'quantity' => 2, 'refunded_quantity' => 1, 'unit_price_cents' => 3000, 'maker_unit_cents' => 2600, 'rate_id' => 1]);
    }
    Operation::create(['uuid' => (string) Illuminate\Support\Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => $this->shop->id, 'status' => 'receivable', 'payload' => [], 'result' => ['test' => false, 'fee_cents' => 455, 'merchandise_cents' => 7000]]);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/marketplace-console');
        Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/operations-hq.html', $this->get($this->hq)->assertOk()->getContent());
        foreach ([7, 30, 90, 365] as $days) {
            file_put_contents($directory.'/operations-hq-'.$days.'.html', $this->get($this->hq.'?days='.$days)->assertOk()->getContent());
        }
    }
    $this->get($this->hq.'?days=7')->assertOk()->assertSee('Meadow Ceramics')->assertSee('Clay mug')->assertSee('$30.00')->assertSee('$2.25')->assertSee('$4.55')->assertDontSee('internal-example@test.test');
    $this->getJson($this->hq.'?days=500')->assertUnprocessable();
});

it('distinguishes current operational records from independent acquisition and public checkout', function () {
    $owner = Identity::create(['email' => 'internal@example.test', 'active' => true]);
    $inactive = Identity::create(['email' => 'inactive@example.test', 'active' => false]);
    foreach ([$this->shop, $this->shop->replicate()->fill(['slug' => 'pending', 'status' => 'pending']),
        $this->shop->replicate()->fill(['slug' => 'unclaimed', 'status' => 'unclaimed']),
        $this->shop->replicate()->fill(['slug' => 'disabled'])] as $shop) {
        $shop->save();
        $shop->memberships()->create(['role' => 'owner', 'active' => true, 'identity_id' => $shop->slug === 'disabled' ? $inactive->id : $owner->id]);
    }
    Listing::create(['maker_id' => $this->shop->id, 'slug' => 'ink', 'title' => 'Ink', 'category' => 'Art',
        'description' => 'Natural ink', 'images' => [], 'price_cents' => 2000, 'stock_quantity' => 10, 'status' => 'approved']);
    $settings = Setting::create(['id' => 1, 'checkout_enabled' => true]);
    config(['marketplace.checkout_enabled' => true]);
    $markets = [];
    foreach (['open', 'cancelled', 'draft', 'past', 'merged'] as $name) {
        $start = $name === 'past' ? now()->subWeek() : now()->addWeek();
        $market = $markets[$name] = Market::create(['name' => $name, 'slug' => $name, 'address' => 'Studio',
            'status' => $name === 'draft' ? 'draft' : 'published', 'starts_at' => $start, 'ends_at' => $start->copy()->addHour(),
            'created_by' => $this->owner->id, 'superseded_by_market_id' => $name === 'merged' ? $markets['open']->id : null]);
        $market->organizers()->create(['identity_id' => $owner->id, 'status' => 'approved', 'requested_name' => $name]);
        $market->makers()->attach($this->shop->id, ['status' => 'approved', 'booth' => 'A1']);
        MakerApplication::create(['id' => MakerApplication::keyFor($market->id, $this->shop->id),
            'maker_id' => $this->shop->id, 'market_id' => $market->id, 'status' => 'confirmed', 'revision' => 2,
            'submission' => [], 'submitted_at' => now(), 'confirmed_at' => now()]);
    }
    $cancelled = $markets['cancelled']->id;
    app(MarketNotices::class)->save('market:'.$cancelled, $cancelled, ['notice_type' => 'cancelled', 'notice_text' => 'Storm'], false);
    $open = $markets['open'];
    $open->organizers()->create(['identity_id' => $inactive->id, 'status' => 'approved', 'requested_name' => 'Studio']);
    foreach ([[$this->shop->id, 'A1', 'confirmed'], [null, 'A2', 'confirmed'], [null, 'A3', 'invited']] as [$maker, $booth, $status]) {
        VendorAccount::create(['market_id' => $open->id, 'name' => 'Vendor', 'maker_id' => $maker, 'booth' => $booth, 'status' => $status]);
    }

    $this->actingAs($this->owner)->get($this->hq)->assertOk()
        ->assertSeeText('Independent makers registered')->assertSeeText('Unverified')->assertSeeText('Check availability')
        ->assertDontSee($owner->email)->assertDontSee($inactive->email)->assertDontSeeText('Carolina Barrel Co. referrals')
        ->assertViewHas('participation', ['registered' => 2, 'approved' => 1, 'organizers' => 1,
            'markets' => 1, 'applications' => 1, 'booths' => 2, 'published' => 1, 'purchasable' => null]);
    $settings->update(['checkout_enabled' => false]);
    $this->get($this->hq)->assertOk()->assertViewHas('participation', fn ($data) => $data['purchasable'] === 0);

    $settings->update(['checkout_enabled' => true]);
    config(['marketplace.checkout_provider' => 'everbranch', 'marketplace.stripe_platform.pilot_buyer_ids' => (string) $owner->id]);
    $tenant = Tenant::create(['name' => 'Market', 'slug' => 'market-hq-test']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Market', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->get($this->hq)->assertForbidden();
    $this->owner->tenants()->attach($tenant, ['role' => 'admin', 'membership_active' => true]);
    $response = $this->get($this->hq)->assertOk()->assertSeeText('Carolina Barrel Co. referrals')
        ->assertSee(route('marketplace.operator.referrals'))->assertViewHas('participation', fn ($data) => $data['purchasable'] === 0);
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
});

it('counts retained fulfilled orders and recorded marketplace commissions without attributing processing or test activity', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 16:00:00 UTC'));
    $member = Identity::create(['email' => 'member@example.test', 'active' => true]);
    $buy = function (int $days, array $changes = [], array $line = []) use ($member) {
        $at = now()->subDays($days);
        $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'provider_order_gid' => (string) Str::uuid(),
            'session_hash' => Str::random(32), 'group_key' => 'shipping', 'status' => 'paid', 'paid_at' => $at, 'expires_at' => $at,
            'snapshot' => ['lines' => [['listing_id' => 1, 'maker_id' => $this->shop->id, 'price_cents' => 1200,
                'quantity' => 1, 'maker_total_cents' => 1040, 'fees' => ['marketplace_cents' => 96, 'processing_cents' => 64, 'sold_item_cents' => 0]]]]]);
        $order = Order::create(['checkout_id' => $checkout->id, 'provider_order_gid' => $checkout->provider_order_gid,
            'number' => '#'.$checkout->id, 'customer' => ['email' => $member->email], 'email_hash' => hash('sha256', $member->email),
            'identity_id' => $member->id, 'group_key' => 'shipping', 'merchandise_cents' => 1200, 'total_cents' => 1170,
            'tax_cents' => 70, 'discount_cents' => 100, 'test_mode' => false, 'created_at' => $at, 'shipping_allocated_at' => $at, ...$changes]);
        $order->lines()->create(['listing_id' => 1, 'maker_id' => $this->shop->id, 'provider_line_gid' => 'item',
            'title' => 'Cup', 'quantity' => 1, 'unit_price_cents' => 1200, 'discount_cents' => 100, 'rate_id' => 1,
            'maker_unit_cents' => 1040, 'maker_total_cents' => 1040, 'fulfillment_status' => 'fulfilled', 'fulfilled_at' => $at, ...$line]);

        return $checkout;
    };
    $first = $buy(1);
    $buy(1);
    $buy(2, ['test_mode' => true]);
    $buy(2, ['review_required' => true]);
    $buy(3, ['status' => 'refunded'], ['refunded_quantity' => 1]);
    $buy(4, [], ['fulfillment_status' => 'ready', 'fulfilled_at' => null]);
    $older = $buy(12);
    Operation::create(['uuid' => (string) Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => $this->shop->id,
        'status' => 'receivable', 'payload' => [], 'result' => ['test' => false, 'fee_cents' => 455, 'merchandise_cents' => 7000]]);
    $this->actingAs($this->owner)->get($this->hq.'?days=7')->assertOk()->assertDontSee($member->email)
        ->assertSeeText('$1.92')->assertSeeText('Paid promotional videos')->assertSeeText('Unclassified')
        ->assertSeeText('Offers paused')->assertDontSee('#promo-video')
        ->assertViewHas('earnings', fn ($data) => $data['orders'] === 4 && $data['fulfilled'] === 2
            && $data['refundedOrders'] === 1 && $data['merchandise'] === 4800 && $data['repeat'] === 0
            && $data['commission'] === 192 && $data['hosted'] === 455 && $data['sales'] === 3300 && $data['held'] === 1);
    $this->get($this->hq)->assertOk()->assertViewHas('earnings', fn ($data) => $data['repeat'] === 1 && $data['commission'] === 288);
    $snapshot = $older->snapshot;
    $older->update(['snapshot' => $snapshot + ['pilot_review_scope' => 'fixture']]);
    $this->get($this->hq)->assertOk()->assertViewHas('earnings', fn ($data) => $data['repeat'] === 0 && $data['commission'] === 288);
    $older->update(['snapshot' => $snapshot]);
    $first->update(['snapshot' => ['lines' => []]]);
    config(['marketplace.stripe_platform.pilot_buyer_ids' => (string) $member->id]);
    $this->get($this->hq)->assertOk()->assertViewHas('earnings', fn ($data) => $data['repeat'] === 0
        && $data['commission'] === null && $data['missingFees'] === 1);
    config(['marketplace.stripe_platform.pilot_buyer_ids' => null]);
    $this->shop->memberships()->create(['role' => 'owner', 'active' => true, 'identity_id' => $member->id]);
    $this->get($this->hq)->assertOk()->assertViewHas('earnings', fn ($data) => $data['repeat'] === 0);
    $snapshot['lines'][0]['fees']['processing_cents'] = 63;
    $first->update(['snapshot' => $snapshot]);
    $this->get($this->hq)->assertOk()->assertViewHas('earnings', fn ($data) => $data['commission'] === null);
    $first->order->lines->sole()->returns()->create(['request_key' => (string) Str::uuid(),
        'status' => 'requested', 'quantity' => 1, 'buyer_message' => 'Private fixture request']);
    $this->get($this->hq)->assertOk()->assertDontSee('Private fixture request')
        ->assertViewHas('earnings', fn ($data) => $data['fulfilled'] === 2 && $data['commission'] === 192);
});

it('excludes unresolved provider, shipping and dispute holds and keeps missing costs separate from a verified zero', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 16:00:00 UTC'));
    $example = function (int $n, array $changes = []) {
        $order = Order::create([
            'checkout_id' => $n, 'provider_order_gid' => 'order'.$n, 'number' => '#'.$n,
            'customer' => ['email' => 'qa@test.test'], 'email_hash' => hash('sha256', 'qa@test.test'),
            'group_key' => 'shipping', 'merchandise_cents' => 6000, 'total_cents' => 6000,
            'currency' => 'USD', 'status' => 'paid', 'test_mode' => false,
            'processing_cost_cents' => 100, 'shipping_allocated_at' => now(), ...$changes,
        ]);

        return $order->lines()->create([
            'maker_id' => $this->shop->id, 'listing_id' => $n, 'provider_line_gid' => 'L'.$n, 'title' => 'Piece '.$n,
            'quantity' => 2, 'refunded_quantity' => 1, 'unit_price_cents' => 3000, 'maker_unit_cents' => 2600, 'rate_id' => 1,
        ]);
    };
    $example(1, ['shipping_allocated_at' => null]);
    $example(2, ['shipping_refunds' => ['r1' => ['status' => 'review', 'amount_cents' => 400]]]);
    $example(3, ['fulfillment_details' => ['stripe_disputes' => ['open']]]);
    $pending = $example(4);
    Operation::create(['uuid' => (string) Illuminate\Support\Str::uuid(), 'kind' => 'paypal_refund',
        'subject_id' => $pending->id, 'status' => 'unknown', 'payload' => []]);
    $unposted = $example(5);
    Operation::create(['uuid' => (string) Illuminate\Support\Str::uuid(), 'kind' => 'native_refund',
        'subject_id' => $unposted->id, 'status' => 'completed', 'payload' => [], 'result' => ['status' => 'succeeded', 'id' => 'ref_5']]);
    $pickup = $example(6, ['group_key' => 'pickup:1', 'processing_cost_cents' => null]);
    $pickup->eventPickup()->create(['market_id' => 1, 'organizer_assignment_id' => 1, 'organizer_identity_id' => 1, 'status' => 'collected',
        'terms' => ['organizer_total_cents' => 120], 'organizer_accrued_cents' => 60, 'reminder_at' => now()->subDay(), 'resolve_at' => now()->addDay(), 'collected_at' => now()]);
    $example(7, ['created_at' => now()->subDays(12), 'processing_cost_cents' => 0, 'shipping_subsidy_cents' => 20,
        'shipping_refunds' => ['r2' => ['status' => 'allocated', 'amount_cents' => 200, 'platform_cost_cents' => 80]]]);

    $report = app(MarketplaceHq::class);
    $week = $report->earnings(CarbonImmutable::now()->subDays(7), CarbonImmutable::now());
    expect($week['orders'])->toBe(1)->and($week['held'])->toBe(5)->and($week['unknown'])->toBe(1)
        ->and($week['organizer'])->toBe(60)->and($week['contribution'])->toBe(340)
        ->and($week['products']->pluck('title')->all())->toBe(['Piece 6']);
    $this->actingAs($this->owner)->get($this->hq.'?days=7')->assertOk()->assertSee('$3.40')->assertSee('Unavailable')->assertDontSee('Piece 7');
    foreach ([30, 90, 365] as $days) {
        $this->get($this->hq.'?days='.$days)->assertOk()->assertSee('Piece 7')->assertSee('$6.40')
            ->assertViewHas('earnings', fn (array $data) => $data['orders'] === 2 && $data['unknown'] === 1 && $data['shipping'] === 100 && array_sum(array_column($data['trend'], 'kept')) === $data['contribution'] && array_sum(array_column($data['trend'], 'net')) === $data['sales']);
    }
});
