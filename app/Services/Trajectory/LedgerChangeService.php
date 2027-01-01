<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Allocation;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Every selected row is checked and saved in one transaction. The receipt is also the undo target. */
class LedgerChangeService
{
    public function apply(User $user, Space $current, array $selection, ?string $category, ?array $pattern = null): Event
    {
        return DB::transaction(function () use ($user, $current, $selection, $category, $pattern) {
            $spaces = $this->spaces($user, $current, $selection);
            $flow = $pattern ? $this->patternFlow($current, $selection, $category, $pattern) : null;
            $decision = CategoryMemory::group();
            $changes = [];
            $catalogs = [];
            foreach (collect($selection)->sortBy('id') as $item) {
                $space = $spaces[$item['space_id']];
                $tx = Transaction::where('space_id', $space->id)->whereKey($item['id'])->lockForUpdate()->firstOrFail();
                abort_unless($tx->version === (int) $item['version'] && ! $tx->pending && ! $tx->removed, 409, 'A selected transaction changed. Refresh and review your selection.');
                // Allocation undo retains a zero-value row in each former destination.
                $allocations = Allocation::where('transaction_id', $tx->id)->lockForUpdate()->get()
                    ->filter(fn ($allocation) => $allocation->space_id === $space->id || $allocation->amount_cents !== 0)->values();
                abort_unless($allocations->count() === 1 && $allocations[0]->space_id === $space->id && $allocations[0]->amount_cents === $tx->amount_cents, 422, 'Review this split or shared transaction individually.');
                app(MedicalSharingService::class)->assertUnbound($tx);
                $reconciliation = Event::where('space_id', $space->id)->where('record_id', $tx->id)->whereIn('action', ['reconcile', 'undo_reconcile'])->latest('id')->first();
                abort_if($reconciliation?->action === 'reconcile', 422, 'Review the matched transfer before changing it.');
                if ($category === null) {
                    $this->delete($user, $space, $tx);
                    $changes[] = ['kind' => 'delete', 'space_id' => $space->id, 'id' => $tx->id, 'version' => $tx->version, 'event_id' => $tx->source['ledger_delete_event_id']];

                    continue;
                }
                abort_unless(in_array($tx->flow, ['expense', 'refund', 'income'], true) && ($tx->reviewed || ! ClassificationService::possibleTransfer($tx->merchant)), 422, 'Review the purpose of this movement individually.');
                $catalogs[$space->id] ??= app(WorkspaceService::class)->categories($space);
                abort_unless(in_array($category, $catalogs[$space->id], true), 422, 'Choose an active category available in every selected space.');
                $changes[] = $this->categorize($user, $space, $tx, $category, $flow, $decision);
            }

            return Event::create(['space_id' => $current->id, 'actor_id' => $user->id, 'action' => 'ledger_change', 'after' => ['changes' => $changes]]);
        }, 3);
    }

    private function patternFlow(Space $space, array $items, ?string $category, array $request): ?string
    {
        abort_unless($category !== null && collect($items)->every(fn ($r) => (int) $r['space_id'] === $space->id), 422);
        $anchor = Transaction::where('space_id', $space->id)->whereKey($request['id'])->firstOrFail();
        $preview = app(PaymentPatternService::class)->preview($space, $anchor, isset($request['account_id']) ? (int) $request['account_id'] : null);
        abort_unless(isset($preview['proof']) && hash_equals($preview['proof'], $request['proof']), 409, 'The payment pattern changed. Review the current evidence.');
        $eligible = collect($preview['matches'])->where('eligible', true)->keyBy('id');
        foreach ($items as $item) {
            abort_unless($eligible->has($item['id']), 422, 'Only an eligible exact match can be confirmed.');
        }
        if (empty($request['loan_payment'])) {
            return null;
        }
        abort_unless($preview['loan_category'] === $category && collect($items)->every(fn ($r) => $eligible[$r['id']]['flow'] === 'expense'), 422, 'This selection does not match a confirmed loan payment.');

        return 'debt_payment';
    }

    private function spaces(User $user, Space $current, array $items)
    {
        $ids = collect($items)->pluck('space_id')->push($current->id)->unique();
        $spaces = Space::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        abort_unless($spaces->count() === $ids->count(), 404);
        $user = $user->fresh();
        foreach ($spaces as $space) {
            app(FinanceAccess::class)->authorize($user, $space);
        }

        return $spaces;
    }

    private function categorize(User $user, Space $space, Transaction $tx, string $category, ?string $flow, string $decision): array
    {
        $attribution = app(AttributionService::class);
        $definitions = collect($attribution->categoryDefinitions($space))->where('active', true);
        $definition = $definitions->firstWhere('key', $category);
        $parent = $definition && $definition['parent_record_id'] ? $definitions->firstWhere('id', $definition['parent_record_id']) : null;
        $receipt = ['space_id' => $space->id, 'id' => $tx->id];
        if ($parent || $attribution->hasActiveDetails($tx)) {
            abort_if($flow !== null, 422, 'Review split payment purposes individually.');
            $description = $attribution->describe($user, $space, $tx);
            abort_unless(count($description['lines']) === 1 && $description['attribution_status'] !== 'needs_review', 422, 'Open the split details to choose individual categories.');
            $line = $description['lines'][0];
            unset($line['detail_id']);
            $line['category'] = $parent['key'] ?? $category;
            $line['subcategory_record_id'] = $parent ? $definition['id'] : null;
            $saved = $attribution->save($user, $space, $tx, [$line], $tx->version);

            return [...$receipt, 'kind' => 'attribution', 'version' => $saved['version'], 'event_id' => $saved['event_id']];
        }
        $saved = app(LedgerService::class)->classify($user, $space, $tx, [...$tx->only(['version', 'flow', 'face_punched', 'bullshit_spending']), 'flow' => $flow ?? $tx->flow, 'category' => $category], decision: $decision);

        return [...$receipt, 'kind' => 'category', 'version' => $saved->version];
    }

    private function delete(User $user, Space $space, Transaction $tx): void
    {
        abort_if(app(AttributionService::class)->hasActiveDetails($tx), 422, 'Review this transaction’s allocation before deleting it.');
        $linked = Record::where('space_id', $space->id)->where('active', true)->get()->contains(function ($r) use ($tx) {
            $data = $r->data;

            return ($data['transaction_id'] ?? null) === $tx->id || in_array($tx->id, $data['evidence_ids'] ?? [], true);
        });
        abort_if($linked, 422, 'This transaction supports an existing record. Review that link before deleting it.');
        $event = Event::create(['space_id' => $space->id, 'actor_id' => $user->id, 'action' => 'ledger_delete', 'record_id' => $tx->id, 'before' => ['version' => $tx->version]]);
        $tx->update(['source' => [...($tx->source ?? []), 'ledger_delete_event_id' => $event->id], 'removed' => true, 'version' => $tx->version + 1]);
    }

    public function undo(User $user, Space $current, Event $receipt): void
    {
        abort_unless($receipt->space_id === $current->id && $receipt->actor_id === $user->id && $receipt->action === 'ledger_change', 404);
        $changes = $receipt->after['changes'];
        DB::transaction(function () use ($user, $current, $receipt, $changes) {
            $spaces = $this->spaces($user, $current, $changes);
            foreach ($changes as $change) {
                $space = $spaces[$change['space_id']];
                $tx = Transaction::where('space_id', $space->id)->whereKey($change['id'])->lockForUpdate()->firstOrFail();
                abort_unless($tx->version === $change['version'], 409, 'A transaction has changed since this edit. Refresh before undoing.');
                if ($change['kind'] === 'attribution') {
                    app(AttributionService::class)->undo($user, $space, $tx, $change['version'], $change['event_id']);
                } elseif ($change['kind'] === 'category') {
                    abort_if($tx->removed || $tx->pending, 409);
                    app(LedgerService::class)->undoClassification($user, $space, $tx, $change['version']);
                } else {
                    $source = $tx->source;
                    abort_unless($tx->removed && ($source['ledger_delete_event_id'] ?? null) === $change['event_id'] && empty($source['source_superseded_by']), 409, 'This deletion has changed.');
                    unset($source['ledger_delete_event_id']);
                    $tx->update(['source' => $source, 'removed' => false, 'version' => $tx->version + 1]);
                }
            }
            Event::create(['space_id' => $current->id, 'actor_id' => $user->id, 'action' => 'undo_ledger_change', 'record_id' => $receipt->id]);
        }, 3);
    }
}
