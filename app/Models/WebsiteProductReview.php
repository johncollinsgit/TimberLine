<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteProductReview extends Model
{
    use HasTenantScope;

    protected $fillable = ['tenant_id', 'tenant_site_id', 'website_product_id', 'website_customer_id', 'website_order_id', 'rating', 'body'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer', 'tenant_site_id' => 'integer', 'website_product_id' => 'integer',
            'website_customer_id' => 'integer', 'website_order_id' => 'integer', 'rating' => 'integer',
            'body' => 'encrypted', 'moderated_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(WebsiteProduct::class, 'website_product_id');
    }
}
