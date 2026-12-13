<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class Market extends Model
{
    protected $table = 'marketplace_markets';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updated(function (self $market) {
            if (config('marketplace.enabled') && $market->wasChanged(['status', 'superseded_by_market_id', 'starts_at', 'ends_at', 'timezone', 'address']) &&
                (config('marketplace_alerts.email_enabled') || config('marketplace_alerts.sms_enabled')) &&
                \Illuminate\Support\Facades\DB::table('marketplace_saved_events')->where('market_id', $market->id)
                    ->where(fn ($q) => $q->whereNotNull('email_change_watch')->orWhereNotNull('sms_change_watch'))->exists()) {
                \App\Jobs\NotifySavedMarketChange::dispatch($market->id)->afterCommit();
            }
        });
    }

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
