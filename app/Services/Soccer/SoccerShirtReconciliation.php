<?php

namespace App\Services\Soccer;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SoccerShirtReconciliation
{
    private const SIZES = [
        'Youth XXS', 'Youth XS', 'Youth S', 'Youth M', 'Youth L', 'Youth XL',
        'Adult XS', 'Adult S', 'Adult M', 'Adult L', 'Adult XL', 'Adult 2XL', 'Adult 3XL',
    ];

    public function __construct(private SoccerStore $store) {}

    public function report(int $tenantId, object $season): array
    {
        abort_unless((int) $season->tenant_id === $tenantId, 404);

        return DB::transaction(function () use ($tenantId, $season) {
            $teams = json_decode($season->teams, true);
            // Assignments have no season ID. The family portal uses this season for current enrollment.
            $coaches = $season->season_key === 'spring-2027' ? $this->assignedCoaches($tenantId) : [];
            $people = [...$this->playerRequests($tenantId, $season->id), ...$coaches];

            $groups = [];
            $pending = [];
            $review = [];
            $totals = ['required' => 0, 'players' => 0, 'coaches' => 0];
            foreach ($people as $person) {
                $keys = $person['teams'];
                $teamKey = count($keys) === 1 && isset($teams[$keys[0]]) ? $keys[0] : null;
                $size = $this->size($person['size'], $person['kind'] === 'Coach');
                $detail = [
                    'name' => $person['name'], 'kind' => $person['kind'],
                    'team' => $this->teamNames($keys, $teams), 'size' => $size ?? ($person['size'] ?: 'Size needed'),
                ];
                if ($person['pending']) {
                    $pending[] = [...$detail, 'reason' => $person['pending']];
                } elseif (! $teamKey || ! $size) {
                    $issues = array_filter([! $teamKey ? 'Confirm the team' : null, ! $size ? 'Confirm the shirt size' : null]);
                    $review[] = [...$detail, 'reason' => implode(' · ', $issues)];
                } else {
                    $key = implode('|', [$teamKey, $person['kind'], $size]);
                    $groups[$key] ??= [
                        'team_key' => $teamKey, 'team' => $detail['team'], 'kind' => $person['kind'],
                        'size' => $size, 'names' => [], 'required' => 0,
                    ];
                    $groups[$key]['names'][] = $person['name'];
                    $groups[$key]['required']++;
                    $totals['required']++;
                    $totals[$person['kind'] === 'Coach' ? 'coaches' : 'players']++;
                }
            }

            foreach ($groups as &$group) {
                sort($group['names'], SORT_NATURAL | SORT_FLAG_CASE);
            }
            unset($group);
            $teamOrder = array_flip(array_keys($teams));
            $sizeOrder = array_flip(self::SIZES);
            $groups = collect($groups)->sortBy(fn ($g) => [
                $teamOrder[$g['team_key']] ?? PHP_INT_MAX, $g['kind'] === 'Coach', $sizeOrder[$g['size']],
            ])->values()->all();
            $volunteers = $this->volunteers($tenantId, $season->season_key, $teams, $coaches);

            return compact('groups', 'review', 'pending', 'volunteers', 'totals');
        });
    }

    private function playerRequests(int $tenant, string $season): array
    {
        $registrations = $this->store->query('registrations', $tenant)->where('season_id', $season)
            ->where('needs_jersey', true)->whereIn('status', ['registered', 'offered', 'payment_pending', 'waitlisted'])
            ->get(['player_id', 'jersey_size', 'team_key', 'status']);
        $names = $this->store->query('players', $tenant)->whereIn('id', $registrations->pluck('player_id'))->pluck('name', 'id');

        return $registrations->map(fn ($r) => [
            'name' => $names[$r->player_id] ?? 'Unknown player', 'kind' => 'Player',
            'teams' => [$r->team_key], 'size' => $r->jersey_size,
            'pending' => match ($r->status) {
                'offered' => 'Temporary reservation', 'payment_pending' => 'Payment pending',
                'waitlisted' => 'Waitlisted', default => null,
            },
        ])->all();
    }

    private function assignedCoaches(int $tenant): array
    {
        $activeMembers = User::query()->where('is_active', true)
            ->whereHas('tenants', fn ($q) => $q->whereKey($tenant)->where('tenant_user.membership_active', true))
            ->select('users.id', 'users.email');

        return $this->store->query('coaches', $tenant)
            ->joinSub($activeMembers, 'members', 'members.id', '=', 'soccer_coaches.user_id')
            ->orderBy('name')->get(['name', 'team_keys', 'jersey_size', 'family_id', 'members.email'])->map(fn ($c) => [
                'name' => $c->name, 'kind' => 'Coach', 'teams' => array_values(array_unique(json_decode($c->team_keys, true))),
                'size' => $c->jersey_size, 'pending' => null, 'family_id' => $c->family_id, 'email' => Str::lower(trim($c->email)),
            ])->all();
    }

    private function volunteers(int $tenant, string $seasonKey, array $teams, array $coaches): array
    {
        $rows = [];
        $coachesByName = collect($coaches)->groupBy(fn ($c) => Str::lower(Str::squish($c['name'])));
        foreach ($this->store->query('families', $tenant)->get(['id', 'email', 'profile']) as $family) {
            $profile = $this->store->decrypt($family->profile);
            $interest = $profile['coaching_by_season'][$seasonKey] ?? [];
            if (empty($interest['volunteer'])) {
                continue;
            }

            // A household can have two volunteers. Require both the supplied coach name and a household link.
            $name = Str::lower(Str::squish($interest['name'] ?? ''));
            $email = Str::lower(trim((string) $family->email));
            $matches = $coachesByName->get($name);
            if ($name !== '' && $matches?->contains(fn ($c) => $c['family_id'] === $family->id || ($email !== '' && $c['email'] === $email))) {
                continue;
            }

            $rawSize = $interest['jersey_size'] ?? null;
            $size = $this->size($rawSize, true);
            $rows[] = [
                'name' => $interest['name'] ?? $profile['parentName'] ?? 'Family volunteer',
                'kind' => 'Coach', 'size' => $size ?? ($rawSize ?: 'Size needed'),
                'team' => $this->teamNames($interest['teams'] ?? [], $teams),
                'reason' => $size ? 'Coaching interest' : 'Confirm the volunteer shirt size',
            ];
        }

        return collect($rows)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    private function teamNames(array $keys, array $teams): string
    {
        return implode(', ', array_map(fn ($key) => $teams[$key]['name'] ?? config('soccer.teams.'.$key.'.name', Str::headline($key)), $keys)) ?: 'Team needed';
    }

    private function size(?string $raw, bool $coach): ?string
    {
        $value = Str::upper(Str::squish(str_replace('-', ' ', $raw ?? '')));
        if ($coach && ! str_starts_with($value, 'ADULT ')) {
            $value = 'ADULT '.$value;
        }
        $value = strtr($value, ['XXXL' => '3XL', 'XXL' => '2XL', 'SMALL' => 'S', 'MEDIUM' => 'M', 'LARGE' => 'L']);
        foreach (self::SIZES as $size) {
            if (strtoupper($size) === $value) {
                return $size;
            }
        }

        return null;
    }
}
