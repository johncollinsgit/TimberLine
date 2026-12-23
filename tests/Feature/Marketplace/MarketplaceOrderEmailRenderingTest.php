<?php

use App\Mail\MarketplaceOrderUpdateMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['marketplace.host' => 'marketsandmakers.test', 'mail.default' => 'array']);
    $this->product = [
        'title' => 'Wick Trimmer', 'maker' => 'Oak & Pine', 'quantity' => 2,
        'unit_price_cents' => 1200, 'line_total_cents' => 2400,
        'image_url' => 'https://marketsandmakers.test/storage/marketplace/1/wick-trimmer.jpg',
    ];
    $this->receipt = [
        'from' => 'orders@marketsandmakers.test', 'reply_to' => 'help@marketsandmakers.test',
        'host' => 'marketsandmakers.test', 'url' => 'https://marketsandmakers.test/account/orders/7',
        'number' => 'MM-317', 'kind' => 'paid', 'maker' => null, 'currency' => 'USD',
        'amount_cents' => 2765, 'items' => [$this->product],
        'breakdown' => ['subtotal_cents' => 2400, 'shipping_cents' => 225, 'tax_cents' => 140],
        'private_code' => 'hidden-code', 'customer' => ['address' => 'private-address'],
    ];
    $this->renderUpdate = function (array $changes = []): Email {
        $mail = new MarketplaceOrderUpdateMail((string) Str::uuid(), [...$this->receipt, ...$changes]);
        Mail::mailer('array')->to('recipient@example.test')->send($mail);

        return Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    };
});

test('the branded receipt keeps quantity, item price and the actual charged total distinct in both formats', function () {
    $message = ($this->renderUpdate)();
    $html = $message->getHtmlBody();
    $plain = $message->getTextBody();
    expect($message->getSubject())->toBe('Order confirmed · MM-317')
        ->and(collect($message->getAttachments())->map(fn ($asset) => $asset->getFilename())->all())
        ->toEqualCanonicalizing(['wordmark-email.png', 'blue-ridge-email.jpg'])
        ->and($html)->toContain('Markets &amp; Makers', 'Wick Trimmer', 'Oak &amp; Pine',
            $this->product['image_url'], '2 × $12.00', '$24.00', 'Total paid', '$27.65 USD',
            'mailto:help@marketsandmakers.test', 'clicktracking="off"', 'width=device-width')
        ->and(substr_count($html, 'class="receipt-button"'))->toBe(1)
        ->and($plain)->toContain('2 × Wick Trimmer · Oak & Pine · $12.00 each · $24.00', 'Shipping $2.25', 'Sales tax $1.40', 'Total paid $27.65 USD')
        ->not->toContain('cid:', 'wick-trimmer.jpg', '&amp;');
    foreach ([$html, $plain] as $body) {
        expect($body)->toContain('MM-317', 'View your order', $this->receipt['url'], 'help@marketsandmakers.test', 'Shipping', '$2.25', 'Sales tax', '$1.40')
            ->not->toContain('private-address', 'hidden-code', 'Subtotal');
    }
    Http::assertNothingSent();
});

test('the current receipt displays the approved tent wordmark without the alternate brand', function () {
    config(['marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
    $message = ($this->renderUpdate)();
    $html = $message->getHtmlBody();

    expect($message->getFrom()[0]->getName())->toBe('Markets & Makers')
        ->and($message->getAttachments()[0]->getBody())->toBe(file_get_contents(public_path('images/marketplace/tent/wordmark-mail.png')))
        ->and($html)->toContain('alt="Markets &amp; Makers"', $this->product['image_url'], '2 × $12.00', '$27.65 USD', $this->receipt['url'])
        ->and(html_entity_decode(strip_tags($html)))->not->toContain('Maker & Basket')
        ->and($message->getTextBody())->toContain('Markets & Makers')->not->toContain('Maker & Basket');
    Http::assertNothingSent();
});

test('the paid receipt explains tax or shipping without zero or duplicate rows', function (int $shipping, int $tax, string $shown, string $omitted) {
    $message = ($this->renderUpdate)([
        'amount_cents' => 5410,
        'items' => [[...$this->product, 'unit_price_cents' => 2500, 'line_total_cents' => 5000]],
        'breakdown' => ['subtotal_cents' => 5000, 'shipping_cents' => $shipping, 'tax_cents' => $tax],
    ]);
    foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
        expect($body)->toContain('$50.00', $shown, '$4.10', '$54.10 USD')->not->toContain($omitted, '$0.00', 'Subtotal');
    }
})->with([[0, 410, 'Sales tax', 'Shipping'], [410, 0, 'Shipping', 'Sales tax']]);

test('a missing or contradictory breakdown cannot change the original charged total', function (?array $breakdown) {
    $message = ($this->renderUpdate)(['breakdown' => $breakdown]);
    foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
        expect($body)->toContain('$27.65 USD')->not->toContain('Shipping', 'Sales tax');
    }
})->with([
    [null],
    [['subtotal_cents' => 2400, 'shipping_cents' => 250, 'tax_cents' => 140]],
    [['subtotal_cents' => 2400, 'shipping_cents' => -5, 'tax_cents' => 370]],
    [['subtotal_cents' => 2400, 'shipping_cents' => 365]],
]);

test('maker updates cannot display the shopper total or shopper action', function (string $kind) {
    $url = 'https://marketsandmakers.test/maker/8?tab=orders';
    $message = ($this->renderUpdate)(['kind' => $kind, 'maker' => 8, 'url' => $url]);
    foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
        expect($body)->toContain('Wick Trimmer', '$24.00', 'Open Maker orders', $url)
            ->not->toContain('Total paid', '$27.65', 'View your order', '/account/orders', 'Sales tax', 'Shipping');
    }
})->with(['paid', 'refunded']);

test('fulfillment receipts keep item details without presenting a second charge', function (string $kind, string $heading) {
    $message = ($this->renderUpdate)(['kind' => $kind, 'amount_cents' => null]);
    foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
        expect($body)->toContain($heading, 'Wick Trimmer', '$24.00', 'View your order')
            ->not->toContain('Total paid', 'hidden-code');
    }
})->with([
    ['ready', 'Ready for pickup'], ['collected', 'Pickup collected'],
    ['shipped', 'Your order is on its way'], ['delivered', 'Package delivered'],
]);

test('a shipping refund has no unit count, product photo or merchandise amount', function () {
    $item = [...$this->product, 'title' => 'Shipping refund', 'quantity' => 0];
    $message = ($this->renderUpdate)(['kind' => 'refunded', 'items' => [$item], 'amount_cents' => 600]);
    foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
        expect($body)->toContain('Shipping refund', '$6.00 USD', 'Refund confirmed')
            ->not->toContain('Qty 0', '0 ×', '$24.00', '$12.00', 'wick-trimmer.jpg', 'Total paid');
    }
});

test('older snapshots stay readable, missing values stay blank and free merchandise keeps its zero price', function () {
    unset($this->receipt['breakdown']);
    $message = ($this->renderUpdate)(['items' => [
        ['title' => 'Old order', 'quantity' => 1, 'maker' => null],
        ['title' => '<b>Gift</b>', 'maker' => 'Oak & Pine', 'quantity' => 1, 'unit_price_cents' => 0, 'line_total_cents' => 0,
            'image_url' => 'http://images.example.test/customer.jpg', 'url' => 'https://different.example.test/products/gift'],
    ]]);
    expect($message->getHtmlBody())->toContain('Old order', 'Qty 1', '&lt;b&gt;Gift&lt;/b&gt;', '$0.00')
        ->not->toContain('<b>Gift</b>', 'customer.jpg', 'different.example.test')
        ->and($message->getTextBody())->toContain('1 × Old order', '$0.00')
        ->and(substr_count($message->getTextBody(), '$0.00'))->toBe(1);
});

test('a linked product inquiry keeps the from price and photo without inventing an order quantity', function () {
    $url = 'https://marketsandmakers.test/shop/goods/oak-pine/wick-trimmer';
    $item = [...$this->product, 'quantity' => null, 'price_is_from' => true, 'line_total_cents' => null, 'url' => $url];
    $message = ($this->renderUpdate)(['items' => [$item], 'amount_cents' => null]);
    expect($message->getHtmlBody())->toContain($item['image_url']);
    foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
        expect($body)->toContain('Wick Trimmer', 'From $12.00', $url)
            ->not->toContain('Qty ', ' × ', 'each', '$24.00', 'Total paid');
    }
});

test('the local Basket mail preview keeps transactional links, photographs, pricing and identity intact', function () {
    config(['marketplace.basket_design_preview' => true]);
    $message = ($this->renderUpdate)();
    expect($message->getFrom()[0]->getName())->toBe('Maker & Basket')
        ->and($message->getFrom()[0]->getAddress())->toBe($this->receipt['from'])
        ->and($message->getHtmlBody())->toContain('Maker &amp; Basket', 'Powered by Everbranch', 'Wick Trimmer',
            $this->product['image_url'], '2 × $12.00', '$24.00', 'Total paid', '$27.65 USD',
            'mailto:help@marketsandmakers.test', 'clicktracking="off"', 'width=device-width', $this->receipt['url'])
        ->not->toContain('private-address', 'hidden-code', 'Markets &amp; Makers')
        ->and($message->getTextBody())->toContain('Maker & Basket', '2 × Wick Trimmer', '$27.65 USD');
    expect(collect($message->getAttachments())->map(fn ($asset) => $asset->getFilename())->all())->toBe(['basket-mail.png']);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        \Illuminate\Support\Facades\File::put($directory.'/mail-order.html', preg_replace('~src="cid:[^"]+"~',
            'src="/images/marketplace/basket/basket-mail.png"', $message->getHtmlBody()));
    }
    Http::assertNothingSent();
});
