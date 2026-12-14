<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\VendorAccount;
use Illuminate\Database\Eloquent\Builder;

final class BoothFees
{
    public const PAYERS = [
        'vendor' => 'Vendor pays',
        'organizer' => 'Organizer pays',
        'split' => 'Split equally',
    ];

    public static function paidBooths(): Builder
    {
        return VendorAccount::where('status', 'confirmed')->where('fee_cents', '>', 0)
            ->whereColumn('paid_cents', '>=', 'fee_cents')
            ->select(['id', 'market_id', 'fee_cents', 'ledger'])->orderBy('id');
    }

    /** A deposit and the balance on one reservation never count as two bookings. */
    private static function online(VendorAccount $booth): bool
    {
        $online = 0;
        foreach ($booth->ledger ?? [] as $line) {
            if (($line['method'] ?? null) === 'square') {
                $online += match ($line['kind']) {
                    'payment' => $line['cents'],
                    'refund' => -$line['cents'],
                    default => 0,
                };
            }
        }

        return $online > 0;
    }

    public static function charge(array $terms, int $booth, bool $online): array
    {
        if ($terms['free'] || ! $terms['cap'] || $booth <= 0) {
            return ['vendor' => 0, 'organizer' => 0];
        }
        if (! $online) {
            return ['vendor' => 0, 'organizer' => $terms['offline_cents']];
        }
        $fee = intdiv($booth * $terms['bps'] + 5000, 10000);
        $vendor = match ($terms['payer']) {
            'vendor' => $fee,
            'organizer' => 0,
            'split' => intdiv($fee, 2),
        };

        return ['vendor' => $vendor, 'organizer' => $fee - $vendor];
    }

    /** Allocate retained cents by largest remainder. Stable ties by booth ID, then payer. */
    public static function estimate(array $terms, iterable $paidBooths): array
    {
        if (($terms['terms'] ?? 'pilot-1') === 'pilot-1') {
            $paid = is_countable($paidBooths) ? count($paidBooths) : iterator_count($paidBooths);
            $cents = MarketPlan::price($paid, $terms['discount'], $terms['free']);

            return ['paid' => $paid, 'cents' => $cents, 'gross' => $cents,
                'vendor_credit' => 0, 'organizer_credit' => 0, 'rows' => []];
        }
        $rows = [];
        foreach ($paidBooths as $booth) {
            $online = self::online($booth);
            $rows[$booth->id] = ['booth' => $booth->fee_cents, 'online' => $online]
                + self::charge($terms, $booth->fee_cents, $online);
        }
        ksort($rows, SORT_NUMERIC);
        $gross = array_sum(array_column($rows, 'vendor')) + array_sum(array_column($rows, 'organizer'));
        $cents = min($terms['cap'], $gross);
        $left = $cents;
        $remainders = [];
        foreach ($rows as $id => $row) {
            foreach (['vendor', 'organizer'] as $payer) {
                // Multiplying by the bounded cap avoids an overflowing gross * gross calculation.
                $product = $row[$payer] * $cents;
                $retained = intdiv($product, max(1, $gross));
                $rows[$id][$payer.'_credit'] = $row[$payer] - $retained;
                $left -= $retained;
                if ($gross && $product % $gross) {
                    $remainders[$id.':'.$payer] = $product % $gross;
                }
            }
        }
        arsort($remainders, SORT_NUMERIC);
        foreach (array_slice(array_keys($remainders), 0, $left) as $key) {
            [$id, $payer] = explode(':', $key);
            $rows[$id][$payer.'_credit']--;
        }

        return [
            'paid' => count($rows), 'cents' => $cents, 'gross' => $gross,
            'vendor_credit' => array_sum(array_column($rows, 'vendor_credit')),
            'organizer_credit' => array_sum(array_column($rows, 'organizer_credit')),
            'rows' => $rows,
        ];
    }
}
