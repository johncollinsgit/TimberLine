<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class RateAgreement extends Model
{
    protected $table = 'marketplace_rate_agreements';

    protected $guarded = [];

    public function label(): string
    {
        return match ($this->kind) {
            \App\Services\Marketplace\MarketplaceRates::STANDARD => rtrim(rtrim(number_format($this->value / 100, 2), '0'), '.').'% standard marketplace fee plus processing',
            \App\Services\Marketplace\MarketplaceRates::US_STANDARD => '6.5% marketplace fee (5% verified Retail), plus processing and sold-item fees',
            'percentage' => number_format($this->value / 100, 2).'% marketplace fee',
            default => '$'.number_format($this->value / 100, 2).' per item',
        };
    }

    protected function casts(): array
    {
        return ['value' => 'integer', 'version' => 'integer'];
    }
}
