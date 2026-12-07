<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Services\Marketplace\EvergroveChannelInstallation;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

beforeEach(function (): void {
    $this->withoutVite();
    $this->url = 'https://app.theeverbranch.test/integrations/markets-and-makers/channel';
    $this->shop = 'evergrove-fixture.myshopify.com';
    $tenant = Tenant::create(['name' => 'Private pilot fixture', 'slug' => 'private-channel-fixture']);
    $this->maker = Maker::create(['tenant_id' => $tenant->id, 'name' => 'Fixture maker', 'slug' => 'channel-fixture', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Fixture']);
    $this->retail = ShopifyStore::create(['tenant_id' => $tenant->id, 'store_key' => 'retail', 'store_role' => 'retail', 'shop_domain' => $this->shop, 'installed_at' => now(), 'access_token' => 'unrelated-workspace-grant']);
    config(['app.url' => 'https://app.theeverbranch.test', 'evergrove_channel.client_id' => 'dedicated-fixture',
        'evergrove_channel.client_secret' => str_repeat('fixture-signing-key', 3),
        'marketplace.shopify_channel_pilot.maker_id' => $this->maker->id, 'marketplace.shopify_channel_pilot.shop' => $this->shop]);
    Http::preventStrayRequests();
});

function marketsAppSession(string $domain, array $claims = [], ?string $secret = null): string
{
    $now = time();

    return JWT::encode(array_replace(['iss' => 'https://'.$domain.'/admin', 'dest' => 'https://'.$domain,
        'aud' => config('evergrove_channel.client_id'), 'sub' => '90001', 'nbf' => $now - 1, 'iat' => $now - 1, 'exp' => $now + 59], $claims),
        $secret ?? config('evergrove_channel.client_secret'), 'HS256');
}

function marketsAppProvider(string $shop, object $state): void
{
    Http::fake(function (Request $request) use ($shop, $state) {
        if ($request->url() === 'https://'.$shop.'/admin/oauth/access_token') {
            expect($request['client_id'])->toBe(config('evergrove_channel.client_id'))
                ->and($request['client_secret'])->toBe(config('evergrove_channel.client_secret'));
            if ($request['grant_type'] === 'refresh_token') {
                expect($request['refresh_token'])->toBe('rotate-1');
            } else {
                expect($request['expiring'])->toEqual(1)->and($request['requested_token_type'])->toBe('urn:shopify:params:oauth:token-type:offline-access-token');
            }
            $state->exchanges++;

            return Http::response(['scope' => $state->scope ?? 'read_products,write_orders', 'access_token' => 'dedicated-'.$state->exchanges,
                'refresh_token' => 'rotate-'.$state->exchanges, 'expires_in' => 3600, 'refresh_token_expires_in' => 7776000]);
        }
        expect($request->url())->toBe('https://'.$shop.'/admin/api/2026-10/graphql.json')
            ->and($request['query'])->toBe(EvergroveChannelInstallation::SHOP)
            ->and($request->header('X-Shopify-Access-Token'))->toBe(['dedicated-'.$state->exchanges]);
        if ($state->uninstalled ?? false) {
            return Http::response([], 401);
        }

        return Http::response(['data' => ['shop' => ['id' => 'gid://shopify/Shop/1234', 'myshopifyDomain' => $shop],
            'currentAppInstallation' => ['id' => 'gid://shopify/AppInstallation/5678', 'app' => ['apiKey' => $state->key ?? config('evergrove_channel.client_id')]]]]);
    });
}

test('only a fresh launch signed by the dedicated app embeds in the matching Shopify admin', function (): void {
    $params = ['host' => base64_encode('admin.shopify.com/store/evergrove-fixture'), 'shop' => $this->shop, 'timestamp' => now()->timestamp];
    $makeQuery = fn (array $values) => http_build_query([...$values, 'hmac' => hash_hmac('sha256', http_build_query($values, '', '&', PHP_QUERY_RFC3986), config('evergrove_channel.client_secret'))], '', '&', PHP_QUERY_RFC3986);
    $this->get($this->url.'?'.$makeQuery($params))->assertOk()->assertSee('Connect retail store')->assertSee('dedicated-fixture')
        ->assertHeader('Content-Security-Policy', 'frame-ancestors https://admin.shopify.com https://'.$this->shop."; base-uri 'none'; object-src 'none'");
    $this->get($this->url.'?'.$makeQuery([...$params, 'timestamp' => now()->subMinutes(6)->timestamp]))->assertForbidden();
    $this->get($this->url.'?shop='.$this->shop.'&hmac=invalid')->assertForbidden();
    $this->get(str_replace('app.theeverbranch.test', 'unknown.example.test', $this->url).'?'.$makeQuery($params))->assertNotFound();
    Http::assertNothingSent();
});

test('a dedicated installation binds to the right app and tenant, encrypts credentials and rotates offline tokens', function (): void {
    $state = (object) ['exchanges' => 0, 'key' => 'another-app'];
    marketsAppProvider($this->shop, $state);
    $token = marketsAppSession($this->shop);
    foreach ([marketsAppSession($this->shop, ['aud' => 'another-app']), marketsAppSession($this->shop, ['iss' => 'https://example.test/admin']),
        marketsAppSession($this->shop, ['exp' => time() - 1]), marketsAppSession($this->shop, [], str_repeat('other-signing-key', 3))] as $invalid) {
        $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$invalid])->assertUnauthorized();
    }
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.marketsAppSession('another-shop.myshopify.com')])->assertForbidden();
    $this->retail->update(['store_role' => 'wholesale']);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertNotFound();
    $this->retail->update(['store_role' => 'retail']);
    Http::assertNothingSent();
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertStatus(423);
    expect(Operation::where('kind', 'evergrove_channel_install')->exists())->toBeFalse();

    $state->key = config('evergrove_channel.client_id');
    $state->exchanges = 0;
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertOk()->assertExactJson(['connected' => true]);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertOk();
    $install = app(EvergroveChannelInstallation::class);
    $row = Operation::where('kind', 'evergrove_channel_install')->sole();
    $raw = DB::table('marketplace_operations')->where('id', $row->id)->value('payload');
    expect($raw)->not->toContain('dedicated-1', 'rotate-1')->and($state->exchanges)->toBe(1)
        ->and($install->token($this->retail))->toBe('dedicated-1');
    $row->update(['payload' => [...$row->payload, 'expires_at' => now()->timestamp]]);
    expect($install->token($this->retail))->toBe('dedicated-2')->and($install->token($this->retail))->toBe('dedicated-2')
        ->and($row->fresh()->payload['refresh_token'])->toBe('rotate-2')->and($state->exchanges)->toBe(2)
        ->and($this->retail->fresh()->access_token)->toBe('unrelated-workspace-grant');
});

test('signed uninstall and privacy deliveries revoke and purge only the named shop including retries', function (): void {
    $state = (object) ['exchanges' => 0];
    marketsAppProvider($this->shop, $state);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.marketsAppSession($this->shop)])->assertOk();
    $row = Operation::where('kind', 'evergrove_channel_install')->sole();
    $notify = function (string $topic, array $data, int $stamp, ?string $secret = null) {
        $raw = json_encode($data, JSON_THROW_ON_ERROR);

        return $this->call('POST', $this->url.'/webhooks', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_TOPIC' => $topic,
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $this->shop, 'HTTP_X_SHOPIFY_TRIGGERED_AT' => gmdate(DATE_ATOM, $stamp),
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $secret ?? config('evergrove_channel.client_secret'), true))], $raw);
    };
    $uninstall = ['id' => 1234, 'myshopify_domain' => $this->shop];
    $redact = ['shop_id' => 1234, 'shop_domain' => $this->shop];
    $notify('app/uninstalled', $uninstall, time(), 'other-app')->assertUnauthorized();
    $notify('app/uninstalled', [...$uninstall, 'myshopify_domain' => 'another-shop.myshopify.com'], time())->assertBadRequest();
    $notify('app/uninstalled', [...$uninstall, 'id' => 55], time())->assertNoContent();
    $notify('app/uninstalled', $uninstall, time() - 3600)->assertNoContent();
    $notify('app/uninstalled', $uninstall, time())->assertConflict();
    $state->uninstalled = true;
    expect($row->fresh()->status)->toBe('connected');
    $notify('app/uninstalled', $uninstall, time())->assertNoContent();
    $notify('app/uninstalled', $uninstall, time())->assertNoContent();
    expect($row->fresh()->status)->toBe('revoked')->and($row->fresh()->payload)->not->toHaveKeys(['access_token', 'refresh_token']);
    $records = [];
    foreach (['shopify_channel_import', 'shopify_channel_pilot', 'unrelated_operation'] as $kind) {
        $records[$kind] = Operation::create(['uuid' => Uuid::uuid4()->toString(), 'kind' => $kind, 'subject_id' => $this->maker->id, 'status' => 'completed',
            'payload' => ['shop' => $this->shop, 'variant' => 'fixture'], 'result' => ['name' => '#Fixture']]);
    }
    $notify('customers/data_request', [...$redact, 'customer' => ['id' => 1]], time())->assertNoContent();
    $notify('shop/redact', $redact, time())->assertNoContent();
    $notify('shop/redact', $redact, time())->assertNoContent();
    expect($row->fresh())->toBeNull()->and($records['shopify_channel_import']->fresh())->toBeNull()
        ->and($records['shopify_channel_pilot']->fresh()->payload)->toBe([])->and($records['shopify_channel_pilot']->fresh()->result)->toBeNull()
        ->and($records['unrelated_operation']->fresh()->payload['variant'])->toBe('fixture')
        ->and($this->retail->fresh()->access_token)->toBe('unrelated-workspace-grant');
});
