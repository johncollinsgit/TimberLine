<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MakerCircles
{
    /** Resolve only invitations and memberships still held by this recipient. */
    public function noticeTargets(Identity $viewer, Collection $inbox, MakerCommunity $social): Collection
    {
        $notices = $inbox->where('kind', 'social_circle')->where('identity_id', $viewer->id);
        if ($notices->isEmpty()) {
            return collect();
        }
        $actors = $social->actors($viewer);
        $circles = $this->circles($viewer)->whereIntegerInRaw('id', $notices->pluck('subject_id')->unique()->all())
            ->get(['id', 'name'])->keyBy('id');
        $seats = $this->seatsFor($actors, $viewer)->whereIntegerInRaw('circle_id', $circles->keys()->all())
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

    /** Directory eligibility only. Private summaries can be listed without granting access. */
    public function circles(?Identity $viewer = null): Builder
    {
        return DB::table('marketplace_circles')->where(fn ($q) => $q
            ->where(fn ($legacy) => $legacy->whereNull('founder_identity_id')->where('visibility', 'public')
                ->whereIn('founder_maker_id', Maker::where('status', 'approved')->select('id')))
            ->orWhere(fn ($personal) => $personal->whereNull('founder_maker_id')->whereIn('visibility', ['public', 'private'])
                ->whereIn('founder_identity_id', app(MakerCommunity::class)->discoverablePeople($viewer)->select('p.identity_id'))));
    }

    /** Shop ownership, an invitation and a pending request never grant private access. */
    public function readable(?Identity $viewer): Builder
    {
        return $this->circles($viewer)->where(function ($q) use ($viewer) {
            $q->where('visibility', 'public');
            if ($viewer?->active) {
                $q->orWhereIn('id', DB::table('marketplace_circle_members')
                    ->where(['actor_kind' => 'person', 'actor_id' => $viewer->id, 'status' => 'member'])
                    ->whereIn('actor_id', Identity::whereKey($viewer->id)->where('active', true)->select('id'))
                    ->select('circle_id'));
            }
        });
    }

    public function canRead(int $circleId, ?Identity $viewer): bool
    {
        return $this->readable($viewer)->where('id', $circleId)->exists();
    }

    public function canContribute(int $circleId, ?Identity $viewer, bool $startThread = false): bool
    {
        if (! $viewer?->active || ! $this->canRead($circleId, $viewer)) {
            return false;
        }
        $status = $this->seat($circleId, 'person', $viewer->id)->value('status');

        return $startThread
            ? $status === 'member' && filled($this->personalName($circleId, $viewer))
            : $status !== 'removed';
    }

    /** A chosen community name can be used inside a private circle without publishing a profile. */
    private function namedPeople(?Identity $viewer): Builder
    {
        $social = app(MakerCommunity::class);

        return $social->people()->whereNotNull('p.public_name')->where('p.public_name', '<>', '')
            ->when($viewer, fn ($q) => $q->whereNotIn('p.identity_id', $social->blockedPeople($viewer)));
    }

    public function personalName(int $circleId, Identity $viewer): ?string
    {
        return $this->namedPeople(null)->where('p.identity_id', $viewer->id)
            ->where(fn ($q) => $q->where('p.discoverable', true)->orWhereExists(fn ($private) => $private
                ->from('marketplace_circles')->where('id', $circleId)->where('visibility', 'private')))
            ->value('p.public_name');
    }

    public function actingAs(object $circle, Identity $viewer, string $actor): array
    {
        if ($circle->founder_identity_id) {
            abort_unless($actor === 'person:'.$viewer->id && filled($this->personalName($circle->id, $viewer)), 403);

            return ['person', $viewer->id];
        }

        return app(MakerCommunity::class)->actingAs($viewer, $actor);
    }

    public function privateRosterNames(int $circleId, Identity $viewer, Collection $ids): Collection
    {
        abort_unless($this->readable($viewer)->where('id', $circleId)->where('visibility', 'private')->exists(), 403);
        $moderator = $this->seat($circleId, 'person', $viewer->id)->where(['status' => 'member', 'moderator' => true])->exists();

        return $this->namedPeople($viewer)->whereIn('p.identity_id', $ids)
            ->whereIn('p.identity_id', $this->members($circleId)->where('actor_kind', 'person')
                ->whereIn('status', $moderator ? ['member', 'requested'] : ['member'])->select('actor_id'))
            ->pluck('p.public_name', 'p.identity_id');
    }

    public function circleForEntry(CommunityEntry $item): ?int
    {
        return DB::table('marketplace_circle_posts')->where('entry_id', $item->parent_id ?? $item->id)->value('circle_id');
    }

    public function members(int $circle)
    {
        return DB::table('marketplace_circle_members')->where('circle_id', $circle);
    }

    public function seat(int $circle, string $kind, int $id)
    {
        return $this->members($circle)->where('actor_kind', $kind)->where('actor_id', $id);
    }

    public function memberships(string $kind, int $id, ?Identity $viewer = null)
    {
        // Even two members' public profiles must not identify a private circle's roster.
        return $this->circles($viewer)->where('visibility', 'public')
            ->whereIn('id', DB::table('marketplace_circle_members')->where(['actor_kind' => $kind, 'actor_id' => $id, 'status' => 'member'])->select('circle_id'))
            ->orderBy('name')->get();
    }

    public function seatsFor(Collection $actors, ?Identity $viewer = null)
    {
        $ids = $actors->keys()->mapToGroups(function (string $actor): array {
            [$kind, $id] = explode(':', $actor);

            return [$kind => (int) $id];
        });

        return DB::table('marketplace_circle_members')->whereIn('status', ['member', 'invited', 'requested'])
            ->where(fn ($q) => $q
                ->where(fn ($person) => $person->where('actor_kind', 'person')->whereIn('actor_id', $ids->get('person', [])))
                ->when($viewer && ! $actors->has('person:'.$viewer->id), fn ($q) => $q->orWhere(fn ($private) => $private
                    ->where(['actor_kind' => 'person', 'actor_id' => $viewer->id])
                    ->whereIn('actor_id', $this->namedPeople(null)->select('p.identity_id'))
                    ->whereIn('circle_id', DB::table('marketplace_circles')->where('visibility', 'private')->select('id'))))
                ->orWhere(fn ($maker) => $maker->where('actor_kind', 'maker')->whereIn('actor_id', $ids->get('maker', []))
                    ->whereIn('circle_id', DB::table('marketplace_circles')->whereNull('founder_identity_id')->where('visibility', 'public')->select('id'))));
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
                ->orWhere(fn ($private) => $private->where('actor_kind', 'person')
                    ->whereIn('actor_id', $this->namedPeople($viewer)->select('p.identity_id'))
                    ->whereIn('circle_id', DB::table('marketplace_circles')->where('visibility', 'private')->select('id')))
                ->orWhere(fn ($maker) => $maker->where('actor_kind', 'maker')->whereIn('actor_id',
                    Maker::where('status', 'approved')->select('id'))))
            ->selectRaw('circle_id, count(*) as total')->groupBy('circle_id')->pluck('total', 'circle_id');
    }

    public function createPersonal(Identity $viewer, string $name, string $intro, string $visibility): int
    {
        return DB::transaction(function () use ($viewer, $name, $intro, $visibility): int {
            Identity::where('active', true)->lockForUpdate()->findOrFail($viewer->id);
            $profile = DB::table('marketplace_social_people')->where('identity_id', $viewer->id)->lockForUpdate()->first();
            if (! $profile?->discoverable || blank($profile->public_name)) {
                throw ValidationException::withMessages(['circle_profile' => 'Choose a community name and turn on profile discovery to start a circle.']);
            }
            abort_unless(in_array($visibility, ['public', 'private'], true), 422);
            $id = DB::table('marketplace_circles')->insertGetId(['founder_identity_id' => $viewer->id,
                'visibility' => $visibility, 'name' => $name, 'introduction' => $intro, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('marketplace_circle_members')->insert(['circle_id' => $id, 'actor_kind' => 'person',
                'actor_id' => $viewer->id, 'status' => 'member', 'moderator' => true]);

            return $id;
        });
    }

    /** Legacy maker-founded groups retain their original approval and invitation rules. */
    public function create(int $maker, string $name, string $intro): int
    {
        return DB::transaction(function () use ($maker, $name, $intro): int {
            $id = DB::table('marketplace_circles')->insertGetId(['founder_maker_id' => $maker, 'name' => $name, 'introduction' => $intro, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('marketplace_circle_members')->insert(['circle_id' => $id, 'actor_kind' => 'maker', 'actor_id' => $maker, 'status' => 'member', 'moderator' => true]);

            return $id;
        });
    }

    public function change(Identity $viewer, int $id, string $actor, string $action, ?string $target, MakerCommunity $social): string
    {
        return DB::transaction(function () use ($viewer, $id, $actor, $action, $target, $social): string {
            $circle = $this->circles($viewer)->where('id', $id)->lockForUpdate()->firstOrFail();
            [$kind,$actorId] = $this->actingAs($circle, $viewer, $actor);
            $personal = $circle->founder_identity_id !== null;
            $self = $this->seat($id, $kind, $actorId)->first();
            $moderating = in_array($action, ['invite', 'approve', 'remove', 'promote'], true);
            if ($moderating) {
                abort_unless($self && $self->status === 'member' && $self->moderator && $target, 403);
                [$targetKind,$targetId] = explode(':', $target);
                abort_if($personal && $targetKind !== 'person', 403);
                if ($circle->visibility === 'private' && $action !== 'invite') {
                    abort_unless($this->seat($id, $targetKind, (int) $targetId)->exists(), 404);
                } else {
                    abort_unless($social->names($targetKind, [(int) $targetId])->isNotEmpty(), 404);
                }
            } else {
                $targetKind = $kind;
                $targetId = $actorId;
            }
            $pair = ['circle_id' => $id, 'actor_kind' => $targetKind, 'actor_id' => (int) $targetId];
            $query = DB::table('marketplace_circle_members')->where($pair);
            $seat = $query->first();
            $status = $seat?->status;
            $founder = $targetKind === 'maker' ? (int) $targetId === (int) $circle->founder_maker_id
                : (int) $targetId === (int) $circle->founder_identity_id;
            if (in_array($action, ['invite', 'approve'], true)) {
                if ($personal) {
                    // A second moderator cannot override a block between the founder and the applicant.
                    $applicant = Identity::where('active', true)->findOrFail($targetId);
                    abort_unless($this->circles($applicant)->where('id', $id)->exists(), 403);
                }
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
                case 'accept':
                    if (in_array($status, ['requested', 'member'], true)) {
                        return $status;
                    }
                    abort_unless($status === ($action === 'accept' ? 'invited' : null), 409);
                    $approved = $personal ? $circle->visibility === 'public' : $action === 'accept';
                    $next = $approved ? 'member' : 'requested';
                    DB::table('marketplace_circle_members')->updateOrInsert($pair, ['status' => $next, 'moderator' => false]);

                    return $next;
                case 'invite':
                    if ($status === 'invited') {
                        break;
                    }
                    abort_unless($status === null || $status === 'removed', 409);
                    DB::table('marketplace_circle_members')->updateOrInsert($pair, ['status' => 'invited', 'moderator' => false]);
                    $social->notify($targetKind, (int) $targetId, 'circle', 'invited:'.Str::uuid(), $id, 'You have a circle invitation.');
                    break;
                case 'approve':
                    if ($status === 'member') {
                        break;
                    }
                    abort_unless($status === 'requested', 409);
                    $query->update(['status' => 'member']);
                    $social->notify($targetKind, (int) $targetId, 'circle', 'approved:'.Str::uuid(), $id, 'Your circle membership was approved.');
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

            return $action;
        }, 3);
    }
}
