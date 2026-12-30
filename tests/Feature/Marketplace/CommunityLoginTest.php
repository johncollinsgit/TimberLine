<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\LoginLink;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;

beforeEach(function () {
    $this->site = 'https://marketsandmakers.test';
    $this->googleReturn = 'https://app.theeverbranch.test/auth/google/callback';
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test', 'services.google.client_id' => 'fixture',
        'services.google.client_secret' => 'fixture', 'services.google.redirect' => $this->googleReturn,
        'marketplace.google' => ['direct' => false],
        'marketplace.studio_meta.id' => 'fixture', 'marketplace.studio_meta.secret' => 'fixture']);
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
    Mail::fake();
    $this->withoutVite();
});

test('maker submissions and organizer claims have separate limits on a shared market network', function () {
    $member = Identity::create(['email' => 'market-desk@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $member->id]);

    // Validation errors count against their own action, even before a record is saved.
    foreach (range(1, 5) as $attempt) {
        $this->postJson($this->site.'/sell')->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson($this->site.'/organizer/setup')->assertUnprocessable()->assertJsonValidationErrors('context');
    }
    $this->postJson($this->site.'/sell')->assertTooManyRequests()->assertHeader('Retry-After');
    foreach (range(6, 8) as $attempt) {
        $this->postJson($this->site.'/organizer/setup')->assertUnprocessable();
    }
    $this->postJson($this->site.'/organizer/setup')->assertTooManyRequests()->assertHeader('Retry-After');
    $this->travel(61)->minutes();
    $this->postJson($this->site.'/sell')->assertUnprocessable();
    $this->postJson($this->site.'/organizer/setup')->assertUnprocessable();
});

test('all twelve guests admitted on market Wi-Fi can finish signup and submit their own forms', function () {
    $password = 'example signup password';
    foreach (range(1, 12) as $i) {
        $this->flushSession();
        $path = $i % 2 ? 'maker' : 'organizer';
        $email = "invite-{$i}@example.test";
        $this->post($this->site.'/join/'.$path, ['email' => $email])->assertRedirect();
        $link = Mail::sent(MarketplaceSignInMail::class)->last()->signInUrl;
        $this->post($link)->assertRedirect($this->site.'/account/set-password');
        $this->post($this->site.'/account/set-password', ['password' => $password, 'password_confirmation' => $password])
            ->assertRedirect($this->site.($path === 'maker' ? '/sell' : '/organizer'))
            ->assertSessionHas('marketplace_identity', Identity::where('email', $email)->sole()->id);

        // Each form must reach validation, even when another member used it a moment ago.
        $this->postJson($this->site.'/sell')->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson($this->site.'/organizer/setup')->assertUnprocessable()->assertJsonValidationErrors('context');
        $this->postJson($this->site.'/organizer/date-requests')->assertUnprocessable()->assertJsonValidationErrors('starts_at');
    }
    Mail::assertSentCount(12);
});

test('invalid email confirmations stay limited on a shared network', function () {
    foreach (range(1, 10) as $i) {
        $this->post($this->site.'/account/verify/missing-'.$i)->assertNotFound();
    }
    $this->post($this->site.'/account/verify/missing-next')->assertTooManyRequests()->assertHeader('Retry-After');
    $this->travel(61)->seconds();
    $this->post($this->site.'/account/verify/missing-next')->assertNotFound();
});

test('distinct people can join from the same market network with a bounded signup allowance', function () {
    $maker = $this->site.'/join/maker';
    $organizer = $this->site.'/join/organizer';
    foreach (range(1, 12) as $person) {
        $this->post($person === 1 ? $organizer : $maker, ['email' => "table-{$person}@example.test"])->assertRedirect();
    }
    $this->post($maker, ['email' => 'extra-table@example.test'])->assertTooManyRequests()
        ->assertHeader('Retry-After')->assertHeader('Cache-Control', 'no-store, private')
        ->assertSeeText('This network has reached its link limit.')->assertSee($maker)->assertSeeText('Back to sign-up');

    Mail::assertSentCount(12);
    expect(LoginLink::count())->toBe(12);

    $this->travel(11)->minutes();
    $this->post($maker, ['email' => 'extra-table@example.test'])->assertRedirect();
    Mail::assertSentCount(13);
});

test('sign-in and sign-up share one retry allowance per normalized email address', function () {
    $email = 'maker-retry@example.test';
    Identity::create(['email' => $email, 'active' => true]);
    $maker = $this->site.'/join/maker';
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->post($maker, ['email' => strtoupper($email)])->assertRedirect();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])->post($this->site.'/account/link', ['email' => $email, 'entry' => 'signin'])->assertRedirect();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.12'])->post($maker, ['email' => $email])->assertRedirect();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.13'])->post($maker, ['email' => ' '.$email.' '])->assertTooManyRequests()
        ->assertSeeText('Check your inbox for the latest link.')->assertSee($maker);

    Mail::assertSentCount(3);
    expect(LoginLink::where('email', $email)->count())->toBe(3);
    $this->post($maker, ['email' => 'different-maker@example.test'])->assertRedirect();
    Mail::assertSentCount(4);
});

test('community providers reuse the registered callback and link a confirmed inbox once', function (string $provider) {
    $email = 'local-maker@example.test';
    $subject = '302941';
    $responses = [];
    foreach ([1, 2, 3, 4] as $visit) {
        $responses[] = new Response(200, [], json_encode(['access_token' => 'fixture-access']));
        $responses[] = new Response(200, [], json_encode($provider === 'facebook' ? ['id' => $subject] : ['id' => $subject, 'sub' => $subject, 'name' => 'Maker', 'email' => $email]));
    }
    $http = new Client(['handler' => HandlerStack::create(new MockHandler($responses))]);
    Socialite::shouldReceive('buildProvider')->andReturnUsing(fn ($class, $config) => (new $class(request(), $config['client_id'], $config['client_secret'], $config['redirect']))->setHttpClient($http));
    $this->get($this->site.'/account')->assertSee('Sign in with Google')->assertSee('Sign in with Facebook');
    $visit = function (array $intent = ['role' => 'maker']) use ($provider) {
        $start = $this->post($this->site.'/account/auth/'.$provider, $intent)->assertRedirect();
        parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);
        $registered = $provider === 'google' ? $this->googleReturn : $this->site.'/studio-auth/meta/callback';
        expect($query['redirect_uri'])->toBe($registered);
        if ($provider === 'google') {
            expect($query['state'])->toStartWith('mm.')->and($query['code_challenge_method'])->toBe('S256')
                ->and($query['prompt'])->toBe('select_account');
        } else {
            expect($query['scope'])->toBe('public_profile');
        }
        $params = ['state' => $query['state'], 'code' => 'fixture-code'];
        $forward = $this->get($registered.'?'.http_build_query($params))->assertRedirect();
        $url = $this->site.'/account/auth/'.$provider.'/callback?'.http_build_query($params);
        $forward->assertRedirect($url);

        return $this->get($url);
    };
    $first = $visit()->assertSessionMissing('marketplace_identity');
    if ($provider === 'facebook') {
        $form = $this->site.'/account/facebook/email';
        $first->assertRedirect($form);
        $this->get($form)->assertOk()->assertSee('Send confirmation link');
        $this->post($form, ['email' => 'invalid'])->assertSessionHasErrors('email');
        $this->post($form, ['email' => $email, 'role' => 'customer', 'subject' => 'ignored'])->assertRedirect('/account');
        $this->post($form, ['email' => $email])->assertRedirect($this->site.'/account');
    } else {
        $first->assertRedirect('/account');
    }
    expect(DB::table('marketplace_social_logins')->count())->toBe(0);
    $mail = Mail::sent(MarketplaceSignInMail::class)->sole();
    $this->get($mail->signInUrl)->assertOk()->assertSee('Connect '.ucfirst($provider).' and sign in');
    $this->post($mail->signInUrl)->assertRedirect($this->site.'/sell');
    $identity = Identity::where('email', $email)->firstOrFail();
    $this->assertDatabaseHas('marketplace_social_logins', ['provider' => $provider, 'subject' => $subject, 'identity_id' => $identity->id]);
    $this->post($this->site.'/account/logout');
    $claimIntent = ['role' => 'market', 'claim_market' => 42];
    $visit()->assertRedirect($this->site.'/sell')->assertSessionHas('marketplace_identity', $identity->id);
    $this->post($this->site.'/account/logout');
    $visit($claimIntent)->assertRedirect($this->site.'/organizer/setup?claim_market=42')->assertSessionHas('marketplace_identity', $identity->id);
    $this->post($this->site.'/account/logout');
    IdentityFactor::create(['identity_id' => $identity->id, 'secret' => 'fixture-secret', 'version' => 1]);
    $visit($claimIntent)->assertRedirect($this->site.'/account/challenge')->assertSessionMissing('marketplace_identity')
        ->assertSessionHas('marketplace_challenge.destination.claim_market', 42);
    Mail::assertSentCount(1);
})->with(['google', 'facebook']);

test('direct Google sign-in honors a linked owner’s requested shop or browser Home without an Everbranch return', function (bool $dedicated, bool $returning) {
    config(['marketplace.google.direct' => true]);
    if ($dedicated) {
        config(['marketplace.google.client_id' => 'market-client', 'marketplace.google.client_secret' => 'market-secret']);
    }
    $callback = $this->site.'/account/auth/google/callback';
    $client = $dedicated ? 'market-client' : 'fixture';
    $email = 'market-owner@example.test';
    $owner = Identity::create(['email' => $email, 'active' => true]);
    $maker = \App\Models\Marketplace\Maker::create(['slug' => 'test-shop', 'name' => 'Test Shop', 'city' => 'Greenville', 'story' => 'Pottery', 'status' => 'approved']);
    $owner->memberships()->create(['maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
    DB::table('marketplace_social_logins')->insert(['provider' => 'google', 'subject' => '30894', 'identity_id' => $owner->id]);
    $http = new Client(['handler' => HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode(['access_token' => 'fixture-access'])),
        new Response(200, [], json_encode(['sub' => '30894', 'email' => $email])),
    ]))]);
    Socialite::shouldReceive('buildProvider')->twice()->andReturnUsing(function ($class, $config) use ($http, $callback, $client, $dedicated) {
        expect($config['client_id'])->toBe($client)->and($config['client_secret'])->toBe($dedicated ? 'market-secret' : 'fixture')
            ->and($config['redirect'])->toBe($callback);

        return (new $class(request(), $config['client_id'], $config['client_secret'], $config['redirect']))->setHttpClient($http);
    });
    if ($returning) {
        $choice = $this->withSession(['marketplace_identity' => $owner->id])->post($this->site.'/account/home', ['role' => 'customer'])
            ->assertRedirect($this->site.'/stories');
        $cookie = collect($choice->headers->getCookies())->sole(fn ($cookie) => str_starts_with($cookie->getName(), 'mm_home_'));
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->post($this->site.'/account/logout');
    }
    $start = $this->get($this->site.'/account/auth/google?entry=signin'.($returning ? '' : '&role=maker'))->assertRedirect();
    parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query['redirect_uri'])->toBe($callback)->and($query['client_id'])->toBe($client)
        ->and($query['code_challenge_method'])->toBe('S256')->and($query['state'])->toStartWith('mm.')
        ->and(config('services.google.redirect'))->toBe($this->googleReturn);
    $this->get($callback.'?'.http_build_query(['state' => $query['state'], 'code' => 'fixture-code']))
        ->assertRedirect($this->site.($returning ? '/stories' : '/maker/'.$maker->id))->assertSessionHas('marketplace_identity', $owner->id)
        ->assertSessionMissing('marketplace_oauth');
    $this->assertGuest();
    Mail::assertNothingSent();
})->with([[false, false], [true, false], [true, true]]);

test('a partial marketplace Google credential never borrows from the staff client', function (string $field) {
    config(['marketplace.google.direct' => true, 'marketplace.google.'.$field => 'market-only']);
    $this->get($this->site.'/account?role=maker')->assertOk()->assertDontSee('Sign in with Google')->assertSee('Forgot password?');
    $this->get($this->site.'/account/auth/google?entry=signin&role=maker')->assertNotFound()->assertSessionMissing('marketplace_oauth');
})->with(['client_id', 'client_secret']);

test('cancelled maker Google sign-in keeps maker recovery links and ignores callback destinations', function () {
    $start = $this->site.'/account/auth/google';
    $account = $this->site.'/account?role=maker&maker=modern-forestry-nmeiji';
    $this->get($start.'?entry=signin&role=maker&maker=modern-forestry-nmeiji')->assertRedirect();
    $this->get($start.'/callback?error=access_denied&role=market&maker=other&claim_market=42&next=https://unrelated.test')
        ->assertRedirect($account)->assertSessionMissing('marketplace_identity');
    $this->get($account)->assertOk()
        ->assertSee($account.'&access=email')
        ->assertSee($account.'&access=reset')
        ->assertSee($start.'?role=maker&maker=modern-forestry-nmeiji&entry=signin');
    Mail::assertNothingSent();
});

test('unlinked Google still requires email proof and returns a multi-shop owner to the requested shop', function () {
    $identity = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    foreach (['shop-one', 'shop-two', 'modern-forestry-nmeiji'] as $slug) {
        $maker = \App\Models\Marketplace\Maker::create(['name' => $slug, 'slug' => $slug, 'status' => 'approved', 'city' => 'Greenville', 'story' => 'Candles']);
        $identity->memberships()->create(['maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
    }
    $http = new Client(['handler' => HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode(['access_token' => 'fixture-access'])),
        new Response(200, [], json_encode(['sub' => '30945', 'email' => $identity->email])),
    ]))]);
    Socialite::shouldReceive('buildProvider')->andReturnUsing(fn ($class, $config) => (new $class(request(), $config['client_id'], $config['client_secret'], $config['redirect']))->setHttpClient($http));
    $start = $this->site.'/account/auth/google';
    $intent = 'role=maker&maker=modern-forestry-nmeiji';
    $result = $this->get($start.'?'.$intent.'&entry=signin')->assertRedirect();
    parse_str(parse_url($result->headers->get('Location'), PHP_URL_QUERY), $query);
    $this->get($start.'/callback?'.http_build_query(['state' => $query['state'], 'code' => 'fixture-code']))
        ->assertRedirect($this->site.'/account?'.$intent)->assertSessionMissing('marketplace_identity');
    $this->assertDatabaseCount('marketplace_social_logins', 0);
    $url = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    $this->get($url)->assertSee('Connect Google and sign in')->assertSee('name="maker" value="'.$maker->slug.'"', false);
    $this->post($url)->assertRedirect($this->site.'/maker/'.$maker->id)->assertSessionHas('marketplace_identity', $identity->id);
    $this->assertDatabaseHas('marketplace_social_logins', ['provider' => 'google', 'subject' => '30945', 'identity_id' => $identity->id]);
});

test('new members choose a workspace for email and either social provider before credentials are issued', function () {
    $this->get($this->site.'/join')->assertOk()->assertSee('What brings you here?')->assertDontSee('required checked', false);
    $this->post($this->site.'/account/link', ['email' => 'undecided@example.test'])->assertSessionHasErrors('role');
    foreach (['google', 'facebook'] as $provider) {
        $choice = $this->site.'/join?'.http_build_query(['provider' => $provider, 'maker' => 'example-maker', 'follow' => '1']);
        $this->get($this->site.'/account/auth/'.$provider.'?maker=example-maker&follow=1')
            ->assertRedirect($choice)->assertSessionMissing('marketplace_oauth');
        $this->get($choice)->assertOk()->assertSee('Continue with '.ucfirst($provider))
            ->assertSee('Sign up with '.ucfirst($provider))->assertDontSee('Email me a link to join');
    }
    Mail::assertNothingSent();
});

test('Facebook maker and organizer signup explicitly request the basic profile only', function (string $path) {
    $response = $this->post($this->site.'/join/'.$path.'/auth/facebook')->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query['scope'])->toBe('public_profile');
    expect($query['redirect_uri'])->toBe($this->site.'/studio-auth/meta/callback');
})->with(['maker', 'organizer']);

test('an old Google callback cannot spend a later maker signup, even across the shared callback', function () {
    $email = 'maker@example.test';
    $http = new Client(['handler' => HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode(['access_token' => 'fixture-access'])),
        new Response(200, [], json_encode(['sub' => '30894', 'email' => $email])),
    ]))]);
    Socialite::shouldReceive('buildProvider')->andReturnUsing(fn ($class, $config) => (new $class(request(), $config['client_id'], $config['client_secret'], $config['redirect']))->setHttpClient($http));
    $start = $this->site.'/join/maker/auth/google';
    $states = [];
    foreach ([31, 42] as $market) {
        $response = $this->post($start, ['market' => $market])->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $states[] = $query['state'];
    }
    $return = function ($state) {
        $relay = $this->get($this->googleReturn.'?'.http_build_query(['state' => $state, 'code' => '4/fixture', 'role' => 'market']))->assertRedirect();

        return $this->get($relay->headers->get('Location'));
    };
    $return($states[0])->assertRedirect($this->site.'/join/maker?market=42')
        ->assertSessionHas('state', $states[1])->assertSessionHas('code_verifier')->assertSessionMissing('marketplace_identity');
    Mail::assertNothingSent();
    $return($states[1])->assertRedirect()->assertSessionMissing('marketplace_oauth')->assertSessionMissing('code_verifier');
    $this->assertDatabaseCount('marketplace_social_logins', 0);
    $url = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    expect($url)->toContain('role=maker', 'market=42');
    $this->get($url)->assertSee('Connect Google and sign in');
    $this->post($url)->assertRedirect()->assertSessionHas('marketplace_identity');
    $this->assertDatabaseHas('marketplace_social_logins', ['provider' => 'google', 'subject' => '30894']);
    Mail::assertSentCount(1);
});

test('a failed Google exchange offers email on maker signup and logs no codes or provider body', function () {
    $http = new Client(['handler' => HandlerStack::create(new MockHandler([
        new Response(400, [], json_encode(['error' => 'invalid_grant', 'error_description' => 'sensitive details'])),
    ]))]);
    Socialite::shouldReceive('buildProvider')->andReturnUsing(fn ($class, $config) => (new $class(request(), $config['client_id'], $config['client_secret'], $config['redirect']))->setHttpClient($http));
    $join = $this->site.'/join/maker';
    $start = $this->post($join.'/auth/google', ['market' => 42])->assertRedirect();
    parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);
    \Illuminate\Support\Facades\Log::spy();
    $this->get($this->site.'/account/auth/google/callback?'.http_build_query(['state' => $query['state'], 'code' => 'sensitive code', 'market' => 99]))
        ->assertRedirect($join.'?market=42')->assertSessionMissing('marketplace_identity')
        ->assertSessionMissing('code_verifier')->assertSessionMissing('marketplace_oauth');
    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->with('marketplace.social_login.failed',
        ['provider' => 'google', 'role' => 'maker', 'reason' => 'exchange_invalid_grant'])->once();
    $this->get($join.'?market=42')->assertOk()->assertSee('Continue with email')
        ->assertSee('name="market" value="42"', false)->assertDontSee('social-login-google')
        ->assertDontSee('sensitive details')->assertDontSee('sensitive code');
    Mail::assertNothingSent();
    $this->post($join, ['email' => 'private@example.test', 'market' => 42, 'maker_guide' => 1])
        ->assertRedirect($this->site.'/sell')->assertSessionHas('maker_link_sent');
    Mail::assertSentCount(1);
});

test('expired or mismatched social state never opens a marketplace session', function () {
    $this->get($this->site.'/account/auth/google?role=customer');
    $this->get($this->site.'/account/auth/google/callback?state=different&code=unused')->assertRedirect($this->site.'/account')->assertSessionMissing('marketplace_identity');
    $this->get($this->site.'/account/auth/facebook?role=market');
    $this->travel(11)->minutes();
    $this->get($this->site.'/account/auth/facebook/callback?state=unused&code=unused')->assertRedirect($this->site.'/account')
        ->assertSessionMissing('marketplace_identity')->assertSessionHas('_old_input.role', 'market');
    Mail::assertNothingSent();
});

test('a link expiring between opening and confirming keeps the workspace on a fresh request', function (string $role, string $landing) {
    $this->freezeTime();
    $email = 'local-pilot@example.test';
    $this->post($this->site.'/account/link', ['email' => $email, 'role' => $role])
        ->assertSessionHas('_old_input.role', $role);
    $mail = Mail::sent(MarketplaceSignInMail::class)->sole();
    $this->get($mail->signInUrl)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    $this->travel(15)->minutes();
    $retry = $this->post($this->site.parse_url($mail->signInUrl, PHP_URL_PATH), ['role' => $role])
        ->assertNotFound()->assertSee('Your sign-in link has expired.')->assertSessionMissing('marketplace_identity')
        ->viewData('retryUrl');
    $this->get($retry)->assertOk()->assertSee('name="role" value="'.$role.'"', false);
    $this->post($this->site.'/account/link', ['email' => $email, 'role' => $role])->assertRedirect();
    $newMail = Mail::sent(MarketplaceSignInMail::class)->last();
    expect($newMail->signInUrl)->not->toBe($mail->signInUrl);
    $this->get($newMail->signInUrl)->assertOk();
    $this->post($newMail->signInUrl)->assertRedirect($landing);
    $this->post($this->site.'/account/logout');
    foreach (['get', 'post'] as $method) {
        $this->{$method}($newMail->signInUrl)->assertNotFound()->assertSee('This sign-in link was already used.')
            ->assertViewHas('retryUrl', $this->site.'/account?role='.$role)->assertSessionMissing('marketplace_identity');
    }
})->with([['customer', '/account'], ['maker', 'https://marketsandmakers.test/sell'], ['market', 'https://marketsandmakers.test/organizer']]);

test('an unknown link offers a fresh deliberate role choice', function () {
    $retry = $this->get($this->site.'/account/verify/missing?role=maker')->assertNotFound()
        ->assertSee('This sign-in link is unavailable.')->assertSessionMissing('marketplace_identity')->viewData('retryUrl');
    $this->get($retry)->assertOk()->assertDontSee('required checked', false);
    Mail::assertNothingSent();
});

test('retry after a sign-in email delivery failure keeps the selected workspace', function () {
    $email = 'pilot-maker@example.test';
    Mail::shouldReceive('to')->once()->with($email)->andThrow(new RuntimeException('Unavailable'));
    $this->from($this->site.'/join')->post($this->site.'/account/link', ['email' => $email, 'role' => 'maker'])
        ->assertRedirect($this->site.'/join')->assertSessionHasErrors('email')->assertSessionHas('_old_input.role', 'maker');
    $this->get($this->site.'/join')->assertSee('name="role" value="maker"', false);
    $this->assertDatabaseMissing('marketplace_login_links', ['email' => $email]);
});

test('marketplace mail uses the existing sender until its own sender is configured', function () {
    $mail = new MarketplaceSignInMail($this->site.'/account/verify/preview');
    config(['mail.from.address' => 'verified@example.test', 'marketplace-mail.signin_from_address' => null]);
    expect($mail->envelope()->from->address)->toBe('verified@example.test')
        ->and($mail->envelope()->replyTo)->toBe([]);
    config(['marketplace-mail.signin_from_address' => 'signin@marketsandmakers.com']);
    expect($mail->envelope()->from->address)->toBe('signin@marketsandmakers.com')
        ->and($mail->envelope()->replyTo[0]->address)->toBe('signin@marketsandmakers.com');
    $html = $mail->render();
    expect($html)->toContain('Your sign-in link', 'Sign in to Markets &amp; Makers', '15 minutes')
        ->and(substr_count($html, '<a '))->toBe(1)
        ->and(substr_count($html, '<img '))->toBe(2);
});

test('marketplace entry hides staff login and a signed-in staff browser relays only marketplace Google returns', function () {
    foreach (['/account', '/join'] as $path) {
        $this->get($this->site.$path)->assertOk()->assertDontSee('Everbranch team sign-in')->assertDontSee('/marketplace/operations', false);
    }
    $staff = \App\Models\User::factory()->create();
    $this->actingAs($staff);
    $query = http_build_query(['state' => 'mm.fixture', 'error' => 'access_denied']);
    $this->get($this->googleReturn.'?'.$query)
        ->assertRedirect($this->site.'/account/auth/google/callback?'.$query)->assertSessionMissing('marketplace_identity');
    $this->get($this->site.'/account/auth/google/callback?'.$query)->assertRedirect($this->site.'/account')->assertSessionMissing('marketplace_identity');
    $staffReturn = $this->get($this->googleReturn.'?state=ordinary')->assertRedirect()->assertSessionMissing('marketplace_identity');
    expect($staffReturn->headers->get('Location'))->not->toContain('marketsandmakers');
    $this->assertAuthenticatedAs($staff);
});

test('cancelled provider sign-in retries only the stored public organizer destination', function () {
    $start = $this->site.'/account/auth/google';
    $this->post($start, ['role' => 'market', 'claim_market' => '42', 'next' => 'https://unrelated.test'])->assertRedirect();
    $retry = $this->site.'/account?role=market&claim_market=42';
    $this->get($start.'/callback?error=access_denied&claim_market=7&action=propose')
        ->assertRedirect($retry)->assertSessionMissing('marketplace_oauth')->assertSessionMissing('marketplace_identity');
    $this->get($retry)->assertOk()->assertSee('name="claim_market" value="42"', false)->assertDontSee('unrelated.test');
    $this->post($start, ['role' => 'market', 'action' => 'propose'])->assertRedirect();
    $this->get($start.'/callback?error=access_denied')->assertRedirect($this->site.'/account?role=market&action=propose');
    $this->post($start, ['role' => 'customer', 'claim_market' => 42, 'action' => 'propose'])->assertRedirect();
    $this->get($start.'/callback?error=access_denied')->assertRedirect($this->site.'/account');
    Mail::assertNothingSent();
});

test('a guest can return to proposing a date by email without receiving organizer access', function () {
    $proposal = $this->site.'/organizer/setup?action=propose';
    $join = $this->site.'/join?role=market&action=propose';
    $this->get($proposal.'&next=https://unrelated.test')->assertRedirect($join);
    $this->get($join)->assertOk()->assertSee('name="action" value="propose"', false);
    $this->post($this->site.'/account/link', ['email' => 'organizer@example.test', 'role' => 'market', 'action' => 'propose'])->assertRedirect();
    $url = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    parse_str(parse_url($url, PHP_URL_QUERY), $intent);
    $this->get($url)->assertOk()->assertSee('name="action" value="propose"', false);
    $this->post(strtok($url, '?'), $intent)->assertRedirect($proposal);
    $this->get($proposal)->assertOk()->assertSee('Propose a market date');
    $this->assertDatabaseCount('marketplace_market_organizers', 0);
    $this->assertDatabaseCount('marketplace_markets', 0);
});

test('an expired Facebook email step returns to the market without sending a link', function () {
    $this->withSession(['marketplace_facebook_email' => ['subject' => 'fixture', 'intent' => ['role' => 'maker'], 'expires' => now()->timestamp]]);
    $this->post($this->site.'/account/facebook/email', ['email' => 'maker@example.test'])
        ->assertRedirect($this->site.'/account')->assertSessionMissing('marketplace_facebook_email')->assertSessionMissing('marketplace_identity');
    Mail::assertNothingSent();
});

test('email enrollment verifies ownership before setting a market password and preserves the maker destination', function () {
    $email = 'returning-maker@example.test';
    $password = 'my long fictional password';
    $this->get($this->site.'/account')->assertSeeInOrder(['Email address', 'Password', 'Forgot password?', 'Sign in with Google', 'Sign in with Facebook'])
        ->assertDontSee('What brings you here?')->assertDontSee('Everbranch team sign-in');
    $this->get($this->site.'/join')->assertSee('What brings you here?')->assertDontSee('Forgot password?');
    $this->post($this->site.'/account/set-password', ['password' => $password, 'password_confirmation' => $password])->assertRedirect();
    $this->post($this->site.'/account/link', ['email' => $email, 'role' => 'maker', 'entry' => 'signup'])->assertRedirect('/account');
    $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    $this->get($link)->assertSee('name="password_setup"', false);
    $this->post($link)->assertRedirect($this->site.'/account/set-password');
    $this->get($this->site.'/account/set-password')->assertOk()->assertSee('Confirm password');
    $this->post($this->site.'/account/set-password', ['password' => $password, 'password_confirmation' => $password])
        ->assertRedirect($this->site.'/sell');
    $this->post($this->site.'/account/logout');
    $this->post($this->site.'/account/password', ['email' => $email, 'password' => 'wrong'])->assertSessionHasErrors('email')->assertSessionMissing('marketplace_identity');
    $member = Identity::where('email', $email)->sole();
    expect($member->returningRole())->toBe('maker');
    $this->post($this->site.'/account/password', ['email' => $email, 'password' => $password])->assertRedirect($this->site.'/sell');
    $this->post($this->site.'/account/logout');
    $maker = \App\Models\Marketplace\Maker::create(['slug' => 'fixture-clay', 'name' => 'Fixture Clay', 'city' => 'Greenville', 'story' => 'Pottery', 'status' => 'approved']);
    $member->memberships()->create(['maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
    $this->post($this->site.'/account/password', ['email' => strtoupper($email), 'password' => $password])->assertRedirect($this->site.'/maker/'.$maker->id);
    $this->post($this->site.'/account/logout');
    $id = Identity::where('email', $email)->sole()->id;
    IdentityFactor::findOrFail($id)->update(['secret' => 'fixture-secret']);
    $this->post($this->site.'/account/password', ['email' => $email, 'password' => $password])->assertRedirect($this->site.'/account/challenge')->assertSessionMissing('marketplace_identity');
});

test('a passwordless member can reset by email and an unknown address gets the same response', function () {
    $email = 'existing-pilot@example.test';
    $member = Identity::create(['email' => $email, 'active' => true]);
    $input = ['entry' => 'signin', 'password_setup' => 1];
    $status = 'If you have a market account, check your email for your link.';
    $this->post($this->site.'/account/link', [...$input, 'email' => 'unknown@example.test'])->assertSessionHas('status', $status);
    Mail::assertNothingSent();
    $this->post($this->site.'/account/link', [...$input, 'email' => $email])->assertSessionHas('status', $status);
    $url = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    $this->post($url)->assertRedirect($this->site.'/account/set-password');
    $this->post($url)->assertNotFound();
    $pw = 'another long fixture password';
    $this->post($this->site.'/account/set-password', ['password' => $pw, 'password_confirmation' => $pw])->assertRedirect('/account');
    expect(Identity::count())->toBe(1)->and(IdentityFactor::find($member->id)->version)->toBe(1);
    $this->post($this->site.'/account/set-password', ['password' => 'ignored'])->assertRedirect($this->site.'/account?access=reset');
});

test('a maker can apply from the homepage with a single use link and an explicit community promise', function () {
    config(['marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true, 'marketplace.maker_provider_signup' => false]);
    $join = $this->site.'/join/maker';
    $sell = $this->site.'/sell';
    $this->get($this->site.'/')->assertOk()->assertSee('class="mb-start-shop"', false);
    $this->get($join)->assertOk()->assertSee('name="quick_maker" value="1"', false)->assertSee('No password required.');
    $payload = ['email' => 'quick@example.test', 'maker_guide' => '1', 'quick_maker' => '1'];
    $this->post($join, $payload)->assertRedirect($sell);
    $this->get($sell)->assertOk()->assertDontSee('set your password')->assertSee('name="quick_maker"', false);
    $url = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    expect($url)->toContain('quick_maker=1')->not->toContain('password_setup');
    $this->get($url)->assertOk()->assertSee('Confirm sign-in')->assertSee('name="quick_maker"', false);
    expect(LoginLink::sole()->consumed_at)->toBeNull();
    $this->post(strtok($url, '?'), ['role' => 'maker', 'quick_maker' => '1', 'remember_workspace' => '1'])
        ->assertRedirect($sell.'?start=quick')->assertSessionHas('marketplace_authenticated_at');
    $this->get($sell.'?start=quick')->assertOk()->assertSee('Import')->assertSee('Submit application')
        ->assertSee('name="maker_promise"', false)->assertDontSee('Review my page');
    $details = ['name' => 'River Glass', 'story' => 'Blown glass', 'city' => 'Easley', 'quick_maker' => '1'];
    $this->post($sell, $details)->assertSessionHasErrors('maker_promise');
    $this->assertDatabaseMissing('marketplace_makers', ['name' => 'River Glass']);
    $details['maker_promise'] = '1';
    $response = $this->post($sell, $details)->assertSessionHasNoErrors();
    $shop = \App\Models\Marketplace\Maker::where('name', 'River Glass')->sole();
    $response->assertRedirect($this->site.'/maker/'.$shop->id.'/launch');
    expect($shop->status)->toBe('pending');
    $this->post($sell, $details)->assertSessionHasErrors('name');
    expect(\App\Models\Marketplace\Maker::where('name', 'River Glass')->count())->toBe(1);
    $this->post($url)->assertNotFound();

    $this->flushSession();
    $this->post($this->site.'/account/link', ['email' => $payload['email'], 'entry' => 'signin'])->assertRedirect();
    $returnLink = Mail::sent(MarketplaceSignInMail::class)->last()->signInUrl;
    $this->post($returnLink)->assertRedirect($this->site.'/maker/'.$shop->id);
    $this->flushSession();
    $this->post($join, $payload)->assertRedirect($sell);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->last()->signInUrl)
        ->assertRedirect($this->site.'/maker/'.$shop->id);
    expect(Identity::count())->toBe(1);
});

test('guided sign up keeps the maker role through email verification and returns to the same guide', function () {
    $sell = $this->site.'/sell';
    $this->get($sell)->assertSee('data-maker-guide="welcome"', false)->assertSee('Become a Maker');
    $data = ['entry' => 'signup', 'role' => 'maker', 'maker_guide' => 1, 'email' => 'new-maker@example.test'];
    $this->from($sell)->post($this->site.'/account/link', [...$data, 'email' => 'invalid'])->assertSessionHasErrors('email');
    $this->get($sell)->assertSee('data-maker-guide="email"', false);
    $this->post($this->site.'/account/link', $data)->assertRedirect($sell)->assertSessionHas('maker_link_sent');
    Mail::assertSent(MarketplaceSignInMail::class, fn ($mail) => $mail->hasTo($data['email']) && str_contains($mail->signInUrl, 'role=maker') && str_contains($mail->signInUrl, 'password_setup=1'));
    $this->get($sell)->assertSee('data-maker-guide="sent"', false)->assertSee('Check your email.')->assertSee($data['email'])
        ->assertSeeText('Send another link')->assertSeeText('Use a different email');
    $this->post($this->site.'/join/maker', ['maker_guide' => 1, 'email' => $data['email']])
        ->assertRedirect($sell)->assertSessionHas('maker_link_sent');
    Mail::assertSentCount(2);
    $this->get($sell)->assertSeeText('Check your email.');
    $this->get($sell)->assertDontSee($data['email'])->assertSee('data-maker-guide="welcome"', false);
});

test('signup offers an optional role-specific welcome film without autoplay', function (string $path) {
    config(['marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
    }
    $response = $this->get($this->site.'/join/'.$path)->assertOk()
        ->assertSee('data-join-film-open')->assertSee('data-film-src="/images/marketplace/films/welcome-'.$path.'"', false)
        ->assertSee('Back to signup')->assertSee('playsinline controls preload="none"', false);
    foreach (['', '-portrait'] as $format) {
        expect(filesize(public_path("images/marketplace/films/welcome-{$path}{$format}-v1.mp4")))->toBeGreaterThan(10000);
    }
    $this->get($this->site.'/account')->assertDontSee('data-join-film-open');
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $folder = storage_path('framework/testing/marketplace-console');
        Illuminate\Support\Facades\File::ensureDirectoryExists($folder);
        file_put_contents($folder.'/join-film-'.$path.'.html', $response->getContent());
    }
})->with(['shopper', 'organizer']);

test('each signup URL binds its role and link previews use the branded landscape card', function () {
    config(['marketplace.maker_provider_signup' => true]);
    $this->get($this->site.'/join')->assertOk()->assertDontSee('type="radio"', false)
        ->assertSee('Find us between Saturdays')->assertSee($this->site.'/images/marketplace/between-saturdays.jpg');
    foreach (['shopper' => 'customer', 'maker' => 'maker', 'organizer' => 'market'] as $path => $role) {
        $url = $this->site.'/join/'.$path;
        $page = $this->get($url.'?role=market')->assertOk()->assertSee('action="'.$url.'"', false)
            ->assertSee($url.'/auth/google')->assertDontSee('type="radio"', false);
        if ($path === 'maker') {
            $page->assertDontSee('More ways to sign in')->assertSeeInOrder([$url.'/auth/facebook', $url.'/auth/google', 'Continue with email']);
        } else {
            $page->assertSee('More ways to sign in');
        }
        $this->post($url.'/auth/google', ['role' => 'customer'])->assertRedirect()->assertSessionHas('marketplace_oauth.intent.role', $role);
    }
    $this->get($this->site.'/join/staff')->assertNotFound();
});

test('shopper facebook suggestions require email proof and leave existing profile fields intact', function () {
    $url = $this->site.'/join/shopper/auth/facebook';
    $photo = 'https://static.xx.fbcdn.net/avatar.jpg';
    $http = new Client(['handler' => HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode(['access_token' => 'fixture'])),
        new Response(200, [], json_encode(['id' => 'fixture-205', 'name' => 'Jo Evans', 'email' => 'jo@example.test', 'picture' => ['data' => ['url' => $photo, 'is_silhouette' => false]]])),
    ]))]);
    Socialite::shouldReceive('buildProvider')->andReturnUsing(fn ($class, $config) => (new $class(request(), $config['client_id'], $config['client_secret'], $config['redirect']))->setHttpClient($http));
    $start = $this->post($url, ['role' => 'maker'])->assertRedirect();
    parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $params);
    expect($params['scope'])->toContain('email');
    $this->get($this->site.'/account/auth/facebook/callback?'.http_build_query(['state' => $params['state'], 'code' => 'example']))->assertRedirect($this->site.'/account/facebook/email');
    $this->get($this->site.'/account/facebook/email')->assertOk()->assertSee('Jo Evans')->assertSee('jo@example.test')->assertSee('Use my Facebook photo');
    $this->post($this->site.'/account/facebook/email', ['email' => 'jo@example.test', 'name' => 'Jo', 'use_photo' => 1])->assertRedirect();
    $this->assertDatabaseMissing('marketplace_social_logins', ['subject' => 'fixture-205']);
    $this->assertDatabaseMissing('marketplace_identities', ['email' => 'jo@example.test']);
    $avatar = \Illuminate\Http\UploadedFile::fake()->image('photo.jpg', 100, 150);
    \Illuminate\Support\Facades\Http::fake([$photo => \Illuminate\Support\Facades\Http::response($avatar->get())]);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)->assertRedirect($this->site.'/account');
    $user = Identity::where('email', 'jo@example.test')->sole();
    expect($user->name)->toBe('Jo')->and(DB::table('marketplace_customer_profiles')->where('identity_id', $user->id)->value('photo'))->not->toBeEmpty();
    $this->get($this->site.'/account')->assertOk()->assertSee('Jo');
});

test('a shopper can retry registration after an expired verification without requesting a reset for a missing account', function () {
    $email = 'new-shopper@example.test';
    $this->post($this->site.'/join/shopper', ['email' => $email])->assertRedirect('/account');
    $this->get($this->site.'/account')->assertOk()->assertSee('Check your inbox')->assertSee($email)
        ->assertSee('Send another link')->assertSee('/join/shopper')->assertDontSee('Forgot password?');
    $url = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    $this->travel(16)->minutes();
    $retry = $this->get($url)->assertNotFound()->viewData('retryUrl');
    $this->get($retry)->assertOk()->assertSee('Join as a Shopper')->assertSee('Continue with email');
    expect(Identity::where('email', $email)->exists())->toBeFalse();
});

test('sign-in returns shoppers to the requested venue once without silently following', function (string $slug, string $path) {
    $email = 'venue-visitor@example.test';
    $member = Identity::create(['email' => $email, 'active' => true]);
    $this->withSession(['mm_follow_venue' => ['slug' => $slug, 'expires' => now()->addMinutes(15)->timestamp]])
        ->post($this->site.'/account/link', ['entry' => 'signin', 'role' => 'customer', 'email' => $email])->assertRedirect();
    $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    $this->post($link)->assertRedirect($this->site.$path)->assertSessionMissing('mm_follow_venue');
    $follows = app(\App\Services\Marketplace\MarketFollows::class);
    expect($follows->venues($member))->toBe([]);
    $follows->set($member, $slug, true);
    $this->get($this->site.'/account')->assertOk()->assertSee('Markets you follow')->assertSee(config('marketplace_venues')[$slug]['name'])->assertSee($this->site.$path)->assertSee('Following (1)');
})->with([['travelers-rest-farmers-market', '/Tr'], ['pendleton-village-green', '/markets/venues/pendleton-village-green']]);

test('expired follow destination is discarded and account settings point to working profile and security controls', function () {
    $member = Identity::create(['email' => 'settings@example.test', 'active' => true]);
    $this->withSession(['mm_follow_venue' => ['slug' => 'travelers-rest-farmers-market', 'expires' => now()->subSecond()->timestamp]])
        ->post($this->site.'/account/link', ['entry' => 'signin', 'role' => 'customer', 'email' => $member->email]);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)->assertRedirect('/account')->assertSessionMissing('mm_follow_venue');
    $this->get($this->site.'/account')->assertOk()->assertSee('id="settings"', false)->assertSee('id="profile"', false)->assertSee('/account/security')->assertSee('/stories#feed')->assertSee('/stories?feed=following');
    $this->get($this->site.'/account/security')->assertOk()->assertSee('Sign-in security');
    $this->post($this->site.'/account/profile', ['name' => 'Meadow', 'town' => 'Greenville'])->assertRedirect($this->site.'/account#profile');
    $this->get($this->site.'/account')->assertOk()->assertSee('Meadow')->assertSee('Greenville');
});

test('Facebook access returns to the requested shopper page without opting in', function (string $key) {
    $market = \App\Models\Marketplace\Market::create(['name' => 'Spring Market', 'slug' => 'spring-market', 'address' => 'Town Square',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(4), 'status' => 'published',
        'timezone' => 'America/New_York', 'created_by' => \App\Models\User::factory()->create()->id]);
    $maker = \App\Models\Marketplace\Maker::create(['name' => 'Loom', 'slug' => 'loom', 'city' => 'Easley', 'story' => 'Local textiles', 'status' => 'approved']);
    $item = $maker->listings()->create(['slug' => 'linen', 'title' => 'Linen', 'category' => 'Textiles', 'description' => 'Linen', 'images' => [], 'price_cents' => 2000, 'status' => 'approved']);
    $comment = $key === 'comment';
    $bag = $key === 'bag';
    $profile = $key === 'profile';
    if ($comment || $bag || $profile) {
        $key = 'return_to';
    }
    if ($comment || $profile) {
        $author = Identity::create(['email' => 'potter@example.test', 'active' => true]);
    }
    if ($comment) {
        $post = \App\Models\Marketplace\CommunityEntry::create([
            'request_key' => (string) \Illuminate\Support\Str::uuid(), 'identity_id' => $author->id, 'actor_kind' => 'customer',
            'public_name' => 'Mae', 'body' => 'New cups', 'status' => 'published', 'published_at' => now(),
        ]);
    }
    if ($profile) {
        DB::table('marketplace_social_people')->insert(['identity_id' => $author->id, 'public_name' => 'Mae', 'discoverable' => true]);
        Identity::create(['email' => 'lee@example.test', 'active' => true]);
    }
    $id = match ($key) {
        'market' => $market->id,
        'return_to' => match (true) {
            $comment => 'comment-'.$post->id,
            $bag => 'bag',
            $profile => 'profile-'.$author->id.'-about',
            default => 'following',
        },
        default => $item->id,
    };
    $join = $this->site.'/join/shopper';
    $this->get($join.'?'.$key.'='.$id)->assertOk()->assertSee($join.'/auth/facebook')->assertSee('name="'.$key.'"', false);
    $http = new Client(['handler' => HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode(['access_token' => 'fixture'])),
        new Response(200, [], json_encode(['id' => 'market-visitor', 'name' => 'Lee Visitor', 'email' => 'lee@example.test'])),
    ]))]);
    Socialite::shouldReceive('buildProvider')->andReturnUsing(fn ($class, $config) => (new $class(request(), $config['client_id'], $config['client_secret'], $config['redirect']))->setHttpClient($http));
    $start = ($profile
        ? $this->get($this->site.'/account/auth/facebook?'.http_build_query(['role' => 'customer', 'entry' => 'signin', $key => $id]))
        : $this->post($join.'/auth/facebook', [$key => $id]))->assertRedirect();
    parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $params);
    expect($params['scope'])->toContain('email')->not->toContain('pages_manage_posts');
    $this->get($this->site.'/account/auth/facebook/callback?'.http_build_query(['state' => $params['state'], 'code' => 'example']))
        ->assertRedirect($this->site.'/account/facebook/email');
    $this->post($this->site.'/account/facebook/email', ['email' => 'lee@example.test'])->assertRedirect()->assertSessionMissing('marketplace_identity');
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)->assertRedirect($this->site.match ($key) {
        'market' => '/markets/spring-market',
        'return_to' => match (true) {
            $comment => '/community/posts/'.$post->id.'#add-comment',
            $bag => '/cart',
            $profile => '/community/network/profiles/person/'.$author->id.'#about',
            default => '/stories?feed=following',
        },
        default => '/products/linen#product-actions',
    });
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
    expect(DB::table('marketplace_market_rsvps')->count())->toBe(0)
        ->and(DB::table('marketplace_alert_subscriptions')->count())->toBe(0);
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    $this->assertDatabaseCount('marketplace_checkouts', 0);
    $this->assertDatabaseCount('marketplace_friendships', 0);
})->with(['market', 'return_item', 'return_to', 'comment', 'bag', 'profile']);
