<?php

namespace App\Services\Marketplace;

use DateTimeInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class MarketplaceMemberTexts
{
    public function __construct(private MarketplaceAlertTransport $transport, private MarketplaceEventAlerts $alerts) {}

    public function ready(): bool
    {
        return $this->transport->smsReady();
    }

    public function remindersReady(): bool
    {
        return $this->transport->reminderSmsReady();
    }

    /** Called only after the originating service has checked the current order or market relationship. */
    public function send(int $identityId, string $topic, string $key, string $body, DateTimeInterface $occurredAt, bool $reminder = false): void
    {
        if (! ($reminder ? $this->remindersReady() : $this->ready()) || ! in_array($topic, ['events', 'pickups', 'deliveries', 'cancellations'], true)
            || blank($key) || strlen($key) > 120 || blank($body)) {
            return;
        }

        // Recheck at handoff. Consent to a single saved event never opts someone into a topic.
        $at = Carbon::instance($occurredAt)->utc();
        if ($at->isFuture() || $at->lt(now()->subDay())) {
            return;
        }

        $phone = DB::table('marketplace_alert_phones as p')
            ->join('marketplace_identities as member', 'member.id', '=', 'p.identity_id')
            ->where('member.active', true)->where('p.identity_id', $identityId)
            ->where('p.consented_at', '<=', $at)->where('p.'.$topic.'_at', '<=', $at)->value('p.phone');
        if (! $phone) {
            return;
        }

        try {
            $number = Crypt::decryptString($phone);
        } catch (DecryptException) {
            return;
        }
        if (! preg_match('/^\+[1-9]\d{7,14}$/D', $number) || $number === config('marketplace.support_phone')) {
            return;
        }
        $content = MarketplaceMailBrand::name().': '.trim($body).' Reply STOP to unsubscribe.';
        if ($reminder) {
            $this->alerts->reminderText($identityId, $key, $number, $content, collect());
        } else {
            $this->alerts->memberText($identityId, $key, $number, $content);
        }
    }
}
