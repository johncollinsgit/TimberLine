<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class StoreLink extends Model
{
    public const PLATFORMS = [
        'shopify' => 'Shopify', 'wix' => 'Wix', 'squarespace' => 'Squarespace', 'square' => 'Square',
        'etsy' => 'Etsy', 'woocommerce' => 'WooCommerce', 'other' => 'Other',
    ];

    protected $table = 'marketplace_store_links';

    protected $guarded = [];

    public function maker()
    {
        return $this->belongsTo(Maker::class);
    }
}
