<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Maker extends Model
{
    protected $table = 'marketplace_makers';

    protected $guarded = [];

    protected $hidden = ['private_details'];

    public function scopeRecentlyOpened(Builder $query): Builder
    {
        $window = [now()->subDays(30), now()];

        return $query->whereBetween('approved_at', $window)->whereBetween('created_at', $window);
    }

    public function channelArt(): ?string
    {
        $path = 'images/marketplace/channels/'.$this->slug;

        return preg_match('/^[a-z0-9-]+$/D', $this->slug) && is_file(public_path($path.'-cover.webp')) ? '/'.$path : null;
    }

    public function avatarUrl(): ?string
    {
        $art = $this->channelArt();

        return $art ? $art.'-avatar.webp' : ($this->image_url ?? null);
    }

    public function videoTrustVersion(): ?string
    {
        return $this->status === 'approved' ? ($this->private_details['video_trust']['version'] ?? null) : null;
    }

    public function hasRetailFeeBenefit(): bool
    {
        $benefit = $this->private_details['retail_fee_benefit'] ?? [];
        $expires = $benefit['expires_at'] ?? null;

        return $this->status === 'approved' && ! empty($benefit['verified_by']) && is_string($expires)
            && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/D', $expires)
            && (strtotime($expires) ?: 0) > now()->timestamp;
    }

    protected function casts(): array
    {
        return ['private_details' => 'encrypted:array', 'approved_at' => 'datetime'];
    }

    public function listings(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Listing::class, 'maker_id');
    }

    public function memberships(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Membership::class, 'maker_id');
    }
}
