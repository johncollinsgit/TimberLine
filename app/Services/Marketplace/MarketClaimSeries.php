<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** An operator reviews one snapshot. Permissions remain individual date assignments. */
final class MarketClaimSeries
{
    public const KIND = 'market_series_claim';

    private const MEMBER = 'market_series_assignment';

    // A shared address or similar event name is never evidence of common management.
    public function venue(?Market $market): ?string
    {
        $key = $market?->source?->venue_slug;

        return $key && config('marketplace_venues.'.$key.'.claim_together') === true ? $key : null;
    }

    private function dates(string $venue, bool $lock = false)
    {
        $sources = MarketSource::where('venue_slug', $venue)->orderBy('market_id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->pluck('market_id');

        return Market::whereKey($sources)->where('status', 'published')->whereNull('superseded_by_market_id')
            ->orderBy('starts_at')->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
    }

    public function options(Collection $markets, ?int $selected): array
    {
        $choices = [];
        $series = [];
        foreach ($markets as $market) {
            $venue = $this->venue($market);
            if (! $venue) {
                $choices[] = $market;

                continue;
            }
            if (! isset($series[$venue])) {
                $series[$venue] = $market->id;
                $count = $this->dates($venue)->count();
                if ($count > 1) {
                    $market->claim_label = config("marketplace_venues.$venue.name").' · '.$count.' posted dates';
                }
                $choices[] = $market;
            }
            if ($selected === $market->id) {
                $selected = $series[$venue];
            }
        }

        return [collect($choices), $selected];
    }

    public function children()
    {
        return Operation::select('subject_id')->whereIn('kind', [self::MEMBER, CoordinatorAccess::MANAGED])->where('status', 'approved');
    }

    public function summaries(Collection $requests): Collection
    {
        return Operation::where('kind', self::KIND)->whereIn('subject_id', $requests->pluck('id'))
            ->whereIn('status', ['requested', 'approved'])->get()->keyBy('subject_id');
    }

    private function description(Market $event): string
    {
        return $event->name.' · '.$event->dateLabel().' · '.$event->address;
    }

    // The caller holds the verified identity lock.
    public function request(Identity $member, Market $market, string $venue, string $context): bool
    {
        $dates = $this->dates($venue, true);
        abort_unless($dates->contains('id', $market->id), 409);
        if ($dates->count() === 1) {
            return false;
        }
        $prior = MarketOrganizer::where('identity_id', $member->id)->whereIn('market_id', $dates->modelKeys())
            ->lockForUpdate()->get()->keyBy('market_id');
        if ($this->summaries($prior)->contains('status', 'requested')) {
            return true;
        }
        $anchor = $dates->first(fn ($date) => $date->ends_at->isFuture()
            && ($prior[$date->id]->status ?? '') !== 'approved');
        if (! $anchor) {
            return true;
        }
        $name = config("marketplace_venues.$venue.name");
        $claim = $prior[$anchor->id] ?? new MarketOrganizer(['identity_id' => $member->id, 'market_id' => $anchor->id]);
        $claim->fill(['requested_name' => $name, 'context' => $context, 'status' => 'requested', 'reviewed_by' => null])->save();
        Operation::create(['kind' => self::KIND, 'uuid' => (string) Str::uuid(), 'subject_id' => $claim->id, 'status' => 'requested',
            'payload' => ['venue' => $venue, 'name' => $name, 'identity' => $member->id, 'dates' => $dates->mapWithKeys(fn ($date) => [$date->id => $this->description($date)])->all()]]);
        Audit::create(['identity_id' => $member->id, 'action' => 'market.organizer_requested', 'subject_id' => $claim->id, 'details' => ['venue' => $venue, 'count' => $dates->count()]]);

        return true;
    }

    /** Runs under the same transaction and owner check as a single-date decision. */
    public function review(MarketOrganizer $claim, string $decision, ?string $token, int $operator): bool
    {
        $op = Operation::where('kind', self::KIND)->where('subject_id', $claim->id)
            ->where('status', $claim->status)->lockForUpdate()->first();
        if (! $op) {
            abort_if($token || $this->children()->where('subject_id', $claim->id)->exists(), 409, 'Review the market as a whole.');

            return false;
        }
        $scope = $op->payload;
        abort_unless($token === $op->uuid && (int) $scope['identity'] === (int) $claim->identity_id, 409, 'Reload the market request.');
        $ids = array_keys($scope['dates']);
        $venue = $scope['venue'];
        $result = $op->result ?? [];
        $status = match ($decision) {
            'approve' => 'approved','decline' => 'declined','revoke' => 'revoked'
        };
        $changes = collect([$claim]);
        if ($decision === 'approve') {
            abort_unless($claim->identity()->where('active', true)->exists() && $this->venue($claim->market) === $venue, 409);
            $dates = $this->dates($venue, true)->whereIn('id', $ids);
            abort_unless($dates->count() === count($ids) && $dates->contains('id', $claim->market_id)
                && $dates->contains(fn ($date) => $date->ends_at->isFuture())
                && $dates->every(fn ($date) => $this->description($date) === $scope['dates'][$date->id]), 409, 'A posted date changed. Decline and request a fresh review.');
            $prior = MarketOrganizer::where('identity_id', $claim->identity_id)->whereIn('market_id', $ids)
                ->lockForUpdate()->get()->keyBy('market_id');
            foreach ($dates as $date) {
                if ($date->id == $claim->market_id || ($prior[$date->id]->status ?? '') === 'approved') {
                    continue;
                }
                $changes->push($prior[$date->id] ?? new MarketOrganizer(['market_id' => $date->id, 'identity_id' => $claim->identity_id,
                    'requested_name' => $date->name]));
            }
        } elseif ($decision === 'revoke') {
            $changes = MarketOrganizer::where('identity_id', $claim->identity_id)->whereIn('market_id', $ids)
                ->whereIn('id', $result['granted'])->where('status', 'approved')->lockForUpdate()->get();
            Operation::where('kind', self::MEMBER)->whereIn('subject_id', $changes->pluck('id'))->where('status', 'approved')->update(['status' => 'revoked']);
        }
        foreach ($changes as $row) {
            $row->fill(['status' => $status, 'reviewed_by' => $operator])->save();
            if ($decision === 'approve' && ! $row->is($claim)) {
                Operation::create(['kind' => self::MEMBER, 'uuid' => (string) Str::uuid(), 'subject_id' => $row->id, 'status' => 'approved', 'payload' => ['claim' => $claim->id]]);
            }
            if ($decision === 'revoke') {
                app(TravelersRestManagers::class)->revokeForAssignment($row, $operator);
            }
            Audit::create(['actor_user_id' => $operator, 'identity_id' => $row->identity_id, 'action' => 'market.organizer_'.$status,
                'subject_id' => $row->id, 'details' => ['market_id' => $row->market_id, 'claim' => $claim->id]]);
        }
        if ($decision === 'approve') {
            $result['granted'] = $changes->pluck('id')->all();
            app(MarketplaceNotifications::class)->organizerJoined($claim, $scope['name'], $venue);
        }
        $op->update(['status' => $status, 'actor_user_id' => $operator, 'result' => $result]);

        return true;
    }
}
