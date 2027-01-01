<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Allocation;
use App\Models\Trajectory\AllocationDetail;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Household opt-in. Never accept an evidence map or reviewed suggestion IDs from a web request. */
class HouseholdReviewService
{
    public function activate(User $owner, Space $space, array $notes = []): void
    {
        DB::transaction(function () use ($owner, $space, $notes) {
            $locked = Space::lockForUpdate()->findOrFail($space->id);
            app(FinanceAccess::class)->authorize($owner, $locked);
            abort_unless($locked->kind === 'household' && $locked->owner_user_id === $owner->id, 403);
            abort_if(CategoryMemory::enabled($locked), 409, 'Automation is already running.');
            $locked->update(['settings' => [...($locked->settings ?? []), 'smart_review_owner' => $owner->id]]);
            Event::create(['space_id' => $locked->id, 'actor_id' => $owner->id, 'action' => 'review_setup', 'after' => ['notes' => $notes]]);
            $space->refresh();
        });
    }

    /** Keys are transaction IDs, values are the exact versions the caller inspected. */
    public function run(User $owner, Space $space, array $versions, array $evidence = [], bool $incoming = false): array
    {
        return DB::transaction(function () use ($owner, $space, $versions, $evidence, $incoming) {
            $space = Space::lockForUpdate()->findOrFail($space->id);
            app(FinanceAccess::class)->authorize($owner, $space);
            abort_unless(CategoryMemory::enabled($space) && $space->owner_user_id === $owner->id, 403);
            $open = Transaction::whereSpaceId($space->id)->where('reviewed', false)->where('pending', false)->where('removed', false)
                ->whereDate('posted_on', '<=', now($space->timezone)->toDateString())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $target = $open->filter(fn ($t) => ($versions[$t->id] ?? null) === $t->version);
            if ($target->isEmpty()) {
                return [];
            }
            $records = Record::whereSpaceId($space->id)->where('active', true)->whereIn('kind', [
                'medical_payment', 'medical_share', 'medical_membership', 'tax_remittance', 'bill_observation', 'metal', 'receipt', 'rule', 'recurring', 'debt',
            ])->get();
            $safe = $this->eligible($space, $open, $records);
            // Eloquent only() reindexes rows. Pair eligibility must remain keyed by transaction ID.
            $target = $target->filter(fn ($tx) => $safe->has($tx->id));
            $applied = $this->pairs($owner, $space, $target, $incoming ? $safe : $target, $open);
            $patterns = app(CategoryMemory::class)->patterns($space);
            $categories = app(WorkspaceService::class)->categories($space);
            foreach ($target->except(array_keys($applied)) as $tx) {
                $choice = $this->choice($tx, $records, $patterns, $evidence[$tx->id] ?? null);
                if (! $choice || ! in_array($choice['category'], $categories, true)) {
                    continue;
                }
                app(LedgerService::class)->classify($owner, $space, $tx, [
                    ...$tx->only(['version', 'face_punched', 'bullshit_spending']),
                    'category' => $choice['category'], 'flow' => $choice['flow'] ?? $tx->flow,
                ], automatic: $choice);
                $applied[$tx->id] = $choice['flow'] ?? $tx->flow;
            }

            return $applied;
        }, 3);
    }

    private function eligible(Space $space, Collection $open, Collection $records): Collection
    {
        $ids = $open->keys();
        $allocation = Allocation::whereIntegerInRaw('transaction_id', $ids)->get()->groupBy('transaction_id');
        $protected = $records->whereNotIn('kind', ['rule', 'recurring', 'receipt', 'debt'])->pluck('data.transaction_id')->filter()->flip();
        if (app(AttributionService::class)->available()) {
            $protected = $protected->union(AllocationDetail::whereIntegerInRaw('transaction_id', $ids)->where('active', true)->pluck('transaction_id')->flip());
        }
        // Replaying an import must never undo a person's decision to unmatch or undo.
        $history = Event::whereSpaceId($space->id)->whereIntegerInRaw('record_id', $ids)
            ->whereIn('action', ['review_decision', 'reconcile', 'undo_reconcile', 'undo_classify', 'split', 'split_source_changed'])->pluck('record_id')->flip();

        return $open->filter(function ($tx) use ($allocation, $protected, $history, $space) {
            $parts = $allocation->get($tx->id);

            return ! $protected->has($tx->id) && ! $history->has($tx->id) && $parts?->count() === 1
                && $parts->first()->space_id === $space->id && $parts->first()->amount_cents === $tx->amount_cents
                && ! $tx->face_punched && ! $tx->bullshit_spending && $tx->amount_cents !== 0
                && ! in_array($tx->category, ['taxes', 'tax_penalties', 'tax_fees'], true)
                && in_array($tx->flow, ['expense', 'refund', 'card_payment', 'transfer', 'unclassified_deposit'], true);
        });
    }

    private function movement(Transaction $tx): ?string
    {
        if ($tx->flow === 'card_payment' && ! empty($tx->source['bank_card_payment'])) {
            return 'card_payment';
        }
        if (! in_array($tx->flow, ['transfer', 'expense', 'unclassified_deposit'], true)) {
            return null;
        }
        $description = $tx->source['original']['Original Statement'] ?? $tx->merchant;
        if (! preg_match('/\b(?:funds transfer|internal transfer|transfer (?:to|from) (?:checking|savings)|webxfr)\b/i', $description)) {
            return null;
        }
        if (preg_match('/\b(DB|CR)\b/i', $description, $m) && (strtoupper($m[1]) === 'DB') !== ($tx->amount_cents < 0)) {
            return null;
        }

        return 'transfer';
    }

    private function pairs(User $owner, Space $space, Collection $target, Collection $safe, Collection $open): array
    {
        $accounts = Account::whereSpaceId($space->id)->get()->keyBy('id');
        $markers = $open->map(fn ($tx) => $this->movement($tx));
        $byAmount = $open->filter(fn ($tx) => $markers[$tx->id])->groupBy('amount_cents');
        $matches = function ($a) use ($byAmount, $accounts, $markers) {
            $ac = $accounts->get($a->account_id);

            return $byAmount->get(-$a->amount_cents, collect())->filter(function ($b) use ($a, $ac, $accounts, $markers) {
                $bc = $accounts->get($b->account_id);

                return $markers[$a->id] === $markers[$b->id] && $ac?->currency && $bc?->currency === $ac->currency
                    && $a->account_id !== $b->account_id && abs($a->posted_on->diffInDays($b->posted_on)) <= 5
                    && ($markers[$a->id] === 'card_payment'
                        ? ($a->amount_cents < 0 ? $ac->kind === 'cash' && $bc->kind === 'credit' : $bc->kind === 'cash' && $ac->kind === 'credit')
                        : ($ac->kind === 'cash' && $bc->kind === 'cash'));
            });
        };
        $applied = [];
        foreach ($target as $a) {
            $kind = $markers[$a->id];
            if (! $kind || isset($applied[$a->id])) {
                continue;
            }
            $other = $matches($a);
            if ($other->count() !== 1) {
                continue;
            }
            $b = $other->first();
            if (! $safe->has($b->id) || $matches($b)->count() !== 1 || isset($applied[$b->id])) {
                continue;
            }
            app(ReconciliationService::class)->confirm($owner, $space, [
                'left_id' => $a->id, 'left_version' => $a->version, 'right_id' => $b->id, 'right_version' => $b->version, 'kind' => $kind,
            ]);
            foreach ([$a, $b] as $tx) {
                $applied[$tx->id] = $kind;
                app(CategoryMemory::class)->record($owner, $space, $tx->fresh(), 'pair', evidence: ['reason' => 'Both bank entries identify a unique matching movement.']);
            }
        }

        return $applied;
    }

    private function choice(Transaction $tx, Collection $records, array $patterns, ?array $proof): ?array
    {
        $receipts = $records->where('kind', 'receipt')->filter(fn ($r) => ($r->data['transaction_id'] ?? null) === $tx->id);
        if ($tx->flow === 'card_payment') {
            $receipt = $receipts->count() === 1 ? $receipts->first() : null;
            $d = $receipt?->data;
            if (! $receipt || empty($d['issuer_confirmed']) || $tx->amount_cents >= 0 || $d['amount_cents'] !== -$tx->amount_cents
                || ! filled($d['source_reference']) || abs($tx->posted_on->diffInDays(CarbonImmutable::parse($d['purchased_on']))) > 5
                || ClassificationService::merchant($d['merchant']) !== ClassificationService::merchant($tx->merchant)) {
                return null;
            }

            return ['category' => 'uncategorized', 'flow' => 'card_payment', 'reason' => 'Verified by issuer · '.$receipt->name,
                'receipt_id' => $receipt->id, 'receipt_version' => $receipt->version];
        }
        if ($proof) {
            // Administrator-supplied, individually inspected evidence. Never reuse it as a rule.
            abort_unless(filled($proof['reason'] ?? null) && isset($proof['flow']) && in_array($proof['flow'],
                $tx->amount_cents < 0 ? ['expense', 'debt_payment'] : ['refund', 'transfer', 'reimbursement'], true), 422);

            return $proof;
        }
        if ($tx->flow !== 'expense' || $tx->amount_cents >= 0 || $receipts->isNotEmpty()) {
            return null;
        }

        return app(PurchaseClassifier::class)->choose($tx, $records, $patterns);
    }

    /** Called under the receipt update lock. An edited issuer record needs fresh review. */
    public function receiptChanged(User $user, Space $space, Record $record, ?array $before): void
    {
        $old = $before['transaction_id'] ?? null;
        if ($old) {
            $tx = Transaction::whereSpaceId($space->id)->lockForUpdate()->find($old);
            $last = Event::whereSpaceId($space->id)->where('action', 'review_decision')->where('record_id', $old)->latest('id')->first()?->after;
            if ($tx && $tx->reviewed && $tx->version === ($last['version'] ?? null) && ($last['evidence']['receipt_id'] ?? null) === $record->id) {
                app(LedgerService::class)->undoClassification($user, $space, $tx, $tx->version);
            }
        }
        if ($before || ! $record->fresh()->active || empty($record->data['issuer_confirmed']) || $user->id !== $space->owner_user_id) {
            return;
        }
        $tx = Transaction::whereSpaceId($space->id)->find($record->data['transaction_id']);
        if ($tx && ! $tx->reviewed && $tx->flow === 'card_payment') {
            $this->run($user, $space, [$tx->id => $tx->version]);
        }
    }
}
