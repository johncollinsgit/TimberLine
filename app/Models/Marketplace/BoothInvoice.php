<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class BoothInvoice extends Model
{
    protected $table = 'marketplace_booth_invoices';

    protected $guarded = [];

    protected $hidden = ['details'];

    protected function casts(): array
    {
        return ['details' => 'encrypted:array', 'checked_at' => 'datetime', 'amount_cents' => 'integer', 'received_cents' => 'integer', 'refunded_cents' => 'integer'];
    }
}
