<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use Carbon\CarbonImmutable;

/** Verified invoices only. A renewal never changes the amount or date of an older receipt. */
final class MakerPlusReceipts
{
    public function __construct(private readonly MarketplaceStripePlatform $platform) {}

    public function forPayer(int $makerId, int $identityId): array
    {
        return array_reverse($this->verified(CarbonImmutable::now(), $makerId, $identityId));
    }

    public function forReport(CarbonImmutable $to): array
    {
        if (! $this->platform->live() || ! filled($this->platform->accountId())) {
            return [];
        }

        return array_filter($this->verified($to), fn ($receipt) => empty($receipt['review']));
    }

    private function verified(CarbonImmutable $to, ?int $makerId = null, ?int $identityId = null): array
    {
        $audits = Audit::query()->from('marketplace_audits as a')
            ->join(MakerPlusBilling::TABLE.' as s', 's.uuid', '=', 'a.details->attempt')
            ->join('marketplace_payment_events as e', fn ($join) => $join->on('e.event_id', '=', 'a.details->event')
                ->on('e.merchant_key', '=', 's.account_id'))
            ->whereColumn('a.subject_id', 's.maker_id')->where('a.action', 'maker_plus.reconciled')
            ->when($makerId !== null, fn ($query) => $query->where('s.maker_id', $makerId)->where('s.identity_id', $identityId))
            ->where('s.livemode', $this->platform->live())->where('s.account_id', $this->platform->accountId())
            ->where('s.platform_fingerprint', $this->platform->fingerprint())
            ->where('e.provider', MakerPlusBillingEvents::PROVIDER)->where('e.status', 'processed')
            ->where('a.created_at', '<=', $to->utc())
            ->orderBy('a.id')->select(['a.details', 'a.created_at', 's.maker_id', 's.session_id', 's.created_at as checkout_at'])->cursor();

        $invoices = [];
        foreach ($audits as $audit) {
            $receipt = $audit->details;
            $invoice = $receipt['invoice'] ?? null;
            if (! $invoice || empty($receipt['charge'])) {
                continue;
            }
            if (($receipt['status'] ?? null) === 'review') {
                $invoices[$invoice]['review'] = true;

                continue;
            }
            $offer = MakerPlusOffer::tryFrom((string) ($receipt['offer'] ?? MakerPlusOffer::Original->value));
            $cents = $receipt['subtotal_cents'] ?? null;
            $tax = $receipt['tax_cents'] ?? null;
            if (($receipt['status'] ?? null) !== 'active' || ! $offer || $cents !== $offer->cents() || ! is_int($tax)
                || $tax < 0 || $cents + $tax !== ($receipt['total_cents'] ?? null)) {
                continue;
            }
            $invoices[$invoice] ??= [];
            unset($invoices[$invoice]['review']);
            $invoices[$invoice] += ['date' => $audit->created_at->toImmutable(),
                'plus_cents' => $cents, 'plus_tax_cents' => $tax];
            if ($makerId === null) {
                // Keep attribution internal to reporting. A renewal keeps the original Checkout start.
                $invoices[$invoice] += [
                    'maker_id' => (int) $audit->maker_id,
                    'checkout_at' => $audit->checkout_at && str_starts_with((string) $audit->session_id, 'cs_live_')
                        ? CarbonImmutable::parse($audit->checkout_at, 'UTC') : null,
                ];
            }
        }

        return array_values(array_filter($invoices, fn ($receipt) => isset($receipt['date'])));
    }
}
