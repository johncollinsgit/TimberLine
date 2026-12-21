<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class MarketRoleTexts
{
    private const WATCH = 'mm_role_text_schedule';

    public function __construct(private MarketplaceMemberTexts $texts) {}

    /** Capture the change locally, including edits before the first sweep. Only the scheduler sends texts. */
    public function capture(Market $market): void
    {
        if (! $market->ends_at?->isFuture() || $market->superseded_by_market_id
            || ! $this->participants(now(), $market->id)->exists()) {
            return;
        }

        $this->observe($market, $market->getRawOriginal('superseded_by_market_id') ? null : $market->getRawOriginal('status'));
    }

    public function run(): void
    {
        if (! $this->texts->ready()) {
            return;
        }

        $watched = $this->participants(now())->select('role.market_id');
        $events = Market::whereIn('id', $watched)->whereNull('superseded_by_market_id')
            ->where('ends_at', '>', now())->whereIn('status', ['published', 'cancelled']);
        foreach ($events->lazyById(100) as $event) {
            $watch = $this->observe($event);
            if ($watch === null) {
                continue;
            }

            if ($watch['changed_at']) {
                $at = Carbon::parse($watch['changed_at']);
                if ($at->between(now()->subDay(), now())) {
                    $cancelled = $event->status === 'cancelled';
                    $topic = $cancelled ? 'cancellations' : 'events';
                    $start = $event->starts_at->copy()->timezone($event->timezone)->format('M j, g:i a T');
                    $body = $this->name($event).($cancelled ? ' on '.$start.' was cancelled.'
                        : ' changed. '.$start.' to '.$event->ends_at->copy()->timezone($event->timezone)->format('M j, g:i a T')
                            .'. '.Str::limit(Str::squish($event->address), 80));
                    $this->deliver($event, $watch, $topic, 'market-change-'.$event->id.'-'.$watch['revision'], $body, $at);
                }
            }

            if (app(MarketReminders::class)->due($event)) {
                $start = $event->starts_at->copy()->timezone($event->timezone);
                // Same key as a saved event. The unique delivery constraint also protects concurrent sweeps.
                $this->deliver($event, $watch, 'events', 'event-'.$event->id.'-'.$start->toDateString(),
                    $this->name($event).' is tomorrow at '.$start->format('g:i a T').'.', now(), true);
            }
        }
    }

    private function name(Market $event): string
    {
        return Str::limit(Str::squish($event->name), 55);
    }

    /** Bulk calendar imports can bypass Eloquent. Compare the same schedule fingerprint on every sweep. */
    private function observe(Market $event, ?string $originalStatus = null): ?array
    {
        return DB::transaction(function () use ($event, $originalStatus) {
            $current = Market::lockForUpdate()->find($event->id);
            $version = MarketChangeAlerts::version($event);
            if (! $current || $version !== MarketChangeAlerts::version($current)) {
                return null;
            }
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-role-market:'.$event->id)->toString();
            $record = Operation::where('uuid', $key)->where('kind', self::WATCH)->lockForUpdate()->first();
            $previous = $record?->payload;
            if (($previous['version'] ?? null) === $version) {
                return $previous;
            }
            // An address correction on an already cancelled date must neither erase nor repeat its cancellation.
            if ($event->status === 'cancelled' && ($previous['status'] ?? null) === 'cancelled') {
                $watch = [...$previous, 'version' => $version];
            } else {
                $was = $originalStatus ?? $previous['status'] ?? null;
                $changed = ($was === 'published' && in_array($event->status, ['published', 'cancelled'], true))
                    || ($was === 'cancelled' && $event->status === 'published');
                $watch = ['version' => $version, 'status' => $event->status, 'revision' => (string) Str::uuid(),
                    'changed_at' => $changed ? $event->updated_at?->toIso8601String() : null];
            }
            $record ??= new Operation(['uuid' => $key, 'kind' => self::WATCH, 'subject_id' => $event->id, 'status' => 'watching']);
            $record->payload = $watch;
            $record->save();

            return $watch;
        }, 3);
    }

    private function participants(DateTimeInterface $at, ?int $marketId = null, ?string $topic = null, bool $reminder = false): Builder
    {
        $going = DB::table('marketplace_market_rsvps')->select('market_id', 'identity_id')->where('going_at', '<=', $at);
        if ($reminder) {
            // A shopper can mute this RSVP without changing independently approved maker and organizer roles.
            $going->where(fn ($query) => $query->whereNull('text_reminder')->orWhere('text_reminder', true));
        }
        $organizers = DB::table('marketplace_market_organizers')->select('market_id', 'identity_id')
            ->where('status', 'approved')->whereNotNull('market_id')
            ->where(fn ($q) => $q->whereNull('updated_at')->orWhere('updated_at', '<=', $at));
        $makers = DB::table('marketplace_market_makers as roster')->select('roster.market_id', 'owner.identity_id')
            ->join('marketplace_makers as maker', 'maker.id', '=', 'roster.maker_id')
            ->join('marketplace_memberships as owner', 'owner.maker_id', '=', 'maker.id')
            ->where('maker.status', 'approved')->where('roster.status', 'approved')->where('owner.role', 'owner')->where('owner.active', true)
            ->where(fn ($q) => $q->whereNull('roster.updated_at')->orWhere('roster.updated_at', '<=', $at))
            ->where(fn ($q) => $q->whereNull('owner.updated_at')->orWhere('owner.updated_at', '<=', $at));
        if ($marketId !== null) {
            $going->where('market_id', $marketId);
            $organizers->where('market_id', $marketId);
            $makers->where('roster.market_id', $marketId);
        }

        return DB::query()->fromSub($going->union($organizers)->union($makers), 'role')
            ->join('marketplace_alert_phones as contact', 'contact.identity_id', '=', 'role.identity_id')
            ->join('marketplace_identities as member', 'member.id', '=', 'role.identity_id')
            ->where('member.active', true)->whereNotNull('contact.phone')->where('contact.consented_at', '<=', $at)
            ->when($topic, fn ($q) => $q->where('contact.'.$topic.'_at', '<=', $at),
                fn ($q) => $q->where(fn ($q) => $q->whereNotNull('contact.events_at')->orWhereNotNull('contact.cancellations_at')));
    }

    private function deliver(Market $event, array $watch, string $topic, string $key, string $body, DateTimeInterface $at, bool $reminder = false): void
    {
        $targets = $this->participants($at, $event->id, $topic, $reminder)->select('role.identity_id')
            ->whereNotExists(fn ($q) => $q->from('marketplace_alert_deliveries')
                ->whereColumn('identity_id', 'role.identity_id')->where('delivery_key', $key));

        if (! $reminder) {
            // A saved change watch owns that notification, even while its delivery is being retried.
            $targets->whereNotExists(fn ($q) => $q->from('marketplace_saved_events')->where('market_id', $event->id)
                ->whereColumn('identity_id', 'role.identity_id')->whereNotNull('sms_change_watch'))
                ->whereNotExists(fn ($q) => $q->from('marketplace_alert_deliveries')->whereColumn('identity_id', 'role.identity_id')
                    ->where('delivery_key', 'like', 'change:'.$event->id.':sms:'.$watch['version'].':%')->where('created_at', '>=', $at));
        }

        foreach ($targets->lazyById(100, 'role.identity_id', 'identity_id') as $target) {
            $fresh = Market::find($event->id);
            if (! $fresh || $fresh->ends_at->isPast() || MarketChangeAlerts::version($fresh) !== $watch['version']
                || ($reminder && ! app(MarketReminders::class)->due($fresh))) {
                return;
            }
            $member = (int) $target->identity_id;
            if ((clone $targets)->where('role.identity_id', $member)->exists()) {
                $this->texts->send($member, $topic, $key, $body, $at);
            }
        }
    }
}
