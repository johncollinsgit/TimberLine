<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteInventoryMovement;
use App\Models\WebsiteInventoryReservation;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductVariant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WebsiteCatalogInventory
{
    public function __construct(private WebsiteCatalogService $catalog) {}

    private function authorize(TenantSite $site, User $actor): void
    {
        $this->catalog->assertEditor($site, $actor);
        abort_if(app(ManagedWebsiteSelfServicePolicy::class)->unpaidTrial($site->tenant), 423);
        abort_if(app(ConnectedWebsiteService::class)->connected($site), 403);
    }

    public function page(TenantSite $site, User $actor, array $filters): LengthAwarePaginator
    {
        $this->authorize($site, $actor);
        $held = WebsiteInventoryReservation::query()->forTenantId($site->tenant_id)
            ->where('status', 'active')->selectRaw('website_product_variant_id, SUM(quantity) as held')
            ->groupBy('website_product_variant_id');
        $query = WebsiteProductVariant::query()
            ->leftJoinSub($held, 'holds', 'holds.website_product_variant_id', '=', 'website_product_variants.id')
            ->select('website_product_variants.*')->selectRaw('COALESCE(holds.held, 0) AS reserved')
            ->where('website_product_variants.tenant_id', $site->tenant_id)
            ->whereHas('product', fn ($query) => $query->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->where('track_inventory', true)->where('status', '!=', 'archived'))
            ->with(['product', 'movements' => fn ($q) => $q->where('tenant_id', $site->tenant_id)->latest('id')->limit(5)]);
        if (filled($filters['q'] ?? '')) {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn ($q) => $q->where('sku', 'like', $like)->orWhere('title', 'like', $like)
                ->orWhereHas('product', fn ($product) => $product->where('title', 'like', $like)));
        }
        $free = 'COALESCE(inventory_quantity, 0) - COALESCE(holds.held, 0)';
        match ($filters['stock'] ?? 'all') {
            'out' => $query->whereRaw($free.' <= 0'),
            'low' => $query->whereRaw($free.' BETWEEN 1 AND 5'),
            'reserved' => $query->where('holds.held', '>', 0),
            default => null,
        };

        return $query->orderByRaw($free.' ASC')->orderBy('website_product_id')->orderBy('id')->paginate(25)->withQueryString();
    }

    public function adjust(TenantSite $site, User $actor, array $input): string
    {
        $this->authorize($site, $actor);

        return DB::transaction(function () use ($site, $actor, $input) {
            TenantSite::query()->forTenantId($site->tenant_id)->whereKey($site->id)->lockForUpdate()->firstOrFail();
            $product = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->where('track_inventory', true)->where('status', '!=', 'archived')->lockForUpdate()->findOrFail($input['product_id']);
            abort_if($product->status === 'active' && ! app(ManagedWebsiteService::class)->publishingEnabled(), 423);
            $variant = $product->variants()->where('tenant_id', $site->tenant_id)->lockForUpdate()->findOrFail($input['variant_id']);
            $revision = (int) data_get($product->service_details, 'catalog_revision', 0);
            $before = (int) $variant->inventory_quantity;
            if ($revision !== (int) $input['revision'] || $before !== (int) $input['on_hand']) {
                throw ValidationException::withMessages(['quantity' => 'Inventory changed. Check the latest count before applying this adjustment.']);
            }
            $amount = (int) $input['quantity'];
            $after = match ($input['reason']) {
                'stock_received' => $before + $amount,
                'damaged' => $before - $amount,
                'stock_count' => $amount,
            };
            if ($before === $after || $after < 0 || $after > 1000000) {
                throw ValidationException::withMessages(['quantity' => 'Enter an adjustment that changes stock to between 0 and 1,000,000 units.']);
            }
            self::checkStock($variant, $after, $before, 'quantity');
            $variant->update(['inventory_quantity' => $after]);
            $product->update(['service_details' => array_merge($product->service_details ?? [], ['catalog_revision' => $revision + 1])]);
            WebsiteInventoryMovement::query()->create([
                'tenant_id' => $site->tenant_id, 'website_product_variant_id' => $variant->id,
                'quantity_delta' => $after - $before, 'reason' => $input['reason'], 'actor_user_id' => $actor->id,
            ]);

            return $product->title.' · '.$variant->title.' changed from '.$before.' to '.$after.' on hand.';
        });
    }

    /** The site and variant are locked by the writer. Active holds include payments still settling. */
    public static function checkStock(WebsiteProductVariant $variant, ?int $after, ?int $original, string $field): void
    {
        if (! $variant->exists) {
            return;
        }
        if ($original !== null && $original !== (int) $variant->inventory_quantity) {
            throw ValidationException::withMessages([$field => 'Stock changed for '.$variant->title.'. Reopen the product or export a fresh CSV before saving.']);
        }
        if ($after !== null && $after >= (int) $variant->inventory_quantity) {
            return;
        }
        $held = WebsiteInventoryReservation::query()->forTenantId($variant->tenant_id)
            ->where('website_product_variant_id', $variant->id)->where('status', 'active')
            ->lockForUpdate()->get(['quantity'])->sum('quantity');
        if ($held > 0 && ($after === null || $after < $held)) {
            throw ValidationException::withMessages([$field => $held.' units of '.$variant->title.' are reserved. Keep tracking at least that many until checkout is resolved.']);
        }
    }
}
