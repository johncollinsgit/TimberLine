<?php

namespace App\Models\Marketplace;

use App\Services\Marketplace\MonthlyAdPilot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LocalAd extends Model
{
    protected $table = 'marketplace_local_ads';

    protected $primaryKey = 'request_id';

    public $incrementing = false;

    protected $guarded = [];

    public function monthlyDelivery(): HasOne
    {
        return $this->hasOne(Operation::class, 'subject_id', 'request_id')->where('kind', MonthlyAdPilot::DELIVERY);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'maker_id');
    }
}
