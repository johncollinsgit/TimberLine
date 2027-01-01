<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Transaction;
use Illuminate\Support\Collection;

/** One policy for new posted purchases and a versioned catch-up. */
class PurchaseClassifier
{
    private const BANK = [
        'FOOD_AND_DRINK_GROCERIES' => 'groceries',
        'FOOD_AND_DRINK_RESTAURANT' => 'dining',
        'FOOD_AND_DRINK_FAST_FOOD' => 'dining',
        'FOOD_AND_DRINK_COFFEE' => 'dining',
        'TRANSPORTATION_GAS' => 'transport',
        'TRANSPORTATION_PARKING' => 'transport',
        'TRANSPORTATION_PUBLIC_TRANSIT' => 'transport',
        'RENT_AND_UTILITIES_GAS_AND_ELECTRICITY' => 'utilities',
        'RENT_AND_UTILITIES_WATER' => 'utilities',
        'RENT_AND_UTILITIES_INTERNET_AND_CABLE' => 'utilities',
        'RENT_AND_UTILITIES_TELEPHONE' => 'utilities',
        'MEDICAL_DENTAL_CARE' => 'health',
        'MEDICAL_PRIMARY_CARE' => 'health',
        'MEDICAL_EYE_CARE' => 'health',
        'BANK_FEES_OVERDRAFT_FEES' => 'fees',
        'BANK_FEES_ATM_FEES' => 'fees',
    ];

    public function choose(Transaction $tx, Collection $records, array $patterns): ?array
    {
        $name = ClassificationService::merchant($tx->merchant);
        $key = CategoryMemory::key($tx);
        $source = $tx->source;
        if (! empty($source['bank_card_payment']) || ! empty($source['import_classification']) ||
            preg_match('/^(TRANSFER|LOAN_PAYMENTS|INCOME|GOVERNMENT_AND_NON_PROFIT)_/', $source['bank_detail'] ?? '')) {
            return null;
        }
        $rules = $records->where('kind', 'rule')->filter(function ($r) use ($name) {
            $d = $r->data;

            return ($d['amount_sign'] ?? null) === -1 && ClassificationService::merchant($d['match_merchant'] ?? $d['merchant'] ?? '') === $name;
        });
        $rule = $rules->first()?->data['classification'] ?? null;
        $schedule = $records->where('kind', 'recurring')->filter(function ($r) use ($name, $tx) {
            $d = $r->data;

            return ($d['confirmed'] ?? false) && ($d['cadence'] ?? 'once') !== 'once' && ($d['account_id'] ?? null) === $tx->account_id && ($d['amount_cents'] ?? null) === $tx->amount_cents
                && ClassificationService::merchant($d['merchant'] ?? '') === $name
                && ($d['starts_on'] ?? '1900-01-01') <= $tx->posted_on->toDateString() && ($d['ends_on'] ?? '9999-12-31') >= $tx->posted_on->toDateString();
        });
        if ($schedule->count() === 1 && PaymentPatternService::identity($name)) {
            $plan = $schedule->first();
            $loan = $records->where('kind', 'debt')->filter(fn ($r) => ($r->data['recurring_record_id'] ?? null) === $plan->id);
            if ($loan->isNotEmpty()) {
                if ($loan->count() !== 1 || empty($loan->first()->data['confirmed']) || $rules->count() > 1 ||
                    ($rule && (($rule['flow'] ?? null) !== 'debt_payment' || ($rule['category'] ?? null) !== $plan->data['category']))) {
                    return null;
                }

                return ['category' => $plan->data['category'], 'flow' => 'debt_payment', 'reason' => 'Confirmed loan schedule matches the payee, account and exact amount.', 'loan_id' => $loan->first()->id];
            }
        }
        if (! $key && ! in_array($name, ['amazon prime', 'amazon prime video', 'amazon kindle', 'walmart+'], true)) {
            return null;
        }
        $pattern = $patterns[$key] ?? null;
        if ($pattern && count($pattern['votes']) >= 2) {
            return ['category' => $pattern['category'], 'reason' => 'Two separate choices for this payee on this account.', 'answers' => array_values($pattern['votes'])];
        }
        if ($pattern || $rules->count() > 1 || $schedule->count() > 1) {
            return null;
        }
        $scheduled = $schedule->first()?->data['category'] ?? null;
        if ($rule) {
            if (! in_array($rule['flow'] ?? null, ['expense', 'debt_payment'], true) || ! isset($rule['category']) ||
                ($scheduled && $scheduled !== $rule['category'])) {
                return null;
            }

            return ['category' => $rule['category'], 'flow' => $rule['flow'], 'reason' => 'Saved rule for this exact payee and direction.'];
        }
        if (! $key) {
            return match ($name) {
                'amazon prime video','amazon kindle' => ['category' => 'entertainment', 'reason' => 'The bank identified the digital video or reading service.'],
                'walmart+','amazon prime' => ['category' => 'subscriptions', 'reason' => 'The bank identified the membership service.'],
                default => null,
            };
        }
        if ($scheduled && ! in_array($scheduled, ['income', 'uncategorized', 'taxes'], true)) {
            return ['category' => $scheduled, 'reason' => 'Recurring expense with the same account, payee and amount.'];
        }
        $bank = in_array($source['bank_confidence'] ?? '', ['VERY_HIGH', 'HIGH'], true) ? self::BANK[$source['bank_detail'] ?? ''] ?? null : null;
        $clear = match (true) {
            (bool) preg_match('/^(aldi|publix|food lion|trader joe[’\x27]s|whole foods market|kroger|ingles markets)( #?\d+)?$/u', $name) => 'groceries',
            (bool) preg_match('/^(starbucks|chick-fil-a|chipotle mexican grill|domino[’\x27]s|mcdonald[’\x27]s|dunkin[’\x27]?|panera bread|panda express|tropical smoothie cafe)( #?\d+)?$/u', $name) => 'dining',
            (bool) preg_match('/\b(pizzeria|ice cream|sushi restaurant|coffee shop|coffee bar|restaurant)$/u', $name) => 'dining',
            default => null,
        };
        if (($clear && $bank && $clear !== $bank) || (! $bank && ! $clear) ||
            (! in_array($tx->category, ['uncategorized', $clear, $bank], true))) {
            return null;
        }

        return ['category' => $bank ?? $clear, 'reason' => $bank ? 'Specific bank category with high confidence.' : 'Recognized single-purpose merchant.'];
    }
}
