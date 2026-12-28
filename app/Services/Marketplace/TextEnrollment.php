<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TextEnrollment
{
    private const KIND = 'mm_text_confirmation';

    public function __construct(private MarketplaceAlertTransport $transport) {}

    /** The caller holds the phone lock and has not yet applied the new selection. */
    public function firstOptIn(object $phone): void
    {
        if (! $phone->consented_at || ! $phone->phone || $this->topics($phone)) {
            return;
        }

        $this->cancel($phone->identity_id);
        $pending = Operation::create([
            'uuid' => (string) Str::uuid(), 'kind' => self::KIND, 'subject_id' => $phone->identity_id,
            'status' => 'pending', 'payload' => ['connection' => hash('sha256', $phone->phone)],
        ]);

        // Commit consent first. The recurring sweep handles a pause or explicit rate limit.
        if ($this->transport->smsReady() || $this->transport->reminderSmsReady()) {
            DB::afterCommit(fn () => $this->confirm($pending));
        }
    }

    public function cancel(int $member): void
    {
        $this->pending()->where('subject_id', $member)->update(['status' => 'cancelled']);
    }

    private function pending(): Builder
    {
        return Operation::where('kind', self::KIND)->where('status', 'pending');
    }

    public function run(): void
    {
        if (! $this->transport->smsReady() && ! $this->transport->reminderSmsReady()) {
            return;
        }
        foreach ($this->pending()->lazyById(100) as $pending) {
            $this->confirm($pending);
        }
    }

    private function topics(object $phone): array
    {
        $topics = [];
        foreach (array_keys(MakerPlus::TEXT_TOPICS) as $topic) {
            if ($phone->{$topic.'_at'}) {
                $topics[] = $topic;
            }
        }
        $dates = DB::table('marketplace_saved_events as saved')
            ->join('marketplace_markets as event', 'event.id', '=', 'saved.market_id')
            ->where('saved.identity_id', $phone->identity_id)->where('event.status', 'published')
            ->whereNull('event.superseded_by_market_id')->where('event.ends_at', '>', now());
        if ((clone $dates)->where('saved.text_reminder', true)->exists()) {
            $topics[] = 'saved event reminders';
        }
        if ($dates->whereNotNull('saved.sms_change_watch')->exists()) {
            $topics[] = 'saved event changes and cancellations';
        }

        return $topics;
    }

    private function confirm(Operation $pending): void
    {
        if (! $this->transport->smsReady() && ! $this->transport->reminderSmsReady()) {
            return;
        }

        $member = (int) $pending->subject_id;
        $phone = DB::table('marketplace_alert_phones as p')->join('marketplace_identities as member', 'member.id', '=', 'p.identity_id')
            ->where('p.identity_id', $member)->where('member.active', true)->whereNotNull('p.consented_at')->whereNotNull('p.phone')->first(['p.*']);
        $record = $this->pending()->whereKey($pending->id);
        try {
            $number = $phone && ($pending->payload['connection'] ?? '') === hash('sha256', $phone->phone)
                ? Crypt::decryptString($phone->phone) : '';
        } catch (DecryptException) {
            $number = '';
        }
        if (! preg_match('/^\+[1-9]\d{7,14}$/D', $number) || $number === config('marketplace.support_phone') || ! ($topics = $this->topics($phone))) {
            $record->update(['status' => 'cancelled']);

            return;
        }

        if (! $this->transport->smsReady()) {
            if ($pending->created_at->lt(now()->subDay())) {
                $record->update(['status' => 'expired']);

                return;
            }
            $topics = array_intersect($topics, ['events', 'saved event reminders']);
            if (! $topics) {
                return;
            }
        }

        $key = 'text-optin-'.$pending->uuid;
        $body = 'Markets & Makers: You signed up for texts about '.collect($topics)->join(', ', ' and ').'. '
            .'Message frequency varies. Message and data rates may apply. Reply HELP for help or STOP to opt out.';
        if ($record->exists()) {
            if ($this->transport->smsReady()) {
                app(MarketplaceEventAlerts::class)->memberText($member, $key, $number, $body);
            } else {
                app(MarketplaceEventAlerts::class)->reminderText($member, $key, $number, $body, collect());
            }
            // A 429 leaves no delivery. Never repeat a successful or uncertain handoff.
            if (DB::table('marketplace_alert_deliveries')->where('identity_id', $member)->where('delivery_key', $key)->where('state', '!=', 'pending')->exists()) {
                $record->update(['status' => 'attempted']);
            }
        }
    }
}
