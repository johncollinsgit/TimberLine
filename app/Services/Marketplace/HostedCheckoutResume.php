<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class HostedCheckoutResume
{
    public const CART = 'query HostedCartResume($id: ID!, $channelId: ID) @inContext(channelId: $channelId) { cart(id: $id) { id checkoutUrl attributes { key value } lines(first:41) { nodes { quantity merchandise { ... on ProductVariant { id availableForSale price { amount currencyCode } } } } } } }';

    public function __construct(private MarketplaceHostedShopify $api, private StoreOrderChannels $channels) {}

    public function available(Checkout $checkout): bool
    {
        try {
            return $this->eligible($checkout);
        } catch (ConnectionException|HttpExceptionInterface|ValidationException) {
            // A store outage must never hide an existing receipt.
            return false;
        }
    }

    private function open(Checkout $checkout): bool
    {
        return $checkout->provider === MarketplaceHostedShopify::PROVIDER && $checkout->status === 'ready'
            && $checkout->expires_at?->isFuture() && ! $checkout->paid_at && ! $checkout->provider_order_gid
            && ! isset($checkout->provider_cart['receipt']) && filled($checkout->provider_cart['id'] ?? null);
    }

    private function matchesChannel(array $snapshot, array $settings): bool
    {
        return ($settings['enabled'] ?? false) && (int) ($settings['maker_id'] ?? 0) === (int) $snapshot['maker_id']
            && ($settings['app_id'] ?? null) === $snapshot['app_id'] && ($settings['mode'] ?? null) === $snapshot['mode']
            && ($settings['shop_gid'] ?? null) === ($snapshot['commission_shop_gid'] ?? null)
            && (! isset($snapshot['channel_binding']) || $snapshot['channel_binding'] === MarketplaceHostedShopify::channelBinding($settings));
    }

    private function eligible(Checkout $checkout): bool
    {
        if (! $this->open($checkout)) {
            return false;
        }
        $snapshot = $checkout->snapshot;
        $lines = $snapshot['lines'] ?? [$snapshot];
        $terms = StoreOrderChannels::terms();
        if (! $lines || count($lines) > HostedShopBag::MAX_LINES || ($snapshot['terms'] ?? null) !== $terms
            || $checkout->group_key !== 'shop:'.$snapshot['maker_id'] || ! filled($snapshot['nonce'] ?? null)
            || ! $this->matchesChannel($snapshot, $this->api->settings($snapshot['domain']))) {
            return false;
        }
        $rows = ChannelVariant::publiclyVisible()->with('maker')->whereIntegerInRaw('id', array_column($lines, 'selection_id'))->get()->keyBy('id');
        if ($rows->count() !== count($lines)) {
            return false;
        }
        $first = $rows->first();
        foreach ($lines as $line) {
            $row = $rows->get($line['selection_id']);
            if (! $row || (int) $row->maker_id !== (int) $snapshot['maker_id'] || $row->shop_domain !== $snapshot['domain']
                || $row->shopify_store_id !== $first->shopify_store_id || $row->channel_installation_id !== $first->channel_installation_id
                || $line['variant'] !== 'gid://shopify/ProductVariant/'.$row->variant_id || $line['quantity'] < 1 || $line['quantity'] > 99
                || ($row->snapshot['price_cents'] ?? null) !== $line['unit_cents']
                || ! $this->channels->ready($row, $terms, editorial: true, quantity: $line['quantity'])) {
                return false;
            }
        }

        return ! ($snapshot['shop_pay_requested'] ?? false) || MarketplaceHostedShopify::offersShopPay($first);
    }

    public function url(Checkout $checkout, ?string $buyerIp): ?string
    {
        if (! $this->available($checkout)) {
            return null;
        }
        $snapshot = $checkout->snapshot;
        $domain = $snapshot['domain'];
        $id = $checkout->provider_cart['id'];
        try {
            $verified = $this->api->verify($domain, $snapshot['maker_id']);
            $settings = $this->api->settings($domain);
            if (! $this->matchesChannel($snapshot, $settings) || $verified['mode'] !== $snapshot['mode'] || $verified['app_id'] !== $snapshot['app_id']) {
                return null;
            }
            // Read only the attributed cart. A missing or edited cart must never start another order.
            $data = $this->api->graph($domain, $settings, self::CART, ['id' => $id, 'channelId' => $settings['channel_gid'] ?? null], true, $buyerIp);
            $cart = $data['cart'] ?? [];
            $url = $cart['checkoutUrl'] ?? '';
            $parts = is_string($url) ? parse_url($url) : false;
            if (($cart['id'] ?? null) !== $id || ($parts['scheme'] ?? null) !== 'https' || isset($parts['port']) || isset($parts['user'])
                || ! in_array($parts['host'] ?? '', [$domain, $verified['primary_host']], true) || preg_match('/[[:cntrl:]\\\\]/', $url)
                || ! $this->matchesCart($checkout, $cart)) {
                return null;
            }

            // The payment webhook or an uninstall may have arrived during the Shopify reads.
            $current = $checkout->fresh();
            if (! $current || ! $this->open($current) || $current->snapshot !== $snapshot || $current->provider_cart !== $checkout->provider_cart
                || $current->identity_id !== $checkout->identity_id || $current->session_hash !== $checkout->session_hash
                || StoreOrderChannels::terms() !== $snapshot['terms'] || ! $this->matchesChannel($snapshot, $this->api->settings($domain))) {
                return null;
            }

            return $url;
        } catch (ConnectionException|HttpExceptionInterface|ValidationException) {
            return null;
        }
    }

    private function matchesCart(Checkout $checkout, array $cart): bool
    {
        $snapshot = $checkout->snapshot;
        $attributes = collect($cart['attributes'] ?? [])->pluck('value', 'key');
        $expected = $snapshot['lines'] ?? [$snapshot];
        $actual = collect(data_get($cart, 'lines.nodes', []));
        $variants = $actual->keyBy('merchandise.id');
        if ($attributes->get('markets_makers_checkout') !== $checkout->uuid || $attributes->get('markets_makers_reference') !== $snapshot['nonce']
            || $actual->count() !== count($expected) || $variants->count() !== count($expected)) {
            return false;
        }
        foreach ($expected as $line) {
            $node = $variants->pull($line['variant']);
            if (data_get($node, 'quantity') !== $line['quantity'] || data_get($node, 'merchandise.availableForSale') !== true
                || data_get($node, 'merchandise.price.currencyCode') !== 'USD'
                || MarketplaceShopify::cents(data_get($node, 'merchandise.price.amount')) !== $line['unit_cents']) {
                return false;
            }
        }

        return true;
    }
}
