<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** A private receipt timeline. No writes, stamp claims or inference from a maker's calendar. */
final class CustomerOrders
{
    private const ZONE = 'America/New_York';

    public static function pickupUrl(int $orderId, int $lineId): string
    {
        return route('marketplace.public.account.order', ['id' => $orderId, 'pickup' => $lineId]).'#pickup-item-'.$lineId;
    }

    public function __construct(private PurchaseHistory $history, private VerifiedMarketSale $booths) {}

    public function recentFulfilledMaker(Identity $buyer): ?Maker
    {
        return OrderLine::with('maker')->where('fulfillment_status', 'fulfilled')->where('fulfilled_at', '<=', now())
            ->whereColumn('quantity', '>', 'refunded_quantity')
            ->whereHas('order', fn ($order) => $order->forBuyer($buyer)->where('identity_id', $buyer->id)
                ->where('status', 'paid')->where('test_mode', false)->where('review_required', false))
            ->whereHas('maker', fn ($maker) => $maker->where('status', 'approved'))
            ->latest('fulfilled_at')->latest('id')->first()?->maker;
    }

    public function forBuyer(Identity $buyer): array
    {
        // Page the merged history before loading line items, encrypted checkout data and photos.
        $rows = Order::forBuyer($buyer)->where('test_mode', false)->latest('id')->get(['id', 'created_at'])
            ->map(fn (Order $order) => ['id' => $order->id, 'date' => $order->created_at])->toBase();
        foreach ($this->history->storeReceipts($buyer) as $checkout) {
            $snapshot = $checkout->snapshot;
            $receipt = $checkout->provider_cart['receipt'];
            $items = $snapshot['lines'] ?? [$snapshot];
            $rows->push(['date' => $checkout->paid_at, 'source' => 'Shopify', 'number' => $receipt['number'] ?? null,
                'total' => $receipt['gross_cents'] ?? null, 'refund' => $receipt['refund_cents'] ?? 0,
                'receipt' => route('marketplace.public.channel.receipt', $checkout->uuid),
                'items' => array_map(fn ($item) => [
                    'title' => $item['title'] ?? 'Store order', 'option' => $item['option'] ?? null,
                    'maker_id' => $snapshot['maker_id'], 'quantity' => $item['quantity'] ?? null,
                ], $items)]);
        }
        foreach ($this->history->confirmedNotes($buyer) as $note) {
            $data = $note->payload;
            $rows->push(['date' => CarbonImmutable::parse($data['purchased'], self::ZONE),
                'source' => PurchaseHistory::SOURCES[$data['source']].' · Maker confirmed',
                'items' => [['title' => $data['product'], 'maker_id' => $data['maker_id']]]]);
        }
        foreach ($this->booths->receipts($buyer->id) as $receipt) {
            $rows->push(['date' => $receipt['date'], 'source' => 'At the booth', 'total' => $receipt['total'],
                'items' => array_map(fn ($item) => [
                    ...$item, 'maker_id' => $receipt['maker_id'], 'market_id' => $receipt['market_id'],
                ], $receipt['items'])]);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 12;
        $visible = $rows->sortByDesc('date')->forPage($page, $perPage)->values();
        $native = Order::forBuyer($buyer)->where('test_mode', false)->whereKey($visible->pluck('id')->filter())
            ->with(['lines.eventPickup', 'checkout:id,snapshot'])->get()->keyBy('id');
        $listings = Listing::publiclyVisible()->whereKey($native->pluck('lines')->flatten()->pluck('listing_id')->unique())
            ->get(['id', 'maker_id', 'slug', 'images'])->keyBy('id');
        $visible = $visible->map(function ($row) use ($native, $listings) {
            if (isset($row['id'])) {
                $order = $native->get($row['id']);
                if (! $order) {
                    return null;
                }
                $row = $this->marketplace($order, $listings);
            }
            $row['date'] = $row['date']->setTimezone(self::ZONE);

            return $row;
        })->filter();
        $items = $visible->pluck('items')->collapse();
        $makers = Maker::whereKey($items->pluck('maker_id')->unique())->get(['id', 'slug', 'status', 'name', 'image_url'])->keyBy('id');
        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->whereKey($items->pluck('market_id')->filter()->unique())->get(['id', 'slug', 'name', 'status'])->keyBy('id');
        $orders = new LengthAwarePaginator($visible, $rows->count(), $perPage, $page, ['path' => route('marketplace.public.account.orders')]);

        $booths = app(EventBooths::class)->forOrders($native);

        return compact('orders', 'markets', 'makers', 'booths');
    }

    private function marketplace(Order $order, Collection $listings): array
    {
        $pickup = str_starts_with($order->group_key, 'pickup:');
        $location = $pickup ? ($order->fulfillment_details['pickup']['name'] ?? $order->checkout?->snapshot['pickup']['name'] ?? null) : null;
        $retained = $order->lines->reject->fullyRefunded();

        return ['id' => $order->id,
            'collected' => $pickup && $order->status === 'paid' && ! $order->review_required
                && $retained->isNotEmpty() && $retained->every(fn ($line) => $line->collectedAtPickup()),
            'fully_refunded' => $order->lines->isNotEmpty() && $retained->isEmpty(),
            'messages' => $order->status === 'paid' && ! $order->review_required,
            'date' => $order->created_at, 'number' => $order->number, 'total' => $order->total_cents,
            'source' => $order->review_required ? 'Under review' : ($pickup ? 'Pickup order' : 'Shipping'),
            'receipt' => route('marketplace.public.account.order', $order->id),
            'items' => $order->lines->map(function (OrderLine $line) use ($listings, $pickup, $location, $order) {
                $listing = $listings->get($line->listing_id);
                if ($listing?->maker_id !== $line->maker_id) {
                    $listing = null;
                }
                $event = $pickup ? $line->eventPickup : null;

                return ['line' => $line->id, 'ready' => $order->canShowPickupCode($line), 'title' => $line->title, 'maker_id' => $line->maker_id, 'quantity' => $line->quantity,
                    'option' => $order->itemOption($line), 'fully_refunded' => $line->fullyRefunded(),
                    'photo' => $order->itemPhoto($line) ?? ($listing?->images[0] ?? null), 'url' => $listing ? route('marketplace.public.product', $listing->slug) : null,
                    'market_id' => $event?->market_id, 'market_name' => $event?->terms['market'] ?? null,
                    'tracking' => $order->fulfillment_details['fedex_tracking'][$line->id] ?? [],
                    'manual_handoff' => ! $pickup && $line->fulfilled_at && $line->tracking_number && empty($order->fulfillment_details['fedex_tracking'][$line->id]),
                    'location' => $event ? null : $location, 'status' => $line->fulfillment_status, 'refunded' => $line->refunded_quantity];
            })->all()];
    }
}
