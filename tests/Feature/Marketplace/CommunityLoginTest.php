<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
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

test('community providers reuse the registered callback and link a confirmed inbox once', function (string $provider) {
    $email = 'local-maker@example.test';
    $subject = '302941';
    $responses = [];
    foreach ([1, 2, 3, 4] as $visit) {
        $responses[] = new Response(200, [], json_encode(['access_token' => 'fixture-access']));
        $responses[] = new Response(200, [], json_encode(['id' => $subject, 'sub' => $subject, 'name' => 'Maker', 'email' => $email]));
    }
    $http = new Client(['handler' => HandlerStack::create(new MockHandler($responses))]);
    Socialite::shouldReceive('buildProvider')->andReturnUsing(fn ($class, $config) => (new $class(request(), $config['client_id'], $config['client_secret'], $config['redirect']))->setHttpClient($http));
    $this->get($this->site.'/account')->assertSee('Continue with Google')->assertSee('Continue with Facebook');
    $visit = function (array $intent = ['role' => 'maker']) use ($provider) {
        $start = $this->post($this->site.'/account/auth/'.$provider, $intent)->assertRedirect();
        parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);
        $registered = $provider === 'google' ? $this->googleReturn : $this->site.'/studio-auth/meta/callback';
        expect($query['redirect_uri'])->toBe($registered);
        if ($provider === 'google') {
            expect($query['state'])->toStartWith('mm.')->and($query['code_challenge_method'])->toBe('S256');
        }
        $params = ['state' => $query['state'], 'code' => 'fixture-code'];
        $forward = $this->get($registered.'?'.http_build_query($params))->assertRedirect();
        $url = $this->site.'/account/auth/'.$provider.'/callback?'.http_build_query($params);
        $forward->assertRedirect($url);

        return $this->get($url);
    };
    $visit()->assertRedirect('/account')->assertSessionMissing('marketplace_identity');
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

test('new members choose a workspace for email and either social provider before credentials are issued', function () {
    $this->get($this->site.'/join')->assertOk()->assertSee('How will you use the market?')->assertDontSee('required checked', false);
    $this->post($this->site.'/account/link', ['email' => 'undecided@example.test'])->assertSessionHasErrors('role');
    foreach (['google', 'facebook'] as $provider) {
        $choice = $this->site.'/join?'.http_build_query(['provider' => $provider, 'maker' => 'example-maker', 'follow' => '1']);
        $this->get($this->site.'/account/auth/'.$provider.'?maker=example-maker&follow=1')
            ->assertRedirect($choice)->assertSessionMissing('marketplace_oauth');
        $this->get($choice)->assertOk()->assertSee('Choose your workspace to continue with '.ucfirst($provider))
            ->assertSee('Sign up with '.ucfirst($provider))->assertDontSee('Email me a link to join');
    }
    Mail::assertNothingSent();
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
    $this->get($retry)->assertOk()->assertSee('value="'.$role.'" required checked', false);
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
    $this->get($this->site.'/join')->assertSee('value="maker" required checked', false);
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
