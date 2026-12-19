<?php

namespace App\Services\ManagedWebsite;

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantCommercialOverride;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCart;
use App\Models\WebsiteFulfillmentLocation;
use App\Models\WebsiteInventoryReservation;
use App\Models\WebsiteOrder;
use App\Models\WebsitePayment;
use App\Models\WebsiteProductVariant;
use App\Models\WebsiteShippingPackage;
use App\Services\Billing\SelfServiceOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** Reads local evidence only. A paid plan, a published site and permission to take orders are independent. */
final class StoreReadiness
{
    public function isStore(Tenant $tenant): bool
    {
        return (SelfServiceOffer::forTenant($tenant)['key'] ?? null) === 'store';
    }

    public function settings(TenantSite $site): array
    {
        $profile = TenantAccessProfile::query()->where('tenant_id', $site->tenant_id)->first();
        $settings = (array) data_get($profile?->metadata, 'store_launch', []);

        return ($settings['site_id'] ?? null) === $site->id ? $settings : [];
    }

    private function operationsEnabled(Tenant $tenant): bool
    {
        return (bool) config('managed_website.commerce_operations_enabled')
            && in_array((int) $tenant->id, (array) config('managed_website.commerce_operations_tenant_ids', []), true);
    }

    /** Carrier verification is independent of permission to accept a payment. */
    public function canVerifyRates(TenantSite $site, User $actor): bool
    {
        $tenant = $site->tenant;
        $policy = app(ManagedWebsiteSelfServicePolicy::class);

        return $this->operationsEnabled($tenant)
            && in_array('ship', $this->methods($site), true)
            && (! $this->isStore($tenant) || blank($this->settings($site)['opened_at'] ?? null))
            && app(WebsiteEasyPostService::class)->canConfigure($tenant, $actor)
            && app(WebsiteShippingAccessService::class)->canManage($tenant, $actor)
            && (! $policy->registered($tenant) || $policy->eligible($tenant))
            && app(WebsiteCommerceShippingService::class)->enabledFor($tenant);
    }

    /** Do not change fulfillment methods for existing sites or connected stores. */
    public function methods(TenantSite $site): array
    {
        if (! $this->isStore($site->tenant)) {
            return ['pickup', 'ship', 'local_delivery'];
        }

        return match ($this->settings($site)['method'] ?? 'pickup') {
            'ship' => ['ship'],
            'both' => ['pickup', 'ship'],
            default => ['pickup'],
        };
    }

    public function variants(TenantSite $site, bool $private = false): Builder
    {
        return WebsiteProductVariant::query()->forTenantId($site->tenant_id)
            ->where('is_available', true)->where('price_cents', '>', 0)
            ->whereHas('product', fn (Builder $products) => $products->forTenantId($site->tenant_id)
                ->where('tenant_site_id', $site->id)->where('product_type', 'physical')
                ->whereIn('status', $private ? ['draft', 'active'] : ['active']))
            ->with('product')->orderBy('id');
    }

    /** Refresh the private rehearsal from this site's catalog. Never trust a browser-supplied price. */
    public function practiceItem(TenantSite $site, array $order, bool $lock = false): ?array
    {
        $quantity = (int) ($order['quantity'] ?? 0);
        if ($quantity < 1 || $quantity > 20 || empty($order['variant_id'])) {
            return null;
        }
        $variant = $this->variants($site, true)->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->find($order['variant_id']);
        if (! $variant) {
            return null;
        }
        $available = $variant->availableStock($variant->product->track_inventory, $lock);

        return [
            'variant_id' => $variant->id, 'quantity' => $quantity,
            'item' => $variant->product->title.' · '.$variant->title,
            'active' => $variant->product->status === 'active',
            'unit_cents' => $variant->price_cents, 'subtotal_cents' => $quantity * $variant->price_cents,
            'available' => $available, 'remaining' => $available === null ? null : $available - $quantity,
        ];
    }

    public function practiceMatches(?array $item, array $test): bool
    {
        return $item && ($item['remaining'] === null || $item['remaining'] >= 0)
            && $item['subtotal_cents'] === ($test['subtotal_cents'] ?? null)
            && (! array_key_exists('available', $test) || ($test['available'] === null) === ($item['available'] === null));
    }

    public function stockedVariants(TenantSite $site, bool $private = false): Builder
    {
        $holds = WebsiteInventoryReservation::query()->forTenantId($site->tenant_id)
            ->whereColumn('website_product_variant_id', 'website_product_variants.id')
            ->where('status', 'active')->selectRaw('COALESCE(SUM(quantity), 0)');

        return $this->variants($site, $private)->where(fn (Builder $query) => $query
            ->whereHas('product', fn (Builder $products) => $products->where('track_inventory', false))
            ->orWhere('inventory_quantity', '>', $holds));
    }

    /** Only the pending checkout that reserved a unit may count it as available. */
    private function canResume(TenantSite $site, WebsitePayment $attempt): bool
    {
        if ($attempt->tenant_id !== $site->tenant_id || ! $attempt->exists) {
            return false;
        }
        $cart = WebsiteCart::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
            ->where('status', 'active')->find(data_get($attempt->metadata, 'cart_id'));
        $payment = $cart ? app(WebsiteCheckoutService::class)->activePayment($cart) : null;
        if (! $payment || ! $payment->is($attempt) || $payment->website_order_id !== $attempt->website_order_id) {
            return false;
        }
        $order = WebsiteOrder::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
            ->where('source', 'native')->where('order_status', 'open')->where('payment_status', 'pending')
            ->whereNull('cancelled_at')->whereIn('fulfillment_method', $this->methods($site))->find($payment->website_order_id);
        if (! $order) {
            return false;
        }
        $tracked = $order->lines()->where('tenant_id', $site->tenant_id)->get()
            ->filter(fn ($line) => (bool) data_get($line->snapshot, 'track_inventory'))
            ->groupBy('website_product_variant_id');
        if ($tracked->isEmpty()) {
            return $this->stockedVariants($site)->exists();
        }
        $variants = $this->variants($site)->whereKey($tracked->keys()->all())->get()->keyBy('id');
        $holds = WebsiteInventoryReservation::query()->forTenantId($site->tenant_id)->where('status', 'active')
            ->whereIn('website_product_variant_id', $tracked->keys())
            ->get()->groupBy('website_product_variant_id');

        foreach ($tracked as $variantId => $lines) {
            $variant = $variants->get($variantId);
            $active = $holds->get($variantId, collect());
            $mine = $active->where('website_order_id', $order->id);
            if (! $variant?->product?->track_inventory || $mine->isEmpty()
                || $mine->sum('quantity') !== $lines->sum('quantity')
                || $variant->inventory_quantity < $active->sum('quantity')) {
                return false;
            }
        }

        return true;
    }

    public function forTenant(Tenant $tenant, ?WebsitePayment $attempt = null): array
    {
        $site = TenantSite::query()->forTenant($tenant)->with('publishedSiteVersion')->first();
        if (! $site) {
            return ['state' => 'Private draft', 'published' => false, 'payments' => false, 'delivery' => false,
                'ready' => false, 'accepting' => false, 'notifications' => false, 'inventory' => false];
        }
        $store = $this->isStore($tenant);
        $settings = $store ? $this->settings($site) : [];
        $method = $settings['method'] ?? 'pickup';
        $shipping = in_array($method, ['ship', 'both'], true);
        $published = $site->public_enabled && $site->status === 'published'
            && app(ManagedWebsiteService::class)->publicPage($tenant, '') !== null;
        $checklist = app(WebsiteCommerceService::class)->checkoutReadinessChecklist($tenant);
        $payments = $checklist['ready'] && (! $store || app(ManagedWebsiteSelfServicePolicy::class)->eligible($tenant));
        $notifications = app(WebsiteOrderNotificationService::class)->readiness($tenant)['ready'];
        $inventory = ($store || WebsiteCommerceRollout::restricted()) && $attempt ? $this->canResume($site, $attempt) : $this->stockedVariants($site)->exists();
        $location = WebsiteFulfillmentLocation::query()->forTenant($tenant)->where('tenant_site_id', $site->id)
            ->where('active', true)->orderByDesc('is_default')->orderBy('id')->first();
        $address = [];
        if ($location) {
            try {
                $address = app(WebsiteShippingPlanService::class)->rateAddress((array) $location->address, 'origin');
            } catch (ValidationException|\Illuminate\Contracts\Encryption\DecryptException) {
                $address = [];
            }
        }
        $origin = $address !== [];
        $delivery = $origin;
        $weights = $packages = $services = false;
        if ($shipping) {
            $policy = (array) data_get($site->settings, 'shipping', []);
            $weights = ! app(WebsiteShippingReadinessService::class)->missingWeights($site)
                ->whereHas('product', fn (Builder $query) => $query->where('status', 'active'))->exists();
            $packages = WebsiteShippingPackage::query()->forTenant($tenant)->where('tenant_site_id', $site->id)
                ->where('active', true)->get()->contains(function ($package) use ($policy) {
                    $rule = (array) data_get($policy, 'packages.'.$package->id, []);
                    $inner = (array) ($rule['inner_dimensions'] ?? []);

                    return count($inner) === 3 && min($inner) > 0 && $package->weight_ounces > 0
                        && min($package->length_inches, $package->width_inches, $package->height_inches) > 0
                        && ($rule['max_items'] ?? 0) > 0 && ($rule['max_weight_ounces'] ?? 0) > $package->weight_ounces;
                });
            $carrier = app(WebsiteEasyPostService::class)->currentForRates($tenant->id);
            $services = ($policy['mode'] ?? '') === 'production'
                && data_get($carrier?->metadata, 'native_shipping.verified_mode') === 'production'
                && filled(data_get($carrier?->metadata, 'native_shipping.verified_at'))
                && app(WebsiteCommerceShippingService::class)->enabledFor($tenant)
                && filled(app(WebsiteShippingPolicyService::class)->forSite($site)['states'])
                && collect($policy['services'] ?? [])->contains(fn ($service) => isset(WebsiteShippingSetupService::SERVICE_LABELS[$service])
                    && (! str_starts_with($service, 'FedEx:')
                    || (preg_match('/^[0-9]{10}$/D', $address['phone'] ?? '') && mb_strlen($address['name'] ?? '') >= 3)));
            $delivery = $origin && $weights && $packages && $services;
        }
        $pilot = (bool) config('managed_website.store_sales_enabled', false)
            && $this->operationsEnabled($tenant)
            && app(WebsiteStripeService::class)->live()
            && data_get(TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->value('billing_mapping'),
                'self_service_purchase.livemode') === true;
        $ready = $published && $payments && $delivery && $notifications && $inventory
            && data_get($site->publishedSiteVersion?->settings, 'domain_choice') !== 'everbranch_subdomain';
        $test = $settings['test'] ?? [];
        $opened = filled($settings['opened_at'] ?? null);
        // Once open, a sale of the rehearsed item must never invalidate another customer's checkout.
        $practice = $test && ! $opened ? $this->practiceItem($site, $test) : null;
        $stale = $test && ! $opened && ! $this->practiceMatches($practice, $test);
        $rehearsed = ! $stale && ($test['stage'] ?? '') === 'fulfilled' && ($test['method'] ?? '') === $method;
        $accepting = $ready && ($store ? $pilot && $rehearsed && $opened : true);
        $state = match (true) {
            $accepting => 'Accepting orders',
            $ready => 'Checkout ready',
            $published => 'Website published',
            default => 'Private draft',
        };

        return compact('state', 'published', 'payments', 'delivery', 'ready', 'accepting', 'notifications', 'inventory',
            'shipping', 'method', 'origin', 'weights', 'packages', 'services', 'test', 'rehearsed', 'pilot', 'checklist',
            'opened', 'practice', 'stale');
    }
}
