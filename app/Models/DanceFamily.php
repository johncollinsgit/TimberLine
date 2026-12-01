<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DanceFamily extends Model
{
    protected $fillable = ['tenant_id', 'email'];

    public static function verifiedEmail(Tenant $tenant, string $email): self
    {
        return self::query()->firstOrCreate(['tenant_id' => $tenant->id, 'email' => strtolower(trim($email))]);
    }
}
