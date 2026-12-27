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
use Illuminate\Support\Str;

beforeEach(function () {
    $this->url = 'https://app.theeverbranch.test/integrations/markets-and-makers/channel';
    $this->shop = 'channel-fixture.myshopify.com';
    config(['app.url' => 'https://app.theeverbranch.test', 'evergrove_channel.client_secret' => str_repeat('fixture-only', 4)]);
    $tenant = Tenant::create(['name' => 'Checkout channel fixture', 'slug' => 'mm-channel-fixture']);
    $this->maker = Maker::create(['tenant_id' => $tenant->id, 'name' => 'Fixture maker', 'slug' => 'channel-fixture',
        'status' => 'approved', 'city' => 'Easley', 'story' => 'Fixture']);
    $this->store = ShopifyStore::create(['tenant_id' => $tenant->id, 'store_key' => 'retail', 'store_role' => 'retail',
        'shop_domain' => $this->shop, 'installed_at' => now(), 'access_token' => 'unrelated-retail-token']);
    $this->signer = \App\Models\Marketplace\Identity::create(['email' => 'channel-signer@example.test', 'active' => true]);
    $this->maker->memberships()->create(['identity_id' => $this->signer->id, 'active' => true, 'role' => 'owner']);
    $this->consent = ['data_agreement' => '1', 'agreement_store' => $this->shop, 'agreement_digest' => \App\Services\Marketplace\ChannelAgreement::digest()];
    $this->install = app(EvergroveChannelInstallation::class);
    $this->state = (object) ['created' => 0, 'uninstalled' => false, 'scopes' => ['read_orders', 'read_product_listings', 'read_publications',
        'unauthenticated_read_product_listings', 'unauthenticated_write_checkouts']];
    Http::preventStrayRequests();
    Http::fake(function (Request $request) {
        if ($request->url() === 'https://partners.shopify.com/123/api/2026-10/graphql.json') {
            expect($request['query'])->toBe(\App\Services\Marketplace\ShopifyChannelCommission::SUBSCRIPTION)
                ->and($request['variables'])->toBe(['app' => 'gid://shopify/App/'.config('evergrove_channel.app_id'), 'shop' => 'gid://shopify/Shop/1111']);
            if ($this->state->billingTimeout ?? false) {
                throw new \Illuminate\Http\Client\ConnectionException('Fixture timeout');
            }

            return Http::response(['data' => ['activeSubscription' => $this->state->billingPlan ?? null]]);
        }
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
        $channel = ['id' => 'gid://shopify/Channel/123', 'accountId' => 'maker-'.$this->maker->id, 'specificationHandle' => 'markets-and-makers-us', 'activeRegions' => ['US']];
        $token = ['title' => 'Markets & Makers hosted checkout', 'accessToken' => 'fixture-storefront'];
        if ($request['query'] === EvergroveChannelInstallation::CREATE) {
            expect($request['variables']['input']['accountId'])->toBe($channel['accountId']);
            $this->state->created++;
        }
        $data = match ($request['query']) {
            EvergroveChannelInstallation::PUBLISHED => $request['variables']['id'] === 'gid://shopify/Publication/123' ? [
                'shop' => ['id' => $this->state->resultShop ?? 'gid://shopify/Shop/1111', 'myshopifyDomain' => $this->state->resultDomain ?? $this->shop],
                'publishedProductsCount' => ['count' => $this->state->productCount ?? 7, 'precision' => 'EXACT'],
                'publication' => ['id' => $this->state->publicationId ?? $request['variables']['id'], 'products' => [
                    'nodes' => $this->state->nodes ?? [['legacyResourceId' => '501', 'title' => 'Mug'], ['legacyResourceId' => '502', 'title' => 'Bowl']],
                    'pageInfo' => ['hasNextPage' => $this->state->hasNextPage ?? ! $request['variables']['after'], 'endCursor' => 'page-two'],
                ]],
            ] : [],
            \App\Services\Marketplace\DirectShopifyCatalog::OPTIONS => ['product' => $this->state->pages[$request['variables']['after']]],
            \App\Services\Marketplace\DirectShopifyCatalog::PAGE => [
                'shop' => ['myshopifyDomain' => $this->shop, 'currencyCode' => 'USD'],
                'publication' => ['id' => $request['variables']['pub'], 'products' => ['nodes' => $this->state->published, 'pageInfo' => ['hasNextPage' => false]]]],
            EvergroveChannelInstallation::IDENTITY => ['shop' => ['id' => 'gid://shopify/Shop/1111', 'myshopifyDomain' => $this->shop, 'plan' => ['partnerDevelopment' => true]],
                'currentAppInstallation' => ['app' => ['apiKey' => config('evergrove_channel.client_id'), 'id' => 'gid://shopify/App/'.config('evergrove_channel.app_id')],
                    'accessScopes' => array_map(fn ($s) => ['handle' => $s], $this->state->scopes)]],
            \App\Services\Marketplace\MarketplaceHostedShopify::WALLET => [
                'shop' => ['id' => $this->state->walletShop ?? 'gid://shopify/Shop/1111', 'myshopifyDomain' => $this->shop,
                    'paymentSettings' => ['supportedDigitalWallets' => $this->state->wallets ?? ['SHOPIFY_PAY']]],
                'currentAppInstallation' => ['app' => ['id' => $this->state->walletApp ?? 'gid://shopify/App/'.config('evergrove_channel.app_id')]],
            ],
            \App\Services\Marketplace\MarketplaceHostedShopify::GRANT => [
                'shop' => ['id' => $this->state->grantShop ?? 'gid://shopify/Shop/1111', 'myshopifyDomain' => $this->shop, 'currencyCode' => 'USD',
                    'primaryDomain' => ['host' => $this->shop], 'plan' => ['partnerDevelopment' => $this->state->grantDevelopment ?? true]],
                'currentAppInstallation' => ['app' => ['id' => 'gid://shopify/App/'.config('evergrove_channel.app_id')],
                    'accessScopes' => array_map(fn ($s) => ['handle' => $s], $this->state->scopes)],
            ],
            EvergroveChannelInstallation::CHANNELS => ['channels' => ['nodes' => [...($this->state->others ?? []), ...($this->state->created ? [$channel] : [])], 'pageInfo' => ['hasNextPage' => false]]],
            EvergroveChannelInstallation::CREATE => ['channelCreate' => ['channel' => $channel, 'userErrors' => []]],
            EvergroveChannelInstallation::PUBLICATIONS => ['publications' => ['nodes' => [
                ['id' => 'gid://shopify/Publication/77', 'channels' => ['nodes' => [['id' => 'gid://shopify/Channel/77']], 'pageInfo' => ['hasNextPage' => false]]],
                ['id' => 'gid://shopify/Publication/123', 'channels' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'cursor']]],
                ...($this->state->duplicatePublications ?? []),
            ], 'pageInfo' => ['hasNextPage' => false]]],
            EvergroveChannelInstallation::PUBLICATION_CHANNELS => ['publication' => ['channels' => ['nodes' => [['id' => $channel['id']]], 'pageInfo' => ['hasNextPage' => false]]]],
            EvergroveChannelInstallation::TOKENS => ['shop' => ['storefrontAccessTokens' => ['nodes' => []]]],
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

test('partner and store registrations isolate sessions, secrets and installation identities', function () {
    $key = 'EVERGROVE_MARKET_CHANNEL_PARTNER_APP';
    $secrets = ['EVERGROVE_MARKET_CHANNEL_CLIENT_SECRET' => 'qa-fixture', 'EVERGROVE_MARKET_CHANNEL_PARTNER_SECRET' => 'partner-fixture'];
    $prior = array_intersect_key($_ENV, $secrets + [$key => null]);
    try {
        $_ENV = $secrets + $_ENV;
        $_ENV[$key] = 'false';
        $qa = require config_path('evergrove_channel.php');
        $_ENV[$key] = 'true';
        $partner = require config_path('evergrove_channel.php');
    } finally {
        $_ENV = $prior + array_diff_key($_ENV, $secrets + [$key => null]);
    }

    $dir = base_path('apps/markets-and-makers-channel/');
    $qaToml = file_get_contents($dir.'shopify.app.toml');
    $partnerToml = file_get_contents($dir.'shopify.app.partner.toml');
    expect($partner['app_id'])->toBe('461063225345')
        ->and($partner['client_secret'] === 'partner-fixture')->toBeTrue()
        ->and($qa['client_secret'] === 'qa-fixture')->toBeTrue()
        ->and($qa['app_id'])->toBe('457023356929')
        ->and($partner['handle'])->toBe('markets-makers-1')
        ->and($qa['handle'])->toBe('markets-makers')
        ->and($partner['client_id'])->not->toBe($qa['client_id'])
        ->and($partnerToml)->toContain('client_id = "'.$partner['client_id'].'"')
        ->and($partnerToml)->toContain(',write_resource_feedbacks,',
            'include_fields = ["id", "myshopify_domain"]',
            'include_fields = ["id", "updated_at", "note_attributes"]',
            'include_fields = ["id", "order_id"]',
            'compliance_topics = ["customers/data_request", "customers/redact", "shop/redact"]')
        ->and($qaToml)->not->toContain('write_resource_feedbacks');
    // Preserve all the QA topics and destinations when splitting out the smaller refund payload.
    $subscriptions = static function (string $toml): array {
        $subscriptions = [];
        foreach (array_slice(explode('[[webhooks.subscriptions]]', $toml), 1) as $block) {
            preg_match('/topics = (\[.*\])/', $block, $topics);
            preg_match('/uri = "([^"]+)"/', $block, $uri);
            foreach (json_decode($topics[1], true, flags: JSON_THROW_ON_ERROR) as $topic) {
                $subscriptions[$topic] = $uri[1];
            }
        }
        ksort($subscriptions);

        return $subscriptions;
    };
    $config = static fn (string $toml) => Str::before($toml, '[[webhooks.subscriptions]]');
    expect($subscriptions($partnerToml))->toBe($subscriptions($qaToml))
        ->and(str_replace(',write_resource_feedbacks', '', $config($partnerToml)))->toBe(str_replace($qa['client_id'], $partner['client_id'], $config($qaToml)));

    config(['evergrove_channel.client_id' => $qa['client_id']]);
    $token = mmHostedSession($this->shop);
    $this->install->prepare($this->maker, $this->signer->id, $this->consent);
    config(['evergrove_channel.client_id' => $partner['client_id'], 'evergrove_channel.app_id' => $partner['app_id']]);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.mmHostedSession($this->shop)])->assertForbidden();
    Http::assertNothingSent();
});

test('dedicated channel requires both the marketplace owner preparation and the correct authenticated shop and scopes', function () {
    $connect = fn ($token) => $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token]);
    $connect(mmHostedSession($this->shop))->assertForbidden();
    $this->install->prepare($this->maker, $this->signer->id, $this->consent);
    $connect(mmHostedSession($this->shop, ['aud' => 'unrelated-app']))->assertUnauthorized();
    $connect(mmHostedSession('other.myshopify.com'))->assertForbidden();
    Http::assertNothingSent();
    $this->state->scopes = ['unauthenticated_read_product_listings'];
    $connect(mmHostedSession($this->shop))->assertStatus(423);
    expect($this->install->settings($this->shop))->toBeNull();
});

test('channel setup establishes the merchant publication and refreshes encrypted offline tokens without changing the retail grant', function () {
    $link = $this->install->prepare($this->maker, $this->signer->id, $this->consent);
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

test('email-only customer requests use a sealed lookup when Shopify sends no customer id', function (string $topic) {
    $email = 'guest@example.test';
    $deliver = function ($customer, $secret = null) use ($topic) {
        $raw = json_encode(['shop_id' => 1111, 'shop_domain' => $this->shop, 'customer' => $customer], JSON_THROW_ON_ERROR);

        return $this->call('POST', $this->url.'/webhooks', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => $topic, 'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $this->shop,
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $secret ?? config('evergrove_channel.client_secret'), true))], $raw);
    };
    $deliver(['email' => $email], 'unverified')->assertUnauthorized();
    $deliver(['email' => 'invalid'])->assertStatus(400);
    $deliver([])->assertStatus(400);
    expect(ShopifyPrivacyWebhookEvent::count())->toBe(0);
    $deliver(['email' => $email])->assertNoContent();
    $deliver(['email' => $email])->assertNoContent();
    $event = ShopifyPrivacyWebhookEvent::where('topic', $topic)->sole();
    expect($event->action_required)->toBeTrue()
        ->and($event->toJson())->not->toContain($email)
        ->and(\Illuminate\Support\Facades\Crypt::decryptString($event->payload_summary['customer_email_encrypted']))->toBe($email);
    $deliver(['id' => 123, 'email' => $email])->assertNoContent();
    $event = ShopifyPrivacyWebhookEvent::latest('id')->first();
    $raw = $event->getRawOriginal('payload_summary');
    expect($raw)->toContain('lookup_encrypted')->not->toContain('customer_id', 'order_ids', 'shop_id');
    expect($event->payload_summary)->toHaveKey('customer_id', 123)->not->toHaveKey('customer_email_encrypted')
        ->and($event->toJson())->not->toContain($email);
    $event->update(['status' => ShopifyPrivacyWebhookEvent::STATUS_COMPLETED]);
    $deliver(['id' => 123, 'email' => $email])->assertNoContent();
    expect($event->refresh()->action_required)->toBeFalse()->and($event->shop_domain)->toBeNull()
        ->and($event->payload_summary)->toBe(['app' => 'markets-and-makers'])->and($event->reviewed_at)->not->toBeNull();
})->with(['customers/data_request', 'customers/redact']);

test('signed lifecycle events revoke only the actual uninstalled grant and route privacy requests to the existing review queue', function () {
    $this->install->prepare($this->maker, $this->signer->id, $this->consent);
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
    $remaining = Operation::where('kind', 'mm_hosted_store_install')->sole()->payload;
    expect(array_keys($remaining))->toEqualCanonicalizing(['shop_gid', 'installed_at']);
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

test('US channel selection ignores unrelated regions and refuses duplicate publications for the same maker channel', function () {
    $this->install->prepare($this->maker, $this->signer->id, $this->consent);
    $this->state->others = [['id' => 'gid://shopify/Channel/77', 'accountId' => 'maker-'.$this->maker->id,
        'specificationHandle' => 'markets-and-makers-ca', 'activeRegions' => ['CA']]];
    $this->state->duplicatePublications = [['id' => 'gid://shopify/Publication/456', 'channels' => ['nodes' => [['id' => 'gid://shopify/Channel/123']], 'pageInfo' => ['hasNextPage' => false]]]];
    $connect = fn () => $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.mmHostedSession($this->shop)]);
    $connect()->assertStatus(423);
    expect($this->install->settings($this->shop))->toBeNull();
    $this->state->duplicatePublications = [];
    $connect()->assertOk();
    expect($this->install->settings($this->shop))->toMatchArray(['channel_gid' => 'gid://shopify/Channel/123', 'publication_gid' => 'gid://shopify/Publication/123']);
});

test('only an owner of the maker can launch Shopify setup through the public marketplace', function () {
    config(['marketplace.host' => 'maker-channel.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify']);
    \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/evergrove-market-channel.php'));
    $routes = new \Illuminate\Routing\RouteCollection;
    foreach (collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->sortBy(fn ($route) => $route->getName() === 'marketplace.public.channel.prepare' ? 0 : 1) as $route) {
        $routes->add($route);
    }
    \Illuminate\Support\Facades\Route::setRoutes($routes);
    $url = 'https://maker-channel.test/maker/'.$this->maker->id.'/store-catalog/channel';
    $member = \App\Models\Marketplace\Identity::create(['email' => 'channel-owner@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $member->id])->post($url, ['connect' => 1])->assertForbidden();
    \App\Models\Marketplace\Membership::create(['identity_id' => $member->id, 'maker_id' => $this->maker->id, 'active' => true, 'role' => 'owner']);
    $this->post($url, ['connect' => 1])->assertSessionHasErrors('data_agreement');
    $this->post($url, ['connect' => 1, 'agreement_digest' => 'stale'] + $this->consent)->assertSessionHasErrors('data_agreement');
    $this->post($url, ['connect' => 1, 'agreement_store' => 'other.myshopify.com'] + $this->consent)->assertSessionHasErrors('data_agreement');
    expect(Operation::where('kind', 'mm_data_agreement')->count())->toBe(0);
    $this->post($url, ['connect' => 1] + $this->consent)->assertRedirect('https://admin.shopify.com/store/channel-fixture/oauth/install?client_id='.config('evergrove_channel.client_id'));
    expect(Operation::where('kind', 'mm_hosted_store_install')->sole()->payload['owner_id'])->toBe($member->id);
});

test('a connected owner can choose Shop Pay without releasing marketplace or Shopify orders', function (bool $direct) {
    config(['marketplace.host' => 'maker-channel.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.shop_pay_enabled' => false, 'evergrove_channel.paid_enabled' => false]);
    \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new \Illuminate\Routing\RouteCollection;
    foreach (collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $r) {
        $routes->add($r);
    }
    \Illuminate\Support\Facades\Route::setRoutes($routes);
    $this->withoutVite();
    $token = mmHostedSession($this->shop);
    $this->state->published = [];
    if ($direct) {
        $this->maker->update(['tenant_id' => null]);
        $this->install->prepareDirect($this->install->startFromShopify($token), $this->maker, $this->signer->id, $this->consent);
    } else {
        $this->install->prepare($this->maker, $this->signer->id, $this->consent);
    }
    $this->install->connect($token);
    $preferences = app(\App\Services\Marketplace\HostedShopPay::class);
    $option = fn () => $preferences->options($this->maker, $this->signer->id)[0];
    $catalog = 'https://maker-channel.test/maker/'.$this->maker->id.'/store-catalog';
    $url = $catalog.'/shop-pay/'.$option()['id'];
    $data = ['enabled' => '1', 'revision' => $option()['revision']];
    expect($option()['enabled'])->toBeFalse();
    $other = \App\Models\Marketplace\Identity::create(['email' => 'other-maker@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->post($url, $data)->assertForbidden();
    $this->maker->memberships()->create(['identity_id' => $other->id, 'active' => true, 'role' => 'owner']);
    $this->post($url, $data)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->signer->id]);
    $report = $catalog.'/checkout/'.$option()['id'];
    $requestCount = Http::recorded()->count();
    $this->get($report)->assertOk()->assertSeeTextInOrder(['Catalog', '0 shared variants', 'App billing', 'Test store', 'Live checkout', 'Test only'])
        ->assertDontSeeText('Check Shopify billing');
    $this->post($report)->assertConflict();
    expect(Http::recorded()->count())->toBe($requestCount);
    if ($direct) {
        $this->get($catalog)->assertOk()
            ->assertSeeTextInOrder(['Choose products', 'Shop Pay', 'Enable Shop Pay', 'Agreement receipts'])
            ->assertSeeTextInOrder(['Catalog connected', 'Shopify checkout', 'Test only', 'View checkout status'])
            ->assertSee($report, false)
            ->assertDontSeeText('Review Shopify billing')
            ->assertSee('id="shop-pay"', false)
            ->assertDontSee('fixture-admin-');
        if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
            $this->withVite();
            $directory = storage_path('framework/testing/marketplace-console');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/shop-settings.html', $this->get($catalog)->assertOk()->getContent());
            file_put_contents($directory.'/shop-pay.html', $this->get($catalog.'?payments=1')->assertOk()->getContent());
            file_put_contents($directory.'/shop-checkout-test.html', $this->get($report)->assertOk()->getContent());
        }
    }
    $this->state->wallets = ['APPLE_PAY'];
    $this->post($url, $data)->assertSessionHasErrors('shop_pay');
    $this->state->wallets = ['SHOPIFY_PAY'];
    $this->state->walletShop = 'gid://shopify/Shop/123';
    $this->post($url, $data)->assertSessionHasErrors('shop_pay');
    unset($this->state->walletShop);
    $this->state->walletApp = 'gid://shopify/App/999';
    $this->post($url, $data)->assertSessionHasErrors('shop_pay');
    unset($this->state->walletApp);
    expect($option()['enabled'])->toBeFalse();
    $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
    expect($option()['enabled'])->toBeTrue()
        ->and($this->install->settings($this->shop)['hosted_shop_pay'])->toBeTrue()
        ->and(config('marketplace.shop_pay_enabled'))->toBeFalse()
        ->and(Operation::where('kind', 'hosted_store_terms')->count())->toBe(0)
        ->and(\App\Models\Marketplace\Checkout::count())->toBe(0);
    $row = new \App\Models\Marketplace\ChannelVariant([
        'maker_id' => $this->maker->id, 'shop_domain' => $this->shop,
        'channel_installation_id' => $direct ? $option()['id'] : null, 'shopify_store_id' => $direct ? null : $this->store->id,
    ]);
    expect(\App\Services\Marketplace\MarketplaceHostedShopify::offersShopPay($row))->toBeTrue();
    $row->maker_id = $this->maker->id + 1;
    expect(\App\Services\Marketplace\MarketplaceHostedShopify::offersShopPay($row))->toBeFalse();
    $row->maker_id = $this->maker->id;
    if ($direct) {
        $response = $this->get($catalog.'?payments=1')->assertOk()->assertSee('Hide Shop Pay')
            ->assertSeeText('Test only')->assertDontSeeText('Review Shopify billing');
        if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
            file_put_contents($directory.'/shop-pay-selected.html', $response->getContent());
        }
    }
    $this->post($url, $data)->assertSessionHasErrors('shop_pay');
    $this->state->uninstalled = true;
    $this->post($url, ['enabled' => 0, 'revision' => $option()['revision']])->assertRedirect()->assertSessionHasNoErrors();
    expect($option()['enabled'])->toBeFalse()->and(\App\Services\Marketplace\MarketplaceHostedShopify::offersShopPay($row))->toBeFalse();
})->with([true, false]);

test('Shopify billing status checks the exact installation without enabling checkout', function () {
    config([
        'marketplace.host' => 'maker-channel.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'evergrove_channel.paid_enabled' => true, 'evergrove_channel.partner_id' => '123', 'evergrove_channel.partner_token' => 'fixture',
    ]);
    \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new \Illuminate\Routing\RouteCollection;
    foreach (collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $r) {
        $routes->add($r);
    }
    \Illuminate\Support\Facades\Route::setRoutes($routes);
    if (! getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withoutVite();
    }
    $this->maker->update(['tenant_id' => null]);
    $this->state->published = [];
    $token = mmHostedSession($this->shop);
    $this->install->prepareDirect($this->install->startFromShopify($token), $this->maker, $this->signer->id, $this->consent);
    $this->install->connect($token);
    $install = Operation::where('kind', 'mm_direct_store_install')->sole();
    $install->update(['payload' => [...$install->payload, 'mode' => 'live']]);
    $original = $install->payload;
    $base = 'https://maker-channel.test/maker/'.$this->maker->id;
    $url = $base.'/store-catalog/checkout/'.$install->id;
    $requests = Http::recorded()->count();
    $this->get($url)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->signer->id]);
    $this->get($base.'/store-catalog/checkout/'.($install->id + 1))->assertNotFound();
    $response = $this->get($url)->assertOk()->assertSeeTextInOrder(['App billing', 'Unchecked', 'Live checkout', 'Off', 'Check Shopify billing'])
        ->assertDontSee('fixture-admin')->assertDontSee('fixture-refresh')->assertDontSee('fixture-storefront');
    expect(Http::recorded()->count())->toBe($requests);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $directory = storage_path('framework/testing/marketplace-console');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/shop-checkout-live.html', $response->getContent());
    }

    $this->post($url)->assertStatus(303)->assertRedirect($url);
    $this->get($url)->assertSeeTextInOrder(['Billing unconfirmed', 'Live checkout', 'Off', 'Review app plan'])
        ->assertSee('https://admin.shopify.com/store/channel-fixture/charges/'.config('evergrove_channel.handle').'/pricing_plans', false);

    $this->state->billingPlan = \Tests\Support\ShopifyCommissionPlan::forShop($this->shop, $original['shop_gid'], 'gid://shopify/App/'.config('evergrove_channel.app_id'));
    $this->post($url)->assertStatus(303);
    $response = $this->get($url)->assertSeeTextInOrder(['Billing verified', 'Live checkout', 'Off']);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        file_put_contents($directory.'/shop-checkout-verified.html', $response->getContent());
    }

    $this->state->billingTimeout = true;
    $this->post($url)->assertStatus(303);
    $this->get($url)->assertSeeText('Shopify is unreachable')->assertDontSeeText('Billing verified');
    expect($install->fresh()->payload)->toBe($original)
        ->and(\App\Models\Marketplace\Setting::find(1))->toBeNull()
        ->and(\App\Models\Marketplace\Checkout::count())->toBe(0);
    $install->update(['status' => 'disconnected']);
    $this->get($url)->assertNotFound();
});

test('the Shop Pay choice expires when its installation changes', function () {
    $this->install->prepare($this->maker, $this->signer->id, $this->consent);
    $this->install->connect(mmHostedSession($this->shop));
    $preferences = app(\App\Services\Marketplace\HostedShopPay::class);
    $option = $preferences->options($this->maker, $this->signer->id)[0];
    $preferences->save($this->maker, $this->signer->id, $option['id'], $option['revision'], true);
    $install = Operation::findOrFail($option['id']);
    $data = $install->payload;
    foreach (['installed_at' => $data['installed_at'] + 1, 'channel_gid' => 'changed', 'publication_gid' => 'changed', 'mode' => 'live'] as $field => $value) {
        $install->update(['payload' => [...$data, $field => $value]]);
        expect($this->install->settings($this->shop)['hosted_shop_pay'])->toBeFalse();
    }
    $install->update(['status' => 'revoked']);
    expect($preferences->options($this->maker, $this->signer->id))->toBe([]);
});

test('an abandoned setup expires without reserving the shop for the wrong maker', function () {
    $this->install->prepare($this->maker, $this->signer->id, $this->consent);
    $second = Maker::create(['tenant_id' => $this->maker->tenant_id, 'name' => 'Second maker', 'slug' => 'other-channel-maker',
        'status' => 'approved', 'city' => 'Easley', 'story' => 'Fixture']);
    $install = $this->install;
    $second->memberships()->create(['identity_id' => $this->signer->id, 'active' => true, 'role' => 'owner']);
    expect(fn () => $install->prepare($second, $this->signer->id, $this->consent))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->travel(31)->minutes();
    $install->prepare($second, $this->signer->id, $this->consent);
    expect(Operation::where('kind', 'mm_hosted_store_install')->sole()->payload['maker_id'])->toBe($second->id);
});

test('a pending shop privately tracks its published Shopify variants and only its approved owner can share them', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $this->maker->update(['tenant_id' => null, 'status' => 'pending']);
    $token = mmHostedSession($this->shop);
    $handle = $this->install->startFromShopify($token);
    $owner = $this->signer->id;
    expect(fn () => $this->install->prepareDirect($handle, $this->maker, $owner, []))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    $this->install->prepareDirect($handle, $this->maker, $owner, $this->consent);
    expect($this->install->panel($this->shop))->toMatchArray(['privatePreview' => true, 'state' => 'prepared', 'profile' => null]);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.mmHostedSession($this->shop, ['sub' => '999'])])->assertForbidden();
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertOk();
    $catalog = app(\App\Services\Marketplace\DirectShopifyCatalog::class);
    $install = $catalog->connections($this->maker, $owner)->sole();
    expect($this->install->panel($this->shop))->toMatchArray(['privatePreview' => true, 'state' => 'preview',
        'makerId' => $this->maker->id, 'storeId' => $install->id, 'profile' => null, 'visible' => 0, 'checkoutSelected' => false])
        ->and($catalog->connections($this->maker, $owner + 1)->count())->toBe(0)
        ->and($catalog->connections($this->maker)->count())->toBe(0)
        ->and($this->install->settings($this->shop))->toBeNull()
        ->and($install->payload['storefront_token'])->toBeNull()
        ->and(\App\Services\Marketplace\StoreOrderChannels::connections($this->maker))->toBeEmpty();
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SyncDirectShopifyCatalog::class);
    $variant = ['legacyResourceId' => '11', 'price' => '18.50', 'title' => 'Fern green', 'inventoryItem' => ['tracked' => true],
        'media' => ['nodes' => [['image' => ['url' => 'https://cdn.shopify.com/green.jpg']]]]];
    $this->state->published = [['id' => 'gid://shopify/Product/10', 'legacyResourceId' => '10', 'title' => 'Mug',
        'status' => 'ACTIVE', 'publishedOnPublication' => true, 'variants' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]]]];
    foreach ([2, 1, 0, 4] as $quantity) {
        $this->state->published[0]['variants']['nodes'] = [
            [...$variant, 'sellableOnlineQuantity' => $quantity, 'availableForSale' => $quantity > 0],
            [...$variant, 'legacyResourceId' => '12', 'inventoryItem' => ['tracked' => false], 'sellableOnlineQuantity' => 99, 'availableForSale' => true],
        ];
        $catalog->sync($install->id);
        $items = $catalog->preview($install)['items'];
        expect($items)->toHaveCount(2)
            ->and($items[0])->toMatchArray(['quantity' => $quantity, 'available' => $quantity > 0,
                'option' => 'Fern green', 'photo' => 'https://cdn.shopify.com/green.jpg', 'price' => 1850])
            ->and($items[0]['checked_at'])->not->toBeNull()
            ->and($items[1]['quantity'])->toBeNull()
            ->and(\App\Models\Marketplace\ChannelVariant::where('visible', true)->count())->toBe(0);
    }

    $scope = ['include' => ['11'], 'exclude' => ['12'], 'future' => false];
    $publish = fn ($actor) => DB::transaction(fn () => $catalog->share($install, $scope, $actor));
    expect(fn () => $publish($owner))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->maker->update(['status' => 'approved']);
    \App\Models\Marketplace\ChannelVariant::query()->update(['checked_at' => now()->subMinutes(61)]);
    expect($catalog->preview($install)['items'])->toBeEmpty();
    expect(fn () => $publish($owner))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $catalog->sync($install->id);
    expect(fn () => $publish($owner + 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(\App\Models\Marketplace\ChannelVariant::publiclyVisible()->count())->toBe(0)
        ->and($this->install->settings($this->shop))->toBeNull();
    Http::assertNotSent(fn (Request $request) => in_array($request['query'] ?? '', [
        EvergroveChannelInstallation::TOKENS, EvergroveChannelInstallation::TOKEN, \App\Services\Marketplace\ShopifyProductFeedback::SUBMIT,
    ], true));
    $publish($owner);
    expect($install->fresh()->status)->toBe('connected')
        ->and(\App\Models\Marketplace\ChannelVariant::publiclyVisible()->sole()->variant_id)->toBe('11')
        ->and($this->install->settings($this->shop)['storefront_token'])->toBe('fixture-storefront');
});

test('loss of Shopify preview authority stops catalog access and keeps the selection private', function (string $reason) {
    \Illuminate\Support\Facades\Queue::fake();
    $this->maker->update(['tenant_id' => null, 'status' => 'pending']);
    $token = mmHostedSession($this->shop);
    $this->install->prepareDirect($this->install->startFromShopify($token), $this->maker, $this->signer->id, $this->consent);
    $this->install->connect($token);
    $catalog = app(\App\Services\Marketplace\DirectShopifyCatalog::class);
    $install = $catalog->connections($this->maker, $this->signer->id)->sole();
    $draft = app(\App\Services\Marketplace\ShopIntake::class)->draft($this->maker);
    $draft->fill(['status' => 'draft', 'payload' => ['type' => 'shopify', 'install_id' => $install->id]])->save();
    if ($reason === 'revoked') {
        $this->state->uninstalled = true;
        $this->install->revoke($this->shop, '1111', now()->timestamp, false);
        expect($draft->fresh())->toBeNull()->and($install->fresh()->status)->toBe('revoked');
    } elseif ($reason === 'agreement') {
        Operation::where('kind', 'mm_data_agreement')->update(['status' => 'withdrawn']);
    } elseif ($reason === 'membership') {
        $this->maker->memberships()->update(['active' => false]);
    } elseif ($reason === 'inactive') {
        $this->signer->update(['active' => false]);
    } else {
        $this->maker->update(['status' => 'suspended']);
    }
    $catalog->sync($install->id);
    expect($catalog->connections($this->maker, $this->signer->id)->count())->toBe(0)
        ->and($this->install->settings($this->shop))->toBeNull();
    expect(fn () => $catalog->preview($install))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertNotSent(fn (Request $request) => ($request['query'] ?? null) === \App\Services\Marketplace\DirectShopifyCatalog::PAGE);
})->with(['revoked', 'agreement', 'membership', 'inactive', 'suspended']);

test('an independent shop connects from Shopify and only its published variants follow the source', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $this->maker->update(['tenant_id' => null]);
    $this->store->delete();
    $owner = \App\Models\Marketplace\Identity::create(['email' => 'independent@example.test', 'active' => true]);
    \App\Models\Marketplace\Membership::create(['identity_id' => $owner->id, 'maker_id' => $this->maker->id, 'active' => true, 'role' => 'owner']);
    $token = mmHostedSession($this->shop);
    $handle = $this->install->startFromShopify($token);
    $this->install->prepareDirect($handle, $this->maker, $owner->id, $this->consent);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.mmHostedSession($this->shop, ['sub' => '999'])])->assertForbidden();
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertOk();
    $settings = $this->install->settings($this->shop);
    expect($settings)->toMatchArray(['enabled' => true, 'direct' => true, 'maker_id' => $this->maker->id]);
    expect(ShopifyStore::count())->toBe(0);
    $variant = ['legacyResourceId' => '11', 'title' => 'Medium', 'sku' => 'YETI-PRIVATE-M', 'sellableOnlineQuantity' => 19, 'price' => '30.00', 'availableForSale' => true,
        'inventoryItem' => ['requiresShipping' => true, 'measurement' => ['weight' => ['value' => 170, 'unit' => 'GRAMS']]]];
    $shirt = ['id' => 'gid://shopify/Product/10', 'legacyResourceId' => '10', 'title' => 'Yeti tee', 'status' => 'ACTIVE', 'publishedOnPublication' => true,
        'featuredMedia' => ['image' => ['url' => 'https://cdn.shopify.com/shirt.jpg']], 'variants' => ['nodes' => [$variant], 'pageInfo' => ['hasNextPage' => false]]];
    $candle = [...$shirt, 'title' => 'Private candle', 'publishedOnPublication' => false];
    $this->state->published = [$shirt, $candle];
    $catalog = app(\App\Services\Marketplace\DirectShopifyCatalog::class);
    $run = fn () => $catalog->sync($settings['installation_id']);
    $run();
    expect(\App\Models\Marketplace\ChannelVariant::publiclyVisible()->count())->toBe(0);
    $install = $catalog->connections($this->maker)->sole();
    expect(array_column($catalog->preview($install)['items'], 'key'))->toBe(['11'])
        ->and($catalog->preview($install)['items'][0]['weight_oz'])->toBe(5.997);
    $catalog->share($install, ['include' => ['11'], 'exclude' => [], 'future' => false]);
    $row = \App\Models\Marketplace\ChannelVariant::publiclyVisible()->sole();
    expect($row->sourceReference($this->maker))->toBe(['product_id' => '10', 'variant_id' => '11', 'sku' => 'YETI-PRIVATE-M', 'quantity' => 19])
        ->and($row->toJson())->not->toContain('YETI-PRIVATE-M', 'seller_reference', 'stock');
    expect($row->title)->toBe('Yeti tee')->and($row->snapshot['price_cents'])->toBe(3000)->and($row->shopify_store_id)->toBeNull();
    $this->state->published[0]['variants']['nodes'][0]['price'] = '32.00';
    $this->state->published[0]['featuredMedia']['image']['url'] = 'https://cdn.shopify.com/new.jpg';
    $this->state->published[0]['variants']['nodes'][] = [...$variant, 'legacyResourceId' => '12'];
    $run();
    expect(\App\Models\Marketplace\ChannelVariant::publiclyVisible()->sole()->variant_id)->toBe('11');
    expect($row->fresh()->snapshot)->toMatchArray(['price_cents' => 3200, 'photo' => 'https://cdn.shopify.com/new.jpg']);
    $this->state->published[0]['variants']['nodes'][0]['media']['nodes'] = [['image' => ['url' => 'https://cdn.shopify.com/medium.jpg']]];
    $run();
    expect($row->fresh()->snapshot['photos'])->toBe(['https://cdn.shopify.com/medium.jpg', 'https://cdn.shopify.com/new.jpg']);
    $orders = app(\App\Services\Marketplace\StoreOrderChannels::class);
    $launch = app(\App\Services\Marketplace\MarketplaceLaunch::class);
    $switch = app(\App\Services\Marketplace\MarketplaceAccess::class)->settings();
    $actor = \App\Models\User::factory()->create();
    config(['evergrove_channel.paid_enabled' => true, 'evergrove_channel.partner_id' => '123', 'evergrove_channel.partner_token' => 'fixture']);
    $plan = (object) ['active' => true];
    $this->mock(\App\Services\Marketplace\ShopifyChannelCommission::class)->shouldReceive('ready')->andReturnUsing(fn () => $plan->active);
    $channel = 'shopify:'.$settings['installation_id'];
    expect($launch->options()[$channel]['blockers'])->not->toBeEmpty();
    Operation::create(['uuid' => $orders->receiptKey($row), 'subject_id' => $row->maker_id, 'kind' => 'hosted_store_terms', 'status' => 'accepted',
        'payload' => ['selection' => $row->id, 'terms' => $orders::terms(), 'domain' => $row->shop_domain, 'app_id' => 'gid://shopify/App/'.config('evergrove_channel.app_id')]]);
    expect($orders->ready($row))->toBeFalse()->and($launch->options()[$channel]['blockers'])->toBe([]);
    $launch->apply([$channel], $launch->revision($switch), $actor->id);
    expect($orders->ready($row))->toBeTrue()->and($switch->fresh()->checkout_enabled)->toBeFalse();
    $plan->active = false;
    expect($orders->ready($row))->toBeFalse();
    $plan->active = true;
    $launch->apply([], $launch->revision($switch->fresh()), $actor->id);
    expect($orders->ready($row))->toBeFalse();
    $catalog->share($install, ['include' => ['12'], 'exclude' => ['11'], 'future' => true]);
    $this->state->published[0]['variants']['nodes'][] = [...$variant, 'legacyResourceId' => '13'];
    $run();
    expect(\App\Models\Marketplace\ChannelVariant::publiclyVisible()->orderBy('variant_id')->pluck('variant_id')->all())->toBe(['12', '13']);
    $catalog->share($install, ['include' => [], 'exclude' => [], 'future' => false]);
    $run();
    expect(\App\Models\Marketplace\ChannelVariant::publiclyVisible()->count())->toBe(0);
    $this->state->published = [];
    $run();
    expect(\App\Models\Marketplace\ChannelVariant::whereNotNull('snapshot')->count())->toBe(0);
    expect(\App\Models\Marketplace\ChannelVariant::publiclyVisible()->count())->toBe(0);
});

test('isolated review checkout requires SQLite, the designated development store and fresh Shopify confirmation', function () {
    \Illuminate\Support\Facades\Queue::fake();
    config(['evergrove_channel.app_id' => '461063225345', 'evergrove_channel.paid_enabled' => false,
        'evergrove_channel.review_shop_gid' => 'gid://shopify/Shop/1111']);
    $token = mmHostedSession($this->shop);
    $link = $this->install->startFromShopify($token);
    $this->install->prepareDirect($link, $this->maker, $this->signer->id, $this->consent);
    $this->install->connect($token);
    $settings = $this->install->settings($this->shop);
    $row = \App\Models\Marketplace\ChannelVariant::create([
        'maker_id' => $this->maker->id, 'channel_installation_id' => $settings['installation_id'],
        'shop_domain' => $this->shop, 'product_id' => '10', 'variant_id' => '11',
        'title' => 'Development sample', 'checked_at' => now(), 'visible' => true,
        'snapshot' => ['price_cents' => 2000, 'available' => true],
    ]);
    $api = app(\App\Services\Marketplace\MarketplaceHostedShopify::class);
    $channels = app(\App\Services\Marketplace\StoreOrderChannels::class);
    $this->mock(\App\Services\Marketplace\ShopifyChannelCommission::class)->shouldReceive('ready')->andReturn(false);

    $environment = app()->environment();
    $reviewDatabase = config('database.default') === 'sqlite';
    try {
        app()->instance('env', 'review');
        expect($channels->ready($row))->toBeFalse();
        $channels->accept($row, $this->signer->id, $channels::terms());
        expect($channels->ready($row))->toBe($reviewDatabase)
            ->and($this->install->panel($this->shop)['reviewCheckout'])->toBe($reviewDatabase)
            ->and($api->verify($this->shop, $this->maker->id)['mode'])->toBe('test');

        if ($reviewDatabase) {
            $this->state->grantDevelopment = false;
            expect(fn () => $api->verify($this->shop, $this->maker->id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'designated Shopify development store');
            $this->state->grantDevelopment = true;
            $this->state->grantShop = 'gid://shopify/Shop/9999';
            expect(fn () => $api->verify($this->shop, $this->maker->id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'designated Shopify development store');
        }

        config(['evergrove_channel.review_shop_gid' => 'gid://shopify/Shop/9999']);
        expect($channels->ready($row))->toBeFalse();
        config(['evergrove_channel.review_shop_gid' => 'gid://shopify/Shop/1111']);
        app()->instance('env', 'production');
        expect($channels->ready($row))->toBeFalse()
            ->and($this->install->panel($this->shop)['reviewCheckout'])->toBeFalse();
    } finally {
        app()->instance('env', $environment);
    }
});

test('review checkout preserves its isolated database boundary', function (string $database, bool $allowed) {
    $environment = app()->environment();
    $connection = config('database.default');
    try {
        app()->instance('env', 'review');
        config(['database.default' => $database, 'evergrove_channel.app_id' => '461063225345',
            'evergrove_channel.paid_enabled' => false, 'evergrove_channel.review_shop_gid' => 'gid://shopify/Shop/1111']);
        expect(\App\Services\Marketplace\MarketplaceHostedShopify::allowsReviewCheckout([
            'direct' => true, 'mode' => 'test', 'shop_gid' => 'gid://shopify/Shop/1111',
        ]))->toBe($allowed);
        Http::assertNothingSent();
    } finally {
        config(['database.default' => $connection]);
        app()->instance('env', $environment);
    }
})->with(['isolated SQLite' => ['sqlite', true], 'MySQL' => ['mysql', false], 'PostgreSQL' => ['pgsql', false]]);

test('a second page keeps exact variant choices, weights and availability even when SKUs repeat', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $this->maker->update(['tenant_id' => null]);
    $this->store->delete();
    $owner = \App\Models\Marketplace\Identity::create(['email' => 'independent@example.test', 'active' => true]);
    \App\Models\Marketplace\Membership::create(['identity_id' => $owner->id, 'maker_id' => $this->maker->id, 'active' => true, 'role' => 'owner']);
    $token = mmHostedSession($this->shop);
    $handle = $this->install->startFromShopify($token);
    $this->install->prepareDirect($handle, $this->maker, $owner->id, $this->consent);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.mmHostedSession($this->shop, ['sub' => '999'])])->assertForbidden();
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertOk();
    $settings = $this->install->settings($this->shop);
    expect($settings)->toMatchArray(['enabled' => true, 'direct' => true, 'maker_id' => $this->maker->id]);
    expect(ShopifyStore::count())->toBe(0);
    $catalog = app(\App\Services\Marketplace\DirectShopifyCatalog::class);
    $base = ['id' => 'gid://shopify/Product/83', 'legacyResourceId' => '83', 'title' => 'Glaze Sampler', 'status' => 'ACTIVE',
        'productType' => 'Mugs', 'description' => 'Thrown by hand', 'publishedOnPublication' => true];
    $options = [];
    foreach (['Fog', 'Cobalt', 'Juniper', 'Rose'] as $color) {
        foreach (['6 oz', '10 oz', '14 oz'] as $size) {
            foreach (['Left', 'Right'] as $hand) {
                $id = 101 + count($options);
                $options[] = ['legacyResourceId' => (string) $id, 'title' => "$color / $size / $hand",
                    'selectedOptions' => [['name' => 'Glaze', 'value' => $color], ['name' => 'Capacity', 'value' => $size], ['name' => 'Hand', 'value' => $hand]],
                    'sku' => $id % 2 ? '00017' : null, 'price' => $id === 124 ? '33.75' : '19.99', 'availableForSale' => $id !== 124,
                    'sellableOnlineQuantity' => $id === 124 ? 0 : 1, 'inventoryItem' => ['tracked' => true, 'requiresShipping' => true,
                        'measurement' => ['weight' => ['value' => $id === 124 ? 2 : 1, 'unit' => 'POUNDS']]]];
            }
        }
    }
    $this->state->published = [$base + ['variants' => ['nodes' => array_slice($options, 0, 20), 'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'last-four']]]];
    $this->state->pages = ['last-four' => $base + ['variants' => ['nodes' => array_slice($options, 20), 'pageInfo' => ['hasNextPage' => false]]]];
    $catalog->sync($settings['installation_id']);
    $install = $catalog->connections($this->maker)->sole();
    $items = $catalog->preview($install)['items'];
    expect($items)->toHaveCount(24)->and($items[23])->toMatchArray(['key' => '124', 'option' => 'Rose / 14 oz / Right', 'category' => 'Mugs', 'available' => false, 'price' => 3375])
        ->and((float) $items[23]['weight_oz'])->toBe(32.0)->and($items[23]['options'][2]['value'])->toBe('Right');
    $catalog->share($install, ['include' => ['121', '123'], 'exclude' => [], 'future' => false]);
    $catalog->sync($settings['installation_id']);
    expect(\App\Models\Marketplace\ChannelVariant::publiclyVisible()->orderBy('variant_id')->pluck('variant_id')->all())->toBe(['121', '123']);
    $this->state->published[0]['status'] = 'DRAFT';
    $catalog->sync($settings['installation_id']);
    expect($catalog->preview($install)['items'])->toBeEmpty();
});

test('a pilot owner can retry Shopify while retaining the retail store and keeping checkout off', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $owner = \App\Models\Marketplace\Identity::create(['email' => 'pilot-owner@example.test', 'active' => true]);
    $this->maker->memberships()->create(['identity_id' => $owner->id, 'active' => true, 'role' => 'owner']);
    $this->install->prepare($this->maker, $owner->id, $this->consent);
    $pending = Operation::where('kind', 'mm_hosted_store_install')->sole();
    $pending->update(['payload' => [...$pending->payload, 'confirm_by' => now()->subMinute()->timestamp]]);
    config(['marketplace.hosted_shop_pay_shops' => [$this->maker->slug => $this->shop]]);
    expect(fn () => $this->install->prepare($this->maker, 999, $this->consent))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($this->install->prepare($this->maker, $owner->id, $this->consent))->toContain('/oauth/install?client_id=');
    expect($this->install->state($this->shop))->toBe('prepared');
    $pending->refresh();
    $pending->update(['payload' => [...$pending->payload, 'confirm_by' => now()->subMinute()->timestamp]]);
    expect($this->install->state($this->shop))->toBe('expired');
    $token = mmHostedSession($this->shop);
    $handle = $this->install->startFromShopify($token);
    $this->install->prepareDirect($handle, $this->maker, $owner->id, $this->consent);
    $pending->refresh();
    expect($pending->kind)->toBe('mm_hosted_store_install')->and((int) $pending->subject_id)->toBe($this->store->id)
        ->and($pending->status)->toBe('prepared')->and($pending->payload)->not->toHaveKey('access_token');
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.mmHostedSession($this->shop, ['sub' => '999'])])->assertForbidden();
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertOk();
    expect($this->install->settings($this->shop))->toMatchArray(['direct' => false, 'store_id' => $this->store->id, 'enabled' => true, 'maker_id' => $this->maker->id])
        ->and($this->install->panel($this->shop)['checkoutSelected'])->toBeFalse()
        ->and(\App\Models\Marketplace\ChannelVariant::count())->toBe(0)
        ->and($this->store->fresh()->access_token)->toBe('unrelated-retail-token');
});

test('a previously connected workspace is never changed into a pilot sales channel', function () {
    $owner = \App\Models\Marketplace\Identity::create(['email' => 'retail-owner@example.test', 'active' => true]);
    $this->maker->memberships()->create(['identity_id' => $owner->id, 'active' => true, 'role' => 'owner']);
    $this->install->prepare($this->maker, $owner->id, $this->consent);
    $pending = Operation::where('kind', 'mm_hosted_store_install')->sole();
    $pending->update(['payload' => [...$pending->payload, 'confirm_by' => now()->subMinute()->timestamp, 'installed_at' => now()->subDay()->timestamp]]);
    config(['marketplace.hosted_shop_pay_shops' => [$this->maker->slug => $this->shop]]);
    $handle = $this->install->startFromShopify(mmHostedSession($this->shop));
    $this->install->prepareDirect($handle, $this->maker, $owner->id, $this->consent);
    expect($pending->refresh()->kind)->toBe('mm_hosted_store_install')
        ->and($pending->payload)->toHaveKey('installed_at');
});

test('a signed Shopify return can recover an expired request only for its original workspace and staff', function () {
    $owner = \App\Models\Marketplace\Identity::create(['email' => 'channel-owner@example.test', 'active' => true]);
    $this->maker->memberships()->create(['identity_id' => $owner->id, 'active' => true, 'role' => 'owner']);
    $other = Maker::create(['tenant_id' => $this->maker->tenant_id, 'name' => 'Second maker', 'slug' => 'other-channel-maker',
        'status' => 'approved', 'city' => 'Easley', 'story' => 'Fixture']);
    $other->memberships()->create(['identity_id' => $owner->id, 'active' => true, 'role' => 'owner']);
    $install = $this->install;
    $install->prepare($this->maker, $owner->id, $this->consent);
    expect($install->makerStatus($this->maker, $this->store))->toBe('prepared')
        ->and($install->makerStatus($other, $this->store))->toBe('unavailable');
    $pending = Operation::where('kind', 'mm_hosted_store_install')->sole();
    $pending->update(['payload' => [...$pending->payload, 'confirm_by' => now()->subMinute()->timestamp]]);
    expect($install->state($this->shop))->toBe('expired');
    $token = mmHostedSession($this->shop);
    $handle = $install->startFromShopify($token);
    expect(fn () => $install->prepareDirect($handle, $other, $owner->id, $this->consent))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $install->prepareDirect($handle, $this->maker, $owner->id, $this->consent);
    expect(fn () => $install->handoff($handle))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.mmHostedSession($this->shop, ['sub' => '999'])])->assertForbidden();
    $this->postJson($this->url.'/connect', [], ['Authorization' => 'Bearer '.$token])->assertOk();
    expect($install->makerStatus($this->maker, $this->store))->toBe('connected');
});

test('the signed channel lists the current Shopify publication before sharing and never fills it from a different shop', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $token = mmHostedSession($this->shop);
    $auth = ['Authorization' => 'Bearer '.$token];
    $this->install->prepareDirect($this->install->startFromShopify($token), $this->maker, $this->signer->id, $this->consent);
    $panel = $this->postJson($this->url.'/connect', [], $auth)->assertOk()->json('panel');
    $id = $this->install->settings($this->shop)['installation_id'];
    expect($panel)->toContain('/maker/'.$this->maker->id.'/bring?store='.$id, 'id="published-products"')
        ->not->toContain('View my shop', '?section=products');
    expect(EvergroveChannelInstallation::PUBLISHED)->toContain('legacyResourceId title');

    $other = Operation::create(['uuid' => Str::uuid(), 'kind' => 'mm_direct_store_install',
        'status' => 'connected', 'subject_id' => $this->maker->id, 'payload' => ['domain' => 'unrelated.myshopify.com']]);
    $row = ['maker_id' => $this->maker->id, 'product_id' => '501', 'variant_id' => '901',
        'checked_at' => now(), 'snapshot' => ['option' => 'Small', 'price_cents' => 2000]];
    \App\Models\Marketplace\ChannelVariant::create($row + ['title' => 'Old sample', 'visible' => true,
        'channel_installation_id' => $other->id, 'shop_domain' => 'unrelated.myshopify.com']);
    $this->state->nodes = [['legacyResourceId' => '501', 'title' => 'Canvas cap']];
    $this->state->productCount = 1;
    $this->state->hasNextPage = false;
    // The fake connection job never runs its worker's unique-lock cleanup.
    app(\Illuminate\Bus\UniqueLock::class)->release(new \App\Jobs\SyncDirectShopifyCatalog($id));
    \Illuminate\Support\Facades\Queue::fake();
    $read = fn () => $this->postJson($this->url.'/publication', [], $auth);
    $read()->assertOk()->assertJsonPath('products', [['id' => '501', 'title' => 'Canvas cap', 'state' => 'syncing']])
        ->assertJsonPath('visible', 0)->assertDontSee('Old sample')->assertDontSee('fixture-admin');
    $read()->assertOk();
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SyncDirectShopifyCatalog::class, 1);
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SyncDirectShopifyCatalog::class, fn ($job) => $job->installationId === $id);
    $this->state->published = [[...$this->state->nodes[0], 'id' => 'gid://shopify/Product/501', 'status' => 'ACTIVE',
        'publishedOnPublication' => true, 'variants' => ['nodes' => [['legacyResourceId' => '901', 'title' => 'Small',
            'sellableOnlineQuantity' => 4, 'price' => '20.00', 'availableForSale' => true]], 'pageInfo' => ['hasNextPage' => false]]]];
    $catalog = app(\App\Services\Marketplace\DirectShopifyCatalog::class);
    $job = new \App\Jobs\SyncDirectShopifyCatalog($id);
    $job->handle($catalog);
    $cap = \App\Models\Marketplace\ChannelVariant::where('channel_installation_id', $id)->sole();
    $read()->assertOk()->assertJsonPath('products.0.state', 'private')->assertJsonPath('visible', 0);
    expect($cap->fresh()->visible)->toBeFalse();
    $catalog->share(Operation::findOrFail($id), ['include' => ['901'], 'exclude' => [], 'future' => false]);
    $read()->assertOk()->assertJsonPath('products.0.state', 'shared')->assertJsonPath('visible', 1)
        ->assertJsonPath('products.0.selection', (string) $cap->id);
    $this->state->nodes[0]['title'] = 'Updated cap';
    $read()->assertOk()->assertJsonPath('products.0.title', 'Updated cap')->assertJsonPath('products.0.state', 'syncing');
    $this->state->nodes = [];
    $this->state->productCount = 0;
    $read()->assertOk()->assertJsonPath('products', [])->assertJsonPath('visible', 0);
    $this->state->published = [];
    $job->handle($catalog);
    expect($cap->fresh()->visible)->toBeFalse()
        ->and(\App\Models\Marketplace\ChannelVariant::publiclyVisible()->sole()->shop_domain)->toBe('unrelated.myshopify.com');
    $this->state->resultShop = 'gid://shopify/Shop/99';
    $read()->assertStatus(503);
    unset($this->state->resultShop);
    $this->state->resultDomain = 'unrelated.myshopify.com';
    $read()->assertStatus(503);
});

test('embedded channel sends the connected owner to the right shop with authenticated publishing data and separate checkout', function () {
    config(['evergrove_channel.handle' => 'markets-makers-1', 'evergrove_channel.app_id' => '461063225345', 'evergrove_channel.paid_enabled' => false]);
    $this->maker->update(['private_details' => ['retail_fee_benefit' => ['verified_by' => 1, 'expires_at' => now()->addMonth()->toIso8601String()]]]);
    $this->install->prepare($this->maker, $this->signer->id, $this->consent);
    $params = ['shop' => $this->shop, 'timestamp' => now()->timestamp];
    $params['hmac'] = hash_hmac('sha256', http_build_query($params, '', '&', PHP_QUERY_RFC3986), config('evergrove_channel.client_secret'));
    $home = $this->url.'?'.http_build_query($params);
    $this->get($home)->assertOk()->assertSee('Confirm your shop')->assertSee('Fixture maker')->assertDontSee('fixture-admin')
        ->assertSee('active US market')->assertSee('USD as its store currency')->assertSee('Ready to confirm')->assertDontSee('Awaiting approval');
    $auth = ['Authorization' => 'Bearer '.mmHostedSession($this->shop)];
    $panel = $this->postJson($this->url.'/connect', [], $auth)->assertOk()->json('panel');
    expect($panel)->toContain('Markets &amp; Makers account', 'Shop connected', 'Choose products', '/maker/'.$this->maker->id.'/store-catalog',
        'Development store · Test orders only', '7.5%', 'Manage connection in Shopify', '<s-query-container>', '<s-section heading="Publishing">')
        ->not->toContain('fixture-admin', 'Renew connection', 'Checkout is off');
    $this->get($home)->assertOk()->assertSee('/charges/markets-makers-1/pricing_plans')->assertDontSee('/charges/markets-makers/pricing_plans');
    $this->get($home)->assertOk()->assertSee('Review seller setup')->assertSee('View my shop')->assertDontSee('fixture-storefront');
    $this->postJson($this->url.'/publication')->assertUnauthorized();
    $this->get($home)->assertOk()->assertSee('Bulk edit published products')->assertSee('?tab=agreements')->assertSee('Terms and conditions');
    $this->postJson($this->url.'/publication', [], $auth)->assertOk()->assertExactJson([
        'count' => 7, 'exact' => true, 'size' => 2, 'next' => 'page-two', 'visible' => 0,
        'products' => [['id' => '501', 'title' => 'Mug', 'state' => 'private'], ['id' => '502', 'title' => 'Bowl', 'state' => 'private']],
        'editor' => 'https://admin.shopify.com/store/channel-fixture/bulk/product?resource_name=Product&edit=status%2Csales_channels%2Cvariants.price&return_to=%2Fstore%2Fchannel-fixture%2Fproducts&ids=501%2C502',
    ]);
    $this->state->nodes = [['legacyResourceId' => '680', 'title' => 'Second page']];
    $this->postJson($this->url.'/publication', ['after' => 'page-two'], $auth)->assertOk()
        ->assertJsonPath('next', null)->assertJsonPath('size', 1)->assertJsonPath('products.0.title', 'Second page')
        ->assertJsonPath('editor', fn ($url) => str_ends_with($url, '&ids=680'));
    $this->postJson($this->url.'/publication', ['after' => ['invalid']], $auth)->assertUnprocessable();
    $this->state->nodes = [['legacyResourceId' => '1&ids=222']];
    $this->postJson($this->url.'/publication', [], $auth)->assertStatus(503);
    $this->state->nodes = [];
    $this->state->productCount = 0;
    $this->postJson($this->url.'/publication', ['after' => 'page-two'], $auth)->assertOk()->assertJsonPath('editor', null);
    $this->state->publicationId = 'gid://shopify/Publication/999';
    $this->postJson($this->url.'/publication', [], $auth)->assertStatus(503);
    $this->maker->update(['status' => 'pending']);
    $this->get($home)->assertOk()->assertSee('Your application is pending')->assertDontSee('Choose products')->assertDontSee('Fixture maker');
    $this->maker->update(['status' => 'suspended']);
    $this->get($home)->assertOk()->assertSee('Check your maker profile')->assertDontSee('Choose products');
});
