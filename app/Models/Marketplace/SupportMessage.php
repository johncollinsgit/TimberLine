<?php

namespace App\Models\Marketplace;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

class SupportMessage extends Model
{
    use HasTenantScope;

    protected $table = 'marketplace_support_messages';

    protected $guarded = [];

    protected $hidden = ['body', 'sender', 'media', 'provider_id'];

    protected function casts(): array
    {
        return ['sender' => 'encrypted', 'body' => 'encrypted', 'media' => 'encrypted:array', 'read_at' => 'datetime'];
    }
}
