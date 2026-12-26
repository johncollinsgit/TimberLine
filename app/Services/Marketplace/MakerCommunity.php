<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MakerCommunity
{
    public function people()
    {
        return DB::table('marketplace_social_people as p')->join('marketplace_identities as i', 'p.identity_id', '=', 'i.id')->where('i.active', true);
    }

    public function discoverablePeople(?Identity $viewer): \Illuminate\Database\Query\Builder
    {
        return $this->people()->where('p.discoverable', true)->whereNotNull('p.public_name')
            ->when($viewer, fn ($query) => $query->whereNotIn('p.identity_id', $this->blockedPeople($viewer)));
    }

    /** An owner or organizer must have selected this exact assignment for their public profile. */
    public function affiliatedPeople(Maker|Market $page, ?Identity $viewer): Collection
    {
        if (! ShopperShowcase::enabled()) {
            return collect();
        }
        if ($page instanceof Maker) {
            $kind = 'maker';
            $roles = Membership::where(['maker_id' => $page->id, 'active' => true, 'role' => 'owner'])
                ->when($viewer, fn ($q) => $q->whereNotIn('maker_id', $this->blockedShops($viewer)))
                ->whereHas('maker', fn ($q) => $q->where('status', 'approved'));
        } else {
            $kind = 'market';
            $roles = MarketOrganizer::where(['market_id' => $page->id, 'status' => 'approved'])
                ->whereHas('market', fn ($q) => $q->where('status', 'published')->whereNull('superseded_by_market_id'));
        }

        return $this->discoverablePeople($viewer)
            ->joinSub($roles->select('id', 'identity_id'), 'assignment', 'assignment.identity_id', '=', 'p.identity_id')
            ->orderBy('p.public_name')->get(['p.identity_id', 'p.public_name', 'p.showcase', 'assignment.id'])
            ->filter(fn ($person) => in_array($kind.':'.$person->id, ShopperShowcase::choices($person)['affiliations'] ?? [], true))
            ->pluck('public_name', 'identity_id');
    }

    public function actors(?Identity $viewer): Collection
    {
        if (! $viewer) {
            return collect();
        }
        $actors = Maker::where('status', 'approved')->whereIn('id', Membership::select('maker_id')->where(['identity_id' => $viewer->id, 'role' => 'owner', 'active' => true]))
            ->orderBy('name')->get(['id', 'name'])->mapWithKeys(fn ($m) => ['maker:'.$m->id => $m->name]);
        $person = $this->people()->where('p.identity_id', $viewer->id)->where('p.discoverable', true)->first();
        if ($person) {
            $actors->prepend($person->public_name, 'person:'.$viewer->id);
        }

        return $actors;
    }

    public function actingAs(Identity $viewer, string $actor): array
    {
        abort_unless($this->actors($viewer)->has($actor), 403);
        [$kind,$id] = explode(':', $actor);

        return [$kind, (int) $id];
    }

    public function names(string $kind, $ids, ?Identity $viewer = null): Collection
    {
        if ($kind === 'maker') {
            return Maker::where('status', 'approved')->whereIn('id', $ids)->pluck('name', 'id');
        }
        abort_unless($kind === 'person', 404);

        return $this->discoverablePeople($viewer)->whereIn('p.identity_id', $ids)->pluck('p.public_name', 'p.identity_id');
    }

    public function edges(string $kind, int $id, ?array $targets = null): Collection
    {
        return DB::table('marketplace_friendships')->where('actor_kind', $kind)
            ->where(fn ($q) => $q->where('low_id', $id)->orWhere('high_id', $id))
            ->when($targets !== null, fn ($q) => $q->where(fn ($pair) => $pair->whereIn('low_id', $targets)->orWhereIn('high_id', $targets)))
            ->get()
            ->keyBy(fn ($edge) => (int) $edge->low_id === $id ? $edge->high_id : $edge->low_id);
    }

    /** Block in either direction, independent of public friendship settings. */
    public function blockedPeople(Identity $viewer): \Illuminate\Database\Query\Builder
    {
        return DB::table('marketplace_friendships')->where('actor_kind', 'person')
            ->where(fn ($q) => $q->where('low_id', $viewer->id)->orWhere('high_id', $viewer->id))
            ->where(fn ($q) => $q->where('low_blocked', true)->orWhere('high_blocked', true))
            ->selectRaw('case when low_id = ? then high_id else low_id end', [$viewer->id]);
    }

    public function blockedShops(Identity $viewer, bool $excludeOwn = false): \Illuminate\Database\Eloquent\Builder
    {
        return Membership::select('maker_id')->whereNotNull('maker_id')->where('active', true)
            ->where(fn ($q) => $q->whereIn('identity_id', $this->blockedPeople($viewer))
                ->when($excludeOwn, fn ($members) => $members->orWhere('identity_id', $viewer->id)));
    }

    public function friendship(Identity $viewer, string $actor, int $other, string $action): void
    {
        DB::transaction(function () use ($viewer, $actor, $other, $action): void {
            // Private members can manage only their own blocks without opting into discovery.
            [$kind,$id] = in_array($action, ['block', 'unblock'], true) && $actor === 'person:'.$viewer->id
                ? ['person', $viewer->id]
                : $this->actingAs($viewer, $actor);
            abort_if($id === $other, 422);
            $pair = ['actor_kind' => $kind, 'low_id' => min($id, $other), 'high_id' => max($id, $other)];
            // Both directions lock in the same order, including first contact.
            DB::table($kind === 'maker' ? 'marketplace_makers' : 'marketplace_identities')->whereIn('id', [$id, $other])->orderBy('id')->lockForUpdate()->get(['id']);
            $query = DB::table('marketplace_friendships')->where($pair);
            $edge = $query->lockForUpdate()->first();
            $side = $id === $pair['low_id'] ? 'low' : 'high';
            if ($action === 'unblock') {
                $query->update([$side.'_blocked' => false]);

                return;
            }
            abort_unless($this->names($kind, [$other])->has($other), 404);
            if ($action === 'block') {
                if ($kind === 'person') {
                    DB::table('marketplace_person_follows')
                        ->where(['follower_id' => $id, 'person_id' => $other])
                        ->orWhere(['follower_id' => $other, 'person_id' => $id])->delete();
                }
                DB::table('marketplace_friendships')->updateOrInsert($pair, [$side.'_blocked' => true, 'accepted' => false, 'requested_by' => null, 'low_shared' => false, 'high_shared' => false]);

                return;
            }
            abort_if($edge && ($edge->low_blocked || $edge->high_blocked), 403);
            if ($action === 'request') {
                if (! $edge || (! $edge->accepted && ! $edge->requested_by)) {
                    DB::table('marketplace_friendships')->updateOrInsert($pair, ['requested_by' => $id]);
                }

                return;
            }
            abort_unless($edge, 404);
            if ($action === 'accept' || $action === 'decline') {
                abort_unless($edge->requested_by && (int) $edge->requested_by !== $id && ! $edge->accepted, 409);
                if ($action === 'accept') {
                    $query->update(['accepted' => true]);
                    $this->notify($kind, $other, 'friend', $kind.':'.$id.':'.$other, $id, 'A friend request was accepted.');

                    return;
                }
            } elseif (in_array($action, ['share', 'private'], true)) {
                abort_unless($edge->accepted, 409);
                $query->update([$side.'_shared' => $action === 'share']);

                return;
            } else {
                abort_unless($action === 'remove' && ($edge->accepted || (int) $edge->requested_by === $id), 409);
            }
            $query->delete();
        }, 3);
    }

    public function mutuals(string $kind, int $viewer, int $target): Collection
    {
        $mine = $this->edges($kind, $viewer);
        if (! ($mine->get($target)->accepted ?? false)) {
            return collect();
        }
        $visible = fn ($e) => $e->accepted && $e->low_shared && $e->high_shared && ! $e->low_blocked && ! $e->high_blocked;
        $ids = $mine->filter($visible)->keys()->intersect($this->edges($kind, $target)->filter($visible)->keys());

        return $this->names($kind, $ids);
    }

    public function recipients(string $kind, int $id): Collection
    {
        if ($kind === 'person') {
            return Identity::whereKey($id)->where('active', true)->pluck('id');
        }

        return Membership::where(['maker_id' => $id, 'active' => true, 'role' => 'owner'])->whereHas('identity', fn ($q) => $q->where('active', true))->pluck('identity_id');
    }

    public function notify(string $kind, int $id, string $event, string $key, int $subject, string $message): void
    {
        foreach ($this->recipients($kind, $id) as $recipient) {
            $enabled = DB::table('marketplace_social_people')->where('identity_id', $recipient)->value('notify_'.$event);
            if ($enabled !== null && ! $enabled) {
                continue;
            }
            DB::table('marketplace_customer_notifications')->insertOrIgnore(['identity_id' => $recipient, 'event_key' => hash('sha256', $event.':'.$key),
                'kind' => 'social_'.$event, 'subject_id' => $subject, 'maker_id' => $kind === 'maker' ? $id : null, 'message' => $message, 'created_at' => now()]);
        }
    }
}
