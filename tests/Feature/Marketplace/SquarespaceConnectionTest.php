<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\SquarespaceStore;
use App\Models\Marketplace\SquarespaceVariant;
use App\Models\Marketplace\StockReservation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\SquarespaceConnection;
use App\Services\Marketplace\SquarespaceReservations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.squarespace.enabled' => true, 'marketplace.squarespace.client_id' => 'market-client',
        'marketplace.squarespace.client_secret' => 'fixture-secret', 'services.squarespace.oauth_client_id' => 'unrelated-client']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();
    Store::create(['tenant_id' => Tenant::create(['name' => 'Marketplace', 'slug' => 'marketplace'])->id,
        'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->maker = Maker::create(['name' => 'Cedar Studio', 'slug' => 'cedar', 'city' => 'Easley', 'story' => 'Clay', 'status' => 'pending']);
    $this->owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->membership = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->base = 'https://marketsandmakers.test/maker/'.$this->maker->id.'/squarespace';
    $this->callback = 'https://marketsandmakers.test/connect/squarespace/callback';
    $this->provider = 'https://login.squarespace.com/api/1/login/oauth/provider';
    $this->site = 'https://api.squarespace.com/1.0/authorization/website';
    $this->start = function () {
        $url = $this->post($this->base.'/connect', ['website_id' => 'forged'])->assertRedirectContains($this->provider.'/authorize?')->getTargetUrl();
        $this->withCookie(config('session.cookie'), session()->getId());
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    };
    $this->finish = fn () => $this->callback.'?state='.($this->start)()['state'].'&code=grant%2Bcode&website_id=forged';
    $this->tokens = ['token_type' => 'bearer', 'access_token' => 'fake-access', 'refresh_token' => 'fake-refresh',
        'access_token_expires_at' => now()->addMinutes(30)->timestamp.'.542', 'refresh_token_expires_at' => now()->addDays(7)->timestamp.'.542'];
    $this->linked = fn () => SquarespaceStore::create(['maker_id' => $this->maker->id, 'website_id' => 'site1', 'name' => 'Cedar Studio',
        'status' => 'connected', 'access_token' => 'old-access', 'access_token_expires_at' => now()->addMinutes(15),
        'refresh_token' => 'old-refresh', 'refresh_token_expires_at' => now()->addDays(4)]);
    $this->connection = app(SquarespaceConnection::class);
});

it('connects a pending maker without a tenant to the authenticated site once using an isolated offline grant', function () {
    $query = ($this->start)();
    expect($query)->toMatchArray(['client_id' => 'market-client', 'redirect_uri' => $this->callback,
        'scope' => 'website.products.read,website.inventory', 'access_type' => 'offline'])
        ->not->toHaveKeys(['client_secret', 'website_id'])
        ->and($query['state'])->toMatch('/^[a-zA-Z0-9]{48}$/D');
    Http::fake([
        $this->provider.'/tokens' => Http::response($this->tokens),
        $this->site => Http::response(['id' => 'site1', 'siteId' => 'mutable-name', 'title' => 'Cedar & Clay']),
    ]);
    $url = $this->callback.'?state='.$query['state'].'&code=grant%2Bcode&maker_id=999&website_id=forged';
    $this->get($url)->assertRedirect($this->base)->assertHeader('Referrer-Policy', 'no-referrer');
    expect(session()->previousUrl())->not->toContain('grant', 'code=', 'state=');
    $this->get($url)->assertForbidden();
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $req) => $req->url() === $this->provider.'/tokens' && $req->method() === 'POST'
        && $req->hasHeader('Authorization', 'Basic '.base64_encode('market-client:fixture-secret')) && $req->hasHeader('User-Agent')
        && $req->data() === ['grant_type' => 'authorization_code', 'redirect_uri' => $this->callback, 'code' => 'grant+code']);
    Http::assertSent(fn (Request $req) => $req->url() === $this->site && $req->method() === 'GET'
        && $req->hasHeader('Authorization', 'Bearer fake-access'));
    $store = SquarespaceStore::sole();
    expect($this->maker->fresh()->tenant_id)->toBeNull()
        ->and($store->maker_id)->toBe($this->maker->id)->and($store->website_id)->toBe('site1')
        ->and($store->name)->toBe('Cedar & Clay')->and($store->status)->toBe('connected')
        ->and($store->access_token)->toBe('fake-access')->and($store->refresh_token)->toBe('fake-refresh')
        ->and($store->access_token_expires_at->timestamp)->toBe((int) $this->tokens['access_token_expires_at'])
        ->and($store->getRawOriginal('access_token'))->not->toContain('fake-access')
        ->and($store->getRawOriginal('refresh_token'))->not->toContain('fake-refresh')
        ->and($store->toArray())->not->toHaveKeys(['access_token', 'refresh_token'])
        ->and(Audit::where('action', 'squarespace.connected')->sole()->identity_id)->toBe($this->owner->id);
});

it('fails closed for an unconfigured deployment, suspended maker, non-owner, and invalid state', function () {
    config(['marketplace.squarespace.enabled' => false]);
    $this->post($this->base.'/connect')->assertNotFound();
    config(['marketplace.squarespace.enabled' => true, 'marketplace.squarespace.client_id' => '']);
    $this->post($this->base.'/connect')->assertNotFound();
    config(['marketplace.squarespace.client_id' => 'market-client']);
    $this->membership->update(['role' => 'member']);
    $this->post($this->base.'/connect')->assertForbidden();
    $this->post($this->base.'/disconnect')->assertForbidden();
    $this->membership->update(['role' => 'owner']);
    $this->maker->update(['status' => 'suspended']);
    $this->post($this->base.'/connect')->assertForbidden();
    $this->maker->update(['status' => 'approved']);
    $url = ($this->finish)();
    $this->get($this->callback.'?state=wrong&code=grant')->assertForbidden();
    $this->travel(11)->minutes();
    $this->get($url)->assertForbidden();
    Http::assertNothingSent();
});

it('consumes the attempt after an account switch even when both people own the same shop', function () {
    $url = ($this->finish)();
    $other = Identity::create(['email' => 'other@example.test']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $other->id, 'role' => 'owner']);
    session()->put('marketplace_identity', $other->id);
    session()->save();
    $this->get($url)->assertForbidden();
    session()->put('marketplace_identity', $this->owner->id);
    session()->save();
    $this->get($url)->assertForbidden();
    Http::assertNothingSent();
});

it('rejects a copied attempt on another browser session and superseded connections in the current session', function () {
    $old = ($this->finish)();
    $current = ($this->finish)();
    $this->get($old)->assertForbidden();
    $this->withCookie(config('session.cookie'), Str::random(40))->get($current)->assertForbidden();
    Http::assertNothingSent();
});

it('rechecks ownership after receiving the grant and discards a callback if membership was withdrawn', function () {
    Http::fake(function (Request $request) {
        if ($request->url() === $this->site) {
            $this->membership->update(['active' => false]);

            return Http::response(['id' => 'site1']);
        }

        return Http::response($this->tokens);
    });
    $this->get(($this->finish)())->assertForbidden();
    expect(SquarespaceStore::count())->toBe(0);
});

it('handles a provider denial or failed exchange without retrying a used code or retaining provider responses', function () {
    $denied = ($this->finish)();
    $this->get($this->callback.'?error=access_denied')->assertRedirect()->assertSessionHas('status');
    $this->get($denied)->assertForbidden();
    Http::fake([$this->provider.'/tokens' => Http::response(['details' => 'untrusted provider secret'], 503)]);
    $url = ($this->finish)();
    $snapshot = session()->get(SquarespaceConnection::SESSION);
    $this->get($url)->assertRedirect()->assertSessionHasErrors('squarespace');
    session()->put(SquarespaceConnection::SESSION, $snapshot);
    session()->save();
    $this->get($url)->assertForbidden();
    expect(SquarespaceStore::count())->toBe(0)->and(serialize(session()->all()))->not->toContain('untrusted provider secret', 'grant+code');
    Http::assertSentCount(1);
});

it('rejects incomplete, expired, or overprivileged grants before using the token', function (array $override) {
    Http::fake([$this->provider.'/tokens' => Http::response([...$this->tokens, ...$override])]);
    $this->get(($this->finish)())->assertRedirect()->assertSessionHasErrors('squarespace');
    expect(SquarespaceStore::count())->toBe(0);
    Http::assertSentCount(1);
})->with([
    'missing refresh' => [['refresh_token' => null]],
    'expired access' => [['access_token_expires_at' => '1522209321.351']],
    'orders' => [['scope' => 'website.inventory,website.products.read,website.orders']],
    'inventory read only' => [['scope' => 'website.inventory.read,website.products.read']],
]);

it('keeps the same website and maker permanently paired, including after a disconnect', function () {
    $existing = ($this->linked)();
    $existing->clearGrant('disconnected');
    $other = Maker::create(['name' => 'Other Studio', 'slug' => 'other', 'city' => 'Easley', 'story' => 'Clay', 'status' => 'approved']);
    Membership::create(['identity_id' => $this->owner->id, 'maker_id' => $other->id, 'role' => 'owner']);
    Http::fake([
        $this->provider.'/tokens' => Http::response($this->tokens),
        $this->site => Http::sequence()->push(['id' => 'otherSite'])->push(['id' => 'site1'])->push(['id' => 'site1']),
    ]);
    $original = $this->base;
    $this->get(($this->finish)())->assertSessionHasErrors('squarespace');
    $this->base = 'https://marketsandmakers.test/maker/'.$other->id.'/squarespace';
    $this->get(($this->finish)())->assertSessionHasErrors('squarespace');
    expect(SquarespaceStore::sole()->status)->toBe('disconnected')->and($existing->fresh()->access_token)->toBeNull();
    $this->base = $original;
    $this->get(($this->finish)())->assertRedirect($original);
    expect(SquarespaceStore::sole()->id)->toBe($existing->id)->and($existing->fresh()->status)->toBe('connected')
        ->and($existing->fresh()->revision)->toBe(3);
});

it('requires a provider website ID and refuses to follow redirects with a bearer token', function () {
    Http::fake([
        $this->provider.'/tokens' => Http::response($this->tokens),
        $this->site => Http::sequence()
            ->push(['siteId' => 'mutable-name', 'title' => 'Cedar Studio'])
            ->push([], 302, ['Location' => 'https://example.test/other-site']),
    ]);
    $this->get(($this->finish)())->assertSessionHasErrors('squarespace');
    $this->get(($this->finish)())->assertSessionHasErrors('squarespace');
    expect(SquarespaceStore::count())->toBe(0);
    Http::assertSentCount(4);
});

it('rotates both tokens once for competing readers and refuses stale or unrelated grants', function () {
    $store = ($this->linked)();
    $store->update(['access_token_expires_at' => now()->addSeconds(5)]);
    $inventory = 'https://api.squarespace.com/1.0/commerce/inventory';
    Http::fake([
        $this->provider.'/tokens' => Http::sequence()->push($this->tokens),
        $inventory => Http::response(['inventory' => []]),
    ]);
    foreach ([$store, $store] as $snapshot) {
        $this->connection->api($snapshot)->get('/1.0/commerce/inventory');
    }
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $req) => $req->url() === $this->provider.'/tokens'
        && $req->data() === ['grant_type' => 'refresh_token', 'refresh_token' => 'old-refresh']);
    Http::assertNotSent(fn (Request $req) => $req->url() === $inventory && ! $req->hasHeader('Authorization', 'Bearer fake-access'));
    expect($store->fresh()->refresh_token)->toBe('fake-refresh')
        ->and($store->fresh()->refresh_token_expires_at->timestamp)->toBe((int) $this->tokens['refresh_token_expires_at']);
    $unrelated = clone $store;
    $unrelated->maker_id = 999;
    expect(fn () => $this->connection->api($unrelated))->toThrow(HttpException::class);
    expect(fn () => $this->connection->api($store)->get('https://example.test/collect'))->toThrow(HttpException::class);
    expect(fn () => $this->connection->api($store)->post('/1.0/commerce/orders'))->toThrow(HttpException::class);
    expect(fn () => $this->connection->api($store)->post('/v2/commerce/products'))->toThrow(HttpException::class);
    $prepared = $this->connection->api($store);
    $store->fresh()->clearGrant('disconnected');
    expect(fn () => $this->connection->api($store))->toThrow(HttpException::class);
    expect(fn () => $prepared->post('/1.0/commerce/inventory/adjustments'))->toThrow(HttpException::class);
    Http::assertSentCount(3);
});

it('preserves the grant on a temporary provider failure and requests reconnection on a rejected refresh', function () {
    $store = ($this->linked)();
    $store->update(['refresh_token_expires_at' => now()->addHour()]);
    Http::fake([$this->provider.'/tokens' => Http::sequence()->push([], 503)->push([], 400)]);
    expect(fn () => $this->connection->api($store))->toThrow(HttpException::class);
    expect($store->fresh()->refresh_token)->toBe('old-refresh');
    expect(fn () => $this->connection->api($store))->toThrow(HttpException::class);
    expect($store->fresh()->refresh_token)->toBeNull()->and($store->fresh()->status)->toBe('reauth_required');
    Http::assertSentCount(2);
});

it('never sends an expired refresh token', function () {
    $store = ($this->linked)();
    $store->update(['refresh_token_expires_at' => now()->subMinute()]);
    expect(fn () => $this->connection->api($store))->toThrow(HttpException::class);
    expect($store->fresh()->status)->toBe('reauth_required')->and($store->fresh()->refresh_token)->toBeNull();
    Http::assertNothingSent();
});

it('invalidates a revoked grant on a 401 but ignores an older token’s delayed failure', function () {
    $store = ($this->linked)();
    $inventory = '/1.0/commerce/inventory';
    Http::fake(function () use ($store) {
        if ($store->fresh()->access_token === 'old-access') {
            $store->fresh()->update(['access_token' => 'renewed-access']);
        }

        return Http::response([], 401);
    });
    expect($this->connection->api($store)->get($inventory)->unauthorized())->toBeTrue();
    expect($store->fresh()->access_token)->toBe('renewed-access');
    expect($this->connection->api($store)->get($inventory)->unauthorized())->toBeTrue();
    expect($store->fresh()->status)->toBe('reauth_required')->and($store->fresh()->access_token)->toBeNull()
        ->and($store->fresh()->refresh_token)->toBeNull();
    expect(fn () => $this->connection->api($store))->toThrow(HttpException::class);
    Http::assertSentCount(2);
});

it('protects pending holds and unresolved adjustments, then erases credentials without releasing the website', function () {
    $store = ($this->linked)();
    $variant = SquarespaceVariant::create(['store_id' => $store->id, 'listing_id' => 110, 'product_id' => 'product1',
        'variant_id' => 'option1', 'confirmed_at' => now()]);
    $reservation = StockReservation::create(['checkout_id' => 101, 'listing_id' => 110, 'quantity' => 1,
        'location_key' => SquarespaceReservations::PREFIX.$variant->id]);
    $disconnect = fn () => $this->post($this->base.'/disconnect', ['revision' => $store->revision]);
    $disconnect()->assertSessionHasErrors('squarespace');
    $reservation->update(['released_at' => now()]);
    $operation = Operation::create(['kind' => SquarespaceReservations::RELEASE, 'subject_id' => $store->id, 'status' => 'review',
        'connection_id' => 1, 'payload' => [], 'uuid' => (string) Str::uuid()]);
    $disconnect()->assertSessionHasErrors('squarespace');
    expect($store->fresh()->access_token)->toBe('old-access');
    $operation->update(['status' => 'confirmed']);
    $disconnect()->assertRedirect()->assertSessionHasNoErrors();
    expect($store->fresh()->status)->toBe('disconnected')->and($store->fresh()->access_token)->toBeNull()
        ->and($store->fresh()->refresh_token)->toBeNull()->and($store->fresh()->website_id)->toBe('site1')
        ->and($variant->fresh()->confirmed_at)->toBeNull();
    $disconnect()->assertConflict();
    Http::assertNothingSent();
});

it('does not silently reactivate a shop when an old callback races disconnection', function () {
    $store = ($this->linked)();
    $url = ($this->finish)();
    Http::fake(function (Request $request) use ($store) {
        if ($request->url() === $this->site) {
            $store->clearGrant('disconnected');

            return Http::response(['id' => 'site1']);
        }

        return Http::response($this->tokens);
    });
    $this->get($url)->assertSessionHasErrors('squarespace');
    expect($store->fresh()->status)->toBe('disconnected')->and($store->fresh()->access_token)->toBeNull();
});
