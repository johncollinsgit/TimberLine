<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\InventoryAllocation;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\StockReservation;
use App\Models\User;
use App\Models\WebsiteInventoryReservation;
use Illuminate\Support\Facades\DB;

/** Prepare a single existing studio draft. Approval and opening checkout are separate actions. */
final class StudioPickupDraft
{
    public const ACTION = 'studio_pickup.staged';

    public function stage(User $actor, string $makerSlug, string $listingSlug, int $pickupId, ?string $apply): array
    {
        abort_unless(config('marketplace.enabled') && config('marketplace.checkout_provider') === 'everbranch'
            && app(MarketplaceAccess::class)->operator($actor), 403);

        return DB::transaction(function () use ($actor, $makerSlug, $listingSlug, $pickupId, $apply) {
            $settings = Setting::lockForUpdate()->findOrFail(1);
            abort_if(config('marketplace.checkout_enabled') || $settings->checkout_enabled, 409, 'Both checkout switches must be off.');
            $maker = Maker::where('slug', $makerSlug)->where('status', 'approved')->lockForUpdate()->firstOrFail();
            abort_unless($maker->tenant_id, 403);
            app(MarketplaceAccess::class)->assertWorkspaceManager($actor, $maker->tenant_id);
            $listing = $maker->listings()->where('slug', $listingSlug)->lockForUpdate()->firstOrFail();
            $pair = $maker->id.':'.$listing->id;
            $pilot = config('marketplace.shopify_stock_pilot');
            abort_unless(in_array($pair, MarketplacePilotParticipants::entries('pilot_maker_listings', 2), true)
                && (blank($pilot) || $pilot === $pair.':'.$pickupId) && MakerShippingSetup::forMaker($maker)['pickup'],
                409, 'Check the approved pilot listing and the maker’s pickup settings.');
            $profile = $settings->readiness['studio_pickups'][$maker->id] ?? [];
            $pickup = PickupLocation::lockForUpdate()->findOrFail($pickupId);
            abort_unless(($profile['pickup_id'] ?? null) === $pickupId && ($profile['listing_id'] ?? null) === $listing->id
                && app(StudioPickup::class)->permits($maker, $pickupId, $listing->id)
                && ($profile['address'] ?? null) === $pickup->address && filled($pickup->instructions)
                && ! array_diff(['line1', 'city', 'state', 'postal_code', 'country'], array_keys(array_filter($pickup->tax_address ?? [])))
                && $pickup->tax_address['country'] === 'US' && preg_match('~^gid://shopify/Location/([1-9][0-9]*)$~D', $profile['location_gid'] ?? '', $location),
                409, 'Check the studio address, pickup instructions and approved Shopify location.');

            $this->assertUnused($listing, $pickupId);
            // Recheck the original retail source, price and absence of stock reservations.
            $review = app(ShopifyLocationStock::class)->review($actor, $makerSlug, $listingSlug, $location[1], 'preview');
            $binding = $review['binding'];
            $offer = app(EditorialShopCatalog::class)->reviewedFor($maker)->firstWhere('slug', $profile['product_slug'] ?? null);
            abort_unless($review['status'] === 'bound' && $listing->price_cents === $review['price']
                && ($offer['product_url'] ?? null) === $binding['url'] && $offer['title'] === $listing->title
                && app(StudioPickup::class)->stockPickup($maker, $listing->id, $binding) === $pickupId,
                409, 'Confirm the reviewed studio product and its bound inventory source.');

            $result = ['listing' => $listing->id, 'revision' => $listing->revision, 'title' => $listing->title,
                'price' => MarketCloseout::money($listing->price_cents), 'address' => $pickup->address];
            $prior = Audit::where('action', self::ACTION)->where('subject_id', $pickupId)->first();
            $version = $listing->revision - ($prior ? 1 : 0);
            $token = hash('sha256', json_encode([$actor->id, $profile, $binding, $listing->id, $version, $listing->price_cents,
                $pickup->only('name', 'address', 'instructions', 'tax_address', 'shopify_location_gid')], JSON_THROW_ON_ERROR));
            abort_if($apply !== null && ! hash_equals($token, $apply), 409, 'The review changed. Preview the current draft again.');
            if ($prior) {
                abort_unless($pickup->active && $listing->pickup_location_ids === [$pickupId] && ! $listing->shipping
                    && $prior->details['confirmation'] === $token, 409, 'Review the previously staged pickup.');

                return ['status' => 'Already staged'] + $result;
            }
            abort_if($pickup->active || $listing->pickup_location_ids, 409, 'Use an inactive, unassigned studio pickup.');
            if ($apply === null) {
                return ['status' => 'Preview', 'confirm' => $token] + $result;
            }

            $pickup->update(['active' => true]);
            app(MarketplaceCatalog::class)->save($maker, ['shipping' => false, 'pickup_location_ids' => [$pickupId]], $listing);
            Audit::create(['actor_user_id' => $actor->id, 'action' => self::ACTION, 'subject_id' => $pickupId, 'details' => [
                'maker' => $maker->id, 'tenant' => (int) $maker->tenant_id, 'listing' => $listing->id,
                'revision' => $listing->revision, 'confirmation' => $token,
            ]]);
            request()->attributes->remove(self::ACTION);

            return ['status' => 'Staged', 'revision' => $listing->revision] + $result;
        });
    }

    private function assertUnused(Listing $listing, int $pickupId): void
    {
        $location = 'eb:pickup:'.$pickupId;
        abort_if($listing->shopify_product_gid || $listing->shopify_inventory_gid || $listing->connection_id || $listing->published_revision
            || $listing->synced_at || $listing->approved_by || Market::where('pickup_location_id', $pickupId)->exists()
            || Listing::whereKeyNot($listing->id)->where(fn ($q) => $q->whereJsonContains('pickup_location_ids', $pickupId)
                ->orWhereJsonContains('pickup_location_ids', (string) $pickupId))->exists()
            || Checkout::where('group_key', 'pickup:'.$pickupId)->exists() || OrderLine::where('listing_id', $listing->id)->exists()
            || InventoryLevel::where('shopify_location_gid', $location)->exists() || InventoryAllocation::where('shopify_location_gid', $location)->exists()
            || StockReservation::where('location_key', $location)->exists()
            || WebsiteInventoryReservation::where('tenant_id', $listing->maker->tenant_id)->where('website_product_variant_id', $listing->source_variant_id)->where('status', 'active')->exists(),
            409, 'Choose a dedicated, unused studio pickup and an unpublished draft with no inventory commitments.');
    }
}
