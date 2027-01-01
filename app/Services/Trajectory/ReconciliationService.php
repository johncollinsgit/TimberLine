<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Allocation;
use App\Models\Trajectory\AllocationDetail;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Snapshot;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReconciliationService
{
    private const MOVEMENTS = ['transfer', 'card_payment', 'owner_wages', 'owner_distribution'];

    private function allowedSpaces(User $user, Space $space): Collection
    {
        $access = app(FinanceAccess::class);
        $access->authorize($user, $space);
        $linked = $space->kind === 'household'
            ? DB::table('trajectory_links')->where('household_id', $space->id)->pluck('business_id')
            : DB::table('trajectory_links')->where('business_id', $space->id)->pluck('household_id');

        return $access->spaces($user)->whereIn('id', $linked->push($space->id))->keyBy('id');
    }

    private function receipts(iterable $ids): Collection
    {
        return Event::whereIn('action', ['reconcile', 'undo_reconcile'])->whereIntegerInRaw('record_id', collect($ids)->values())
            ->orderBy('id')->get()->keyBy('record_id')->where('action', 'reconcile');
    }

    public function decorate(Space $space, array $entries): array
    {
        $eligible = collect($entries)->where('editable', true)->filter(fn ($r) => in_array($r['flow'], self::MOVEMENTS, true)
            || (! $r['reviewed'] && in_array($r['flow'], ['expense', 'unclassified_deposit'], true) && ClassificationService::possibleTransfer($r['merchant'])))->keyBy('id');
        if ($eligible->isEmpty()) {
            return $entries;
        }
        $matched = $this->receipts($eligible->keys());
        foreach ($entries as &$entry) {
            if ($eligible->has($entry['id'])) {
                $receipt = $matched->get($entry['id']);
                $entry['transfer_review'] = ! $receipt ? 'unmatched' : ($this->currentVersion($receipt, $entry['version']) ? 'matched' : 'changed');
                if (! $receipt && $entry['reviewed'] && $entry['flow'] === 'card_payment' && str_starts_with($entry['explanation'] ?? '', 'Automatic · Verified by issuer')) {
                    $entry['transfer_review'] = 'verified';
                }
            }
        }

        return $entries;
    }

    private function currentVersion(Event $receipt, int $version): bool
    {
        $before = $receipt->before['version'] ?? null;
        $recorded = $receipt->after['version'] ?? (is_int($before) ? $before + 1 : null);

        return $recorded === null || $recorded === $version;
    }

    /** Call with an authorized household and an authorized linked business. */
    public function matchedOwnerReceipts(Space $household, Space $business, array $ids): array
    {
        return array_keys($this->matchedAcrossSpaces($household, [$business->id], $ids, ['owner_wages', 'owner_distribution'], true));
    }

    /** Call with authorized businesses linked to the household. */
    public function matchedHouseholdContributions(Space $household, array $businesses, array $ids): array
    {
        return $this->matchedAcrossSpaces($household, $businesses, $ids, ['transfer'], false);
    }

    private function matchedAcrossSpaces(Space $household, array $businesses, array $ids, array $flows, bool $isReceipt): array
    {
        $householdRows = Transaction::query()->where('space_id', $household->id)->whereIn('id', $ids)
            ->whereIn('flow', $flows)->where('amount_cents', $isReceipt ? '>' : '<', 0)->where('reviewed', true)
            ->where('pending', false)->where('removed', false)->get()->keyBy('id');
        if ($householdRows->isEmpty()) {
            return [];
        }

        $links = $this->receipts($householdRows->keys());
        $otherIds = $links->map(fn (Event $event) => $event->after['paired_transaction_id'] ?? null)->filter();
        $other = Transaction::query()->whereIn('space_id', $businesses)->whereIn('id', $otherIds)
            ->whereIn('flow', $flows)->where('pending', false)->where('removed', false)->get()->keyBy('id');
        $reverse = $this->receipts($other->keys());

        return $householdRows->mapWithKeys(function (Transaction $row) use ($links, $other, $reverse) {
            $matched = $links->get($row->id);
            $counterpart = $other->get($matched?->after['paired_transaction_id'] ?? null);
            $paired = $counterpart ? $reverse->get($counterpart->id) : null;
            $valid = $matched && $counterpart && $paired && $paired->space_id === $counterpart->space_id
                && $matched->space_id === $row->space_id && ($paired->after['paired_transaction_id'] ?? null) === $row->id
                && $counterpart->reviewed && $counterpart->flow === $row->flow && -$counterpart->amount_cents === $row->amount_cents
                && $this->currentVersion($matched, $row->version) && $this->currentVersion($paired, $counterpart->version);

            return $valid ? [$row->id => $counterpart->space_id] : [];
        })->all();
    }

    private function posted(Collection $spaces)
    {
        return Transaction::whereIn('space_id', $spaces->keys())->where('pending', false)->where('removed', false)
            ->whereNotIn('flow', ['medical_payment', 'medical_share', 'medical_membership', 'duplicate', EconomicActivityService::TAX_FLOW]);
    }

    private function protectedIds(Collection $rows): Collection
    {
        $ids = $rows->modelKeys();
        $protected = Allocation::join('trajectory_transactions as t', 't.id', '=', 'transaction_id')->whereIntegerInRaw('transaction_id', $ids)
            ->whereColumn('t.space_id', '!=', 'trajectory_allocations.space_id')->where('trajectory_allocations.amount_cents', '!=', 0)->pluck('transaction_id');
        if (app(AttributionService::class)->available()) {
            $protected = $protected->merge(AllocationDetail::whereIntegerInRaw('transaction_id', $ids)->where('active', true)->pluck('transaction_id'));
        }
        $bindings = Record::whereIn('space_id', $rows->pluck('space_id')->unique())->where('active', true)
            ->whereIn('kind', ['medical_payment', 'medical_membership', 'medical_share', 'tax_remittance'])->get()
            ->map(fn ($r) => $r->data['transaction_id'] ?? null)->filter();

        return $protected->merge($bindings)->flip()->only($ids);
    }

    private function purposes(Transaction $a, Transaction $b, Collection $spaces, Collection $accounts): array
    {
        $ac = $accounts->get($a->account_id);
        $bc = $accounts->get($b->account_id);
        if (! $ac || ! $bc || $ac->space_id !== $a->space_id || $bc->space_id !== $b->space_id || ! $ac->currency || $bc->currency !== $ac->currency
            || $a->account_id === $b->account_id || $a->amount_cents === 0 || abs($a->posted_on->diffInDays($b->posted_on, false)) > 5) {
            return [];
        }
        if ($a->amount_cents === $b->amount_cents && ClassificationService::merchant($a->merchant) === ClassificationService::merchant($b->merchant)) {
            return ['duplicate'];
        }
        $supported = ['expense', 'income', 'unclassified_deposit', ...self::MOVEMENTS];
        if ($a->amount_cents !== -$b->amount_cents || ! in_array($a->flow, $supported, true) || ! in_array($b->flow, $supported, true)) {
            return [];
        }
        if ($a->space_id === $b->space_id) {
            if (in_array($a->flow, ['owner_wages', 'owner_distribution'], true) || in_array($b->flow, ['owner_wages', 'owner_distribution'], true)
                || ($a->reviewed && $a->flow === 'income') || ($b->reviewed && $b->flow === 'income')) {
                return [];
            }

            $receiving = $a->amount_cents > 0 ? $ac : $bc;
            $sending = $a->amount_cents > 0 ? $bc : $ac;

            return $receiving->kind === 'credit' && $sending->kind === 'cash' ? ['card_payment', 'transfer'] : ['transfer'];
        }
        $out = $a->amount_cents < 0 ? $a : $b;
        $in = $out === $a ? $b : $a;
        $isOwnerPayment = $spaces->get($out->space_id)?->kind === 'business' && $spaces->get($in->space_id)?->kind === 'household';

        if ($in->reviewed && in_array($in->flow, ['income', 'owner_wages', 'owner_distribution'], true)) {
            return $isOwnerPayment ? ['owner_wages', 'owner_distribution'] : [];
        }

        if ($accounts->get($out->account_id)->kind === 'cash' && $accounts->get($in->account_id)->kind === 'credit'
            && $in->flow === 'card_payment' && ! in_array($out->flow, ['owner_wages', 'owner_distribution'], true)) {
            return ['card_payment', 'transfer'];
        }

        return $isOwnerPayment ? ['owner_wages', 'owner_distribution', 'transfer'] : ['transfer'];
    }

    private function row(Transaction $tx, Collection $accounts, Collection $spaces): array
    {
        $account = $accounts->get($tx->account_id);

        return [...$tx->only(['id', 'space_id', 'merchant', 'amount_cents', 'version', 'flow']), 'date' => $tx->posted_on->toDateString(),
            'account' => $account?->name, 'currency' => $account?->currency, 'space' => $spaces->get($tx->space_id)?->name];
    }

    public function candidates(User $user, Space $space, ?Transaction $anchor = null): array
    {
        $spaces = $this->allowedSpaces($user, $space);
        $query = $this->posted($spaces);
        if ($anchor) {
            abort_unless($anchor->space_id === $space->id && ! $anchor->removed && ! $anchor->pending, 404);
            // Include both signs for the anchor itself but only render opposite posted amounts in row matching.
            $query->whereIn('amount_cents', [$anchor->amount_cents, -$anchor->amount_cents])
                ->whereBetween('posted_on', [$anchor->posted_on->subDays(5)->startOfDay(), $anchor->posted_on->addDays(5)->endOfDay()]);
        } else {
            $query->where('posted_on', '>=', now()->subDays(90))->limit(1500);
        }
        $rows = $query->latest('posted_on')->orderBy('id')->get();
        $accounts = Account::whereIn('space_id', $spaces->keys())->whereIn('id', $rows->pluck('account_id'))->get()->keyBy('id');
        $matched = $this->receipts($rows->modelKeys());
        $protected = $this->protectedIds($rows);
        $byAmount = $rows->groupBy(fn ($row) => abs($row->amount_cents));
        $candidates = [];
        $seen = [];
        $sources = $anchor ? $rows->where('id', $anchor->id) : $rows->where('space_id', $space->id)->sortBy('id');
        foreach ($sources as $a) {
            if ($matched->has($a->id) || $protected->has($a->id) || (! $anchor && $a->reviewed && in_array($a->flow, self::MOVEMENTS, true))) {
                continue;
            }
            foreach ($byAmount->get(abs($a->amount_cents)) as $b) {
                $key = min($a->id, $b->id).':'.max($a->id, $b->id);
                if ($a->id === $b->id || isset($seen[$key]) || $matched->has($b->id) || $protected->has($b->id)
                    || (! $anchor && $b->reviewed && in_array($b->flow, self::MOVEMENTS, true))) {
                    continue;
                }
                $purposes = $this->purposes($a, $b, $spaces, $accounts);
                if (! $purposes || ($anchor && $purposes === ['duplicate'])) {
                    continue;
                }
                $seen[$key] = true;
                $duplicate = $purposes === ['duplicate'];
                $candidates[] = ['left' => $this->row($a, $accounts, $spaces), 'right' => $this->row($b, $accounts, $spaces),
                    'kind' => $duplicate ? 'duplicate' : 'transfer', 'purposes' => $purposes,
                    'explanation' => $duplicate ? 'Same amount and merchant on different accounts. Review both entries.' : 'Equal and opposite posted amounts in the same currency on different accounts within five days.'];
                if (! $anchor && count($candidates) >= 30) {
                    break 2;
                }
            }
        }
        if (! $anchor) {
            return $candidates;
        }
        $receipt = $matched->get($anchor->id);
        $other = $receipt ? $this->posted($spaces)->find($receipt->after['paired_transaction_id'] ?? 0) : null;
        if ($other) {
            $accounts->put($other->account_id, Account::where('space_id', $other->space_id)->find($other->account_id));
        }

        $otherReceipt = $other ? $this->receipts([$other->id])->get($other->id) : null;
        $canUndo = $receipt && $other && $otherReceipt && ($otherReceipt->after['paired_transaction_id'] ?? null) === $anchor->id
            && is_int($receipt->before['version'] ?? null) && is_int($otherReceipt->before['version'] ?? null)
            && $this->currentVersion($receipt, $anchor->version) && $this->currentVersion($otherReceipt, $other->version);

        return ['source' => $this->row($anchor, $accounts, $spaces), 'matched' => (bool) $receipt, 'can_undo' => $canUndo, 'candidates' => $candidates,
            'counterpart' => $other ? $this->row($other, $accounts, $spaces) : null, 'event_id' => $receipt?->id];
    }

    public function confirm(User $user, Space $space, array $input): void
    {
        $spaces = $this->allowedSpaces($user, $space);
        DB::transaction(function () use ($user, $space, $spaces, $input): void {
            $ids = [(int) $input['left_id'], (int) $input['right_id']];
            $origins = Transaction::whereIntegerInRaw('id', $ids)->pluck('space_id')->unique()->sort()->values();
            abort_unless($origins->every(fn ($id) => $spaces->has($id)), 403);
            Space::whereIn('id', $origins)->orderBy('id')->lockForUpdate()->get();
            $rows = $this->posted($spaces)->whereIntegerInRaw('id', $ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($rows->count() === 2, 409, 'One of these posted entries changed.');
            $left = $rows->find($ids[0]);
            $right = $rows->find($ids[1]);
            abort_unless($left->space_id === $space->id, 404);
            abort_unless($left->version === (int) $input['left_version'] && $right->version === (int) $input['right_version'], 409, 'An entry changed. Open the match again.');
            abort_if($this->receipts($ids)->isNotEmpty() || $this->protectedIds($rows)->isNotEmpty(), 409, 'An entry was matched, allocated or linked to other evidence.');
            $accounts = Account::whereIn('space_id', $spaces->keys())->whereIn('id', $rows->pluck('account_id'))->get()->keyBy('id');
            abort_unless(in_array($input['kind'], $this->purposes($left, $right, $spaces, $accounts), true), 422, 'The posted amounts, accounts, dates or financial purpose do not qualify for this match.');
            foreach ($rows as $tx) {
                $before = $tx->only(['flow', 'reviewed', 'explanation', 'version']);
                $flow = $input['kind'] === 'duplicate' ? ($tx->id === $right->id ? 'duplicate' : $tx->flow) : $input['kind'];
                $tx->update(['flow' => $flow, 'reviewed' => true, 'explanation' => 'Matched and reviewed across accounts.', 'version' => $tx->version + 1]);
                Event::create(['space_id' => $tx->space_id, 'actor_id' => $user->id, 'action' => 'reconcile', 'record_id' => $tx->id, 'before' => $before,
                    'after' => ['flow' => $flow, 'version' => $tx->version, 'paired_transaction_id' => $tx->id === $left->id ? $right->id : $left->id]]);
            }
        });
    }

    public function undo(User $user, Space $space, Transaction $transaction, int $eventId): void
    {
        $spaces = $this->allowedSpaces($user, $space);
        abort_unless($transaction->space_id === $space->id, 404);
        DB::transaction(function () use ($user, $space, $transaction, $eventId, $spaces): void {
            $event = Event::where('space_id', $space->id)->where('record_id', $transaction->id)->where('action', 'reconcile')->findOrFail($eventId);
            $ids = [$transaction->id, $event->after['paired_transaction_id'] ?? 0];
            $origins = Transaction::whereIntegerInRaw('id', $ids)->pluck('space_id')->unique()->sort()->values();
            abort_unless($origins->every(fn ($id) => $spaces->has($id)), 403);
            Space::whereIn('id', $origins)->orderBy('id')->lockForUpdate()->get();
            $rows = Transaction::whereIn('space_id', $spaces->keys())->whereIntegerInRaw('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $receipts = $this->receipts($ids);
            abort_unless($rows->count() === 2 && $receipts->get($transaction->id)?->id === $eventId && $this->protectedIds($rows)->isEmpty(), 409);
            foreach ($rows as $row) {
                $receipt = $receipts->get($row->id);
                abort_unless($receipt && ($receipt->after['paired_transaction_id'] ?? null) === ($row->id === $ids[0] ? $ids[1] : $ids[0])
                    && ! $row->pending && ! $row->removed && is_int($receipt->before['version'] ?? null)
                    && $row->version === $receipt->before['version'] + 1 && $row->flow === ($receipt->after['flow'] ?? null), 409, 'A matched entry changed. Review both records before correcting this match.');
                $row->update([...$receipt->before, 'version' => $row->version + 1]);
                Event::create(['actor_id' => $user->id, 'space_id' => $row->space_id, 'record_id' => $row->id, 'action' => 'undo_reconcile', 'after' => ['reconcile_event_id' => $receipt->id]]);
            }
        });
    }

    public function combined(User $user, int $householdId, int $businessId, ?string $from = null, ?string $through = null): array
    {
        $house = Space::findOrFail($householdId);
        $business = Space::findOrFail($businessId);
        $access = app(FinanceAccess::class);
        $access->authorize($user, $house);
        $access->authorize($user, $business);
        abort_unless(DB::table('trajectory_links')->where('household_id', $house->id)->where('business_id', $business->id)->exists(), 403);
        $start = $from ?? now($house->timezone)->startOfMonth()->toDateString();
        $end = $through ?? now($house->timezone)->toDateString();
        $end = min($end, now($house->timezone)->toDateString());
        abort_if($start > $end, 422, 'Choose a recorded period for reconciliation.');
        $personal = collect(app(LedgerService::class)->entries($house, $start, $end));
        $company = collect(app(LedgerService::class)->entries($business, $start, $end));
        $ownerIn = $personal->whereIn('flow', ['owner_wages', 'owner_distribution'])->filter(fn ($r) => $r['amount_cents'] > 0);
        $companyOut = $company->whereIn('flow', ['owner_wages', 'owner_distribution'])->filter(fn ($r) => $r['amount_cents'] < 0);
        // Only explicitly reconciled transaction pairs are eliminated; unmatched transfers stay visible.
        $matched = 0;
        $outgoing = $companyOut->keyBy('id');
        $matches = $this->receipts($ownerIn->pluck('id')->merge($outgoing->keys()));
        foreach ($ownerIn as $row) {
            $pair = $matches->get($row['id'])?->after['paired_transaction_id'] ?? null;
            $other = $outgoing->get($pair);
            if ($other && $other['flow'] === $row['flow'] && $other['amount_cents'] === -$row['amount_cents']
                && ($matches->get($pair)?->after['paired_transaction_id'] ?? null) === $row['id']
                && $this->currentVersion($matches->get($pair), $other['version']) && $this->currentVersion($matches->get($row['id']), $row['version'])) {
                $matched += $row['amount_cents'];
                $outgoing->forget($pair);
            }
        }

        $equity = \App\Models\Trajectory\Record::where('space_id', $house->id)->where('kind', 'asset')->where('active', true)->get()->filter(fn ($r) => ($r->data['asset_type'] ?? null) === 'business_equity');
        $excludedEquity = (int) $equity->filter(fn ($r) => ($r->data['linked_business_space_id'] ?? null) === $business->id)->sum(fn ($r) => $r->data['value_cents']);
        $ambiguous = $equity->contains(fn ($r) => empty($r->data['linked_business_space_id']));
        $historical = $end < now($house->timezone)->toDateString();
        if ($historical) {
            $snapshots = Snapshot::whereIn('space_id', [$house->id, $business->id])->whereDate('observed_on', $end)->get()->keyBy('space_id');
            $personalBalance = $snapshots->get($house->id)?->data;
            $businessBalance = $snapshots->get($business->id)?->data;
            // Historical snapshots do not break out household-owned business equity.
            $combinedWorth = ! $ambiguous && $equity->isEmpty() && isset($personalBalance['net_worth_cents'], $businessBalance['net_worth_cents'])
                ? $personalBalance['net_worth_cents'] + $businessBalance['net_worth_cents'] : null;
            $complete = $combinedWorth !== null && ($personalBalance['complete'] ?? false) && ($businessBalance['complete'] ?? false);
        } else {
            $personalSummary = app(DashboardService::class)->build($house)['summary'];
            $businessSummary = app(DashboardService::class)->build($business)['summary'];
            $combinedWorth = ! $ambiguous && isset($personalSummary['net_worth_cents'], $businessSummary['net_worth_cents'])
                ? $personalSummary['net_worth_cents'] + $businessSummary['net_worth_cents'] - $excludedEquity : null;
            $complete = $combinedWorth !== null && $personalSummary['net_worth_complete'] && $businessSummary['net_worth_complete'];
        }

        return ['net_worth_cents' => $combinedWorth, 'excluded_business_equity_cents' => $historical ? null : $excludedEquity,
            'net_worth_complete' => $complete, 'net_worth_setup' => $ambiguous ? 'Link every business-equity valuation to its business before combining net worth.' : null, 'household' => $house->name, 'business' => $business->name, 'owner_income_cents' => (int) $ownerIn->sum('amount_cents'), 'company_owner_outflow_cents' => -(int) $companyOut->sum('amount_cents'), 'eliminated_transfers_cents' => $matched, 'unmatched_owner_income_cents' => (int) $ownerIn->sum('amount_cents') - $matched, 'household_spending_cents' => app(EconomicActivityService::class)->total($personal), 'external_income_cents' => (int) $personal->merge($company)->where('flow', 'income')->sum('amount_cents') + (int) $ownerIn->sum('amount_cents') - $matched, 'external_spending_cents' => app(EconomicActivityService::class)->total($personal->merge($company)) === null ? null : app(EconomicActivityService::class)->total($personal->merge($company)) - (int) $companyOut->sum('amount_cents') - $matched];
    }
}
