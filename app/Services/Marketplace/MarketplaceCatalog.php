<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryAllocation;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\PickupLocation;
use App\Models\User;
use App\Models\WebsiteInventoryMovement;
use App\Models\WebsiteInventoryReservation;
use App\Models\WebsiteProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class MarketplaceCatalog
{
    public function apply(Identity $identity, array $data): Maker
    {
        return DB::transaction(function () use ($identity, $data): Maker {
            $maker = Maker::query()->create([...$data, 'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(6)), 'status' => 'pending']);
            Membership::query()->create(['maker_id' => $maker->id, 'identity_id' => $identity->id, 'role' => 'owner', 'active' => true]);
            Audit::query()->create(['identity_id' => $identity->id, 'action' => 'maker.applied', 'subject_id' => $maker->id]);

            return $maker;
        });
    }

    public const PRODUCT_SUBMISSION = 'mm_product_submission';

    public function submitOnce(Maker $maker, array $data, string $submission): Listing
    {
        $pickupIds = array_values(array_unique(array_map('intval', $data['pickup_location_ids'] ?? [])));
        sort($pickupIds);
        $content = [
            'title' => $data['title'], 'variant_label' => $data['variant_label'] ?? null,
            'category' => $data['category'], 'description' => $data['description'], 'price_cents' => $data['price_cents'],
            'shipping' => $data['shipping'], 'pickup_location_ids' => $pickupIds, 'lead_time' => $data['lead_time'] ?? null,
            'images' => $data['images'],
        ];
        if (! empty($data['additional_variants'])) {
            $content['additional_variants'] = $data['additional_variants'];
        }
        $content['photos'] = array_map(static function ($photo) {
            $digest = hash_file('sha256', $photo->getRealPath());
            if ($digest === false) {
                throw ValidationException::withMessages(['photos' => 'Choose your photos again.']);
            }

            return $digest;
        }, $data['photos']);
        $fingerprint = hash('sha256', json_encode($content, JSON_THROW_ON_ERROR));
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:product:'.$maker->id.':'.strtolower($submission))->toString();

        return DB::transaction(function () use ($maker, $data, $fingerprint, $key): Listing {
            Maker::whereKey($maker->id)->lockForUpdate()->firstOrFail();
            $saved = Operation::where('uuid', $key)->where('kind', self::PRODUCT_SUBMISSION)->where('subject_id', $maker->id)->first();
            if ($saved) {
                if ($saved->payload['fingerprint'] !== $fingerprint) {
                    throw ValidationException::withMessages(['submission_id' => 'This form already saved a product. Open it from Products to make changes.']);
                }

                return $maker->listings()->findOrFail($saved->result['listing_id']);
            }

            $created = $this->save($maker, $data);
            try {
                Operation::create(['uuid' => $key, 'kind' => self::PRODUCT_SUBMISSION, 'status' => 'complete', 'subject_id' => $maker->id,
                    'payload' => ['fingerprint' => $fingerprint], 'result' => ['listing_id' => $created->id]]);
            } catch (\Throwable $error) {
                // The transaction cannot commit. Remove only the files written by this attempt.
                $uploads = array_diff($created->images, $data['images']);
                Storage::disk('public')->delete(array_values(array_map(fn ($url) => Str::after($url, '/storage/'), $uploads)));
                throw $error;
            }

            return $created;
        });
    }

    public function save(Maker $maker, array $data, ?Listing $listing = null, bool $draft = false): Listing
    {
        if (empty($data['additional_variants']) && ! $listing?->variant_family_id) {
            return $this->saveOne($maker, $data, $listing, $draft);
        }

        $copies = $createdFiles = [];
        try {
            return DB::transaction(function () use ($maker, $data, $listing, $draft, &$copies, &$createdFiles) {
                Maker::whereKey($maker->id)->lockForUpdate()->firstOrFail();
                if ($listing) {
                    $listing = $maker->listings()->lockForUpdate()->findOrFail($listing->id);
                }
                $options = $data['additional_variants'] ?? [];
                if ($options && $listing && ($listing->source_variant_id || $listing->connection_id || $listing->shopify_variant_gid
                    || $listing->shopify_product_gid || $listing->squarespaceVariant()->exists() || ShopifyLocationStock::boundIds(collect([$listing])))) {
                    throw ValidationException::withMessages(['additional_variants' => 'Manage variants in your connected catalog.']);
                }
                // Delivery-only edits omit the name. An explicit blank still needs validation.
                $label = array_key_exists('variant_label', $data) ? $data['variant_label'] : $listing?->variant_label;
                $labels = collect($options)->pluck('label')->prepend($label ?? '');
                if ($listing?->variant_family_id) {
                    $labels = $labels->concat($maker->listings()->where('variant_family_id', $listing->variant_family_id)
                        ->whereKeyNot($listing->id)->pluck('variant_label'));
                }
                $labels = $labels->map(fn ($label) => Str::lower(Str::squish($label)));
                if ($labels->containsStrict('') || $labels->duplicatesStrict()->isNotEmpty()) {
                    throw ValidationException::withMessages(['variant_label' => 'Give each variant a different name, including the first one.']);
                }
                if ($options && ! $draft && empty($data['shipping']) && empty($data['pickup_location_ids'])) {
                    throw ValidationException::withMessages(['shipping' => 'Choose pickup or shipping before adding variants.']);
                }
                if ($listing && $options) {
                    foreach ($data['pickup_location_ids'] ?? [] as $pickupId) {
                        if (! app(MarketplaceMarkets::class)->pickupAvailable($maker, (int) $pickupId, 0)) {
                            throw ValidationException::withMessages(['pickup_location_ids' => 'Choose a pickup location that accepts new variants.']);
                        }
                    }
                }
                $first = $this->saveOne($maker, $data, $listing, $draft, $createdFiles);
                if (! $options) {
                    return $first;
                }
                $first->variant_family_id ??= $first->id;
                $first->save();
                foreach ($options as $option) {
                    // Stock, provider IDs, approvals and fulfillment overrides belong to one SKU only.
                    $images = $first->images;
                    foreach ($images as &$image) {
                        if ($draft && str_starts_with($image, $first->draftPhotoDirectory().'/')) {
                            $copy = $first->draftPhotoDirectory().'/'.Str::uuid().'.'.pathinfo($image, PATHINFO_EXTENSION);
                            if (! Storage::disk('local')->copy($image, $copy)) {
                                throw ValidationException::withMessages(['photos' => 'Could not copy the photos for this variant.']);
                            }
                            $copies[] = $image = $copy;
                        }
                    }
                    unset($image);
                    $sibling = $this->saveOne($maker, [
                        ...$data, 'variant_label' => $option['label'], 'price_cents' => $option['price_cents'],
                        'photos' => [], 'images' => $images,
                    ], null, $draft);
                    $sibling->update(['variant_family_id' => $first->variant_family_id]);
                }

                return $first;
            });
        } catch (\Throwable $error) {
            if ($createdFiles) {
                Storage::disk($draft ? 'local' : 'public')->delete($createdFiles);
            }
            if ($copies) {
                Storage::disk('local')->delete($copies);
            }
            throw $error;
        }
    }

    private function saveOne(Maker $maker, array $data, ?Listing $listing, bool $draft, ?array &$createdFiles = null): Listing
    {
        if ($listing) {
            abort_unless((int) $listing->maker_id === (int) $maker->id, 404);
            abort_if($draft && $listing->status !== 'draft', 409, 'This product has already been submitted for review.');
        }
        $pickupIds = array_values(array_unique(array_map('intval', $data['pickup_location_ids'] ?? [])));
        if (count($pickupIds) !== PickupLocation::query()->whereIn('id', $pickupIds)->where('active', true)->count()) {
            throw ValidationException::withMessages(['pickup_location_ids' => 'Choose an approved pickup location.']);
        }
        foreach ($pickupIds as $pickupId) {
            abort_unless(app(MarketplaceMarkets::class)->pickupAvailable($maker, $pickupId, $listing?->id ?? 0), 422, 'This maker is not approved for that market pickup, or its order cutoff has passed.');
        }
        // Website and CSV imports start as pending products without delivery. Keep their setup editable.
        $deferredImport = ! $draft && empty($data['shipping']) && $pickupIds === []
            && ! empty($data['defer_delivery']) && in_array($maker->status, ['pending', 'approved'], true)
            && $listing?->status === 'pending' && $listing->needsDeliverySetup();
        if (! $draft && ! $deferredImport && empty($data['shipping']) && $pickupIds === []) {
            throw ValidationException::withMessages(['shipping' => 'Offer shipping or an approved pickup location.']);
        }
        // Validate delivery before writing any uploaded files. Keep replacement
        // files separate from the seller's existing gallery until the save succeeds.
        $listing ??= new Listing(['maker_id' => $maker->id, 'slug' => (Str::slug($data['title']) ?: 'product').'-'.Str::lower(Str::random(6))]);
        $privateDirectory = $listing->draftPhotoDirectory();
        $privatePhotos = array_values(array_filter($listing->images ?? [], fn ($path) => str_starts_with($path, $privateDirectory.'/')));
        $disk = $draft ? 'local' : 'public';
        $uploaded = [];
        try {
            foreach ($data['photos'] ?? [] as $photo) {
                $path = $photo->store($draft ? $privateDirectory : 'marketplace/'.$maker->id, $disk);
                if (! $path) {
                    throw ValidationException::withMessages(['photos' => 'Could not save your photos. Choose the files and try again.']);
                }
                $uploaded[] = $path;
                $data['images'][] = $draft ? $path : '/storage/'.$path;
            }
            if (! $draft && $privatePhotos) {
                foreach ($data['images'] as &$image) {
                    if (! in_array($image, $privatePhotos, true)) {
                        continue;
                    }
                    $path = $this->copyDraftPhoto($image, $maker);
                    $uploaded[] = $path;
                    $image = '/storage/'.$path;
                }
                unset($image);
            }

            $allowed = ['title', 'variant_label', 'category', 'description', 'images', 'price_cents', 'shipping', 'lead_time'];
            $values = array_intersect_key($data, array_flip($allowed));
            $values['pickup_location_ids'] = $pickupIds;
            $changed = ! $listing->exists || (! $draft && $listing->status === 'draft');
            foreach ($values as $key => $value) {
                if ($listing->getAttribute($key) != $value) {
                    $changed = true;
                }
            }
            $listing->fill($values);
            if ($changed) {
                $listing->revision = $listing->exists ? $listing->revision + 1 : 1;
                $listing->status = $draft ? 'draft' : 'pending';
                $listing->approved_by = null;
            }
            if ($deferredImport) {
                DB::transaction(function () use ($listing) {
                    $current = Listing::query()->lockForUpdate()->findOrFail($listing->id);
                    if ($current->status !== 'pending' || ! $current->needsDeliverySetup() || $current->revision !== $listing->getOriginal('revision')) {
                        throw ValidationException::withMessages(['shipping' => 'This product changed. Open it again to review its delivery settings.']);
                    }
                    $listing->save();
                });
            } else {
                $listing->save();
            }
        } catch (\Throwable $error) {
            if ($uploaded) {
                Storage::disk($disk)->delete($uploaded);
            }
            throw $error;
        }
        // The enclosing family transaction can still fail on a later variant.
        $createdFiles = $uploaded;
        if ($retired = array_diff($privatePhotos, $listing->images ?? [])) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($retired));
        }
        if ($changed && $listing->shopify_product_gid) {
            app(MarketplaceShopify::class)->pause($listing);
        }

        return $listing;
    }

    private function copyDraftPhoto(string $image, Maker $maker): string
    {
        $stream = Storage::disk('local')->readStream($image);
        if (! is_resource($stream)) {
            throw ValidationException::withMessages(['photos' => 'A draft photo is missing. Add the photo again.']);
        }
        $path = 'marketplace/'.$maker->id.'/'.Str::random(40).'.'.pathinfo($image, PATHINFO_EXTENSION);
        try {
            if (! Storage::disk('public')->put($path, $stream)) {
                throw ValidationException::withMessages(['photos' => 'Could not save your draft photos. Try again.']);
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $path;
    }

    public function approve(Listing $listing, User $actor): void
    {
        abort_if($listing->status === 'draft', 409, 'The maker must submit this draft for review first.');
        ShopifyLocationStock::guardNative($listing, studio: true);
        if ($binding = SquarespaceStock::binding($listing)) {
            abort_unless(config('marketplace.checkout_provider') === 'everbranch', 422, 'This option requires marketplace checkout.');
            $option = app(SquarespaceCatalog::class)->current($binding);
            // A slow provider read must not approve a newer edit or restore a paused listing.
            DB::transaction(function () use ($listing, $binding, $option, $actor) {
                $current = Listing::lockForUpdate()->findOrFail($listing->id);
                abort_unless($current->revision === $listing->revision && $current->status === $listing->status
                    && $binding->store()->where('maker_id', $current->maker_id)->where('status', 'connected')->lockForUpdate()->first()
                    && ! $current->source_variant_id && ! $current->connection_id
                    && ! $current->shopify_product_gid && ! $current->shopify_variant_gid && ! $current->levels()->exists(),
                    422, 'This listing or its Squarespace connection changed. Refresh before approving.');
                abort_unless($option && $option['price_cents'] === $current->price_cents
                    && $option['variant_label'] === $current->variant_label && $option['sku'] === $binding->sku,
                    422, 'Check visibility, tracked stock, price, variant and SKU in Squarespace before approving.');
                $this->approveListing($current, $actor);
            }, 3);
            $listing->refresh();

            return;
        }
        $this->approveListing($listing, $actor);
    }

    private function approveListing(Listing $listing, User $actor): void
    {
        abort_unless($listing->maker->status === 'approved', 422, 'Approve the maker first.');
        abort_unless($listing->images && $listing->title && $listing->description && ($listing->shipping || $listing->pickup_location_ids), 422, 'Complete product photos, details, and delivery options first.');
        $rates = app(MarketplaceRates::class);
        $rates->amounts($listing->price_cents, $rates->resolve($listing), $listing->maker->hasRetailFeeBenefit());
        abort_unless($rates->accepted($listing), 422, 'The maker must accept the current rate agreement first.');
        $listing->forceFill(['status' => 'approved', 'approved_by' => $actor->id])->save();
        Audit::query()->create(['actor_user_id' => $actor->id, 'action' => 'listing.approved', 'subject_id' => $listing->id, 'details' => ['revision' => $listing->revision]]);
    }

    public function importNative(Maker $maker, User $actor, int $variantId): Listing
    {
        abort_unless($maker->tenant_id, 422);
        app(MarketplaceAccess::class)->assertWorkspaceManager($actor, (int) $maker->tenant_id);
        $variant = WebsiteProductVariant::query()->where('tenant_id', $maker->tenant_id)->whereKey($variantId)->with('product')->firstOrFail();
        abort_unless($variant->product && (int) $variant->product->tenant_id === (int) $maker->tenant_id && $variant->product->product_type === 'physical', 422, 'Select a native physical product.');
        $existing = $maker->listings()->where('source_variant_id', $variant->id)->first();
        if ($existing) {
            return $existing;
        }
        $media = collect($variant->product->media ?? [])->map(fn ($image) => is_string($image) ? $image : ($image['url'] ?? null))->filter(fn ($url) => is_string($url) && str_starts_with($url, 'https://'))->values()->all();

        return $maker->listings()->create([
            'slug' => Str::slug($variant->product->title).'-'.Str::lower(Str::random(6)),
            'title' => $variant->product->title, 'variant_label' => $variant->title,
            'category' => 'Locally made', 'description' => strip_tags($variant->product->description ?? ''),
            'images' => $media, 'price_cents' => $variant->price_cents, 'shipping' => true,
            'source_variant_id' => $variant->id, 'status' => 'pending',
        ]);
    }

    public function allocate(Listing $listing, int $quantity, string $location, string $uuid, ?User $actor, ?Identity $identity): InventoryAllocation
    {
        $native = config('marketplace.checkout_provider') === 'everbranch';
        abort_unless(Str::isUuid($uuid) && $quantity !== 0 && abs($quantity) <= 100000 && ($native || preg_match('#^gid://shopify/Location/[0-9]+$#', $location)), 422);

        return DB::transaction(function () use ($listing, $quantity, $location, $uuid, $actor, $identity): InventoryAllocation {
            $listing = Listing::query()->lockForUpdate()->findOrFail($listing->id);
            abort_if($listing->status === 'draft', 409, 'Submit this draft before allocating stock.');
            if ($previous = InventoryAllocation::query()->where('request_uuid', $uuid)->first()) {
                abort_unless((int) $previous->listing_id === (int) $listing->id && $previous->quantity === $quantity && $previous->shopify_location_gid === $location, 409);

                return $previous;
            }
            ShopifyLocationStock::guardNative($listing);
            abort_if(SquarespaceStock::binding($listing), 422, 'Manage stock for this option in Squarespace.');
            $native = config('marketplace.checkout_provider') === 'everbranch';
            $allowed = $native ? array_filter([$listing->shipping ? 'eb:shipping:'.$listing->maker_id : null, ...PickupLocation::query()->whereIn('id', $listing->pickup_location_ids ?? [])->where('active', true)->pluck('id')->map(fn ($id) => 'eb:pickup:'.$id)->all()]) : [$listing->shipping_location_gid, ...PickupLocation::query()->whereIn('id', $listing->pickup_location_ids ?? [])->where('active', true)->pluck('shopify_location_gid')->all()];
            abort_unless(in_array($location, $allowed, true), 422, 'Choose this listing’s shipping or pickup location.');
            $balance = (int) InventoryAllocation::query()->where('listing_id', $listing->id)->where('shopify_location_gid', $location)->sum('quantity');
            abort_unless($balance + $quantity >= 0, 422, 'Cannot remove more than the allocated stock.');
            if ($listing->source_variant_id) {
                abort_unless($actor && $listing->maker->tenant_id, 403, 'Reconnect through Everbranch to allocate source inventory.');
                $tenant = app(MarketplaceAccess::class)->assertWorkspaceManager($actor, (int) $listing->maker->tenant_id);
                $source = WebsiteProductVariant::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($listing->source_variant_id);
                abort_unless($source->product?->track_inventory && $source->inventory_quantity !== null, 422, 'Native inventory must be tracked before allocation.');
                // Expired-time holds can still back an uncertain payment. Only
                // original-provider reconciliation may release those units.
                $reserved = (int) WebsiteInventoryReservation::query()->where('tenant_id', $tenant->id)->where('website_product_variant_id', $source->id)
                    ->where('status', 'active')->lockForUpdate()->get()->sum('quantity');
                abort_unless($quantity < 0 || $quantity <= $source->inventory_quantity - $reserved, 422, 'The available native stock is already sold or reserved.');
                // A reduction is held in the marketplace until Shopify confirms withdrawal.
                if ($quantity > 0) {
                    $source->decrement('inventory_quantity', $quantity);
                    WebsiteInventoryMovement::query()->create(['tenant_id' => $tenant->id, 'website_product_variant_id' => $source->id, 'quantity_delta' => -$quantity, 'reason' => 'marketplace_allocation', 'reference_type' => 'marketplace_listing', 'reference_id' => $listing->id, 'actor_user_id' => $actor->id]);
                }
            }
            $allocation = InventoryAllocation::query()->create(['listing_id' => $listing->id, 'quantity' => $quantity, 'shopify_location_gid' => $location, 'request_uuid' => $uuid, 'source_variant_id' => $listing->source_variant_id, 'actor_user_id' => $actor?->id, 'identity_id' => $identity?->id, 'reason' => $quantity > 0 ? 'stock_allocated' : 'stock_withdrawal']);
            if ($native) {
                app(MarketplaceStock::class)->adjust($listing, $location, $quantity);
                if ($quantity < 0 && isset($source)) {
                    $source->increment('inventory_quantity', -$quantity);
                    WebsiteInventoryMovement::create(['tenant_id' => $source->tenant_id, 'website_product_variant_id' => $source->id, 'quantity_delta' => -$quantity, 'reason' => 'marketplace_return', 'reference_type' => 'marketplace_allocation', 'reference_id' => $allocation->id, 'actor_user_id' => $actor?->id]);
                }
                $allocation->forceFill(['applied_at' => now()])->save();
            }
            Audit::query()->create(['actor_user_id' => $actor?->id, 'identity_id' => $identity?->id, 'action' => 'inventory.allocated', 'subject_id' => $listing->id, 'details' => ['quantity' => $quantity, 'location' => $location, 'request' => $uuid]]);

            return $allocation;
        });
    }
}
