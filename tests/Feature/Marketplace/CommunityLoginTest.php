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
    foreach ([1, 2, 3] as $visit) {
        $responses[] = new Response(200, [], json_encode(['access_token' => 'fixture-access']));
        $responses[] = new Response(200, [], json_encode(['id' => $subject, 'sub' => $subject, 'name' => 'Maker', 'email' => $email]));
    }
    $http = new Client(['handler' => HandlerStack::create(new MockHandler($responses))]);
    Socialite::shouldReceive('buildProvider')->andReturnUsing(fn ($class, $config) => (new $class(request(), $config['client_id'], $config['client_secret'], $config['redirect']))->setHttpClient($http));
    $this->get($this->site.'/account')->assertSee('Continue with Google')->assertSee('Continue with Facebook');
    $visit = function () use ($provider) {
        $start = $this->post($this->site.'/account/auth/'.$provider, ['role' => 'maker'])->assertRedirect();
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
    $visit()->assertRedirect($this->site.'/sell')->assertSessionHas('marketplace_identity', $identity->id);
    $this->post($this->site.'/account/logout');
    IdentityFactor::create(['identity_id' => $identity->id, 'secret' => 'fixture-secret', 'version' => 1]);
    $visit()->assertRedirect($this->site.'/account/challenge')->assertSessionMissing('marketplace_identity');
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
    $this->get($this->site.'/account/auth/facebook?role=customer');
    $this->travel(11)->minutes();
    $this->get($this->site.'/account/auth/facebook/callback?state=unused&code=unused')->assertRedirect($this->site.'/account')->assertSessionMissing('marketplace_identity');
    Mail::assertNothingSent();
});
