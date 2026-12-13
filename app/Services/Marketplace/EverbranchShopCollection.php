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
        $collection = $selection['collection_id'] ? $this->collections($site)->find($selection['collection_id']) : null;
        if (! $collection && ($selection['collection_id'] || ! isset($selection['scope']))) {
            return null;
        }

        return ['title' => $collection?->title ?? 'From the studio', 'products' => $this->products($site, $collection, $selection['scope'] ?? null)];
    }

    private function catalog(TenantSite $site, ?WebsiteCollection $collection, ?array $scope = null): Builder
    {
        $connected = $this->connected->connected($site);
        $quoteOnly = ! $connected && data_get($site->publishedSiteVersion?->settings ?? $site->settings, 'domain_choice') === 'everbranch_subdomain';
        $variants = function ($query) use ($scope, $site) {
            $query->where('tenant_id', $site->tenant_id);
            if ($scope !== null) {
                $scope['future'] ? $query->whereNotIn('id', $scope['exclude']) : $query->whereIn('id', $scope['include']);
            }
        };

        return WebsiteProduct::query()->when($collection, fn ($q) => $q->whereHas('collections', fn ($inner) => $inner
            ->where('website_collections.id', $collection->id)->where('website_collection_products.tenant_id', $site->tenant_id)))
            ->where('website_products.tenant_id', $site->tenant_id)->where('tenant_site_id', $site->id)
            ->where('website_products.status', 'active')->when($quoteOnly, fn ($q) => $q->where('product_type', 'quote'))
            ->when($scope !== null, fn ($q) => $q->whereHas('variants', $variants))
            ->with(['variants' => $variants])->orderBy('website_products.id');
    }

    private function photo(TenantSite $site, WebsiteProduct $product): ?string
    {
        $photo = collect($product->media ?? [])->map(fn ($url) => $this->media->forSite($site, $url))
            ->first(fn ($url) => preg_match('#^/(?!/)|^https?://#i', $url) && ! str_contains($url, '\\'));

        return $photo && str_starts_with($photo, '/') ? 'https://'.$this->host($site).$photo : $photo;
    }

    public function preview(TenantSite $site, ?WebsiteCollection $collection): array
    {
        $items = [];
        $products = $this->catalog($site, $collection)->whereHas('variants', fn ($query) => $query->where('tenant_id', $site->tenant_id))
            ->with(['collections' => fn ($query) => $query->where('website_collections.tenant_id', $site->tenant_id)
                ->where('tenant_site_id', $site->id)->wherePivot('tenant_id', $site->tenant_id)->where('status', 'active')])
            ->limit(ShopImportFile::LIMIT + 1)->get();
        foreach ($products as $product) {
            $photo = $this->photo($site, $product);
            foreach ($product->variants as $variant) {
                $items[] = ['key' => (string) $variant->id, 'product' => (string) $product->id, 'title' => $product->title,
                    'weight_oz' => $variant->shipping_weight_ounces ?: null,
                    'option' => $variant->title, 'price' => $product->product_type === 'quote' ? null : $variant->price_cents,
                    'photo' => $photo, 'category' => $collection?->title ?? $product->collections->first()?->title ?? 'Studio',
                    'collections' => $product->collections->pluck('title')->all()];
                if (count($items) > ShopImportFile::LIMIT) {
                    app(ShopImportFile::class)->tooMany();
                }
            }
        }

        return ['type' => 'everbranch', 'label' => $collection?->title ?? 'Everbranch shop', 'site_id' => $site->id,
            'tenant_id' => (int) $site->tenant_id, 'collection_id' => $collection?->id ?? 0, 'items' => $items];
    }

    public function products(TenantSite $site, ?WebsiteCollection $collection, ?array $scope = null): LengthAwarePaginator
    {
        $connected = $this->connected->connected($site);
        $origin = 'https://'.$this->host($site);

        return $this->catalog($site, $collection, $scope)->paginate(12, ['website_products.*'], 'collection_page')->withQueryString()
            ->through(function (WebsiteProduct $product) use ($site, $origin, $connected) {
                $available = $product->variants->filter(fn ($variant) => $variant->is_available
                    && (! $product->track_inventory || (! $connected && $variant->inventory_quantity === null) || $variant->inventory_quantity > 0));
                $prices = ($available->isEmpty() ? $product->variants : $available)->pluck('price_cents')->filter(fn ($price) => $price !== null);

                return [
                    'title' => $product->title, 'description' => $product->description,
                    'url' => $origin.'/products/'.rawurlencode($product->handle),
                    'photo' => $this->photo($site, $product),
                    'alt' => data_get($product->service_details, 'image_alt') ?: $product->title,
                    'quote' => $connected || $product->product_type === 'quote', 'available' => $available->isNotEmpty(),
                    'price' => $prices->min(), 'from' => $prices->unique()->count() > 1,
                ];
            });
    }
}
