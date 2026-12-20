<?php

namespace App\Services\Marketplace;

final class MarketplacePilotParticipants
{
    /** One malformed ID closes the entire list. Never coerce names, ranges, wildcards or partial IDs. */
    public static function entries(string $key, int $parts = 1): array
    {
        $value = config('marketplace.stripe_platform.'.$key);
        if (! is_string($value)) {
            return [];
        }
        $entries = array_map('trim', explode(',', $value));
        foreach ($entries as $entry) {
            $ids = explode(':', $entry);
            if (count($ids) !== $parts) {
                return [];
            }
            foreach ($ids as $id) {
                if ((int) $id < 1 || (string) (int) $id !== $id) {
                    return [];
                }
            }
        }

        return $entries;
    }

    /** Maker approval is independent of checkout. Existing transfers and recipient management stay recoverable. */
    public static function permitsPayout(?int $makerId, bool $live): bool
    {
        if (! $live && config('marketplace.stripe_platform.pilot_payout_maker_ids') === null) {
            return true;
        }

        $makers = self::entries('pilot_payout_maker_ids');

        return $makerId === null ? $makers !== [] : in_array((string) $makerId, $makers, true);
    }
}
