<?php

declare(strict_types=1);

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LocalCampaign;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class MarketPerks
{
    private const STAMPS = 'marketplace_passport_stamps';

    private const CLAIMS = 'marketplace_perk_claims';

    public function __construct(
        private MarketplaceAccess $access,
        private MarketplaceOrders $orders,
        private VerifiedMarketSale $pay,
    ) {}

    /** @return list<array{source_kind:string,source_id:string,market_id:int,maker_id:int,stamped:bool}> */
    public function purchases(int $identityId): array
    {
        $this->member($identityId);
        if (! $this->optedIn($identityId)) {
            return [];
        }
        $recorded = DB::table(self::STAMPS)->where('identity_id', $identityId)->pluck('source_hash')->flip();
        $items = [];
        foreach ($this->ordersFor($identityId)->whereHas('lines.eventPickup', fn ($q) => $q->where('status', 'collected'))
            ->with('lines.eventPickup')->latest('id')->limit(20)->get() as $order) {
            foreach ($order->lines as $line) {
                $marketId = (int) $line->eventPickup?->market_id;
                $makerId = (int) $line->maker_id;
                if ($marketId && $this->collected($order, $marketId, $makerId)) {
                    $id = (string) $order->id;
                    $items[] = ['source_kind' => 'pickup', 'source_id' => $id, 'market_id' => $marketId, 'maker_id' => $makerId,
                        'stamped' => isset($recorded[$this->fingerprint('pickup', $id)])];
                    break;
                }
            }
        }
        foreach ($this->pay->recent($identityId) as $sale) {
            $items[] = ['source_kind' => 'pos', 'source_id' => $sale['sale_id'], 'market_id' => $sale['market_id'], 'maker_id' => $sale['maker_id'],
                'stamped' => isset($recorded[$this->fingerprint('pos', $sale['sale_id'])])];
        }

        return $items;
    }

    public function stamp(int $identityId, int $marketId, int $makerId, string $sourceKind, string $sourceId): int
    {
        $this->member($identityId);

        return DB::transaction(function () use ($identityId, $marketId, $makerId, $sourceKind, $sourceId) {
            $this->consent($identityId);
            $valid = match ($sourceKind) {
                'pickup' => $this->pickup($identityId, $marketId, $makerId, $sourceId),
                'pos' => $this->pay->verify($makerId, $marketId, $identityId, $sourceId),
                default => false,
            };
            if (! $valid) {
                throw ValidationException::withMessages(['purchase' => 'We couldn’t verify this purchase for a stamp.']);
            }
            // One order, one stamp. A different product or maker on the same order cannot earn another.
            $fingerprint = $this->fingerprint($sourceKind, $sourceId);
            $found = DB::table(self::STAMPS)->where('source_hash', $fingerprint)->lockForUpdate()->first();
            if ($found) {
                abort_unless((int) $found->identity_id === $identityId && (int) $found->market_id === $marketId && ! $found->voided_at, 409);

                return (int) $found->id;
            }

            return DB::table(self::STAMPS)->insertGetId([
                'identity_id' => $identityId, 'market_id' => $marketId, 'maker_id' => $makerId, 'source_kind' => $sourceKind,
                'source_hash' => $fingerprint, 'source' => Crypt::encryptString($sourceId), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    /** @return array<int, int> Market ID to currently eligible, private stamp count. */
    public function counts(int $identityId): array
    {
        $this->member($identityId);
        $totals = [];
        foreach (DB::table(self::STAMPS)->where('identity_id', $identityId)->whereNull('voided_at')->lazyById(100) as $stamp) {
            if ($this->current($stamp)) {
                $totals[$stamp->market_id] = ($totals[$stamp->market_id] ?? 0) + 1;
            }
        }

        return $totals;
    }

    public function claim(int $identityId, int $campaignId): object
    {
        $this->member($identityId);

        return DB::transaction(function () use ($identityId, $campaignId) {
            $campaign = $this->campaign($campaignId);
            $this->consent($identityId);
            $claimed = DB::table(self::CLAIMS)->where('campaign_id', $campaignId)->lockForUpdate()->get();
            if ($prior = $claimed->firstWhere('identity_id', $identityId)) {
                return $prior;
            }
            if ($claimed->sum('cost_cents') + $campaign->cost_cents > $campaign->funded_cents) {
                throw ValidationException::withMessages(['perk' => 'All funded perks for this offer have been claimed.']);
            }
            $eligible = DB::table(self::STAMPS)->where('identity_id', $identityId)->where('market_id', $campaign->market_id)
                ->whereNull('voided_at')->orderBy('id')->lockForUpdate()->get();
            $ids = [];
            foreach ($eligible as $stamp) {
                if ($this->current($stamp)) {
                    $ids[] = (int) $stamp->id;
                    if (count($ids) === $campaign->threshold) {
                        break;
                    }
                }
            }
            if (count($ids) < $campaign->threshold) {
                throw ValidationException::withMessages(['perk' => 'This offer needs more verified stamps from this market.']);
            }
            $id = DB::table(self::CLAIMS)->insertGetId(['identity_id' => $identityId, 'campaign_id' => $campaign->id,
                'cost_cents' => $campaign->cost_cents, 'code' => strtoupper(bin2hex(random_bytes(10))), 'created_at' => now(), 'updated_at' => now()]);
            // Bind this reservation to the exact evidence used, without copying receipts or display codes.
            Audit::create(['identity_id' => $identityId, 'action' => 'market.perk_claimed', 'subject_id' => $id, 'details' => ['stamps' => $ids]]);

            return DB::table(self::CLAIMS)->find($id);
        }, 3);
    }

    public function redeem(int $organizerIdentityId, int $marketId, string $code): bool
    {
        $this->member($organizerIdentityId);
        $code = strtoupper(str_replace([' ', '-'], '', trim($code)));
        abort_unless(preg_match('/^[A-F0-9]{20}$/D', $code), 404);

        return DB::transaction(function () use ($organizerIdentityId, $marketId, $code) {
            abort_unless(MarketOrganizer::where('market_id', $marketId)->where('identity_id', $organizerIdentityId)
                ->where('status', 'approved')->lockForUpdate()->first(), 403);
            $candidate = DB::table(self::CLAIMS)->where('code', $code)->first();
            abort_unless($candidate, 404);
            $campaign = $this->campaign((int) $candidate->campaign_id, $marketId);
            $claim = DB::table(self::CLAIMS)->where('campaign_id', $campaign->id)->where('code', $code)->lockForUpdate()->first();
            abort_unless($claim && hash_equals($claim->code, $code), 404);
            if ($claim->redeemed_at) {
                return false;
            }
            // Opting out of future stamps must not confiscate a funded, previously issued perk.
            abort_unless(Identity::where('active', true)->whereKey($claim->identity_id)->lockForUpdate()->first()
                && (int) $claim->cost_cents === $campaign->cost_cents, 409);
            $audit = Audit::where('action', 'market.perk_claimed')->where('subject_id', $claim->id)->where('identity_id', $claim->identity_id)->first();
            $ids = $audit?->details['stamps'] ?? [];
            $stamps = DB::table(self::STAMPS)->where('identity_id', $claim->identity_id)->where('market_id', $marketId)
                ->whereIn('id', $ids)->whereNull('voided_at')->lockForUpdate()->get();
            if ($stamps->count() !== $campaign->threshold || ! $stamps->every(fn ($stamp) => $this->current($stamp))) {
                throw ValidationException::withMessages(['perk' => 'This perk can’t be verified for redemption.']);
            }
            $updated = DB::table(self::CLAIMS)->where('id', $claim->id)->whereNull('redeemed_at')
                ->update(['redeemed_at' => now(), 'redeemed_by' => $organizerIdentityId, 'updated_at' => now()]);
            if ($updated) {
                Audit::create(['identity_id' => $organizerIdentityId, 'action' => 'market.perk_redeemed', 'subject_id' => $claim->id]);
            }

            return $updated === 1;
        }, 3);
    }

    private function member(int $identityId): void
    {
        abort_unless(request()->hasSession() && $this->access->identity(request())?->id === $identityId, 403);
    }

    private function optedIn(int $identityId, bool $lock = false): bool
    {
        return (bool) DB::table('marketplace_market_preferences')->where('identity_id', $identityId)
            ->whereNotNull('passport_at')->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    private function consent(int $identityId): void
    {
        abort_unless(Identity::where('active', true)->lockForUpdate()->find($identityId), 403);
        if (! $this->optedIn($identityId, true)) {
            throw ValidationException::withMessages(['passport' => 'Turn on your private market passport to collect stamps or claim a perk.']);
        }
    }

    private function campaign(int $id, ?int $marketId = null): LocalCampaign
    {
        $campaign = LocalCampaign::active()->where('kind', 'perk')->when($marketId !== null, fn ($q) => $q->where('market_id', $marketId))
            ->lockForUpdate()->findOrFail($id);
        abort_unless($campaign->cost_cents > 0 && $campaign->threshold > 0 && $campaign->funded_cents >= $campaign->cost_cents
            && filled($campaign->reference_hash) && filled($campaign->funding_reference)
            && hash_equals($campaign->reference_hash, hash_hmac('sha256', 'perk:'.Str::lower($campaign->funding_reference), config('app.key'))), 409);

        return $campaign;
    }

    private function fingerprint(string $kind, string $id): string
    {
        return hash_hmac('sha256', 'market-stamp:'.$kind.':'.$id, config('app.key'));
    }

    private function current(object $stamp): bool
    {
        try {
            $id = Crypt::decryptString($stamp->source);
            if (! hash_equals($stamp->source_hash, $this->fingerprint($stamp->source_kind, $id))) {
                return false;
            }

            return match ($stamp->source_kind) {
                'pickup' => $this->pickup((int) $stamp->identity_id, (int) $stamp->market_id, (int) $stamp->maker_id, $id),
                'pos' => $this->pay->recheck((int) $stamp->maker_id, (int) $stamp->market_id, (int) $stamp->identity_id, $id),
                default => false,
            };
        } catch (Throwable) {
            return false;
        }
    }

    private function ordersFor(int $identityId): Builder
    {
        return Order::where('identity_id', $identityId)->where('test_mode', false)->where('review_required', false)
            ->where('status', 'paid')->where('group_key', 'like', 'pickup:%')->where('currency', 'USD')->where('total_cents', '>', 0);
    }

    private function pickup(int $identityId, int $marketId, int $makerId, string $id): bool
    {
        if ((int) $id < 1 || (string) (int) $id !== $id) {
            return false;
        }
        $order = $this->ordersFor($identityId)->when(DB::transactionLevel() > 0, fn ($q) => $q->lockForUpdate())->find($id);

        return $order && $this->collected($order, $marketId, $makerId);
    }

    private function collected(Order $order, int $marketId, int $makerId): bool
    {
        if ($this->orders->financialReviewPending($order) || $order->lines->contains(fn ($line) => $line->refunded_quantity > 0)
            || ! Market::whereKey($marketId)->where('status', 'published')->whereNull('superseded_by_market_id')->exists()) {
            return false;
        }
        foreach ($order->lines as $line) {
            $pickup = $line->eventPickup;
            if ((int) $line->maker_id === $makerId && $line->fulfillment_status === 'fulfilled' && $line->fulfilled_at
                && $line->netMerchandiseCents() > 0 && (int) $pickup?->market_id === $marketId && $pickup->status === 'collected'
                && $pickup->collected_at && $pickup->collected_at->lte(now()) && ! $pickup->refund_key) {
                return true;
            }
        }

        return false;
    }
}
