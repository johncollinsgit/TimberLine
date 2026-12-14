<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class MarketCall extends Model
{
    protected $table = 'marketplace_market_calls';

    protected $primaryKey = 'market_id';

    public $incrementing = false;

    protected $guarded = [];

    public const MODES = [
        'listing' => 'Listing only',
        'external' => 'Apply on another site',
        'invite' => 'Invitation only',
        'hosted' => 'Apply on Markets and Makers',
    ];

    protected function casts(): array
    {
        return ['closes_at' => 'datetime', 'details' => 'array', 'revision' => 'integer', 'capacity' => 'integer'];
    }

    public function accepting(Market $market): bool
    {
        return $this->mode === 'hosted' && $market->status === 'published' && ! $market->superseded_by_market_id
            && $market->starts_at->isFuture() && (! $this->closes_at || $this->closes_at->isFuture());
    }

    public function categories(): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $this->details['categories'] ?? '')), 'strlen')));
    }

    public function booths(): array
    {
        if (isset($this->details['layout_labels'])) {
            return $this->details['layout_labels'];
        }

        $labels = [];
        for ($row = 0; $row < ($this->details['rows'] ?? 4); $row++) {
            for ($column = 1; $column <= ($this->details['columns'] ?? 6); $column++) {
                $labels[] = chr(65 + $row).$column;
            }
        }

        return $labels;
    }
}
