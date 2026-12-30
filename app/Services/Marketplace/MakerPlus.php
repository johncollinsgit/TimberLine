<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use Illuminate\Database\Eloquent\Builder as ModelBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MakerPlus
{
    public function ownedShops(Identity $member): ModelBuilder
    {
        return Maker::where('status', 'approved')->whereHas('memberships', fn ($q) => $q
            ->where('identity_id', $member->id)->where('active', true)->where('role', 'owner'));
    }

    public function workspaceShops(Identity $member, bool $includeBillingOnly = false): ModelBuilder
    {
        $statuses = MakerPlusAccess::workspaceStatuses(request(), $member);

        return Maker::whereHas('memberships', fn ($q) => $q
            ->where('identity_id', $member->id)->where('active', true)->where('role', 'owner'))
            ->where(function ($query) use ($statuses, $includeBillingOnly, $member) {
                $query->whereIn('status', $statuses);
                // A shop suspension must not cut off the payer's route to cancellation.
                if ($includeBillingOnly && in_array('pending', $statuses, true)) {
                    $query->orWhere(fn ($q) => $q->where('status', 'suspended')
                        ->whereIn('id', DB::table(MakerPlusBilling::TABLE)->select('maker_id')
                            ->where('identity_id', $member->id)->whereNotNull('subscription_id')
                            ->whereNotIn('status', ['expired', 'canceled'])));
                }
            });
    }

    public function digestReady(): bool
    {
        return ReminderChannels::emailReady('maker_digest');
    }

    public function eventEmailReady(): bool
    {
        return config('marketplace_alerts.email_enabled')
            && filled(config('services.sendgrid.api_key'))
            && filter_var(config('marketplace_alerts.from'), FILTER_VALIDATE_EMAIL);
    }

    public function invitations(): Builder
    {
        // Keep past requests for operators, except shops with existing or previous access.
        return DB::table('marketplace_audits as request')
            ->join('marketplace_makers as shop', 'shop.id', '=', 'request.subject_id')
            ->join('marketplace_memberships as member', fn ($join) => $join
                ->on('member.maker_id', '=', 'shop.id')->on('member.identity_id', '=', 'request.identity_id'))
            ->join('marketplace_identities as owner', 'owner.id', '=', 'member.identity_id')
            ->leftJoin('maker_plus_trials as trial', 'trial.maker_id', '=', 'shop.id')
            ->where('request.action', 'maker_plus.invite_requested')->whereNull('trial.maker_id')
            ->whereNotIn('shop.id', app(MakerPlusBilling::class)->paid())
            ->where('shop.status', 'approved')->where('owner.active', true)
            ->where('member.active', true)->where('member.role', 'owner')
            ->groupBy('shop.id', 'shop.name')
            ->selectRaw('shop.id, shop.name, min(request.created_at) as requested_at');
    }

    public function invitationStatus(array $ids): array
    {
        return [
            'requested' => $this->invitations()->whereIn('shop.id', $ids)->get()->keyBy('id'),
        ];
    }

    public function requestInvitation(Identity $member, int $id): string
    {
        return DB::transaction(function () use ($member, $id) {
            $shop = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($id);
            abort_unless(Identity::where('active', true)->lockForUpdate()->find($member->id)
                && $shop->memberships()->where('identity_id', $member->id)->where('active', true)
                    ->where('role', 'owner')->lockForUpdate()->first(), 403);
            if (DB::table('maker_plus_trials')->where('maker_id', $id)->exists() || app(MakerPlusAccess::class)->active($id)) {
                return 'Open Maker Plus to check your subscription.';
            }
            if (! $this->invitations()->where('shop.id', $id)->exists()) {
                Audit::create(['action' => 'maker_plus.invite_requested', 'subject_id' => $id, 'identity_id' => $member->id]);
            }

            return 'Invitation requested for '.$shop->name.'. No subscription has started.';
        });
    }

    public function appearances(): Builder
    {
        return DB::table('marketplace_market_makers as roster')
            ->join('marketplace_markets as event', 'event.id', '=', 'roster.market_id')
            ->join('marketplace_makers as maker', 'maker.id', '=', 'roster.maker_id')
            ->where('roster.status', 'approved')->where('maker.status', 'approved')
            ->where('event.status', 'published')->whereNull('event.superseded_by_market_id')
            ->where('event.ends_at', '>', now())
            ->select('event.id as market_id', 'event.name', 'event.slug', 'event.timezone', 'event.starts_at', 'event.ends_at', 'event.address', 'roster.booth', 'maker.id as maker_id', 'maker.name as maker_name')
            ->orderBy('event.starts_at')->orderBy('maker.name');
    }

    public function promoted(): Builder
    {
        return $this->appearances()
            ->join('maker_plus_appearances as promotion', function ($join) {
                $join->on('promotion.market_id', '=', 'event.id')->on('promotion.maker_id', '=', 'maker.id');
            })
            ->whereIn('maker.id', app(MakerPlusAccess::class)->eligible());
    }

    public function subscribed(int $member): Builder
    {
        return $this->promoted()
            ->join('marketplace_alert_subscriptions as subscription', 'subscription.maker_id', '=', 'maker.id')
            ->where('subscription.identity_id', $member);
    }

    /** Call inside the transaction that edits the date. Turning texts off never needs verification. */
    public function lockForEventTexts(int $member, bool $enable, ?string $revision): ?object
    {
        $phone = DB::table('marketplace_alert_phones')->where('identity_id', $member)->lockForUpdate()->first();
        if ($enable) {
            abort_unless($phone?->consented_at && $phone->phone, 422, 'Connect your phone in Alert settings first.');
            if (! $revision || ! hash_equals($this->revision($phone), $revision)) {
                throw ValidationException::withMessages(['revision' => 'Your text settings changed. Review the current phone and try again.']);
            }
        }

        return $phone;
    }

    public function recordEventTexts(?object $phone, int $market, string $topic, bool $enabled): void
    {
        if ($phone?->phone) {
            if ($enabled) {
                app(TextEnrollment::class)->firstOptIn($phone);
            }
            $this->auditPhone($phone, 'event', '/account/event-alerts', ['market' => $market, $topic => $enabled]);
        }
    }

    public function removeEvent(int $member, int $market): void
    {
        DB::transaction(function () use ($member, $market) {
            $phone = $this->lockForEventTexts($member, false, null);
            $query = DB::table('marketplace_saved_events')->where(['identity_id' => $member, 'market_id' => $market]);
            if ($query->delete()) {
                // Invalidate any open tab offering reminders for a date that is no longer saved.
                $this->recordEventTexts($phone, $market, 'saved', false);
            }
        }, 3);
    }

    public function saveEvent(Identity $member, Market $event, ?bool $remind, ?string $revision = null): void
    {
        DB::transaction(function () use ($member, $event, $remind, $revision) {
            $phone = $this->lockForEventTexts($member->id, (bool) $remind, $revision);
            $key = ['identity_id' => $member->id, 'market_id' => $event->id];
            $current = DB::table('marketplace_saved_events')->where($key)->lockForUpdate()->first();
            if ($remind === null && $current) {
                return;
            }
            if ($remind !== null && ($remind || $current)) {
                $changed = ReminderChoices::setMuted($member->id, $event->id, ! $remind);
                if ($changed || (bool) $current?->text_reminder !== $remind) {
                    $this->recordEventTexts($phone, $event->id, 'day_before', $remind);
                }
            }
            $makers = $this->appearances()->where('event.id', $event->id)->get()->pluck('maker_id');
            $subscribed = DB::table('marketplace_alert_subscriptions')->where('identity_id', $member->id)->whereIn('maker_id', $makers)->pluck('maker_id');
            DB::table('marketplace_saved_events')->upsert([[
                ...$key, 'text_reminder' => $remind ?? false, 'saved_at' => now(),
                'maker_ids' => ($subscribed->isEmpty() ? $makers : $subscribed)->values()->toJson(),
            ]], ['identity_id', 'market_id'], ['text_reminder']);
        });
    }

    public function phoneCode(int $member): string
    {
        $code = strtoupper(Str::random(12));
        DB::table('marketplace_alert_phones')->upsert([[
            'identity_id' => $member, 'challenge_hash' => hash('sha256', $code),
            'challenge_expires_at' => now()->addMinutes(15),
        ]], ['identity_id'], ['challenge_hash', 'challenge_expires_at']);

        return $code;
    }

    public const TEXT_TOPICS = [
        'events' => ['Events', 'Day-before texts for confirmed work dates and dates you choose, plus schedule changes'],
        'pickups' => ['Pickups', 'Pickup reminders and updates'],
        'deliveries' => ['Deliveries', 'Shipping and delivery updates'],
        'cancellations' => ['Cancellations', 'Cancelled orders and market dates'],
    ];

    private const TEXT_VERSION = '2026-12-16';

    /** Do not expose the number, its lookup hash or a reusable consent token to the browser. */
    public function textSettings(int $member): ?array
    {
        $phone = DB::table('marketplace_alert_phones')->where('identity_id', $member)->first();
        if (! $phone?->consented_at || ! $phone->phone) {
            return null;
        }

        return [
            'ending' => substr(Crypt::decryptString($phone->phone), -4),
            'revision' => $this->revision($phone),
            'choices' => $this->choices($phone),
        ];
    }

    private function choices(object $phone): array
    {
        $choices = [];
        foreach (array_keys(self::TEXT_TOPICS) as $topic) {
            if ($date = $phone->{$topic.'_at'}) {
                $choices[$topic] = $date;
            }
        }

        return $choices;
    }

    private function revision(object $phone): string
    {
        // A stale tab must not re-enable an opt-out or opt in a replacement number.
        $lastChange = Audit::where('identity_id', $phone->identity_id)->whereIn('action', ['text_alerts.choices', 'text_alerts.event'])->max('id');

        return hash_hmac('sha256', json_encode([self::TEXT_VERSION, $phone->identity_id, $phone->phone, $lastChange, $this->choices($phone)], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function auditPhone(object $phone, string $action, string $source, array $changes = []): void
    {
        Audit::create(['identity_id' => $phone->identity_id, 'action' => 'text_alerts.'.$action, 'details' => [
            'source' => $source, 'version' => self::TEXT_VERSION, 'recorded_at' => now()->toIso8601String(),
            'connection' => hash_hmac('sha256', $phone->phone, config('app.key')), 'changes' => $changes,
        ]]);
    }

    public function updateTexts(int $member, string $revision, array $choices): void
    {
        DB::transaction(function () use ($member, $revision, $choices) {
            $query = DB::table('marketplace_alert_phones')->where('identity_id', $member);
            $phone = (clone $query)->lockForUpdate()->first();
            if (! $phone?->consented_at || ! $phone->phone || ! hash_equals($this->revision($phone), $revision)) {
                throw ValidationException::withMessages(['choices' => 'Your phone or text settings changed. Review them and try again.']);
            }
            $changes = $columns = [];
            foreach (array_keys(self::TEXT_TOPICS) as $topic) {
                $enable = in_array($topic, $choices, true);
                if ($enable !== filled($phone->{$topic.'_at'})) {
                    $changes[$topic] = $enable;
                    $columns[$topic.'_at'] = $enable ? now() : null;
                }
            }
            if ($changes) {
                if ($choices) {
                    app(TextEnrollment::class)->firstOptIn($phone);
                }
                $query->update($columns);
                if (array_key_exists('events_at', $columns) && ! $columns['events_at']) {
                    $this->clearTopicReminders($member);
                }
                $this->auditPhone($phone, 'choices', '/account/event-alerts', $changes);
            }
        }, 3);
    }

    private function clearEventTexts(int $member): void
    {
        app(TextEnrollment::class)->cancel($member);
        $this->clearTopicReminders($member);
        DB::table('marketplace_saved_events')->where('identity_id', $member)->update(['text_reminder' => false, 'sms_change_watch' => null]);
    }

    private function clearTopicReminders(int $member): void
    {
        DB::table('marketplace_market_rsvps')->where('identity_id', $member)->where('text_reminder', true)->update(['text_reminder' => false]);
        DB::table('marketplace_application_alerts')->where('identity_id', $member)->update(['text_at' => null, 'text_hash' => null]);
    }

    public function disconnectPhone(int $member, ?string $stoppingHash = null): void
    {
        DB::transaction(function () use ($member, $stoppingHash) {
            $query = DB::table('marketplace_alert_phones')->where('identity_id', $member);
            $phone = (clone $query)->lockForUpdate()->first();
            if ($stoppingHash !== null && $phone?->phone_hash !== $stoppingHash) {
                return;
            }
            if ($phone?->phone) {
                $this->auditPhone($phone, 'disconnected', $stoppingHash ? 'SMS STOP' : '/account/event-alerts');
            }
            $query->delete();
            $this->clearEventTexts($member);
        }, 3);
    }

    public function incoming(string $from, string $body, string $optOutType): bool
    {
        $fingerprint = hash_hmac('sha256', $from, config('app.key'));
        if (strtoupper($optOutType) === 'STOP' || in_array(strtoupper(trim($body)), ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'REVOKE', 'OPTOUT'], true)) {
            app(MarketplaceSupportSms::class)->stopStaffAlerts($from);
            $member = DB::table('marketplace_alert_phones')->where('phone_hash', $fingerprint)->value('identity_id');
            if ($member) {
                $this->disconnectPhone($member, $fingerprint);
            }

            return true;
        }
        if (! preg_match('/^MARKETS JOIN ([A-Z0-9]{12})$/iD', trim($body), $match)) {
            return false;
        }
        DB::transaction(function () use ($match, $from, $fingerprint) {
            $query = DB::table('marketplace_alert_phones')->where('challenge_hash', hash('sha256', strtoupper($match[1])))
                ->where('challenge_expires_at', '>', now());
            $row = (clone $query)->lockForUpdate()->first();
            if (! $row || DB::table('marketplace_alert_phones')->where('phone_hash', $fingerprint)->where('identity_id', '!=', $row->identity_id)->exists()) {
                return;
            }
            if ($row->phone && $row->phone_hash !== $fingerprint) {
                $this->auditPhone($row, 'disconnected', 'phone replacement');
                $this->clearEventTexts($row->identity_id);
                $query->update(array_fill_keys(array_map(fn ($topic) => $topic.'_at', array_keys(self::TEXT_TOPICS)), null));
            }
            $changes = ['challenge_hash' => null, 'challenge_expires_at' => null];
            if (! $row->phone || $row->phone_hash !== $fingerprint) {
                $row->phone = Crypt::encryptString($from);
                $changes += ['phone' => $row->phone, 'phone_hash' => $fingerprint, 'consented_at' => now()];
                $this->auditPhone($row, 'verified', 'SMS MARKETS JOIN');
            }
            $query->update($changes);
        });

        return true;
    }
}
