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

    public function returningRole(?bool $maker = null, ?bool $organizer = null): string
    {
        $maker ??= $this->memberships()->where('active', true)->where('role', 'owner')->exists();
        $organizer ??= $this->organizesMarkets();
        if ($this->preferred_workspace === 'customer'
            || ($this->preferred_workspace === 'market' && $organizer)
            || ($this->preferred_workspace === 'maker' && $maker)) {
            return $this->preferred_workspace;
        }
        // A new maker who has never joined a shop can still finish setup.
        if ($this->preferred_workspace === 'maker' && ! $maker && ! $organizer && ! $this->memberships()->exists()) {
            return 'maker';
        }

        return $maker === $organizer ? 'customer' : ($maker ? 'maker' : 'market');
    }

    public function organizesMarkets(): bool
    {
        return MarketOrganizer::where('identity_id', $this->id)->where('status', 'approved')->exists();
    }

    public function memberships(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Membership::class, 'identity_id');
    }
}
