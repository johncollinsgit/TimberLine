<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\ShopifyPrivacyWebhookEvent;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Services\Marketplace\EvergroveChannelInstallation;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->url = 'https://app.theeverbranch.test/integrations/markets-and-makers/channel';
    $this->shop = 'channel-fixture.myshopify.com';
    config(['app.url' => 'https://app.theeverbranch.test', 'evergrove_channel.client_secret' => str_repeat('fixture-only', 4)]);
    $tenant = Tenant::create(['name' => 'Checkout channel fixture', 'slug' => 'mm-channel-fixture']);
    $this->maker = Maker::create(['tenant_id' => $tenant->id, 'name' => 'Fixture maker', 'slug' => 'channel-fixture',
        'status' => 'approved', 'city' => 'Easley', 'story' => 'Fixture']);
    $this->store = ShopifyStore::create(['tenant_id' => $tenant->id, 'store_key' => 'retail', 'store_role' => 'retail',
        'shop_domain' => $this->shop, 'installed_at' => now(), 'access_token' => 'unrelated-retail-token']);
    $this->install = app(EvergroveChannelInstallation::class);
    $this->state = (object) ['created' => 0, 'uninstalled' => false, 'scopes' => ['read_orders', 'read_product_listings',
        'unauthenticated_read_product_listings', 'unauthenticated_write_checkouts']];
    Http::preventStrayRequests();
    Http::fake(function (Request $request) {
        if ($request->url() === 'https://'.$this->shop.'/admin/oauth/access_token') {
            expect($request['client_id'])->toBe(config('evergrove_channel.client_id'))->and($request['client_secret'])->toBe(config('evergrove_channel.client_secret'));
            $n = ($request['grant_type'] === 'refresh_token') ? 2 : 1;

            return Http::response(['access_token' => 'fixture-admin-'.$n, 'refresh_token' => 'fixture-refresh-'.$n, 'expires_in' => 3600, 'refresh_token_expires_in' => 86400]);
        }
        expect($request->url())->toBe('https://'.$this->shop.'/admin/api/2026-10/graphql.json')
            ->and($request->header('X-Shopify-Access-Token')[0])->toStartWith('fixture-admin-');
        if ($this->state->uninstalled) {
            return Http::response([], 401);
        }
        $channel = ['id' => 'gid://shopify/Channel/123', 'accountId' => 'maker-'.$this->maker->id, 'specificationHandle' => 'markets-and-makers-us'];
        $token = ['title' => 'Markets & Makers hosted checkout', 'accessToken' => 'fixture-storefront'];
        if ($request['query'] === EvergroveChannelInstallation::CREATE) {
            expect($request['variables']['input']['accountId'])->toBe($channel['accountId']);
            $this->state->created++;
        }
        $data = match ($request['query']) {
            EvergroveChannelInstallation::IDENTITY => ['shop' => ['id' => 'gid://shopify/Shop/1111', 'myshopifyDomain' => $this->shop, 'plan' => ['partnerDevelopment' => true]],
                'currentAppInstallation' => ['app' => ['apiKey' => config('evergrove_channel.client_id'), 'id' => 'gid://shopify/App/'.config('evergrove_channel.app_id')],
                    'accessScopes' => array_map(fn ($s) => ['handle' => $s], $this->state->scopes)]],
            EvergroveChannelInstallation::CHANNELS => ['channels' => ['nodes' => $this->state->created ? [$channel] : [], 'pageInfo' => ['hasNextPage' => false]]],
            EvergroveChannelInstallation::CREATE => ['channelCreate' => ['channel' => $channel, 'userErrors' => []]],
            EvergroveChannelInstallation::PUBLICATION => ['currentAppInstallation' => ['publication' => ['id' => 'gid://shopify/Publication/123']],
                'shop' => ['storefrontAccessTokens' => ['nodes' => []]]],
            EvergroveChannelInstallation::TOKEN => ['storefrontAccessTokenCreate' => ['storefrontAccessToken' => $token, 'userErrors' => []]],
        };

        return Http::response(['data' => $data]);
    });
});

function mmHostedSession(string $shop, array $claims = []): string
{
    $now = time();

    return JWT::encode(array_replace(['iss' => 'https://'.$shop.'/admin', 'dest' => 'https://'.$shop, 'aud' => config('evergrove_channel.client_id'),
        'sub' => '12345', 'nbf' => $now - 1, 'iat' => $now - 1, 'exp' => $now + 59], $claims), config('evergrove_channel.client_secret'), 'HS256');
}

test('dedicated channel requires both the marketplace owner preparation and the correct authenticated shop and scopes', function () {
    $connect = fn ($token) => $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token]);
    $connect(mmHostedSession($this->shop))->assertForbidden();
    $this->install->prepare($this->maker, 17);
    $connect(mmHostedSession($this->shop, ['aud' => 'unrelated-app']))->assertUnauthorized();
    $connect(mmHostedSession('other.myshopify.com'))->assertForbidden();
    Http::assertNothingSent();
    $this->state->scopes = ['unauthenticated_read_product_listings'];
    $connect(mmHostedSession($this->shop))->assertStatus(423);
    expect($this->install->settings($this->shop))->toBeNull();
});

test('channel setup establishes the merchant publication and refreshes encrypted offline tokens without changing the retail grant', function () {
    $link = $this->install->prepare($this->maker, 17);
    expect(parse_url($link, PHP_URL_HOST))->toBe('admin.shopify.com');
    $token = mmHostedSession($this->shop);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertOk();
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertOk();
    expect($this->state->created)->toBe(1);
    $settings = $this->install->settings($this->shop);
    expect($settings)->toMatchArray(['maker_id' => $this->maker->id, 'admin_token' => 'fixture-admin-1', 'storefront_token' => 'fixture-storefront',
        'mode' => 'test', 'enabled' => true, 'publication_gid' => 'gid://shopify/Publication/123']);
    $row = Operation::where('kind', 'mm_hosted_store_install')->sole();
    expect(DB::table('marketplace_operations')->where('id', $row->id)->value('payload'))->not->toContain('fixture-storefront', 'fixture-admin-1');
    $row->update(['payload' => [...$row->payload, 'expires_at' => now()->timestamp]]);
    expect($this->install->settings($this->shop)['admin_token'])->toBe('fixture-admin-2')
        ->and($this->store->fresh()->access_token)->toBe('unrelated-retail-token');
    $this->maker->update(['status' => 'suspended']);
    expect($this->install->settings($this->shop)['enabled'])->toBeFalse()
        ->and($this->install->settings($this->shop)['admin_token'])->toBe('fixture-admin-2');
});

test('signed lifecycle events revoke only the actual uninstalled grant and route privacy requests to the existing review queue', function () {
    $this->install->prepare($this->maker, 17);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.mmHostedSession($this->shop)])->assertOk();
    $deliver = function ($topic, $data, $secret = null) {
        $raw = json_encode($data, JSON_THROW_ON_ERROR);

        return $this->call('POST', $this->url.'/webhooks', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => $topic, 'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $this->shop, 'HTTP_X_SHOPIFY_TRIGGERED_AT' => gmdate(DATE_ATOM),
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $secret ?? config('evergrove_channel.client_secret'), true))], $raw);
    };
    $event = ['id' => 1111, 'myshopify_domain' => $this->shop];
    $deliver('app/uninstalled', $event, 'wrong-secret')->assertUnauthorized();
    $deliver('app/uninstalled', $event)->assertNoContent();
    expect($this->install->settings($this->shop))->not->toBeNull();
    $this->state->uninstalled = true;
    $deliver('app/uninstalled', $event)->assertNoContent();
    expect($this->install->settings($this->shop))->toBeNull();
    $event = ['shop_id' => 1111, 'shop_domain' => $this->shop, 'customer' => ['id' => 15], 'orders_to_redact' => [100]];
    $deliver('customers/redact', $event)->assertNoContent();
    $deliver('customers/redact', $event)->assertNoContent();
    expect(ShopifyPrivacyWebhookEvent::where('topic', 'customers/redact')->sole()->payload_summary['order_ids'])->toBe([100]);
    $deliver('shop/redact', ['shop_id' => 1111, 'shop_domain' => $this->shop])->assertNoContent();
    expect(Operation::where('kind', 'mm_hosted_store_install')->exists())->toBeFalse();
});

test('embedded home verifies the signed launch before allowing the Shopify admin to frame the channel', function () {
    $params = ['shop' => $this->shop, 'timestamp' => now()->timestamp];
    $this->get($this->url.'?'.http_build_query($params))->assertForbidden();
    $params['hmac'] = hash_hmac('sha256', http_build_query($params, '', '&', PHP_QUERY_RFC3986), config('evergrove_channel.client_secret'));
    $this->get($this->url.'?'.http_build_query($params))->assertOk()->assertSee('Connect your shop')
        ->assertHeader('Content-Security-Policy', 'frame-ancestors https://admin.shopify.com https://'.$this->shop."; base-uri 'none'; object-src 'none'");
    $this->get($this->url.'?'.http_build_query([...$params, 'shop' => 'another.myshopify.com']))->assertForbidden();
});
