<?php

use App\Services\Marketplace\MarketplacePayoutCalendar;
use Carbon\CarbonImmutable;

it('counts three US banking days from the Eastern capture date', function (string $capture, string $expected) {
    config(['marketplace.stripe_platform.business_day_payouts' => true]);
    $paid = CarbonImmutable::parse($capture, 'America/New_York')->utc();
    $day = MarketplacePayoutCalendar::eligibleAt($paid, 0);
    $run = MarketplacePayoutCalendar::nextRun($day, $paid);
    expect($day->format('Y-m-d H:i'))->toBe($expected.' 00:00')
        ->and($run->format('Y-m-d H:i'))->toBe($expected.' 08:00')
        ->and(MarketplacePayoutCalendar::runsOn($run->utc()))->toBeTrue();
})->with([
    'Friday' => ['2026-12-11 15:00', '2026-12-16'],
    'Friday UTC, Thursday Eastern' => ['2026-12-11 04:50 UTC', '2026-12-15'],
    'Saturday payment' => ['2026-12-12 14:45', '2026-12-16'],
    'Christmas' => ['2026-12-22 12:45', '2026-12-28'],
    'new year' => ['2026-12-29 12:00', '2027-01-04'],
    'MLK day' => ['2027-01-15 09:00', '2027-01-21'],
    'Presidents Day' => ['2027-02-12 11:00', '2027-02-18'],
    'spring DST' => ['2027-03-12 19:30', '2027-03-17'],
    'Memorial Day' => ['2027-05-28 16:00', '2027-06-03'],
    'Juneteenth' => ['2026-06-16 09:00', '2026-06-22'],
    'Friday before a Saturday holiday stays open' => ['2026-06-30 19:30', '2026-07-03'],
    'Sunday holiday observed Monday' => ['2027-07-02 16:30', '2027-07-08'],
    'Labor Day' => ['2026-09-04 17:00', '2026-09-10'],
    'October bank holiday' => ['2026-10-09 08:00', '2026-10-15'],
    'fall DST' => ['2026-10-30 12:00', '2026-11-04'],
    'Veterans Day' => ['2026-11-09 09:00', '2026-11-13'],
    'Thanksgiving' => ['2026-11-23 13:00', '2026-11-27'],
]);

it('rolls the estimate to the next processing window, excluding holds and already claimed days', function () {
    config(['marketplace.stripe_platform.business_day_payouts' => true]);
    $now = CarbonImmutable::parse('2026-12-24 08:00', 'America/New_York');
    $available = $now->subDay();
    $late = MarketplacePayoutCalendar::eligibleAt($now->subDays(10)->addMinute(), 14);
    expect(MarketplacePayoutCalendar::nextRun($available, $now->subSecond())->equalTo($now))->toBeTrue()
        ->and(MarketplacePayoutCalendar::nextRun($available, $now)->format('Y-m-d H:i'))->toBe('2026-12-24 08:15')
        ->and(MarketplacePayoutCalendar::nextRun($available, $now, true)->format('Y-m-d H:i'))->toBe('2026-12-28 08:00')
        ->and(MarketplacePayoutCalendar::nextRun($available, $now->setTime(23, 50))->format('Y-m-d H:i'))->toBe('2026-12-28 08:00')
        ->and(MarketplacePayoutCalendar::nextRun($late, $now)->format('Y-m-d H:i'))->toBe('2026-12-28 08:15')
        ->and(MarketplacePayoutCalendar::nextRun($now->setTime(17, 30), $now)->format('H:i'))->toBe('17:30');
});

it('defaults to the next banking-day run for a late fulfillment and skips closed dates', function () {
    $fulfilled = CarbonImmutable::parse('2026-12-24 15:32:14', 'America/New_York');
    expect(MarketplacePayoutCalendar::businessDays())->toBeTrue()
        ->and(MarketplacePayoutCalendar::scheduled($fulfilled))->toBeFalse()
        ->and(MarketplacePayoutCalendar::scheduled($fulfilled->setTime(7, 45)))->toBeFalse()
        ->and(MarketplacePayoutCalendar::scheduled($fulfilled->setTime(15, 45)->utc()))->toBeTrue()
        ->and(MarketplacePayoutCalendar::scheduled($fulfilled->addDay()->setTime(15, 45)))->toBeFalse()
        ->and(MarketplacePayoutCalendar::nextRun($fulfilled, $fulfilled)->format('Y-m-d H:i'))->toBe('2026-12-24 15:45');
});

it('keeps the legacy schedule when the rollout is off', function () {
    config(['marketplace.stripe_platform.business_day_payouts' => false]);
    $now = CarbonImmutable::parse('2026-12-22 07:50', 'America/New_York');
    expect(MarketplacePayoutCalendar::eligibleAt($now, 0)->equalTo($now))->toBeTrue()
        ->and(MarketplacePayoutCalendar::runsOn($now))->toBeFalse()
        ->and(MarketplacePayoutCalendar::scheduled($now->subDay()->setTime(8, 0)))->toBeTrue()
        ->and(MarketplacePayoutCalendar::scheduled($now->subDay()->setTime(8, 15)))->toBeFalse()
        ->and(MarketplacePayoutCalendar::nextRun($now, $now)->format('Y-m-d H:i'))->toBe('2026-12-28 08:00');
});
