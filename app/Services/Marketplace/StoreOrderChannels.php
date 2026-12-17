<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Ramsey\Uuid\Uuid;

class StoreOrderChannels
{
    public static function terms(?array $policy = null): string
    {
        $policy ??= PilotPolicy::current();

        return 'shopify-hosted-v2-'.$policy['standard_bps'].'-'.$policy['retail_bps'];
    }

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
        $rows = ChannelVariant::publiclyVisible()->where('maker_id', $maker->id);
        $domain = MarketplaceHostedShopify::shopPayDomain($maker->slug);
        if ($domain !== null) {
            // Direct channel snapshots have no retail URL. Match only the reviewed store and exact option.
            $host = config('marketplace_editorial_shop.makers')[$maker->slug] ?? null;
            if (! $host || ($item['maker_slug'] ?? null) !== $maker->slug || $item['purchase_mode'] !== 'checkout'
                || ! preg_match('~^(https://'.preg_quote($host, '~').'/products/[a-zA-Z0-9_-]+)\?variant=([1-9][0-9]{0,19})$~D', $item['product_url'], $match)
                || $match[1] !== ($item['source_url'] ?? null)) {
                return null;
            }
            $rows->where('shop_domain', $domain)->where('variant_id', $match[2])->where('snapshot->available', true)
                ->where(fn ($source) => $source->whereNotNull('channel_installation_id')->orWhere('snapshot->url', $item['product_url']))
                ->orderByDesc('channel_installation_id');
        } else {
            $rows->where('snapshot->url', $item['product_url']);
        }
        $row = $rows->first();

        return $row && $this->ready($row, editorial: $domain !== null) ? route('marketplace.public.selected-catalog.visit', $row->id) : null;
    }

    public function receiptKey(ChannelVariant $row, ?string $terms = null): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:hosted-sale:'.$row->maker_id.':'.$row->id.':'.$row->shop_domain.':'.$row->channel_installation_id.':'.($terms ?? self::terms()))->toString();
    }

    public function accept(ChannelVariant $row, int $identityId, string $terms): void
    {
        $policy = PilotPolicy::current();
        if ($terms !== self::terms($policy)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['terms' => 'The Shopify terms changed. Review them again before accepting.']);
        }
        $shop = app(MarketplaceHostedShopify::class)->verify($row->shop_domain, $row->maker_id);
        abort_unless($terms === self::terms(), 409, 'The seller terms changed. Refresh the page to review the new terms.');
        Operation::firstOrCreate(['uuid' => $this->receiptKey($row, $terms)], ['subject_id' => $row->maker_id, 'kind' => 'hosted_store_terms', 'status' => 'accepted',
            'payload' => ['selection' => $row->id, 'terms' => $terms, 'policy_version' => $policy['version'], 'identity' => $identityId, 'domain' => $row->shop_domain,
                'app_id' => $shop['app_id'], 'accepted_at' => now()->toIso8601String()]]);
    }

    public function ready(ChannelVariant $row, ?string $terms = null, bool $editorial = false): bool
    {
        if ($row->channel_installation_id && ! in_array((int) $row->channel_installation_id, app(MarketplaceAccess::class)->settings()->readiness['live_shopify_installations'] ?? [], true)) {
            return false;
        }

        return app(SellerLaunch::class)->hosted($row) && $this->configured($row, $terms, $editorial);
    }

    public function configured(ChannelVariant $row, ?string $version = null, bool $editorial = false): bool
    {
        $version ??= self::terms();
        $terms = Operation::where('kind', 'hosted_store_terms')->where('subject_id', $row->maker_id)->where('uuid', $this->receiptKey($row, $version))->where('status', 'accepted')->first()?->payload;

        if (($terms['terms'] ?? null) !== $version) {
            return false;
        }
        try {
            $settings = app(MarketplaceHostedShopify::class)->settings($row->shop_domain);
            if ($row->channel_installation_id && ((int) ($settings['installation_id'] ?? 0) !== (int) $row->channel_installation_id || ! $this->billingReady($row, $settings, $editorial))) {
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

        return $terms['domain'] === $row->shop_domain && $terms['app_id'] === $settings['app_id'];
    }

    private function billingReady(ChannelVariant $row, array $settings, bool $editorial): bool
    {
        $billing = app(ShopifyChannelCommission::class);
        // Reuse one subscription check across editorial cards only. Purchases always check again.
        if (! $editorial || ! app()->bound('request') || ! request()->isMethod('GET') || ! request()->route()) {
            return $billing->ready($row->shop_domain, $settings);
        }
        $key = implode(':', ['mm_editorial_meter', $row->maker_id, $row->channel_installation_id, $row->shop_domain, $settings['app_id'], $settings['shop_gid'] ?? '']);
        $attributes = request()->attributes;
        if (! $attributes->has($key)) {
            // A timeout is handled by configured(). Keep the other cards in preview on that page.
            $attributes->set($key, false);
            $attributes->set($key, $billing->ready($row->shop_domain, $settings));
        }

        return $attributes->get($key);
    }
}
