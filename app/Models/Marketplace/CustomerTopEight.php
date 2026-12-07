<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class CustomerTopEight extends Model
{
    protected $table = 'marketplace_customer_top_eights';

    protected $primaryKey = 'identity_id';

    public $timestamps = false;

    public $incrementing = false;

    protected $fillable = ['identity_id', 'maker_ids', 'share_key'];

    protected function casts(): array
    {
        return ['maker_ids' => 'array'];
    }
}
