<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Allocation;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HomeReviewService
{
    /** Read-only. All inputs are the dashboard's authorized, posted ledger and active records. */
    public function suggestions(Space $space, Collection $history, Collection $selected, Collection $records, string $through, ?Collection $accounts = null): array
    {
        $visible = $selected->where('editable', true)->keyBy('id');
        if ($visible->isEmpty()) {
            return [];
        }
        $accounts ??= Account::where('space_id', $space->id)->get(['id', 'currency']);
        $currency = $space->currency ?? Space::whereKey($space->id)->value('currency');
        $native = $currency ? $accounts->where('currency', $currency)->keyBy('id') : collect();
        $shared = Allocation::join('trajectory_transactions as t', 't.id', '=', 'trajectory_allocations.transaction_id')
            ->where('t.space_id', $space->id)->where('trajectory_allocations.space_id', '!=', $space->id)
            ->where('trajectory_allocations.amount_cents', '!=', 0)->distinct()->pluck('transaction_id')->flip();
        $bound = $records->whereIn('kind', ['medical_payment', 'medical_membership', 'medical_share', 'tax_remittance'])
            ->map(fn ($r) => $r->data['transaction_id'] ?? null)->filter()->flip();
        $eligible = $history->filter(fn ($r) => $r['editable'] && $r['date'] <= $through && ! $shared->has($r['id']) && ! $bound->has($r['id'])
            && empty($r['transfer_review']) && empty($r['allocation_details']) && ($r['attribution_status'] ?? '') !== 'needs_review' && empty($r['tax_purpose']));
        $schedules = $records->where('kind', 'recurring')->pluck('data')->all();
        $recurring = app(DashboardService::class)->recurringSuggestions($eligible, $schedules, null);
        $commitments = app(CommitmentsService::class);
        $observations = $commitments->subscriptionObservations($records);
        $result = [];
        foreach ($recurring as $candidate) {
            $ids = $candidate['evidence_ids'];
            $id = end($ids);
            $plan = $candidate['data'];
            if (! $visible->has($id) || ! $native->has($plan['account_id']) || $plan['amount_cents'] >= 0 || $commitments->subscriptionStopped($observations, $plan['merchant'], $plan['account_id'])) {
                continue;
            }
            $receipt = $observations->first(fn ($r) => ($r->data['status'] ?? null) === 'active' && ($r->data['account_id'] ?? null) === $plan['account_id']
                && ClassificationService::merchant($r->data['merchant'] ?? '') === ClassificationService::merchant($plan['merchant']));
            if ($plan['category'] === 'uncategorized' && ($receipt || preg_match('/\bsubscriptions?\b/iu', $plan['merchant']))) {
                $plan['category'] = 'subscriptions';
            }
            // Variable amounts alone do not tell us whether a bill is essential or discretionary.
            if ($plan['expense_type'] === 'essential_variable') {
                $plan['expense_type'] = null;
            }
            $kind = $plan['category'] === 'subscriptions' ? 'subscription' : 'bill';
            $result[$id][] = ['kind' => $kind, 'label' => $kind === 'subscription' ? 'Recurring subscription' : 'Regular bill',
                'confidence' => 'medium', 'reason' => count($ids).' posted expenses at this merchant and account follow a '.$plan['cadence'].' pattern.'.($receipt ? ' An active subscription observation matches this merchant and account.' : ''),
                'evidence_ids' => $ids, 'schedule' => $plan];
        }
        // A named plan plus reviewed postings can identify a generic bank description.
        $debtSchedules = $records->where('kind', 'debt')->filter(fn ($r) => $r->data['confirmed'] ?? false)->map(fn ($r) => $r->data['recurring_record_id'] ?? null)->filter()->flip();
        $paymentGroups = $eligible->groupBy(fn ($r) => $r['account_id'].'|'.ClassificationService::merchant($r['merchant']).'|'.$r['amount_cents']);
        $confirmedPlans = $records->where('kind', 'recurring')->filter(fn ($r) => $r->data['confirmed'] ?? false);
        $planKey = fn ($r) => implode('|', [$r->data['account_id'] ?? '', ClassificationService::merchant($r->data['merchant'] ?? ''), $r->data['amount_cents'] ?? '', $r->data['cadence'] ?? '']);
        $planCounts = $confirmedPlans->countBy($planKey);
        foreach ($confirmedPlans as $record) {
            $plan = $record->data;
            if ($planCounts[$planKey($record)] !== 1 || ! PaymentPatternService::identity($plan['merchant'] ?? '') || ! $native->has($plan['account_id'] ?? 0)) {
                continue;
            }
            $group = $paymentGroups->get($plan['account_id'].'|'.ClassificationService::merchant($plan['merchant']).'|'.$plan['amount_cents'], collect());
            $flow = $debtSchedules->has($record->id) ? 'debt_payment' : 'expense';
            foreach ($group as $r) {
                if (! $visible->has($r['id']) || $r['reviewed'] || $r['flow'] !== 'expense' || $r['amount_cents'] >= 0) {
                    continue;
                }
                $past = $group->where('date', '<', $r['date'])->where('reviewed', true)->whereIn('flow', ['debt_payment', 'expense'])->sortByDesc('date')->take(12);
                $agrees = $past->every(fn ($p) => $p['flow'] === $flow && $p['category'] === $plan['category']);
                if (PaymentPatternService::cadence([...$past->pluck('date'), $r['date']], true) !== $plan['cadence']) {
                    continue;
                }
                $result[$r['id']][] = ['kind' => 'plan_payment', 'label' => $flow === 'debt_payment' ? 'loan payment' : str($plan['category'])->headline()->toString(),
                    'confidence' => $agrees ? 'high' : 'medium', 'reason' => $record->name.' and '.count($past).' earlier reviewed payments match the account, description, amount and '.$plan['cadence'].' timing.'.($agrees ? '' : ' Earlier classifications differ from this confirmed plan. Verify the purpose before confirming.'),
                    'category' => $plan['category'], 'flow' => $flow, 'plan_id' => $record->id, 'plan_version' => $record->version, 'evidence_ids' => $past->pluck('id')->values()->all()];
            }
        }
        $profile = $space->settings['discretionary_categories'] ?? config('trajectory.discretionary_defaults');
        // Compare a purchase only with earlier reviewed purchases at the same merchant, on the same account.
        $groups = $eligible->groupBy(fn ($r) => $r['account_id'].':'.ClassificationService::merchant($r['merchant']));
        foreach ($groups as $group) {
            $usual = [];
            $flaggedPurchases = [];
            foreach ($group->sortBy('date')->groupBy('date') as $day) {
                foreach ($day as $r) {
                    $id = $r['id'];
                    if (! $visible->has($id) || $this->explicitDecision($r)) {
                        continue;
                    }
                    $match = $r['refund_match'] ?? null;
                    if (($match['inferred'] ?? false) && ! ($match['bank_level'] ?? false)) {
                        $result[$id][] = ['kind' => 'refund', 'label' => 'Purchase refund', 'confidence' => 'high',
                            'reason' => 'One posted purchase on this account matches the retailer and exact credit amount, dated '.$match['counterpart_date'].'.',
                            'evidence_ids' => [$match['counterpart_transaction_id']], 'category' => $r['category']];
                    }
                    if ($r['flow'] === 'refund' && $r['amount_cents'] > 0 && ! $r['bullshit_spending'] && empty($match['inferred']) && isset($flaggedPurchases[$r['category']])) {
                        $result[$id][] = ['kind' => 'spending_opportunity', 'label' => 'Spending Opportunity refund (BS)', 'confidence' => 'medium',
                            'reason' => 'A previous purchase in this category at this merchant and account was marked as Spending Opportunity. Confirm if this refund offsets that spending.',
                            'evidence_ids' => [$flaggedPurchases[$r['category']]]];
                    }
                    if ($r['flow'] !== 'expense' || $r['amount_cents'] >= 0 || ClassificationService::isAmbiguousMerchant($r['merchant'])) {
                        continue;
                    }
                    if (! $r['bullshit_spending'] && in_array($r['category'], $profile, true)) {
                        $result[$id][] = ['kind' => 'spending_opportunity', 'label' => 'Spending Opportunity (BS)', 'confidence' => 'medium',
                            'reason' => 'Your spending profile includes the '.str_replace('_', ' ', $r['category']).' category. You decide whether this purchase qualifies.',
                            'evidence_ids' => [$id]];
                    }
                    // A price spike is a prompt about a possible one-time surprise. Only the owner can decide.
                    $recent = $usual[$r['category']] ?? [];
                    if (! $r['face_punched'] && count($recent) >= 3 && abs($r['amount_cents']) >= 3 * max(array_column($recent, 'amount'))) {
                        $result[$id][] = ['kind' => 'face_punch', 'label' => 'Face Punch', 'confidence' => 'low',
                            'reason' => 'This expense is at least three times each of the previous '.count($recent).' reviewed purchases in this category at this merchant and account. Confirm only if it was an unexpected one-time expense.',
                            'evidence_ids' => array_column($recent, 'id')];
                    }
                }
                foreach ($day as $r) {
                    if ($r['flow'] === 'expense' && $r['amount_cents'] < 0 && $r['reviewed'] && $r['bullshit_spending']) {
                        $flaggedPurchases[$r['category']] = $r['id'];
                    }
                    if ($r['flow'] === 'expense' && $r['amount_cents'] < 0 && $r['reviewed'] && ! $r['face_punched']) {
                        $recent = $usual[$r['category']] ?? [];
                        $recent[] = ['id' => $r['id'], 'amount' => abs($r['amount_cents'])];
                        $usual[$r['category']] = array_slice($recent, -6);
                    }
                }
            }
        }

        return $result;
    }

    private function explicitDecision(array $r): bool
    {
        return in_array($r['explanation'], ['Reviewed by you.', 'Reviewed in a bulk suggestion.'], true)
            || str_starts_with($r['explanation'] ?? '', 'Your exact merchant rule:');
    }

    /** Re-read the evidence under the same space lock as native categorization and schedule edits. */
    public function confirm(User $user, Space $space, Transaction $transaction, array $input): array
    {
        app(FinanceAccess::class)->authorize($user, $space);
        abort_unless($transaction->space_id === $space->id, 404);

        return DB::transaction(function () use ($user, $space, $transaction, $input) {
            $space = Space::whereKey($space->id)->lockForUpdate()->firstOrFail();
            $tx = Transaction::where('space_id', $space->id)->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            abort_unless($tx->version === (int) $input['version'] && ! $tx->pending && ! $tx->removed, 409, 'The posted transaction changed. Refresh to review it.');
            app(MedicalSharingService::class)->assertUnbound($tx);
            abort_if(app(AttributionService::class)->hasActiveDetails($tx) || Allocation::where('transaction_id', $tx->id)->where('space_id', '!=', $space->id)->where('amount_cents', '!=', 0)->exists(), 409, 'Review this allocated purchase with its source details.');
            $kind = $input['kind'];
            if ($kind !== 'manual_bill') {
                $through = min($input['through'], CarbonImmutable::today($space->timezone)->toDateString());
                $entries = collect(app(LedgerService::class)->entries($space, end: $through, accountId: $tx->account_id));
                $records = Record::where('space_id', $space->id)->where('active', true)->whereIn('kind', ['recurring', 'debt', 'subscription', 'medical_payment', 'medical_membership', 'medical_share', 'tax_remittance'])->get();
                $suggestions = $this->suggestions($space, $entries, $entries->where('id', $tx->id), $records, $through);
                $action = collect($suggestions[$tx->id] ?? [])->firstWhere('kind', $kind);
                abort_unless($action && hash_equals(self::fingerprint($action), $input['fingerprint']), 409, 'The supporting evidence changed. Refresh to review the current suggestion.');
            }
            if (in_array($kind, ['subscription', 'bill', 'manual_bill'], true)) {
                abort_unless($tx->amount_cents < 0 && $tx->flow === 'expense', 422, 'Choose a posted expense for this bill.');
                abort_unless(Account::where('space_id', $space->id)->where('currency', $space->currency)->whereKey($tx->account_id)->exists(), 422, 'This payment uses a different or unknown currency. A native-currency plan needs a verified amount.');
                if ($kind === 'manual_bill') {
                    $commitments = app(CommitmentsService::class);
                    $observations = $commitments->subscriptionObservations(Record::where('space_id', $space->id)->where('kind', 'subscription')->where('active', true)->get());
                    abort_if($commitments->subscriptionStopped($observations, $tx->merchant, $tx->account_id), 409, 'The latest observation marks this service as canceled or expired. Review its status before adding a bill.');
                }
                $existing = Record::where('space_id', $space->id)->where('kind', 'recurring')->where('active', true)->lockForUpdate()->get();
                $merchant = ClassificationService::merchant($tx->merchant);
                abort_if($existing->contains(fn ($r) => ($r->data['account_id'] ?? null) === $tx->account_id && ClassificationService::merchant($r->data['merchant'] ?? '') === $merchant), 409, 'This account and merchant already have a schedule. Review the existing schedule in Bills.');
                $priorPromotions = Event::where('space_id', $space->id)->where('action', 'promote_regular_bill')->whereIn('record_id', $existing->modelKeys())->get();
                abort_if($priorPromotions->contains(fn ($event) => ($event->after['transaction_id'] ?? null) === $tx->id), 409, 'This purchase already has a regular bill. Edit its existing schedule.');
                $plan = $kind === 'manual_bill' ? $input['schedule'] : $action['schedule'];
                abort_unless($plan['expense_type'], 422, 'Choose the expense type for this variable bill.');
                abort_unless(in_array($plan['cadence'], ['weekly', 'biweekly', 'monthly', 'quarterly', 'yearly'], true) && $plan['amount_cents'] < 0, 422, 'Choose a repeating bill with a positive payment amount.');
                $record = app(RecordService::class)->save($user, $space, 'recurring', $kind === 'manual_bill' ? (trim($input['name'] ?? '') ?: $tx->merchant) : $tx->merchant, [
                    ...$plan, 'account_id' => $tx->account_id, 'merchant' => $tx->merchant, 'confirmed' => true,
                ])->refresh();
                Event::create(['space_id' => $space->id, 'actor_id' => $user->id, 'action' => 'promote_regular_bill', 'record_id' => $record->id,
                    'after' => ['transaction_id' => $tx->id, 'transaction_version' => $tx->version, 'evidence_ids' => $action['evidence_ids'] ?? [$tx->id]]]);

                return ['kind' => 'schedule', 'id' => $record->id, 'version' => $record->version];
            }
            $classified = app(LedgerService::class)->classify($user, $space, $tx, [
                'version' => $tx->version, 'category' => $action['category'] ?? $tx->category, 'flow' => $kind === 'refund' ? 'refund' : ($action['flow'] ?? $tx->flow),
                'face_punched' => $kind === 'face_punch' || $tx->face_punched, 'bullshit_spending' => $kind === 'spending_opportunity' || $tx->bullshit_spending,
            ]);

            return ['kind' => 'classification', 'id' => $classified->id, 'version' => $classified->version];
        });
    }

    public static function fingerprint(array $suggestion): string
    {
        return hash('sha256', json_encode($suggestion, JSON_THROW_ON_ERROR));
    }
}
