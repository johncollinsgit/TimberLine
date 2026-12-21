<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\RateAgreement;

/** A maker markdown changes the selling price. A marketplace subsidy has its own budget and accounting. */
final class MakerSale
{
    public static function quote(Listing $listing, RateAgreement $rate, array $settings): ?array
    {
        $bps = $settings['maker_sale_bps'] ?? 0;
        if (! config('marketplace.maker_sale_terms') || ! is_int($bps) || $bps <= 0 || $bps > MakerAgreement::SALE_MAX_BPS ||
            ! empty($settings['promotion_bps']) || $rate->kind !== MarketplaceRates::STANDARD ||
            $listing->status !== 'approved' || $listing->maker->status !== 'approved') {
            return null;
        }

        $discount = intdiv($listing->price_cents * $bps, 10000);
        $price = $listing->price_cents - $discount;
        if ($discount < 1 || $price < 50 || ! ($receiptId = MakerAgreement::saleReceipt($listing->maker_id, $rate->id))) {
            return null;
        }

        return [
            'price_cents' => $price,
            'maker_sale' => [
                'regular_unit_cents' => $listing->price_cents,
                'discount_unit_cents' => $discount,
                'basis_points' => $bps,
                'agreement_receipt_id' => $receiptId,
            ],
        ];
    }
}
