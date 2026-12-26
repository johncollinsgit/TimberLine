<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class SquarespaceStore extends Model
{
    protected $table = 'marketplace_squarespace_stores';

    protected $guarded = [];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $attributes = ['revision' => 1];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'access_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'refresh_token' => 'encrypted',
            'refresh_token_expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $store): void {
            if ($store->isDirty(['maker_id', 'website_id'])) {
                throw new \LogicException('The Squarespace website and maker cannot be reassigned.');
            }
        });
    }

    public function clearGrant(string $status): void
    {
        $this->update([
            'status' => $status, 'revision' => $this->revision + 1,
            'access_token' => null, 'access_token_expires_at' => null,
            'refresh_token' => null, 'refresh_token_expires_at' => null,
        ]);
    }
}
