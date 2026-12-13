<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickupAsk extends Model
{
    protected $table = 'marketplace_pickup_asks';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'expires_at' => 'datetime'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(PickupOffer::class, 'offer_id');
    }

    public function approvalHash(PickupOffer $offer, string $agreement): string
    {
        if (! $offer->requiresReadinessConfirmation()) {
            return $agreement;
        }

        return hash('sha256', json_encode(['ready-by', $this->id, $this->quantity, $agreement, $offer->listing->lead_time], JSON_THROW_ON_ERROR));
    }

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class, 'identity_id');
    }

    public function checkout(): BelongsTo
    {
        return $this->belongsTo(Checkout::class, 'checkout_id');
    }
}
