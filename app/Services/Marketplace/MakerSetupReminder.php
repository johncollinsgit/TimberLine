<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class MakerSetupReminder
{
    private const KIND = 'mm_setup_reminder';

    public static function available(): bool
    {
        return config('marketplace.enabled') && config('marketplace_alerts.email_enabled')
            && filled(config('services.sendgrid.api_key')) && filter_var(config('marketplace_alerts.from'), FILTER_VALIDATE_EMAIL);
    }

    private static function key(Maker $maker, Identity $owner): array
    {
        return ['kind' => self::KIND, 'subject_id' => $maker->id,
            'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm/setup/'.$maker->id.'/'.$owner->id)->toString()];
    }

    public static function pending(Maker $maker, Identity $owner): bool
    {
        return Operation::where(self::key($maker, $owner))->where('status', 'waiting')->exists();
    }

    public static function change(Maker $maker, Identity $owner, bool $enable): void
    {
        DB::transaction(function () use ($maker, $owner, $enable) {
            Maker::lockForUpdate()->findOrFail($maker->id);
            $key = self::key($maker, $owner);
            if (! $enable) {
                Operation::where($key)->where('status', 'waiting')->update(['status' => 'cancelled']);
            } elseif (! self::pending($maker, $owner)) {
                Operation::updateOrCreate($key, ['status' => 'waiting', 'payload' => [
                    'owner' => $owner->id, 'address' => ReminderChoices::fingerprint($owner->email),
                    'ref' => (string) Str::uuid(), 'requested' => now()->timestamp,
                ]]);
            }
        });
    }

    /** Send one requested reminder. Never backfill a stale request or switch recipients. */
    public function deliver(MarketplaceEventAlerts $alerts): void
    {
        if (! self::available()) {
            return;
        }
        $due = Operation::where('kind', self::KIND)->where('status', 'waiting')->where('updated_at', '<=', now()->subDay());
        foreach ($due->oldest('updated_at')->limit(25)->get() as $item) {
            $request = $item->payload;
            $maker = Maker::whereIn('status', ['pending', 'approved'])->find($item->subject_id);
            $member = Identity::where('active', true)->find($request['owner']);
            $valid = ($request['requested'] ?? 0) > now()->subDays(2)->timestamp && $member && $maker
                && filter_var($member->email, FILTER_VALIDATE_EMAIL)
                && hash_equals($request['address'], ReminderChoices::fingerprint($member->email))
                && $maker->memberships()->where('identity_id', $member->id)->where('role', 'owner')->where('active', true)->exists();
            $next = $valid ? app(MakerLaunchGuide::class)->report($maker, $member)['next'] : null;
            $claimed = DB::transaction(function () use ($item, $request, $next) {
                $row = Operation::whereKey($item->id)->where('status', 'waiting')->lockForUpdate()->first();
                if (! $row || $row->payload['ref'] !== $request['ref']) {
                    return false;
                }
                $row->update(['status' => $next ? 'claimed' : 'skipped']);

                return (bool) $next;
            });
            if (! $claimed) {
                continue;
            }
            $url = route('marketplace.public.maker.guide', $maker->id);
            $step = $next[0];
            $html = view('emails.marketplace-maker-setup', compact('maker', 'step', 'url'))->render();
            $alerts->memberEmail($member->id, 'setup-'.$request['ref'], $member->email, 'Continue setting up '.$maker->name,
                $maker->name."\n".$step."\n".$url, $html);
            // An explicit 429 is the only response that clears the delivery key. Retry once next sweep.
            if (empty($request['retried']) && ! DB::table('marketplace_alert_deliveries')
                ->where('identity_id', $member->id)->where('delivery_key', 'setup-'.$request['ref'])->exists()) {
                DB::transaction(function () use ($item, $request) {
                    $row = Operation::whereKey($item->id)->where('status', 'claimed')->lockForUpdate()->first();
                    if ($row && $row->payload['ref'] === $request['ref']) {
                        $row->timestamps = false;
                        $row->update(['status' => 'waiting', 'payload' => $request + ['retried' => true], 'updated_at' => $item->updated_at]);
                    }
                });
            }
        }
    }
}
