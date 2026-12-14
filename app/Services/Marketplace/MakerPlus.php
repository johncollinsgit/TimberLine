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

class MakerPlus
{
    public function ownedShops(Identity $member): ModelBuilder
    {
        return Maker::where('status', 'approved')->whereHas('memberships', fn ($q) => $q
            ->where('identity_id', $member->id)->where('active', true)->where('role', 'owner'));
    }

    public function digestReady(): bool
    {
        return config('marketplace_alerts.email_enabled')
            && filled(config('services.sendgrid.api_key'))
            && filter_var(config('marketplace_alerts.from'), FILTER_VALIDATE_EMAIL);
    }

    public function invitations(): Builder
    {
        // A revoked owner cannot nominate a shop. A previous trial, even an expired one, closes the request.
        return DB::table('marketplace_audits as request')
            ->join('marketplace_makers as shop', 'shop.id', '=', 'request.subject_id')
            ->join('marketplace_memberships as member', fn ($join) => $join
                ->on('member.maker_id', '=', 'shop.id')->on('member.identity_id', '=', 'request.identity_id'))
            ->join('marketplace_identities as owner', 'owner.id', '=', 'member.identity_id')
            ->leftJoin('maker_plus_trials as trial', 'trial.maker_id', '=', 'shop.id')
            ->where('request.action', 'maker_plus.invite_requested')->whereNull('trial.maker_id')
            ->where('shop.status', 'approved')->where('owner.active', true)
            ->where('member.active', true)->where('member.role', 'owner')
            ->groupBy('shop.id', 'shop.name')
            ->selectRaw('shop.id, shop.name, min(request.created_at) as requested_at');
    }

    public function invitationStatus(array $ids): array
    {
        return [
            'requested' => $this->invitations()->whereIn('shop.id', $ids)->get()->keyBy('id'),
            'trials' => DB::table('maker_plus_trials')->whereIn('maker_id', $ids)->pluck('ends_at', 'maker_id'),
        ];
    }

    public function requestInvitation(Identity $member, int $id): string
    {
        return DB::transaction(function () use ($member, $id) {
            $shop = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($id);
            abort_unless(Identity::where('active', true)->lockForUpdate()->find($member->id)
                && $shop->memberships()->where('identity_id', $member->id)->where('active', true)
                    ->where('role', 'owner')->lockForUpdate()->first(), 403);
            if (DB::table('maker_plus_trials')->where('maker_id', $id)->exists()) {
                return 'This shop has already received its one Maker Plus trial.';
            }
            if (! $this->invitations()->where('shop.id', $id)->exists()) {
                Audit::create(['action' => 'maker_plus.invite_requested', 'subject_id' => $id, 'identity_id' => $member->id]);
            }

            return 'Invitation requested for '.$shop->name.'. Your trial has not started.';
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
            ->join('maker_plus_trials as trial', 'trial.maker_id', '=', 'maker.id')
            ->where('trial.started_at', '<=', now())->where('trial.ends_at', '>', now());
    }

    public function subscribed(int $member): Builder
    {
        return $this->promoted()
            ->join('marketplace_alert_subscriptions as subscription', 'subscription.maker_id', '=', 'maker.id')
            ->where('subscription.identity_id', $member);
    }

    public function grant(int $maker): bool
    {
        abort_unless($this->digestReady(), 409, 'Market Monday must be ready before a trial can start.');

        return (bool) DB::table('maker_plus_trials')->insertOrIgnore([
            'maker_id' => $maker, 'started_at' => now(), 'ends_at' => now()->addDays(PilotPolicy::current()['trial_days']),
        ]);
    }

    public function saveEvent(Identity $member, Market $event, bool $remind): void
    {
        DB::transaction(function () use ($member, $event, $remind) {
            $verified = DB::table('marketplace_alert_phones')->where('identity_id', $member->id)->lockForUpdate()->first();
            abort_if($remind && ! $verified?->consented_at, 422, 'Connect your phone in Event alerts first.');
            $makers = $this->appearances()->where('event.id', $event->id)->get()->pluck('maker_id');
            $subscribed = DB::table('marketplace_alert_subscriptions')->where('identity_id', $member->id)->whereIn('maker_id', $makers)->pluck('maker_id');
            DB::table('marketplace_saved_events')->upsert([[
                'identity_id' => $member->id, 'market_id' => $event->id, 'text_reminder' => $remind, 'saved_at' => now(),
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

    public function disconnectPhone(int $member): void
    {
        DB::transaction(function () use ($member) {
            DB::table('marketplace_alert_phones')->where('identity_id', $member)->delete();
            DB::table('marketplace_saved_events')->where('identity_id', $member)->update(['text_reminder' => false, 'sms_change_watch' => null]);
        });
    }

    public function incoming(string $from, string $body, string $optOutType): bool
    {
        $fingerprint = hash_hmac('sha256', $from, config('app.key'));
        if (strtoupper($optOutType) === 'STOP' || in_array(strtoupper(trim($body)), ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'REVOKE', 'OPTOUT'], true)) {
            $member = DB::table('marketplace_alert_phones')->where('phone_hash', $fingerprint)->value('identity_id');
            if ($member) {
                $this->disconnectPhone($member);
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
            $query->update(['phone' => Crypt::encryptString($from), 'phone_hash' => $fingerprint, 'consented_at' => now(), 'challenge_hash' => null, 'challenge_expires_at' => null]);
        });

        return true;
    }
}
