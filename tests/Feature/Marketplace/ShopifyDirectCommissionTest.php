<?php

use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\ShopifyChannelCommission;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\ShopifyCommissionPlan;

test('usage retries keep one idempotency key and a partial or full refund only reverses the difference', function () {
    Http::preventStrayRequests();
    $events = [];
    $cycleStart = now()->subDay();
    config(['evergrove_channel.app_id' => '9', 'evergrove_channel.paid_enabled' => true, 'evergrove_channel.partner_id' => '111', 'evergrove_channel.partner_token' => 'fixture']);
    Http::fake(function ($request) use (&$events, &$cycleStart) {
        if (str_starts_with($request->url(), 'https://partners.shopify.com/')) {
            $plan = ShopifyCommissionPlan::forShop('sample.myshopify.com', 'gid://shopify/Shop/1', 'gid://shopify/App/9');
            $plan['currentBillingCycle']['startTime'] = $cycleStart->toISOString();

            return Http::response(['data' => ['activeSubscription' => $plan]]);
        }
        if ($request->url() === 'https://api.shopify.com/auth/access_token') {
            return Http::response(['access_token' => 'fixture-app-events']);
        }
        expect($request->url())->toBe('https://api.shopify.com/app/unstable/events');
        $events[] = $request->data();

        return Http::response([], count($events) === 1 ? 503 : 202);
    });
    $receipt = Operation::create(['uuid' => Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => 1, 'status' => 'receivable',
        'payload' => [], 'result' => ['test' => false, 'fee_cents' => 215, 'provider_updated_at' => now()->toISOString()]]);
    $bill = Operation::create(['uuid' => Str::uuid(), 'kind' => 'mm_direct_commission', 'subject_id' => $receipt->id, 'status' => 'pending', 'payload' => ['shop_id' => 'gid://shopify/Shop/1', 'domain' => 'sample.myshopify.com', 'app_id' => 'gid://shopify/App/9']]);
    $run = fn () => app(ShopifyChannelCommission::class)->reconcile($bill->id);
    expect($run)->toThrow(\Illuminate\Http\Client\RequestException::class);
    config(['evergrove_channel.paid_enabled' => false]);
    $run();
    expect($events)->toHaveCount(1)->and($bill->fresh()->result['pending'])->toBe($events[0]);
    config(['evergrove_channel.paid_enabled' => true]);
    $run();
    $run();
    expect($events[0])->toBe($events[1])->and($bill->fresh()->result['submitted_cents'])->toBe(215);
    $receipt->update(['result' => [...$receipt->result, 'fee_cents' => 150]]);
    $run();
    $receipt->update(['status' => 'reversed', 'result' => [...$receipt->result, 'fee_cents' => 0]]);
    $run();
    $run();
    expect(array_column(array_column($events, 'attributes'), 'value'))->toBe([215, 215, -65, -150])
        ->and($bill->fresh()->result['submitted_cents'])->toBe(0)->and($bill->fresh()->status)->toBe('submitted');

    $receipt->update(['status' => 'receivable', 'result' => [...$receipt->result, 'fee_cents' => 215]]);
    $run();
    $cycleStart = now()->addDay();
    $this->travel(2)->days();
    $receipt->update(['status' => 'reversed', 'result' => [...$receipt->result, 'fee_cents' => 0, 'provider_updated_at' => now()->toISOString()]]);
    $run();
    $run();
    expect($events)->toHaveCount(5)->and($bill->fresh()->status)->toBe('review')
        ->and($bill->fresh()->result['held_correction']['attributes']['value'])->toBe(-215)
        ->and($bill->fresh()->result['submitted_cents'])->toBe(215);

});

test('the commission worker checks fresh proof for positive usage before requesting a billing token', function (string $failure) {
    Http::preventStrayRequests();
    config(['evergrove_channel.app_id' => '9', 'evergrove_channel.paid_enabled' => $failure !== 'paused',
        'evergrove_channel.partner_id' => '111', 'evergrove_channel.partner_token' => 'fixture']);
    $plan = ShopifyCommissionPlan::forShop('sample.myshopify.com', 'gid://shopify/Shop/1', 'gid://shopify/App/9');
    if ($failure === 'free') {
        $plan['items'][1]['price']['tiers'][0]['amountPerUnit'] = '0.00';
    }
    Http::fake(['partners.shopify.com/*' => Http::response(['data' => ['activeSubscription' => $failure === 'missing' ? null : $plan]])]);
    $receipt = Operation::create(['uuid' => Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => 1, 'status' => 'receivable', 'payload' => [],
        'result' => ['test' => false, 'fee_cents' => 215, 'provider_updated_at' => ($failure === 'old' ? now()->subDays(31) : now())->toISOString()]]);
    $bill = Operation::create(['uuid' => Str::uuid(), 'kind' => 'mm_direct_commission', 'subject_id' => $receipt->id, 'status' => 'pending',
        'payload' => ['shop_id' => 'gid://shopify/Shop/1', 'domain' => 'sample.myshopify.com', 'app_id' => $failure === 'wrong app' ? 'gid://shopify/App/18' : 'gid://shopify/App/9']]);
    app(ShopifyChannelCommission::class)->reconcile($bill->id);
    app(ShopifyChannelCommission::class)->reconcile($bill->id);
    if ($failure === 'paused') {
        expect($bill->fresh()->status)->toBe('pending')->and($bill->fresh()->result)->toBeEmpty();
        Http::assertNothingSent();

        return;
    }
    expect($bill->fresh()->status)->toBe('review')->and($bill->fresh()->result['held_usage']['attributes']['value'])->toBe(215);
    Http::assertSentCount($failure === 'wrong app' ? 0 : 1);
})->with(['paused', 'free', 'missing', 'old', 'wrong app']);

test('the paid switch needs an active shop-specific commission meter before allowing checkout', function () {
    Http::preventStrayRequests();
    $service = app(ShopifyChannelCommission::class);
    $settings = ['shop_gid' => 'gid://shopify/Shop/17', 'app_id' => 'gid://shopify/App/19'];
    $domain = 'free-range-fixture.myshopify.com';
    expect($service->ready($domain, $settings))->toBeFalse();
    Http::assertNothingSent();
    config(['evergrove_channel.app_id' => '19', 'evergrove_channel.paid_enabled' => true, 'evergrove_channel.partner_id' => '111', 'evergrove_channel.partner_token' => 'test-only']);
    expect($service->ready($domain, ['app_id' => 'gid://shopify/App/20'] + $settings))->toBeFalse();
    Http::assertNothingSent();
    $plan = ShopifyCommissionPlan::forShop($domain, $settings['shop_gid'], $settings['app_id']);
    Http::fake(['partners.shopify.com/*' => Http::sequence()->push(['data' => ['activeSubscription' => null]])
        ->push(['data' => ['activeSubscription' => $plan]])->push(['data' => ['activeSubscription' => $plan]])]);
    expect($service->ready($domain, $settings))->toBeFalse()->and($service->ready('other.myshopify.com', $settings))->toBeFalse()
        ->and($service->ready($domain, $settings))->toBeTrue();
});

test('paid checkout requires proof of the exact plan, cycle and undiscounted meter', function () {
    Http::preventStrayRequests();
    config(['evergrove_channel.app_id' => '19', 'evergrove_channel.paid_enabled' => true, 'evergrove_channel.partner_id' => '111', 'evergrove_channel.partner_token' => 'test-only']);
    $billing = app(ShopifyChannelCommission::class);
    $settings = ['shop_gid' => 'gid://shopify/Shop/17', 'app_id' => 'gid://shopify/App/19'];
    $domain = 'free-range-fixture.myshopify.com';
    $valid = ShopifyCommissionPlan::forShop($domain, $settings['shop_gid'], $settings['app_id']);
    $sequence = Http::sequence();
    $changes = [
        'app.id' => 'gid://shopify/App/99',
        'shop.id' => 'gid://shopify/Shop/99',
        'billingPeriod' => 'ANNUAL',
        'trialEndsAt' => now()->addHour()->toISOString(),
        'currentBillingCycle.startTime' => now()->addHour()->toISOString(),
        'currentBillingCycle.endTime' => now()->subHour()->toISOString(),
        'items.0.handle' => 'different-plan',
        'items.0.price.amount' => '5.00',
        'items.0.price.active' => false,
        'items.0.discount' => ['percentage' => 10],
        'items.1.discount' => ['amount' => '0.01'],
        'items.1.handle' => 'old-meter',
        'items.1.price.currency' => 'CAD',
        'items.1.price.active' => false,
        'items.1.price.tiers.0.amount' => 'invalid',
        'items.1.price.tiers.0.amountPerUnit' => '0.0',
        'items.1.price.tiers.0.upTo' => 100,
        'items.2' => $valid['items'][1],
    ];
    foreach ($changes as $field => $value) {
        $plan = $valid;
        data_set($plan, $field, $value);
        $sequence->push(['data' => ['activeSubscription' => $plan]]);
    }
    $missingFields = ['currentBillingCycle.startTime', 'trialEndsAt', 'items.1.discount', 'items.1.price.tiers.0.upTo'];
    foreach ($missingFields as $missing) {
        $plan = $valid;
        data_forget($plan, $missing);
        $sequence->push(['data' => ['activeSubscription' => $plan]]);
    }
    $sequence->push(['data' => ['activeSubscription' => [...$valid, 'trialEndsAt' => 'yesterday']]])
        ->push(['data' => ['activeSubscription' => $valid], 'errors' => [['message' => 'Partial reply']]])
        ->push(['data' => ['activeSubscription' => [...$valid, 'trialEndsAt' => now()->subHour()->toISOString(), 'items' => array_reverse($valid['items'])]]]);
    Http::fake(['partners.shopify.com/*' => $sequence]);
    foreach (array_keys($changes) as $field) {
        $this->assertFalse($billing->ready($domain, $settings), $field);
    }
    foreach ([...$missingFields, 'malformed trial', 'partial GraphQL reply'] as $field) {
        $this->assertFalse($billing->ready($domain, $settings), $field);
    }
    expect($billing->ready($domain, $settings))->toBeTrue();
});

test('HQ matches only submitted, invoiced and collected Shopify fees and preserves refund evidence', function () {
    $receipt = Operation::create(['uuid' => Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => 1, 'status' => 'receivable',
        'payload' => [], 'result' => ['test' => false, 'fee_cents' => 215, 'merchandise_cents' => 3000]]);
    $notice = Operation::create(['uuid' => Str::uuid(), 'kind' => 'mm_direct_commission', 'subject_id' => $receipt->id, 'status' => 'submitted',
        'payload' => [], 'result' => ['submitted_cents' => 215]]);
    $evidence = app(\App\Services\Marketplace\ShopifyFeeEvidence::class);
    $revenue = fn () => app(\App\Services\Marketplace\MarketplaceHq::class)
        ->earnings(\Carbon\CarbonImmutable::now()->subDay(), \Carbon\CarbonImmutable::now()->addDay())['billing'];
    expect($revenue()['due'])->toBe(215)->and($revenue()['collected'])->toBe(0);
    expect(fn () => $evidence->record($receipt->id, 'collected', 215, 'bank-1', 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $evidence->record($receipt->id, 'billed', 215, 'inv-1', 1);
    $evidence->record($receipt->id, 'collected', 215, 'bank-1', 1);
    $evidence->record($receipt->id, 'collected', 215, 'bank-1', 1);
    expect($revenue()['collected'])->toBe(215)->and($revenue()['due'])->toBe(0);
    $receipt->update(['status' => 'reversed', 'result' => ['test' => false, 'fee_cents' => 0]]);
    $notice->update(['result' => ['submitted_cents' => 0, 'reversed_cents' => 215]]);
    expect($revenue()['over'])->toBe(215);
    $evidence->record($receipt->id, 'billed', -215, 'credit-1', 1);
    $evidence->record($receipt->id, 'collected', -215, 'bank-2', 1);
    expect($revenue())->toBe(['submitted' => 0, 'billed' => 0, 'collected' => 0, 'reversed' => 215, 'due' => 0, 'over' => 0]);
    expect(fn () => $evidence->record($receipt->id, 'collected', -1, 'bank-3', 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
