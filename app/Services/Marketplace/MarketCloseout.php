<?php

namespace App\Services\Marketplace;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** User-reported USD for one drawer. This service never posts a payment or refund. */
class MarketCloseout
{
    public const TENDERS = ['cash' => 'Cash', 'card' => 'Credit or debit card', 'ebt' => 'Direct EBT'];

    public const PROGRAMS = ['snap' => 'SNAP tokens', 'match' => 'Matching incentives'];

    public const PAYMENTS = ['opening' => 'Already owed', 'snap' => 'SNAP redeemed', 'match' => 'Match redeemed', 'cash' => 'Paid from drawer', 'other' => 'Paid another way'];

    private const MONEY = ['nullable', 'regex:/\A[0-9]{1,7}(?:\.[0-9]{1,2})?\z/D'];

    public static function decimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).'.'.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function money(int $cents): string
    {
        return ($cents < 0 ? '−' : '').'$'.number_format(intdiv(abs($cents), 100)).'.'.substr(self::decimal($cents), -2);
    }

    private static function cents(mixed $value): int
    {
        $parts = explode('.', (string) $value);

        return ((int) $parts[0] * 100) + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    /** Opening balances are calculated from the previous signed-off day, never from a submitted hidden field. */
    public function balance(array $input, ?int $makerId, array $vendors, array $previous = [], array $existing = []): array
    {
        $rules = [
            'source' => ['required', 'in:manual,report'],
            'opening' => ['required', ...self::MONEY],
            'counted' => ['required', ...self::MONEY],
            'added' => self::MONEY, 'removed' => self::MONEY,
            'vendors' => ['sometimes', 'array', 'max:150'],
            'vendors.*' => ['array:maker_id,opening,snap,match,cash,other'],
            'vendors.*.maker_id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'complete' => ['accepted'],
        ];
        foreach (self::TENDERS as $key => $label) {
            $rules[$key.'_sales'] = $rules[$key.'_refunds'] = self::MONEY;
        }
        foreach (self::PAYMENTS as $key => $label) {
            $rules['vendors.*.'.$key] = $key === 'opening' && $previous ? 'prohibited' : self::MONEY;
        }
        if (! $makerId) {
            foreach (self::PROGRAMS as $key => $label) {
                $rules[$key.'_opening'] = $previous ? 'prohibited' : self::MONEY;
                $rules[$key.'_issued'] = $rules[$key.'_returned'] = self::MONEY;
            }
            $rules['terminal_sales'] = ['required_with:terminal_refunds', ...self::MONEY];
            $rules['terminal_refunds'] = ['required_with:terminal_sales', ...self::MONEY];
        }

        $data = Validator::make($input, $rules, [
            'regex' => 'Use dollars and up to two decimals, without a sign or currency symbol.',
            'vendors.*.maker_id.distinct' => 'Enter each vendor only once.',
            'complete.accepted' => 'The form did not arrive in full. Check the vendor rows and try again.',
            'terminal_sales.required_with' => 'Enter both central terminal amounts, including zero.',
            'terminal_refunds.required_with' => 'Enter both central terminal amounts, including zero.',
        ])->validate();
        $result = ['source' => $data['source']];
        foreach (['opening', 'counted', 'added', 'removed'] as $key) {
            $result[$key] = self::cents($data[$key] ?? 0);
        }
        $result['direct_net'] = 0;
        foreach (self::TENDERS as $key => $label) {
            $sales = $result[$key.'_sales'] = self::cents($data[$key.'_sales'] ?? 0);
            $refunds = $result[$key.'_refunds'] = self::cents($data[$key.'_refunds'] ?? 0);
            $result['direct_net'] += $result[$key.'_net'] = $sales - $refunds;
        }

        $rows = [];
        $totals = array_fill_keys(['snap', 'match', 'cash', 'paid', 'due'], 0);
        foreach ($data['vendors'] ?? [] as $row) {
            $id = (int) ($row['maker_id'] ?? 0);
            $values = [];
            foreach (self::PAYMENTS as $key => $label) {
                $values[$key] = self::cents($row[$key] ?? 0);
            }
            if (! $id && array_sum($values) === 0) {
                continue;
            }
            $carriedOnly = ! $makerId && ! isset($vendors[$id]) && (isset($existing['vendors'][$id]) || ($previous['vendors'][$id]['due'] ?? 0) > 0);
            if ($carriedOnly) {
                // Roster changes must not strand past debt or allow fresh, unconfirmed redemptions.
                $old = $existing['vendors'][$id] ?? [];
                foreach (['snap', 'match', 'opening'] as $field) {
                    if ($field === 'opening' && $previous) {
                        continue;
                    }
                    if ($values[$field] !== ($old[$field] ?? 0)) {
                        throw ValidationException::withMessages(['vendors' => 'A previous vendor can only receive payment for the balance already recorded.']);
                    }
                }
            } elseif (! isset($vendors[$id]) || ($makerId && $id !== $makerId) || isset($rows[$id])) {
                throw ValidationException::withMessages(['vendors' => 'Choose a confirmed vendor for each reimbursement. Use one row per vendor.']);
            }
            if ($previous) {
                $values['opening'] = $previous['vendors'][$id]['due'] ?? 0;
            }
            $values['paid'] = $values['cash'] + $values['other'];
            $values['due'] = $values['opening'] + $values['snap'] + $values['match'] - $values['paid'];
            if ($values['due'] < 0) {
                throw ValidationException::withMessages(['vendors' => 'The amount paid exceeds the balance for '.($vendors[$id] ?? 'vendor #'.$id).'. Check payments and the opening balance.']);
            }
            $rows[$id] = $values;
            foreach ($totals as $key => $total) {
                $totals[$key] += $values[$key];
            }
        }
        if (($makerId && ! isset($rows[$makerId])) || array_diff_key($existing['vendors'] ?? [], $rows)
            || array_diff_key(array_filter($previous['vendors'] ?? [], fn ($row) => $row['due'] > 0), $rows)) {
            throw ValidationException::withMessages(['vendors' => 'A saved vendor or outstanding reimbursement is missing. Reload before saving.']);
        }

        $result['vendors'] = $rows;
        $result['paid'] = $totals['paid'];
        $result['due'] = $totals['due'];
        $result['cash_reimbursements'] = $totals['cash'];
        $result['expected'] = $result['opening'] + $result['cash_net'] + $result['added'] - $result['removed']
            + ($makerId ? $totals['cash'] : -$totals['cash']);
        $result['variance'] = $result['counted'] - $result['expected'];
        foreach (self::PROGRAMS as $key => $label) {
            $result[$key.'_redeemed'] = $totals[$key];
            if ($makerId) {
                continue;
            }
            $opening = $result[$key.'_opening'] = $previous[$key.'_outstanding'] ?? self::cents($data[$key.'_opening'] ?? 0);
            $issued = $result[$key.'_issued'] = self::cents($data[$key.'_issued'] ?? 0);
            $returned = $result[$key.'_returned'] = self::cents($data[$key.'_returned'] ?? 0);
            $outstanding = $opening + $issued - $returned - $totals[$key];
            if ($outstanding < 0) {
                throw ValidationException::withMessages([$key.'_issued' => $label.' returned and redeemed exceed the available value by '.self::money(-$outstanding).'. Check the opening balance and today’s amounts.']);
            }
            $result[$key.'_outstanding'] = $outstanding;
        }
        if (! $makerId && isset($data['terminal_sales'])) {
            $result['terminal_sales'] = self::cents($data['terminal_sales']);
            $result['terminal_refunds'] = self::cents($data['terminal_refunds']);
            $result['terminal_variance'] = $result['terminal_sales'] - $result['terminal_refunds'] - $result['snap_issued'] + $result['snap_returned'];
        }

        $result['review'] = $result['variance'] !== 0 || ($result['terminal_variance'] ?? 0) !== 0 ? 'check' : 'balanced';

        return $result;
    }
}
