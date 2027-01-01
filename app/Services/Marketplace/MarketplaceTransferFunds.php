<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Illuminate\Http\Client\PendingRequest;

/** Keep the refund reserve and any unconfirmed transfer claims out of spendable USD. */
class MarketplaceTransferFunds
{
    private const LIVE_RESERVE_MINIMUM = 50000;

    private const BALANCE_ERROR = 'Verify available marketplace funds including the refund reserve.';

    public function __construct(private MarketplaceStripePlatform $platform) {}

    public function reserveCents(): ?int
    {
        $value = config('marketplace.stripe_platform.refund_reserve_cents', 0);
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }
        $cents = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $this->platform->live() ? self::LIVE_RESERVE_MINIMUM : 0]]);

        return $cents === false ? null : $cents;
    }

    /** Read before the provider call. A concurrent transfer must invalidate this balance. */
    public function check(PendingRequest $client, int $amount): array
    {
        abort_if($amount <= 0, 409, 'A transfer requires a positive amount.');

        return $this->availableFunds($client, $amount);
    }

    /** Only for new pilot orders. Existing refunds and cancellations must keep working. */
    public function assertPilotFunded(array $merchant): void
    {
        abort_unless($this->platform->live() && ($merchant['livemode'] ?? null) === true
            && ($merchant['stripe_platform'] ?? false) === true, 409);
        $this->availableFunds($this->platform->forOrder($merchant), 0);
    }

    private function availableFunds(PendingRequest $client, int $amount): array
    {
        $reserve = $this->reserveCents();
        abort_if($reserve === null, 409, 'Set a valid marketplace refund reserve.');
        $claims = Operation::where('kind', MarketplaceMakerSettlements::KIND);
        $lastClaim = (int) (clone $claims)->max('id');
        $sending = 0;
        foreach ($claims->where('status', 'sending')->lazyById() as $claim) {
            $payload = $claim->payload;
            if ($payload['source'] === $this->platform->accountId() && $payload['live'] === $this->platform->live()) {
                // An ambiguous transfer may still be in flight, even if the bank balance has not moved.
                $request = $payload['request'];
                abort_unless($request['currency'] === 'usd' && is_int($request['amount']) && $request['amount'] > 0, 409);
                $sending += $request['amount'];
            }
        }
        $balance = $client->get(MarketplaceSupplierTransfers::API.'balance');
        abort_unless($balance->successful() && $balance->json('livemode') === $this->platform->live(), 409, self::BALANCE_ERROR);
        $available = $this->availableUsd($balance->json('available'), allowDebit: $amount === 0);
        $prefunding = $balance->json('refund_and_dispute_prefunding');
        abort_unless($prefunding === null || is_array($prefunding), 409, self::BALANCE_ERROR);
        $refunds = $this->availableUsd($prefunding['available'] ?? []) ?? 0;

        // Stripe restricts prefunding to refunds and disputes. Even a surplus cannot pay a maker.
        $paymentsReserve = max(0, $reserve - $refunds);
        if ($amount === 0 && $available !== null && $available < 0 && $sending === 0 && $paymentsReserve === 0) {
            // Only card entry can use sales-only coverage. Recheck the ledger and fee evidence after the quote.
            $control = app(MarketplaceCashControl::class);
            abort_unless($control->required(), 409, self::BALANCE_ERROR);
            $control->assertSale('stripe');
        } else {
            abort_unless($available !== null && $available - $amount - $sending >= $paymentsReserve, 409, self::BALANCE_ERROR);
        }

        return ['last_claim' => $lastClaim, 'reserve_cents' => $reserve, 'sending_cents' => $sending,
            'available_cents' => $available, 'refund_prefunding_cents' => $refunds, 'payments_reserve_cents' => $paymentsReserve];
    }

    private function availableUsd(mixed $balances, bool $allowDebit = false): ?int
    {
        abort_unless(is_array($balances) && array_is_list($balances), 409, self::BALANCE_ERROR);
        $usd = null;
        foreach ($balances as $balance) {
            if (($balance['currency'] ?? null) !== 'usd') {
                continue;
            }
            $amount = $balance['amount'] ?? null;
            abort_unless($usd === null && is_int($amount) && ($allowDebit || $amount >= 0), 409, self::BALANCE_ERROR);
            $usd = $amount;
        }

        return $usd;
    }

    /** Called under the shared marketplace settings lock before claiming a transfer. */
    public function assertCurrent(array $check): void
    {
        abort_if($this->reserveCents() !== $check['reserve_cents'] || Operation::where('kind', MarketplaceMakerSettlements::KIND)
            ->where('id', '>', $check['last_claim'])->exists(), 409, 'Recheck the marketplace balance before payout.');
    }
}
