<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CommunityPeople
{
    public const AREAS = ['upstate' => 'Upstate SC', 'wnc' => 'Western NC', 'nga' => 'North Georgia', 'all' => 'All areas'];

    // These are regional suggestions, never a distance estimate or a lookup of a private address.
    private const TOWNS = [
        'upstate' => ['sc', 'south carolina', 'upstate|the upstate|abbeville|anderson|belton|boiling springs|central|clemson|clinton|duncan|easley|fountain inn|gaffney|greenville|greenwood|greer|honea path|inman|landrum|laurens|liberty|lyman|marietta|mauldin|moore|pelzer|pendleton|pickens|piedmont|powdersville|salem|seneca|simpsonville|spartanburg|taylors|travelers rest|tr|walhalla|wellford|westminster|williamston|woodruff'],
        'wnc' => ['nc', 'north carolina', 'western|wnc|arden|asheville|balsam|banner elk|black mountain|boone|brevard|bryson city|canton|cashiers|cherokee|columbus|cullowhee|flat rock|fletcher|forest city|franklin|hendersonville|highlands|lake lure|maggie valley|marion|mills river|morganton|murphy|saluda|sylva|tryon|waynesville|weaverville'],
        'nga' => ['ga', 'georgia', 'north|northeast|alpharetta|blairsville|blue ridge|braselton|buford|clarkesville|clayton|cleveland|commerce|cornelia|cumming|dahlonega|dawsonville|dillard|ellijay|flowery branch|gainesville|hartwell|helen|hiawassee|jasper|lavonia|rome|tallulah falls|toccoa|young harris'],
    ];

    public function __construct(private MakerCommunity $social) {}

    public static function filters(): array
    {
        return ['area' => ['nullable', 'string', Rule::in([...array_keys(self::AREAS), 'town', 'following'])],
            'q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:10000'];
    }

    private function towns(string $area): array
    {
        [$abbr, $state, $names] = self::TOWNS[$area];
        $labels = [];
        foreach (explode('|', $names) as $town) {
            array_push($labels, $town, "$town $abbr", "$town $state");
        }

        return $labels;
    }

    private function otherPeople(Identity $viewer): Builder
    {
        return $this->social->discoverablePeople($viewer)
            ->where('p.identity_id', '<>', $viewer->id)->whereRaw("trim(p.public_name) <> ''");
    }

    private function selection(Identity $viewer, array $filters): ?array
    {
        $mine = $this->social->discoverablePeople($viewer)->where('p.identity_id', $viewer->id)
            ->first(['p.public_name', 'p.showcase']);
        if (! $mine || ! trim($mine->public_name)) {
            return null;
        }

        $enabled = ShopperShowcase::enabled();
        $town = $enabled ? trim((string) (ShopperShowcase::choices($mine)['town'] ?? '')) : '';
        $local = mb_strtolower(str_replace([',', '.'], '', $town));
        $areas = $enabled ? self::AREAS : ['all' => 'All areas'];
        $default = $enabled ? 'upstate' : 'all';
        $townLabels = [$local];
        if ($local !== '') {
            $default = 'town';
            foreach (array_keys(self::TOWNS) as $key) {
                // Each triplet represents one public town, with or without a state suffix.
                foreach (array_chunk($this->towns($key), 3) as $labels) {
                    if (in_array($local, $labels, true)) {
                        $default = $key;
                        $townLabels = $labels;
                        break 2;
                    }
                }
            }
            if ($default === 'town') {
                $areas = ['town' => $town] + $areas;
            }
        }
        $areas['following'] = 'Following';
        $area = isset($areas[$filters['area'] ?? '']) ? $filters['area'] : $default;
        $search = trim($filters['q'] ?? '');
        $query = $this->otherPeople($viewer);
        // Query the single public field only, using the connection's own JSON grammar.
        $field = DB::connection()->getQueryGrammar()->wrap('p.showcase->town');
        $location = $enabled ? "nullif($field, 'null')" : 'NULL';
        $place = "lower(trim(replace(replace($location, ',', ''), '.', '')))";
        if ($area === 'following') {
            $query->whereIn('p.identity_id', $this->followed($viewer));
        } elseif ($area !== 'all') {
            $query->whereIn(DB::raw($place), $area === 'town' ? [$local] : $this->towns($area));
        }
        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($q) => $q->whereRaw("lower(p.public_name) like ? escape '!'", [$pattern])
                ->orWhereRaw("lower($location) like ? escape '!'", [$pattern]));
        }
        if ($local !== '') {
            $bindings = implode(',', array_fill(0, count($townLabels), '?'));
            $query->orderByRaw("case when $place in ($bindings) then 0 else 1 end", $townLabels);
        }

        return [$query, $location, $areas, $area, $search];
    }

    private function followed(Identity $viewer): Builder
    {
        return DB::table('marketplace_person_follows')->where('follower_id', $viewer->id)->select('person_id');
    }

    /** Match CommunityAuthors' byline and Show on profile rules before paging the feed. */
    public function followedAuthors(Identity $viewer): Builder
    {
        $mysql = DB::connection()->getDriverName() === 'mysql';
        $entry = DB::raw($mysql ? 'cast(marketplace_community_entries.id as json)' : 'marketplace_community_entries.id');

        return $this->social->discoverablePeople($viewer)
            ->whereIn('p.identity_id', $this->followed($viewer))
            ->whereColumn('p.identity_id', 'marketplace_community_entries.identity_id')
            ->whereNull('marketplace_community_entries.maker_id')->whereNull('marketplace_community_entries.market_id')
            ->where('p.public_name', '<>', 'Market member')->whereRaw("trim(p.public_name) <> ''")
            ->whereRaw($mysql
                ? 'cast(p.public_name as binary) = cast(marketplace_community_entries.public_name as binary)'
                : 'p.public_name = marketplace_community_entries.public_name')
            ->where(fn ($q) => $q->whereColumn('p.spotlight_id', 'marketplace_community_entries.id')
                ->orWhereJsonContains('p.showcase->posts', $entry)->orWhereJsonContains('p.showcase->timeline', $entry))
            ->select('p.identity_id');
    }

    public function setFollowing(Identity $viewer, int $target, bool $following): void
    {
        abort_if($target === $viewer->id, 422);
        DB::transaction(function () use ($viewer, $target, $following) {
            // Serialize both directions with the same locks used when blocking a profile.
            DB::table('marketplace_identities')->whereIn('id', [$viewer->id, $target])
                ->orderBy('id')->lockForUpdate()->get(['id']);
            $edge = ['follower_id' => $viewer->id, 'person_id' => $target];
            if (! $following) {
                DB::table('marketplace_person_follows')->where($edge)->delete();

                return;
            }
            $visible = $this->social->discoverablePeople($viewer)
                ->whereIn('p.identity_id', [$viewer->id, $target])->whereRaw("trim(p.public_name) <> ''")
                ->lockForUpdate()->pluck('p.identity_id');
            abort_unless($visible->contains($viewer->id), 403);
            abort_unless($visible->contains($target), 404);
            DB::table('marketplace_person_follows')->insertOrIgnore($edge);
        }, 3);
    }

    /** Null means the member still needs a discoverable profile. Never infer a location from purchases. */
    public function nearby(?Identity $viewer): ?Collection
    {
        if (! $viewer || ! ShopperShowcase::enabled()) {
            return collect();
        }
        $selection = $this->selection($viewer, []);

        if (! $selection) {
            return null;
        }
        [$query, $location] = $selection;
        $nearby = $this->suggestions($viewer, $query, $location);
        if ($nearby->isNotEmpty()) {
            return $nearby;
        }

        // Only the unfiltered feed may broaden discovery. Keep the same blocks,
        // visibility and relationship exclusions, and never imply proximity.
        return $this->suggestions($viewer, $this->otherPeople($viewer), $location)
            ->each(function ($person) {
                $person->broaderDiscovery = true;
            });
    }

    private function suggestions(Identity $viewer, Builder $query, string $location): Collection
    {
        return $query->whereNotIn('p.identity_id', $this->followed($viewer))
            ->whereNotExists(fn ($links) => $links->selectRaw('1')->from('marketplace_friendships as f')
                ->where('f.actor_kind', 'person')
                ->where(fn ($q) => $q->where('f.accepted', true)->orWhereNotNull('f.requested_by'))
                ->where(fn ($q) => $q->where(fn ($pair) => $pair->where('f.low_id', $viewer->id)->whereColumn('f.high_id', 'p.identity_id'))
                    ->orWhere(fn ($pair) => $pair->where('f.high_id', $viewer->id)->whereColumn('f.low_id', 'p.identity_id'))))
            ->orderByRaw('case when p.public_portrait is null then 1 else 0 end')
            ->orderBy('p.public_name')->orderBy('p.identity_id')->limit(3)
            ->get(['p.identity_id', 'p.public_name', 'p.public_portrait', DB::raw("$location as town")]);
    }

    public function directory(Identity $viewer, array $filters): array
    {
        $selection = $this->selection($viewer, $filters);
        if (! $selection) {
            return ['directory' => null, 'nearbyShoppers' => null];
        }
        [$query, $location, $areas, $area, $search] = $selection;
        $candidates = clone $query;
        $directory = $query->orderBy('p.public_name')->orderBy('p.identity_id')
            ->simplePaginate(12, ['p.identity_id', DB::raw("$location as town")])
            ->appends(['area' => $area, 'q' => $search === '' ? null : $search]);
        $profiles = CirclePeople::profiles($directory->pluck('identity_id'), $viewer);
        $edges = $this->social->edges('person', $viewer->id, $profiles->keys()->all());

        $followedPeople = $this->followed($viewer)->whereIn('person_id', $profiles->keys())->pluck('person_id')->flip();

        // Give the rail different faces from the first three visible rows when possible.
        if ($directory->count() > 3) {
            $candidates->reorder()->orderByRaw('case when p.identity_id in (?, ?, ?) then 1 else 0 end',
                $directory->getCollection()->take(3)->pluck('identity_id')->all());
        }
        $nearbyShoppers = ShopperShowcase::enabled() && $directory->isNotEmpty() && $area !== 'following'
            ? $this->suggestions($viewer, $candidates, $location) : collect();
        $noOtherProfiles = $directory->isEmpty() && $directory->currentPage() === 1
            && $search === '' && $area !== 'following' && ($area === 'all' || ! $this->otherPeople($viewer)->exists());

        return compact('directory', 'profiles', 'edges', 'areas', 'area', 'search', 'followedPeople', 'nearbyShoppers', 'noOtherProfiles');
    }
}
