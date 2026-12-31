<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\RateAgreement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketplaceRates
{
    public const US_STANDARD = 'us_standard';

    public const STANDARD = 'standard_v2';

    public static function labels(?array $policy = null): array
    {
        $policy ??= PilotPolicy::current();
        $percent = fn (int $bps) => rtrim(rtrim(number_format($bps / 100, 2), '0'), '.').'%';
        $fixed = $policy['processing_cents'];

        return [
            'standard' => $percent($policy['standard_bps']),
            'retail' => $percent($policy['retail_bps']),
            'processing' => $percent($policy['processing_bps']).($fixed ? ' + '.($fixed < 100 ? $fixed.'¢' : '$'.number_format($fixed / 100, 2)) : ''),
        ];
    }

    private static function terms(array $policy): string
    {
        $labels = self::labels($policy);

        return "The marketplace fee is {$labels['standard']} of merchandise, or {$labels['retail']} while your verified Everbranch Retail benefit is active. Processing at Markets & Makers checkout is {$labels['processing']} per paid order, shared by merchandise value. No listing or per-item fee. Fees use prices before marketplace-funded discounts and exclude tax and shipping. Refunds reverse the original supplier share proportionally.";
    }

    public function publishedGlobal(): ?RateAgreement
    {
        $current = RateAgreement::where('scope_key', 'global')->latest('version')->first();

        return $current?->kind === self::STANDARD && $current->terms === self::terms(PilotPolicy::current()) ? $current : null;
    }

    public function global(): RateAgreement
    {
        if ($current = $this->publishedGlobal()) {
            return $current;
        }

        return DB::transaction(function () {
            app(MarketplaceAccess::class)->settings();
            DB::table('marketplace_settings')->where('id', 1)->lockForUpdate()->first();
            $current = RateAgreement::where('scope_key', 'global')->latest('version')->lockForUpdate()->first();
            // A concurrent publish may have won the lock after this request read its rates.
            $policy = (PilotPolicy::history()->lockForUpdate()->first()?->payload ?? []) + PilotPolicy::defaults();
            $terms = self::terms($policy);
            if ($current?->kind === self::STANDARD && $current->terms === $terms) {
                return $current;
            }

            return RateAgreement::create(['scope_key' => 'global', 'version' => ($current?->version ?? 0) + 1,
                'kind' => self::STANDARD, 'value' => $policy['standard_bps'], 'terms' => $terms]);
        });
    }

    public static function saleFees(int $unitCents, int $quantity, bool $retail, ?array $policy = null): array
    {
        $policy ??= PilotPolicy::current();
        $gross = $unitCents * $quantity;

        return self::ordinaryFees($unitCents, $quantity, self::percentage($gross, $policy[$retail ? 'retail_bps' : 'standard_bps']),
            self::percentage($gross, $policy['processing_bps']), $policy['processing_cents']);
    }

    public static function percentage(int $cents, int $basisPoints): int
    {
        return intdiv($cents * $basisPoints + 5000, 10000);
    }

    private static function ordinaryFees(int $price, int $quantity, int $marketplace, int $processingPercent, int $orderShare): array
    {
        $gross = $price * $quantity;
        $processing = $processingPercent + $orderShare;
        $maker = $gross - $marketplace - $processing;
        if ($price <= 0 || $quantity <= 0 || $maker < 0) {
            throw ValidationException::withMessages(['rate' => 'The item price must cover the applicable seller fees.']);
        }

        return ['marketplace_cents' => $marketplace, 'processing_cents' => $processing, 'sold_item_cents' => 0, 'maker_cents' => $maker];
    }

    public function resolve(Listing $listing): RateAgreement
    {
        return $this->override($listing->maker_id, $listing) ?? $this->global();
    }

    private function override(int $makerId, ?Listing $listing): ?RateAgreement
    {
        $scopes = ['maker:'.$makerId];
        if ($listing) {
            array_unshift($scopes, 'listing:'.$listing->id);
        }
        foreach ($scopes as $scope) {
            if ($rate = RateAgreement::query()->where('scope_key', $scope)->latest('version')->first()) {
                return $rate;
            }
        }

        return null;
    }

    public function amounts(int $price, RateAgreement $rate, bool $retail = false): array
    {
        if ($rate->kind === self::STANDARD) {
            $policy = PilotPolicy::current();
            $this->requireCurrentTerms($rate, $policy);
            $fees = self::saleFees($price, 1, $retail, $policy);

            return ['price_cents' => $price, 'fee_cents' => $price - $fees['maker_cents'], 'maker_cents' => $fees['maker_cents'], 'rate_id' => $rate->id, 'retail_benefit' => $retail];
        }
        if ($rate->kind === self::US_STANDARD) {
            throw ValidationException::withMessages(['rate' => 'Review the current seller terms.']);
        }
        $fee = $rate->kind === 'percentage' ? intdiv($price * $rate->value + 5000, 10000) : $rate->value;
        if ($price < 1 || $fee < 0 || $fee > $price || ($rate->kind === 'percentage' && $rate->value > 10000)) {
            throw ValidationException::withMessages(['rate' => 'The marketplace fee must be between zero and the item price.']);
        }

        return ['price_cents' => $price, 'fee_cents' => $fee, 'maker_cents' => $price - $fee, 'rate_id' => $rate->id];
    }

    private function requireCurrentTerms(RateAgreement $rate, array $policy): void
    {
        if ($rate->kind !== self::STANDARD || $rate->terms !== self::terms($policy)) {
            throw ValidationException::withMessages(['rate' => 'The seller terms changed. Review the current agreement.']);
        }
    }

    public function checkoutAmounts(Listing $listing, RateAgreement $rate): array
    {
        if ($rate->kind !== self::STANDARD) {
            return $this->amounts($listing->price_cents, $rate);
        }

        $amounts = ['price_cents' => $listing->price_cents, 'rate_id' => $rate->id, 'retail_benefit' => $listing->maker->hasRetailFeeBenefit()];
        $terms = app(MarketplaceCancellationTerms::class);
        if (config('marketplace.stripe_platform.enabled')
            && ($receipt = $terms->receipt($listing->maker_id)) && $terms->available()) {
            $amounts['recovery_receipt'] = $receipt->uuid;
        }

        return $amounts;
    }

    public function allocateOrderFees(array $lines): array
    {
        $policy = PilotPolicy::current();
        $ordinary = array_filter($lines, fn ($line) => array_key_exists('retail_benefit', $line));
        // Never use new economics with an old seller acceptance mid-checkout.
        foreach (array_unique(array_column($ordinary, 'rate_id')) as $rateId) {
            $this->requireCurrentTerms(RateAgreement::findOrFail($rateId), $policy);
        }
        foreach ($lines as $key => $line) {
            if (isset($line['pickup_terms'])) {
                $lines[$key]['pickup_reward_bps'] = $policy['pickup_reward_bps'];
            }
        }
        uasort($ordinary, fn ($a, $b) => $a['listing_id'] <=> $b['listing_id']);
        $eligible = array_sum(array_map(fn ($line) => $line['price_cents'] * $line['quantity'], $ordinary));
        $before = 0;
        $makerGross = [];
        foreach ($ordinary as $key => $line) {
            $gross = $line['price_cents'] * $line['quantity'];
            $after = $before + $gross;
            // Allocate cumulative rounded cents in listing order, including the single fixed fee.
            $percent = self::percentage($after, $policy['processing_bps']) - self::percentage($before, $policy['processing_bps']);
            $fixed = intdiv($after * $policy['processing_cents'], $eligible) - intdiv($before * $policy['processing_cents'], $eligible);
            $makerId = $line['maker_id'];
            $basisPoints = $policy[$line['retail_benefit'] ? 'retail_bps' : 'standard_bps'];
            $prior = $makerGross[$makerId][$basisPoints] ?? 0;
            $makerGross[$makerId][$basisPoints] = $prior + $gross;
            $commission = self::percentage($prior + $gross, $basisPoints) - self::percentage($prior, $basisPoints);
            $fees = self::ordinaryFees($line['price_cents'], $line['quantity'], $commission, $percent, $fixed);
            $lines[$key]['maker_total_cents'] = $fees['maker_cents'];
            $lines[$key]['maker_cents'] = intdiv($fees['maker_cents'], $line['quantity']);
            $lines[$key]['fee_cents'] = $line['price_cents'] - $lines[$key]['maker_cents'];
            $lines[$key]['fees'] = [...$fees, 'order_share_cents' => $fixed, 'commission_bps' => $basisPoints, 'policy_version' => $policy['version']];
            $before = $after;
        }
        foreach (array_diff_key($lines, $ordinary) as $key => $line) {
            $lines[$key]['maker_total_cents'] = $line['maker_cents'] * $line['quantity'];
        }

        return $lines;
    }

    public static function promotionMargin(array $line): int
    {
        return isset($line['fees']) ? $line['fees']['marketplace_cents'] + $line['fees']['sold_item_cents'] : $line['fee_cents'] * $line['quantity'];
    }

    public function accepted(Listing $listing, ?RateAgreement $rate = null): bool
    {
        return MakerAgreement::accepted($listing->maker_id, ($rate ?? $this->resolve($listing))->id);
    }

    /** A one-item illustration for the editor. Checkout still allocates processing across the order. */
    public function productEstimate(Maker $maker, ?Listing $listing): ?array
    {
        $price = (int) $listing?->price_cents;
        $rate = $this->override($maker->id, $listing);
        $standard = ! $rate || $rate->kind === self::STANDARD;
        $retail = $maker->hasRetailFeeBenefit();
        $policy = PilotPolicy::current();
        if ($standard) {
            $labels = self::labels($policy);
            $rules = ['marketplace_bps' => $policy[$retail ? 'retail_bps' : 'standard_bps'], 'marketplace_fixed' => 0,
                'processing_bps' => $policy['processing_bps'], 'processing_fixed' => $policy['processing_cents'],
                'commission' => $labels[$retail ? 'retail' : 'standard'], 'processing' => $labels['processing']];
        } elseif (in_array($rate->kind, ['percentage', 'fixed'], true)) {
            $fixed = $rate->kind === 'fixed';
            $rules = ['marketplace_bps' => $fixed ? 0 : $rate->value, 'marketplace_fixed' => $fixed ? $rate->value : 0,
                'processing_bps' => 0, 'processing_fixed' => 0,
                'commission' => $fixed ? '$'.number_format($rate->value / 100, 2).' per item' : ($rate->value / 100).'%',
                'processing' => null];
        } else {
            return null;
        }
        $fees = null;
        try {
            if ($price > 0) {
                if ($standard) {
                    $fees = self::saleFees($price, 1, $retail, $policy);
                } else {
                    $amounts = $this->amounts($price, $rate);
                    $fees = ['marketplace_cents' => $amounts['fee_cents'], 'processing_cents' => 0, 'maker_cents' => $amounts['maker_cents']];
                }
            }
        } catch (ValidationException) {
            // The seller can correct a price that does not cover the fees.
        }

        return $rules + ['fees' => $fees];
    }

    public function preview(Listing $listing): ?array
    {
        try {
            return $this->amounts($listing->price_cents, $this->resolve($listing), $listing->maker->hasRetailFeeBenefit());
        } catch (ValidationException) {
            return null;
        }
    }

    public function accept(Maker $maker, Identity $identity, RateAgreement $rate): RateAcceptance
    {
        abort_unless(Membership::query()->where('maker_id', $maker->id)->where('identity_id', $identity->id)->where('role', 'owner')->where('active', true)->exists(), 403);
        $listingOwned = str_starts_with($rate->scope_key, 'listing:') && $maker->listings()->whereKey((int) substr($rate->scope_key, 8))->exists();
        abort_unless(in_array($rate->scope_key, ['global', 'maker:'.$maker->id], true) || $listingOwned, 403);
        $latest = $rate->scope_key === 'global' ? $this->global() : RateAgreement::where('scope_key', $rate->scope_key)->latest('version')->first();
        if (! $rate->is($latest)) {
            throw ValidationException::withMessages(['rate' => 'The seller terms changed. Review the current agreement.']);
        }

        return RateAcceptance::query()->firstOrCreate(['maker_id' => $maker->id, 'rate_id' => $rate->id], ['identity_id' => $identity->id]);
    }

    public function revise(string $scope, string $kind, int $value, string $terms, int $actor): RateAgreement
    {
        if (! preg_match('/^(maker:[1-9][0-9]*|listing:[1-9][0-9]*)$/', $scope) || ! in_array($kind, ['percentage', 'fixed'], true) || $value < 0 || ($kind === 'percentage' && $value > 10000)) {
            throw ValidationException::withMessages(['rate' => 'Choose a valid scope and a percentage from 0 to 100, or a fixed amount per item.']);
        }
        if (str_starts_with($scope, 'maker:')) {
            Maker::query()->findOrFail(substr($scope, 6));
        }
        if (str_starts_with($scope, 'listing:')) {
            $listing = Listing::query()->findOrFail(substr($scope, 8));
            if ($kind === 'fixed' && $value > $listing->price_cents) {
                throw ValidationException::withMessages(['rate' => 'The fee exceeds this item price.']);
            }
        }

        return DB::transaction(function () use ($scope, $kind, $value, $terms, $actor): RateAgreement {
            // One singleton row serializes revision numbers for every scope.
            app(MarketplaceAccess::class)->settings();
            DB::table('marketplace_settings')->where('id', 1)->lockForUpdate()->first();
            $version = (int) RateAgreement::query()->where('scope_key', $scope)->max('version') + 1;
            $rate = RateAgreement::query()->create(['scope_key' => $scope, 'version' => $version, 'kind' => $kind, 'value' => $value, 'terms' => $terms, 'created_by' => $actor]);
            Audit::query()->create(['actor_user_id' => $actor, 'action' => 'rate.revised', 'subject_id' => $rate->id, 'details' => ['scope' => $scope, 'version' => $version, 'kind' => $kind, 'value' => $value]]);

            return $rate;
        });
    }
}
