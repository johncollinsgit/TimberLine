<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Immutable commercial policy snapshots. Version 1 is the original pilot offer. */
final class PilotPolicy
{
    private const KIND = 'mm_pilot_terms';

    // Label, stored default, minimum and maximum in the stored unit.
    public const GROUPS = [
        'Product sales' => [
            'standard_bps' => ['Standard commission', 1000, 0, 10000],
            'retail_bps' => ['Verified Everbranch Retail', 750, 0, 10000],
            'processing_bps' => ['Native processing rate', 300, 0, 10000],
            'processing_cents' => ['Native processing per order', 25, 0, 10000],
            'pickup_reward_bps' => ['Organizer pickup share', 200, 0, 10000],
        ],
        'Booth bookings' => [
            'booth_bps' => ['Standard booking', 250, 0, 10000],
            'booth_cap_cents' => ['Standard event cap', 7500, 0, 10000000],
            'booth_retail_bps' => ['Everbranch booking', 200, 0, 10000],
            'booth_retail_cap_cents' => ['Everbranch event cap', 5000, 0, 10000000],
            'offline_cents' => ['Outside payment per booth', 100, 0, 100000],
            'offline_retail_cents' => ['Everbranch outside payment', 75, 0, 100000],
            'first_event_free' => ['First enrolled event free', true],
            'booth_payer' => ['Default fee payer', 'vendor', ['vendor', 'organizer', 'split']],
        ],
        'Advertising & membership' => [
            'boost_cents' => ['Product boost', 2500, 1, 10000000],
            'monday_cents' => ['Market Monday spot', 5000, 1, 10000000],
            'week_cents' => ['Market week', 7500, 1, 10000000],
            'sponsor_cents' => ['Monthly sponsor', 20000, 1, 10000000],
            'plus_cents' => ['Maker Plus per shop per month', MakerPlusOffer::APPLICATIONS_CENTS, 1, 1000000],
        ],
        'Supplier & operating costs' => [
            'margin_bps' => ['Minimum wholesale margin before costs', 2000, 0, 9999],
            'codex_cents' => ['Monthly Codex allocation', 0, 0, 100000000],
            'overhead_cents' => ['Other monthly operating costs', 0, 0, 100000000],
        ],
    ];

    public static function defaults(): array
    {
        $values = ['version' => 1];
        foreach (self::GROUPS as $group) {
            foreach ($group as $key => $field) {
                $values[$key] = $field[1];
            }
        }

        return $values;
    }

    public static function history()
    {
        return Operation::query()->where('kind', self::KIND)->orderByDesc('subject_id');
    }

    public static function current(): array
    {
        // A checkout can price hundreds of variants. Share a snapshot only inside this HTTP request.
        if (app()->runningInConsole() || ! app()->bound('request')) {
            return self::latest();
        }
        $attributes = request()->attributes;
        if (! $attributes->has(self::KIND)) {
            $attributes->set(self::KIND, self::latest());
        }

        return $attributes->get(self::KIND);
    }

    private static function latest(): array
    {
        // Retain previous versions in history without offering retired trial settings.
        return array_intersect_key((self::history()->first()?->payload ?? []), self::defaults()) + self::defaults();
    }

    public static function at(int $version): array
    {
        // Version one predates persisted snapshots. Preserve the original offer for explicit restores.
        if ($version === 1) {
            return ['plus_cents' => 1500] + self::defaults();
        }

        return self::history()->where('subject_id', $version)->firstOrFail()->payload + self::defaults();
    }

    public static function publish(array $values, int $expected, User $actor): array
    {
        return DB::transaction(function () use ($values, $expected, $actor) {
            app(MarketplaceAccess::class)->settings();
            Setting::lockForUpdate()->findOrFail(1);
            $current = array_intersect_key((self::history()->lockForUpdate()->first()?->payload ?? []), self::defaults()) + self::defaults();
            abort_unless($current['version'] === $expected, 409, 'New terms were published. Refresh and review them first.');
            $next = $current;
            foreach (self::GROUPS as $group) {
                foreach ($group as $key => $field) {
                    $value = $values[$key] ?? $current[$key];
                    if (is_int($field[1])) {
                        $valid = is_int($value) && $value >= $field[2] && $value <= $field[3];
                    } else {
                        $valid = is_bool($field[1]) ? is_bool($value) : in_array($value, $field[2], true);
                    }
                    if (! $valid) {
                        throw ValidationException::withMessages([$key => 'Check '.$field[0].'.']);
                    }
                    $next[$key] = $value;
                }
            }
            foreach ([['retail_bps', 'standard_bps'], ['booth_retail_bps', 'booth_bps'], ['booth_retail_cap_cents', 'booth_cap_cents'], ['offline_retail_cents', 'offline_cents']] as [$discount,$regular]) {
                if ($next[$discount] > $next[$regular]) {
                    throw ValidationException::withMessages([$discount => 'Everbranch terms must be at or below the standard amount.']);
                }
            }
            if ($next['standard_bps'] + $next['processing_bps'] >= 10000) {
                throw ValidationException::withMessages(['standard_bps' => 'Leave a positive balance for the maker.']);
            }
            $changes = array_keys(array_diff_assoc($next, $current));
            if (! $changes) {
                return $current;
            }
            $next['version']++;
            $entry = Operation::create(['kind' => self::KIND, 'connection_id' => 0, 'subject_id' => $next['version'], 'uuid' => (string) Str::uuid(), 'status' => 'published', 'payload' => $next, 'actor_user_id' => $actor->id]);
            Audit::create(['actor_user_id' => $actor->id, 'action' => 'pilot.terms_published', 'subject_id' => $entry->id, 'details' => ['version' => $next['version'], 'fields' => $changes]]);
            if (app()->bound('request')) {
                request()->attributes->remove(self::KIND);
            }

            return $next;
        });
    }
}
