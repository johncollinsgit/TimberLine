<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\DirectShopifyCatalog;
use App\Services\Marketplace\EvergroveChannelInstallation;
use App\Services\Marketplace\ShopifyProductFeedback;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['evergrove_channel.app_id' => '461063225345', 'evergrove_channel.client_id' => 'partner-fixture', 'evergrove_channel.client_secret' => 'test-only']);
    $this->domain = 'mm-feedback-fixture.myshopify.com';
    $maker = Maker::create(['name' => 'Clay Studio', 'slug' => 'mm-feedback', 'status' => 'approved', 'city' => 'Easley', 'story' => 'A fixture.']);
    $owner = \App\Models\Marketplace\Identity::create(['email' => 'feedback-owner@example.test', 'active' => true]);
    $maker->memberships()->create(['identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $agreement = \App\Services\Marketplace\ChannelAgreement::accept($maker, $owner->id, $this->domain, [
        'data_agreement' => 1, 'agreement_store' => $this->domain, 'agreement_digest' => \App\Services\Marketplace\ChannelAgreement::digest(),
    ], []);
    $this->install = Operation::create([
        'kind' => 'mm_direct_store_install', 'subject_id' => $maker->id, 'status' => 'connected',
        'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'markets-and-makers-hosted-channel:partner-fixture:'.$this->domain)->toString(),
        'payload' => [...$agreement, 'owner_id' => $owner->id, 'domain' => $this->domain, 'maker_id' => $maker->id, 'installed_at' => now()->timestamp, 'shop_gid' => 'gid://shopify/Shop/23',
            'publication_gid' => 'gid://shopify/Publication/30', 'channel_gid' => 'gid://shopify/Channel/80', 'mode' => 'test',
            'access_token' => 'fixture-offline', 'storefront_token' => 'fixture-storefront', 'expires_at' => now()->addHour()->timestamp],
    ]);
    $this->product = fn ($id, $available = false) => [
        'id' => 'gid://shopify/Product/'.$id, 'legacyResourceId' => (string) $id, 'updatedAt' => '2026-12-01T10:00:00Z',
        'title' => 'Test mug', 'status' => 'ACTIVE', 'publishedOnPublication' => true,
        'variants' => ['nodes' => [['legacyResourceId' => (string) ($id + 1000), 'title' => 'Test option', 'price' => '12.00', 'availableForSale' => $available]],
            'pageInfo' => ['hasNextPage' => false]],
    ];
    $this->fixture = (object) ['products' => [($this->product)(10)], 'batches' => [], 'grant' => 'write_resource_feedbacks',
        'app' => 'gid://shopify/App/461063225345', 'response' => 'ok'];
    $this->sync = fn () => app(DirectShopifyCatalog::class)->sync($this->install->id);
    $this->panel = fn () => app(EvergroveChannelInstallation::class)->panel($this->domain);
    Http::fake(function (Request $request) {
        expect($request->url())->toBe('https://'.$this->domain.'/admin/api/2026-10/graphql.json')
            ->and($request->header('X-Shopify-Access-Token'))->toBe(['fixture-offline']);
        if ($request['query'] === DirectShopifyCatalog::PAGE) {
            if (isset($this->fixture->duringRead)) {
                ($this->fixture->duringRead)();
            }

            return Http::response(['data' => ['shop' => ['myshopifyDomain' => $this->domain, 'currencyCode' => 'USD'],
                'currentAppInstallation' => ['app' => ['id' => $this->fixture->app], 'accessScopes' => [['handle' => $this->fixture->grant]]],
                'publication' => ['id' => 'gid://shopify/Publication/30', 'products' => [
                    'nodes' => $this->fixture->products, 'pageInfo' => ['hasNextPage' => false],
                ]]]]);
        }
        if ($request['query'] === DirectShopifyCatalog::OPTIONS) {
            return Http::response(['data' => ['product' => $this->fixture->more]]);
        }
        expect($request['query'])->toBe(ShopifyProductFeedback::SUBMIT);
        $input = $request['variables']['input'];
        $this->fixture->batches[] = $input;
        if ($this->fixture->response === 'failed') {
            return Http::response([], 503);
        }
        $result = match ($this->fixture->response) {
            'rejected' => ['feedback' => [], 'userErrors' => [['field' => ['input']]]],
            'mixed' => ['feedback' => [$input[0]], 'userErrors' => [['field' => ['feedbackInput', '1']]]],
            'partial' => ['feedback' => [], 'userErrors' => []],
            default => ['feedback' => $input, 'userErrors' => []],
        };

        return Http::response(['data' => ['bulkProductResourceFeedbackCreate' => $result]]);
    });
});

test('the Partner channel reports and resolves one issue per complete product, preserving seller choices', function () {
    $this->fixture->products[] = ($this->product)(11);
    $this->fixture->products[1]['variants']['pageInfo'] = ['hasNextPage' => true, 'endCursor' => 'more'];
    $this->fixture->more = ($this->product)(11, true);
    $this->fixture->more['variants']['nodes'][0]['legacyResourceId'] = '1112';
    $this->fixture->products[] = [...($this->product)(12), 'publishedOnPublication' => false];
    $this->fixture->products[] = [...($this->product)(13), 'status' => 'DRAFT'];
    ($this->sync)();
    ($this->sync)();
    expect($this->fixture->batches)->toHaveCount(1)
        ->and($this->fixture->batches[0])->toHaveCount(1)
        ->and($this->fixture->batches[0][0])->toMatchArray(['productId' => 'gid://shopify/Product/10',
            'channelId' => 'gid://shopify/Channel/80', 'state' => 'REQUIRES_ACTION', 'productUpdatedAt' => '2026-12-01T10:00:00Z'])
        ->and($this->fixture->batches[0][0]['messages'][0])->toContain('inventory')
        ->and(ChannelVariant::publiclyVisible()->count())->toBe(0);
    $panel = ($this->panel)();
    expect($panel['publishingIssueCount'])->toBe(1)->and($panel['feedbackPending'])->toBeFalse();
    expect(view('marketplace.partials.channel-panel', $panel)->render())->toContain('1 product needs attention', 'shopify://admin/products/10', 'Check inventory')
        ->not->toContain('fixture-offline', 'products/11', 'products/12', 'products/13');
    $this->fixture->products = [($this->product)(10, true)];
    ($this->sync)();
    ($this->sync)();
    expect($this->fixture->batches)->toHaveCount(2)
        ->and($this->fixture->batches[1][0])->toMatchArray(['state' => 'ACCEPTED', 'messages' => [], 'productId' => 'gid://shopify/Product/10'])
        ->and(($this->panel)()['publishingIssues'])->toBe([]);
});

test('unconfirmed product feedback retries without disrupting the catalog', function (string $response) {
    $this->fixture->response = $response;
    ($this->sync)();
    expect(($this->panel)()['feedbackPending'])->toBeTrue()->and(ChannelVariant::count())->toBe(1);
    $this->fixture->response = 'ok';
    ($this->sync)();
    expect($this->fixture->batches)->toHaveCount(2)->and(($this->panel)()['feedbackPending'])->toBeFalse();
})->with(['failed', 'rejected', 'partial']);

test('mixed results retry only the unconfirmed product', function () {
    $this->fixture->products[] = ($this->product)(11);
    $this->fixture->response = 'mixed';
    ($this->sync)();
    expect(view('marketplace.partials.channel-panel', ($this->panel)())->render())->toContain('2 products need attention', 'retry at the next catalog sync');
    $this->fixture->response = 'ok';
    ($this->sync)();
    expect(array_column($this->fixture->batches[1], 'productId'))->toBe(['gid://shopify/Product/11'])
        ->and(($this->panel)()['feedbackPending'])->toBeFalse();
});

test('an incomplete product read never reports provisional feedback or clears earlier issues', function () {
    ($this->sync)();
    $this->fixture->products = [($this->product)(12), ($this->product)(13)];
    $this->fixture->products[1]['variants']['pageInfo'] = ['hasNextPage' => true, 'endCursor' => 'more'];
    $this->fixture->more = [...($this->product)(13, true), 'updatedAt' => '2026-12-01T11:00:00Z'];
    expect($this->sync)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($this->fixture->batches)->toHaveCount(1)
        ->and(array_keys(($this->panel)()['publishingIssues']))->toBe([10]);
});

test('a malformed price withdraws that option and other products still sync', function () {
    $this->fixture->products = [($this->product)(10, true)];
    ($this->sync)();
    $this->fixture->products[0]['variants']['nodes'][0]['price'] = '0.003';
    $this->fixture->products[] = ($this->product)(11, true);
    ($this->sync)();
    expect($this->fixture->batches[0][0]['messages'][0])->toContain('price')
        ->and(ChannelVariant::where('variant_id', '1010')->sole()->snapshot)->toBeNull()
        ->and(ChannelVariant::where('variant_id', '1011')->sole()->snapshot['price_cents'])->toBe(1200);
});

test('feedback cannot cross registration, permission or uninstall boundaries', function () {
    $this->fixture->grant = 'read_products';
    ($this->sync)();
    $this->fixture->grant = 'write_resource_feedbacks';
    $this->fixture->app = 'gid://shopify/App/457023356929';
    ($this->sync)();
    $this->fixture->app = 'gid://shopify/App/461063225345';
    $this->fixture->duringRead = fn () => $this->install->update(['status' => 'revoked', 'payload' => []]);
    ($this->sync)();
    expect($this->fixture->batches)->toBe([])->and($this->install->fresh()->payload)->toBe([]);
});

test('Shopify feedback batches contain at most 50 products and the panel stays short', function () {
    $this->fixture->products = array_map($this->product, range(10, 60));
    ($this->sync)();
    expect(array_map('count', $this->fixture->batches))->toBe([50, 1])
        ->and(($this->panel)()['publishingIssueCount'])->toBe(51)
        ->and(($this->panel)()['publishingIssues'])->toHaveCount(5);
});
