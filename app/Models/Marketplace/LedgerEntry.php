<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LedgerEntry extends Model
{
    protected $table = 'marketplace_ledger_entries';

    protected $guarded = [];

    public function scopeLiveForMaker(Builder $query, int $makerId): Builder
    {
        $lines = OrderLine::where('maker_id', $makerId)->whereHas('order', fn ($order) => $order->where('test_mode', false))->select('id');

        return $query->where('maker_id', $makerId)->whereIn('order_line_id', $lines);
    }

    protected function casts(): array
    {
        return ['eligible_at' => 'datetime', 'amount_cents' => 'integer'];
    }
}
