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

    public function global(): RateAgreement
    {
        $current = RateAgreement::where('scope_key', 'global')->latest('version')->first();
        if ($current?->kind === self::US_STANDARD) {
            return $current;
        }

        return RateAgreement::firstOrCreate(['scope_key' => 'global', 'version' => ($current?->version ?? 0) + 1], [
            'kind' => self::US_STANDARD, 'value' => 650,
            'terms' => 'For U.S. marketplace sales, the marketplace fee is 6.5% of merchandise, or 5% while your verified Everbranch Retail benefit is active. Processing is 3% of merchandise plus $0.25 per paid order, shared across eligible items by merchandise value. A $0.20 fee applies per unit sold. Listings are free. Fees use prices before marketplace-funded discounts and exclude tax and shipping. Refunds reverse the original supplier share proportionally.',
        ]);
    }

    public static function saleFees(int $unitCents, int $quantity, bool $retail): array
    {
        $gross = $unitCents * $quantity;

        return self::ordinaryFees($unitCents, $quantity, self::percentage($gross, $retail ? 500 : 650), self::percentage($gross, 300), 25);
    }

    private static function percentage(int $cents, int $basisPoints): int
    {
        return intdiv($cents * $basisPoints + 5000, 10000);
    }

    private static function ordinaryFees(int $price, int $quantity, int $marketplace, int $processingPercent, int $orderShare): array
    {
        $gross = $price * $quantity;
        $processing = $processingPercent + $orderShare;
        $items = 20 * $quantity;
        $maker = $gross - $marketplace - $processing - $items;
        if ($price <= 0 || $quantity <= 0 || $maker < 0) {
            throw ValidationException::withMessages(['rate' => 'The item price must cover the applicable seller fees.']);
        }

        return ['marketplace_cents' => $marketplace, 'processing_cents' => $processing, 'sold_item_cents' => $items, 'maker_cents' => $maker];
    }

    public function resolve(Listing $listing): RateAgreement
    {
        foreach (['listing:'.$listing->id, 'maker:'.$listing->maker_id] as $scope) {
            if ($rate = RateAgreement::query()->where('scope_key', $scope)->latest('version')->first()) {
                return $rate;
            }
        }

        return $this->global();
    }

    public function amounts(int $price, RateAgreement $rate, bool $retail = false): array
    {
        if ($rate->kind === self::US_STANDARD) {
            $fees = self::saleFees($price, 1, $retail);

            return ['price_cents' => $price, 'fee_cents' => $price - $fees['maker_cents'], 'maker_cents' => $fees['maker_cents'], 'rate_id' => $rate->id, 'retail_benefit' => $retail];
        }
        $fee = $rate->kind === 'percentage' ? intdiv($price * $rate->value + 5000, 10000) : $rate->value;
        if ($price < 1 || $fee < 0 || $fee > $price || ($rate->kind === 'percentage' && $rate->value > 10000)) {
            throw ValidationException::withMessages(['rate' => 'The marketplace fee must be between zero and the item price.']);
        }

        return ['price_cents' => $price, 'fee_cents' => $fee, 'maker_cents' => $price - $fee, 'rate_id' => $rate->id];
    }

    public function checkoutAmounts(Listing $listing, RateAgreement $rate): array
    {
        if ($rate->kind !== self::US_STANDARD) {
            return $this->amounts($listing->price_cents, $rate);
        }

        return ['price_cents' => $listing->price_cents, 'rate_id' => $rate->id, 'retail_benefit' => $listing->maker->hasRetailFeeBenefit()];
    }

    public function allocateOrderFees(array $lines): array
    {
        $ordinary = array_filter($lines, fn ($line) => array_key_exists('retail_benefit', $line));
        uasort($ordinary, fn ($a, $b) => $a['listing_id'] <=> $b['listing_id']);
        $eligible = array_sum(array_map(fn ($line) => $line['price_cents'] * $line['quantity'], $ordinary));
        $before = 0;
        $makerGross = [];
        foreach ($ordinary as $key => $line) {
            $gross = $line['price_cents'] * $line['quantity'];
            $after = $before + $gross;
            // Allocate cumulative rounded cents in listing order, including the single fixed fee.
            $percent = self::percentage($after, 300) - self::percentage($before, 300);
            $fixed = intdiv($after * 25, $eligible) - intdiv($before * 25, $eligible);
            $makerId = $line['maker_id'];
            $basisPoints = $line['retail_benefit'] ? 500 : 650;
            $prior = $makerGross[$makerId][$basisPoints] ?? 0;
            $makerGross[$makerId][$basisPoints] = $prior + $gross;
            $commission = self::percentage($prior + $gross, $basisPoints) - self::percentage($prior, $basisPoints);
            $fees = self::ordinaryFees($line['price_cents'], $line['quantity'], $commission, $percent, $fixed);
            $lines[$key]['maker_total_cents'] = $fees['maker_cents'];
            $lines[$key]['maker_cents'] = intdiv($fees['maker_cents'], $line['quantity']);
            $lines[$key]['fee_cents'] = $line['price_cents'] - $lines[$key]['maker_cents'];
            $lines[$key]['fees'] = [...$fees, 'order_share_cents' => $fixed];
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
        return RateAcceptance::query()->where('maker_id', $listing->maker_id)->where('rate_id', ($rate ?? $this->resolve($listing))->id)->exists();
    }

    public function preview(Listing $listing): ?array
    {
        try {
            return $this->amounts($listing->price_cents, $this->resolve($listing), $listing->maker->hasRetailFeeBenefit());
        } catch (ValidationException) {
            return null;
        }
    }

    public function accept(Maker $maker, Identity $identity, RateAgreement $rate): void
    {
        abort_unless(Membership::query()->where('maker_id', $maker->id)->where('identity_id', $identity->id)->where('role', 'owner')->where('active', true)->exists(), 403);
        $listingOwned = str_starts_with($rate->scope_key, 'listing:') && $maker->listings()->whereKey((int) substr($rate->scope_key, 8))->exists();
        abort_unless(in_array($rate->scope_key, ['global', 'maker:'.$maker->id], true) || $listingOwned, 403);
        RateAcceptance::query()->firstOrCreate(['maker_id' => $maker->id, 'rate_id' => $rate->id], ['identity_id' => $identity->id]);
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
