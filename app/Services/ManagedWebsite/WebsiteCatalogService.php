<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCollection;
use App\Models\WebsiteInventoryMovement;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class WebsiteCatalogService
{
    public function assertEditor(TenantSite $site, User $actor): void
    {
        abort_unless(app(ManagedWebsiteService::class)->editorEnabledFor($site->tenant), 423);
        $membership = $actor->tenants()->whereKey($site->tenant_id)->first();
        abort_unless($actor->is_active && $membership && (bool) ($membership->pivot->membership_active ?? true)
            && in_array($membership->pivot->role, ['admin', 'owner', 'tenant_owner', 'manager', 'marketing_manager'], true), 403);
    }

    /** Start from the saved values for bulk edits and deliberate draft copies. */
    public function editorValues(WebsiteProduct $product): array
    {
        return $product->only(['title', 'handle', 'description', 'product_type', 'status', 'track_inventory']) + [
            'media' => $product->media ?? [],
            'collection_ids' => $product->collections->pluck('id')->all(),
            'seo_title' => data_get($product->seo, 'title', ''), 'seo_description' => data_get($product->seo, 'description', ''),
            'variants' => $product->variants->map(fn ($variant) => $variant->only(['id', 'title', 'sku', 'inventory_quantity', 'is_available',
                'shipping_weight_ounces', 'shipping_length_inches', 'shipping_width_inches', 'shipping_height_inches']) + [
                    'price' => number_format($variant->price_cents / 100, 2, '.', ''),
                    'compare_at_price' => $variant->compare_at_price_cents === null ? null : number_format($variant->compare_at_price_cents / 100, 2, '.', ''),
                    'wholesale_price' => $variant->wholesale_price_cents === null ? null : number_format($variant->wholesale_price_cents / 100, 2, '.', ''),
                    'shipping_mode' => data_get($variant->options, 'shipping_mode', 'parcel'),
                    'shipping_separately' => (bool) data_get($variant->options, 'shipping_separately', false),
                ])->all(),
        ] + array_intersect_key($product->service_details ?? [], array_flip(['image_alt', 'details', 'vendor', 'category', 'tags']));
    }

    public function saveProduct(TenantSite $site, ?WebsiteProduct $product, array $data, User $actor): WebsiteProduct
    {
        $this->assertEditor($site, $actor);
        foreach ((array) ($data['variants'] ?? []) as $index => $variant) {
            if (is_array($variant)) {
                $data['variants'][$index] = app(WebsiteShippingReadinessService::class)->normalizeWeight($variant, 'variants.'.$index.'.shipping_weight');
            }
        }

        return DB::transaction(function () use ($site, $product, $data, $actor) {
            TenantSite::query()->whereKey($site->id)->lockForUpdate()->firstOrFail();
            if ($product) {
                $product = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->lockForUpdate()->findOrFail($product->id);
                if (isset($data['revision'])) {
                    abort_unless((int) data_get($product->service_details, 'catalog_revision', 0) === (int) $data['revision'], 409, 'This product changed. Reload it before saving.');
                }
            }
            $before = $product?->load('variants', 'collections')->toArray();
            $product ??= new WebsiteProduct(['tenant_id' => $site->tenant_id, 'tenant_site_id' => $site->id]);
            $rules = [
                'title' => ['required', 'string', 'max:190'],
                'handle' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('website_products', 'handle')->where('tenant_site_id', $site->id)->ignore($product->id)],
                'description' => ['nullable', 'string', 'max:8000'], 'status' => ['required', Rule::in(['active', 'draft', 'archived'])],
                'product_type' => ['required', Rule::in(['physical', 'service', 'quote'])], 'track_inventory' => ['required', 'boolean'],
                'media' => ['present', 'array', 'max:12'], 'media.*' => ['required', 'string', 'max:2048'],
                'collection_ids' => ['present', 'array', 'max:100'], 'collection_ids.*' => ['integer', 'distinct', Rule::exists('website_collections', 'id')->where('tenant_id', $site->tenant_id)->where('tenant_site_id', $site->id)],
                'variants' => ['required', 'array', 'min:1', 'max:100'],
                'variants.*.id' => ['nullable', 'integer', 'distinct', Rule::exists('website_product_variants', 'id')->where('tenant_id', $site->tenant_id)->where('website_product_id', $product->id ?? 0)],
                'variants.*.title' => ['required', 'string', 'max:190'], 'variants.*.sku' => ['nullable', 'string', 'max:120', 'distinct'],
                'variants.*.price' => ['required', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'],
                'variants.*.compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'],
                'variants.*.wholesale_price' => ['nullable', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'],
                'variants.*.original_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
                'variants.*.inventory_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
                'variants.*.is_available' => ['required', 'boolean'],
                'variants.*.shipping_weight_ounces' => ['nullable', 'integer', 'min:1', 'max:1000000'],
                'variants.*.shipping_length_inches' => ['nullable', 'integer', 'between:1,1000'],
                'variants.*.shipping_width_inches' => ['nullable', 'integer', 'between:1,1000'],
                'variants.*.shipping_height_inches' => ['nullable', 'integer', 'between:1,1000'],
                'variants.*.shipping_separately' => ['sometimes', 'boolean'],
                'variants.*.shipping_mode' => ['sometimes', Rule::in(['parcel', 'ltl'])],
                'image_alt' => ['nullable', 'string', 'max:500'], 'details' => ['nullable', 'string', 'max:8000'],
                'vendor' => ['nullable', 'string', 'max:190'], 'category' => ['nullable', 'string', 'max:190'], 'tags' => ['nullable', 'string', 'max:1000'],
                'seo_title' => ['nullable', 'string', 'max:190'], 'seo_description' => ['nullable', 'string', 'max:320'],
            ];
            $data = Validator::make($data, $rules, WebsiteCatalogRules::ADDRESS_MESSAGES)->validate();
            foreach ($data['media'] as $index => $image) {
                $data['media'][$index] = app(WebsiteMediaUrls::class)->validatedImage($site, $image, 'media.'.$index);
            }
            $catalogRules = app(WebsiteCatalogRules::class);
            $catalogRules->checkTrial($site, $actor, $product, $data['status'], $data['media']);
            if ($product->status === 'active' || $data['status'] === 'active') {
                abort_unless(app(ManagedWebsiteService::class)->publishingEnabled(), 423, 'Publishing is paused. Active products cannot change right now.');
            }
            $existingIds = $product->exists ? $product->variants()->pluck('id')->all() : [];
            abort_if(array_diff($existingIds, array_filter(array_column($data['variants'], 'id'))), 422, 'Keep existing variants in the editor; turn availability off to retire a variant.');
            $details = array_merge($product->service_details ?? [], array_intersect_key($data, array_flip(['image_alt', 'details', 'vendor', 'category', 'tags'])));
            if (isset($details['image_alt'])) {
                $details['image_alt'] = strip_tags($details['image_alt']);
            }
            $details['handle_history'] = $catalogRules->aliases($site, $product, $data['handle']);
            $details['catalog_revision'] = (int) ($details['catalog_revision'] ?? 0) + 1;
            $product->fill(array_intersect_key($data, array_flip(['title', 'handle', 'description', 'status', 'product_type', 'track_inventory', 'media'])));
            $product->service_details = $details;
            $product->seo = ['title' => $data['seo_title'] ?? '', 'description' => $data['seo_description'] ?? ''];
            $product->save();
            // Permit SKU swaps while retaining stable variant IDs and order history.
            $product->variants()->update(['sku' => null]);
            foreach ($data['variants'] as $row) {
                $variant = ! empty($row['id']) ? $product->variants()->where('tenant_id', $site->tenant_id)->lockForUpdate()->findOrFail($row['id']) : $product->variants()->make(['tenant_id' => $site->tenant_id]);
                $oldQuantity = (int) $variant->inventory_quantity;
                if ($product->track_inventory || $variant->inventory_quantity !== null) {
                    WebsiteCatalogInventory::checkStock($variant, $product->track_inventory ? (int) ($row['inventory_quantity'] ?? 0) : null,
                        isset($row['original_quantity']) ? (int) $row['original_quantity'] : null, 'variants');
                }
                $variant->fill(['title' => $row['title'], 'sku' => filled($row['sku'] ?? null) ? $row['sku'] : null,
                    'price_cents' => $this->cents($row['price']), 'compare_at_price_cents' => $this->optionalCents($row['compare_at_price'] ?? null),
                    'wholesale_price_cents' => $this->optionalCents($row['wholesale_price'] ?? null),
                    'inventory_quantity' => $product->track_inventory ? (int) ($row['inventory_quantity'] ?? 0) : null,
                    'is_available' => $product->status !== 'archived' && (bool) $row['is_available'],
                ]);
                if (array_key_exists('shipping_weight_ounces', $row)) {
                    $variant->shipping_weight_ounces = $row['shipping_weight_ounces'];
                }
                foreach (['shipping_length_inches', 'shipping_width_inches', 'shipping_height_inches'] as $field) {
                    if (array_key_exists($field, $row)) {
                        $variant->{$field} = $row[$field];
                    }
                }
                if (array_key_exists('shipping_separately', $row)) {
                    $variant->options = array_merge($variant->options ?? [], ['shipping_separately' => (bool) $row['shipping_separately']]);
                }
                if (array_key_exists('shipping_mode', $row)) {
                    $variant->options = array_merge($variant->options ?? [], ['shipping_mode' => $row['shipping_mode']]);
                }
                $variant->save();
                if ($product->track_inventory && $oldQuantity !== $variant->inventory_quantity) {
                    WebsiteInventoryMovement::query()->create(['tenant_id' => $site->tenant_id, 'website_product_variant_id' => $variant->id, 'quantity_delta' => $variant->inventory_quantity - $oldQuantity, 'reason' => 'catalog_adjustment', 'actor_user_id' => $actor->id]);
                }
            }
            $data['collection_ids'] = $catalogRules->membership($site, $product, $data['collection_ids']);
            $previousIds = $product->collections()->pluck('website_collections.id')->all();
            foreach (array_merge(array_diff($previousIds, $data['collection_ids']), array_diff($data['collection_ids'], $previousIds)) as $id) {
                $collection = WebsiteCollection::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->lockForUpdate()->findOrFail($id);
                if ($collection->status === 'active') {
                    abort_unless(app(ManagedWebsiteService::class)->publishingEnabled()
                        && ! app(ManagedWebsiteSelfServicePolicy::class)->unpaidTrial($site->tenant), 423);
                }
                $collection->update(['seo' => array_merge($collection->seo ?? [], ['catalog_revision' => (int) data_get($collection->seo, 'catalog_revision', 0) + 1])]);
            }
            $product->collections()->sync(collect($data['collection_ids'])->mapWithKeys(fn ($id) => [$id => ['tenant_id' => $site->tenant_id]])->all());
            app(ManagedWebsiteService::class)->recordEvent($site, null, $actor, 'catalog.product_saved', ['product_id' => $product->id, 'before' => $before, 'after' => $product->fresh(['variants', 'collections'])->toArray()]);

            return $product->fresh(['variants', 'collections']);
        });
    }

    public function cents(string|int|float $value): int
    {
        [$whole,$fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    /** @param array<string,mixed> $data */
    public function saveShippingWeights(TenantSite $site, array $data, User $actor): int
    {
        $this->assertEditor($site, $actor);
        $data = Validator::make($data, [
            'variants' => ['required', 'array', 'min:1', 'max:100'],
            'variants.*.id' => ['required', 'integer', 'distinct'],
            'variants.*.revision' => ['required', 'integer', 'min:0'],
            'variants.*.shipping_weight' => ['nullable', 'numeric', 'gt:0'],
            'variants.*.shipping_weight_unit' => ['required', Rule::in(['oz', 'lb', 'g'])],
        ])->validate();

        return DB::transaction(function () use ($site, $data, $actor): int {
            TenantSite::query()->whereKey($site->id)->lockForUpdate()->firstOrFail();
            $variants = WebsiteProductVariant::query()->forTenantId($site->tenant_id)
                ->whereIn('id', array_column($data['variants'], 'id'))->where('is_available', true)
                ->whereHas('product', fn ($query) => $query->forTenantId($site->tenant_id)
                    ->where('tenant_site_id', $site->id)->where('product_type', 'physical')->where('status', '!=', 'archived'))
                ->with('product')->lockForUpdate()->get()->keyBy('id');
            abort_unless($variants->count() === count($data['variants']), 404);
            $changes = [];
            foreach ($data['variants'] as $index => $row) {
                $variant = $variants[$row['id']];
                abort_unless((int) data_get($variant->product->service_details, 'catalog_revision', 0) === (int) $row['revision'], 409, 'A product changed. Reload the weights before saving.');
                // Blank bulk fields leave existing measurements unchanged.
                if (! filled($row['shipping_weight'] ?? null)) {
                    continue;
                }
                abort_unless($variant->product->status !== 'active' || app(ManagedWebsiteService::class)->publishingEnabled(), 423, 'Publishing is paused. Active products cannot change right now.');
                $normalized = app(WebsiteShippingReadinessService::class)->normalizeWeight($row, 'variants.'.$index.'.shipping_weight');
                if ($variant->shipping_weight_ounces === $normalized['shipping_weight_ounces']) {
                    continue;
                }
                $changes[$variant->website_product_id][] = ['variant_id' => $variant->id, 'before_ounces' => $variant->shipping_weight_ounces, 'after_ounces' => $normalized['shipping_weight_ounces']];
                $variant->update(['shipping_weight_ounces' => $normalized['shipping_weight_ounces']]);
            }
            foreach ($changes as $productId => $rows) {
                $product = WebsiteProduct::query()->forTenantId($site->tenant_id)->whereKey($productId)->lockForUpdate()->firstOrFail();
                $details = $product->service_details ?? [];
                $details['catalog_revision'] = (int) ($details['catalog_revision'] ?? 0) + 1;
                $product->update(['service_details' => $details]);
                app(ManagedWebsiteService::class)->recordEvent($site, null, $actor, 'catalog.shipping_weights_saved', ['product_id' => $productId, 'changes' => $rows]);
            }

            return array_sum(array_map('count', $changes));
        });
    }

    private function optionalCents(mixed $value): ?int
    {
        return filled($value) ? $this->cents($value) : null;
    }

    public function publicCatalog(TenantSite $site): array
    {
        return WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->where('status', 'active')
            ->with(['variants' => fn ($q) => $q->where('tenant_id', $site->tenant_id)->orderBy('id'), 'collections' => fn ($q) => $q->where('website_collections.tenant_id', $site->tenant_id)->where('status', 'active')])->orderBy('id')->get()->map(function ($product) use ($site) {
                $variant = $product->variants->firstWhere('is_available', true) ?? $product->variants->first();
                $images = collect($product->media ?? [])->map(fn ($url) => app(WebsiteMediaUrls::class)->forSite($site, $url))->filter()->values()->all();

                return ['id' => $product->id, 'slug' => $product->handle, 'name' => $product->title, 'shortName' => $product->title,
                    'summary' => $product->description ?? '', 'image' => $images[0] ?? '', 'images' => $images,
                    'alt' => data_get($product->service_details, 'image_alt') ?: $product->title, 'quoteOnly' => true,
                    'details' => preg_split('/\R/', (string) data_get($product->service_details, 'details', ''), -1, PREG_SPLIT_NO_EMPTY),
                    'collection' => $product->collections->first()?->title ?? '', 'collections' => $product->collections->pluck('handle')->all(),
                    'seo' => $product->seo ?? [],
                    'variants' => $product->variants->where('is_available', true)->map(fn ($v) => ['id' => $v->id, 'title' => $v->title, 'available' => ! $product->track_inventory || $v->inventory_quantity > 0])->values()->all(),
                ];
            })->all();
    }

    public function publicCollections(TenantSite $site): array
    {
        return WebsiteCollection::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->where('status', 'active')->orderBy('title')->get(['title', 'handle', 'description', 'image_url', 'seo'])->map(function (WebsiteCollection $collection) use ($site): array {
            return ['title' => $collection->title, 'handle' => $collection->handle, 'description' => $collection->description,
                'image_url' => app(WebsiteMediaUrls::class)->forSite($site, $collection->image_url), 'image_alt' => data_get($collection->seo, 'image_alt') ?: $collection->title];
        })->all();
    }
}
