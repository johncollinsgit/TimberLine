<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

class WebsitePayment extends Model
{
    use HasTenantScope;

    protected $guarded = [];

    public function hasUnresolvedChargeReview(int $confirmedRefundCents): bool
    {
        $review = $this->metadata['charge_review'] ?? [];

        return ($review['disputed'] ?? false) || ($review['refunded_cents'] ?? 0) > $confirmedRefundCents;
    }

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'website_order_id' => 'integer', 'amount_cents' => 'integer', 'metadata' => 'array'];
    }
}
