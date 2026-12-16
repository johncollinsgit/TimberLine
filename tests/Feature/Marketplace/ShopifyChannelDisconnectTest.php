<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Services\Marketplace\EvergroveChannelInstallation;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Ramsey\Uuid\Uuid;

beforeEach(function () {
    $this->withoutVite();
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true,
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test',
        'evergrove_channel.app_id' => '461063225345', 'evergrove_channel.client_id' => 'disconnect-fixture',
        'evergrove_channel.client_secret' => str_repeat('fixture-only', 4)]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->shop = 'channel-disconnect.myshopify.com';
    $this->maker = Maker::create(['name' => 'Local Clay', 'slug' => 'disconnect-fixture', 'status' => 'approved', 'city' => 'Easley', 'story' => 'A test maker.']);
    $this->owner = Identity::create(['email' => 'disconnect@example.test', 'active' => true]);
    $this->membership = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->row = Operation::create([
        'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'markets-and-makers-hosted-channel:disconnect-fixture:'.$this->shop)->toString(),
        'kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id, 'status' => 'connected',
        'payload' => ['maker_id' => $this->maker->id, 'domain' => $this->shop, 'installed_at' => now()->timestamp,
            'shop_gid' => 'gid://shopify/Shop/99', 'channel_gid' => 'gid://shopify/Channel/77', 'publication_gid' => 'gid://shopify/Publication/22',
            'mode' => 'test', 'access_token' => 'dedicated-fixture', 'storefront_token' => 'storefront-fixture', 'expires_at' => now()->addHour()->timestamp],
    ]);
    $this->channel = app(EvergroveChannelInstallation::class);
    $this->url = $this->channel->panel($this->shop)['disconnectUrl'];
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->provider = (object) ['deleted' => 0, 'channel' => ['id' => 'gid://shopify/Channel/77', 'accountId' => 'maker-'.$this->maker->id,
        'specificationHandle' => 'markets-and-makers-us'], 'shopId' => 'gid://shopify/Shop/99', 'appId' => 'gid://shopify/App/461063225345'];
    Http::preventStrayRequests();
    Http::fake(function (Request $request) {
        expect($request->url())->toBe('https://'.$this->shop.'/admin/api/2026-10/graphql.json')
            ->and($request->header('X-Shopify-Access-Token'))->toBe(['dedicated-fixture'])
            ->and($request['variables'])->toBe(['id' => 'gid://shopify/Channel/77']);
        if ($request['query'] === EvergroveChannelInstallation::CONNECTION) {
            if (isset($this->provider->duringLookup)) {
                ($this->provider->duringLookup)();
            }

            return Http::response(['data' => ['shop' => ['id' => $this->provider->shopId, 'myshopifyDomain' => $this->shop],
                'currentAppInstallation' => ['app' => ['id' => $this->provider->appId, 'apiKey' => 'disconnect-fixture']],
                'channel' => $this->provider->channel]]);
        }
        expect($request['query'])->toBe(EvergroveChannelInstallation::DELETE);
        $this->provider->deleted++;

        return Http::response(['data' => ['channelDelete' => $this->provider->result ?? ['deletedId' => 'gid://shopify/Channel/77', 'userErrors' => []]]]);
    });
});

test('the owner can confirm a disconnect without uninstalling and cannot replay it', function () {
    $now = now()->timestamp;
    $jwt = JWT::encode(['iss' => 'https://'.$this->shop.'/admin', 'dest' => 'https://'.$this->shop, 'aud' => config('evergrove_channel.client_id'),
        'sub' => '123', 'nbf' => $now - 1, 'iat' => $now - 1, 'exp' => $now + 59], config('evergrove_channel.client_secret'), 'HS256');
    $oldHandoff = $this->channel->startFromShopify($jwt);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => ['live_shopify_installations' => [$this->row->id, 123456], 'launch_version' => 4]]);
    $item = ChannelVariant::create(['channel_installation_id' => $this->row->id, 'shop_domain' => $this->shop, 'maker_id' => $this->maker->id,
        'title' => 'Example', 'product_id' => '31', 'variant_id' => '32', 'visible' => true, 'checked_at' => now(), 'snapshot' => ['available' => true]]);
    $this->get($this->url)->assertOk()->assertSee('Local Clay')->assertSee($this->shop)->assertSee('Disconnect maker account')
        ->assertSee('name="_token"', false)->assertDontSee('dedicated-fixture')->assertDontSee('storefront-fixture');
    $panel = $this->channel->panel($this->shop);
    expect(view('marketplace.partials.channel-panel', $panel)->render())->toContain($panel['disconnectUrl'], 'Disconnect maker account');
    Http::assertNothingSent();
    $this->post($this->url, ['disconnect' => 1])->assertRedirect(route('marketplace.public.maker.dashboard', $this->maker->id));
    expect($this->provider->deleted)->toBe(1)->and($this->channel->settings($this->shop))->toBeNull()
        ->and($this->row->fresh()->status)->toBe('revoked')->and(array_keys($this->row->fresh()->payload))->toEqualCanonicalizing(['shop_gid', 'installed_at'])
        ->and($item->fresh()->visible)->toBeFalse()->and($item->fresh()->snapshot)->toBeNull()
        ->and($settings->fresh()->readiness)->toMatchArray(['live_shopify_installations' => [123456], 'launch_version' => 5]);
    $this->get($this->url)->assertGone();
    $this->post($this->url, ['disconnect' => 1])->assertForbidden();
    expect(fn () => $this->channel->prepareDirect($oldHandoff, $this->maker, $this->owner->id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($this->row->fresh()->status)->toBe('revoked');
    $this->channel->revoke($this->shop, '99', now()->timestamp, true);
    expect($this->row->fresh())->toBeNull()->and($this->provider->deleted)->toBe(1);
});

test('signing in continues to the owner review without taking action', function () {
    $this->withSession(['marketplace_identity' => null])->get($this->url)->assertRedirect(route('marketplace.public.account', ['role' => 'maker']));
    $redirect = app(MemberSession::class)->signIn(request(), $this->owner, 0, ['role' => 'maker', 'security' => false]);
    expect($redirect->getTargetUrl())->toBe($this->url);
    Http::assertNothingSent();
});

test('a reviewed form, active ownership, explicit confirmation and CSRF are all required', function () {
    $this->post($this->url, ['disconnect' => 1])->assertForbidden();
    $other = Identity::create(['email' => 'unrelated@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($this->url)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->url)->assertOk();
    $this->postJson($this->url, [])->assertUnprocessable();
    $this->membership->update(['active' => false]);
    $this->post($this->url, ['disconnect' => 1])->assertForbidden();
    $this->membership->update(['active' => true]);
    $this->app->instance(ValidateCsrfToken::class, new class(app(), app('encrypter')) extends ValidateCsrfToken
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->postJson($this->url, ['disconnect' => 1])->assertStatus(419);
    Http::assertNothingSent();
});

test('an old confirmation cannot unlink a replacement connection or an expired handoff', function () {
    $this->get($this->url)->assertOk();
    $this->row->update(['payload' => [...$this->row->payload, 'channel_gid' => 'gid://shopify/Channel/78']]);
    $this->post($this->url, ['disconnect' => 1])->assertGone();
    $replacement = $this->channel->panel($this->shop)['disconnectUrl'];
    $this->travel(21)->minutes();
    $this->get($replacement)->assertGone();
    Http::assertNothingSent();
});

test('disconnect rechecks the provider and local grant before deleting a channel', function (string $mismatch) {
    $this->get($this->url)->assertOk();
    match ($mismatch) {
        'account' => $this->provider->channel['accountId'] = 'maker-other',
        'shop' => $this->provider->shopId = 'gid://shopify/Shop/44',
        'app' => $this->provider->appId = 'gid://shopify/App/457023356929',
        'replaced' => $this->provider->duringLookup = fn () => $this->row->update(['payload' => [...$this->row->payload, 'installed_at' => now()->addSecond()->timestamp]]),
    };
    $this->post($this->url, ['disconnect' => 1])->assertConflict();
    expect($this->provider->deleted)->toBe(0)->and($this->row->fresh()->status)->toBe('connected');
})->with(['account', 'shop', 'app', 'replaced']);

test('an unconfirmed deletion keeps the grant and a verified absent channel allows a safe retry', function () {
    $this->get($this->url)->assertOk();
    $this->provider->result = ['deletedId' => null, 'userErrors' => [['code' => 'INVALID']]];
    $this->post($this->url, ['disconnect' => 1])->assertRedirect($this->url)->assertSessionHas('status');
    expect($this->row->fresh()->status)->toBe('connected');
    $this->provider->channel = null;
    $this->post($this->url, ['disconnect' => 1])->assertRedirect(route('marketplace.public.maker.dashboard', $this->maker->id));
    expect($this->provider->deleted)->toBe(1)->and($this->row->fresh()->status)->toBe('revoked');
});

test('unlinking a workspace channel keeps the separate retail integration intact', function () {
    $tenant = Tenant::create(['name' => 'Channel disconnect', 'slug' => 'channel-disconnect']);
    $this->maker->update(['tenant_id' => $tenant->id]);
    $retail = ShopifyStore::create(['tenant_id' => $tenant->id, 'store_key' => 'retail', 'store_role' => 'retail',
        'shop_domain' => $this->shop, 'installed_at' => now(), 'access_token' => 'retail-fixture']);
    $this->row->update(['subject_id' => $retail->id, 'kind' => 'mm_hosted_store_install', 'payload' => [...$this->row->payload, 'tenant_id' => $tenant->id]]);
    $url = $this->channel->panel($this->shop)['disconnectUrl'];
    $this->get($url)->assertOk()->assertSee('separate Everbranch retail connection');
    $this->post($url, ['disconnect' => 1])->assertRedirect();
    expect($retail->fresh()->access_token)->toBe('retail-fixture')
        ->and($this->channel->makerStatus($this->maker, $retail))->toBe('unlinked');
});
