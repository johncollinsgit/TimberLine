<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class MakerMessage extends Model
{
    protected $table = 'marketplace_maker_messages';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['body'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'created_at' => 'datetime', 'from_maker' => 'boolean'];
    }
}
