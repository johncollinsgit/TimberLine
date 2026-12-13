<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalCampaign extends Model
{
    protected $table = 'marketplace_local_campaigns';

    protected $guarded = [];

    protected $hidden = ['funding_reference', 'reference_hash', 'actor_id'];

    protected function casts(): array
    {
        return [
            'funding_reference' => 'encrypted', 'paused_at' => 'datetime', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
            'funded_cents' => 'integer', 'cost_cents' => 'integer', 'placement_cents' => 'integer', 'threshold' => 'integer',
        ];
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class, 'market_id');
    }

    public function label(): string
    {
        return match ($this->kind) {
            'sponsored' => 'Sponsored by '.$this->sponsor,
            'perk' => 'Perk funded by '.$this->sponsor,
            default => 'Editor’s pick',
        };
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('paused_at')->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->whereHas('market', fn ($market) => $market->where('status', 'published')
                ->whereNull('superseded_by_market_id')->where('ends_at', '>', now()));
    }
}
