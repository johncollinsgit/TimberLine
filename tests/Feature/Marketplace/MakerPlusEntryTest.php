<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\User;
use App\Services\Marketplace\MemberAuthenticator;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\PilotPolicy;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->host = 'https://marketsandmakers.test';
    $this->entry = $this->host.'/maker-plus';
    $this->signIn = $this->entry.'/sign-in';
    $this->member = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->shop = function (string $name, string $status = 'approved', string $role = 'owner') {
        $maker = Maker::create(['name' => $name, 'slug' => Str::slug($name), 'city' => 'Greenville', 'story' => 'Stoneware', 'status' => $status]);
        $this->member->memberships()->create(['maker_id' => $maker->id, 'role' => $role, 'active' => true]);

        return $maker;
    };
    $this->credentials = ['email' => $this->member->email, 'password' => 'fictional maker password', 'role' => 'maker'];
});

afterEach(function () {
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->assertDatabaseCount('maker_plus_subscriptions', 0);
    Http::assertNothingSent();
});

test('the fee guide links to the public offer without selecting a shop or preparing a login', function () {
    config(['marketplace.applications' => true, 'marketplace_applications.ai_key' => null]);
    $this->get($this->entry)->assertOk()->assertSeeText('Reuse answers on links and PDFs')->assertDontSeeText('AI application assistant');
    config(['marketplace_applications.ai_key' => 'fake-mapper-fixture']);
    foreach (['/seller-fees', '/sell'] as $path) {
        $this->get($this->host.$path)->assertOk()->assertSee('href="'.$this->entry.'"', false)->assertSee('Explore Maker Plus')
            ->assertSeeText('$8 per shop per month, plus applicable tax')->assertSeeText('AI application assistant')->assertSeeText('No trial.');
    }
    $page = $this->get($this->entry.'?maker=1&return_to=https://unrelated.test')->assertOk()
        ->assertSeeText('Plus signup is paused')->assertDontSeeText('Start before shop approval.')
        ->assertDontSee('data-plus-sample', false)->assertDontSee('data-plus-markets', false)
        ->assertSeeText('$8 per shop per month, plus applicable tax')->assertSeeText('AI application assistant')
        ->assertSeeText('No trial.')->assertDontSeeText('free for')
        ->assertDontSee('No card or automatic charge.')->assertSee('action="'.$this->signIn.'"', false)
        ->assertDontSee('unrelated.test')->assertDontSee('/plus/start')->assertDontSee('/plus/checkout')
        ->assertSessionMissing(MemberSession::MAKER_PLUS_RETURN);
    expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
    PilotPolicy::publish(['plus_cents' => 625, 'trial_days' => 21], 1, User::factory()->create());
    $this->get($this->entry)->assertOk()->assertSeeText('$6.25 per shop per month, plus applicable tax')->assertDontSeeText('free for 21 days');
});

test('without sign-in proof the chooser only shows approved shops the current member still owns', function () {
    $first = ($this->shop)('River Studio');
    $second = ($this->shop)('Blue Glass');
    ($this->shop)('Pending Studio', 'pending');
    ($this->shop)('Staff Studio', 'approved', 'staff');
    ($this->shop)('Paused Studio', 'paused');
    $this->withSession(['marketplace_identity' => $this->member->id]);
    $url = fn (Maker $shop) => $this->host.'/maker/'.$shop->id.'/upcoming-markets';
    $page = $this->get($this->entry.'?id='.$first->id)->assertOk()
        ->assertSeeInOrder([$url($second), 'Blue Glass', 'Open Maker Plus', $url($first), 'River Studio', 'Open Maker Plus'])
        ->assertDontSee('Pending Studio')->assertDontSee('Staff Studio')->assertDontSee('Paused Studio')
        ->assertDontSee('/plus/start')->assertDontSee('/plus/checkout');
    expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->member->memberships()->where('maker_id', $first->id)->update(['active' => false]);
    $redirect = $this->get($this->entry.'?id='.$first->id)->assertRedirect($url($second));
    expect($redirect->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->post($this->signIn)->assertRedirect($this->entry)->assertSessionMissing(MemberSession::MAKER_PLUS_RETURN);
    $this->get($url($first))->assertNotFound();
    $second->update(['status' => 'pending']);
    $this->get($this->entry)->assertOk()->assertSee('Review shop setup')->assertDontSee('Open Maker Plus');
});

test('the verified shop chooser includes pending owners but excludes staff, unbilled suspensions and previews', function () {
    ($this->shop)('River Studio');
    ($this->shop)('Pending Studio', 'pending');
    ($this->shop)('Suspended Studio', 'suspended');
    ($this->shop)('Staff Studio', 'pending', 'staff');
    $this->withSession(['marketplace_identity' => $this->member->id, 'marketplace_authenticated_at' => now()->timestamp])
        ->get($this->entry)->assertOk()->assertSee('Pending Studio')->assertSee('River Studio')
        ->assertDontSee('Staff Studio')->assertDontSee('Suspended Studio');
    $this->withSession(['marketplace_preview' => true])->get($this->entry)->assertRedirect();
});

test('staff and shoppers may set up their own shop without seeing another shop’s workspace', function () {
    $staff = ($this->shop)('Staff Studio', 'approved', 'staff');
    $this->withSession(['marketplace_identity' => $this->member->id])->get($this->entry)->assertOk()
        ->assertSee('Open a free shop')->assertSee($this->host.'/sell')->assertDontSee('Staff Studio')->assertDontSee('Open Maker Plus');
    $this->get($this->host.'/maker/'.$staff->id.'/upcoming-markets')->assertNotFound();
    $this->member->update(['active' => false]);
    $this->get($this->entry)->assertOk()->assertSee('Sign in as a maker')->assertDontSee('Staff Studio');
});

test('the same browser returns once to the fixed entry after email sign-in and rechecks access', function () {
    $shop = ($this->shop)('River Studio');
    $this->post($this->signIn, ['return_to' => 'https://unrelated.test', 'maker' => 99])
        ->assertRedirect($this->host.'/account?role=maker')->assertSessionHas(MemberSession::MAKER_PLUS_RETURN);
    $this->post($this->host.'/account/link', ['entry' => 'signin', 'role' => 'maker', 'email' => $this->member->email]);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)
        ->assertRedirect($this->entry)->assertSessionMissing(MemberSession::MAKER_PLUS_RETURN);
    $this->get($this->entry)->assertRedirect($this->host.'/maker/'.$shop->id.'/upcoming-markets');
    $this->member->memberships()->update(['active' => false]);
    $this->get($this->entry)->assertOk()->assertSee('Open a free shop')->assertDontSee($shop->name);
});

test('the Plus destination survives a required second factor without bypassing it', function () {
    $this->freezeTime();
    $secret = app(MemberAuthenticator::class)->newSecret();
    IdentityFactor::create(['identity_id' => $this->member->id, 'version' => 1, 'secret' => $secret,
        'password_hash' => Hash::make($this->credentials['password'])]);
    $this->post($this->signIn)->assertRedirect();
    $this->post($this->host.'/account/password', $this->credentials)->assertRedirect($this->host.'/account/challenge')
        ->assertSessionMissing(MemberSession::MAKER_PLUS_RETURN)->assertSessionMissing('marketplace_identity');
    $this->post($this->host.'/account/challenge', [
        'authenticator_code' => app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30)),
        'next' => 'https://unrelated.test',
    ])->assertRedirect($this->entry)->assertSessionMissing('marketplace_challenge');
});

test('an expired Plus request and explicit sign-in destinations keep the existing route', function (string $flow) {
    $shop = ($this->shop)('River Studio');
    $desk = $this->host.'/maker/'.$shop->id;
    $data = $this->credentials;
    $expected = $desk;
    IdentityFactor::create(['identity_id' => $this->member->id, 'version' => 1, 'password_hash' => Hash::make($data['password'])]);
    $this->post($this->signIn)->assertRedirect();
    if ($flow === 'expired') {
        $this->travel(16)->minutes();
    } elseif ($flow === 'shop') {
        $data['maker'] = $shop->slug;
    } elseif ($flow === 'orders') {
        $expected = $desk.'?tab=orders&detail=line-7';
        $this->get($expected)->assertRedirect();
    } elseif ($flow === 'invite') {
        $this->get($this->host.'/join/maker?via=invite')->assertOk();
    } elseif ($flow === 'shopper') {
        $data['role'] = 'customer';
        $data['return_to'] = 'orders';
        $expected = $this->host.'/account/orders';
    }
    $this->post($this->host.'/account/password', $data)->assertRedirect($expected)->assertSessionMissing(MemberSession::MAKER_PLUS_RETURN);
})->with(['expired', 'shop', 'orders', 'invite', 'shopper']);
