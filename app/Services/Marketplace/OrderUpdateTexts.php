<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OrderUpdateTexts
{
    // Only fixed copy and first-party navigation go to the phone. Codes and addresses stay in the account.
    private const UPDATES = [
        'pickup_order' => ['pickups', 'Your pickup order is confirmed. Check Your orders for details.'],
        'shipping_order' => ['deliveries', 'Your shipping order is confirmed. Check Your orders for details.'],
        'pack_pickup' => ['pickups', 'A new pickup order needs your shop. Open Maker orders.'],
        'pack_shipping' => ['deliveries', 'A new order needs shipping. Open Maker orders.'],
        'reminder' => ['pickups', 'Pickup is coming up. View details'],
        'packing' => ['pickups', 'A pickup is coming up. Open Maker orders'],
        'request' => ['pickups', 'A buyer requested a pickup change. Review Maker orders.'],
        'offer' => ['pickups', 'Your maker proposed a pickup change. Review Your orders.'],
        'instructions' => ['pickups', 'Pickup instructions changed. Check Your orders before leaving.'],
        'shop_instructions' => ['pickups', 'Pickup instructions changed. Check Maker orders before packing.'],
        'ready' => ['pickups', 'An item is ready for pickup. Show code'],
        'collected' => ['pickups', 'A pickup was marked collected. Check Your orders.'],
        'shipped' => ['deliveries', 'Your maker marked an item shipped. Check Your orders for updates.'],
        'delivered' => ['deliveries', 'The carrier marked a package delivered. Check Your orders.'],
        'cancelled' => ['cancellations', 'An unfulfilled item was refunded. Check Your orders.'],
        'stop_packing' => ['cancellations', 'An item was refunded. Review Maker orders before packing.'],
    ];

    public function __construct(private MarketplaceMemberTexts $texts) {}

    public function run(): void
    {
        $allTopics = $this->texts->ready();
        if (! $this->texts->ready(pickup: true) || ! DB::table('marketplace_alert_phones')->whereNotNull('consented_at')
            ->where(fn ($q) => $q->whereNotNull('pickups_at')->orWhereNotNull('deliveries_at')->orWhereNotNull('cancellations_at'))->exists()) {
            return;
        }

        // A short, overlapping sweep catches missed runs. The shared sender claims each key exactly once.
        $since = now()->subHour();
        if ($allTopics) {
            $this->heldPickupChanges($since);
        }
        $lines = OrderLine::select('order_id')->where('updated_at', '>=', $since)
            ->orWhereIn('id', EventPickupLine::select('order_line_id')->whereBetween('reminder_at', [$since, now()])->orWhere('updated_at', '>=', $since))
            ->orWhereIn('order_id', Audit::select('subject_id')->where('action', 'order.pickup_updated')->where('created_at', '>=', $since))
            ->orWhereIn('id', Operation::select('subject_id')->where('kind', MarketplaceLabels::KIND)->where('status', 'delivered')
                ->whereIn('id', Audit::select('subject_id')->where('action', MarketplaceLabels::DELIVERY_CONFIRMED)->where('created_at', '>=', $since)));
        $orders = Order::whereIn('id', $lines)->where('test_mode', false)->where('status', 'paid')->where('review_required', false);
        foreach ($orders->select('id')->lazyById(100) as $candidate) {
            $order = Order::with('lines.eventPickup')->where('test_mode', false)->where('status', 'paid')
                ->where('review_required', false)->find($candidate->id);
            if (! $order) {
                continue;
            }
            $events = [];
            foreach ($order->lines as $line) {
                foreach ($this->milestones($order, $line, $since) as $milestone) {
                    [$kind, $at, $maker] = $milestone;
                    if (! $at || $at->lt($since) || $at->isFuture()) {
                        continue;
                    }
                    // Multiple items in one handoff, shipment or refund should trigger one text per recipient.
                    $event = $milestone[3] ?? $at->timestamp;
                    $events["order:{$order->id}:{$kind}:{$maker}:{$event}"] ??= [$kind, $at, $maker, $line];
                }
            }
            foreach ($events as $key => [$kind, $at, $maker, $item]) {
                if (! $allTopics && ! in_array($kind, ['reminder', 'ready', 'packing'], true)) {
                    continue;
                }
                [$topic, $body] = self::UPDATES[$kind];
                $link = match ($kind) {
                    'reminder' => route('marketplace.public.account.order', $order->id).'#market-pickup-'.$item->id,
                    'ready' => CustomerOrders::pickupUrl($order->id, $item->id),
                    'packing' => 'https://'.config('marketplace.host').'/maker/'.$maker.'?tab=orders&detail=line-'.$item->id,
                    default => null,
                };
                if ($link !== null) {
                    $body .= "\n".Str::replaceStart('http://', 'https://', $link);
                }
                foreach ($this->recipients($order, $maker, $at) as $id) {
                    $this->texts->send($id, $topic, $key, $body, $at);
                }
            }
        }
    }

    // A market edit pauses normal fulfillment. Only its exact recorded notices may cross that hold.
    private function heldPickupChanges(DateTimeInterface $since): void
    {
        $edits = Audit::selectRaw('MAX(id)')->where('action', 'market.saved')
            ->whereBetween('created_at', [$since, now()])->groupBy('subject_id');
        foreach (Audit::whereIn('id', $edits)->lazyById(100) as $edit) {
            $market = Market::whereNull('superseded_by_market_id')->whereNotNull('pickup_location_id')
                ->whereIn('status', ['published', 'cancelled'])->where('ends_at', '>', now())->find($edit->subject_id);
            if (! $market || $market->status !== ($edit->details['status'] ?? null)) {
                continue;
            }

            // Share the RSVP/roster delivery key even if the pickup sweep runs first.
            $version = MarketChangeAlerts::version($market);
            $watch = Operation::where('kind', 'mm_role_text_schedule')->where('subject_id', $market->id)->first()?->payload;
            $key = ($watch['version'] ?? null) === $version && ! empty($watch['changed_at'])
                ? 'market-change-'.$market->id.'-'.$watch['revision'] : 'pickup-change-'.$market->id.'-'.$edit->id;
            $cancelled = $market->status === 'cancelled';
            $lines = EventPickupLine::where('market_id', $market->id)->whereNotIn('status', [...EventPickupLine::PAID_SHIPPING_STATUSES, 'collected', 'refunded'])
                ->whereNull('collected_at')->whereHas('line', fn ($q) => $q->whereNull('fulfilled_at')
                ->where('fulfillment_status', '!=', 'fulfilled')->whereColumn('refunded_quantity', '<', 'quantity'))
                ->whereHas('line.order', fn ($q) => $q->where('group_key', 'pickup:'.$market->pickup_location_id)
                    ->where('status', 'paid')->where('test_mode', false)->where('review_required', true)->whereIn('review_reason', Order::PICKUP_HOLDS));
            foreach ($lines->with('line.order')->lazyById(50, 'order_line_id') as $pickup) {
                $line = $pickup->line;
                $order = $line->order;
                if (! $order->heldForPickupChange()) {
                    continue;
                }
                foreach ($this->pickupNoticeRecipients($edit, $line) as $id => $page) {
                    if ($this->hasMarketChangeText($id, $edit, $version)) {
                        continue;
                    }
                    $body = $cancelled ? 'A pickup market was cancelled.' : 'A pickup market changed time or location.';
                    $this->texts->send($id, $cancelled ? 'cancellations' : 'pickups', $key, $body.' Check '.$page.' for next steps.', $edit->created_at);
                }
            }
        }
    }

    private function pickupNoticeRecipients(Audit $edit, OrderLine $line): iterable
    {
        $event = 'market-change:'.$edit->id;
        $targets = [
            ['pickup_option', $event.':'.$line->id, null, 'Your orders'],
            ['maker_pickup_arrangement', $line->id.':'.$event, $line->maker_id, 'Maker orders'],
        ];
        foreach ($targets as [$kind, $source, $maker, $page]) {
            foreach ($this->recipients($line->order, $maker, $edit->created_at) as $id) {
                $notice = DB::table('marketplace_customer_notifications')->where('identity_id', $id)
                    ->where('kind', $kind)->where('maker_id', $maker)->where('subject_id', $maker ?? $line->order_id)
                    ->where('event_key', hash('sha256', $kind.':'.$source))->exists();
                if ($notice) {
                    yield $id => $page;
                }
            }
        }
    }

    private function hasMarketChangeText(int $id, Audit $edit, string $version): bool
    {
        return DB::table('marketplace_saved_events')->where('identity_id', $id)->where('market_id', $edit->subject_id)
            ->whereNotNull('sms_change_watch')->exists()
            || DB::table('marketplace_alert_deliveries')->where('identity_id', $id)->where('created_at', '>=', $edit->created_at)
                ->where('delivery_key', 'like', 'change:'.$edit->subject_id.':sms:'.$version.':%')->exists();
    }

    private function recipients(Order $order, ?int $maker, DateTimeInterface $at): iterable
    {
        if ($maker) {
            return Membership::where('maker_id', $maker)->where('active', true)->where('role', 'owner')
                ->where('updated_at', '<=', $at)->whereHas('identity', fn ($q) => $q->where('active', true))
                ->whereHas('maker', fn ($q) => $q->where('status', 'approved'))->distinct()->pluck('identity_id');
        }

        // Guest checkouts can match by verified account email. A conflicting recorded member never matches.
        $email = strtolower(trim((string) ($order->customer['email'] ?? '')));
        $buyer = $email === '' ? null : Identity::where('active', true)->where('email', $email)->first();

        return $buyer && Order::forBuyer($buyer)->whereKey($order->id)->exists() ? [$buyer->id] : [];
    }

    private function milestones(Order $order, OrderLine $line, DateTimeInterface $since): iterable
    {
        if ($line->refunded_quantity >= $line->quantity) {
            // A failed checkout, pending refund, partial refund or return is not a cancellation.
            if (! $line->fulfilled_at && $line->fulfillment_status !== 'fulfilled') {
                $refund = LedgerEntry::where('order_line_id', $line->id)->where('maker_id', $line->maker_id)
                    ->where('kind', 'refund')->where('created_at', '>=', $since)->latest('id')->first();
                if ($refund) {
                    yield ['cancelled', $refund->created_at, null];
                    yield ['stop_packing', $refund->created_at, $line->maker_id];
                }
            }

            return;
        }

        $pickup = $line->eventPickup;
        $shipping = $order->group_key === 'shipping' || in_array($pickup?->status, EventPickupLine::PAID_SHIPPING_STATUSES, true);
        if (! $shipping && ! str_starts_with($order->group_key, 'pickup:')) {
            return;
        }
        if ($line->fulfilled_at && $line->fulfillment_status === 'fulfilled') {
            if (! $shipping) {
                if (! $pickup || $pickup->status === 'collected') {
                    yield ['collected', $line->fulfilled_at, null];
                }

                return;
            }
            $tracking = collect($order->fulfillment_details['fedex_tracking'][$line->id] ?? []);
            $delivered = $tracking->where('status', 'delivered')->pluck('number')->filter();
            if ($delivered->isNotEmpty()) {
                $labels = Operation::where('kind', MarketplaceLabels::KIND)->where('subject_id', $line->id)
                    ->where('status', 'delivered')->get();
                foreach ($labels as $label) {
                    if (($label->result['status'] ?? '') === 'delivered' && $delivered->containsStrict($label->result['tracking'] ?? null)) {
                        $proof = Audit::where('action', MarketplaceLabels::DELIVERY_CONFIRMED)->where('subject_id', $label->id)->oldest('id')->first();
                        yield ['delivered', $proof?->created_at, null, $label->id];
                    }
                }
            }
            if ($tracking->isEmpty() || $delivered->count() !== $tracking->count()) {
                yield ['shipped', $line->fulfilled_at, null];
            }

            return;
        }
        if ($line->fulfilled_at || ($pickup && ! $shipping && $pickup->resolve_at->isPast())) {
            return;
        }

        if ($pickup && ! $shipping) {
            if (in_array($pickup->status, ['alternative_requested', 'shipping_requested'], true)) {
                $request = $pickup->private_details['shipping_key'] ?? null;
                if ($request) {
                    yield ['request', $this->noticeTime('maker_pickup_arrangement', $line->id.':'.$request, $line->maker_id), $line->maker_id];
                }

                return;
            }
            if (in_array($pickup->status, ['alternative_offered', 'shipping_offered'], true)) {
                $event = $line->id.':'.$pickup->status.':'.$pickup->updated_at->timestamp;
                yield ['offer', $this->noticeTime('pickup_option', $event, $order->id), null];

                return;
            }
            if (! in_array($pickup->status, EventPickupLine::HANDOFF_STATUSES, true)) {
                return;
            }
        }
        if (! $shipping) {
            $change = Audit::where('action', 'order.pickup_updated')->where('subject_id', $order->id)->where('created_at', '>=', $since)->latest('id')->first();
            if ($change) {
                yield ['instructions', $change->created_at, null];
                yield ['shop_instructions', $change->created_at, $line->maker_id];

                return;
            }
        }
        $reminder = ! $shipping && $pickup?->reminder_at?->between($since, now());
        if ($reminder && $pickup->status !== 'alternative_confirmed' && ! EventBooths::marketReminderDue($order, $line, $pickup)) {
            return;
        }
        if (! $shipping && $line->fulfillment_status === 'ready') {
            // Use the immutable ready notification rather than a later edit to an already ready line.
            $at = $this->noticeTime('pickup_ready', (string) $line->id, $order->id);
            if ($at && $at->gte($since)) {
                yield ['ready', $at, null];
            } elseif ($reminder) {
                yield ['reminder', $pickup->reminder_at, null];
            }
        } elseif ($line->fulfillment_status === 'unfulfilled') {
            if ($reminder) {
                yield ['reminder', $pickup->reminder_at, null];
                yield ['packing', $pickup->reminder_at, $line->maker_id];
            } else {
                yield [$shipping ? 'shipping_order' : 'pickup_order', $order->created_at, null];
                yield [$shipping ? 'pack_shipping' : 'pack_pickup', $order->created_at, $line->maker_id];
            }
        }
    }

    private function noticeTime(string $kind, string $event, int $subject): ?Carbon
    {
        $at = DB::table('marketplace_customer_notifications')->where('subject_id', $subject)
            ->where('kind', $kind)->where('event_key', hash('sha256', $kind.':'.$event))->value('created_at');

        return $at ? Carbon::parse($at) : null;
    }
}
