<?php

namespace App\Services\Trajectory;

use Illuminate\Support\Collection;

class DebtActivityService
{
    public const LABELS = [
        'loan_cash' => 'Loan payments from cash accounts',
        'card_cash' => 'Card payments from cash accounts',
        'lender_payments' => 'Payments credited by loan accounts',
        'line_out' => 'Draws and transfers increasing loan debt',
        'borrowed_cash' => 'Loan proceeds deposited in cash accounts',
        'interest' => 'Interest charges on transactions',
    ];

    /** The lender and cash sides may describe the same payment. Never sum the columns together. */
    public function measure(array $entry, ?string $kind): ?array
    {
        $flow = $entry['flow'] ?? null;
        $amount = $entry['amount_cents'];
        if (($entry['category'] ?? null) === 'interest' && in_array($flow, ['expense', 'refund'], true)) {
            return ['interest', -$amount];
        }
        if ($kind === 'cash' && in_array($flow, ['card_payment', 'debt_payment'], true)) {
            return [$flow === 'debt_payment' ? 'loan_cash' : 'card_cash', -$amount];
        }
        if ($kind === 'cash' && $flow === 'loan_draw') {
            return ['borrowed_cash', $amount];
        }
        if (in_array($kind, ['loan', 'mortgage'], true) && in_array($flow, ['transfer', 'loan_draw'], true) && $amount < 0) {
            return ['line_out', -$amount];
        }
        if (in_array($kind, ['loan', 'mortgage'], true) && ($flow === 'debt_payment' ||
            ($flow === 'transfer' && $amount > 0 && preg_match('/^(?:loan )?payment(?: received)?$/iD', trim($entry['merchant'] ?? ''))))) {
            return ['lender_payments', $amount];
        }

        return null;
    }

    public function totals(iterable $entries, Collection $accounts, string $currency): array
    {
        $owned = $accounts->where('currency', $currency)->keyBy('id');
        $totals = [];
        foreach ($entries as $entry) {
            $account = $owned->get($entry['account_id'] ?? null);
            if ($account && ($measure = $this->measure($entry, $account->kind))) {
                [$key, $amount] = $measure;
                $totals[$key] = ($totals[$key] ?? 0) + $amount;
            }
        }

        return $totals;
    }
}
