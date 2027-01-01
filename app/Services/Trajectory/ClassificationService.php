<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;

class ClassificationService
{
    public function suggest(Space $space, string $merchant, int $amount, ?string $providerCategory = null): array
    {
        $normalized = self::merchant($merchant);
        foreach (CategoryMemory::enabled($space) ? [] : Record::query()->where('space_id', $space->id)->where('kind', 'rule')->where('active', true)->orderByDesc('id')->get() as $rule) {
            if (($rule->data['classification']['flow'] ?? null) === EconomicActivityService::TAX_FLOW) {
                continue; // Receipt-bound tax purpose can never propagate by agency name.
            }
            if (array_key_exists('amount_sign', $rule->data) && $rule->data['amount_sign'] !== ($amount <=> 0)) {
                continue;
            }
            if (self::merchant($rule->data['match_merchant'] ?? $rule->data['merchant']) === $normalized) {
                return [...$rule->data['classification'], 'reviewed' => true, 'explanation' => 'Your exact merchant rule: '.$rule->name];
            }
        }
        $ambiguous = self::isAmbiguousMerchant($merchant);
        $category = in_array($providerCategory, app(WorkspaceService::class)->categories($space), true) ? $providerCategory : 'uncategorized';
        $flow = match (true) {
            $amount > 0 && self::isTransferMerchant($merchant) => 'transfer',
            $amount > 0 && $category === 'uncategorized' => 'unclassified_deposit',
            $amount > 0 && ($category === 'income' || isset($space->settings['income_categories'][$category])) => 'income',
            $amount > 0 => 'refund',
            default => 'expense',
        };

        return [
            'category' => $category,
            'flow' => $flow,
            'reviewed' => ! $ambiguous && $category !== 'uncategorized',
            'face_punched' => false,
            'bullshit_spending' => false, // The owner confirms profile matches in transaction review.
            'explanation' => $ambiguous ? 'Mixed-purpose merchant or possible transfer. Review the purpose.' : ($category === 'uncategorized' ? 'Insufficient evidence. Review required.' : 'Provider category; editable in review.'),
        ];
    }

    public static function isAmbiguousMerchant(string $merchant): bool
    {
        return (bool) preg_match('/\b(amazon|amzn|walmart|wal-mart|target|ebay|etsy|costco|shopify|sam(?:\'|’)?s[\s-]*club|paypal|venmo|zelle|cash app|transfer|payment|square|sq)\b/i', $merchant);
    }

    public static function isTransferMerchant(string $merchant): bool
    {
        return (bool) preg_match('/\b(?:funds\s+transfer|webxfr|moneylink|cashout)\b/i', $merchant);
    }

    /** A bank description can supply a Match control without changing the source flow. */
    public static function possibleTransfer(string $merchant): bool
    {
        return self::isTransferMerchant($merchant) || self::merchant($merchant) === 'transfer' || (bool) preg_match('/\b(?:(?:internal|bank|online)\s+transfer|transfer\s+(?:to|from)\s+(?:checking|savings|account))\b/i', $merchant);
    }

    public static function merchant(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower($value)));
    }
}
