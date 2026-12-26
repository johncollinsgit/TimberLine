<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Compare the accepted pickup terms, never the current offer. No provider calls or refunds in this transaction. */
final class PickupDisruptions
{
    public function __construct(private MarketplaceNotifications $notifications) {}

    private function pending(Market $market, bool $lock): Collection
    {
        if (! $market->pickup_location_id) {
            return collect();
        }
        $orders = fn ($q) => $q->where('group_key', 'pickup:'.$market->pickup_location_id)->whereIn('status', ['paid', 'partially_refunded']);
        $pickups = fn ($q) => $q->where('market_id', $market->id)
            ->whereNull('collected_at')->whereNull('refund_key')
            ->whereNotIn('status', ['alternative_confirmed', 'shipping_accepted', 'collecting', 'collected', 'refund_due', 'refunded', ...EventPickupLine::PAID_SHIPPING_STATUSES]);
        $locked = fn ($q) => $q->when($lock, fn ($query) => $query->lockForUpdate());

        // Legacy pickup lines have no event row. Preserve their manual review path.
        return OrderLine::whereNull('fulfilled_at')->where('fulfillment_status', '!=', 'fulfilled')
            ->whereColumn('refunded_quantity', '<', 'quantity')
            ->whereHas('order', $orders)->where(fn ($q) => $q->whereDoesntHave('eventPickup')->orWhereHas('eventPickup', $pickups))
            ->with(['eventPickup' => $locked, 'order' => $locked, 'maker'])->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()
            ->filter(fn ($line) => empty($line->order->fulfillment_details['pickup']));
    }

    public function preview(Market $market): array
    {
        $lock = DB::transactionLevel() > 0;
        $lines = $this->pending($market, $lock);
        $booths = VendorAccount::where('market_id', $market->id)->where('paid_cents', '>', 0)
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $version = [
            $lines->map(fn ($line) => [$line->id, $line->order_id, $line->quantity, $line->refunded_quantity,
                $line->order->review_reason, $line->eventPickup?->getRawOriginal()]),
            $booths->map(fn ($seat) => [$seat->id, $seat->revision, $seat->paid_cents, $seat->getRawOriginal('details')]),
        ];

        return ['orders' => $lines->pluck('order_id')->unique()->count(), 'booths' => $booths->count(),
            'revision' => hash('sha256', json_encode($version, JSON_THROW_ON_ERROR))];
    }

    /** Called only after the signed preview is rechecked under the same market lock. */
    public function cancel(Market $market, Identity $identity): void
    {
        abort_unless(DB::transactionLevel() && $market->status === 'published' && ! $market->superseded_by_market_id
            && app(MarketSeries::class)->canCancel($identity, $market), 403);
        $before = $market->only(['starts_at', 'ends_at', 'address', 'status']);
        $market->update(['status' => 'cancelled']);
        if ($market->pickup_location_id) {
            PickupLocation::whereKey($market->pickup_location_id)->update(['active' => false]);
        }
        // Preserve the market.saved key consumed by the existing pickup-text sender.
        $audit = Audit::create(['identity_id' => $identity->id, 'action' => 'market.saved', 'subject_id' => $market->id,
            'details' => ['status' => 'cancelled']]);
        $this->changed($market, $audit, $before);
    }

    /** A longer opening window on the same date can still honor every minute the customer booked. */
    public function honors(Market $market, array $terms): bool
    {
        if ($market->status !== 'published' || $market->superseded_by_market_id
            || ($terms['address'] ?? null) !== $market->address || empty($terms['starts_at']) || empty($terms['ends_at'])) {
            return false;
        }
        $start = Carbon::parse($terms['starts_at']);
        $end = Carbon::parse($terms['ends_at']);

        return $start->lt($end) && $market->starts_at->lte($start) && $market->ends_at->gte($end)
            && $market->starts_at->timezone($market->timezone)->toDateString() === $start->timezone($terms['timezone'] ?? $market->timezone)->toDateString();
    }

    public function changed(Market $market, Audit $audit, array $before, bool $moved = false, bool $disabled = false): void
    {
        if (! $before || (! $disabled && ! $moved && $before == $market->only(['starts_at', 'ends_at', 'address', 'status']))) {
            return;
        }
        if ($before['status'] === 'published') {
            $this->notifications->marketDetailsChanged($market, $audit->id);
        }
        $cancelled = $market->status === 'cancelled';
        if ($cancelled && $before['status'] !== 'cancelled') {
            app(BoothCancellation::class)->record($market);
        }
        if ($cancelled && $before['status'] === 'cancelled') {
            return;
        }
        $message = $cancelled ? 'This pickup market was cancelled.' : 'The details of your pickup market changed.';
        foreach ($this->pending($market, true) as $line) {
            $order = $line->order;
            $pickup = $line->eventPickup;
            if (isset($pickup?->private_details['cancelled_at'])) {
                continue;
            }
            $affected = $cancelled || $disabled || $moved || ! $this->honors($market, $pickup?->terms ?? $before);
            if ($affected && ! $order->review_required) {
                $order->update(['review_required' => true, 'review_reason' => Order::PICKUP_CHANGED]);
            }
            if (! $pickup) {
                continue;
            }
            if ($affected) {
                $this->mark($market, $pickup, $order);
            }
            $summary = $affected ? $message.' Open your order to review the pickup.' : 'Market hours changed. Your pickup is unchanged.';
            $this->notifications->pickupOrderNotice($line, 'pickup_option', 'market-change:'.$audit->id.':'.$line->id,
                Str::limit($market->name, 125).' · '.$summary);
            if ($affected && $order->heldForPickupChange()) {
                $this->notifications->makerPickupArrangement($line, 'market-change:'.$audit->id, $message.' Review the paid pickup in your orders.');
            }
        }
    }

    private function mark(Market $market, EventPickupLine $pickup, Order $order): void
    {
        $details = $pickup->private_details ?? [];
        $now = now()->utc();
        $details['change_at'] = $now->toIso8601String();
        $details['changed_event'] = $market->only(['address', 'timezone', 'status']) + [
            'starts_at' => $market->starts_at->toIso8601String(), 'ends_at' => $market->ends_at->toIso8601String(),
        ];
        if ($market->status === 'cancelled') {
            $details['cancelled_at'] = $now->toIso8601String();
            $kind = $pickup->terms['kind'] ?? null;
            $custom = in_array($kind, ['perishable', 'personalized'], true);
            $protected = $custom && (isset($details['work_started_at']) || isset($details['work_completed_at']));
            if (($custom || $kind === 'resellable') && ! $protected && ! isset($details['dispute']) && $order->heldForPickupChange()) {
                $deadline = $custom ? $now : $now->copy()->addHours(48);
                $details['refund_at'] = $deadline->toIso8601String();
                $pickup->resolve_at = $deadline;
            }
        }
        $pickup->private_details = $details;
        $pickup->save();
    }
}
