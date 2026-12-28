<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class MarketDraft extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['details'];

    protected function casts(): array
    {
        return ['details' => 'encrypted:array', 'submitted_at' => 'immutable_datetime'];
    }

    public function scopeForOwner(Builder $query, int $maker, int $identity): Builder
    {
        return $query->where('maker_id', $maker)->where('identity_id', $identity);
    }

    protected function setKeysForSaveQuery($query)
    {
        return parent::setKeysForSaveQuery($query)->forOwner($this->maker_id, $this->identity_id);
    }
}
