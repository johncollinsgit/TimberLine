<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\OrderLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventPickupSettlement
{
    public function register(OrderLine $line, array $snapshot): void
    {
        if (($terms = $snapshot['pickup_terms'] ?? null) === null) {
            return;
        }
        $gross = $line->unit_price_cents * $line->quantity;
        $net = max(0, $gross - $line->discount_cents);
        $platformCommission = $snapshot['fees']['marketplace_cents'] ?? ($gross - $line->makerTotalCents());
        // Checkouts predating policy snapshots promised a 2% organizer share.
        $rewardBps = $snapshot['pickup_reward_bps'] ?? 200;
        $organizer = min(intdiv($net * $rewardBps + 5000, 10000), max(0, $platformCommission - $line->discount_cents));
        $pickup = EventPickupLine::firstOrCreate(['order_line_id' => $line->id], [
            'market_id' => $terms['market_id'], 'organizer_assignment_id' => $terms['organizer_assignment_id'],
            'organizer_identity_id' => $terms['organizer_identity_id'], 'status' => 'reserved', 'terms' => [...$terms, 'pickup_reward_bps' => $rewardBps, 'organizer_total_cents' => $organizer],
            'reminder_at' => Carbon::parse($terms['starts_at'])->subDay(), 'resolve_at' => Carbon::parse($terms['ends_at'])->addHours($terms['policy']['hours'] ?? 48),
        ]);
        $selection = $snapshot['booth_at_selection'] ?? $terms['booth_at_selection'] ?? null;
        if ($pickup->wasRecentlyCreated && is_string($selection)) {
            DB::afterCommit(fn () => app(EventBoothChanges::class)->afterRegistration($line->id, $pickup->market_id, $selection));
        }
    }

    public function beginCollection(OrderLine $line, array $data, string $uuid): void
    {
        DB::transaction(function () use ($line, $data, $uuid): void {
            $record = EventPickupLine::lockForUpdate()->find($line->id);
            if (! $record) {
                return;
            }
            $details = $record->private_details ?? [];
            if ($record->status === 'collecting' && ($details['handoff_key'] ?? null) === $uuid) {
                return;
            }
            abort_if(($details['dispute']['status'] ?? null) === 'open', 409, 'Wait for the marketplace team to review this pickup before handing it over.');
            abort_unless(in_array($record->status, EventPickupLine::HANDOFF_STATUSES, true) && $record->resolve_at->isFuture(), 409, 'This pickup is being resolved. Check its current instructions.');
            $collector = trim((string) ($data['collector_name'] ?? ''));
            abort_unless($collector !== '' && mb_strlen($collector) <= 120 && ! empty($data['maker_identity_id']), 422, 'Record the name of the person presenting the pickup code.');
            $record->update(['status' => 'collecting', 'collected_by' => $data['maker_identity_id'],
                'private_details' => [...$details, 'collector' => $collector, 'handoff_key' => $uuid, 'method' => $data['pickup_method'] ?? 'code']]);
        });
    }

    public function sync(OrderLine $line): void
    {
        DB::transaction(function () use ($line): void {
            $line = OrderLine::lockForUpdate()->findOrFail($line->id);
            $record = EventPickupLine::lockForUpdate()->find($line->id);
            if (! $record) {
                return;
            }
            if ($line->fulfilled_at && $record->status === 'collecting') {
                $record->update(['status' => 'collected', 'collected_at' => $line->fulfilled_at]);
            }
            if ($line->fulfilled_at && $record->status === 'shipping_paid') {
                $record->update(['status' => 'shipped']);
            }
            if ($line->refunded_quantity >= $line->quantity && $record->status !== 'refunded') {
                $record->update(['status' => 'refunded']);
                app(MarketplaceNotifications::class)->pickupOrderNotice($line, 'pickup_option', $line->id.':pickup_refunded', 'Your event pickup refund was confirmed on the original payment method.');
            }
            $order = $line->order;
            if (! $record->collected_at || $order->test_mode || app(MarketplaceOrders::class)->financialReviewPending($order)) {
                return;
            }
            $earned = (int) $record->terms['organizer_total_cents'];
            $kept = max(0, $line->quantity - $line->refunded_quantity);
            $target = $earned - intdiv($earned * $line->refunded_quantity, $line->quantity);
            $delta = $target - $record->organizer_accrued_cents;
            if (! $delta) {
                return;
            }
            if ($delta > 0) {
                $verified = MarketOrganizer::where('market_id', $record->market_id)->where('identity_id', $record->organizer_identity_id)
                    ->whereHas('market', fn ($market) => $market->whereIn('status', ['published', 'completed']))
                    ->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true))->whereKey($record->organizer_assignment_id)->exists();
                if (! $verified) {
                    return;
                }
            }
            DB::table('marketplace_pickup_organizer_entries')->insert(['order_line_id' => $line->id, 'identity_id' => $record->organizer_identity_id,
                'retained_quantity' => $kept, 'amount_cents' => $delta, 'created_at' => now()]);
            $record->update(['organizer_accrued_cents' => $target]);
        }, 3);
    }

    /** A cancelled event is never a no-show. Never release a financial hold to process it. */
    public function cancelled(int $id, MarketplaceFulfillment $fulfillment): void
    {
        $record = DB::transaction(function () use ($id) {
            $line = OrderLine::lockForUpdate()->findOrFail($id);
            $pickup = EventPickupLine::lockForUpdate()->findOrFail($id);
            $order = $line->order()->lockForUpdate()->firstOrFail();
            $pickup->setRelation('line', $line->setRelation('order', $order));
            $deadline = $pickup->cancellationDeadline();
            if (! $deadline || $deadline->isFuture() || ! $order->heldForPickupChange()
                || $order->review_reason !== \App\Models\Marketplace\Order::PICKUP_CHANGED
                || ! in_array($order->status, ['paid', 'partially_refunded'], true)
                || ! $pickup->market()->where('status', 'cancelled')->exists()) {
                return null;
            }
            $kind = $pickup->terms['kind'] ?? null;
            if ($kind !== 'resellable' && (! in_array($kind, ['perishable', 'personalized'], true)
                || isset($pickup->private_details['work_started_at']) || isset($pickup->private_details['work_completed_at']))) {
                return null;
            }
            // Evaluate non-pickup holds without changing the actual order's review state.
            $financial = clone $order;
            $financial->review_required = false;
            if (app(MarketplaceOrders::class)->financialReviewPending($financial)) {
                return null;
            }
            if ($order->provider !== 'stripe' || (! $order->test_mode && ! config('marketplace.cancelled_pickup_auto_refunds'))) {
                $pickup->update(['status' => 'refund_review']);

                return null;
            }
            $pickup->update(['status' => 'refund_due', 'refund_key' => $pickup->refund_key ?? (string) Str::uuid()]);

            return $pickup;
        }, 3);
        if (! $record) {
            return;
        }
        $line = $record->line;
        $units = $line->quantity - $line->refunded_quantity;
        $preview = $fulfillment->refundPreview($line, $units, 0);
        $fulfillment->refund($line, $units, 0, $preview['amount_cents'], $record->refund_key, null);
        $this->sync($line->fresh());
    }

    public function noShow(int $id, MarketplaceFulfillment $fulfillment): void
    {
        $record = DB::transaction(function () use ($id) {
            $record = EventPickupLine::lockForUpdate()->findOrFail($id);
            $line = $record->line;
            if (! in_array($record->status, ['reserved', 'alternative_requested', 'alternative_offered', 'alternative_confirmed', 'shipping_requested', 'refund_due'], true)
                || isset($record->private_details['cancelled_at']) || isset($record->private_details['dispute'])
                || $record->resolve_at->isFuture() || $line->fulfilled_at || $line->order->review_required) {
                return null;
            }
            if ($record->terms['kind'] !== 'resellable') {
                $record->update(['status' => 'maker_review']);

                return null;
            }
            $details = $record->private_details ?? [];
            $record->update(['status' => 'refund_due', 'refund_key' => $record->refund_key ?? (string) Str::uuid(),
                'private_details' => [...$details, 'no_show_units' => $details['no_show_units'] ?? max(0, $line->quantity - $line->refunded_quantity)]]);

            return $record;
        });
        if (! $record) {
            return;
        }
        $line = $record->line;
        $quantity = $line->quantity - $line->refunded_quantity;
        if ($quantity > 0 && ! app(MarketplaceOrders::class)->providerWorkPending($line->order)) {
            $preview = $fulfillment->refundPreview($line, $quantity, 0);
            $fulfillment->refund($line, $quantity, 0, $preview['amount_cents'], $record->refund_key, null);
        }
        $this->sync($line->fresh());
    }
}
