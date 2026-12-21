<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class ProductReviewReport extends Model
{
    protected $table = 'marketplace_product_review_reports';

    public $timestamps = false;

    protected $guarded = [];
}
