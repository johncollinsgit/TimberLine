<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** A scope is explicitly created by the same owner who verifies organizer claims.
 * Names, weekdays, venues and self-reported affiliations never grant access. */
final class CoordinatorAccess
{
    public const ORGANIZATION = 'mm_market_organization';

    public const SERIES = 'mm_market_series';

    public const DATE = 'mm_series_date';

    public const GRANT = 'mm_coordinator';

    public const MANAGED = 'mm_coordinator_date';

    public static function key(string $name): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/coordinators/'.$name)->toString();
    }

    public static function date(int $marketId, bool $lock = false): ?Operation
    {
        return Operation::where('uuid', self::key('date/'.$marketId))->where('kind', self::DATE)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function admin(User $user): void
    {
        abort_unless(app(MarketplaceAccess::class)->canConfirmOrganizer($user), 403);
    }

    public function group(User $admin, string $name, ?int $organization = null): Operation
    {
        $this->admin($admin);
        $kind = $organization ? self::SERIES : self::ORGANIZATION;
        if ($organization) {
            Operation::where('kind', self::ORGANIZATION)->findOrFail($organization);
        }
        $name = str($name)->squish()->toString();
        $row = Operation::firstOrCreate(['uuid' => self::key($kind.'/'.$organization.'/'.mb_strtolower($name))], [
            'kind' => $kind, 'subject_id' => $organization ?? 0, 'status' => 'active',
            'payload' => ['name' => $name, 'revision' => 0, 'values' => []], 'actor_user_id' => $admin->id,
        ]);
        if ($row->wasRecentlyCreated) {
            Audit::create(['actor_user_id' => $admin->id, 'action' => 'market.group_created', 'subject_id' => $row->id, 'details' => ['kind' => $kind]]);
        }

        return $row;
    }

    public function seriesNames()
    {
        $organizations = Operation::where('kind', self::ORGANIZATION)->get()->keyBy('id');

        return Operation::where('kind', self::SERIES)->get()->mapWithKeys(fn ($series) => [
            $series->id => $organizations[$series->subject_id]->payload['name'].' · '.$series->payload['name'],
        ])->sort();
    }

    public function eligible(Identity $member, Market $event, bool $cancel = false): bool
    {
        if (! $member->active || $event->superseded_by_market_id || ! in_array($event->status, ['draft', 'published'], true) ||
            ! MarketOrganizer::where('identity_id', $member->id)->where('market_id', $event->id)->where('status', 'approved')
                ->whereHas('identity', fn ($q) => $q->where('active', true))->exists()) {
            return false;
        }
        $date = self::date($event->id);
        $scopes = $this->scopes($event, $date);
        if (! $cancel) {
            unset($scopes[0]); // A date helper may never edit defaults.
        }

        return Operation::where('kind', self::GRANT)->where('subject_id', $member->id)->where('status', 'active')->get()
            ->contains(fn ($grant) => in_array($grant->payload['scope'], $scopes, true) && (! $cancel || $grant->payload['cancel'] === true));
    }

    private function scopes(Market $event, ?Operation $date): array
    {
        $scopes = ['date:'.$event->id];
        if ($date?->subject_id) {
            $scopes[] = 'series:'.$date->subject_id;
            $scopes[] = 'organization:'.$date->payload['organization'];
        }

        return $scopes;
    }

    /** Add or revoke exactly one scope. Other scopes and pre-existing approvals survive. */
    public function assign(User $admin, int $memberId, string $scope, bool $cancel, bool $revoke = false): void
    {
        $this->admin($admin);
        DB::transaction(function () use ($admin, $memberId, $scope, $cancel, $revoke) {
            [$type, $id] = explode(':', $scope, 2);
            $member = Identity::when(! $revoke, fn ($q) => $q->where('active', true))->lockForUpdate()->findOrFail($memberId);
            if ($type === 'date') {
                $ids = [(int) $id];
            } else {
                if ($type === 'organization') {
                    Operation::where('kind', self::ORGANIZATION)->lockForUpdate()->findOrFail($id);
                }
                $series = Operation::where('kind', self::SERIES)->when($type === 'organization',
                    fn ($q) => $q->where('subject_id', $id), fn ($q) => $q->whereKey($id))->orderBy('id')->lockForUpdate()->pluck('id');
                abort_if($type === 'series' && $series->isEmpty(), 404);
                $ids = Operation::where('kind', self::DATE)->whereIn('subject_id', $series)->lockForUpdate()->get()->pluck('payload.market');
            }
            $events = Market::whereKey($ids)->when(! $revoke, fn ($q) => $q->whereNull('superseded_by_market_id')
                ->whereIn('status', ['draft', 'published'])->where('ends_at', '>', now()))->orderBy('id')->lockForUpdate()->get();
            abort_if($type === 'date' && ! $revoke && $events->isEmpty(), 409, 'Choose an upcoming date.');
            $grant = Operation::updateOrCreate(['uuid' => self::key('grant/'.$member->id.'/'.$scope), 'kind' => self::GRANT], [
                'subject_id' => $member->id, 'actor_user_id' => $admin->id, 'status' => $revoke ? 'revoked' : 'active',
                'payload' => ['scope' => $scope, 'cancel' => ! $revoke && $cancel],
            ]);
            $grants = Operation::where('kind', self::GRANT)->where('subject_id', $member->id)->where('status', 'active')->lockForUpdate()->get();
            foreach ($events as $event) {
                $this->sync($admin, $event, self::date($event->id, true), $member->id, $grants, $revoke);
            }
            Audit::create(['actor_user_id' => $admin->id, 'identity_id' => $member->id, 'action' => 'market.coordinator_'.$grant->status,
                'subject_id' => $grant->id, 'details' => $grant->payload]);
        }, 3);
    }

    public function attach(User $admin, int $seriesId, array $marketIds): void
    {
        $this->admin($admin);
        DB::transaction(function () use ($admin, $seriesId, $marketIds) {
            $series = Operation::where('kind', self::SERIES)->lockForUpdate()->findOrFail($seriesId);
            $events = Market::whereKey($marketIds)->whereNull('superseded_by_market_id')->whereIn('status', ['draft', 'published'])
                ->where('starts_at', '>', now())->orderBy('id')->lockForUpdate()->get();
            abort_unless($events->count() === count($marketIds), 409, 'Choose upcoming dates.');
            $grants = Operation::where('kind', self::GRANT)->where('status', 'active')->lockForUpdate()->get()
                ->whereInStrict('payload.scope', ['series:'.$series->id, 'organization:'.$series->subject_id])->groupBy('subject_id');
            foreach ($events as $event) {
                $date = self::date($event->id, true);
                if ($date?->subject_id) {
                    abort_unless((int) $date->subject_id === $seriesId, 409, 'This date already belongs to another series.');

                    continue;
                }
                app(MarketSeries::class)->link($event, $series, $date, $admin);
                $date = self::date($event->id);
                foreach ($grants as $memberId => $matches) {
                    if (Identity::where('active', true)->whereKey($memberId)->exists()) {
                        $this->sync($admin, $event, $date, $memberId, $matches, false);
                    }
                }
                Audit::create(['actor_user_id' => $admin->id, 'action' => 'market.series_linked', 'subject_id' => $event->id, 'details' => ['series' => $seriesId]]);
            }
        }, 3);
    }

    /** Materialize approved dates for all existing authorization paths. Only revoke rows we manage. */
    private function sync(User $admin, Market $event, ?Operation $date, int $memberId, $grants, bool $revoking): void
    {
        $claim = MarketOrganizer::where('identity_id', $memberId)->where('market_id', $event->id)->lockForUpdate()->first();
        $active = $grants->whereInStrict('payload.scope', $this->scopes($event, $date))->isNotEmpty();
        if (! $active) {
            if ($claim?->status === 'approved' && Operation::where('kind', self::MANAGED)->where('subject_id', $claim->id)
                ->where('status', 'approved')->update(['status' => 'revoked', 'actor_user_id' => $admin->id])) {
                $claim->update(['status' => 'revoked', 'reviewed_by' => $admin->id]);
                app(TravelersRestManagers::class)->revokeForAssignment($claim, $admin->id);
            }

            return;
        }
        if ($revoking || $claim?->status === 'approved') {
            return;
        }
        if ($claim && app(MarketClaimSeries::class)->summaries(collect([$claim]))->isNotEmpty()) {
            throw ValidationException::withMessages(['email' => 'Review the pending multi-date claim before assigning this coordinator.']);
        }
        $claim ??= new MarketOrganizer(['identity_id' => $memberId, 'market_id' => $event->id, 'requested_name' => $event->name]);
        $claim->fill(['status' => 'approved', 'reviewed_by' => $admin->id])->save();
        Operation::updateOrCreate(['kind' => self::MANAGED, 'uuid' => self::key('assignment/'.$claim->id)], [
            'subject_id' => $claim->id, 'status' => 'approved', 'actor_user_id' => $admin->id,
            'payload' => ['identity' => $memberId, 'market' => $event->id],
        ]);
    }
}
