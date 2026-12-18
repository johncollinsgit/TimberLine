<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteOrder;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductReview;
use App\Models\WebsiteProductVariant;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** Native purchases only. Reviews carry no rewards, marketing attribution or notification effects. */
final class WebsiteProductReviews
{
    public function enabled(TenantSite $site): bool
    {
        return app(StoreReadiness::class)->isStore($site->tenant)
            && ! app(ConnectedWebsiteService::class)->connected($site)
            && app(ManagedWebsiteSelfServicePolicy::class)->eligible($site->tenant)
            && (app(TenantModuleAccessResolver::class)->capability($site->tenant_id, 'reviews.collect')['has_access'] ?? false)
            && Schema::hasTable('website_product_reviews');
    }

    public function forSite(TenantSite $site): Builder
    {
        return WebsiteProductReview::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id);
    }

    public function nativeHost(TenantSite $site, Request $request): bool
    {
        return ! $request->attributes->get('managed_website_relay')
            && $request->getHost() === $site->subdomain.'.'.config('tenancy.domains.canonical.base_domain')
            && data_get($site->publishedSiteVersion?->settings, 'domain_choice') !== 'everbranch_subdomain';
    }

    private function purchases(TenantSite $site, WebsiteProduct $product): Builder
    {
        $variants = WebsiteProductVariant::query()->forTenantId($site->tenant_id)
            ->where('website_product_id', $product->id)->select('id');

        return WebsiteOrder::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
            ->where('source', 'native')->where('payment_status', 'paid')->whereNotNull('paid_at')
            ->where('fulfillment_status', 'fulfilled')->whereNotNull('fulfilled_at')->whereNull('cancelled_at')
            ->where('refunded_cents', 0)->where('total_cents', '>', 0)
            ->whereHas('lines', fn ($lines) => $lines->forTenantId($site->tenant_id)->where('product_type', 'physical')
                ->where('quantity', '>', 0)->where('line_total_cents', '>', 0)->whereIn('website_product_variant_id', $variants))
            ->whereHas('payments', fn ($payments) => $payments->forTenantId($site->tenant_id)
                ->where('provider', 'stripe')->where('status', 'paid')->whereColumn('amount_cents', 'website_orders.total_cents')
                ->whereNotNull('provider_session_id')->whereNotNull('provider_payment_intent_id')
                ->where('metadata->livemode', true)->where('metadata->paid_confirmed', true)->where('metadata->inventory_committed', true));
    }

    public function purchase(TenantSite $site, WebsiteProduct $product, WebsiteCustomer $customer, ?int $orderId = null, bool $lock = false): ?WebsiteOrder
    {
        $order = $this->purchases($site, $product)->where('website_customer_id', $customer->id)
            ->when($orderId !== null, fn ($orders) => $orders->whereKey($orderId))
            ->when($lock, fn ($orders) => $orders->lockForUpdate())->latest('id')->first();
        $address = strtolower(trim((string) data_get($order?->customer_snapshot, 'email')));

        return $address !== '' && $address === strtolower(trim($customer->email)) ? $order : null;
    }

    public function presentation(Request $request, TenantSite $site, WebsiteProduct $product): ?array
    {
        if (! $request->routeIs('managed-website.store.products.show') || $product->status !== 'active'
            || $product->product_type !== 'physical' || $product->tenant_id !== $site->tenant_id
            || $product->tenant_site_id !== $site->id || ! $this->nativeHost($site, $request) || ! $this->enabled($site)) {
            return null;
        }
        $items = $this->forSite($site)->where('website_product_id', $product->id);
        $customer = app(WebsiteShopperIdentity::class)->shopper($request, $site);
        $mine = $customer ? (clone $items)->where('website_customer_id', $customer->id)->value('status') : null;
        $eligible = $customer && ! $mine && $this->purchase($site, $product, $customer);
        $purchases = $this->purchases($site, $product)->whereColumn('website_orders.website_customer_id', 'website_product_reviews.website_customer_id');
        $published = $items->where('status', 'published')->whereNotNull('moderated_by')->whereNotNull('moderated_at')
            ->whereIn('website_order_id', $purchases->select('id'))->latest('moderated_at')->limit(20)
            ->get(['rating', 'body', 'created_at']);

        return ['published' => $published, 'signed_in' => (bool) $customer, 'mine' => $mine, 'eligible' => $eligible];
    }
}
