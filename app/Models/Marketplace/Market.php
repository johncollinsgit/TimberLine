<?php

namespace App\Models\Marketplace;

use App\Services\Marketplace\MarketRoleTexts;
use Illuminate\Database\Eloquent\Model;

class Market extends Model
{
    protected $table = 'marketplace_markets';

    protected $guarded = [];

    /** Transient guide information only. An announcement never changes the event status. */
    public bool $hasCancellationNotice = false;

    protected static function booted(): void
    {
        static::updated(function (self $market) {
            if (! config('marketplace.enabled') || ! $market->wasChanged(['status', 'superseded_by_market_id', 'starts_at', 'ends_at', 'timezone', 'address'])) {
                return;
            }
            if (config('marketplace_alerts.sms_enabled')) {
                app(MarketRoleTexts::class)->capture($market);
            }
            if ((config('marketplace_alerts.email_enabled') || config('marketplace_alerts.sms_enabled')) &&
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

    public function pickupWindow(): string
    {
        $start = $this->starts_at->copy()->timezone($this->timezone);
        $end = $this->ends_at->copy()->timezone($this->timezone);

        return $start->format('D, M j, Y · g:i a').' – '.$end->format($start->isSameDay($end) ? 'g:i a T' : 'D, M j, Y · g:i a T');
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
