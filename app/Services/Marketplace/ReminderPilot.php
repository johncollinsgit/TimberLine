<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Explicit owner-requested samples. Never enroll a member or invoke an audience sweep. */
final class ReminderPilot
{
    public static function destination(int $member, string $channel): string
    {
        $email = strtolower(trim((string) Identity::where('active', true)->whereKey($member)->value('email')));
        $owner = User::find((int) config('marketplace_watch.owner_id'));
        if (! app()->runningInConsole() || ! config('marketplace.enabled') || config('marketplace_alerts.reminders_paused')
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! hash_equals((string) config('marketplace_alerts.pilot_email_sha256'), hash('sha256', $email))
            || $member !== (int) config('marketplace_watch.member_id') || ! app(NightWatchAccess::class)->allows($owner)
            || ! hash_equals(strtolower(trim((string) $owner->email)), $email)) {
            throw new LogicException('Pilot requires the verified owner identity and a matching email allowlist.');
        }

        if ($channel === 'email' && filled(config('services.sendgrid.api_key')) && filter_var(config('marketplace_alerts.from'), FILTER_VALIDATE_EMAIL)) {
            return $email;
        }
        $phone = (string) config('marketplace_alerts.pilot_phone');
        if ($channel === 'sms' && app(MarketplaceAlertTransport::class)->smsConfigured()
            && preg_match('/^\+[1-9]\d{7,14}$/D', $phone) && $phone !== config('marketplace.support_phone')
            && $phone === config('marketplace.support_alert_to') && ! app(MarketplaceSupportSms::class)->staffStopped($phone)
            && hash_equals((string) config('marketplace_alerts.pilot_phone_sha256'), hash('sha256', $phone))) {
            return $phone;
        }

        throw new LogicException('Pilot provider or recipient allowlist unavailable.');
    }

    public static function verify(int $member, string $channel, string $destination): void
    {
        if (! hash_equals(self::destination($member, $channel), $destination)) {
            throw new LogicException('Pilot recipient mismatch.');
        }
    }

    public function run(int $member, int $marketId, string $kind, bool $send): array
    {
        if (! in_array($kind, ['sms', 'email', 'digest'], true)
            || ! app(MarketplaceAccess::class)->publicHost((string) config('marketplace.host'))) {
            throw new LogicException('Select email, sms or digest on a verified marketplace host.');
        }
        $channel = $kind === 'sms' ? 'sms' : 'email';
        $destination = self::destination($member, $channel);
        $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('starts_at', '>', now())->whereColumn('ends_at', '>', 'starts_at')->find($marketId);
        if (! $market || app(MarketNotices::class)->cancelled($market)) {
            throw new LogicException('Choose an upcoming public market without a cancellation notice.');
        }
        $when = $market->starts_at->copy()->timezone($market->timezone)->format('D, M j, Y · g:i a T');
        $url = route('marketplace.public.markets.show', $market->slug);
        $key = 'reminder-pilot-'.$kind.'-'.$market->id;
        $subject = '[Test] '.($kind === 'digest' ? 'Market Monday' : 'Market reminder').' · '.$market->name;
        $plain = $subject."\n".$when."\n".$market->address."\n".$url."\n\nSample only. No changes to your alerts.";
        $body = MarketplaceMailBrand::name().': Test reminder · '.$market->name.', '.$when.'. '.$url.' Reply STOP to unsubscribe.';
        $sample = true;
        $groups = collect([collect([(object) $market->only('name', 'slug', 'starts_at', 'timezone', 'address')])]);
        $html = view($kind === 'digest' ? 'emails.marketplace-event-digest' : 'emails.marketplace-going-reminder',
            compact('sample', 'groups', 'market', 'when', 'url'))->render();
        if ($send) {
            app(MarketplaceEventAlerts::class)->pilot($member, $key, $channel, $destination, $subject, $channel === 'sms' ? $body : $plain, $html);
        }

        $record = DB::table('marketplace_alert_deliveries')->where('identity_id', $member)->where('delivery_key', $key)->first();

        return ['kind' => $kind, 'market' => $url, 'state' => $record?->state ?? ($send ? 'rate_limited' : 'preview'),
            'ref' => $record?->delivery_ref, 'provider_id' => $record?->provider_id];
    }
}
