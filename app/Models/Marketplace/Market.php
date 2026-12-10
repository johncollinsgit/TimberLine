<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class Market extends Model
{
    protected $table = 'marketplace_markets';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'pickup_cutoff_at' => 'datetime', 'cover_photo' => 'array'];
    }

    public function dateLabel(): string
    {
        $start = $this->starts_at->timezone($this->timezone);
        $end = $this->ends_at->timezone($this->timezone);
        if ($start->isSameDay($end)) {
            return $start->format('D, M j, Y · g:i a T');
        }

        return $start->format($start->year !== $end->year ? 'M j, Y' : 'M j').'–'.$end->format($start->isSameMonth($end) ? 'j, Y' : 'M j, Y');
    }

    public function makers()
    {
        return $this->belongsToMany(Maker::class, 'marketplace_market_makers')->withPivot(['status', 'booth', 'notes'])->withTimestamps();
    }

    public function pickupLocation()
    {
        return $this->belongsTo(PickupLocation::class);
    }

    public function pickupProgram()
    {
        return $this->hasOne(PickupProgram::class, 'market_id');
    }

    public function organizers()
    {
        return $this->hasMany(MarketOrganizer::class);
    }

    public function source()
    {
        return $this->hasOne(MarketSource::class);
    }
}
