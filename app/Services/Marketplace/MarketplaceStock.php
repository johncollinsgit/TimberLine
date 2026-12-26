<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\StockReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Each reservation belongs to one stock source throughout checkout, including recovery. */
class MarketplaceStock
{
    /** The Shopify pilot permits only this single listing at its reviewed studio. */
    public function sharedCheckout(array $lines, string $group, string $provider, array $merchant): bool
    {
        foreach (Listing::whereKey(array_column($lines, 'listing_id'))->get() as $listing) {
            if (! ($operation = ShopifyLocationStock::binding($listing))) {
                continue;
            }
            abort_unless(count($lines) === 1 && $listing->status === 'approved' && $provider === 'stripe'
                && ($merchant['stripe_platform'] ?? false) && ($merchant['livemode'] ?? null) === config('marketplace.stripe_platform.live')
                && config('marketplace.stripe_platform.manual_cards') && ! isset($lines[0]['external_store']) && ! isset($lines[0]['pickup_terms'])
                && app(ShopifyLocationStock::class)->studioGroup($listing, $operation) === $group, 422, 'Check out this pickup separately.');

            return true;
        }

        return false;
    }

    public function confirmReservations(Checkout $checkout): void
    {
        if ($checkout->snapshot['shopify_stock'] ?? false) {
            app(ShopifyStudioReservations::class)->confirm($checkout);
        }
        if ($checkout->snapshot['squarespace_stock'] ?? false) {
            app(SquarespaceReservations::class)->confirm($checkout);
        }
    }

    public function location(Listing $listing, string $group): string
    {
        return $group === 'shipping' ? 'eb:shipping:'.$listing->maker_id : 'eb:'.$group;
    }

    public function adjust(Listing $listing, string $location, int $delta, bool $reserving = false): void
    {
        ShopifyLocationStock::guardNative($listing);
        abort_if(SquarespaceStock::binding($listing), 422, 'This option uses Squarespace stock.');
        $level = InventoryLevel::query()->firstOrCreate(['listing_id' => $listing->id, 'shopify_location_gid' => $location], ['quantity' => 0]);
        $level = InventoryLevel::query()->lockForUpdate()->findOrFail($level->id);
        if ($reserving && $level->quantity + $delta < 0) {
            throw ValidationException::withMessages(['checkout' => $listing->title.' is sold out or reserved in that quantity. Update your bag before checking out.'])->redirectTo('/cart');
        }
        abort_unless($level->quantity + $delta >= 0, 422, 'Some units are sold or reserved. Withdraw only available stock.');
        $level->forceFill(['quantity' => $level->quantity + $delta])->save();
        $listing->forceFill(['stock_quantity' => InventoryLevel::where('listing_id', $listing->id)->sum('quantity'), 'synced_at' => now()])->save();
    }

    public function reserve(Checkout $checkout, Listing $listing, int $quantity, string $group): void
    {
        if ($checkout->snapshot['shopify_stock'] ?? false) {
            app(ShopifyStudioReservations::class)->stage($checkout, $listing, $quantity, $group);

            return;
        }
        if (isset($checkout->snapshot['squarespace_stock'][$listing->id])) {
            app(SquarespaceReservations::class)->stage($checkout, $listing, $quantity, $group);

            return;
        }
        $location = $this->location($listing, $group);
        $this->adjust($listing, $location, -$quantity, reserving: true);
        StockReservation::create(['checkout_id' => $checkout->id, 'listing_id' => $listing->id, 'location_key' => $location, 'quantity' => $quantity]);
    }

    /** Release only units removed from an authorized order, inside the locked checkout transaction. */
    public function reduce(Checkout $checkout, array $remaining): void
    {
        $quantities = array_column($remaining, 'quantity', 'listing_id');
        $previous = array_column($checkout->snapshot['lines'], 'quantity', 'listing_id');
        foreach (StockReservation::where('checkout_id', $checkout->id)->orderBy('listing_id')->lockForUpdate()->get() as $row) {
            if ($row->released_at) {
                continue;
            }
            $id = $row->listing_id;
            $keep = $quantities[$id] ?? 0;
            abort_unless(! $row->committed_at && ($previous[$id] ?? 0) === $row->quantity && $keep <= $row->quantity, 409);
            if ($keep < $row->quantity) {
                $this->restore($row, $keep);
                $row->forceFill($keep ? ['quantity' => $keep] : ['released_at' => now()])->save();
            }
            unset($previous[$id], $quantities[$id]);
        }
        abort_if($previous || $quantities, 409);
    }

    private function restore(StockReservation $row, int $keep): void
    {
        if (str_starts_with($row->location_key, 'shopify:')) {
            app(ShopifyStudioReservations::class)->restore($row, $keep);
        } elseif (str_starts_with($row->location_key, SquarespaceReservations::PREFIX)) {
            app(SquarespaceReservations::class)->restore($row, $keep);
        } else {
            $this->adjust(Listing::lockForUpdate()->findOrFail($row->listing_id), $row->location_key, $row->quantity - $keep);
        }
    }

    public function settle(Checkout $checkout, bool $paid): void
    {
        DB::transaction(function () use ($checkout, $paid): void {
            if ($paid) {
                app(MakerStoreHandoff::class)->register($checkout);
            }
            $expected = $paid && ! empty($checkout->snapshot['squarespace_stock'])
                ? array_intersect_key(array_column($checkout->snapshot['lines'], 'quantity', 'listing_id'), $checkout->snapshot['squarespace_stock'])
                : [];
            foreach (StockReservation::where('checkout_id', $checkout->id)->orderBy('listing_id')->lockForUpdate()->get() as $reservation) {
                if ($paid && str_starts_with($reservation->location_key, SquarespaceReservations::PREFIX) && ! $reservation->released_at) {
                    abort_unless(($expected[$reservation->listing_id] ?? null) === $reservation->quantity, 409);
                    app(SquarespaceReservations::class)->assertHeld($reservation);
                    unset($expected[$reservation->listing_id]);
                }
                if ($reservation->committed_at || $reservation->released_at) {
                    continue;
                }
                if (! $paid) {
                    $this->restore($reservation, 0);
                } elseif (str_starts_with($reservation->location_key, 'shopify:')) {
                    app(ShopifyStudioReservations::class)->assertHeld($reservation);
                }
                $reservation->forceFill([$paid ? 'committed_at' : 'released_at' => now()])->save();
            }
            abort_if($expected, 409);
        });
    }
}
