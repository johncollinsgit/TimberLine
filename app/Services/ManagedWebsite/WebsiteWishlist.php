<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteProduct;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A native save belongs to the verified Website account, never to an inferred marketing profile. */
final class WebsiteWishlist
{
    public function __construct(
        private StoreReadiness $readiness,
        private ManagedWebsiteSelfServicePolicy $policy,
        private WebsiteShopperIdentity $identity,
        private TenantModuleAccessResolver $modules,
    ) {}

    public function enabled(TenantSite $site): bool
    {
        return $site->exists && $this->readiness->isStore($site->tenant)
            && ! app(ConnectedWebsiteService::class)->connected($site)
            && $this->policy->eligible($site->tenant)
            && ($this->modules->capability($site->tenant_id, 'wishlist.manage')['has_access'] ?? false);
    }

    public function available(Request $request, TenantSite $site): bool
    {
        return $this->enabled($site)
            && app(WebsiteStorefrontPresentation::class)->capabilities($site, $request)['can_account'];
    }

    public function productState(Request $request, TenantSite $site, WebsiteProduct $product): ?string
    {
        if ($product->tenant_site_id !== $site->id || $product->tenant_id !== $site->tenant_id
            || $product->status !== 'active' || $product->product_type !== 'physical' || ! $this->available($request, $site)) {
            return null;
        }
        $customer = $this->identity->shopper($request, $site);
        if (! $customer) {
            return 'sign_in';
        }

        return $this->items($site, $customer)->where('website_product_id', $product->id)->exists() ? 'saved' : 'unsaved';
    }

    public function forAccount(Request $request, TenantSite $site): ?Paginator
    {
        if (! $this->available($request, $site) || ! ($customer = $this->identity->shopper($request, $site))) {
            return null;
        }

        return $this->items($site, $customer)
            ->join('website_products as p', 'p.id', '=', 'website_wishlist_items.website_product_id')
            ->where('p.tenant_id', $site->tenant_id)->where('p.tenant_site_id', $site->id)
            ->where('p.status', 'active')->where('p.product_type', 'physical')
            ->orderByDesc('website_wishlist_items.created_at')->orderByDesc('p.id')
            ->simplePaginate(10, ['p.id', 'p.title', 'p.handle'], 'saved_page')->fragment('wishlist');
    }

    public function countForCatalog(TenantSite $site): Builder
    {
        return DB::table('website_wishlist_items as saves')
            ->join('website_customers as c', 'c.id', '=', 'saves.website_customer_id')
            ->where('c.tenant_id', $site->tenant_id)->where('c.status', 'active')
            ->where('saves.tenant_id', $site->tenant_id)->where('saves.tenant_site_id', $site->id)
            ->whereColumn('saves.website_product_id', 'website_products.id')
            ->selectRaw('count(*)');
    }

    public function change(Request $request, TenantSite $site, int $id, bool $save): WebsiteProduct
    {
        return DB::transaction(function () use ($request, $site, $id, $save) {
            abort_unless($this->available($request, $site), 404);
            $customer = $this->identity->shopper($request, $site, true);
            abort_unless($customer, 403);
            $product = WebsiteProduct::query()->forTenantId($site->tenant_id)
                ->where('tenant_site_id', $site->id)->where('product_type', 'physical')
                ->where('status', 'active')
                ->lockForUpdate()->findOrFail($id);
            $existing = $this->items($site, $customer)->where('website_product_id', $product->id);
            if (! $save) {
                $existing->delete();
            } elseif (! $existing->lockForUpdate()->exists()) {
                DB::table('website_wishlist_items')->insert([
                    'tenant_id' => $site->tenant_id, 'tenant_site_id' => $site->id, 'website_customer_id' => $customer->id,
                    'website_product_id' => $product->id, 'created_at' => now(),
                ]);
            }

            return $product;
        });
    }

    private function items(TenantSite $site, WebsiteCustomer $customer): Builder
    {
        return DB::table('website_wishlist_items')->where('website_wishlist_items.tenant_id', $site->tenant_id)
            ->where('website_wishlist_items.tenant_site_id', $site->id)->where('website_customer_id', $customer->id);
    }
}
