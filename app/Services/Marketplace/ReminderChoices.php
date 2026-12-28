<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class ReminderChoices
{
    private const MUTE = 'mm_date_text_mute';

    private const DIGEST = 'mm_digest_recipient';

    private static function key(string $kind, int $member, int $subject): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, $kind.':'.$member.':'.$subject)->toString();
    }

    public static function muted(int $member, int $market): bool
    {
        return Operation::where('uuid', self::key(self::MUTE, $member, $market))->where('kind', self::MUTE)->exists();
    }

    public static function mutedDates(int $member): Collection
    {
        return Operation::where('kind', self::MUTE)->where('subject_id', $member)->get(['payload'])
            ->map(fn (Operation $row) => $row->payload['market']);
    }

    /** Under the phone lock. Only an explicit choice changes this override, never a plain save or RSVP. */
    public static function setMuted(int $member, int $market, bool $mute): bool
    {
        $key = ['uuid' => self::key(self::MUTE, $member, $market), 'kind' => self::MUTE];
        if (! $mute) {
            return Operation::where($key)->delete() > 0;
        }

        return Operation::firstOrCreate($key, ['subject_id' => $member, 'status' => 'muted',
            'payload' => ['market' => $market]])->wasRecentlyCreated;
    }

    public static function digest(int $member, int $maker, bool $subscribe): void
    {
        DB::transaction(function () use ($member, $maker, $subscribe) {
            $identity = Identity::where('active', true)->lockForUpdate()->findOrFail($member);
            $key = ['identity_id' => $member, 'maker_id' => $maker];
            $record = ['kind' => self::DIGEST, 'uuid' => self::key(self::DIGEST, $member, $maker)];
            if (! $subscribe) {
                DB::table('marketplace_alert_subscriptions')->where($key)->delete();
                Operation::where($record)->delete();

                return;
            }
            DB::table('marketplace_alert_subscriptions')->insertOrIgnore([...$key, 'subscribed_at' => now()]);
            Operation::updateOrCreate($record, ['subject_id' => $member, 'status' => 'active',
                'payload' => ['maker' => $maker, 'recipient' => self::fingerprint($identity->email)]]);
        }, 3);
    }

    public static function unsubscribeDigest(int $member): void
    {
        Identity::whereKey($member)->lockForUpdate()->first();
        DB::table('marketplace_alert_subscriptions')->where('identity_id', $member)->delete();
        Operation::where('kind', self::DIGEST)->where('subject_id', $member)->delete();
    }

    public static function fingerprint(string $email): string
    {
        return hash_hmac('sha256', strtolower(trim($email)), config('app.key'));
    }

    /** Existing subscriptions require evidence that this address was verified before signup. */
    public static function digestMakers(int $member, string $email): Collection
    {
        $records = Operation::where('kind', self::DIGEST)->where('subject_id', $member)->get(['payload'])
            ->mapWithKeys(fn (Operation $record) => [$record->payload['maker'] => $record->payload['recipient']]);
        $verified = DB::table('marketplace_login_links')->where('email', $email)->min('consumed_at');
        $fingerprint = self::fingerprint($email);

        return DB::table('marketplace_alert_subscriptions')->where('identity_id', $member)->where('subscribed_at', '<=', now())
            ->get(['maker_id', 'subscribed_at'])
            ->filter(fn ($row) => $records->has($row->maker_id) ? hash_equals($records->get($row->maker_id), $fingerprint)
                : ($verified && $verified <= $row->subscribed_at))->pluck('maker_id');
    }
}
