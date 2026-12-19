<?php

namespace App\Services\Marketplace;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** US maker transfers. Dates here describe release to Stripe, not bank arrival. */
final class MarketplacePayoutCalendar
{
    public const ZONE = 'America/New_York';

    private const OPEN = '08:00';

    public static function businessDays(): bool
    {
        return config('marketplace.stripe_platform.business_day_payouts') === true;
    }

    public static function eligibleAt(CarbonInterface $paid, int $holdDays): CarbonImmutable
    {
        $hold = $paid->toImmutable()->addDays($holdDays);
        if (! self::businessDays()) {
            return $hold;
        }

        // Capture is day zero in Eastern time. Fulfillment is checked separately.
        $day = $paid->toImmutable()->timezone(self::ZONE)->startOfDay();
        for ($remaining = 3; $remaining > 0;) {
            $day = $day->addDay();
            if (self::bankDay($day)) {
                $remaining--;
            }
        }

        return $day->greaterThan($hold) ? $day : $hold;
    }

    public static function runsOn(CarbonInterface $when): bool
    {
        $day = $when->toImmutable()->timezone(self::ZONE);

        return self::businessDays() ? self::bankDay($day) : $day->isMonday();
    }

    public static function scheduled(CarbonInterface $when): bool
    {
        $local = $when->toImmutable()->timezone(self::ZONE);
        $time = $local->format('H:i');

        return self::runsOn($local) && (self::businessDays()
            ? $time >= self::OPEN && $local->minute % 15 === 0
            : $time === self::OPEN);
    }

    public static function nextRun(CarbonInterface $after, CarbonInterface $now, bool $claimedToday = false): CarbonImmutable
    {
        $today = $now->toImmutable()->timezone(self::ZONE);
        $earliest = $after->gt($now) ? $after->toImmutable()->timezone(self::ZONE) : $today;
        $run = $earliest->startOfDay()->setTimeFromTimeString(self::OPEN);
        if (self::businessDays() && $earliest->gte($run)) {
            $run = $earliest->startOfHour()->addMinutes(intdiv($earliest->minute, 15) * 15);
            if ($run->lt($after) || $run->lte($now)) {
                $run = $run->addMinutes(15);
            }
            if ($run->format('H:i') < self::OPEN) {
                $run = $run->setTimeFromTimeString(self::OPEN);
            }
        }
        while ($run->lt($after) || $run->lte($now) || ($claimedToday && $run->isSameDay($today)) || ! self::scheduled($run)) {
            $run = $run->addDay()->setTimeFromTimeString(self::OPEN);
        }

        return $run;
    }

    /** Federal Reserve Banks observe Sunday holidays on Monday and stay open on the Friday before a Saturday holiday. */
    private static function bankDay(CarbonImmutable $day): bool
    {
        if ($day->isWeekend()) {
            return false;
        }

        $fixed = ['01-01', '06-19', '07-04', '11-11', '12-25'];
        if (in_array($day->format('m-d'), $fixed, true)
            || ($day->isMonday() && in_array($day->subDay()->format('m-d'), $fixed, true))) {
            return false;
        }

        if ($day->isThursday() && $day->month === 11 && $day->day >= 22 && $day->day <= 28) {
            return false;
        }

        return ! $day->isMonday() || ! match ($day->month) {
            1, 2 => $day->day >= 15 && $day->day <= 21,
            5 => $day->day >= 25,
            9 => $day->day <= 7,
            10 => $day->day >= 8 && $day->day <= 14,
            default => false,
        };
    }
}
