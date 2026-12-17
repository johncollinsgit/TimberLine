<?php

use App\Models\CandleCashBalance;
use App\Models\CandleCashRedemption;
use App\Models\CandleCashReward;
use App\Models\CandleCashTransaction;
use App\Models\WebsiteOrder;
use App\Services\ManagedWebsite\WebsitePurchaseRewards;
use App\Services\Marketing\CandleCashService;
use App\Services\Marketing\PurchaseRewardCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/../../Support/SquarePurchaseFixtures.php';

test('native rewards arithmetic excludes tax and shipping and never guesses mixed refunds', function (int $subtotal, int $physical, int $discount, int $tax, int $shipping, int $refund, ?int $expected): void {
    $order = new WebsiteOrder([
        'subtotal_cents' => $subtotal, 'discount_cents' => $discount, 'tax_cents' => $tax,
        'shipping_cents' => $shipping, 'total_cents' => $subtotal - $discount + $tax + $shipping,
        'refunded_cents' => $refund,
    ]);
    expect(app(WebsitePurchaseRewards::class)->remainingMerchandise($order, $physical))->toBe($expected);
})->with([
    'discounted goods and postage' => [2000, 2000, 250, 100, 500, 0, 1750],
    'discounted merchandise refund' => [2000, 2000, 250, 0, 0, 500, 1250],
    'goods plus services' => [3000, 2000, 0, 0, 0, 0, 2000],
    'unallocated discount' => [3000, 2000, 500, 0, 0, 0, null],
    'mixed refund' => [3000, 2000, 0, 0, 0, 500, null],
    'unallocated postage' => [2000, 2000, 0, 0, 500, 500, null],
    'fully returned' => [2000, 2000, 250, 100, 500, 2350, 0],
]);

test('shared rewards ledger mechanics can be rehearsed and discarded without native checkout authority', function (): void {
    Mail::fake();
    Notification::fake();
    squarePurchaseFixture($this);
    // The existing fixture supplies example terms only. It confers no authority over Website orders.
    $terms = $this->effects->termsAt($this->tenant->id, CarbonImmutable::now());
    $example = $this->effects->reconcile($this->tenant->id, 'original-order', true)['effects'];
    $credit = PurchaseRewardCalculator::percentageMinor($example['eligible_minor'], $terms['policy']['earning_rules']['purchase_earn_bps']);
    expect($credit)->toBe($example['reward_target_minor'])->toBeGreaterThan(0);
    $wallet = app(CandleCashService::class);
    $unit = $wallet->fixedRedemptionAmount($this->tenant->id);
    $rewards = CandleCashReward::query()->pluck('id')->all();
    $before = DB::transactionLevel();
    DB::beginTransaction();
    try {
        $reward = CandleCashReward::create([
            'name' => 'Offline wallet rehearsal', 'candle_cash_cost' => $wallet->fixedRedemptionPoints($this->tenant->id),
            'reward_type' => 'coupon', 'reward_value' => $unit.'USD', 'is_active' => true,
        ]);
        $opening = $unit - $credit / 100;
        $wallet->addRewardAmountIdempotent($this->profile, $opening, 'offline_fixture', 'opening');
        foreach ([false, true] as $retry) {
            $earned = $wallet->addRewardAmountIdempotent($this->profile, $credit / 100, 'offline_fixture', 'award', 'earn');
            expect($earned['already_awarded'])->toBe($retry)->and($earned['balance'])->toBe($unit);
        }
        $issue = fn () => $wallet->requestStorefrontRedemption($this->profile, $reward, 'public_lookup', true, $this->tenant->id);
        $first = $issue();
        expect($first['ok'])->toBeTrue()->and($issue()['redemption_id'])->toBe($first['redemption_id'])
            ->and($wallet->currentBalance($this->profile))->toBe(0.0);
        $reservation = CandleCashRedemption::query()->sole();
        foreach ([true, false] as $restored) {
            $result = $wallet->cancelIssuedRedemptionAndRestoreBalance($reservation, 'Fixture cancellation', 'offline_fixture');
            expect($result['restored'])->toBe($restored)->and($wallet->currentBalance($this->profile))->toBe($unit);
        }
        foreach ([false, true] as $retry) {
            $reversal = $wallet->addRewardAmountIdempotent($this->profile, -$credit / 100, 'offline_fixture', 'reversal', 'adjustment');
            expect($reversal['already_awarded'])->toBe($retry)->and($reversal['balance'])->toBe($opening);
        }
    } finally {
        DB::rollBack($before);
    }
    expect(CandleCashBalance::query()->count())->toBe(0)->and(CandleCashTransaction::query()->count())->toBe(0)
        ->and(CandleCashRedemption::query()->count())->toBe(0)->and(CandleCashReward::query()->pluck('id')->all())->toBe($rewards);
    Http::assertNothingSent();
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});
