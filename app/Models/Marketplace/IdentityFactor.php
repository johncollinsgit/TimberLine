<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class IdentityFactor extends Model
{
    protected $table = 'marketplace_identity_factors';

    protected $primaryKey = 'identity_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $hidden = ['secret', 'recovery_hashes', 'password_hash'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'version' => 'integer', 'last_counter' => 'integer', 'recovery_hashes' => 'array'];
    }
}
