<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\StockReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Native inventory owns allocated units; payment processors never own catalog stock. */
class MarketplaceStock
{
    public function location(Listing $listing, string $group): string
    {
        return $group === 'shipping' ? 'eb:shipping:'.$listing->maker_id : 'eb:'.$group;
    }

    public function adjust(Listing $listing, string $location, int $delta, bool $reserving = false): void
    {
        ShopifyLocationStock::guardNative($listing);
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
                $this->adjust(Listing::lockForUpdate()->findOrFail($id), $row->location_key, $row->quantity - $keep);
                $row->forceFill($keep ? ['quantity' => $keep] : ['released_at' => now()])->save();
            }
            unset($previous[$id], $quantities[$id]);
        }
        abort_if($previous || $quantities, 409);
    }

    public function settle(Checkout $checkout, bool $paid): void
    {
        DB::transaction(function () use ($checkout, $paid): void {
            if ($paid) {
                app(MakerStoreHandoff::class)->register($checkout);
            }
            foreach (StockReservation::where('checkout_id', $checkout->id)->orderBy('listing_id')->lockForUpdate()->get() as $reservation) {
                if ($reservation->committed_at || $reservation->released_at) {
                    continue;
                }
                $listing = Listing::query()->lockForUpdate()->findOrFail($reservation->listing_id);
                if (! $paid) {
                    $this->adjust($listing, $reservation->location_key, $reservation->quantity);
                }
                $reservation->forceFill([$paid ? 'committed_at' : 'released_at' => now()])->save();
            }
        });
    }
}
