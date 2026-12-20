<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\MarketplaceOrders;
use App\Services\Marketplace\OrderEmailItem;
use App\Services\Marketplace\OrderUpdateEmails;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.host' => 'marketsandmakers.test', 'mail.default' => 'array',
        'marketplace-mail.order_updates_enabled' => true, 'marketplace-mail.order_from_address' => 'orders@marketsandmakers.test',
        'marketplace-mail.order_reply_to' => 'help@marketsandmakers.test']);
    Http::preventStrayRequests();
    $this->transport = Mail::mailer('array')->getSymfonyTransport();
    $this->emails = app(OrderUpdateEmails::class);
    $this->tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    $this->store = Store::create(['tenant_id' => $this->tenant->id, 'name' => 'Markets and Makers',
        'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->buyer = Identity::create(['email' => 'buyer@example.test', 'active' => true]);
    $this->owner = Identity::create(['email' => 'mugmaker@example.test', 'active' => true]);
    $this->otherOwner = Identity::create(['email' => 'vasemaker@example.test', 'active' => true]);
    $this->maker = Maker::create(['slug' => 'mug-studio', 'name' => 'Mug Studio', 'city' => 'Easley', 'story' => 'Ceramics', 'status' => 'approved']);
    $this->otherMaker = Maker::create(['slug' => 'vase-studio', 'name' => 'Vase Studio', 'city' => 'Easley', 'story' => 'Vases', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'active' => true, 'role' => 'owner']);
    Membership::create(['maker_id' => $this->otherMaker->id, 'identity_id' => $this->otherOwner->id, 'active' => true, 'role' => 'owner']);
    $this->checkout = Checkout::create(['uuid' => Str::uuid(), 'provider' => 'stripe', 'session_hash' => hash('sha256', 'fixture'), 'expires_at' => now()->addHour(), 'group_key' => 'shipping',
        'status' => 'paid', 'paid_at' => now(), 'snapshot' => ['merchant' => ['store_id' => $this->store->id, 'tenant_id' => $this->tenant->id,
            'account_id' => 'acct_fixture', 'livemode' => true]], 'provider_cart' => ['payment_intent_id' => 'pi_fixture', 'shipping_tax_cents' => 0]]);
    $this->order = Order::create(['checkout_id' => $this->checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'pi_fixture',
        'number' => 'MM-EMAIL', 'identity_id' => $this->buyer->id, 'customer' => ['email' => $this->buyer->email,
            'shipping_address' => ['address1' => 'Private billing address']], 'email_hash' => hash('sha256', $this->buyer->email),
        'group_key' => 'shipping', 'status' => 'paid', 'test_mode' => false, 'merchandise_cents' => 8000,
        'shipping_cents' => 1200, 'tax_cents' => 644, 'total_cents' => 9844]);
    $this->line = $this->order->lines()->create(['maker_id' => $this->maker->id, 'listing_id' => 1, 'rate_id' => 1, 'provider_line_gid' => 'li_mug',
        'title' => 'Everyday mug', 'quantity' => 2, 'unit_price_cents' => 2500, 'maker_unit_cents' => 2000]);
    $this->otherLine = $this->order->lines()->create(['maker_id' => $this->otherMaker->id, 'listing_id' => 2, 'rate_id' => 1, 'provider_line_gid' => 'li_vase',
        'title' => 'Tall vase', 'quantity' => 1, 'unit_price_cents' => 3000, 'maker_unit_cents' => 2400]);
    $this->pending = fn () => Operation::where('kind', OrderUpdateEmails::KIND)->get()->pluck('payload')->keyBy('to');
    config(['marketplace_editorial_shop.makers' => ['mug-studio' => 'mug.example.test']]);
    $this->photo = 'https://mug.example.test/cdn/shop/files/mug.webp?v=123';
    $this->otherPhoto = '/storage/marketplace/'.$this->otherMaker->id.'/vase.png';
    $this->checkout->update(['snapshot' => [...$this->checkout->snapshot, 'lines' => [
        ['listing_id' => 2, 'maker_id' => $this->otherMaker->id, 'images' => [$this->otherPhoto]],
        ['listing_id' => 1, 'maker_id' => $this->maker->id, 'images' => ['https://third.example.test/a.jpg', $this->photo]],
    ]]]);
});

test('discounted merchandise and frozen photos stay with the shopper and the correct maker', function () {
    $this->line->update(['discount_cents' => 200]);
    $this->order->update(['discount_cents' => 200, 'total_cents' => 9644]);
    $this->emails->paid($this->order);
    $rows = ($this->pending)();
    $mug = $rows[$this->owner->email];
    $vase = $rows[$this->otherOwner->email];
    $buyer = $rows[$this->buyer->email];
    expect($buyer['amount_cents'])->toBe(9644)->and($buyer['items'])->toHaveCount(2)
        ->and($buyer['breakdown'])->toBe(['subtotal_cents' => 7800, 'shipping_cents' => 1200, 'tax_cents' => 644])
        ->and($mug)->not->toHaveKey('breakdown')->and($vase)->not->toHaveKey('breakdown')
        ->and($mug['amount_cents'])->toBeNull()->and($mug['items'])->toHaveCount(1)
        ->and($mug['items'][0])->toMatchArray(['title' => 'Everyday mug', 'maker' => 'Mug Studio', 'quantity' => 2,
            'unit_price_cents' => 2400, 'line_total_cents' => 4800, 'image_url' => $this->photo])
        ->and($vase['items'])->toHaveCount(1)->and($vase['items'][0]['image_url'])->toBe('https://marketsandmakers.test'.$this->otherPhoto)
        ->and($buyer['items'])->toContain($mug['items'][0], $vase['items'][0])
        ->and(json_encode($mug))->not->toContain('Tall vase', 'vase.png', $this->buyer->email, 'third.example.test');
    $this->maker->update(['name' => 'Renamed']);
    $this->checkout->update(['snapshot' => ['merchant' => $this->checkout->snapshot['merchant']]]);
    $this->emails->paid($this->order);
    expect(($this->pending)()[$this->owner->email])->toBe($mug);
    Http::assertNothingSent();
});

test('a paid shopper sees only the original reconciled charges for the purchased merchandise', function (int $shipping, int $tax) {
    $this->otherLine->delete();
    $this->order->update(['merchandise_cents' => 5000, 'shipping_cents' => $shipping, 'tax_cents' => $tax, 'total_cents' => 5410]);
    $this->emails->paid($this->order);
    $this->order->update(['shipping_cents' => 0, 'tax_cents' => 0, 'total_cents' => 5000]);
    $this->emails->paid($this->order);
    $buyer = ($this->pending)()[$this->buyer->email];
    expect($buyer['amount_cents'])->toBe(5410)
        ->and($buyer['breakdown'])->toBe(['subtotal_cents' => 5000, 'shipping_cents' => $shipping, 'tax_cents' => $tax]);
})->with(['tax only' => [0, 410], 'shipping only' => [410, 0], 'both' => [300, 110]]);

test('receipts omit an unnecessary or unverifiable breakdown and preserve the actual total', function (string $case) {
    match ($case) {
        'no extras' => $this->order->update(['shipping_cents' => 0, 'tax_cents' => 0, 'total_cents' => 8000]),
        'wrong total' => $this->order->update(['total_cents' => 9845]),
        'wrong line' => $this->line->update(['unit_price_cents' => 2501]),
        'wrong discount' => $this->order->update(['merchandise_cents' => 8100, 'discount_cents' => 100]),
        'missing price' => $this->line->update(['discount_cents' => 5100]),
    };
    $this->emails->paid($this->order);
    $buyer = ($this->pending)()[$this->buyer->email];
    expect($buyer)->not->toHaveKey('breakdown')->and($buyer['amount_cents'])->toBe($this->order->total_cents);
})->with(['no extras', 'wrong total', 'wrong line', 'wrong discount', 'missing price']);

test('a maker loses delivery of an item that no longer belongs to them', function () {
    $this->emails->paid($this->order);
    $this->line->update(['maker_id' => $this->otherMaker->id]);
    expect($this->emails->run())->toBe(2)
        ->and(Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'held')->sole()->payload['maker'])
        ->toBe($this->maker->id);
    Http::assertNothingSent();
});

test('fulfillment only lists the remaining quantity after a refund', function () {
    $this->line->update(['refunded_quantity' => 1, 'fulfillment_status' => 'ready']);
    $this->emails->fulfillment($this->line, 'ready');
    $notice = ($this->pending)()->sole();
    expect($notice)->not->toHaveKey('breakdown');
    expect($notice['to'])->toBe($this->buyer->email)->and($notice['items'])->toHaveCount(1)
        ->and($notice['items'][0])->toMatchArray(['quantity' => 1, 'unit_price_cents' => 2500, 'line_total_cents' => 2500, 'image_url' => $this->photo]);
});

test('refund photos and units describe the current return while only the shopper sees the verified total', function () {
    $this->line->update(['refunded_quantity' => 2]);
    LedgerEntry::create(['maker_id' => $this->maker->id, 'order_line_id' => $this->line->id, 'source_key' => 'native-refund:re_item:'.$this->line->id,
        'kind' => 'refund', 'amount_cents' => -2000]);
    $refund = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'native_refund', 'subject_id' => $this->line->id,
        'status' => 'completed', 'payload' => ['quantity' => 1, 'expected_cents' => 2675],
        'result' => ['id' => 're_item', 'status' => 'succeeded', 'currency' => 'usd', 'amount' => 2675]]);
    $this->emails->refund($this->order, $refund);
    $rows = ($this->pending)();
    expect($rows)->toHaveCount(2)->and($rows[$this->buyer->email]['amount_cents'])->toBe(2675)
        ->and($rows[$this->buyer->email])->not->toHaveKey('breakdown')
        ->and($rows[$this->owner->email]['amount_cents'])->toBeNull()
        ->and($rows[$this->owner->email]['items'][0])->toMatchArray(['quantity' => 1, 'unit_price_cents' => 2500,
            'line_total_cents' => 2500, 'image_url' => $this->photo]);
});

test('shipping refunds never imply a merchandise return', function () {
    $refund = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'native_refund', 'subject_id' => $this->line->id,
        'status' => 'completed', 'payload' => ['quantity' => 0, 'shipping_cents' => 600, 'expected_cents' => 600],
        'result' => ['id' => 're_shipping', 'status' => 'succeeded', 'currency' => 'usd', 'amount' => 600]]);
    app(MarketplaceOrders::class)->recordShippingOnlyRefund($this->order, $refund);
    $rows = ($this->pending)();
    expect($rows)->toHaveCount(2)->and($rows[$this->buyer->email]['amount_cents'])->toBe(600);
    foreach ($rows as $notice) {
        expect($notice)->not->toHaveKey('breakdown');
        expect($notice['items'][0])->toMatchArray(['title' => 'Shipping refund', 'quantity' => 0,
            'unit_price_cents' => null, 'line_total_cents' => null, 'image_url' => null]);
    }
});

test('ambiguous partial unit discounts and mismatched photos stay out of order messages', function () {
    $this->line->update(['discount_cents' => 201, 'refunded_quantity' => 1]);
    $this->checkout->update(['snapshot' => [...$this->checkout->snapshot, 'lines' => [
        ['maker_id' => $this->otherMaker->id, 'listing_id' => 1, 'images' => [$this->photo]],
        ['maker_id' => $this->maker->id, 'listing_id' => 2, 'images' => [$this->photo]],
    ]]]);
    expect(OrderEmailItem::snapshot($this->order->fresh(), $this->store, $this->line, 1))
        ->toMatchArray(['quantity' => 1, 'unit_price_cents' => null, 'line_total_cents' => null, 'image_url' => null]);
    expect(OrderEmailItem::snapshot($this->order->fresh(), $this->store, $this->line, 2))->toBe([]);
});

test('product photos require the original maker, trusted static path and safe URL', function () {
    $cdn = 'https://cdn.shopify.com/s/files/1/0123/files/tool.jpg?v=123&width=240';
    expect(OrderEmailItem::publicPhoto($this->store, $this->maker, $cdn))->toBe($cdn)
        ->and(OrderEmailItem::publicPhoto($this->store, $this->maker, '/images/marketplace/tool.webp'))->toBe('https://marketsandmakers.test/images/marketplace/tool.webp')
        ->and(OrderEmailItem::publicPhoto($this->store, $this->otherMaker, $this->photo))->toBeNull()
        ->and(OrderEmailItem::publicPhoto(null, $this->maker, $cdn))->toBeNull();
    foreach ([$this->otherPhoto, [], 'data:image/png,test', 'https://third.example.test/tool.jpg', 'http://cdn.shopify.com/s/files/tool.jpg',
        'https://cdn.shopify.com.other.test/s/files/tool.jpg', 'https://other@cdn.shopify.com/s/files/tool.jpg',
        '/storage/private/customer.png', '/images/marketplace/../private.jpg', '/images/marketplace/%2e%2e/private.jpg',
        '/images/marketplace/tool.svg', '//example.test/pixel.png', $cdn.'&token=sensitive', $cdn.'#private'] as $unsafe) {
        expect(OrderEmailItem::publicPhoto($this->store, $this->maker, $unsafe))->toBeNull();
    }
    Http::assertNothingSent();
});
