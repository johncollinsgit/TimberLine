<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class Identity extends Model
{
    protected $table = 'marketplace_identities';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function returningRole(): string
    {
        if (in_array($this->preferred_workspace, ['maker', 'market', 'customer'], true)) {
            return $this->preferred_workspace;
        }

        $maker = $this->memberships()->where('active', true)->where('role', 'owner')->exists();
        $organizer = MarketOrganizer::where('identity_id', $this->id)->where('status', 'approved')->exists();

        return $maker === $organizer ? 'customer' : ($maker ? 'maker' : 'market');
    }

    public function memberships(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Membership::class, 'identity_id');
    }
}
