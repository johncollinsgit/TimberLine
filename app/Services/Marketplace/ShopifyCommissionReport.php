<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Pagination\LengthAwarePaginator;

/** Operator-only reconciliation. Amounts come from the signed checkout and matched statements. */
final class ShopifyCommissionReport
{
    public const FILTERS = [
        'action' => 'Needs attention',
        'missing' => 'Missing billing record',
        'billing' => 'Usage mismatch',
        'invoice' => 'Invoice missing',
        'payout' => 'Payout missing',
        'credit' => 'Credits to check',
        'correction' => 'Refund credit review',
        'review' => 'Allocation review',
        'proof' => '$100 orders',
        'matched' => 'Matched',
        'receivable' => 'Commission receipts',
        'reversed' => 'Refunded',
        'test' => 'Test receipts',
    ];

    public function __construct(private ShopifyFeeEvidence $evidence) {}

    /** Encrypted amounts require calculating the filters before paginating. Retain only one page. */
    public function page(array $filters): array
    {
        $page = LengthAwarePaginator::resolveCurrentPage();
        $size = 30;
        $rows = [];
        $count = 0;
        $totals = array_fill_keys(['expected', 'submitted', 'billed', 'collected', 'due', 'over', 'usage_gap',
            'invoice_gap', 'payout_gap', 'reversed', 'billed_credits', 'collected_credits', 'review', 'test', 'action'], 0);
        $query = Operation::where('kind', MarketplaceHostedShopify::FEE)
            ->when($filters['maker'] ?? null, fn ($q, $maker) => $q->where('subject_id', $maker));
        foreach ($query->lazyByIdDesc(100)->chunk(100) as $batch) {
            $balances = $this->evidence->balances($batch->pluck('id')->all());
            foreach ($batch as $receipt) {
                $row = $this->line($receipt, $balances[$receipt->id] ?? []);
                if (! empty($filters['state']) && ! in_array($filters['state'], $row['flags'], true)) {
                    continue;
                }
                foreach ($totals as $key => $value) {
                    $totals[$key] += $row['amounts'][$key] ?? (int) in_array($key, $row['flags'], true);
                }
                if (intdiv($count++, $size) === $page - 1) {
                    $rows[] = $row;
                }
            }
        }
        $makers = Maker::whereIn('id', array_unique(array_column($rows, 'maker')))->pluck('name', 'id');
        $receipts = (new LengthAwarePaginator($rows, $count, $size, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]))->appends($filters);

        return compact('receipts', 'makers', 'totals', 'filters');
    }

    private function line(Operation $receipt, array $balance): array
    {
        $result = $receipt->result ?? [];
        $row = ['id' => $receipt->id, 'maker' => $receipt->subject_id, 'result' => $result,
            'terms' => $receipt->payload['terms'] ?? null, 'records' => $balance['records'] ?? []];
        if ($receipt->status === 'test' || ($result['test'] ?? null) === true) {
            return $row + ['flags' => ['test'], 'amounts' => [], 'status' => 'Test receipt'];
        }
        $expected = $result['fee_cents'] ?? null;
        if (($result['test'] ?? null) !== false || ! is_int($expected) || $expected < 0 || ($balance['duplicate'] ?? false)
            || ! in_array($receipt->status, ['receivable', 'reversed'], true)) {
            return $row + ['flags' => ['review', 'action'], 'amounts' => [],
                'status' => ($balance['duplicate'] ?? false) ? 'Duplicate billing records' : 'Verify the allocation before billing.'];
        }

        $submitted = $balance['submitted'] ?? 0;
        $billed = $balance['billed'] ?? 0;
        $collected = $balance['collected'] ?? 0;
        // Partition the remaining fee by its next missing step. Do not net different orders against one another.
        $funded = min($expected, $collected);
        $invoice = min($expected, $submitted);
        $payout = min($invoice, $billed);
        $amounts = compact('expected', 'submitted', 'billed', 'collected') + [
            'due' => $expected - $funded, 'over' => $collected - $funded,
            'usage_gap' => $expected - max($funded, $invoice),
            'invoice_gap' => max(0, $invoice - max($funded, $payout)),
            'payout_gap' => max(0, $payout - $funded),
            'reversed' => $balance['reversed'] ?? 0,
            'billed_credits' => $balance['billed_credits'] ?? 0,
            'collected_credits' => $balance['collected_credits'] ?? 0,
        ];
        $credits = array_filter([
            'Usage' => max(0, $submitted - $expected),
            'Invoice' => max(0, $billed - $expected),
            'Partner payout' => $amounts['over'],
        ]);
        $issues = [];
        if (($balance['held'] ?? 0) > 0) {
            $issues['review'] = 'Usage needs review';
        } elseif ($balance['review'] ?? false) {
            $issues['correction'] = 'Refund needs review';
        }
        if (! isset($balance['notice']) && ($expected || $billed || $collected)) {
            $issues['missing'] = 'Billing record missing';
        }
        if ($credits) {
            $issues['credit'] = 'Check credits';
        }
        if ($submitted !== $expected || isset($balance['pending'])) {
            $issues['billing'] = 'Check submitted usage';
        }
        if ($invoice > $billed) {
            $issues['invoice'] = 'Match invoice';
        }
        if ($payout > $collected) {
            $issues['payout'] = 'Match Partner payout';
        }
        if (! $credits && ($billed > $submitted || $collected > $billed)) {
            $issues['billing'] = 'Check statement sequence';
        }
        $flags = [$receipt->status, $issues ? 'action' : 'matched', ...array_keys($issues)];
        if (($result['original_merchandise_cents'] ?? $result['merchandise_cents'] ?? null) === 10000) {
            $flags[] = 'proof';
        }

        return $row + compact('amounts', 'credits', 'flags') + [
            'status' => reset($issues) ?: ($receipt->status === 'reversed' && ! $amounts['reversed'] ? 'No fee due' : 'Matched'),
            'pending' => $balance['pending'] ?? null, 'held' => $balance['held'] ?? null,
            'fingerprint' => ShopifyFeeEvidence::fingerprint($receipt, $balance),
        ];
    }
}
