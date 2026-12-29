<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideoTag;
use App\Models\Marketplace\VideoCatalogSource;
use App\Models\TenantSite;
use App\Models\WebsiteProductVariant;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class MakerVideoCatalog
{
    /** Ordered, local product references for published videos on a Stories page.
     * Provider-only tags still go through Watch's on-demand availability check. */
    public function storyKeys(Collection $videos): Collection
    {
        if ($videos->isEmpty()) {
            return collect();
        }
        $tags = MakerVideoTag::whereIn('video_id', $videos->pluck('id'))->where('active', true)
            ->orderBy('start_seconds')->orderBy('id')->get(['id', 'video_id', 'product_key']);
        $options = TaggedStoreOptions::forTags($tags);

        return $tags->groupBy('video_id')->map(fn ($group) => $group->map(function ($tag) use ($options) {
            if ($options->has($tag->id)) {
                return 'selection:'.$options[$tag->id];
            }

            return preg_match('/^(marketplace|editorial):[1-9][0-9]{0,17}$/D', $tag->product_key) ? $tag->product_key : null;
        })->filter()->values());
    }

    public function options(Maker $maker): array
    {
        $cards = [];
        foreach ($maker->listings()->where('status', 'approved')->with('squarespaceVariant.store')->orderBy('title')->get() as $listing) {
            $cards[] = $this->listingCard($maker, $listing);
        }
        foreach (app(EditorialShopCatalog::class)->reviewedFor($maker) as $item) {
            if ($item['preference_id'] !== null) {
                $cards[] = $this->editorialCard($maker, $item);
            }
        }
        foreach (VideoCatalogSource::where('maker_id', $maker->id)->orderBy('id')->get() as $source) {
            foreach ($source->selections ?? [] as $id => $snapshot) {
                if ($source->provider === 'shopify') {
                    // The editor can show a saved label while Shopify is offline. Saving or opening a tag revalidates it.
                    $cards[] = $this->card($maker, 'shopify:'.$source->id.':'.$id, $snapshot['label'], $snapshot['variant'], false, null);
                } elseif ($card = $this->nativeCard($maker, $source, (int) $id)) {
                    $cards[] = $card;
                }
            }
        }

        return $cards;
    }

    public function resolve(Maker $maker, string $key, bool $deferShopify = false): ?array
    {
        if (preg_match('/^editorial:([1-9][0-9]{0,18})$/D', $key, $parts)) {
            $item = app(EditorialShopCatalog::class)->reviewedFor($maker)
                ->first(fn (array $item) => (string) $item['preference_id'] === $parts[1]);

            return $item ? $this->editorialCard($maker, $item) : null;
        }
        if (preg_match('/^marketplace:([1-9][0-9]{0,18})$/D', $key, $parts)) {
            $listing = $maker->listings()->where('status', 'approved')->find($parts[1]);

            return $listing ? $this->listingCard($maker, $listing) : null;
        }
        if (! preg_match('/^(everbranch|shopify):([1-9][0-9]{0,18}):([1-9][0-9]{0,19})$/D', $key, $parts)) {
            return null;
        }
        [, $provider, $ref, $id] = $parts;
        $source = VideoCatalogSource::where('maker_id', $maker->id)->where('provider', $provider)
            ->where($provider === 'shopify' ? 'id' : 'reference', $ref)->first();
        if (! $source || ! isset($source->selections[$id])) {
            return null;
        }
        if ($provider === 'everbranch') {
            return $this->nativeCard($maker, $source, (int) $id);
        }
        $cacheKey = 'mm-video-variant:'.$source->id.':'.$id;
        // A page of shorts can contain dozens of different tags. On a cold
        // cache, let the normal shop action check this variant on demand.
        $live = $deferShopify ? Cache::get($cacheKey) : Cache::remember($cacheKey, 45, function () use ($source, $id) {
            try {
                return app(MakerVideoShopify::class)->variants($source, id: $id)['variants'][$id] ?? [];
            } catch (ValidationException) {
                return [];
            }
        });
        if ($deferShopify && $live === null) {
            $snapshot = $source->selections[$id];

            return [...$this->card($maker, $key, $snapshot['label'], $snapshot['variant'], false, null), 'check_on_click' => true];
        }
        if (! $live) {
            return null;
        }

        return $this->card($maker, $key, $live['label'], $live['variant'], $live['available'], $live['href'],
            price: $live['price'] ?? null, image: $this->photo([$live['image'] ?? null]));
    }

    private function editorialCard(Maker $maker, array $item): array
    {
        $price = $this->usd($item['price_cents'] ?? null);
        $card = $this->card($maker, 'editorial:'.$item['preference_id'], $item['title'], $item['variant_label'] ?? '', false, null, 'preview',
            price: $price !== null && $item['price_is_from'] ? 'From '.$price : $price, image: $this->photo([$item['photo_url']]),
            previewUrl: route('marketplace.public.shop.good', [$maker->slug, $item['slug']], false));

        return [...$card, 'affiliate' => $item['affiliate'] ?? false];
    }

    private function nativeCard(Maker $maker, VideoCatalogSource $source, int $id): ?array
    {
        if (! $maker->tenant_id) {
            return null;
        }
        $site = TenantSite::forTenantId($maker->tenant_id)->where('public_enabled', true)->where('status', 'published')
            ->with('tenant', 'publishedSiteVersion')->find($source->reference);
        if (! $site) {
            return null;
        }
        $variant = WebsiteProductVariant::forTenantId($maker->tenant_id)->with('product')
            ->whereHas('product', fn ($q) => $q->where('tenant_id', $maker->tenant_id)->where('tenant_site_id', $site->id)
                ->where('status', 'active')->whereIn('product_type', ['physical', 'quote']))->find($id);
        if (! $variant) {
            return null;
        }
        $key = 'everbranch:'.$site->id.':'.$id;
        $consentedQuote = $source->selections[$id]['quote_url'] ?? null;
        if ($variant->product->product_type === 'quote') {
            $url = $this->quoteDestination($site, $variant);
            $available = $url !== null && $url === $consentedQuote;

            $affiliate = $available && $maker->slug === 'carolina-barrel-co-hrcgig'
                && str_starts_with($url, ConnectedWebsiteService::ORIGIN.'/products/')
                && in_array($variant->product->handle, ['convertible-lift-barrel-bar', 'lift-barrel'], true);
            if ($affiliate) {
                // Preserve the exact consented product, option and anchor when adding its referral code.
                $url = str_replace('#order', '&ref=markets-and-makers#order', $url);
            }

            $image = $available ? $this->photo($variant->product->media ?? [], 'https://'.parse_url($url, PHP_URL_HOST)) : null;

            return [...$this->card($maker, $key, $variant->product->title, $variant->title, $available, $url, 'maker_quote', image: $image), 'affiliate' => $affiliate];
        }
        if ($consentedQuote !== null || data_get($site->publishedSiteVersion?->settings ?? $site->settings, 'domain_choice') === 'everbranch_subdomain') {
            return null;
        }
        // A maker who allocated this variant to marketplace checkout should receive its existing order and fee terms.
        $listing = $maker->listings()->where('source_variant_id', $id)->where('status', 'approved')->where('stock_quantity', '>', 0)->first();
        if ($listing) {
            $market = $this->listingCard($maker, $listing);
            if ($market['available']) {
                return ['key' => $key, ...array_diff_key($market, ['key' => true])];
            }
        }
        $websites = app(ManagedWebsiteService::class);
        $host = $site->subdomain.'.'.config('tenancy.domains.canonical.base_domain');
        $product = $variant->product;
        $public = $websites->publicPage($site->tenant, '');
        $available = ($public['site']->id ?? null) === $site->id && $websites->publicHostAllowed($site, $host)
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && app(WebsiteCommerceService::class)->checkoutReadiness($site->tenant)['ready']
            && $variant->is_available && (! $product->track_inventory || $variant->inventory_quantity === null || $variant->inventory_quantity > 0);

        return $this->card($maker, $key, $product->title, $variant->title, (bool) $available, 'https://'.$host.'/products/'.rawurlencode($product->handle).'?variant='.$id,
            price: $this->usd($variant->price_cents), image: $available ? $this->photo($product->media ?? [], 'https://'.$host) : null);
    }

    /** Return an exact product page whose public quote form is backed by the current site and product. */
    public function quoteDestination(TenantSite $site, WebsiteProductVariant $variant): ?string
    {
        $product = $variant->product;
        if (! $site->public_enabled || $site->status !== 'published' || $product?->product_type !== 'quote'
            || $product->status !== 'active' || (int) $variant->tenant_id !== (int) $site->tenant_id
            || (int) $product->tenant_id !== (int) $site->tenant_id || (int) $product->tenant_site_id !== (int) $site->id
            || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $product->handle)) {
            return null;
        }
        // The hosted quote form records a product and the connected form initially selects its first option.
        // Share an exact choice only while both the seller and shopper can identify it unambiguously.
        if (! $variant->is_available || $product->variants()->where('tenant_id', $site->tenant_id)
            ->where('is_available', true)->whereKeyNot($variant->id)->exists()) {
            return null;
        }
        $websites = app(ManagedWebsiteService::class);
        $host = $site->subdomain.'.'.config('tenancy.domains.canonical.base_domain');
        if (! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || ! $websites->publicHostAllowed($site, $host)) {
            return null;
        }
        $url = 'https://'.$host.'/products/'.rawurlencode($product->handle).'?variant='.$variant->id;
        $connected = app(ConnectedWebsiteService::class);
        if ($connected->connected($site)) {
            if (! $connected->publicCatalogAvailable($site)) {
                return null;
            }

            // The connected quote receiver only accepts available variants from the published catalog.
            return $product->track_inventory && $variant->inventory_quantity < 1 ? null : $url.'#order';
        }
        $published = $websites->publicPage($site->tenant, '');

        return ($published['site']->id ?? null) === $site->id ? $url : null;
    }

    private function listingCard(Maker $maker, Listing $listing): array
    {
        $quoteSource = $listing->source_variant_id && WebsiteProductVariant::query()->whereKey($listing->source_variant_id)
            ->whereHas('product', fn ($q) => $q->where('product_type', 'quote'))->exists();
        $inStock = $listing->stock_quantity > 0 && (! $listing->squarespaceVariant || SquarespaceStock::fresh($listing->squarespaceVariant, $listing));
        $available = ! $quoteSource && $inStock && app(MarketplaceRates::class)->accepted($listing)
            && app(MarketplaceCheckout::class)->blockers() === [];
        if ($available && config('marketplace.checkout_provider') === 'shopify') {
            $available = $listing->shopify_variant_gid && $listing->published_revision === $listing->revision
                && (int) $listing->connection_id === (int) app(MarketplaceAccess::class)->settings()->connection_id;
        }
        $path = '/products/'.rawurlencode($listing->slug);
        $preview = ! $available && ! $quoteSource && $maker->status === 'approved' && $inStock;
        $card = $this->card($maker, 'marketplace:'.$listing->id, $listing->title, $listing->variant_label ?? '', (bool) $available, 'https://'.config('marketplace.host').$path,
            price: $this->usd($listing->price_cents), image: $this->photo($listing->images ?? []), previewUrl: $preview ? $path : null);

        return [...$card, 'lane' => 'marketplace', 'listing_id' => $listing->id];
    }

    private function usd(?int $cents): ?string
    {
        return $cents !== null && $cents >= 0 ? '$'.number_format($cents / 100, 2) : null;
    }

    private function photo(array $images, string $origin = ''): ?string
    {
        foreach ($images as $url) {
            if (! is_string($url) || preg_match('/[\x00-\x20\\\\]/', $url)) {
                continue;
            }
            if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
                return $origin.$url;
            }
            $parts = parse_url($url);
            if (filter_var($url, FILTER_VALIDATE_URL) && ($parts['scheme'] ?? null) === 'https'
                && ! isset($parts['user']) && ! isset($parts['port']) && ! empty($parts['path'])) {
                return $url;
            }
        }

        return null;
    }

    private function card(Maker $maker, string $key, string $label, string $variant, bool $available, ?string $href, string $lane = 'maker_store',
        ?string $price = null, ?string $image = null, ?string $previewUrl = null): array
    {
        $available = $available && $maker->status === 'approved';

        return ['key' => $key, 'label' => $label, 'variant' => $variant, 'seller' => $maker->name,
            'available' => $available, 'href' => $available ? $href : null, 'lane' => $lane,
            'price' => $price, 'image' => $image, 'preview_url' => $previewUrl];
    }
}
