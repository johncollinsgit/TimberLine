<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\OrderLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Changes use the pickup lock. Private notes are encrypted separately from the staff decision. */
final class EventPickupReview
{
    public const QUEUE = 'mm_pickup_review';

    public function __construct(private MarketplaceNotifications $notices) {}

    private static function pending(EventPickupLine $pickup): bool
    {
        $line = $pickup->line;

        return ! $line->fulfilled_at && ! $line->fullyRefunded() && ! $pickup->collected_at && ! $pickup->refund_key
            && ! in_array($pickup->status, ['collected', 'collecting', 'refunded', 'refund_due', ...EventPickupLine::PAID_SHIPPING_STATUSES], true)
            && in_array($line->order->status, ['paid', 'partially_refunded'], true);
    }

    public static function canWork(EventPickupLine $pickup): bool
    {
        $terms = $pickup->terms;
        $details = $pickup->private_details;

        return in_array($terms['kind'] ?? '', ['personalized', 'perishable'], true)
            && filled($terms['terms'] ?? null) && filled($terms['agreement'] ?? null)
            && ! empty($terms['agreed_by']) && ! empty($terms['ask_id'])
            && (int) ($pickup->line->order->identity_id ?? $terms['agreed_by']) === (int) $terms['agreed_by']
            && ! isset($details['work_completed_at']) && ! isset($details['cancelled_at']) && ! isset($details['dispute'])
            && $pickup->status === 'reserved' && ! $pickup->line->order->review_required && self::pending($pickup)
            && $pickup->market?->status === 'published' && ! $pickup->market->superseded_by_market_id
            && $pickup->market->ends_at?->isFuture();
    }

    public static function canReview(EventPickupLine $pickup): bool
    {
        $details = $pickup->private_details;

        return self::pending($pickup) && ($details['dispute']['status'] ?? null) !== 'resolved'
            && (isset($details['cancelled_at']) || $pickup->line->order->heldForPickupChange()
                || in_array($pickup->status, ['alternative_requested', 'alternative_offered', 'alternative_confirmed'], true));
    }

    private function locked(int $line, ?Identity $viewer = null, ?int $makerId = null): EventPickupLine
    {
        $row = OrderLine::whereKey($line)->when($makerId !== null, fn ($q) => $q->where('maker_id', $makerId))
            ->lockForUpdate()->firstOrFail();
        $pickup = EventPickupLine::lockForUpdate()->findOrFail($line);
        $order = $row->order()->lockForUpdate()->firstOrFail();
        if ($viewer) {
            if ($makerId === null) {
                abort_unless($row->order()->forBuyer($viewer)->exists()
                    && (int) ($pickup->terms['agreed_by'] ?? $viewer->id) === (int) $viewer->id, 404);
            } else {
                abort_unless(Membership::where(['maker_id' => $makerId, 'identity_id' => $viewer->id,
                    'role' => 'owner', 'active' => true])->whereHas('maker', fn ($q) => $q->where('status', 'approved'))
                    ->lockForUpdate()->first(), 403);
            }
        }
        $pickup->setRelation('line', $row->setRelation('order', $order));

        return $pickup;
    }

    public function work(Identity $viewer, int $makerId, int $line, string $action): void
    {
        DB::transaction(function () use ($viewer, $makerId, $line, $action) {
            // Cancellation locks the event before loading its order lines. Use the same ordering here.
            $market = Market::lockForUpdate()->findOrFail(EventPickupLine::findOrFail($line)->market_id);
            $pickup = $this->locked($line, $viewer, $makerId);
            abort_unless((int) $pickup->market_id === (int) $market->id, 409);
            $details = $pickup->private_details ?? [];
            $key = $action === 'start' ? 'work_started' : 'work_completed';
            if (isset($details[$key.'_at'])) {
                return;
            }

            $pickup->setRelation('market', $market);
            abort_unless(self::canWork($pickup) && ! app(MarketNotices::class)->cancelled($market)
                && ($action === 'start' || isset($details['work_started_at'])), 409, 'This item is no longer eligible. Refresh the order.');
            $details[$key.'_at'] = now()->utc()->toIso8601String();
            $details[$key.'_by'] = $viewer->id;
            $pickup->update(['private_details' => $details]);
            $this->notices->pickupOrderNotice($pickup->line, 'pickup_option', $line.':'.$key,
                $action === 'start' ? 'Your maker started work on a pickup item.' : 'Your maker marked a pickup item complete.');
        }, 3);
    }

    public static function messages(EventPickupLine $pickup): array
    {
        return Operation::where(['kind' => self::QUEUE, 'subject_id' => $pickup->order_line_id])->first()?->payload['messages'] ?? [];
    }

    public function submit(Identity $viewer, ?int $makerId, int $line, string $message, int $revision): void
    {
        DB::transaction(function () use ($viewer, $makerId, $line, $message, $revision) {
            $pickup = $this->locked($line, $viewer, $makerId);
            $details = $pickup->private_details ?? [];
            $role = $makerId ? 'maker' : 'shopper';
            $case = $details['dispute'] ?? ['status' => 'open', 'opened_at' => now()->utc()->toIso8601String()];
            // Keep long private messages in the encrypted queue payload. Pickup details are a bounded TEXT field.
            $queue = Operation::firstOrNew(['kind' => self::QUEUE, 'subject_id' => $line], [
                'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/pickup-review/'.$line)->toString(),
                'status' => 'open',
            ]);
            $messages = $queue->payload['messages'] ?? [];
            if (isset($messages[$revision]) && $messages[$revision]['identity_id'] === $viewer->id
                && $messages[$revision]['role'] === $role && $messages[$revision]['text'] === $message) {
                return;
            }
            abort_unless(self::canReview($pickup) && count($messages) === $revision, 409, 'This review changed. Refresh the order.');
            $messages[] = ['at' => now()->utc()->toIso8601String(), 'identity_id' => $viewer->id,
                'role' => $role, 'text' => $message];
            $queue->fill(['payload' => ['messages' => $messages]])->save();
            $case['revision'] = count($messages);
            $pickup->update(['private_details' => [...$details, 'dispute' => $case]]);
            $notice = 'A pickup arrangement is under review. You can share a private note.';
            if ($makerId) {
                $this->notices->pickupOrderNotice($pickup->line, 'pickup_option', $line.':review:'.$revision, $notice);
            } else {
                $this->notices->makerPickupArrangement($pickup->line, 'review:'.$revision, $notice);
            }
        }, 3);
    }

    public function decide(User $staff, int $line, string $choice, string $note, int $revision): void
    {
        abort_unless(app(MarketplaceAccess::class)->operator($staff), 403);
        DB::transaction(function () use ($staff, $line, $choice, $note, $revision) {
            $pickup = $this->locked($line);
            $details = $pickup->private_details;
            $case = $details['dispute'] ?? abort(404);
            if ($case['status'] === 'resolved' && $case['decision'] === $choice && $case['decision_note'] === $note) {
                return;
            }
            abort_unless($case['status'] === 'open' && $case['revision'] === $revision,
                409, 'Review the latest notes before deciding.');
            $queue = Operation::where(['kind' => self::QUEUE, 'subject_id' => $line, 'status' => 'open'])->lockForUpdate()->sole();
            $details['dispute'] = [...$case, 'status' => 'resolved', 'decision' => $choice,
                'decided_by' => $staff->id, 'decided_at' => now()->utc()->toIso8601String(), 'decision_note' => $note];
            // Preserve all holds, provider state, accepted quotes and any concurrent refund or fulfillment.
            $pickup->update(['private_details' => $details]);
            $queue->update(['status' => 'resolved', 'actor_user_id' => $staff->id]);
            Audit::create(['action' => 'pickup.review_decided', 'actor_user_id' => $staff->id, 'subject_id' => $line,
                'details' => ['decision' => $choice]]);
            $notice = $choice === 'refund' ? 'Pickup reviewed. The team will check the refund amount and original payment.'
                : 'Pickup reviewed. Check your order for the next steps to arrange another pickup.';
            $this->notices->pickupOrderNotice($pickup->line, 'pickup_option', $line.':review:decision', $notice);
            $this->notices->makerPickupArrangement($pickup->line, 'review:decision', $notice);
        }, 3);
    }
}
