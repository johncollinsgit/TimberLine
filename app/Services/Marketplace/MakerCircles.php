<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MakerCircles
{
    /** Resolve only invitations and memberships still held by the recipient's public profiles. */
    public function noticeTargets(Identity $viewer, Collection $inbox, MakerCommunity $social): Collection
    {
        $notices = $inbox->where('kind', 'social_circle')->where('identity_id', $viewer->id);
        if ($notices->isEmpty()) {
            return collect();
        }
        $actors = $social->actors($viewer);
        $circles = $this->circles()->whereIntegerInRaw('id', $notices->pluck('subject_id')->unique()->all())
            ->get(['id', 'name'])->keyBy('id');
        $seats = $this->seatsFor($actors)->whereIntegerInRaw('circle_id', $circles->keys()->all())
            ->whereIn('status', ['invited', 'member'])
            ->get()->keyBy(fn ($seat) => $seat->circle_id.':'.$seat->actor_kind.':'.$seat->actor_id);

        return $notices->keyBy('event_key')->map(function ($notice) use ($seats, $circles, $actors, $viewer) {
            $profile = $notice->maker_id ? 'maker:'.$notice->maker_id : 'person:'.$viewer->id;
            $seat = $seats->get($notice->subject_id.':'.$profile);
            if (! $seat) {
                return null;
            }
            $circle = $circles->get($notice->subject_id);

            return ['id' => (int) $circle->id, 'name' => $circle->name, 'invited' => $seat->status === 'invited',
                'anchor' => $seat->status === 'invited' ? 'circle-seat-'.str_replace(':', '-', $profile) : 'discussion',
                'profile' => $notice->maker_id ? $actors->get($profile) : null];
        })->filter();
    }

    public function circles()
    {
        return DB::table('marketplace_circles')->whereIn('founder_maker_id', Maker::where('status', 'approved')->select('id'));
    }

    public function members(int $circle)
    {
        return DB::table('marketplace_circle_members')->where('circle_id', $circle);
    }

    public function seat(int $circle, string $kind, int $id)
    {
        return $this->members($circle)->where('actor_kind', $kind)->where('actor_id', $id);
    }

    public function memberships(string $kind, int $id)
    {
        return $this->circles()->whereIn('id', DB::table('marketplace_circle_members')->where(['actor_kind' => $kind, 'actor_id' => $id, 'status' => 'member'])->select('circle_id'))
            ->orderBy('name')->get();
    }

    public function seatsFor(Collection $actors)
    {
        $ids = $actors->keys()->mapToGroups(function (string $actor): array {
            [$kind, $id] = explode(':', $actor);

            return [$kind => (int) $id];
        });

        return DB::table('marketplace_circle_members')->whereIn('status', ['member', 'invited', 'requested'])
            ->where(fn ($q) => $q
                ->where(fn ($person) => $person->where('actor_kind', 'person')->whereIn('actor_id', $ids->get('person', [])))
                ->orWhere(fn ($maker) => $maker->where('actor_kind', 'maker')->whereIn('actor_id', $ids->get('maker', []))));
    }

    public function requestCounts(Collection $moderatedIds, MakerCommunity $social, ?Identity $viewer): Collection
    {
        if ($moderatedIds->isEmpty()) {
            return collect();
        }

        return DB::table('marketplace_circle_members')->whereIn('circle_id', $moderatedIds)->where('status', 'requested')
            ->where(fn ($q) => $q
                ->where(fn ($person) => $person->where('actor_kind', 'person')->whereIn('actor_id',
                    $social->discoverablePeople($viewer)->select('p.identity_id')))
                ->orWhere(fn ($maker) => $maker->where('actor_kind', 'maker')->whereIn('actor_id',
                    Maker::where('status', 'approved')->select('id'))))
            ->selectRaw('circle_id, count(*) as total')->groupBy('circle_id')->pluck('total', 'circle_id');
    }

    public function create(int $maker, string $name, string $intro): int
    {
        return DB::transaction(function () use ($maker, $name, $intro): int {
            $id = DB::table('marketplace_circles')->insertGetId(['founder_maker_id' => $maker, 'name' => $name, 'introduction' => $intro, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('marketplace_circle_members')->insert(['circle_id' => $id, 'actor_kind' => 'maker', 'actor_id' => $maker, 'status' => 'member', 'moderator' => true]);

            return $id;
        });
    }

    public function change(Identity $viewer, int $id, string $actor, string $action, ?string $target, MakerCommunity $social): void
    {
        DB::transaction(function () use ($viewer, $id, $actor, $action, $target, $social): void {
            $circle = $this->circles()->where('id', $id)->lockForUpdate()->firstOrFail();
            [$kind,$actorId] = $social->actingAs($viewer, $actor);
            $self = $this->seat($id, $kind, $actorId)->first();
            $moderating = in_array($action, ['invite', 'approve', 'remove', 'promote'], true);
            if ($moderating) {
                abort_unless($self && $self->status === 'member' && $self->moderator && $target, 403);
                [$targetKind,$targetId] = explode(':', $target);
                abort_unless($social->names($targetKind, [(int) $targetId])->isNotEmpty(), 404);
            } else {
                $targetKind = $kind;
                $targetId = $actorId;
            }
            $pair = ['circle_id' => $id, 'actor_kind' => $targetKind, 'actor_id' => (int) $targetId];
            $query = DB::table('marketplace_circle_members')->where($pair);
            $seat = $query->first();
            $status = $seat?->status;
            $founder = $targetKind === 'maker' && (int) $targetId === (int) $circle->founder_maker_id;
            if (in_array($action, ['invite', 'approve'], true)) {
                $targetOwners = $social->recipients($targetKind, (int) $targetId);
                $edges = $social->edges('person', $viewer->id);
                abort_if($targetOwners->contains(fn ($owner) => ($edge = $edges->get($owner)) && ($edge->low_blocked || $edge->high_blocked)), 403);
                if ($targetKind === $kind) {
                    $edge = $social->edges($kind, $actorId)->get($targetId);
                    abort_if($edge && ($edge->low_blocked || $edge->high_blocked), 403);
                }
            }
            switch ($action) {
                case 'join':
                    if (in_array($status, ['requested', 'member'], true)) {
                        break;
                    }
                    abort_unless($status === null, 409);
                    DB::table('marketplace_circle_members')->insert($pair + ['status' => 'requested']);
                    break;
                case 'invite':
                    if ($status === 'invited') {
                        break;
                    }
                    abort_unless($status === null || $status === 'removed', 409);
                    DB::table('marketplace_circle_members')->updateOrInsert($pair, ['status' => 'invited', 'moderator' => false]);
                    $social->notify($targetKind, (int) $targetId, 'circle', 'invited:'.Str::uuid(), $id, 'You have a maker circle invitation.');
                    break;
                case 'accept':
                case 'approve':
                    if ($status === 'member') {
                        break;
                    }
                    abort_unless($status === ($action === 'accept' ? 'invited' : 'requested'), 409);
                    $query->update(['status' => 'member']);
                    if ($action === 'approve') {
                        $social->notify($targetKind, (int) $targetId, 'circle', 'approved:'.Str::uuid(), $id, 'Your circle membership was approved.');
                    }
                    break;
                case 'leave':
                    abort_unless(! $founder && in_array($status, ['member', 'invited', 'requested'], true), 409);
                    $query->delete();
                    break;
                case 'remove':
                    abort_unless($seat && ! $founder, 409);
                    $query->update(['status' => 'removed', 'moderator' => false]);
                    break;
                case 'promote':
                    abort_unless($status === 'member', 409);
                    $query->update(['moderator' => true]);
                    break;
            }
        });
    }
}
