<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Statement;
use Illuminate\Support\Facades\DB;

class MarketplaceCardDisputes
{
    private const REVIEW = 'Review the original Stripe card dispute before paying the maker.';

    public function refreshStatement(Statement $statement): void
    {
        if ($statement->fresh()?->status === 'paid') {
            return;
        }
        $lineIds = $statement->entries()->select('order_line_id');
        Order::where('provider', 'stripe')->where('test_mode', false)
            ->whereHas('lines', fn ($lines) => $lines->whereIn('id', $lineIds))
            ->with('checkout')->eachById(fn (Order $order) => $this->beforeTransfer($order, $statement->maker_id));
    }

    /** Manual and scheduled payments share the original charge's dispute and refund checks. */
    public function beforeTransfer(Order $order, ?int $makerId = null): void
    {
        $this->refresh($order);
        $checkout = $order->checkout;
        if (($checkout->snapshot['merchant']['stripe_platform'] ?? false) === true) {
            abort_unless($checkout->provider === 'stripe' && $checkout->status === 'paid'
                && filled($checkout->provider_payment_ref)
                && $checkout->provider_payment_ref === ($checkout->provider_cart['payment_intent_id'] ?? null)
                && ($checkout->snapshot['merchant']['livemode'] ?? null) === ! $order->test_mode, 409);
            app(MarketplaceNativeCheckout::class)->reconcileRefunds($order, true);
            app(MarketplaceRefundRecovery::class)->verifyBeforeTransfer($order, $makerId);
        }
    }

    public function refresh(Order $order, ?string $expectedId = null, bool $reported = false): void
    {
        $checkout = $order->checkout;
        $intent = $checkout->provider_payment_ref;
        $merchant = $checkout->snapshot['merchant'];
        $response = filled($intent) ? rescue(fn () => app(MarketplaceNativeCheckout::class)->client($merchant)
            ->get('https://api.stripe.com/v1/disputes', ['payment_intent' => $intent, 'limit' => 100]), null, false) : null;
        $cases = [];
        $verified = $response?->successful() && $response->json('has_more') === false && is_array($response->json('data'));
        foreach ($verified ? $response->json('data') : [] as $row) {
            if (($row['payment_intent'] ?? null) !== $intent || ($row['livemode'] ?? null) !== $merchant['livemode']
                || ! is_string($row['status'] ?? null) || ! is_string($row['id'] ?? null)
                || ! preg_match('/^(?:du|dp)_[A-Za-z0-9]+$/D', $row['id'])) {
                $verified = false;
                break;
            }
            $cases[$row['id']] = $row['status'];
        }
        $verified = $verified && ($expectedId === null || isset($cases[$expectedId]));
        $verified = DB::transaction(function () use ($order, $cases, $verified, $reported, $expectedId): bool {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $details = $locked->fulfillment_details ?? [];
            $previous = $details['stripe_disputes'] ?? null;
            $historyExpected = $reported || $expectedId !== null || ($previous['history_expected'] ?? false);
            $verified = $verified && (! $historyExpected || $cases !== []) && ! array_diff_key($previous['cases'] ?? [], $cases);
            $held = ! $verified || (bool) array_diff($cases, ['won', 'warning_closed', 'prevented']);
            if (! $held && ! $previous) {
                return true;
            }
            if ($held) {
                $observed = $verified ? $cases : ($previous['cases'] ?? []) + $cases;
                if ($expectedId !== null && ! isset($observed[$expectedId])) {
                    $observed[$expectedId] = 'reported';
                }
                $details['stripe_disputes'] = ['verified' => $verified, 'history_expected' => $historyExpected, 'cases' => $observed];
                if (! $locked->review_required) {
                    $locked->review_reason = self::REVIEW;
                }
                $locked->review_required = true;
                $entries = LedgerEntry::whereIn('order_line_id', $locked->lines()->select('id'));
                Statement::whereIn('id', (clone $entries)->whereNotNull('statement_id')->select('statement_id'))
                    ->where('status', 'approved')->update(['status' => 'review', 'approved_at' => null, 'approved_by' => null]);
                $entries->whereNull('statement_id')->whereNotNull('eligible_at')->update(['eligible_at' => null]);
            } else {
                unset($details['stripe_disputes']);
                if ($locked->review_reason === self::REVIEW) {
                    $locked->review_required = false;
                    $locked->review_reason = null;
                }
            }
            $locked->fulfillment_details = $details;
            $locked->save();
            if (! $held) {
                app(MarketplaceOrders::class)->releaseEarnings($locked);
            }

            return $verified;
        });
        abort_unless($verified, 503, 'The original merchant’s card dispute history needs verification.');
    }
}
