<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        $makerIds = $notices->pluck('maker_id')->filter()->unique()
            ->filter(fn ($id) => $actors->has('maker:'.$id))->all();
        $personIds = $actors->has('person:'.$viewer->id) ? [$viewer->id] : [];
        $seats = DB::table('marketplace_circle_members')->whereIntegerInRaw('circle_id', $circles->keys()->all())
            ->whereIn('status', ['invited', 'member'])
            ->where(fn ($q) => $q->where(fn ($person) => $person->where('actor_kind', 'person')
                ->whereIntegerInRaw('actor_id', $personIds))
                ->orWhere(fn ($maker) => $maker->where('actor_kind', 'maker')->whereIntegerInRaw('actor_id', $makerIds)))
            ->get()->keyBy(fn ($seat) => $seat->circle_id.':'.$seat->actor_kind.':'.$seat->actor_id);

        return $notices->keyBy('event_key')->map(function ($notice) use ($seats, $circles, $actors, $viewer) {
            $profile = $notice->maker_id ? 'maker:'.$notice->maker_id : 'person:'.$viewer->id;
            $seat = $seats->get($notice->subject_id.':'.$profile);
            if (! $seat) {
                return null;
            }
            $circle = $circles->get($notice->subject_id);

            return ['id' => (int) $circle->id, 'name' => $circle->name, 'invited' => $seat->status === 'invited',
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
            switch ($action) {
                case 'join':
                    abort_unless($status === null, 409);
                    DB::table('marketplace_circle_members')->insert($pair + ['status' => 'requested']);
                    break;
                case 'invite':
                    abort_unless($status === null || $status === 'removed', 409);
                    $targetOwners = $social->recipients($targetKind, (int) $targetId);
                    $edges = $social->edges('person', $viewer->id);
                    abort_if($targetOwners->contains(fn ($owner) => ($edge = $edges->get($owner)) && ($edge->low_blocked || $edge->high_blocked)), 403);
                    if ($targetKind === $kind) {
                        $edge = $social->edges($kind, $actorId)->get($targetId);
                        abort_if($edge && ($edge->low_blocked || $edge->high_blocked), 403);
                    }
                    DB::table('marketplace_circle_members')->updateOrInsert($pair, ['status' => 'invited', 'moderator' => false]);
                    $social->notify($targetKind, (int) $targetId, 'circle', $id.':'.$targetKind.':'.$targetId, $id, 'You have a maker circle invitation.');
                    break;
                case 'accept':
                case 'approve':
                    abort_unless($status === ($action === 'accept' ? 'invited' : 'requested'), 409);
                    $query->update(['status' => 'member']);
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
