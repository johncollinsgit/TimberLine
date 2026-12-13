<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketSource;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MarketLocation
{
    public const RADII = [5, 10, 25, 50, 100];

    // The map bounds already select a small set. Exclude its corners before
    // pagination. SQLite installations do not always include trig functions.
    public static function withinDistance(Builder $markets, array $filters): Builder
    {
        $latitude = deg2rad(($filters['north'] + $filters['south']) / 2);
        $longitude = deg2rad(($filters['east'] + $filters['west']) / 2);
        $limit = sin($filters['distance'] / (2 * 3959)) ** 2;
        $pins = MarketSource::whereIn('market_id', (clone $markets)->select('marketplace_markets.id'))
            ->select(['market_id', 'latitude', 'longitude'])->toBase()->cursor();
        $ids = [];
        foreach ($pins as $pin) {
            $lat = deg2rad($pin->latitude);
            $lng = deg2rad($pin->longitude);
            $haversine = sin(($lat - $latitude) / 2) ** 2
                + cos($latitude) * cos($lat) * sin(($lng - $longitude) / 2) ** 2;
            if ($haversine <= $limit) {
                $ids[] = $pin->market_id;
            }
        }

        return $markets->whereIntegerInRaw('marketplace_markets.id', $ids);
    }

    public const RULES = [
        'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-85,85'],
        'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
    ];

    public static function version(Market $market): string
    {
        return hash('sha256', json_encode([$market->id, $market->name, $market->address, $market->timezone,
            $market->starts_at, $market->ends_at, $market->status, $market->source?->latitude, $market->source?->longitude], JSON_THROW_ON_ERROR));
    }

    public static function protected(Market $market): bool
    {
        return $market->pickup_location_id || $market->pickupProgram()->exists()
            || DB::table('marketplace_market_makers')->where('market_id', $market->id)->whereIn('status', ['approved', 'invited', 'applied'])->exists()
            || MakerApplication::where('market_id', $market->id)->whereNotIn('status', ['withdrawn', 'declined', 'draft'])->exists()
            || VendorAccount::where('market_id', $market->id)->whereIn('status', VendorAccount::ACTIVE)->exists();
    }

    // A nearby adjustment can mark an entrance. Address changes and larger moves
    // require operator review when the event has pickup or vendor commitments.
    public static function moved(Market $market, array $data): bool
    {
        if ($market->address !== $data['address']) {
            return true;
        }
        if (! isset($data['latitude'])) {
            return false;
        }

        return $market->source?->latitude === null
            || hypot((float) $market->source->latitude - (float) $data['latitude'],
                (float) $market->source->longitude - (float) $data['longitude']) > 0.001;
    }

    public static function save(Market $market, array $data, bool $addressChanged, ?int $memberId, ?int $staffId): void
    {
        $pin = $market->source()->lockForUpdate()->first();
        if (! isset($data['latitude']) && (! $addressChanged || ! $pin)) {
            return;
        }
        $pin ??= new MarketSource([
            'market_id' => $market->id, 'source_key' => 'local:pin:'.$market->id,
            'source_url' => route('marketplace.public.markets.show', $market->slug), 'verified_on' => today()->toDateString(),
            'content_hash' => hash('sha256', 'local:pin:'.$market->id),
        ]);
        $before = $pin->only(['latitude', 'longitude', 'venue_slug']);
        foreach (['latitude', 'longitude'] as $field) {
            $pin->$field = isset($data[$field]) ? number_format((float) $data[$field], 6, '.', '') : null;
        }
        if ($addressChanged) {
            $pin->venue_slug = null;
        }
        if ($pin->exists && ! $pin->isDirty() && ! $addressChanged) {
            return;
        }
        $pin->save();
        $market->setRelation('source', $pin);
        Audit::create(['action' => 'market.pin_changed', 'subject_id' => $market->id,
            'identity_id' => $memberId, 'actor_user_id' => $staffId,
            'details' => ['before' => $before, 'after' => $pin->only(['latitude', 'longitude', 'venue_slug'])]]);
    }
}
