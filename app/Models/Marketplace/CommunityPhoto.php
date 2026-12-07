<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class CommunityPhoto extends Model
{
    protected $table = 'marketplace_community_photos';

    protected $primaryKey = 'entry_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['jpeg'];
}
