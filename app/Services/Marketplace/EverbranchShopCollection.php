<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\WebsiteCollection;
use App\Models\WebsiteProduct;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteMediaUrls;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class EverbranchShopCollection
{
    public function __construct(private ManagedWebsiteService $websites, private WebsiteMediaUrls $media, private ConnectedWebsiteService $connected) {}

    public function publicSite(Tenant $tenant): ?TenantSite
    {
        $site = $this->websites->publicPage($tenant, '')['site'] ?? null;
        if (! $site) {
            $site = TenantSite::query()->forTenant($tenant)->where('status', 'published')->where('public_enabled', true)->with('publishedSiteVersion')->first();
            if (! $site || ! $this->connected->publicCatalogAvailable($site)) {
                return null;
            }
        }

        return filter_var($this->host($site), FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && $this->websites->publicHostAllowed($site, $this->host($site)) ? $site : null;
    }

    private function host(TenantSite $site): string
    {
        return $site->subdomain.'.'.config('tenancy.domains.canonical.base_domain');
    }

    public function collections(TenantSite $site): Builder
    {
        return WebsiteCollection::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
            ->where('status', 'active')->orderBy('title')->orderBy('id');
    }

    public function selection(Maker $maker): ?array
    {
        $selection = $maker->private_details['everbranch_shop_collection'] ?? null;

        return $selection && $maker->tenant_id && (int) $maker->tenant_id === $selection['tenant_id'] ? $selection : null;
    }

    public function shared(Maker $maker): ?array
    {
        $selection = $this->selection($maker);
        if (! $selection || $maker->status !== 'approved') {
            return null;
        }
        $tenant = Tenant::find($maker->tenant_id);
        $site = $tenant ? $this->publicSite($tenant) : null;
        if (! $site || $site->id !== $selection['site_id']) {
            return null;
        }
        $collection = $this->collections($site)->find($selection['collection_id']);

        return $collection ? ['title' => $collection->title, 'products' => $this->products($site, $collection)] : null;
    }

    public function products(TenantSite $site, WebsiteCollection $collection): LengthAwarePaginator
    {
        $connected = $this->connected->connected($site);
        $quoteOnly = ! $connected && data_get($site->publishedSiteVersion?->settings ?? $site->settings, 'domain_choice') === 'everbranch_subdomain';
        $origin = 'https://'.$this->host($site);

        return $collection->products()->wherePivot('tenant_id', $site->tenant_id)
            ->where('website_products.tenant_id', $site->tenant_id)->where('tenant_site_id', $site->id)
            ->where('website_products.status', 'active')->when($quoteOnly, fn ($q) => $q->where('product_type', 'quote'))
            ->with(['variants' => fn ($q) => $q->where('tenant_id', $site->tenant_id)])
            ->orderBy('website_products.id')->paginate(12, ['website_products.*'], 'collection_page')->withQueryString()
            ->through(function (WebsiteProduct $product) use ($site, $origin, $connected) {
                $available = $product->variants->filter(fn ($variant) => $variant->is_available
                    && (! $product->track_inventory || (! $connected && $variant->inventory_quantity === null) || $variant->inventory_quantity > 0));
                $prices = ($available->isEmpty() ? $product->variants : $available)->pluck('price_cents')->filter(fn ($price) => $price !== null);
                $photo = collect($product->media ?? [])->map(fn ($url) => $this->media->forSite($site, $url))
                    ->first(fn ($url) => preg_match('#^/(?!/)|^https?://#i', $url) && ! str_contains($url, '\\'));

                return [
                    'title' => $product->title, 'description' => $product->description,
                    'url' => $origin.'/products/'.rawurlencode($product->handle),
                    'photo' => $photo && str_starts_with($photo, '/') ? $origin.$photo : $photo,
                    'alt' => data_get($product->service_details, 'image_alt') ?: $product->title,
                    'quote' => $connected || $product->product_type === 'quote', 'available' => $available->isNotEmpty(),
                    'price' => $prices->min(), 'from' => $prices->unique()->count() > 1,
                ];
            });
    }
}
