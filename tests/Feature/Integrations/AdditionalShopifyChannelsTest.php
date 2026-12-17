<?php

use App\Models\AutomationWorkflow;
use App\Models\AutomationWorkflowVersion;
use App\Models\IntegrationConnection;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Models\TenantCommercialOverride;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\Automation\AutomationWorkflowException;
use App\Services\Automation\V2\Providers\CommerceOrderSourceClient;
use App\Services\Automation\V2\Providers\TenantIntegrationConnectionResolver;
use App\Services\Integrations\ShopifyChannelAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function shopifyChannelWorkspace(string $slug, bool $extra = true, string $role = 'owner'): array
{
    $tenant = Tenant::create(['name' => 'Fictional channel workspace', 'slug' => $slug]);
    foreach (['shopify', 'workflow_automations', ...($extra ? ['additional_channels'] : [])] as $module) {
        TenantModuleEntitlement::create([
            'tenant_id' => $tenant->id, 'module_key' => $module, 'availability_status' => 'available',
            'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'entitlement',
            'price_source' => 'fixture',
        ]);
    }
    $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    $user->tenants()->attach($tenant->id, ['role' => $role, 'membership_active' => true]);

    return [$tenant, $user];
}

function shopifyChannelAuthorization(string $domain, bool $workflow = false): array
{
    $url = $workflow ? route('workflows.connections.commerce.connect', 'shopify') : route('shopify-channels.connect');
    $response = test()->post($url, ['shop_domain' => $domain])->assertRedirect();
    $location = $response->headers->get('Location');
    expect(parse_url($location, PHP_URL_HOST))->toBe($domain);
    parse_str(parse_url($location, PHP_URL_QUERY), $params);
    expect(parse_url($params['redirect_uri'], PHP_URL_PATH))->toBe($workflow ? '/workflows/connections/shopify/callback' : '/sales-channels/shopify/callback');
    $query = ['code' => 'fixture-code', 'shop' => $domain, 'state' => $params['state']];
    $query['hmac'] = hash_hmac('sha256', http_build_query($query, '', '&', PHP_QUERY_RFC3986), 'fixture-secret');

    return $query;
}

function shopifyChannelConnect(string $domain, bool $workflow = false): IntegrationConnection
{
    $callback = shopifyChannelAuthorization($domain, $workflow);
    $url = $workflow ? route('workflows.connections.commerce.callback', ['provider' => 'shopify'] + $callback) : route('shopify-channels.callback', $callback);
    test()->get($url)->assertRedirect()->assertSessionHasNoErrors();

    return IntegrationConnection::query()->forTenantId((int) session('tenant_id'))->where('provider', 'shopify')
        ->where('metadata->shop_domain', $domain)->where('status', 'connected')->firstOrFail();
}

beforeEach(function (): void {
    $this->withoutVite();
    config(['services.shopify.automation_oauth_client_id' => 'fixture-app', 'services.shopify.automation_oauth_client_secret' => 'fixture-secret',
        'services.shopify.automation_redirect_uri' => 'https://app.example.test/workflows/connections/shopify/callback',
        'automation_workflows.oauth_state_cache_store' => 'array']);
    Http::preventStrayRequests();
    Http::fake(function (Request $request) {
        $domain = parse_url($request->url(), PHP_URL_HOST);
        expect($domain)->toMatch('/^fictional-[a-z]+\.myshopify\.com$/');
        if (str_ends_with($request->url(), '/admin/oauth/access_token')) {
            return Http::response(['access_token' => 'fixture-'.$domain, 'scope' => 'read_orders']);
        }
        expect($request->hasHeader('X-Shopify-Access-Token', 'fixture-'.$domain))->toBeTrue();
        if (str_ends_with($request->url(), '/graphql.json')) {
            return Http::response(['data' => ['orders' => ['edges' => [['node' => [
                'id' => 'gid://shopify/Order/123', 'name' => '#'.$domain, 'updatedAt' => now()->toIso8601String(),
            ]]], 'pageInfo' => ['hasNextPage' => false]]]]);
        }
        expect($request->url())->toEndWith('/shop.json');
        if ($domain === 'fictional-wrong.myshopify.com') {
            return Http::response(['shop' => ['myshopify_domain' => 'fictional-other.myshopify.com']]);
        }
        if ($duringLookup = config('fixture.during_shop_lookup')) {
            $duringLookup();
        }

        return Http::response(['shop' => ['name' => 'Fictional store', 'myshopify_domain' => $domain]]);
    });
    [$this->tenant, $this->owner] = shopifyChannelWorkspace('fictional-channels');
    $this->actingAs($this->owner)->withSession(['tenant_id' => $this->tenant->id]);
});

test('an entitled owner connects two Shopify stores and disconnects only the selected account', function () {
    $this->get(route('shopify-channels.index'))->assertOk()->assertSeeText('0 of 2 stores connected');
    $first = shopifyChannelConnect('fictional-clay.myshopify.com');
    $second = shopifyChannelConnect('fictional-wood.myshopify.com');
    $this->get(route('shopify-channels.index'))->assertOk()->assertSeeText('2 of 2 stores connected')
        ->assertSeeText('Store limit reached.')->assertDontSee('fixture-secret')->assertDontSee('fixture-fictional');
    $this->post(route('shopify-channels.test', $second))->assertRedirect()->assertSessionHasNoErrors();
    $requests = Http::recorded()->count();
    $this->post(route('shopify-channels.connect'), ['shop_domain' => 'fictional-third.myshopify.com'])->assertSessionHasErrors('shop_domain');
    $this->post(route('workflows.connections.commerce.connect', 'shopify'), ['shop_domain' => 'fictional-third.myshopify.com'])
        ->assertSessionHas('toast', fn ($toast) => $toast['style'] === 'warning');
    expect(Http::recorded()->count())->toBe($requests);

    $resolver = app(TenantIntegrationConnectionResolver::class);
    expect($resolver->resolve($this->tenant->id, null, 'shopify')->id)->toBe($first->id)
        ->and($resolver->resolve($this->tenant->id, $second->id, 'shopify')->id)->toBe($second->id);
    $fetch = fn (?int $connection) => app(CommerceOrderSourceClient::class)->fetch(
        'shopify', $this->tenant->id, $connection, CarbonImmutable::now()->subDay(), 10, 10
    )['orders'][0]['order_number'];
    expect($fetch(null))->toBe('fictional-clay.myshopify.com')
        ->and($fetch($second->id))->toBe('fictional-wood.myshopify.com');
    $flows = collect([$first->id, $second->id, null])->map(fn ($id) => AutomationWorkflow::create([
        'tenant_id' => $this->tenant->id, 'name' => 'Fictional orders '.($id ?? 'default'), 'template_key' => 'shopify_orders',
        'status' => AutomationWorkflow::STATUS_ACTIVE, 'created_by_user_id' => $this->owner->id,
        'draft_definition' => ['trigger' => ['provider' => 'shopify', 'connection_id' => $id]],
    ]));
    // The active version takes precedence over a draft being edited for another store.
    $definition = ['schema_version' => 2, 'trigger' => ['component_key' => 'shopify.order.created_or_updated', 'connection_id' => $first->id]];
    $published = AutomationWorkflowVersion::create(['tenant_id' => $this->tenant->id, 'automation_workflow_id' => $flows[0]->id,
        'version' => 1, 'published_by_user_id' => $this->owner->id, 'published_at' => now(),
        'definition' => $definition, 'definition_hash' => hash('sha256', json_encode($definition))]);
    $flows[0]->update(['published_version_id' => $published->id, 'draft_definition' => $flows[1]->draft_definition]);
    $original = $first->fresh()->getRawOriginal();
    $this->delete(route('shopify-channels.disconnect', $second))->assertRedirect(route('shopify-channels.index'));
    expect($first->fresh()->getRawOriginal())->toBe($original)
        ->and($second->fresh()->status)->toBe('disconnected')
        ->and($second->fresh()->access_token)->toBeNull()
        ->and($second->fresh()->oauth_client_secret)->toBeNull()
        ->and($flows->map(fn ($workflow) => $workflow->fresh()->status)->all())->toBe(['active', 'paused', 'active']);
    $this->post(route('shopify-channels.test', $second))->assertNotFound();
    $this->delete(route('shopify-channels.disconnect', $second))->assertNotFound();
    expect($fetch(null))->toBe('fictional-clay.myshopify.com')
        ->and(fn () => $fetch($second->id))->toThrow(AutomationWorkflowException::class)
        ->and(shopifyChannelConnect('fictional-third.myshopify.com')->isConnected())->toBeTrue();
});

test('the Branch directory links authorized channel owners to the setup page', function () {
    $this->get(route('marketing.modules'))->assertOk()->assertSeeText('Manage Shopify stores')
        ->assertSee(route('shopify-channels.index', ['tenant' => $this->tenant->slug]));
});

test('a signed return is single use and rejects a wrong identity, shop, user or workspace', function () {
    $domain = 'fictional-clay.myshopify.com';
    $bad = shopifyChannelAuthorization($domain);
    $bad['hmac'] = 'invalid';
    $this->get(route('shopify-channels.callback', $bad))->assertSessionHasErrors('authorization');
    $wrong = shopifyChannelAuthorization($domain);
    $wrong['shop'] = 'fictional-another.myshopify.com';
    unset($wrong['hmac']);
    $wrong['hmac'] = hash_hmac('sha256', http_build_query($wrong, '', '&', PHP_QUERY_RFC3986), 'fixture-secret');
    $this->get(route('shopify-channels.callback', $wrong))->assertSessionHasErrors('authorization');
    $cross = shopifyChannelAuthorization($domain);
    [$other, $owner] = shopifyChannelWorkspace('fictional-neighbor');
    $this->actingAs($owner)->withSession(['tenant_id' => $other->id])
        ->get(route('shopify-channels.callback', $cross))->assertSessionHasErrors('authorization');
    $this->actingAs($this->owner)->withSession(['tenant_id' => $this->tenant->id])
        ->get(route('shopify-channels.callback', $cross))->assertSessionHasErrors('authorization');
    Http::assertNothingSent();
    $this->get(route('shopify-channels.callback', shopifyChannelAuthorization('fictional-wrong.myshopify.com')))
        ->assertSessionHasErrors('authorization');
    expect(IntegrationConnection::query()->forAllTenants()->count())->toBe(0);
    $valid = shopifyChannelAuthorization($domain);
    $this->get(route('shopify-channels.callback', $valid))->assertSessionHasNoErrors();
    $this->get(route('shopify-channels.callback', $valid))->assertSessionHasErrors('authorization');
    expect(IntegrationConnection::query()->forAllTenants()->count())->toBe(1);
});

test('cross tenant mutations and non administrators are denied even with a valid Shopify entitlement', function () {
    $first = shopifyChannelConnect('fictional-clay.myshopify.com');
    $second = shopifyChannelConnect('fictional-wood.myshopify.com');
    $requests = Http::recorded()->count();
    [$other, $admin] = shopifyChannelWorkspace('fictional-neighbor', role: 'admin');
    $this->actingAs($admin)->withSession(['tenant_id' => $other->id]);
    $this->get(route('shopify-channels.index'))->assertOk()->assertDontSee('fictional-clay.myshopify.com');
    $this->post(route('shopify-channels.test', $first))->assertNotFound();
    $this->delete(route('shopify-channels.disconnect', $second))->assertNotFound();
    $this->owner->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'marketing_manager']);
    $this->actingAs($this->owner)->withSession(['tenant_id' => $this->tenant->id]);
    $this->get(route('shopify-channels.index'))->assertForbidden();
    $this->post(route('shopify-channels.connect'), ['shop_domain' => 'fictional-third.myshopify.com'])->assertForbidden();
    $this->delete(route('shopify-channels.disconnect', $first))->assertForbidden();
    $this->post(route('workflows.connections.commerce.disconnect', ['shopify', $second]))->assertForbidden();
    $this->post(route('workflows.connections.commerce.test', ['shopify', $second]))->assertForbidden();
    $this->post(route('workflows.connections.commerce.connect', 'shopify'), ['shop_domain' => 'fictional-wood.myshopify.com'])
        ->assertSessionHas('toast', fn ($toast) => $toast['style'] === 'warning');
    expect($first->fresh()->isConnected())->toBeTrue()->and($second->fresh()->isConnected())->toBeTrue()
        ->and(Http::recorded()->count())->toBe($requests);
});

test('an allowance reduced during authorization cannot be bypassed by pending redirects or another workflow tab', function () {
    $first = shopifyChannelConnect('fictional-clay.myshopify.com');
    $pending = shopifyChannelAuthorization('fictional-pending.myshopify.com');
    $other = shopifyChannelAuthorization('fictional-other.myshopify.com', true);
    $this->get(route('shopify-channels.callback', $pending))->assertSessionHasNoErrors();
    $requests = Http::recorded()->count();
    $this->get(route('workflows.connections.commerce.callback', ['provider' => 'shopify'] + $other))
        ->assertSessionHas('toast', fn ($toast) => $toast['style'] === 'warning');
    expect(Http::recorded()->count())->toBe($requests);
    $override = TenantCommercialOverride::create(['tenant_id' => $this->tenant->id, 'store_channel_allowance' => 3]);
    $race = shopifyChannelAuthorization('fictional-race.myshopify.com');
    config(['fixture.during_shop_lookup' => function () use ($override) {
        $override->update(['store_channel_allowance' => 1]);
    }]);
    $this->get(route('shopify-channels.callback', $race))->assertSessionHasErrors('authorization');
    config(['fixture.during_shop_lookup' => null]);
    expect(shopifyChannelConnect('fictional-clay.myshopify.com')->id)->toBe($first->id)
        ->and(IntegrationConnection::query()->forTenantId($this->tenant->id)->count())->toBe(2);
});

test('legacy retail and wholesale installations retain both connections and count a matching workflow domain once', function () {
    [$tenant, $admin] = shopifyChannelWorkspace('fictional-existing', false, 'admin');
    $this->actingAs($admin)->withSession(['tenant_id' => $tenant->id]);
    foreach (['retail', 'wholesale'] as $key) {
        ShopifyStore::create(['tenant_id' => $tenant->id, 'store_key' => $key,
            'shop_domain' => "fictional-{$key}.myshopify.com", 'installed_at' => now(), 'access_token' => 'fixture-legacy']);
    }
    $before = ShopifyStore::query()->forTenantId($tenant->id)->get()->map->getRawOriginal()->all();
    $this->get(route('shopify-channels.index'))->assertForbidden();
    $connection = shopifyChannelConnect('fictional-retail.myshopify.com', true);
    expect(shopifyChannelConnect('fictional-retail.myshopify.com', true)->id)->toBe($connection->id)
        ->and(app(ShopifyChannelAccess::class)->overview($tenant->id)['shops']->count())->toBe(2);
    $this->post(route('workflows.connections.commerce.connect', 'shopify'), ['shop_domain' => 'fictional-new.myshopify.com'])
        ->assertSessionHas('toast', fn ($toast) => $toast['style'] === 'warning');
    $this->post(route('workflows.connections.commerce.disconnect', ['shopify', $connection]))->assertRedirect();
    expect(ShopifyStore::query()->forTenantId($tenant->id)->get()->map->getRawOriginal()->all())->toBe($before);
});

test('provider setup and valid Shopify domains are required before redirects or writes', function () {
    foreach (['fictional.example', 'fictional.myshopify.com.invalid', 'fictional.myshopify.com/path', 'user@shop.myshopify.com'] as $shop) {
        $this->post(route('shopify-channels.connect'), ['shop_domain' => $shop])->assertSessionHasErrors('shop_domain');
    }
    config(['services.shopify.automation_oauth_client_secret' => null]);
    $this->get(route('shopify-channels.index'))->assertOk()->assertSeeText('An administrator must finish Shopify authorization setup');
    $this->post(route('shopify-channels.connect'), ['shop_domain' => 'fictional-real.myshopify.com'])->assertSessionHasErrors('shop_domain');
    Http::assertNothingSent();
    expect(IntegrationConnection::query()->forAllTenants()->count())->toBe(0);
});

test('a late Shopify test cannot revive credentials after disconnect', function () {
    $first = shopifyChannelConnect('fictional-clay.myshopify.com');
    $second = shopifyChannelConnect('fictional-wood.myshopify.com');
    $second->update(['status' => 'error']);
    config(['fixture.during_shop_lookup' => function () use ($second) {
        $second->forceFill(['status' => 'disconnected', 'access_token' => null])->save();
    }]);
    $this->post(route('shopify-channels.test', $second))->assertSessionHasErrors('test');
    expect($second->fresh()->status)->toBe('disconnected')
        ->and($second->fresh()->access_token)->toBeNull()
        ->and($first->fresh()->isConnected())->toBeTrue();
});

test('the channel screen works with its own entitlement and no workflow subscription', function () {
    TenantModuleEntitlement::where('tenant_id', $this->tenant->id)->where('module_key', 'workflow_automations')
        ->update(['enabled_status' => 'disabled']);
    $this->get(route('workflows.connections'))->assertForbidden();
    $first = shopifyChannelConnect('fictional-clay.myshopify.com');
    $second = shopifyChannelConnect('fictional-wood.myshopify.com');
    $this->delete(route('shopify-channels.disconnect', $second))->assertRedirect(route('shopify-channels.index'));
    expect($first->fresh()->isConnected())->toBeTrue()->and($second->fresh()->status)->toBe('disconnected');
});
