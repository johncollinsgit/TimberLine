<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\OrderLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** All roster writers hold the event lock. A genuine move gets one durable ID even if a booth is reused. */
final class EventBoothChanges
{
    private const ACTION = 'market.pickup_booth_changed';

    public function __construct(private MarketplaceNotifications $notifications, private OrderUpdateEmails $emails) {}

    public function changing(Market $market, int $makerId, ?string $booth): void
    {
        if ($market->status !== 'published' || $market->superseded_by_market_id || ! $market->ends_at->isFuture()) {
            return;
        }
        $row = DB::table('marketplace_market_makers')->where('market_id', $market->id)
            ->where('maker_id', $makerId)->where('status', 'approved')->lockForUpdate()->first();
        $next = EventBooths::label($booth);
        if (! $row || ($previous = EventBooths::label($row->booth)) === $next) {
            return;
        }
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        $maker = Maker::where('status', 'approved')->find($makerId);
        if ($market->hasCancellationNotice || ! $maker) {
            return;
        }
        $pickup = $market->pickup_location_id && $market->pickupLocation()->where('active', true)->exists();
        $change = Audit::create(['action' => $pickup ? self::ACTION : 'market.maker_booth_changed', 'subject_id' => $market->id,
            'details' => ['maker_id' => $makerId, 'previous' => $previous, 'current' => $next]]);
        $this->notifications->makerBoothChanged($maker, $market, $change->id);
        if (! $pickup) {
            return;
        }
        OrderLine::where('maker_id', $makerId)->whereNull('fulfilled_at')->whereColumn('refunded_quantity', '<', 'quantity')
            ->whereHas('eventPickup', fn ($q) => $q->where('market_id', $market->id)->whereNull('collected_at'))
            ->whereHas('order', fn ($q) => $q->where('group_key', 'pickup:'.$market->pickup_location_id)
                ->where('status', 'paid')->where('review_required', false)->where('test_mode', false))
            ->with(['order', 'eventPickup'])->chunkById(100, function ($lines) use ($market, $maker, $change) {
                foreach ($lines as $line) {
                    $this->notify($market, $maker, $line, $change);
                }
            });
    }

    /** Payment can complete after the organizer updated the map. Send only the latest, still applicable directions. */
    public function afterRegistration(int $lineId, int $marketId, string $selection): void
    {
        DB::transaction(function () use ($lineId, $marketId, $selection) {
            $market = Market::lockForUpdate()->find($marketId);
            $line = OrderLine::with('eventPickup', 'order', 'maker')->find($lineId);
            if (! $market || ! $line || $line->eventPickup?->market_id !== $marketId) {
                return;
            }
            $current = app(EventBooths::class)->current($marketId, $line->maker_id);
            if (! $current || $current === $selection) {
                return;
            }
            $change = Audit::where('action', self::ACTION)->where('subject_id', $marketId)
                ->where('details->maker_id', $line->maker_id)->latest('id')->first();
            if ($change && $change->details['current'] === $current) {
                $this->notify($market, $line->maker, $line, $change);
            }
        }, 3);
    }

    private function notify(Market $market, Maker $maker, OrderLine $line, Audit $change): void
    {
        $order = $line->order;
        $terms = $line->eventPickup->terms;
        if ($order->test_mode || $order->group_key !== 'pickup:'.$market->pickup_location_id
            || ($terms['market_id'] ?? null) !== $market->id || ($terms['address'] ?? null) !== $market->address
            || ($terms['starts_at'] ?? null) !== $market->starts_at->toIso8601String()
            || ($terms['ends_at'] ?? null) !== $market->ends_at->toIso8601String()
            || ! EventBooths::collectingAtEvent($order, $line, $line->eventPickup)) {
            return;
        }
        $assignment = $change->details['current'];
        if ($assignment !== EventBooths::label(null)) {
            $assignment = ($change->details['previous'] === EventBooths::label(null) ? 'Assigned ' : 'Moved to ').$assignment;
        }
        $message = Str::limit($maker->name, 55).' · '.$assignment.' · '.Str::limit($market->name, 60);
        $event = 'booth:'.$change->id;
        if ($this->notifications->pickupOrderNotice($line, 'pickup_booth', $event, Str::limit($message, 250))) {
            $this->emails->booth($line, $event);
        }
    }
}
