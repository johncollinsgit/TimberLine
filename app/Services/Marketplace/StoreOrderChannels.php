<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Ramsey\Uuid\Uuid;

class StoreOrderChannels
{
    public const TERMS = 'shopify-hosted-v1';

    public function editorialCheckout(Maker $maker, array $item): ?string
    {
        if ($item['purchase_mode'] === 'quote') {
            return null;
        }
        if ($slug = $item['native_listing_slug'] ?? null) {
            $listing = $maker->listings()->publiclyVisible()->where('slug', $slug)->where('stock_quantity', '>', 0)->first();
            if ($listing && app(MarketplaceRates::class)->accepted($listing) && app(MarketplaceCheckout::class)->blockers() === [] && app(ExternalOrderStores::class)->available($listing)) {
                return route('marketplace.public.product', $listing->slug);
            }
        }
        $row = ChannelVariant::publiclyVisible()->where('maker_id', $maker->id)->where('snapshot->url', $item['product_url'])->first();

        return $row && $this->ready($row) ? route('marketplace.public.selected-catalog.visit', $row->id) : null;
    }

    public function receiptKey(ChannelVariant $row): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:hosted-sale:'.$row->maker_id.':'.$row->id)->toString();
    }

    public function accept(ChannelVariant $row, int $identityId): void
    {
        $shop = app(MarketplaceHostedShopify::class)->verify($row->shop_domain, $row->maker_id);
        Operation::updateOrCreate(['uuid' => $this->receiptKey($row)], ['subject_id' => $row->maker_id, 'kind' => 'hosted_store_terms', 'status' => 'accepted',
            'payload' => ['selection' => $row->id, 'terms' => self::TERMS, 'identity' => $identityId, 'domain' => $row->shop_domain,
                'app_id' => $shop['app_id'], 'accepted_at' => now()->toIso8601String()]]);
    }

    public function ready(ChannelVariant $row): bool
    {
        if ($row->channel_installation_id && ! in_array((int) $row->channel_installation_id, app(MarketplaceAccess::class)->settings()->readiness['live_shopify_installations'] ?? [], true)) {
            return false;
        }

        return app(SellerLaunch::class)->hosted($row) && $this->configured($row);
    }

    public function configured(ChannelVariant $row): bool
    {
        $terms = Operation::where('kind', 'hosted_store_terms')->where('subject_id', $row->maker_id)->where('uuid', $this->receiptKey($row))->where('status', 'accepted')->first()?->payload;

        if (($terms['terms'] ?? null) !== self::TERMS) {
            return false;
        }
        try {
            $settings = app(MarketplaceHostedShopify::class)->settings($row->shop_domain);
            if ($row->channel_installation_id && ((int) ($settings['installation_id'] ?? 0) !== (int) $row->channel_installation_id || ! app(ShopifyChannelCommission::class)->ready($row->shop_domain, $settings))) {
                return false;
            }
        } catch (\Illuminate\Http\Client\ConnectionException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            return false;
        }
        if (! ($row->snapshot['available'] ?? false) || (int) ($settings['maker_id'] ?? 0) !== (int) $row->maker_id
            || ! filled($settings['storefront_token'] ?? null) || ! filled($settings['app_id'] ?? null) || ! filled($settings['webhook_secret'] ?? null)
            || (($settings['mode'] ?? null) === 'test' && app()->environment('production'))
            || ! ($settings['enabled'] ?? false) || ! in_array($settings['mode'] ?? '', ['test', 'live'], true)) {
            return false;
        }

        return ($terms['terms'] ?? null) === self::TERMS && $terms['domain'] === $row->shop_domain && $terms['app_id'] === $settings['app_id'];
    }
}
