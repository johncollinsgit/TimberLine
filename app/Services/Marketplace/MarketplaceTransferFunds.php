<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Illuminate\Http\Client\PendingRequest;

/** Keep the refund reserve and any unconfirmed transfer claims out of spendable USD. */
class MarketplaceTransferFunds
{
    private const LIVE_RESERVE_MINIMUM = 50000;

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
        $available = collect($balance->json('available', []))->firstWhere('currency', 'usd')['amount'] ?? null;
        abort_unless($balance->successful() && $balance->json('livemode') === $this->platform->live()
            && is_int($available) && $available - $amount - $sending >= $reserve,
            409, 'Verify available marketplace funds including the refund reserve.');

        return ['last_claim' => $lastClaim, 'reserve_cents' => $reserve, 'sending_cents' => $sending, 'available_cents' => $available];
    }

    /** Called under the shared marketplace settings lock before claiming a transfer. */
    public function assertCurrent(array $check): void
    {
        abort_if($this->reserveCents() !== $check['reserve_cents'] || Operation::where('kind', MarketplaceMakerSettlements::KIND)
            ->where('id', '>', $check['last_claim'])->exists(), 409, 'Recheck the marketplace balance before payout.');
    }
}
