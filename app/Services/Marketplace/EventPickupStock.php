<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryAllocation;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\StockReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventPickupStock
{
    public function review(Maker $maker, Identity $actor, int $lineId, int $quantity): void
    {
        $allocation = DB::transaction(function () use ($maker, $actor, $lineId, $quantity): ?InventoryAllocation {
            $pickup = EventPickupLine::whereHas('line', fn ($q) => $q->where('maker_id', $maker->id))->lockForUpdate()->findOrFail($lineId);
            if ($previous = Audit::where('action', 'pickup.stock_reviewed')->where('subject_id', $lineId)->first()) {
                abort_unless($previous->details['quantity'] === $quantity, 409, 'This stock decision is already recorded.');

                return isset($previous->details['allocation_id']) ? InventoryAllocation::findOrFail($previous->details['allocation_id']) : null;
            }
            $line = $pickup->line;
            $order = $line->order;
            $units = (int) ($pickup->private_details['no_show_units'] ?? 0);
            abort_unless($pickup->status === 'refunded' && $pickup->terms['kind'] === 'resellable' && ! $pickup->collected_at
                && ! $line->fulfilled_at && $units > 0 && $quantity >= 0 && $quantity <= $units && $line->refunded_quantity >= $units
                && ! app(MarketplaceOrders::class)->financialReviewPending($order)
                && Operation::where('uuid', $pickup->refund_key)->where('subject_id', $lineId)->whereIn('kind', ['refund', 'native_refund', 'paypal_refund'])->where('status', 'completed')->exists(), 409, 'The original refund must be confirmed before inspecting these units.');
            $allocation = null;
            $location = null;
            if ($quantity > 0) {
                $listing = Listing::where('maker_id', $maker->id)->lockForUpdate()->findOrFail($line->listing_id);
                $checkout = $order->checkout;
                $reservation = StockReservation::where('checkout_id', $checkout->id)->where('listing_id', $listing->id)->whereNotNull('committed_at')->whereNull('released_at')->lockForUpdate()->first();
                if ($reservation) {
                    $location = $reservation->location_key;
                    abort_unless($reservation->quantity >= $units, 409, 'Review the original event stock allocation.');
                    if (str_starts_with($location, SquarespaceReservations::PREFIX)) {
                        $refund = Operation::where('uuid', $pickup->refund_key)->where('kind', 'native_refund')->firstOrFail();
                        abort_unless($checkout->group_key === $order->group_key && isset($checkout->snapshot['squarespace_stock'][$listing->id])
                            && ($refund->result['status'] ?? null) === 'succeeded' && ($refund->payload['quantity'] ?? 0) >= $units, 409);
                        app(SquarespaceReservations::class)->inspectedReturn($reservation, $quantity);
                    } else {
                        abort_unless($location === 'eb:'.$order->group_key, 409, 'Review the original event stock allocation.');
                        app(MarketplaceStock::class)->adjust($listing, $location, $quantity);
                    }
                } else {
                    $original = collect($checkout->snapshot['lines'])->firstWhere('listing_id', $listing->id);
                    $location = $original['location_gid'] ?? '';
                    abort_unless(in_array($order->provider, [null, 'shopify'], true) && $order->connection_id && $order->connection_id === $listing->connection_id
                        && $listing->shopify_variant_gid === ($original['variant_gid'] ?? null) && preg_match('#^gid://shopify/Location/[0-9]+$#D', $location)
                        && ($original['quantity'] ?? 0) >= $units, 409, 'Review the original merchant, variant and inventory location.');
                    $allocation = InventoryAllocation::create(['listing_id' => $listing->id, 'quantity' => $quantity, 'shopify_location_gid' => $location,
                        'request_uuid' => (string) Str::uuid(), 'identity_id' => $actor->id, 'reason' => 'pickup_restock']);
                }
            }
            Audit::create(['identity_id' => $actor->id, 'action' => 'pickup.stock_reviewed', 'subject_id' => $lineId,
                'details' => ['quantity' => $quantity, 'location' => $location, 'allocation_id' => $allocation?->id]]);

            return $allocation;
        }, 3);
        if ($allocation && ! $allocation->applied_at) {
            $order = EventPickupLine::findOrFail($lineId)->line->order;
            $original = collect($order->checkout->snapshot['lines'])->firstWhere('listing_id', $allocation->listing_id);
            $listing = Listing::where('maker_id', $maker->id)->where('connection_id', $order->connection_id)
                ->where('shopify_variant_gid', $original['variant_gid'])->findOrFail($allocation->listing_id);
            app(MarketplaceShopify::class)->syncInventory($listing);
        }
    }
}
