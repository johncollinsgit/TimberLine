<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Confirmed cash dates are usable even when the lender's amortization terms are unknown. */
class CashInstallmentService
{
    public function validate(Space $space, string $kind, array $data): void
    {
        if (empty($data['cash_schedule_through'])) {
            return;
        }
        $notice = $kind === 'payment_notice';
        $first = $notice ? $data['due_on'] : ($data['next_due_on'] ?? null);
        $valid = $notice
            ? $data['confirmed'] && ($data['payment_type'] ?? null) === 'scheduled_payment' && $data['observed_on'] <= now($space->timezone)->toDateString()
            : ! $data['confirmed'] && $data['payment_cents'] > 0;
        abort_unless($space->kind === 'household' && $valid && $first && empty($data['recurring_record_id']), 422,
            'Use a verified monthly cash amount and start date, separate from a recurring bill or a fully reviewed loan plan.');
        $start = CarbonImmutable::parse($first, $space->timezone);
        $end = CarbonImmutable::parse($data['cash_schedule_through'], $space->timezone);
        $months = 12 * ($end->year - $start->year) + $end->month - $start->month;
        abort_unless($months >= 0 && $months < 120 && $start->addMonthsNoOverflow($months)->equalTo($end), 422,
            'Choose the last verified monthly payment date within ten years. Leave the date blank for an ordinary notice.');
    }

    /** Older one-off notices cannot reappear when a reviewed plan replaces a series. */
    public function singleNotices(Collection $records): Collection
    {
        $notices = $records->where('kind', 'payment_notice');
        $series = $notices->filter(fn ($row) => ! empty($row->data['cash_schedule_through']));
        if ($series->isEmpty()) {
            return $notices;
        }

        return $notices->reject(function ($row) use ($series) {
            $d = $row->data;

            return ! empty($d['cash_schedule_through']) || $series->contains(function ($other) use ($row, $d) {
                $s = $other->data;

                return $s['account_id'] === $d['account_id']
                    && [$s['observed_on'], $other->id] > [$d['observed_on'], $row->id]
                    && substr($s['due_on'], 0, 7) <= substr($d['due_on'], 0, 7)
                    && substr($s['cash_schedule_through'], 0, 7) >= substr($d['due_on'], 0, 7);
            });
        });
    }

    /** Expand only the documented range. A later notice or full loan plan takes precedence. */
    public function events(Collection $records, Collection $accounts, array $medical, CarbonImmutable $from, CarbonImmutable $through): array
    {
        $bounded = $records->whereIn('kind', ['payment_notice', 'medical_bill'])->filter(fn ($r) => ! empty($r->data['cash_schedule_through']));
        if ($bounded->isEmpty()) {
            return [];
        }
        $loans = $records->where('kind', 'debt')->filter(fn ($r) => $r->data['confirmed'] ?? false)->pluck('data.account_id');
        $notices = $records->where('kind', 'payment_notice')->sortBy(fn ($r) => [$r->data['observed_on'], $r->id])->keyBy('data.account_id');
        $matched = $records->where('kind', 'bill_observation')->filter(fn ($r) => ($r->data['reviewed'] ?? false)
            && in_array($r->data['status'] ?? '', ['paid', 'processing'], true) && ! empty($r->data['due_on']));
        $result = [];
        foreach ($bounded as $r) {
            $d = $r->data;
            if (! empty($d['recurring_record_id'])) {
                continue;
            }
            $provider = $r->kind === 'medical_bill';
            if ($provider) {
                $debt = collect($medical['debts'])->firstWhere('id', $r->id);
                if ($d['confirmed'] || ! $debt || ! ($d['next_due_on'] ?? null)) {
                    continue;
                }
                $balance = $debt['balance_cents'];
                $amount = $d['payment_cents'];
                $first = $d['next_due_on'];
            } else {
                $id = $d['account_id'];
                $account = $accounts->firstWhere('id', $id);
                if (! $d['confirmed'] || ($d['payment_type'] ?? null) !== 'scheduled_payment' || $loans->contains($id)
                    || $notices->get($id)?->id !== $r->id || ! $account || $account->currency !== 'USD') {
                    continue;
                }
                $balance = $account->balance_cents;
                $amount = $d['amount_cents'];
                $first = $d['due_on'];
            }
            if ($amount <= 0 || $balance === null || $balance <= 0) {
                continue;
            }
            $end = $through->min(CarbonImmutable::parse($d['cash_schedule_through'], $from->timezone));
            $dates = app(ProjectionService::class)->occurrences(['next_due_on' => $first, 'cadence' => 'monthly'], $from, $end);
            foreach ($dates as $date) {
                if ($matched->contains(fn ($row) => $row->data['due_on'] === $date && ($provider
                    ? ($row->data['medical_bill_record_id'] ?? null) === $r->id : ($row->data['account_id'] ?? null) === $d['account_id']))) {
                    continue;
                }
                // No invented smaller final payment, APR, principal reduction or settlement.
                if ($amount > $balance) {
                    break;
                }
                $result[] = ['id' => $r->id, 'name' => $r->name, 'merchant' => '', 'amount_cents' => -$amount,
                    'next_due_on' => $date, 'cadence' => 'once', 'expense_type' => 'fixed', 'confirmed' => true,
                    'cash_schedule_through' => $d['cash_schedule_through'], 'account_id' => $d['payment_account_id'] ?? 0,
                    'category' => $provider ? 'health' : 'uncategorized',
                    ...($provider ? ['reserve_need_id' => $d['medical_need_record_id']] : ['notice_account_id' => $d['account_id']])];
                $balance -= $amount;
            }
        }

        return $result;
    }

    /** Avoid learning a posted installment as another discretionary expense. */
    public function paidIds(Collection $records, array $ids, Collection $entries): array
    {
        if (! $ids) {
            return [];
        }
        $paid = $records->where('kind', 'bill_observation')->filter(fn ($r) => ($r->data['reviewed'] ?? false)
            && ($r->data['status'] ?? '') === 'paid' && in_array($r->data['account_id'] ?? null, $ids, true)
            && ! empty($r->data['transaction_id']));
        $rows = $entries->whereIn('id', $paid->pluck('data.transaction_id'))->keyBy('id');

        return $paid->filter(function ($r) use ($rows) {
            $d = $r->data;
            $row = $rows->get($d['transaction_id']);

            return $row && $row['date'] === $d['paid_on'] && $row['amount_cents'] === -$d['amount_cents'] && $row['flow'] === 'expense';
        })->pluck('data.transaction_id')->all();
    }
}
