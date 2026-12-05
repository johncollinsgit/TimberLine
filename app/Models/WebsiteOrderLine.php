<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

class WebsiteOrderLine extends Model
{
    use HasTenantScope;

    protected $guarded = [];

    public function invoiceTitle(): string
    {
        $variant = data_get($this->snapshot, 'variant_title');

        return filled($variant) && $variant !== 'Default' && $variant !== $this->title
            ? $this->title.' · '.$variant
            : $this->title;
    }

    /** Use only public finish labels from the issued line, never a customer's free text. */
    public function carolinaLiftFinish(): ?string
    {
        if ($this->product_type !== 'physical' || data_get($this->snapshot, 'product_handle') !== 'lift-barrel') {
            return null;
        }
        $finish = data_get($this->snapshot, 'variant_title');
        $publicFinishes = ['Natural wood with black bands', 'Dark walnut with antique bands', 'Burnt wood with black bands'];

        return in_array($finish, $publicFinishes, true) ? $finish : null;
    }

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'website_order_id' => 'integer', 'website_product_variant_id' => 'integer', 'quantity' => 'integer', 'unit_price_cents' => 'integer', 'line_total_cents' => 'integer', 'snapshot' => 'array'];
    }
}
